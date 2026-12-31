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

use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\db\driver\driver_interface as db_interface;

/**
 * Loads and caches raw module rows and their parent maps.
 */
class repository
{
	/** @var cache_interface */
	protected $cache;

	/** @var db_interface */
	protected $db;

	/** @var string */
	protected $modules_table;

	/**
	 * Constructor
	 *
	 * @param cache_interface	$cache			Cache driver
	 * @param db_interface		$db				Database driver
	 * @param string			$modules_table	Modules table name
	 */
	public function __construct(cache_interface $cache, db_interface $db, string $modules_table)
	{
		$this->cache = $cache;
		$this->db = $db;
		$this->modules_table = $modules_table;
	}

	/**
	 * Sanitise module class name for cache key, query, and path usage.
	 *
	 * @param string	$module_class
	 *
	 * @return string
	 */
	public function sanitize_class(string $module_class): string
	{
		return str_replace(['.', '/', '\\'], '', basename($module_class));
	}

	/**
	 * Get cached module list and parent map for a module class.
	 *
	 * @param string	$module_class	Module class (e.g. acp, mcp, ucp)
	 *
	 * @return array<string, mixed>
	 * @psalm-return array{modules: array<int, array<string, mixed>>, parents: array<int, array<int, mixed>>}
	 */
	public function get_modules(string $module_class): array
	{
		$module_class = $this->sanitize_class($module_class);
		$cache_key = '_modules_' . $module_class;

		// Get cached modules
		$module_cache = $this->cache->get($cache_key);
		if ($module_cache === false)
		{
			$sql = 'SELECT *
				FROM ' . $this->modules_table . "
				WHERE module_class = '" . $this->db->sql_escape($module_class) . "'
				ORDER BY left_id ASC";
			$result = $this->db->sql_query($sql);

			$rows = [];
			while ($row = $this->db->sql_fetchrow($result))
			{
				$rows[(int) $row['module_id']] = $row;
			}
			$this->db->sql_freeresult($result);

			$module_cache = [
				'modules'	=> [],
				'parents'	=> [],
			];
			foreach ($rows as $module_id => $row)
			{
				$module_cache['modules'][] = $row;
				$module_cache['parents'][$module_id] = $this->get_parents(
					(int) $row['parent_id'],
					(int) $row['left_id'],
					(int) $row['right_id'],
					$rows
				);
			}

			$this->cache->put($cache_key, $module_cache);
		}

		if (!is_array($module_cache) || !isset($module_cache['modules'], $module_cache['parents']) || !is_array($module_cache['modules']) || !is_array($module_cache['parents']))
		{
			return [
				'modules'	=> [],
				'parents'	=> [],
			];
		}

		/** @var array{modules: array<int, array<string, mixed>>, parents: array<int, array<int, mixed>>} $module_cache */
		return $module_cache;
	}

	/**
	 * Get parent map for a module row from its nested-set bounds.
	 *
	 * @param int								$parent_id
	 * @param int								$left_id
	 * @param int								$right_id
	 * @param array<int, array<string, mixed>>	$all_parents
	 *
	 * @return array<int, mixed>
	 */
	public function get_parents(int $parent_id, int $left_id, int $right_id, array $all_parents): array
	{
		$parents = [];

		if ($parent_id > 0)
		{
			foreach ($all_parents as $module_id => $row)
			{
				if ((int) $row['left_id'] < $left_id && (int) $row['right_id'] > $right_id)
				{
					$parents[(int) $module_id] = $row['parent_id'];
				}

				if ((int) $row['left_id'] > $left_id)
				{
					break;
				}
			}
		}

		return $parents;
	}
}
