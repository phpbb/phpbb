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

use phpbb\event\dispatcher_interface;
use phpbb\language\language;
use phpbb\module\auth as module_auth;
use phpbb\module\language_loader;
use phpbb\module\repository;
use phpbb\module\tree_builder;
use Symfony\Component\DependencyInjection\ContainerInterface;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_module_tree_builder_test extends phpbb_test_case
{
	protected function create_row(
		int $id,
		int $parent_id,
		int $left_id,
		int $right_id,
		string $basename = '',
		string $mode = '',
		string $langname = '',
		int $enabled = 1,
		int $display = 1,
		string $auth = ''
	): array
	{
		return [
			'module_id'			=> (string) $id,
			'parent_id'			=> (string) $parent_id,
			'left_id'			=> (string) $left_id,
			'right_id'			=> (string) $right_id,
			'module_basename'	=> $basename,
			'module_mode'		=> $mode,
			'module_langname'	=> $langname,
			'module_enabled'	=> (string) $enabled,
			'module_display'	=> (string) $display,
			'module_auth'		=> $auth,
		];
	}

	public function test_build_filters_disabled_unauthorized_and_empty_categories(): void
	{
		$modules = [
			$this->create_row(1, 0, 1, 12, '', '', 'ACP_CAT_GENERAL'),
			$this->create_row(2, 1, 2, 7, '', '', 'ACP_BOARD_CONFIG'),
			$this->create_row(3, 2, 3, 4, 'acp_board', 'settings', 'ACP_BOARD_SETTINGS'),
			$this->create_row(4, 2, 5, 6, 'acp_board', 'denied', 'ACP_DENIED', 1, 1, 'acl_denied'),
			$this->create_row(5, 1, 8, 11, '', '', 'ACP_EMPTY_SUBCAT'),
			$this->create_row(6, 5, 9, 10, 'acp_secret', 'view', 'ACP_SECRET', 1, 1, 'acl_denied'),
			$this->create_row(7, 0, 13, 18, '', '', 'ACP_DISABLED_CAT', 0),
			$this->create_row(8, 7, 14, 15, 'acp_disabled_child', 'main', 'ACP_CHILD', 1),
			$this->create_row(9, 0, 19, 20, '', '', 'ACP_LEAF_CAT'),
			$this->create_row(10, 0, 21, 24, '', '', 'ACP_DUP_CAT'),
			$this->create_row(11, 10, 22, 23, 'acp_board', 'settings', 'ACP_BOARD_SETTINGS'),
		];

		$parents = [
			1	=> [],
			2	=> [1 => '0'],
			3	=> [1 => '0', 2 => '1'],
			4	=> [1 => '0', 2 => '1'],
			5	=> [1 => '0'],
			6	=> [1 => '0', 5 => '1'],
			7	=> [],
			8	=> [7 => '0'],
			9	=> [],
			10	=> [],
			11	=> [10 => '0'],
		];

		$auth = $this->createMock(module_auth::class);
		$auth->method('is_authorized')->willReturnCallback(function (string $expr, int $forum_id) {
			$this->assertSame(7, $forum_id);
			return $expr !== 'acl_denied';
		});

		$lang_loader = $this->createMock(language_loader::class);
		$lang_loader->expects($this->once())->method('load')->with('acp');

		$language = $this->createMock(language::class);
		$language->method('lang_raw')->willReturnCallback(function (string $key) {
			$map = [
				'ACP_CAT_GENERAL'		=> 'General',
				'ACP_BOARD_SETTINGS'	=> 'Board settings',
			];
			return $map[$key] ?? $key;
		});

		$dispatcher = new phpbb_mock_event_dispatcher();

		$builder = new tree_builder($auth, $lang_loader, $language, $dispatcher);
		$rows = $builder->build('acp', ['modules' => $modules, 'parents' => $parents], 7);

		$this->assertSame([1, 2, 3, 10, 11], array_column($rows, 'id'));

		$this->assertSame(0, $rows[0]['depth']);
		$this->assertTrue($rows[0]['cat']);
		$this->assertSame('General', $rows[0]['lang']);

		$this->assertSame(1, $rows[1]['depth']);
		$this->assertTrue($rows[1]['cat']);
		$this->assertSame('ACP_BOARD_CONFIG', $rows[1]['lang']);

		$this->assertSame(2, $rows[2]['depth']);
		$this->assertFalse($rows[2]['cat']);
		$this->assertFalse($rows[2]['is_duplicate']);
		$this->assertSame('Board settings', $rows[2]['lang']);

		$this->assertSame(1, $rows[4]['depth']);
		$this->assertTrue($rows[4]['is_duplicate']);
	}

	public function test_modify_module_row_event_can_alter_row(): void
	{
		$modules = [
			$this->create_row(1, 0, 1, 2, 'ucp_main', 'front', 'UCP_MAIN_FRONT'),
		];

		$auth = $this->createMock(module_auth::class);
		$auth->method('is_authorized')->willReturn(true);

		$lang_loader = $this->createMock(language_loader::class);
		$language = $this->createMock(language::class);
		$language->method('lang_raw')->willReturnArgument(0);

		$dispatcher = $this->createMock(dispatcher_interface::class);
		$dispatcher->expects($this->once())
			->method('trigger_event')
			->with('core.modify_module_row', $this->isType('array'))
			->willReturnCallback(function (string $event, array $data) {
				$data['module_row']['url_extra'] = 'custom=1';
				return $data;
			});

		$builder = new tree_builder($auth, $lang_loader, $language, $dispatcher);
		$rows = $builder->build('ucp', ['modules' => $modules, 'parents' => [1 => []]]);

		$this->assertCount(1, $rows);
		$this->assertSame('custom=1', $rows[0]['url_extra']);
	}

	public function test_p_master_list_modules_appends_multiple_classes(): void
	{
		global $phpbb_container, $phpbb_root_path;

		$previous_container = $phpbb_container ?? null;
		$previous_root_path = $phpbb_root_path ?? null;
		$phpbb_root_path = __DIR__ . '/../../phpBB/';

		try
		{
			$repository = $this->createMock(repository::class);
			$repository->method('sanitize_class')->willReturnArgument(0);
			$repository->method('get_modules')->willReturn([
				'modules'	=> [],
				'parents'	=> [10 => []],
			]);

			$tree_builder = $this->createMock(tree_builder::class);
			$tree_builder->method('build')->willReturnCallback(function (string $class) {
				return [['id' => $class === 'ucp' ? 1 : 2, 'name' => $class . '_test', 'mode' => 'main']];
			});

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnCallback(function (string $id) use ($repository, $tree_builder) {
				return $id === 'module.repository' ? $repository : $tree_builder;
			});

			$phpbb_container = $container;

			$master = new p_master();
			$master->list_modules('ucp');
			$master->list_modules('mcp');

			$this->assertCount(2, $master->module_ary);
			$this->assertSame('ucp_test', $master->module_ary[0]['name']);
			$this->assertSame('mcp_test', $master->module_ary[1]['name']);
		}
		finally
		{
			$phpbb_container = $previous_container;
			$phpbb_root_path = $previous_root_path;
		}
	}
}
