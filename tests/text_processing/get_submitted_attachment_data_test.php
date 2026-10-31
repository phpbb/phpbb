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

require_once __DIR__ . '/../../phpBB/includes/functions.php';
require_once __DIR__ . '/../../phpBB/includes/functions_content.php';
require_once __DIR__ . '/../../phpBB/includes/bbcode.php';
require_once __DIR__ . '/../../phpBB/includes/message_parser.php';

class phpbb_text_processing_get_submitted_attachment_data_test extends phpbb_database_test_case
{
	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/../functions_content/fixtures/attachment_quota.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $config, $db, $user;

		$db = $this->new_dbal();
		$config = new \phpbb\config\config(array('rand_seed' => '', 'rand_seed_last_update' => 0));
		$user = new \phpbb\user(new \phpbb\language\language(new \phpbb\language\language_file_loader(__DIR__ . '/../../phpBB/', 'php')), '\phpbb\datetime');
		$user->data['user_id'] = 2;
	}

	protected function get_attachment_ids(array $attachment_data, $post_msg_id = null, $is_message = false)
	{
		global $request;

		$request = new phpbb_mock_request(array(), array('attachment_data' => $attachment_data));

		$message_parser = new parse_message();
		$message_parser->get_submitted_attachment_data(false, $post_msg_id, $is_message);

		return array_map('intval', array_column($message_parser->attachment_data, 'attach_id'));
	}

	public function test_allows_attachments_of_edited_post()
	{
		$this->assertSame(array(1, 2), $this->get_attachment_ids(array(
			array('attach_id' => 1, 'is_orphan' => 0, 'attach_comment' => ''),
			array('attach_id' => 2, 'is_orphan' => 1, 'attach_comment' => ''),
		), 1));
	}

	public function test_allows_attachments_of_edited_message()
	{
		$this->assertSame(array(5), $this->get_attachment_ids(array(
			array('attach_id' => 5, 'is_orphan' => 0, 'attach_comment' => ''),
		), 1, true));
	}

	public function test_without_post_restriction_allows_other_context()
	{
		$this->assertSame(array(6, 7), $this->get_attachment_ids(array(
			array('attach_id' => 6, 'is_orphan' => 1, 'attach_comment' => ''),
			array('attach_id' => 7, 'is_orphan' => 0, 'attach_comment' => ''),
		)));
	}

	public function data_rejects_foreign_orphans()
	{
		return array(
			'message orphan in post' => array(6, false),
			'post orphan in message' => array(2, true),
		);
	}

	/**
	 * @dataProvider data_rejects_foreign_orphans
	 */
	public function test_rejects_foreign_orphans($attach_id, $is_message)
	{
		$this->setExpectedTriggerError(E_USER_ERROR, 'NO_ACCESS_ATTACHMENT');

		$this->get_attachment_ids(array(
			array('attach_id' => $attach_id, 'is_orphan' => 1, 'attach_comment' => ''),
		), 0, $is_message);
	}

	public function data_rejects_foreign_attachments()
	{
		return array(
			'other post' => array(7, 1, false),
			'new post' => array(1, 0, false),
			'message attachment in post' => array(5, 1, false),
			'post attachment in message' => array(1, 1, true),
		);
	}

	/**
	 * @dataProvider data_rejects_foreign_attachments
	 */
	public function test_rejects_foreign_attachments($attach_id, $post_msg_id, $is_message)
	{
		$this->setExpectedTriggerError(E_USER_ERROR, 'NO_ACCESS_ATTACHMENT');

		$this->get_attachment_ids(array(
			array('attach_id' => $attach_id, 'is_orphan' => 0, 'attach_comment' => ''),
		), $post_msg_id, $is_message);
	}
}
