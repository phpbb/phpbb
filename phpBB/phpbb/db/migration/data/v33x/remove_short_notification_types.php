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

/**
 * Remove notification types which were added with their short name by passing
 * that short name to the notification manager. No notifications use them.
 */
class remove_short_notification_types extends \phpbb\db\migration\migration
{
	public static function depends_on()
	{
		return ['\phpbb\db\migration\data\v33x\v3320'];
	}

	public function update_data()
	{
		return [
			['custom', [[$this, 'remove_short_notification_types']]],
		];
	}

	public function remove_short_notification_types()
	{
		$short_names = [
			'post_in_queue',
			'quote',
			'report_pm',
			'report_post',
			'topic',
			'topic_in_queue',
		];

		$sql = 'DELETE FROM ' . $this->table_prefix . 'notification_types
			WHERE ' . $this->db->sql_in_set('notification_type_name', $short_names);
		$this->db->sql_query($sql);
	}
}
