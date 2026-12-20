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

use phpbb\db\migration\migration;

class ban_table_p1 extends migration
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
			['custom', [[$this, 'log_unconverted_ip_bans']]],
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
		$current_time = time();
		$exclusions = $this->get_exclusions();
		while ($row = $this->db->sql_fetchrow($result))
		{
			$processed_rows++;

			if ($row['ban_exclude'])
			{
				continue;
			}

			// Skip bans that have already expired
			if ($row['ban_end'] > 0 && $row['ban_end'] < $current_time)
			{
				continue;
			}

			$row['ban_userid'] = (int) $row['ban_userid'];
			$item = $mode = '';
			if ($row['ban_ip'] !== '')
			{
				$mode = 'ip';
				$item = $this->convert_ip_wildcard($row['ban_ip']);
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

			// Skip empty items and IP bans with wildcards that can't be converted to CIDR notation
			if ($mode === '' || $item === '' || ($mode === 'ip' && str_contains($item, '*')))
			{
				continue;
			}

			// Ban exclusions are no longer supported, skip bans that were overridden by an exclusion
			if (in_array($mode === 'email' ? strtolower($item) : (string) $item, $exclusions[$mode], true))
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
	 * Get ban exclusions of phpBB 3.3.x that have not expired yet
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
				AND (ban_end = 0 OR ban_end >= ' . time() . ')';
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			if ($row['ban_ip'] !== '')
			{
				$exclusions['ip'][] = $this->convert_ip_wildcard($row['ban_ip']);
			}
			else if ($row['ban_email'] !== '')
			{
				$exclusions['email'][] = strtolower($row['ban_email']);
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

		$sql = 'INSERT INTO ' . $this->table_prefix . 'log ' . $this->db->sql_build_array('INSERT', [
			'log_type'		=> LOG_ADMIN,
			'user_id'		=> ANONYMOUS,
			'log_ip'		=> '',
			'log_time'		=> time(),
			'log_operation'	=> 'LOG_BAN_EXCLUSIONS_REMOVED',
			'log_data'		=> serialize([implode(', ', $exclusions)]),
		]);
		$this->db->sql_query($sql);
	}

	/**
	 * Add admin log entry listing the IP bans with wildcards that could not
	 * be converted to CIDR notation and were therefore not converted
	 */
	public function log_unconverted_ip_bans(): void
	{
		$sql = 'SELECT ban_ip
			FROM ' . $this->table_prefix . 'banlist
			WHERE ban_exclude = 0
				AND ban_userid = 0
				AND (ban_end = 0 OR ban_end >= ' . time() . ')
			ORDER BY ban_id';
		$result = $this->db->sql_query($sql);

		$unconverted_ips = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			// Wildcards are checked here as not all databases can search for a literal asterisk, e.g. SQLite
			if (str_contains($this->convert_ip_wildcard((string) $row['ban_ip']), '*'))
			{
				$unconverted_ips[] = $row['ban_ip'];
			}
		}
		$this->db->sql_freeresult($result);

		if (empty($unconverted_ips))
		{
			return;
		}

		$sql = 'INSERT INTO ' . $this->table_prefix . 'log ' . $this->db->sql_build_array('INSERT', [
			'log_type'		=> LOG_ADMIN,
			'user_id'		=> ANONYMOUS,
			'log_ip'		=> '',
			'log_time'		=> time(),
			'log_operation'	=> 'LOG_BAN_IP_NOT_CONVERTED',
			'log_data'		=> serialize([implode(', ', $unconverted_ips)]),
		]);
		$this->db->sql_query($sql);
	}

	/**
	 * Convert IP bans with trailing wildcards of phpBB 3.3.x to CIDR notation,
	 * e.g. 192.168.1.* to 192.168.1.0/24 or 2001:db8:* to 2001:db8::/32.
	 * Bans that can't be converted are returned unchanged.
	 *
	 * @param string $ip IP ban as stored in phpBB 3.3.x
	 * @return string IP ban in CIDR notation if it contained wildcards
	 */
	protected function convert_ip_wildcard(string $ip): string
	{
		if (!str_contains($ip, '*'))
		{
			return $ip;
		}

		$is_ipv6 = str_contains($ip, ':');
		if ($is_ipv6 && str_contains($ip, '::'))
		{
			// Wildcards in combination with shortened IPv6 addresses are ambiguous
			return $ip;
		}

		$parts = explode($is_ipv6 ? ':' : '.', $ip);
		$max_parts = $is_ipv6 ? 8 : 4;
		$wildcard_position = array_search('*', $parts, true);

		if (count($parts) > $max_parts || $wildcard_position === false || $wildcard_position === 0 || $parts[0] === '')
		{
			return $ip;
		}

		$fixed_parts = array_slice($parts, 0, $wildcard_position);
		$wildcard_parts = array_slice($parts, $wildcard_position);

		// Only trailing wildcards replacing complete parts of the IP can be converted
		if (count(array_unique($wildcard_parts)) !== 1)
		{
			return $ip;
		}

		$address = $is_ipv6 ? implode(':', $fixed_parts) . '::' : implode('.', array_pad($fixed_parts, 4, '0'));
		if (!filter_var($address, FILTER_VALIDATE_IP))
		{
			return $ip;
		}

		return $address . '/' . (count($fixed_parts) * ($is_ipv6 ? 16 : 8));
	}

	/**
	 * Convert IP ranges in CIDR notation to IP bans with trailing wildcards
	 * of phpBB 3.3.x, e.g. 192.168.1.0/24 to 192.168.1.*.
	 * Ranges that can't be represented by wildcards are returned unchanged.
	 *
	 * @param string $ip IP or IP range in CIDR notation
	 * @return string IP ban as stored in phpBB 3.3.x
	 */
	protected function convert_ip_range(string $ip): string
	{
		if (!str_contains($ip, '/'))
		{
			return $ip;
		}

		[$address, $prefix_length] = explode('/', $ip, 2);
		$prefix_length = (int) $prefix_length;

		$is_ipv6 = str_contains($address, ':');
		$part_length = $is_ipv6 ? 16 : 8;
		$max_prefix_length = $is_ipv6 ? 128 : 32;

		if ($prefix_length === $max_prefix_length)
		{
			return $address;
		}

		$packed_address = filter_var($address, FILTER_VALIDATE_IP) ? inet_pton($address) : false;
		if ($packed_address === false || $prefix_length <= 0 || $prefix_length > $max_prefix_length || $prefix_length % $part_length !== 0)
		{
			return $ip;
		}

		$parts = $is_ipv6 ? array_map('dechex', unpack('n*', $packed_address)) : unpack('C*', $packed_address);
		$fixed_parts = array_slice($parts, 0, intdiv($prefix_length, $part_length));

		return implode($is_ipv6 ? ':' : '.', $fixed_parts) . ($is_ipv6 ? ':*' : '.*');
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

			if ($row['ban_mode'] === 'ip')
			{
				$row['ban_item'] = $this->convert_ip_range($row['ban_item']);
			}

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
