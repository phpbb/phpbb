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
		$phpbb_dispatcher = new \phpbb\event\dispatcher();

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

	/**
	* Add users 101 .. 100 + $members, all in REGISTERED (2) and in group 5, with group 5 as default group
	*/
	protected function add_members($members)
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

		// Some databases limit the number of rows in a single insert
		foreach (array_chunk($users, 250) as $chunk)
		{
			$this->db->sql_multi_insert(USERS_TABLE, $chunk);
		}
		foreach (array_chunk($user_group, 250) as $chunk)
		{
			$this->db->sql_multi_insert(USER_GROUP_TABLE, $chunk);
		}
	}

	protected function count_rows($table, $where)
	{
		$sql = 'SELECT COUNT(*) AS total
			FROM ' . $table . '
			WHERE ' . $where;
		$result = $this->db->sql_query($sql);
		$total = (int) $this->db->sql_fetchfield('total');
		$this->db->sql_freeresult($result);

		return $total;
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
		$this->add_members($members);

		$this->assertFalse(group_delete(5, 'Inactive'));

		$this->assertEquals(0, $this->count_rows(USER_GROUP_TABLE, 'group_id = 5'), 'All memberships of the deleted group are removed');
		$this->assertEquals(0, $this->count_rows(USERS_TABLE, 'group_id = 5'), 'No user keeps the deleted group as default group');
		$this->assertEquals($members, $this->count_rows(USERS_TABLE, 'group_id = 2'), 'Members get REGISTERED as default group');
		$this->assertEquals(0, $this->count_rows(GROUPS_TABLE, 'group_id = 5'), 'The group is deleted');
	}

	public function test_delete_group_with_members_kept_by_extension()
	{
		global $phpbb_dispatcher;

		$this->add_members(450);

		// An extension keeps every user with an odd user id in the group
		$phpbb_dispatcher->addListener('core.group_delete_user_before', function ($event) {
			$event['user_id_ary'] = array_values(array_filter($event['user_id_ary'], function ($user_id) {
				return $user_id % 2 == 0;
			}));
		});

		$this->assertFalse(group_delete(5, 'Inactive'));

		$this->assertEquals(225, $this->count_rows(USER_GROUP_TABLE, 'group_id = 5'), 'Only the kept members are still in the group');
		$this->assertEquals(225, $this->count_rows(USERS_TABLE, 'group_id = 2'), 'All other members are removed and get REGISTERED as default group');
	}
}
