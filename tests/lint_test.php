<?php
/**
*
* This file is part of the phpBB Forum Software package.
*
* @copyright (c) phpBB Limited <https://www.phpbb.com>
* @license GNU General Public License, version 2 (GPL-2.0)
*
* For full copyright and license information, please see
* the docs/CREDITS.txt file.
*
*/

class lint_test extends phpbb_test_case
{
	static protected $php_binary;
	static protected $exclude;

	public static function setUpBeforeClass(): void
	{
		// Try to use PHP_BINARY constant if available so lint tests are run
		// using the same php binary as phpunit. If not available (pre PHP
		// 5.4), assume binary is called 'php' and is in PATH.
		self::$php_binary = defined('PHP_BINARY') ? PHP_BINARY : 'php';

		$output = array();
		$status = 1;
		exec(sprintf('(%s -n --version) 2>&1', escapeshellcmd(self::$php_binary)), $output, $status);
		if ($status)
		{
			$output = implode("\n", $output);
			if (self::$php_binary === 'php')
			{
				self::markTestSkipped(sprintf('php is not in PATH or broken. Output: %s', $output));
			}
			else
			{
				self::markTestSkipped(sprintf('Could not run PHP_BINARY %s. Output: %s', self::$php_binary, $output));
			}
		}
	}

	public function test_lint()
	{
		$files = $this->check(__DIR__ . '/..');
		$this->assertNotEmpty($files, 'No PHP files found to lint.');

		// PHP 8.3+ supports linting multiple files in a single `php -l` invocation.
		$batch_size = version_compare(PHP_VERSION, '8.3.0', '>=') ? 50 : 1;
		$batches = array_chunk($files, $batch_size);
		$concurrency = self::get_concurrency();

		$errors = $this->run_lint_batches($batches, $concurrency);

		$this->assertEmpty($errors, "PHP lint failed:\n" . implode("\n\n", $errors));
	}

	protected function run_lint_batches(array $batches, int $concurrency): array
	{
		$errors = array();
		$running = array();
		$next_batch = 0;
		$total_batches = count($batches);

		while ($next_batch < $total_batches || !empty($running))
		{
			while ($next_batch < $total_batches && count($running) < $concurrency)
			{
				$process = new \Symfony\Component\Process\Process(
					array_merge(array(self::$php_binary, '-n', '-l'), $batches[$next_batch++])
				);
				$process->start();
				$running[] = $process;
			}

			foreach ($running as $idx => $process)
			{
				if (!$process->isRunning())
				{
					if (!$process->isSuccessful())
					{
						$output = trim($process->getErrorOutput() . "\n" . $process->getOutput());
						$filtered = array_filter(
							preg_split("/\r\n|\n|\r/", $output),
							static function ($line)
							{
								return $line !== '' && strpos($line, 'No syntax errors detected in ') !== 0;
							}
						);
						$errors[] = !empty($filtered)
							? implode("\n", $filtered)
							: 'PHP lint failed (exit code ' . $process->getExitCode() . ')';
					}

					unset($running[$idx]);
				}
			}

			if (!empty($running))
			{
				usleep(10000);
			}
		}

		return $errors;
	}

	protected static function get_concurrency(): int
	{
		if (is_readable('/proc/cpuinfo'))
		{
			$cpuinfo = file_get_contents('/proc/cpuinfo');
			if ($cpuinfo !== false && preg_match_all('/^processor\s*:/m', $cpuinfo, $matches))
			{
				return max(1, min(8, count($matches[0])));
			}
		}

		return 4;
	}

	protected function check($root)
	{
		$files = array();
		$dh = opendir($root);

		if ($dh === false)
		{
			return $files;
		}

		while (($filename = readdir($dh)) !== false)
		{
			if ($filename == '.' || $filename == '..')
			{
				continue;
			}
			$path = $root . '/' . $filename;
			// skip hidden directories such as .git, .github, .idea, .phpunit.cache
			if (is_dir($path) && $filename[0] === '.')
			{
				continue;
			}
			// skip symlinks to avoid infinite loops
			if (is_link($path))
			{
				continue;
			}
			if (is_dir($path) && !in_array($path, array(
					__DIR__ . '/../build/new_version',
					__DIR__ . '/../build/old_versions',
					__DIR__ . '/../phpBB/cache',
					__DIR__ . '/../phpBB/ext',
					__DIR__ . '/../phpBB/store',
					// PHP Fatal error:  Cannot declare class Container because the name is already in use in /var/www/projects/phpbb3/tests/../phpBB/vendor/symfony/dependency-injection/Symfony/Component/DependencyInjection/Tests/Fixtures/php/services1-1.php on line 20
					// https://gist.github.com/e003913ffd493da63cbc
					__DIR__ . '/../phpBB/vendor',
					__DIR__ . '/../node_modules',
					__DIR__ . '/../vagrant/vendor',
				)))
			{
				$files = array_merge($files, $this->check($path));
			}
			else if (substr($filename, strlen($filename) - 4) == '.php')
			{
				$files[] = $path;
			}
		}
		closedir($dh);
		return $files;
	}
}
