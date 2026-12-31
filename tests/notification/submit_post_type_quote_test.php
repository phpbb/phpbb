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

require_once __DIR__ . '/submit_post_base.php';

class phpbb_notification_submit_post_type_quote_test extends phpbb_notification_submit_post_base
{
	protected $item_type = 'notification.type.quote';

	protected function setUp(): void
	{
		parent::setUp();

		global $auth;

		// Add additional permissions
		$auth->expects($this->any())
			->method('acl_get_list')
			->with($this->anything(),
				$this->stringContains('_'),
				$this->greaterThan(0))
			->will($this->returnValueMap(array(
				array(
					array(3, 4, 5, 6, 7),
					'f_read',
					1,
					array(
						1 => array(
							'f_read' => array(3, 5, 6, 7),
						),
					),
				),
			)));
	}

	/**
	* submit_post() Notifications test
	*
	* submit_post() $mode = 'reply'
	* Notification item_type = 'quote'
	*/
	public function submit_post_data()
	{
		// The new mock container is needed because the data providers may be executed before phpunit call setUp()
		$parser = $this->get_test_case_helpers()->set_s9e_services(new phpbb_mock_container_builder())->get('text_formatter.parser');

		return array(
			/**
			* Normal post
			*
			* User => State description
			*	2	=> Poster, should NOT receive a notification
			*	3	=> Quoted, should receive a notification
			*	4	=> Quoted, but unauthed to read, should NOT receive a notification
			*	5	=> Quoted, but already notified, should STILL receive a new notification
			*	6	=> Quoted, but option disabled, should NOT receive a notification
			*	7	=> Quoted, option set to default, should receive a notification
			*/
			array(
				array(
					'message'			=> $parser->parse(implode(' ', array(
						'[quote="poster"]poster should not be notified[/quote]',
						'[quote="test"]test should be notified[/quote]',
						'[quote="unauthorized"]unauthorized to read, should not receive a notification[/quote]',
						'[quote="notified"]already notified, should not receive a new notification[/quote]',
						'[quote="disabled"]option disabled, should not receive a notification[/quote]',
						'[quote="default"]option set to default, should receive a notification[/quote]',
						'[quote="doesn\'t exist"]user does not exist, should not receive a notification[/quote]',
					))),
					'bbcode_uid'		=> 'uid',
				),
				array(
					array('user_id' => 5, 'item_id' => 1, 'item_parent_id' => 1),
				),
				array(
					array('user_id' => 3, 'item_id' => 2, 'item_parent_id' => 1),
					array('user_id' => 5, 'item_id' => 1, 'item_parent_id' => 1),
					array('user_id' => 5, 'item_id' => 2, 'item_parent_id' => 1),
					array('user_id' => 7, 'item_id' => 2, 'item_parent_id' => 1),
				),
			),

			/**
			* Unapproved post
			*
			* No new notifications
			*/
			array(
				array(
					'message'			=> $parser->parse(implode(' ', array(
						'[quote="poster"]poster should not be notified[/quote]',
						'[quote="test"]test should be notified[/quote]',
						'[quote="unauthorized"]unauthorized to read, should not receive a notification[/quote]',
						'[quote="notified"]already notified, should not receive a new notification[/quote]',
						'[quote="disabled"]option disabled, should not receive a notification[/quote]',
						'[quote="default"]option set to default, should receive a notification[/quote]',
						'[quote="doesn\'t exist"]user does not exist, should not receive a notification[/quote]',
					))),
					'bbcode_uid'		=> 'uid',
					'force_approved_state' => false,
				),
				array(
					array('user_id' => 5, 'item_id' => 1, 'item_parent_id' => 1),
				),
				array(
					array('user_id' => 5, 'item_id' => 1, 'item_parent_id' => 1),
				),
			),
		);
	}

	public function edit_with_unchanged_message_data()
	{
		$parser = $this->get_test_case_helpers()->set_s9e_services(new phpbb_mock_container_builder())->get('text_formatter.parser');

		$message = implode(' ', [
			'[quote="test"]test should be notified[/quote]',
			'[quote="unauthorized"]unauthorized to read, should not receive a notification[/quote]',
			'[quote="notified"]already notified, should keep the notification[/quote]',
			'[quote="disabled"]option disabled, should not receive a notification[/quote]',
			'[quote="default"]option set to default, should receive a notification[/quote]',
		]);

		return [
			[$message, $parser->parse($message)],
		];
	}

	/**
	* @dataProvider edit_with_unchanged_message_data
	*/
	public function test_edit_with_unchanged_message($message, $parsed_message)
	{
		$sql = 'UPDATE ' . POSTS_TABLE . "
			SET post_text = '" . $this->db->sql_escape($parsed_message) . "'
			WHERE post_id = 1";
		$this->db->sql_query($sql);

		$poll_data = $this->poll_data;
		$post_data = array_merge($this->post_data, [
			'post_id'					=> 1,
			'poster_id'					=> 2,
			'topic_first_post_id'		=> 10,
			'topic_last_post_id'		=> 11,
			'topic_posts_approved'		=> 3,
			'topic_posts_unapproved'	=> 0,
			'topic_posts_softdeleted'	=> 0,
			'topic_visibility'			=> ITEM_APPROVED,
			'post_visibility'			=> ITEM_APPROVED,
			'topic_time_limit'			=> 0,
			'post_edit_reason'			=> '',
			'post_edit_user'			=> 2,
			'message'					=> $message,
			'bbcode_uid'				=> 'uid',
		]);
		submit_post('edit', 'new subject', 'poster-name', POST_NORMAL, $poll_data, $post_data, false, false);

		$sql = 'SELECT n.user_id, n.item_id
			FROM ' . NOTIFICATIONS_TABLE . ' n, ' . NOTIFICATION_TYPES_TABLE . " nt
			WHERE nt.notification_type_name = '" . $this->item_type . "'
				AND n.notification_type_id = nt.notification_type_id
			ORDER BY n.user_id ASC, n.item_id ASC";
		$result = $this->db->sql_query($sql);
		$this->assertEquals([
			['user_id' => 3, 'item_id' => 1],
			['user_id' => 5, 'item_id' => 1],
			['user_id' => 7, 'item_id' => 1],
		], $this->db->sql_fetchrowset($result));
		$this->db->sql_freeresult($result);

		$sql = 'SELECT post_text
			FROM ' . POSTS_TABLE . '
			WHERE post_id = 1';
		$result = $this->db->sql_query($sql);
		$this->assertSame($parsed_message, $this->db->sql_fetchfield('post_text'));
		$this->db->sql_freeresult($result);
	}
}
