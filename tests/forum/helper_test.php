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

use phpbb\config\config;
use phpbb\db\driver\driver_interface;
use phpbb\event\dispatcher;
use phpbb\forum\helper;
use phpbb\user;

class phpbb_forum_helper_test extends phpbb_test_case
{
	/** @var config */
	protected $config;

	/** @var driver_interface|\PHPUnit\Framework\MockObject\MockObject */
	protected $db;

	/** @var dispatcher|\PHPUnit\Framework\MockObject\MockObject */
	protected $dispatcher;

	/** @var user|\PHPUnit\Framework\MockObject\MockObject */
	protected $user;

	protected function setUp(): void
	{
		parent::setUp();

		$this->config = new config([
			'load_db_lastread' => true,
		]);

		$this->db = $this->createMock(driver_interface::class);
		$this->db->method('sql_escape')->willReturnArgument(0);

		$this->dispatcher = $this->createMock(dispatcher::class);
		$this->dispatcher->method('trigger_event')
			->willReturnCallback(function ($eventName, $data = []) {
				return $data;
			});

		$this->user = $this->createMock(user::class);
		$this->user->data = [
			'user_id' => 84,
			'is_registered' => true,
		];
		$this->user->session_id = 'sess_abc123';
	}

	public function test_get_forums_rows_without_forum_access(): void
	{
		$captured_sql_ary = null;
		$this->db->expects($this->once())
			->method('sql_build_query')
			->with('SELECT', $this->callback(function ($sql_ary) use (&$captured_sql_ary) {
				$captured_sql_ary = $sql_ary;
				return true;
			}))
			->willReturn('SELECT ...');
		$this->db->method('sql_query')->willReturn(true);
		$this->db->method('sql_fetchrowset')->willReturn([['forum_id' => 2]]);

		$helper = new helper($this->config, $this->db, $this->dispatcher, $this->user);
		$rows = $helper->get_forums_rows([
			'forum_id' => 1,
			'left_id' => 1,
			'right_id' => 10,
			'forum_flags' => 0,
		]);

		$this->assertSame([['forum_id' => 2]], $rows);
		$this->assertSame('f.*, ft.mark_time', $captured_sql_ary['SELECT']);
		$this->assertSame('f.left_id > 1 AND f.left_id < 10', $captured_sql_ary['WHERE']);
		$this->assertCount(1, $captured_sql_ary['LEFT_JOIN']);
	}

	public function test_get_forums_rows_null_root_queries_all_forums(): void
	{
		$captured_sql_ary = null;
		$this->db->expects($this->once())
			->method('sql_build_query')
			->with('SELECT', $this->callback(function ($sql_ary) use (&$captured_sql_ary) {
				$captured_sql_ary = $sql_ary;
				return true;
			}))
			->willReturn('SELECT ...');
		$this->db->method('sql_query')->willReturn(true);
		$this->db->method('sql_fetchrowset')->willReturn([['forum_id' => 1]]);

		$helper = new helper($this->config, $this->db, $this->dispatcher, $this->user);
		$rows = $helper->get_forums_rows(null);

		$this->assertSame([['forum_id' => 1]], $rows);
		$this->assertSame('', $captured_sql_ary['WHERE']);
	}

	public function test_get_forums_rows_corrupted_bounds_returns_empty_without_query(): void
	{
		$this->db->expects($this->never())->method('sql_build_query');
		$this->db->expects($this->never())->method('sql_query');

		$helper = new helper($this->config, $this->db, $this->dispatcher, $this->user);
		$rows = $helper->get_forums_rows([
			'forum_id' => 17,
			'left_id' => 0,
			'right_id' => 34,
		]);

		$this->assertSame([], $rows);
	}

	public function test_get_forums_rows_with_include_forum_access(): void
	{
		$captured_sql_ary = null;
		$this->db->expects($this->once())
			->method('sql_build_query')
			->with('SELECT', $this->callback(function ($sql_ary) use (&$captured_sql_ary) {
				$captured_sql_ary = $sql_ary;
				return true;
			}))
			->willReturn('SELECT ...');
		$this->db->method('sql_query')->willReturn(true);
		$this->db->method('sql_fetchrowset')->willReturn([['forum_id' => 3, 'user_id' => null]]);

		$helper = new helper($this->config, $this->db, $this->dispatcher, $this->user);
		$rows = $helper->get_forums_rows([
			'forum_id' => 1,
			'left_id' => 1,
			'right_id' => 10,
			'forum_flags' => 0,
		], true);

		$this->assertSame([['forum_id' => 3, 'user_id' => null]], $rows);
		$this->assertSame('f.*, ft.mark_time, fa.user_id', $captured_sql_ary['SELECT']);
		$this->assertCount(2, $captured_sql_ary['LEFT_JOIN']);
		$this->assertSame([FORUMS_ACCESS_TABLE => 'fa'], $captured_sql_ary['LEFT_JOIN'][1]['FROM']);
		$this->assertSame(
			"fa.forum_id = f.forum_id AND fa.user_id = 84 AND fa.session_id = 'sess_abc123'",
			$captured_sql_ary['LEFT_JOIN'][1]['ON']
		);
	}

	public function test_get_forums_rows_returns_empty_array_when_fetchrowset_returns_false(): void
	{
		$this->db->method('sql_build_query')->willReturn('SELECT ...');
		$this->db->method('sql_query')->willReturn(false);
		$this->db->method('sql_fetchrowset')->willReturn(false);

		$helper = new helper($this->config, $this->db, $this->dispatcher, $this->user);
		$rows = $helper->get_forums_rows(null);

		$this->assertSame([], $rows);
	}
}
