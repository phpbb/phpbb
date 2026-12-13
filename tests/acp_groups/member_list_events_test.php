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

require_once __DIR__ . '/../../phpBB/includes/acp/acp_groups.php';

class phpbb_acp_groups_member_list_events_test extends phpbb_test_case
{
	public static function member_list_cases(): array
	{
		return [
			'default list' => [false],
			'list with extension listeners' => [true],
		];
	}

	/**
	 * @dataProvider member_list_cases
	 */
	public function test_group_member_list_events(bool $use_listeners): void
	{
		global $config, $db, $user, $template, $request, $phpbb_container, $phpbb_dispatcher, $phpbb_admin_path;

		$group_id = 7;
		$per_page = 3;
		$start = 3;
		$config = new \phpbb\config\config(['topics_per_page' => $per_page]);
		$request = new phpbb_mock_request(['action' => 'list', 'g' => $group_id, 'start' => $start]);
		$phpbb_admin_path = './adm/';

		$user = $this->createMock(\phpbb\user::class);
		$user->data = ['user_id' => 2, 'user_type' => USER_FOUNDER, 'user_form_salt' => 'test'];
		$user->lang = array_fill_keys([
			'GROUP_DEFAULT', 'GROUP_APPROVE', 'GROUP_DEMOTE', 'GROUP_PROMOTE', 'GROUP_DELETE',
		], 'Group action');

		$group = ['group_name' => 'Test group', 'group_type' => GROUP_OPEN];
		$row = ['group_id' => $group_id, 'user_colour' => '', 'user_regdate' => 0, 'user_posts' => 0, 'user_pending' => 0];
		$leader = $row + ['group_leader' => 1, 'user_id' => 11, 'username' => 'Leader'];
		$member = $row + ['group_leader' => 0, 'user_id' => 22, 'username' => 'Member'];
		if ($use_listeners)
		{
			$leader['user_lastvisit'] = 100;
			$member['user_lastvisit'] = 200;
		}

		$queries = [];
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')->willReturnCallback(static function ($sql) use (&$queries) {
			$queries[] = $sql;
			return true;
		});
		$db->expects($this->once())->method('sql_query_limit')->with($this->isType('string'), $per_page, $start)
			->willReturnCallback(static function ($sql) use (&$queries) {
				$queries[] = $sql;
				return true;
			});
		$db->method('sql_fetchrow')->willReturnOnConsecutiveCalls($group, $leader, false, $member, false);
		$db->method('sql_fetchfield')->with('total_members')->willReturn(4);

		$module = new acp_groups();
		$module->u_action = './adm/index.php?i=groups&amp;mode=manage';
		$pagination_url = $module->u_action . '&amp;action=list&amp;g=' . $group_id;
		$sort_parameter = '&amp;sort=last_visit';
		$pagination = $this->createMock(\phpbb\pagination::class);
		$pagination->expects($this->once())->method('generate_template_pagination')->with(
			$pagination_url . ($use_listeners ? $sort_parameter : ''),
			'pagination', 'start', 4, $per_page, $start
		);

		$group_helper = $this->createMock(\phpbb\group\helper::class);
		$group_helper->method('get_name')->willReturn($group['group_name']);
		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('group_helper', $group_helper);
		$phpbb_container->set('pagination', $pagination);
		$phpbb_container->set('language', $this->createMock(\phpbb\language\language::class));
		$phpbb_dispatcher = new \phpbb\event\dispatcher($phpbb_container);

		$row_events = [];
		if ($use_listeners)
		{
			$phpbb_dispatcher->addListener('core.acp_manage_group_member_list_modify', static function (\phpbb\event\data $event) use ($sort_parameter) {
				$event['sql_select'] .= ', u.user_lastvisit';
				$event['sql_order_by'] = 'ug.group_leader DESC, ug.user_pending ASC, u.user_lastvisit DESC, u.username_clean';
				$event['pagination_url'] .= $sort_parameter;
				$event['columns'] += 1;
			});
			$phpbb_dispatcher->addListener('core.acp_manage_group_member_row_modify', static function (\phpbb\event\data $event) use (&$row_events) {
				$row_events[$event['row']['user_id']] = [$event['group_id'], $event['row']['group_leader']];
				$member_row = $event['member_row'];
				$member_row['TEST_LAST_VISIT'] = $event['row']['user_lastvisit'];
				$event['member_row'] = $member_row;
			});
		}

		$template_vars = [];
		$template_rows = [];
		$template = $this->createMock(\phpbb\template\template::class);
		$template->expects($this->once())->method('assign_vars')->willReturnCallback(static function ($values) use (&$template_vars) {
			$template_vars = $values;
		});
		$template->expects($this->exactly(2))->method('assign_block_vars')->willReturnCallback(static function ($block, $values) use (&$template_rows) {
			$template_rows[$block] = $values;
		});

		$module->main('groups', 'manage');

		$this->assertCount(4, $queries);
		$this->assertStringContainsString('AND ug.group_leader = 1', $queries[1]);
		$this->assertStringContainsString('AND ug.group_leader = 0', $queries[3]);
		$this->assertSame($use_listeners ? 6 : 5, $template_vars['GROUP_MEMBER_COLUMNS']);
		$this->assertSame('Leader', $template_rows['leader']['USERNAME']);
		$this->assertSame('Member', $template_rows['member']['USERNAME']);

		$expected_order = 'ORDER BY ug.group_leader DESC, ug.user_pending ASC, ' .
			($use_listeners ? 'u.user_lastvisit DESC, ' : '') . 'u.username_clean';
		foreach ([$queries[1], $queries[3]] as $query)
		{
			$this->assertStringContainsString($expected_order, $query);
			$this->assertSame($use_listeners, strpos($query, 'ug.user_pending, u.user_lastvisit') !== false);
		}

		if ($use_listeners)
		{
			$this->assertSame([11 => [$group_id, 1], 22 => [$group_id, 0]], $row_events);
			$this->assertSame(100, $template_rows['leader']['TEST_LAST_VISIT']);
			$this->assertSame(200, $template_rows['member']['TEST_LAST_VISIT']);
		}
		else
		{
			$this->assertArrayNotHasKey('TEST_LAST_VISIT', $template_rows['leader']);
			$this->assertArrayNotHasKey('TEST_LAST_VISIT', $template_rows['member']);
		}
	}
}
