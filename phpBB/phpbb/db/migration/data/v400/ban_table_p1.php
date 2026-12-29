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

namespace phpbb\db\migration\data\v400;

use phpbb\db\migration\container_aware_migration;

class ban_table_p1 extends container_aware_migration
{
	public static function depends_on(): array
	{
		return ['\phpbb\db\migration\data\v320\default_data_type_ids'];
	}

	public function update_schema(): array
	{
		return [
			'add_tables'	=> [
				$this->table_prefix . 'bans'	=> [
					'COLUMNS'		=> [
						'ban_id'				=> ['ULINT', null, 'auto_increment'],
						'ban_userid'			=> ['ULINT', 0],
						'ban_mode'				=> ['VCHAR', ''],
						'ban_item'				=> ['STEXT_UNI', ''],
						'ban_start'				=> ['TIMESTAMP', 0],
						'ban_end'				=> ['TIMESTAMP', 0],
						'ban_reason'			=> ['VCHAR_UNI', ''],
						'ban_reason_display'	=> ['VCHAR_UNI', ''],
					],
					'PRIMARY_KEY'	=> 'ban_id',
					'KEYS'			=> [
						'ban_userid'	=> ['INDEX', 'ban_userid'],
						'ban_end'	=> ['INDEX', 'ban_end'],
					],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_tables'	=> [
				$this->table_prefix . 'bans',
			],
		];
	}

	public function update_data(): array
	{
		return [
			['custom', [[$this, 'old_to_new']]],
			['custom', [[$this, 'log_removed_exclusions']]],
		];
	}

	public function revert_data(): array
	{
		return [
			['custom', [[$this, 'new_to_old']]],
		];
	}

	public function old_to_new($start)
	{
		$start = (int) $start;
		$limit = 500;
		$processed_rows = 0;

		$sql = 'SELECT *
			FROM ' . $this->table_prefix . 'banlist
			ORDER BY ban_id';
		$result = $this->db->sql_query_limit($sql, $limit, $start);

		$bans = [];
		$exclusions = $this->get_exclusions();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$processed_rows++;

			if ($row['ban_exclude'])
			{
				continue;
			}

			$row['ban_userid'] = (int) $row['ban_userid'];
			$item = $mode = '';
			if ($row['ban_ip'] !== '')
			{
				$mode = 'ip';
				$item = $row['ban_ip'];
			}
			else if ($row['ban_email'] !== '')
			{
				$mode = 'email';
				$item = $row['ban_email'];
			}
			else if ($row['ban_userid'] !== 0)
			{
				$mode = 'user';
				$item = $row['ban_userid'];
			}

			if ($mode === '' || $item === '')
			{
				continue;
			}

			// Ban exclusions are no longer supported, skip bans that were overridden by an exclusion
			if (in_array($mode === 'email' ? utf8_strtolower($item) : (string) $item, $exclusions[$mode], true))
			{
				continue;
			}

			$bans[] = [
				'ban_mode'				=> $mode,
				'ban_userid'			=> $row['ban_userid'],
				'ban_item'				=> $item,
				'ban_start'				=> $row['ban_start'],
				'ban_end'				=> $row['ban_end'],
				'ban_reason'			=> $row['ban_reason'],
				'ban_reason_display'	=> $row['ban_give_reason'],
			];
		}
		$this->db->sql_freeresult($result);

		if ($processed_rows > 0)
		{
			$this->db->sql_multi_insert($this->table_prefix . 'bans', $bans);
		}
		else if ($processed_rows < $limit)
		{
			return;
		}

		return $limit + $start;
	}

	/**
	 * Get ban exclusions of phpBB 3.3.x that are permanent
	 *
	 * @return array Excluded items grouped by ban mode
	 */
	protected function get_exclusions(): array
	{
		$exclusions = [
			'ip'	=> [],
			'email'	=> [],
			'user'	=> [],
		];

		$sql = 'SELECT ban_userid, ban_ip, ban_email
			FROM ' . $this->table_prefix . 'banlist
			WHERE ban_exclude = 1
				AND ban_end = 0';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			if ($row['ban_ip'] !== '')
			{
				$exclusions['ip'][] = $row['ban_ip'];
			}
			else if ($row['ban_email'] !== '')
			{
				$exclusions['email'][] = utf8_strtolower($row['ban_email']);
			}
			else if ((int) $row['ban_userid'] !== 0)
			{
				$exclusions['user'][] = (string) $row['ban_userid'];
			}
		}
		$this->db->sql_freeresult($result);

		return $exclusions;
	}

	/**
	 * Add admin log entry listing the ban exclusions that were removed,
	 * as ban exclusions are no longer supported
	 */
	public function log_removed_exclusions(): void
	{
		$sql_array = [
			'SELECT'	=> 'b.ban_ip, b.ban_email, b.ban_userid, u.username',
			'FROM'		=> [
				$this->table_prefix . 'banlist'	=> 'b',
			],
			'LEFT_JOIN'	=> [
				[
					'FROM'	=> [$this->table_prefix . 'users' => 'u'],
					'ON'	=> 'u.user_id = b.ban_userid AND b.ban_userid <> 0',
				],
			],
			'WHERE'		=> 'b.ban_exclude = 1
				AND (b.ban_end = 0 OR b.ban_end >= ' . time() . ')',
			'ORDER_BY'	=> 'b.ban_id',
		];
		$sql = $this->db->sql_build_query('SELECT', $sql_array);
		$result = $this->db->sql_query($sql);

		$exclusions = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			if ($row['ban_ip'] !== '')
			{
				$exclusions[] = $row['ban_ip'];
			}
			else if ($row['ban_email'] !== '')
			{
				$exclusions[] = $row['ban_email'];
			}
			else if ((int) $row['ban_userid'] !== 0)
			{
				$exclusions[] = !empty($row['username']) ? $row['username'] : $row['ban_userid'];
			}
		}
		$this->db->sql_freeresult($result);

		if (empty($exclusions))
		{
			return;
		}

		$this->container->get('log')->add('admin', ANONYMOUS, '', 'LOG_BAN_EXCLUSIONS_REMOVED', false, [implode(', ', $exclusions)]);
	}

	public function new_to_old($start)
	{
		$start = (int) $start;
		$limit = 500;
		$processed_rows = 0;

		$sql = 'SELECT *
			FROM ' . $this->table_prefix . 'bans
			ORDER BY ban_id';
		$result = $this->db->sql_query_limit($sql, $limit, $start);

		// Maximum length of the ban item per mode in the old banlist table
		$max_item_length = ['ip' => 40, 'email' => 100, 'user' => PHP_INT_MAX];

		$bans = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$processed_rows++;

			// Skip bans that can't be stored in the old banlist table, e.g. bans of other modes or long IPv6 ranges
			if (!isset($max_item_length[$row['ban_mode']]) || utf8_strlen($row['ban_item']) > $max_item_length[$row['ban_mode']])
			{
				continue;
			}

			$bans[] = [
				'ban_userid'		=> (int) $row['ban_userid'],
				'ban_ip'			=> ($row['ban_mode'] === 'ip') ? $row['ban_item'] : '',
				'ban_email'			=> ($row['ban_mode'] === 'email') ? $row['ban_item'] : '',
				'ban_start'			=> $row['ban_start'],
				'ban_end'			=> $row['ban_end'],
				'ban_exclude'		=> false,
				'ban_reason'		=> $row['ban_reason'],
				'ban_give_reason'	=> $row['ban_reason_display'],
			];
		}
		$this->db->sql_freeresult($result);

		if ($processed_rows > 0)
		{
			$this->db->sql_multi_insert($this->table_prefix . 'banlist', $bans);
		}
		else if ($processed_rows < $limit)
		{
			return;
		}

		return $limit + $start;
	}
}
