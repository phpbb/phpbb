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

use phpbb\language\language;
use phpbb\module\renderer;
use phpbb\template\template;
use phpbb\user;

class phpbb_module_renderer_test extends phpbb_test_case
{
	public function test_assign_tpl_vars_builds_navigation_and_skips_empty_displayed_categories(): void
	{
		$language = $this->createMock(language::class);
		$template = $this->createMock(template::class);
		$user = $this->createMock(user::class);

		$assigned_blocks = [];
		$template->method('assign_block_vars')->willReturnCallback(function (string $block, array $vars) use (&$assigned_blocks) {
			$assigned_blocks[$block][] = $vars;
		});

		$modules = [
			[
				'depth'			=> 0,
				'id'			=> 1,
				'parent'		=> 0,
				'cat'			=> true,
				'is_duplicate'	=> false,
				'name'			=> '',
				'mode'			=> '',
				'display'		=> 1,
				'url_extra'		=> '',
				'lang'			=> 'General',
				'langname'		=> 'ACP_CAT_GENERAL',
				'left'			=> 1,
				'right'			=> 6,
			],
			[
				'depth'			=> 1,
				'id'			=> 2,
				'parent'		=> 1,
				'cat'			=> true,
				'is_duplicate'	=> false,
				'name'			=> '',
				'mode'			=> '',
				'display'		=> 1,
				'url_extra'		=> '',
				'lang'			=> 'Board Config',
				'langname'		=> 'ACP_BOARD_CONFIG',
				'left'			=> 2,
				'right'			=> 5,
			],
			[
				'depth'			=> 2,
				'id'			=> 3,
				'parent'		=> 2,
				'cat'			=> false,
				'is_duplicate'	=> true,
				'name'			=> 'vendor\\ext\\acp\\main_module',
				'mode'			=> 'settings',
				'display'		=> 1,
				'url_extra'		=> 'foo=1',
				'lang'			=> 'Settings',
				'langname'		=> 'ACP_SETTINGS',
				'left'			=> 3,
				'right'			=> 4,
			],
			[
				'depth'			=> 0,
				'id'			=> 4,
				'parent'		=> 0,
				'cat'			=> true,
				'is_duplicate'	=> false,
				'name'			=> '',
				'mode'			=> '',
				'display'		=> 1,
				'url_extra'		=> '',
				'lang'			=> 'Hidden Tab',
				'langname'		=> 'ACP_HIDDEN_TAB',
				'left'			=> 7,
				'right'			=> 10,
			],
			[
				'depth'			=> 1,
				'id'			=> 5,
				'parent'		=> 4,
				'cat'			=> false,
				'is_duplicate'	=> false,
				'name'			=> 'acp_hidden',
				'mode'			=> 'view',
				'display'		=> 0,
				'url_extra'		=> '',
				'lang'			=> 'Hidden View',
				'langname'		=> 'ACP_HIDDEN_VIEW',
				'left'			=> 8,
				'right'			=> 9,
			],
		];

		$renderer = new renderer($language, $template, $user);
		$renderer->assign_tpl_vars('index.php?sid=abc', $modules, 3, 2, [1 => 0, 2 => 1]);

		$this->assertCount(1, $assigned_blocks['t_block1']);
		$this->assertSame('General', $assigned_blocks['t_block1'][0]['L_TITLE']);
		$this->assertTrue($assigned_blocks['t_block1'][0]['S_SELECTED']);

		$this->assertCount(1, $assigned_blocks['t_block2']);
		$this->assertSame('Board Config', $assigned_blocks['t_block2'][0]['L_TITLE']);

		$this->assertCount(1, $assigned_blocks['t_block2.t_block3']);
		$this->assertSame(
			'index.php?sid=abc&amp;i=vendor-ext-acp-main_module&amp;icat=1&amp;mode=settings&amp;foo=1',
			$assigned_blocks['t_block2.t_block3'][0]['U_TITLE']
		);

		$this->assertCount(3, $assigned_blocks['navlinks']);
		$this->assertSame(['General', 'Board Config', 'Settings'], array_column($assigned_blocks['navlinks'], 'BREADCRUMB_NAME'));
	}

	public function test_get_tpl_name_and_page_title(): void
	{
		$language = $this->createMock(language::class);
		$language->method('is_set')->willReturnCallback(function (string $key) {
			return $key === 'ACP_BOARD_SETTINGS';
		});
		$language->method('lang_raw')->with('ACP_BOARD_SETTINGS')->willReturn('Board settings');

		$template = $this->createMock(template::class);
		$user = $this->createMock(user::class);

		$renderer = new renderer($language, $template, $user);

		$this->assertSame('.html', $renderer->get_tpl_name(null));
		$this->assertSame('', $renderer->get_page_title(null));

		$instance = new stdClass();
		$instance->tpl_name = 'acp_board';
		$instance->page_title = 'ACP_BOARD_SETTINGS';

		$this->assertSame('acp_board.html', $renderer->get_tpl_name($instance));
		$this->assertSame('Board settings', $renderer->get_page_title($instance));

		$instance->page_title = 'Literal Custom Title';
		$this->assertSame('Literal Custom Title', $renderer->get_page_title($instance));
	}
}
