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

class add_user_delete_indexes extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return [
			'\phpbb\db\migration\data\v30x\release_3_0_0',
			'\phpbb\db\migration\data\v310\softdelete_p1',
			'\phpbb\db\migration\data\v33x\v3320',
		];
	}

	public function update_schema()
	{
		return [
			'add_index' => [
				$this->table_prefix . 'posts' => [
					'post_edit_user'	=> ['post_edit_user'],
					'post_delete_user'	=> ['post_delete_user'],
				],
				$this->table_prefix . 'topics' => [
					'topic_delete_user'	=> ['topic_delete_user'],
				],
				$this->table_prefix . 'privmsgs' => [
					'message_edit_user'	=> ['message_edit_user'],
				],
			],
		];
	}

	public function revert_schema()
	{
		return [
			'drop_keys' => [
				$this->table_prefix . 'posts' => [
					'post_edit_user',
					'post_delete_user',
				],
				$this->table_prefix . 'topics' => [
					'topic_delete_user',
				],
				$this->table_prefix . 'privmsgs' => [
					'message_edit_user',
				],
			],
		];
	}
}
