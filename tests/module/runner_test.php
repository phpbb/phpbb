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
use phpbb\module\runner;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use Symfony\Component\DependencyInjection\ContainerInterface;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_test_stateless_ucp_sample
{
	public $parent;
	public $u_action = '';
	public $module_path = '';
	public $called_with = [];
	public $parent_module_during_main = null;

	public function __construct($parent)
	{
		$this->parent = $parent;
	}

	public function main($id, $mode): void
	{
		$this->called_with = [$id, $mode];
		if (is_object($this->parent) && isset($this->parent->module))
		{
			$this->parent_module_during_main = $this->parent->module;
		}
	}
}

class phpbb_module_runner_test extends phpbb_test_case
{
	public function test_run_instantiates_configures_and_executes_module(): void
	{
		global $phpbb_dispatcher;

		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		try
		{
			$language = $this->createMock(language::class);
			$request = $this->createMock(request_interface::class);
			$request->method('variable')->willReturn('');
			$template = $this->createMock(template::class);

			$user = $this->createMock(user::class);
			$user->page = [
				'page_dir'	=> '',
				'page_name'	=> 'ucp.php',
			];

			$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php');

			$this->assertSame('acp_board', $runner->resolve_module_name('acp', 'board'));
			$this->assertSame('acp_board', $runner->resolve_module_name('acp', 'acp_board'));

			$active_row = [
				'id'			=> 10,
				'parent'		=> 1,
				'is_duplicate'	=> false,
				'url_extra'		=> 'extra=1',
			];

			$parent = new stdClass();
			$instance = $runner->run(
				'ucp',
				'./includes/',
				'phpbb_test_stateless_ucp_sample',
				'front',
				$active_row,
				$parent,
				'ucp.php'
			);

			$this->assertInstanceOf(phpbb_test_stateless_ucp_sample::class, $instance);
			$this->assertSame($parent, $instance->parent);
			$this->assertSame('./includes/ucp/', $instance->module_path);
			$this->assertStringStartsWith('ucp.php?i=phpbb_test_stateless_ucp_sample', $instance->u_action);
			$this->assertStringContainsString('mode=front', $instance->u_action);
			$this->assertStringContainsString('&amp;extra=1', $instance->u_action);
			$this->assertSame(['phpbb_test_stateless_ucp_sample', 'front'], $instance->called_with);
		}
		finally
		{
			$phpbb_dispatcher = $previous_dispatcher;
		}
	}

	public function test_p_master_load_sets_module_property_before_executing_main(): void
	{
		global $phpbb_container, $phpbb_dispatcher, $phpbb_root_path;

		$previous_container = $phpbb_container ?? null;
		$previous_dispatcher = $phpbb_dispatcher ?? null;
		$previous_root_path = $phpbb_root_path ?? null;
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$phpbb_root_path = __DIR__ . '/../../phpBB/';

		try
		{
			$language = $this->createMock(language::class);
			$request = $this->createMock(request_interface::class);
			$request->method('variable')->willReturn('');
			$template = $this->createMock(template::class);
			$user = $this->createMock(user::class);
			$user->page = ['page_dir' => '', 'page_name' => 'ucp.php'];

			$runner = new runner($language, $request, $template, $user, './', 'adm/', 'php');

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->with('module.runner')->willReturn($runner);
			$phpbb_container = $container;

			$master = new p_master();
			$master->load('ucp', 'phpbb_test_stateless_ucp_sample', 'direct');

			$this->assertInstanceOf(phpbb_test_stateless_ucp_sample::class, $master->module);
			$this->assertSame($master->module, $master->module->parent_module_during_main);
		}
		finally
		{
			$phpbb_container = $previous_container;
			$phpbb_dispatcher = $previous_dispatcher;
			$phpbb_root_path = $previous_root_path;
		}
	}
}
