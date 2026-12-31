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

use phpbb\language\language;
use phpbb\template\template;
use phpbb\user;

/**
 * Stateless service that renders module navigation blocks and module pages.
 */
class renderer
{
	/** @var language */
	protected $language;

	/** @var template */
	protected $template;

	/** @var user */
	protected $user;

	/**
	 * Constructor
	 *
	 * @param language	$language	Language service
	 * @param template	$template	Template service
	 * @param user		$user		User service
	 */
	public function __construct(language $language, template $template, user $user)
	{
		$this->language = $language;
		$this->template = $template;
		$this->user = $user;
	}

	/**
	 * Assign navigation block variables (l_block*, t_block*, navlinks) to the template.
	 *
	 * @param string							$module_url
	 * @param array<int, array<string, mixed>>	$modules
	 * @param int|null							$active_id
	 * @param int|null							$active_parent
	 * @param array<int, mixed>					$active_parents
	 *
	 * @return void
	 */
	public function assign_tpl_vars(
		string $module_url,
		array $modules,
		int|null $active_id = null,
		int|null $active_parent = null,
		array $active_parents = []
	): void
	{
		$modules = array_values($modules);
		$active_parent_values = array_values($active_parents);

		$current_id = false;
		$right_id = false;

		// Make sure the module_url has a question mark set, effectively determining the delimiter to use
		$delim = (strpos($module_url, '?') === false) ? '?' : '&amp;';

		$current_depth = 0;
		$linear_offset = 'l_block1';
		$tabular_offset = 't_block2';

		// Generate the list of modules, we'll do this in two ways ...
		// 1) In a linear fashion
		// 2) In a combined tabbed + linear fashion ... tabs for the categories
		//    and a linear list for subcategories/items
		foreach ($modules as $row_id => $item_ary)
		{
			// Skip hidden modules
			if (empty($item_ary['display']))
			{
				continue;
			}

			// Skip branch
			if ($right_id !== false)
			{
				if ((int) $item_ary['left'] < $right_id)
				{
					continue;
				}

				$right_id = false;
			}

			$item_name = (string) ($item_ary['name'] ?? '');

			// Category with no members on their way down (we have to check every level)
			if ($item_name === '')
			{
				$empty_category = true;

				// We go through the branch and look for an activated module
				foreach (array_slice($modules, $row_id + 1) as $temp_row)
				{
					if ((int) $temp_row['left'] > (int) $item_ary['left'] && (int) $temp_row['left'] < (int) $item_ary['right'])
					{
						// Module there and displayed?
						if (!empty($temp_row['name']) && !empty($temp_row['display']))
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
					$right_id = (int) $item_ary['right'];
					continue;
				}
			}

			$item_id = (int) $item_ary['id'];
			$is_selected = isset($active_parents[$item_id]) || ($active_id !== null && $item_id === $active_id);

			// Select first id we can get
			if ($current_id === false && $is_selected)
			{
				$current_id = $item_id;
			}

			$depth = (int) $item_ary['depth'];

			if ($depth > $current_depth)
			{
				$linear_offset = $linear_offset . '.l_block' . ($depth + 1);
				$tabular_offset = ($depth + 1 > 2) ? $tabular_offset . '.t_block' . ($depth + 1) : $tabular_offset;
			}
			else if ($depth < $current_depth)
			{
				for ($i = $current_depth - $depth; $i > 0; $i--)
				{
					$dot_pos = strrpos($linear_offset, '.');
					if ($dot_pos !== false)
					{
						$linear_offset = substr($linear_offset, 0, $dot_pos);
					}

					if ($i + $depth > 1)
					{
						$tab_dot_pos = strrpos($tabular_offset, '.');
						if ($tab_dot_pos !== false)
						{
							$tabular_offset = substr($tabular_offset, 0, $tab_dot_pos);
						}
					}
				}
			}

			$u_title = $module_url . $delim . 'i=';
			// if the item has a name use it, else use its id
			if ($item_name === '')
			{
				$u_title .= $item_id;
			}
			else
			{
				// if the category has a name, then use it.
				$u_title .= $this->get_module_identifier($item_name);
			}

			// If the item is not a category append the mode
			if (empty($item_ary['cat']))
			{
				if (!empty($item_ary['is_duplicate']))
				{
					$u_title .= '&amp;icat=' . (string) $current_id;
				}
				$u_title .= '&amp;mode=' . (string) $item_ary['mode'];
			}

			$u_title .= (!empty($item_ary['url_extra'])) ? '&amp;' . (string) $item_ary['url_extra'] : '';

			$tpl_ary = [
				'L_TITLE'		=> $item_ary['lang'],
				'S_SELECTED'	=> $is_selected,
				'U_TITLE'		=> $u_title,
			];
			$upper_item = array_change_key_case($item_ary, CASE_UPPER);

			// Only output a categories items if it's currently selected
			if ($depth === 0 || in_array($item_ary['parent'], $active_parent_values) || ($active_parent !== null && (int) $item_ary['parent'] === $active_parent))
			{
				$use_tabular_offset = ($depth === 0) ? 't_block1' : $tabular_offset;

				if ($is_selected)
				{
					$this->template->assign_block_vars('navlinks', [
						'BREADCRUMB_NAME'	=> $item_ary['lang'],
						'U_BREADCRUMB'		=> $u_title,
					]);
				}

				$this->template->assign_block_vars($use_tabular_offset, array_merge($tpl_ary, $upper_item));
			}

			$this->template->assign_block_vars($linear_offset, array_merge($tpl_ary, $upper_item));

			$current_depth = $depth;
		}
	}

	/**
	 * Returns desired template name.
	 *
	 * @param object|null	$module_instance
	 *
	 * @return string
	 */
	public function get_tpl_name(object|null $module_instance): string
	{
		if ($module_instance === null || !isset($module_instance->tpl_name))
		{
			return '.html';
		}

		return (string) $module_instance->tpl_name . '.html';
	}

	/**
	 * Returns the desired page title.
	 *
	 * @param object|null	$module_instance
	 *
	 * @return string
	 */
	public function get_page_title(object|null $module_instance): string
	{
		if ($module_instance === null || !isset($module_instance->page_title))
		{
			return '';
		}

		$page_title = (string) $module_instance->page_title;

		if ($this->language->is_set($page_title))
		{
			$raw = $this->language->lang_raw($page_title);
			if (is_string($raw))
			{
				return $raw;
			}
		}

		return $page_title;
	}

	/**
	 * Display module page.
	 *
	 * @param object|null	$module_instance
	 * @param string		$page_title
	 * @param bool			$display_online_list
	 *
	 * @return void
	 */
	public function display(object|null $module_instance, string $page_title, bool $display_online_list = false): void
	{
		$is_admin = defined('IN_ADMIN') && !empty($this->user->data['session_admin']);

		// Generate the page
		if ($is_admin)
		{
			adm_page_header($page_title);
		}
		else
		{
			page_header($page_title, $display_online_list);
		}

		$this->template->set_filenames([
			'body'	=> $this->get_tpl_name($module_instance),
		]);

		if ($is_admin)
		{
			adm_page_footer();
		}
		else
		{
			page_footer();
		}
	}

	/**
	 * Format a module basename for URL query parameters (encoding backslashes as dashes).
	 *
	 * @param string	$basename
	 *
	 * @return string
	 */
	protected function get_module_identifier(string $basename): string
	{
		if (strpos($basename, '\\') === false)
		{
			return $basename;
		}

		return str_replace('\\', '-', $basename);
	}
}
