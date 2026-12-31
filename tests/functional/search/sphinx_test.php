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

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/base.php';

#[Group('functional')]
class phpbb_functional_search_sphinx_test extends phpbb_functional_search_base
{
	private const SPHINX_CONF = '/etc/sphinxsearch/sphinx.conf';

	protected $search_backend = 'phpbb\search\backend\fulltext_sphinx';
	private static $sphinx_ready;

	protected function setUp(): void
	{
		$sql_layer = substr(self::$config['dbms'], strlen('phpbb\\db\\driver\\'));
		if ($sql_layer !== 'mysqli') // Sphinx search backend runs on MySQL/MariaDB only so far
		{
			$this->markTestSkipped($sql_layer . ': Sphinx search is not supported');
		}

		if (self::$sphinx_ready === null)
		{
			$sphinx_id = self::$config['fulltext_sphinx_id'] ?? 'saw9zf2fdhp1goue';

			self::$sphinx_ready = is_readable(self::SPHINX_CONF)
				&& is_executable('/usr/bin/searchd')
				&& is_executable('/usr/bin/indexer')
				&& strpos((string) file_get_contents(self::SPHINX_CONF), 'index_phpbb_' . $sphinx_id . '_main') !== false;
		}

		if (!self::$sphinx_ready)
		{
			if (getenv('PHPBB_TEST_SPHINX') === '1')
			{
				$this->fail('Sphinx search is not installed or configured for phpBB tests');
			}

			$this->markTestSkipped('Sphinx search is not installed or configured for phpBB tests');
		}

		parent::setUp();
	}

	protected function create_search_index($backend = null)
	{
		parent::create_search_index($backend);

		if (!$backend || $this->search_backend == $backend)
		{
			$output = [];
			$retval = null;

			// Stop sphinxsearch if running, rebuild index, and start sphinxsearch with the updated index
			$cmd = sprintf(
				'service sphinxsearch stop || true; /usr/bin/indexer --config %s --all && service sphinxsearch start',
				escapeshellarg(self::SPHINX_CONF)
			);
			exec('sudo -S sh -c ' . escapeshellarg($cmd) . ' 2>&1', $output, $retval);
			$this->assertSame(0, $retval, "Sphinx index build/start failed:\n" . implode("\n", $output));
		}
	}
}
