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

namespace phpbb\module;

use phpbb\event\dispatcher_interface;
use phpbb\language\language;

/**
 * Filters raw cached module rows by enabled/authorisation state and formats display rows.
 */
class tree_builder
{
	/** @var auth */
	protected $module_auth;

	/** @var language_loader */
	protected $language_loader;

	/** @var language */
	protected $language;

	/** @var dispatcher_interface */
	protected $dispatcher;

	/**
	 * Constructor
	 *
	 * @param auth					$module_auth		Module authorizer
	 * @param language_loader		$language_loader	Module info language loader
	 * @param language				$language			Language service
	 * @param dispatcher_interface	$dispatcher			Event dispatcher
	 */
	public function __construct(
		auth $module_auth,
		language_loader $language_loader,
		language $language,
		dispatcher_interface $dispatcher
	)
	{
		$this->module_auth = $module_auth;
		$this->language_loader = $language_loader;
		$this->language = $language;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Build the accessible, formatted module list for a module class.
	 *
	 * @param string				$module_class	Module class (e.g. acp, mcp, ucp)
	 * @param array<string, mixed>	$module_cache	Cached module data from repository::get_modules()
	 * @param int					$forum_id		Forum ID for local permission checks
	 * @psalm-param array{modules?: array<int, array<string, mixed>>, parents?: array<int, array<int, mixed>>} $module_cache
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function build(string $module_class, array $module_cache, int $forum_id = 0): array
	{
		$modules = $module_cache['modules'] ?? [];
		$parents = $module_cache['parents'] ?? [];

		// Clean up module cache array to only let survive modules the user can access
		$right_id = false;
		$hide_categories = [];

		foreach ($modules as $key => $row)
		{
			// When the module has no mode (category) we check whether it has visible children
			// before listing it as well.
			if (!$row['module_mode'])
			{
				$hide_categories[(int) $row['module_id']] = $key;
			}

			// Not allowed to view module?
			if (!$this->module_auth->is_authorized((string) $row['module_auth'], $forum_id))
			{
				unset($modules[$key]);
				continue;
			}

			// Category with no members, ignore
			if (!$row['module_basename'] && ((int) $row['left_id'] + 1 == (int) $row['right_id']))
			{
				unset($modules[$key]);
				continue;
			}

			// Skip branch
			if ($right_id !== false)
			{
				if ((int) $row['left_id'] < $right_id)
				{
					unset($modules[$key]);
					continue;
				}

				$right_id = false;
			}

			// Not enabled?
			if (!$row['module_enabled'])
			{
				// If category is disabled then disable every child too
				unset($modules[$key]);
				$right_id = (int) $row['right_id'];
				continue;
			}

			if ($row['module_mode'])
			{
				// The parent category has a visible child
				// So remove it and all its parents from the hide array
				unset($hide_categories[(int) $row['parent_id']]);
				$row_parents = $parents[(int) $row['module_id']] ?? [];
				foreach ($row_parents as $parent_module_id => $row_id)
				{
					unset($hide_categories[(int) $parent_module_id]);
				}
			}
		}

		foreach ($hide_categories as $row_id)
		{
			unset($modules[$row_id]);
		}

		// Re-index (this is needed, else we are not able to array_slice later)
		$modules = array_values($modules);

		// Include MOD _info files for populating language entries within the menus
		$this->language_loader->load($module_class);

		// Now build the module array, but exclude completely empty categories...
		$module_ary = [];
		$right_id = false;
		$names = [];

		foreach ($modules as $key => $row)
		{
			// Skip branch
			if ($right_id !== false)
			{
				if ((int) $row['left_id'] < $right_id)
				{
					continue;
				}

				$right_id = false;
			}

			// Category with no members on their way down (we have to check every level)
			if (!$row['module_basename'])
			{
				$empty_category = true;

				// We go through the branch and look for an activated module
				foreach (array_slice($modules, $key + 1) as $temp_row)
				{
					if ((int) $temp_row['left_id'] > (int) $row['left_id'] && (int) $temp_row['left_id'] < (int) $row['right_id'])
					{
						// Module there
						if ($temp_row['module_basename'] && $temp_row['module_enabled'])
						{
							$empty_category = false;
							break;
						}
						continue;
					}
					break;
				}

				// Skip the branch
				if ($empty_category)
				{
					$right_id = (int) $row['right_id'];
					continue;
				}
			}

			$depth = count($parents[(int) $row['module_id']] ?? []);

			// We need to prefix the functions to not create a naming conflict
			$short_name = $this->get_short_name($module_class, (string) $row['module_basename']);

			// Function for building 'url_extra'
			$url_func = 'phpbb_module_' . $short_name . '_url';
			if (!function_exists($url_func))
			{
				$url_func = '_module_' . $short_name . '_url';
			}

			// Function for building the language name
			$lang_func = 'phpbb_module_' . $short_name . '_lang';
			if (!function_exists($lang_func))
			{
				$lang_func = '_module_' . $short_name . '_lang';
			}

			// Custom function for calling parameters on module init (for example assigning template variables)
			$custom_func = 'phpbb_module_' . $short_name;
			if (!function_exists($custom_func))
			{
				$custom_func = '_module_' . $short_name;
			}

			$basename = (string) $row['module_basename'];
			$mode = (string) $row['module_mode'];
			$langname = (string) $row['module_langname'];
			$name_key = $basename . '_' . $mode;
			$names[$name_key][] = true;

			if ($basename !== '' && function_exists($lang_func))
			{
				$lang = $lang_func($mode, $langname);
			}
			else
			{
				$raw_lang = $this->language->lang_raw($langname);
				$lang = (is_string($raw_lang) && $raw_lang !== '') ? $raw_lang : $langname;
			}

			$module_row = [
				'depth'			=> $depth,

				'id'			=> (int) $row['module_id'],
				'parent'		=> (int) $row['parent_id'],
				'cat'			=> (int) $row['right_id'] > (int) $row['left_id'] + 1,

				'is_duplicate'	=> $basename !== '' && count($names[$name_key]) > 1,

				'name'			=> $basename,
				'mode'			=> $mode,
				'display'		=> (int) $row['module_display'],

				'url_extra'		=> function_exists($url_func) ? $url_func($mode, $row) : '',

				'lang'			=> $lang,
				'langname'		=> $row['module_langname'],

				'left'			=> $row['left_id'],
				'right'			=> $row['right_id'],
			];

			if (function_exists($custom_func))
			{
				$custom_func($mode, $module_row);
			}

			/**
			 * This event allows to modify parameters for building modules list
			 *
			 * @event core.modify_module_row
			 * @var	string		url_func		Function for building 'url_extra'
			 * @var	string		lang_func		Function for building the language name
			 * @var	string		custom_func		Custom function for calling parameters on module init
			 * @var	array		row				Array holding the basic module data
			 * @var	array		module_row		Array holding the module display parameters
			 * @since 3.1.0-b3
			 */
			$vars = ['url_func', 'lang_func', 'custom_func', 'row', 'module_row'];
			extract($this->dispatcher->trigger_event('core.modify_module_row', compact($vars)));

			/** @var array<string, mixed> $module_row */
			$module_ary[] = $module_row;
		}

		return $module_ary;
	}

	/**
	 * Retrieve shortened module basename for legacy basenames (with xcp_ prefix).
	 *
	 * @param string	$module_class	Module class (e.g. acp, mcp, ucp)
	 * @param string	$basename		Module basename
	 *
	 * @return string
	 */
	protected function get_short_name(string $module_class, string $basename): string
	{
		if (substr($basename, 0, 6) === 'phpbb\\' || strpos($basename, '\\') !== false)
		{
			return $basename;
		}

		// strip xcp_ prefix from old classes
		return substr($basename, strlen($module_class) + 1);
	}
}
