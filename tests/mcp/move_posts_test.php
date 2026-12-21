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

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../phpBB/includes/functions_admin.php';

class phpbb_mcp_move_posts_test extends phpbb_database_test_case
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/move_posts.xml');
	}

	protected function setUp(): void
	{
		global $cache, $config, $db, $phpbb_container, $phpbb_dispatcher;

		parent::setUp();

		$cache = new phpbb_mock_cache;
		$config = new \phpbb\config\config([]);
		$this->db = $db = $this->new_dbal();
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('notification_manager', new phpbb_mock_notification_manager());
	}

	public static function move_posts_data()
	{
		return [
			'auto sync' => [true],
			'no auto sync' => [false],
		];
	}

	#[DataProvider('move_posts_data')]
	public function test_move_posts($auto_sync)
	{
		move_posts([1, 2], 2, $auto_sync);

		$sql = 'SELECT post_id, topic_id, forum_id
			FROM ' . POSTS_TABLE . '
			ORDER BY post_id';
		$result = $this->db->sql_query($sql);
		$this->assertEquals([
			['post_id' => 1, 'topic_id' => 2, 'forum_id' => 2],
			['post_id' => 2, 'topic_id' => 2, 'forum_id' => 2],
			['post_id' => 3, 'topic_id' => 2, 'forum_id' => 2],
		], $this->db->sql_fetchrowset($result));
		$this->db->sql_freeresult($result);

		$sql = 'SELECT attach_id, post_msg_id, topic_id, in_message
			FROM ' . ATTACHMENTS_TABLE . '
			ORDER BY attach_id';
		$result = $this->db->sql_query($sql);
		$this->assertEquals([
			['attach_id' => 1, 'post_msg_id' => 1, 'topic_id' => 2, 'in_message' => 0],
			['attach_id' => 2, 'post_msg_id' => 1, 'topic_id' => 0, 'in_message' => 1],
			['attach_id' => 3, 'post_msg_id' => 2, 'topic_id' => 0, 'in_message' => 1],
		], $this->db->sql_fetchrowset($result));
		$this->db->sql_freeresult($result);

		if ($auto_sync)
		{
			$sql = 'SELECT topic_id, forum_id, topic_first_post_id, topic_last_post_id, topic_posts_approved, topic_attachment
				FROM ' . TOPICS_TABLE . '
				ORDER BY topic_id';
			$result = $this->db->sql_query($sql);
			$this->assertEquals([
				['topic_id' => 2, 'forum_id' => 2, 'topic_first_post_id' => 1, 'topic_last_post_id' => 3, 'topic_posts_approved' => 3, 'topic_attachment' => 1],
			], $this->db->sql_fetchrowset($result));
			$this->db->sql_freeresult($result);
		}
	}
}
