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

/**
 * Converts bans copied from phpBB 3.3.x to the format expected by the ban manager
 */
class ban_table_p3 extends container_aware_migration
{
	/** @var int Number of bans to process per step */
	protected const BATCH_SIZE = 500;

	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\ban_table_mode_index'
		];
	}

	public function update_data(): array
	{
		return [
			['custom', [[$this, 'convert_bans']]],
			['custom', [[$this, 'remove_unconverted_ip_bans']]],
		];
	}

	public function revert_data(): array
	{
		return [
			['custom', [[$this, 'revert_ip_ranges']]],
		];
	}

	/**
	 * Convert IP bans with wildcards to CIDR notation and email bans to lowercase
	 *
	 * @param mixed $last_ban_id ID of the last ban that was processed
	 * @return int|null ID of the last ban that was processed or null if all bans were processed
	 */
	public function convert_bans($last_ban_id): int|null
	{
		$sql = 'SELECT ban_id, ban_mode, ban_item, ban_end
			FROM ' . $this->table_prefix . 'bans
			WHERE ban_id > ' . (int) $last_ban_id . '
				AND ' . $this->db->sql_in_set('ban_mode', ['ip', 'email']) . '
				AND (ban_end = 0 OR ban_end >= ' . time() . ')
			ORDER BY ban_id';
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$bans = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($bans))
		{
			return null;
		}

		$converted_bans = [];
		foreach ($bans as $ban)
		{
			$item = $ban['ban_mode'] === 'ip' ? $this->convert_ip_wildcard($ban['ban_item']) : utf8_strtolower($ban['ban_item']);
			if ($item !== $ban['ban_item'])
			{
				$converted_bans[$ban['ban_mode']][] = [
					'id'	=> (int) $ban['ban_id'],
					'item'	=> $item,
					'end'	=> (int) $ban['ban_end'],
				];
			}
		}

		foreach ($converted_bans as $mode => $mode_bans)
		{
			$this->update_ban_items($mode, $mode_bans);
		}

		return (int) end($bans)['ban_id'];
	}

	/**
	 * Update items of the given bans. If there already is a ban for the
	 * same item, only the ban that lasts longer is kept.
	 *
	 * @param string $mode Ban mode
	 * @param array $bans Bans with their id, new item, and end
	 */
	protected function update_ban_items(string $mode, array $bans): void
	{
		// Get existing bans for the new items, e.g. if an IP range was banned again after the update
		$sql = 'SELECT ban_id, ban_item, ban_end
			FROM ' . $this->table_prefix . "bans
			WHERE ban_mode = '" . $this->db->sql_escape($mode) . "'
				AND " . $this->db->sql_in_set('ban_item', array_values(array_unique(array_column($bans, 'item'))));
		$result = $this->db->sql_query($sql);
		$existing_bans = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$existing_bans[$row['ban_item']] = ['id' => (int) $row['ban_id'], 'end' => (int) $row['ban_end']];
		}
		$this->db->sql_freeresult($result);

		$update_bans = $delete_ids = [];
		foreach ($bans as $ban)
		{
			$existing_ban = $existing_bans[$ban['item']] ?? null;
			if ($existing_ban !== null)
			{
				if ($existing_ban['end'] === 0 || ($ban['end'] !== 0 && $existing_ban['end'] >= $ban['end']))
				{
					$delete_ids[] = $ban['id'];
					continue;
				}

				$delete_ids[] = $existing_ban['id'];
				unset($update_bans[$existing_ban['id']]);
			}

			$existing_bans[$ban['item']] = $ban;
			$update_bans[$ban['id']] = $ban['item'];
		}

		foreach ($update_bans as $ban_id => $item)
		{
			$this->update_ban_item($ban_id, $item);
		}

		$this->delete_bans($delete_ids);
	}

	/**
	 * Update item of a single ban
	 *
	 * @param int $ban_id Ban ID
	 * @param string $item New ban item
	 */
	protected function update_ban_item(int $ban_id, string $item): void
	{
		$sql = 'UPDATE ' . $this->table_prefix . "bans
			SET ban_item = '" . $this->db->sql_escape($item) . "'
			WHERE ban_id = " . $ban_id;
		$this->db->sql_query($sql);
	}

	/**
	 * Delete bans with the given IDs
	 *
	 * @param int[] $ban_ids Ban IDs
	 */
	protected function delete_bans(array $ban_ids): void
	{
		foreach (array_chunk($ban_ids, self::BATCH_SIZE) as $chunk)
		{
			$sql = 'DELETE FROM ' . $this->table_prefix . 'bans
				WHERE ' . $this->db->sql_in_set('ban_id', $chunk);
			$this->db->sql_query($sql);
		}
	}

	/**
	 * Remove IP bans with wildcards that could not be converted to CIDR
	 * notation, as they have no effect, and list them in the admin log
	 */
	public function remove_unconverted_ip_bans(): void
	{
		$sql = 'SELECT ban_id, ban_item, ban_end
			FROM ' . $this->table_prefix . "bans
			WHERE ban_mode = 'ip'
			ORDER BY ban_id";
		$result = $this->db->sql_query($sql);

		$current_time = time();
		$ban_ids = $unconverted_ips = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			// Wildcards are checked here as not all databases can search for a literal asterisk, e.g. SQLite
			if (!str_contains($row['ban_item'], '*'))
			{
				continue;
			}

			$ban_ids[] = (int) $row['ban_id'];

			// Bans that have already expired do not have to be added again
			if (!$row['ban_end'] || $row['ban_end'] >= $current_time)
			{
				$unconverted_ips[] = $row['ban_item'];
			}
		}
		$this->db->sql_freeresult($result);

		if (!empty($unconverted_ips))
		{
			$this->container->get('log')->add('admin', ANONYMOUS, '', 'LOG_BAN_IP_NOT_CONVERTED', false, [implode(', ', $unconverted_ips)]);
		}

		$this->delete_bans($ban_ids);
	}

	/**
	 * Convert IP ranges in CIDR notation back to IP bans with wildcards
	 *
	 * @param mixed $last_ban_id ID of the last ban that was processed
	 * @return int|null ID of the last ban that was processed or null if all bans were processed
	 */
	public function revert_ip_ranges($last_ban_id): int|null
	{
		$sql = 'SELECT ban_id, ban_item
			FROM ' . $this->table_prefix . 'bans
			WHERE ban_id > ' . (int) $last_ban_id . "
				AND ban_mode = 'ip'
			ORDER BY ban_id";
		$result = $this->db->sql_query_limit($sql, self::BATCH_SIZE);
		$bans = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		if (empty($bans))
		{
			return null;
		}

		foreach ($bans as $ban)
		{
			$item = $this->convert_ip_range($ban['ban_item']);
			if ($item !== $ban['ban_item'])
			{
				$this->update_ban_item((int) $ban['ban_id'], $item);
			}
		}

		return (int) end($bans)['ban_id'];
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
	 * Ranges such as 10.0.0.0/28 won't be enforced after a revert.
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
}
