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

require_once __DIR__ . '/../../phpBB/includes/functions_content.php';

class phpbb_functions_content_attachment_quota_test extends phpbb_database_test_case
{
	/** @var \phpbb\config\config */
	protected $config;

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/attachment_quota.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $auth, $config, $db, $user, $phpbb_root_path, $phpEx;

		$this->db = $db = $this->new_dbal();
		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$user = new \phpbb\user(new \phpbb\language\language($lang_loader), '\phpbb\datetime');
		$user->data['user_id'] = 2;
		$user->add_lang('posting');
		$this->config = new \phpbb\config\config([
			'max_attachments'		=> 2,
			'max_attachments_pm'	=> 3,
		]);
		$config = $this->config;
		$auth = new \phpbb\auth\auth();
		$auth->acl = $auth->cache = [];
		$auth->acl_options = ['global' => [], 'local' => []];
	}

	public static function data_get_attachment_quota()
	{
		return [
			[false, 2],
			[true, 3],
		];
	}

	#[DataProvider('data_get_attachment_quota')]
	public function test_get_attachment_quota($is_message, $expected)
	{
		$this->assertSame($expected, phpbb_get_attachment_quota($this->config, $is_message));
	}

	public function test_get_submitted_attachment_count()
	{
		$attachment_data = [
			['attach_id' => 2, 'is_orphan' => 1],
			['attach_id' => 3, 'is_orphan' => 1],
			['attach_id' => 3, 'is_orphan' => 1],
			['attach_id' => 4, 'is_orphan' => 1],
			['attach_id' => 1, 'is_orphan' => 0],
			['attach_id' => 6, 'is_orphan' => 1],
		];

		$this->assertSame(2, phpbb_get_submitted_attachment_count($attachment_data));
		$this->assertSame(1, phpbb_get_submitted_attachment_count($attachment_data, true));
		$this->assertSame(0, phpbb_get_submitted_attachment_count([]));
	}

	public function test_get_submitted_attachment_count_ignores_other_context()
	{
		$attachment_data = [
			['attach_id' => 6, 'is_orphan' => 1],
		];

		$this->assertSame(0, phpbb_get_submitted_attachment_count($attachment_data));
		$this->assertSame(1, phpbb_get_submitted_attachment_count($attachment_data, true));
	}

	public function test_get_post_attachment_count()
	{
		$this->assertSame(1, phpbb_get_post_attachment_count(1));
		$this->assertSame(1, phpbb_get_post_attachment_count(1, true));
		$this->assertSame(1, phpbb_get_post_attachment_count(2));
		$this->assertSame(0, phpbb_get_post_attachment_count(2, true));
		$this->assertSame(0, phpbb_get_post_attachment_count(0));
	}

	public function test_check_attachment_quota_allows_existing_attachments()
	{
		global $config;

		$config['max_attachments'] = 0;

		$this->assertTrue(phpbb_check_attachment_quota('edit', [
			['attach_id' => 1, 'is_orphan' => 0],
		], 1, 1));
	}

	public function test_check_attachment_quota_rejects_exceeding_quota()
	{
		global $config;

		$config['max_attachments'] = 1;

		$this->assertFalse(phpbb_check_attachment_quota('edit', [
			['attach_id' => 2, 'is_orphan' => 1],
		], 1, 1));
	}

	public function test_check_attachment_quota_rejects_adding_when_already_over_quota()
	{
		global $config;

		$config['max_attachments'] = 0;

		$this->assertFalse(phpbb_check_attachment_quota('edit', [
			['attach_id' => 1, 'is_orphan' => 0],
			['attach_id' => 2, 'is_orphan' => 1],
		], 1, 1));
	}

	public function test_check_attachment_quota_rejects_new_post()
	{
		global $config;

		$config['max_attachments'] = 0;

		$this->assertFalse(phpbb_check_attachment_quota('post', [
			['attach_id' => 2, 'is_orphan' => 1],
		], 0, 1));
	}

	public function test_check_attachment_quota_rejects_private_message()
	{
		global $config;

		$config['max_attachments_pm'] = 1;

		$this->assertFalse(phpbb_check_attachment_quota('edit', [
			['attach_id' => 6, 'is_orphan' => 1],
		], 1, 0, true));
	}

	public function test_check_attachment_quota_bypasses_moderators()
	{
		global $auth, $config;

		$config['max_attachments'] = 0;
		$auth->acl_options = ['global' => ['a_' => 0, 'm_' => 1], 'local' => []];
		$auth->acl = [0 => [0 => false, 1 => true]];
		$auth->cache = [];

		$this->assertTrue(phpbb_check_attachment_quota('edit', [
			['attach_id' => 2, 'is_orphan' => 1],
		], 1, 1));
	}
}
