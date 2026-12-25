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

/**
* Viewing an item in the MCP or UCP marks its board notification read
*
* @group functional
*/
class phpbb_functional_notification_mcp_test extends phpbb_functional_test_case
{
	const USERNAME = 'notification-mcp-user';

	public function test_report_post_details()
	{
		$this->create_user(self::USERNAME);
		// Posts of newly registered users can be put into the moderation queue
		$this->add_user_group('NEWLY_REGISTERED', [self::USERNAME]);

		$this->login();
		$topic = $this->create_topic(2, 'Notification MCP topic', 'Notification MCP first post');
		$reply = $this->create_post(2, $topic['topic_id'], 'Re: Notification MCP topic', 'Notification MCP reply');
		$this->logout();

		$this->login(self::USERNAME);
		$this->report("app.php/post/{$topic['post_id']}/report");
		$this->report("app.php/post/{$reply['post_id']}/report");
		$this->logout();

		$this->login();

		// By post ID, as linked from the notification
		$this->assert_marked_read(
			'notification.type.report_post',
			$topic['post_id'],
			"mcp.php?i=reports&mode=report_details&p={$topic['post_id']}"
		);

		// By report ID, as linked from the list of reports
		$sql = 'SELECT report_id
			FROM ' . REPORTS_TABLE . '
			WHERE post_id = ' . (int) $reply['post_id'];
		$result = $this->get_db()->sql_query($sql);
		$report_id = (int) $this->get_db()->sql_fetchfield('report_id');
		$this->get_db()->sql_freeresult($result);

		$this->assert_marked_read(
			'notification.type.report_post',
			$reply['post_id'],
			"mcp.php?i=reports&mode=report_details&r={$report_id}"
		);

		// The board is shared with the other tests, so don't leave reports behind
		$this->delete_report("mcp.php?i=reports&mode=report_details&p={$topic['post_id']}");
		$this->delete_report("mcp.php?i=reports&mode=report_details&r={$report_id}");
	}

	public function test_report_pm_details()
	{
		$sql = 'SELECT user_id
			FROM ' . USERS_TABLE . "
			WHERE username_clean = '" . $this->get_db()->sql_escape(self::USERNAME) . "'";
		$result = $this->get_db()->sql_query($sql);
		$user_id = (int) $this->get_db()->sql_fetchfield('user_id');
		$this->get_db()->sql_freeresult($result);

		$this->login();
		$message_id = $this->create_private_message('Notification MCP message', 'Notification MCP message', [$user_id]);
		$this->logout();

		$this->login(self::USERNAME);
		$this->report("app.php/pm/{$message_id}/report");
		$this->logout();

		$sql = 'SELECT report_id
			FROM ' . REPORTS_TABLE . '
			WHERE pm_id = ' . (int) $message_id;
		$result = $this->get_db()->sql_query($sql);
		$report_id = (int) $this->get_db()->sql_fetchfield('report_id');
		$this->get_db()->sql_freeresult($result);

		$this->login();
		$this->assert_marked_read(
			'notification.type.report_pm',
			$message_id,
			"mcp.php?i=pm_reports&mode=pm_report_details&r={$report_id}"
		);

		$this->delete_report("mcp.php?i=pm_reports&mode=pm_report_details&r={$report_id}");
	}

	public function test_queue_details()
	{
		$this->login(self::USERNAME);
		$this->create_topic(2, 'Notification MCP queued topic', 'Notification MCP queued topic', [], 'POST_STORED_MOD');

		// Skip the flood interval between the two posts
		$sql = 'UPDATE ' . USERS_TABLE . "
			SET user_lastpost_time = 0
			WHERE username_clean = '" . $this->get_db()->sql_escape(self::USERNAME) . "'";
		$this->get_db()->sql_query($sql);

		$this->create_post(2, 1, 'Re: Welcome to phpBB3', 'Notification MCP queued reply', [], 'POST_STORED_MOD');
		$this->logout();

		$sql = 'SELECT topic_id
			FROM ' . TOPICS_TABLE . "
			WHERE topic_title = 'Notification MCP queued topic'";
		$result = $this->get_db()->sql_query($sql);
		$topic_id = (int) $this->get_db()->sql_fetchfield('topic_id');
		$this->get_db()->sql_freeresult($result);

		$sql = 'SELECT post_id
			FROM ' . POSTS_TABLE . "
			WHERE post_text LIKE '%Notification MCP queued reply%'";
		$result = $this->get_db()->sql_query($sql);
		$post_id = (int) $this->get_db()->sql_fetchfield('post_id');
		$this->get_db()->sql_freeresult($result);

		$this->login();
		$this->assert_marked_read(
			'notification.type.topic_in_queue',
			$topic_id,
			"mcp.php?i=queue&mode=approve_details&t={$topic_id}"
		);
		$this->assert_marked_read(
			'notification.type.post_in_queue',
			$post_id,
			"mcp.php?i=queue&mode=approve_details&p={$post_id}"
		);

		// Approving marks further notifications as read and empties the queue again
		$this->approve("mcp.php?i=queue&mode=approve_details&t={$topic_id}", 'TOPIC_APPROVED_SUCCESS');
		$this->approve("mcp.php?i=queue&mode=approve_details&p={$post_id}", 'POST_APPROVED_SUCCESS');

		// Passing short type names would have added them as new types
		$sql = 'SELECT notification_type_name
			FROM ' . NOTIFICATION_TYPES_TABLE . '
			WHERE notification_type_name NOT ' . $this->get_db()->sql_like_expression('notification.type.' . $this->get_db()->get_any_char());
		$result = $this->get_db()->sql_query($sql);
		$short_names = array_column($this->get_db()->sql_fetchrowset($result), 'notification_type_name');
		$this->get_db()->sql_freeresult($result);

		$this->assertSame([], $short_names);
	}

	protected function report($url)
	{
		$crawler = self::request('GET', "{$url}?sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		self::submit($form);
	}

	protected function delete_report($url)
	{
		$this->add_lang('mcp');
		$crawler = self::request('GET', "{$url}&sid={$this->sid}");
		$crawler = self::submit($crawler->selectButton($this->lang('DELETE_REPORT'))->form());
		self::submit($crawler->selectButton($this->lang('YES'))->form());
	}

	protected function approve($url, $success_message)
	{
		$this->add_lang('mcp');
		$crawler = self::request('GET', "{$url}&sid={$this->sid}");
		$crawler = self::submit($crawler->selectButton($this->lang('APPROVE'))->form());
		$crawler = self::submit($crawler->selectButton($this->lang('YES'))->form());
		$this->assertStringContainsString($this->lang($success_message), $crawler->text());
	}

	/**
	 * Assert that the admin's unread notification is marked read by visiting a page
	 */
	protected function assert_marked_read($type, $item_id, $url)
	{
		$this->assertSame(0, $this->get_read_status($type, $item_id), "No unread $type notification");

		self::request('GET', "{$url}&sid={$this->sid}");

		$this->assertSame(1, $this->get_read_status($type, $item_id), "Unread $type notification after visiting $url");
	}

	protected function get_read_status($type, $item_id)
	{
		$sql = 'SELECT n.notification_read
			FROM ' . NOTIFICATIONS_TABLE . ' n, ' . NOTIFICATION_TYPES_TABLE . " t
			WHERE n.notification_type_id = t.notification_type_id
				AND t.notification_type_name = '" . $this->get_db()->sql_escape($type) . "'
				AND n.item_id = " . (int) $item_id . '
				AND n.user_id = 2';
		$result = $this->get_db()->sql_query($sql);
		$read = $this->get_db()->sql_fetchfield('notification_read');
		$this->get_db()->sql_freeresult($result);

		return $read === false ? null : (int) $read;
	}
}
