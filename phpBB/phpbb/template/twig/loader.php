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

namespace phpbb\template\twig;

use phpbb\filesystem\helper as filesystem_helper;

/**
* Twig Template loader
*/
class loader extends \Twig\Loader\FilesystemLoader
{
	protected $safe_directories = array();

	/** @var string */
	protected $root_path;

	/**
	 * Constructor
	 *
	 * @param string|array	$paths
	 */
	public function __construct($paths = array())
	{
		$root_path = filesystem_helper::realpath(__DIR__);
		$this->root_path = ($root_path !== false ? $root_path : __DIR__) . DIRECTORY_SEPARATOR;

		parent::__construct($paths, __DIR__);
	}

	/**
	* Set safe directories
	*
	* @param array $directories Array of directories that are safe (empty to clear)
	* @return \Twig\Loader\FilesystemLoader
	*/
	public function setSafeDirectories($directories = array())
	{
		$this->safe_directories = array();

		if (!empty($directories))
		{
			foreach ($directories as $directory)
			{
				$this->addSafeDirectory($directory);
			}
		}

		return $this;
	}

	/**
	* Add safe directory
	*
	* @param string $directory Directory that should be added
	* @return \Twig\Loader\FilesystemLoader
	*/
	public function addSafeDirectory($directory)
	{
		$directory = filesystem_helper::realpath($directory);

		if ($directory !== false)
		{
			$this->safe_directories[] = $directory;
		}

		return $this;
	}

	/**
	* Get current safe directories
	*
	* @return array
	*/
	public function getSafeDirectories()
	{
		return $this->safe_directories;
	}

	/**
	 * Adds a realpath call to fix a BC break in Twig 1.26 (https://github.com/twigphp/Twig/issues/2145)
	 *
	 * {@inheritdoc}
	 */
	public function addPath($path, $namespace = self::MAIN_NAMESPACE, bool $check = true) : void
	{
		$realpath = filesystem_helper::realpath($path);
		parent::addPath($realpath !== false ? $realpath : $path, $namespace, $check);
	}

	/**
	 * Find the template
	 *
	 * Override for \Twig\Loader\FilesystemLoader::findTemplate
	 * to add support for loading from safe directories.
	 */
	protected function findTemplate($name, $throw = true): string|null
	{
		$original_name = (string) $name;
		$name = $this->normalize_template_name($original_name);

		// If this is in the cache we can skip the entire process below
		//	as it should have already been validated
		if (isset($this->cache[$name]))
		{
			return $this->cache[$name];
		}

		if (isset($this->errorCache[$original_name]))
		{
			if (!$throw)
			{
				return null;
			}

			throw new \Twig\Error\LoaderError($this->errorCache[$original_name]);
		}

		try
		{
			list($namespace, $shortname) = $this->parse_template_name($name);

			if (str_contains($shortname, "\0"))
			{
				throw new \Twig\Error\LoaderError('A template name cannot contain NUL bytes.');
			}

			$outside_paths = $this->is_outside_configured_paths($shortname);
		}
		catch (\Twig\Error\LoaderError $e)
		{
			if (!$throw)
			{
				return null;
			}

			throw $e;
		}

		if ($outside_paths)
		{
			$file = $this->find_template_in_safe_directories($namespace, $shortname);

			if ($file !== null)
			{
				return $this->cache[$name] = $file;
			}

			if (!$throw)
			{
				return null;
			}

			throw new \Twig\Error\LoaderError(sprintf(
				'Looks like you try to load a template outside configured directories (%s).',
				$original_name
			));
		}

		if (!isset($this->paths[$namespace]))
		{
			$this->errorCache[$original_name] = sprintf('There are no registered paths for namespace "%s".', $namespace);

			if (!$throw)
			{
				return null;
			}

			throw new \Twig\Error\LoaderError($this->errorCache[$original_name]);
		}

		foreach ($this->paths[$namespace] as $path)
		{
			if (!$this->is_absolute_path($path))
			{
				$path = $this->root_path . $path;
			}

			if (is_file($path . '/' . $shortname))
			{
				if (false !== $realpath = realpath($path . '/' . $shortname))
				{
					return $this->cache[$name] = $realpath;
				}

				return $this->cache[$name] = $path . '/' . $shortname;
			}
		}

		$this->errorCache[$original_name] = sprintf(
			'Unable to find template "%s" (looked into: %s).',
			$original_name,
			implode(', ', $this->paths[$namespace])
		);

		if (!$throw)
		{
			return null;
		}

		throw new \Twig\Error\LoaderError($this->errorCache[$original_name]);
	}

	/**
	 * Normalize a template name the same way as Twig's FilesystemLoader.
	 */
	private function normalize_template_name(string $name): string
	{
		$name = str_replace('\\', '/', $name);

		if (!preg_match('#(?:^|/)[/.]|^@' . self::MAIN_NAMESPACE . '/#', $name))
		{
			return $name;
		}

		$prefix = '';
		if ('@' === $name[0] && false !== $pos = strpos($name, '/'))
		{
			$prefix = substr($name, 0, $pos + 1);
			$name = substr($name, $pos + 1);
		}

		$parts = array();
		foreach (explode('/', $name) as $part)
		{
			if ('..' === $part && $parts && '..' !== end($parts))
			{
				array_pop($parts);
			}
			else if ('' !== $part && '.' !== $part)
			{
				$parts[] = $part;
			}
		}
		$name = implode('/', $parts);

		if ('' === $prefix || '@' . self::MAIN_NAMESPACE . '/' === $prefix)
		{
			// without the main namespace, a name starting with "@" would be read as a namespaced name
			return str_starts_with($name, '@') ? '@' . self::MAIN_NAMESPACE . '/' . $name : $name;
		}

		return $prefix . $name;
	}

	/**
	 * Split a template name into namespace and short name.
	 *
	 * @return array{0: string, 1: string}
	 * @throws \Twig\Error\LoaderError
	 */
	private function parse_template_name(string $name): array
	{
		if (isset($name[0]) && '@' == $name[0])
		{
			if (false === $pos = strpos($name, '/'))
			{
				throw new \Twig\Error\LoaderError(sprintf(
					'Malformed namespaced template name "%s" (expecting "@namespace/template_name").',
					$name
				));
			}

			$namespace = substr($name, 1, $pos - 1);
			$shortname = substr($name, $pos + 1);

			return array($namespace, $shortname);
		}

		return array(self::MAIN_NAMESPACE, $name);
	}

	/**
	 * Check whether a template name tries to traverse outside the configured paths.
	 */
	private function is_outside_configured_paths(string $name): bool
	{
		$name = ltrim($name, '/');
		$level = 0;

		foreach (explode('/', $name) as $part)
		{
			if ('..' === $part)
			{
				--$level;
			}
			else if ('.' !== $part)
			{
				++$level;
			}

			if ($level < 0)
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Find a template that traverses outside the configured paths but resolves
	 * to a file within a safe directory.
	 */
	private function find_template_in_safe_directories(string $namespace, string $shortname): string|null
	{
		if (empty($this->safe_directories) || empty($this->paths[$namespace]))
		{
			return null;
		}

		foreach ($this->paths[$namespace] as $path)
		{
			if (!$this->is_absolute_path($path))
			{
				$path = $this->root_path . $path;
			}

			$realpath = realpath($path . '/' . $shortname);

			if ($realpath !== false && is_file($realpath) && $this->is_in_safe_directory($realpath))
			{
				return $realpath;
			}
		}

		return null;
	}

	/**
	 * Check whether a real file path is located inside a safe directory.
	 */
	private function is_in_safe_directory(string $file): bool
	{
		$file = str_replace('\\', '/', $file);
		$case_insensitive = DIRECTORY_SEPARATOR === '\\';

		foreach ($this->safe_directories as $safe_directory)
		{
			$safe_directory = rtrim(str_replace('\\', '/', $safe_directory), '/') . '/';

			if ($case_insensitive ? stripos($file, $safe_directory) === 0 : str_starts_with($file, $safe_directory))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a path is absolute.
	 */
	private function is_absolute_path(string $file): bool
	{
		return strspn($file, '/\\', 0, 1)
			|| (\strlen($file) > 3 && ctype_alpha($file[0])
				&& ':' === $file[1]
				&& strspn($file, '/\\', 2, 1)
			)
			|| null !== parse_url($file, \PHP_URL_SCHEME);
	}
}
