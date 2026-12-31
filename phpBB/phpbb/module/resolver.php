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

use phpbb\auth\auth as phpbb_auth;
use phpbb\request\request_interface;
use phpbb\user;

/**
 * Resolves active modules and answers module availability and display queries.
 */
class resolver
{
	/** @var phpbb_auth */
	protected $auth;

	/** @var request_interface */
	protected $request;

	/** @var user */
	protected $user;

	/**
	 * Constructor
	 *
	 * @param phpbb_auth		$auth		Auth object
	 * @param request_interface	$request	Request object
	 * @param user				$user		User object
	 */
	public function __construct(phpbb_auth $auth, request_interface $request, user $user)
	{
		$this->auth = $auth;
		$this->request = $request;
		$this->user = $user;
	}

	/**
	 * Resolve the active module row from the formatted module list.
	 *
	 * @param string							$module_class	Module class (acp, mcp, ucp)
	 * @param array<int, array<string, mixed>>	$modules		Formatted module rows
	 * @param array<int, array<int, mixed>>		$parents		Precomputed parent map indexed by module_id
	 * @param bool|int|string|null				$id				Requested module ID or basename
	 * @param bool|string|null					$mode			Requested module mode
	 *
	 * @return array<string, mixed>|null
	 * @psalm-return array{row_id: int, module: array<string, mixed>, parents: array<int, mixed>}|null
	 */
	public function resolve_active(
		string $module_class,
		array $modules,
		array $parents = [],
		bool|int|string|null $id = false,
		bool|string|null $mode = false
	): array|null
	{
		$icat = false;
		$id = ($id === null) ? false : $id;
		$mode = ($mode === null) ? false : $mode;

		$request_icat = (string) $this->request->variable('icat', '');
		if ($request_icat !== '')
		{
			$icat = $id;
			$id = $request_icat;
		}

		// Restore the backslashes in class names
		if (is_string($id) && strpos($id, '-') !== false)
		{
			$id = str_replace('-', '\\', $id);
		}
		if (is_string($icat) && strpos($icat, '-') !== false)
		{
			$icat = str_replace('-', '\\', $icat);
		}

		if ($id && !is_numeric($id) && !$this->is_full_class((string) $id))
		{
			$id = $module_class . '_' . $id;
		}

		// Fallback to acp main page for special test permission mode
		if ($module_class === 'acp' && !empty($this->user->data['user_perm_from']) && $this->auth->acl_get('a_switchperm'))
		{
			$id = '';
			$mode = '';
			$icat = false;
		}

		$category = false;
		foreach ($modules as $row_id => $item_ary)
		{
			$item_id = (int) ($item_ary['id'] ?? 0);
			$item_parent = (int) ($item_ary['parent'] ?? 0);
			$item_name = (string) ($item_ary['name'] ?? '');
			$item_mode = (string) ($item_ary['mode'] ?? '');
			$is_cat = !empty($item_ary['cat']);
			$is_displayed = !empty($item_ary['display']);

			$id_str = ($id === false || $id === true) ? '' : (string) $id;
			$mode_str = ($mode === false || $mode === true) ? '' : (string) $mode;

			$matches_id = $id_str !== '' && (
				$item_name === $id_str
				|| $item_name === $module_class . '_' . $id_str
				|| (is_numeric($id_str) && $item_id === (int) $id_str)
			);

			// If this is a module and it's selected, active
			// If this is a category and the module is the first within it, active
			// If this is a module and no mode selected, select first mode
			// If no category or module selected, go active for first module in first category
			if (
				($matches_id && (($item_mode == $mode_str && !$is_cat) || ($icat && $is_cat))) ||
				($category !== false && $item_parent === $category && !$is_cat && !$icat && $is_displayed) ||
				($matches_id && !$mode_str && !$is_cat) ||
				(!$id_str && !$mode_str && !$is_cat && $is_displayed)
			)
			{
				if ($is_cat)
				{
					$id = $icat;
					$icat = false;

					continue;
				}

				/** @var array<int, mixed> $active_parents */
				$active_parents = isset($parents[$item_id]) && is_array($parents[$item_id])
					? $parents[$item_id]
					: [];

				return [
					'row_id'	=> $row_id,
					'module'	=> $item_ary,
					'parents'	=> $active_parents,
				];
			}
			else if (($is_cat && $id_str !== '' && is_numeric($id_str) && $item_id === (int) $id_str) || ($category !== false && $item_parent === $category && $is_cat))
			{
				$category = $item_id;
			}
		}

		return null;
	}

	/**
	 * Check if a certain main module is accessible/loaded.
	 *
	 * @param string							$module_class		Module class (acp, mcp, ucp)
	 * @param array<int, array<string, mixed>>	$modules			Formatted module rows
	 * @param string							$module_basename	Module basename (short or full)
	 * @param bool|string|null					$module_mode		Optional mode to check
	 *
	 * @return bool
	 */
	public function is_loaded(
		string $module_class,
		array $modules,
		string $module_basename,
		bool|string|null $module_mode = false
	): bool
	{
		if (!$this->is_full_class($module_basename))
		{
			$module_basename = $module_class . '_' . $module_basename;
		}

		$loaded_cache = [];
		foreach ($modules as $row)
		{
			$name = (string) ($row['name'] ?? '');
			if (!$name)
			{
				continue;
			}

			if (!isset($loaded_cache[$name]))
			{
				$loaded_cache[$name] = [];
			}

			$mode = (string) ($row['mode'] ?? '');
			if (!$mode)
			{
				continue;
			}

			$loaded_cache[$name][$mode] = true;
		}

		if ($module_mode === false || $module_mode === null)
		{
			return isset($loaded_cache[$module_basename]);
		}

		return !empty($loaded_cache[(string) $module_basename][(string) $module_mode]);
	}

	/**
	 * Check if a module is active (present and displayed).
	 *
	 * @param string							$module_class	Module class (acp, mcp, ucp)
	 * @param array<int, array<string, mixed>>	$modules		Formatted module rows
	 * @param bool|int|string|null				$id				Module ID or basename
	 * @param bool|string|null					$mode			Optional mode to check
	 *
	 * @return bool
	 */
	public function is_active(
		string $module_class,
		array $modules,
		bool|int|string|null $id,
		bool|string|null $mode = false
	): bool
	{
		if ($id === false || $id === null || $id === true)
		{
			return false;
		}

		$id_str = (string) $id;
		$mode = ($mode === null) ? false : $mode;

		foreach ($modules as $item_ary)
		{
			$item_name = (string) ($item_ary['name'] ?? '');
			$item_id = (int) ($item_ary['id'] ?? 0);
			$matches_id = $item_name === $id_str
				|| $item_name === $module_class . '_' . $id_str
				|| (is_numeric($id_str) && $item_id === (int) $id_str);

			if ($matches_id && !empty($item_ary['display']))
			{
				if ($mode === false || (string) $mode === (string) ($item_ary['mode'] ?? ''))
				{
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Toggle whether matching module rows will be displayed or not.
	 *
	 * @param string							$module_class	Module class (acp, mcp, ucp)
	 * @param array<int, array<string, mixed>>	$modules		Formatted module rows
	 * @param bool|int|string|null				$id				Module ID or basename
	 * @param bool|string|null					$mode			Optional mode filter
	 * @param bool								$display		Display flag
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function set_display(
		string $module_class,
		array $modules,
		bool|int|string|null $id,
		bool|string|null $mode = false,
		bool $display = true
	): array
	{
		if ($id === false || $id === null || $id === true)
		{
			return $modules;
		}

		$id_str = (string) $id;
		foreach ($modules as $row_id => $item_ary)
		{
			$item_name = (string) ($item_ary['name'] ?? '');
			$item_id = (int) ($item_ary['id'] ?? 0);
			$matches = $item_name === $id_str
				|| $item_name === $module_class . '_' . $id_str
				|| (is_numeric($id_str) && $item_id === (int) $id_str);

			if ($matches && (!$mode || (string) ($item_ary['mode'] ?? '') === (string) $mode))
			{
				$modules[$row_id]['display'] = (int) $display;
			}
		}

		return $modules;
	}

	/**
	 * Append extra URL parameter to the currently active module row.
	 *
	 * @param array<int, array<string, mixed>>	$modules		Formatted module rows
	 * @param int								$active_row_id	Index of the active row in $modules
	 * @param string							$url_extra		Extra URL parameters (e.g. '&amp;u=5')
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function adjust_url(array $modules, int $active_row_id, string $url_extra): array
	{
		if (empty($modules[$active_row_id]) || $url_extra === '')
		{
			return $modules;
		}

		$current = (string) ($modules[$active_row_id]['url_extra'] ?? '');

		// We check for the same url_extra in $row['url_extra'] to overcome doubled additions...
		if (strpos($current, $url_extra) === false)
		{
			$modules[$active_row_id]['url_extra'] = $current . $url_extra;
		}

		return $modules;
	}

	/**
	 * Checks whether the given module basename is a correct class name.
	 *
	 * @param string	$basename	A module basename
	 *
	 * @return bool
	 */
	protected function is_full_class(string $basename): bool
	{
		return strpos($basename, '\\') !== false || (bool) preg_match('/^(ucp|mcp|acp)_/', $basename);
	}
}
