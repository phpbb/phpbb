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

class ban_table_mode_index extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\ban_table_p2',
		];
	}

	public function update_schema(): array
	{
		return [
			'add_index'	=> [
				$this->table_prefix . 'bans'	=> [
					'ban_mode'	=> ['ban_mode'],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_keys'	=> [
				$this->table_prefix . 'bans'	=> [
					'ban_mode',
				],
			],
		];
	}
}
