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

class extend_confirm_key_length extends \phpbb\db\migration\migration
{
	static public function depends_on()
	{
		return [
			'\phpbb\db\migration\data\v33x\v3319'
		];
	}

	public function update_schema(): array
	{
		return [
			'change_columns'	=> [
				$this->table_prefix . 'users'	=> [
					'user_last_confirm_key'	=> ['VCHAR:32', ''],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'change_columns'	=> [
				$this->table_prefix . 'users'	=> [
					'user_last_confirm_key'	=> ['VCHAR:10', ''],
				],
			],
		];
	}
}
