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

require_once __DIR__ . '/../../phpBB/includes/functions_mcp.php';

/**
* Read permission and visibility checks in phpbb_get_topic_data(), phpbb_get_post_data() and phpbb_check_ids()
*
* The user can read forums 1 and 2 but not forum 3 and has m_approve in forum 2 only.
*/

class phpbb_mcp_visibility_test extends phpbb_database_test_case
{
	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/visibility.xml');
	}

	protected function setUp(): void
	{
		global $db, $auth, $config, $user, $phpbb_dispatcher, $phpbb_container, $phpbb_root_path, $phpEx;

		parent::setUp();

		$db = $this->new_dbal();
		$config = new \phpbb\config\config([
			'load_db_lastread'			=> 0,
			'display_unapproved_posts'	=> 0,
		]);
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		$user = new \phpbb\user(new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx)), '\phpbb\datetime');
		$user->data['user_id'] = 2;

		$auth = $this->createMock('\phpbb\auth\auth');
		$auth->method('acl_get')->willReturnCallback(function ($option, $forum_id = 0) {
			switch ($option)
			{
				case 'f_read':
					return in_array((int) $forum_id, [1, 2]);

				case 'm_approve':
					return (int) $forum_id === 2;
			}

			return false;
		});
		$auth->method('acl_gets')->willReturn(true);

		$content_visibility = new \phpbb\content_visibility($auth, $config, $phpbb_dispatcher, $db, $user, $phpbb_root_path, $phpEx, FORUMS_TABLE, POSTS_TABLE, TOPICS_TABLE, USERS_TABLE);

		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('content.visibility', $content_visibility);
	}

	public static function data_visible_ids()
	{
		return [
			'own unapproved hidden'		=> [0, [1, 5]],
			'own unapproved visible'	=> [1, [1, 4, 5]],
		];
	}

	/**
	* @dataProvider data_visible_ids
	*/
	public function test_get_topic_data($display_unapproved_posts, $expected)
	{
		global $config;

		$config['display_unapproved_posts'] = $display_unapproved_posts;

		$topic_data = phpbb_get_topic_data([1, 2, 3, 4, 5]);
		$this->assertEquals($expected, $this->sorted_keys($topic_data));

		// Topics served from the static cache must be filtered as well
		$topic_data = phpbb_get_topic_data([1, 2, 3, 4, 5]);
		$this->assertEquals($expected, $this->sorted_keys($topic_data));
	}

	public function test_get_topic_data_without_f_read()
	{
		$this->assertEquals([1], $this->sorted_keys(phpbb_get_topic_data([1, 6])));

		// Topics served from the static cache must be filtered as well
		$this->assertEquals([1], $this->sorted_keys(phpbb_get_topic_data([1, 6])));
	}

	/**
	* @dataProvider data_visible_ids
	*/
	public function test_get_post_data($display_unapproved_posts, $expected)
	{
		global $config;

		$config['display_unapproved_posts'] = $display_unapproved_posts;

		$this->assertEquals($expected, $this->sorted_keys(phpbb_get_post_data([1, 2, 3, 4, 5])));
	}

	public function test_get_post_data_without_f_read()
	{
		$this->assertEquals([1], $this->sorted_keys(phpbb_get_post_data([1, 6])));
	}

	public static function data_check_ids_without_f_read()
	{
		return [
			'topics'	=> [TOPICS_TABLE, 'topic_id'],
			'posts'		=> [POSTS_TABLE, 'post_id'],
		];
	}

	/**
	* @dataProvider data_check_ids_without_f_read
	*/
	public function test_check_ids_without_f_read($table, $sql_id)
	{
		$ids = [1, 6];
		$this->assertTrue(phpbb_check_ids($ids, $table, $sql_id));
		$this->assertEquals([1], $this->sorted_values($ids));

		$ids = [6];
		$this->assertFalse(phpbb_check_ids($ids, $table, $sql_id));
		$this->assertEquals([], $ids);
	}

	public function test_get_topic_data_hidden_only()
	{
		$this->assertEquals([], phpbb_get_topic_data([2, 3]));
	}

	/**
	* @dataProvider data_visible_ids
	*/
	public function test_check_ids_topics($display_unapproved_posts, $expected)
	{
		global $config;

		$config['display_unapproved_posts'] = $display_unapproved_posts;

		$ids = [1, 2, 3, 4, 5];
		$this->assertTrue(phpbb_check_ids($ids, TOPICS_TABLE, 'topic_id'));
		$this->assertEquals($expected, $this->sorted_values($ids));
	}

	/**
	* @dataProvider data_visible_ids
	*/
	public function test_check_ids_posts($display_unapproved_posts, $expected)
	{
		global $config;

		$config['display_unapproved_posts'] = $display_unapproved_posts;

		$ids = [1, 2, 3, 4, 5];
		$this->assertTrue(phpbb_check_ids($ids, POSTS_TABLE, 'post_id'));
		$this->assertEquals($expected, $this->sorted_values($ids));
	}

	public function test_check_ids_hidden_only()
	{
		$ids = [2, 3];
		$this->assertFalse(phpbb_check_ids($ids, TOPICS_TABLE, 'topic_id'));
		$this->assertEquals([], $ids);

		$ids = [2, 3];
		$this->assertFalse(phpbb_check_ids($ids, POSTS_TABLE, 'post_id'));
		$this->assertEquals([], $ids);
	}

	public function test_check_ids_single_forum()
	{
		$ids = [1, 2, 3];
		$this->assertSame(1, phpbb_check_ids($ids, TOPICS_TABLE, 'topic_id', false, true));
		$this->assertEquals([1], $this->sorted_values($ids));
	}

	public function test_check_ids_unsupported_table()
	{
		$ids = [1, 2];
		$this->assertFalse(phpbb_check_ids($ids, FORUMS_TABLE, 'forum_id'));
		$this->assertFalse(phpbb_check_ids($ids, TOPICS_TABLE, 'post_id'));
	}

	protected function sorted_keys(array $data)
	{
		return $this->sorted_values(array_keys($data));
	}

	protected function sorted_values(array $data)
	{
		$data = array_map('intval', $data);
		sort($data);

		return $data;
	}
}
