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

namespace phpbb\db\migration\data\v33x;

use phpbb\db\migration\migration;

class add_user_group_auth_lookup_index extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v33x\v3320',
		];
	}

	public function update_schema(): array
	{
		return [
			'add_index' => [
				$this->table_prefix . 'user_group' => [
					'auth_lookup' => ['group_id', 'user_pending', 'group_leader', 'user_id'],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_keys' => [
				$this->table_prefix . 'user_group' => [
					'auth_lookup',
				],
			],
		];
	}
}
