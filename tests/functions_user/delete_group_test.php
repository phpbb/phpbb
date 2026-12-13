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

require_once __DIR__ . '/../../phpBB/includes/functions_user.php';

class phpbb_functions_user_delete_group_test extends phpbb_database_test_case
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/delete_group.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $auth, $cache, $config, $db, $phpbb_container, $phpbb_dispatcher, $phpbb_log, $phpbb_root_path, $phpEx, $user;

		$db = $this->db = $this->new_dbal();

		$config = new \phpbb\config\config(array(
			'coppa_enable'		=> 0,
			'newest_user_id'	=> 0,
		));

		$user = new phpbb_mock_user;
		$user->ip = '';
		$user->data['user_id'] = 1;

		$cache = new phpbb_mock_cache;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		$auth = $this->createMock('\phpbb\auth\auth');
		$auth->method('acl_group_raw_data')->willReturn(array());
		$auth->method('acl_user_raw_data')->willReturn(array());

		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('cache.driver', new \phpbb\cache\driver\dummy());
		$phpbb_container->set('notification_manager', new phpbb_mock_notification_manager());
		$phpbb_container->set('groupposition.legend', $this->createMock('\phpbb\groupposition\legend'));
		$phpbb_container->set('groupposition.teampage', $this->createMock('\phpbb\groupposition\teampage'));

		$phpbb_log = new \phpbb\log\log($db, $user, $auth, $phpbb_dispatcher, $phpbb_root_path, 'adm/', $phpEx, LOG_TABLE);
	}

	public function group_sizes_data()
	{
		// group_delete() removes members in batches of 200
		return array(
			array(150),
			array(200),
			array(201),
			array(450),
			array(1000),
		);
	}

	/**
	* @dataProvider group_sizes_data
	*/
	public function test_delete_group_removes_all_members($members)
	{
		$users = $user_group = array();
		for ($i = 1; $i <= $members; $i++)
		{
			$user_id = 100 + $i;
			$users[] = array(
				'user_id'			=> $user_id,
				'username'			=> 'user' . $i,
				'username_clean'	=> 'user' . $i,
				'group_id'			=> 5,
				'user_permissions'	=> '',
				'user_sig'			=> '',
			);
			$user_group[] = array('group_id' => 2, 'user_id' => $user_id, 'user_pending' => 0);
			$user_group[] = array('group_id' => 5, 'user_id' => $user_id, 'user_pending' => 0);
		}
		$this->db->sql_multi_insert(USERS_TABLE, $users);
		$this->db->sql_multi_insert(USER_GROUP_TABLE, $user_group);

		$this->assertFalse(group_delete(5, 'Inactive'));

		$sql = 'SELECT COUNT(user_id) AS total
			FROM ' . USER_GROUP_TABLE . '
			WHERE group_id = 5';
		$result = $this->db->sql_query($sql);
		$this->assertEquals(0, (int) $this->db->sql_fetchfield('total'), 'All memberships of the deleted group are removed');
		$this->db->sql_freeresult($result);

		$sql = 'SELECT COUNT(user_id) AS total
			FROM ' . USERS_TABLE . '
			WHERE group_id = 5';
		$result = $this->db->sql_query($sql);
		$this->assertEquals(0, (int) $this->db->sql_fetchfield('total'), 'No user keeps the deleted group as default group');
		$this->db->sql_freeresult($result);

		$sql = 'SELECT COUNT(group_id) AS total
			FROM ' . GROUPS_TABLE . '
			WHERE group_id = 5';
		$result = $this->db->sql_query($sql);
		$this->assertEquals(0, (int) $this->db->sql_fetchfield('total'), 'The group is deleted');
		$this->db->sql_freeresult($result);
	}
}
