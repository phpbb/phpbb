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

use phpbb\db\driver\driver_interface;

class phpbb_auth_acl_test extends phpbb_test_case
{
	public function test_acl_never_is_not_overwritten_by_acl_yes()
	{
		$this->assert_group_setting_is_preserved(ACL_YES);
	}

	public function test_acl_never_is_not_overwritten_by_acl_no()
	{
		$this->assert_group_setting_is_preserved(ACL_NO);
	}

	protected function assert_group_setting_is_preserved($later_setting)
	{
		global $db;

		$db = $this->createMock(driver_interface::class);

		$group_id = 2;
		$forum_id = 1;
		$user_id = 3;
		$auth_option_id = 1;
		$auth_option = 'f_read';

		$auth = new \phpbb\auth\auth();
		$auth->acl_options = [
			'option' => [
				$auth_option_id => $auth_option,
			],
		];

		// Two group role rows grant different settings for the same group,
		// forum and option.
		$fetch_rows = [
			false,
			false,
			false,
			[
				'group_id' => $group_id,
				'forum_id' => $forum_id,
				'auth_setting' => ACL_NEVER,
				'auth_option_id' => $auth_option_id,
			],
			[
				'group_id' => $group_id,
				'forum_id' => $forum_id,
				'auth_setting' => $later_setting,
				'auth_option_id' => $auth_option_id,
			],
			false,
			[
				'group_id' => $group_id,
				'user_id' => $user_id,
			],
			false,
		];

		$db->method('sql_query')->willReturn(null);
		$db->method('sql_fetchrow')
			->willReturnOnConsecutiveCalls(...$fetch_rows);
		$db->method('sql_freeresult')->willReturn(null);
		$db->method('sql_in_set')->willReturn('ug.group_id IN (' . $group_id . ')');

		$hold_ary = $auth->acl_raw_data();

		$this->assertSame(ACL_NEVER, $hold_ary[$user_id][$forum_id][$auth_option]);
	}
}
