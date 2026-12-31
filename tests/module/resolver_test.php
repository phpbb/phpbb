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

use phpbb\auth\auth as phpbb_auth;
use phpbb\module\resolver;
use phpbb\request\request_interface;
use phpbb\user;
use Symfony\Component\DependencyInjection\ContainerInterface;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_module_resolver_test extends phpbb_test_case
{
	/** @var \PHPUnit\Framework\MockObject\MockObject&phpbb_auth */
	protected $auth;

	/** @var \PHPUnit\Framework\MockObject\MockObject&request_interface */
	protected $request;

	/** @var \PHPUnit\Framework\MockObject\MockObject&user */
	protected $user;

	/** @var array<int, array<string, mixed>> */
	protected $modules;

	/** @var array<int, array<int, mixed>> */
	protected $parents;

	protected function setUp(): void
	{
		$this->auth = $this->createMock(phpbb_auth::class);
		$this->request = $this->createMock(request_interface::class);
		$this->user = $this->createMock(user::class);
		$this->user->data = ['user_perm_from' => 0];

		$this->modules = [
			['id' => 1, 'parent' => 0, 'cat' => true, 'name' => '', 'mode' => '', 'display' => 1, 'left' => 1, 'right' => 10],
			['id' => 2, 'parent' => 1, 'cat' => true, 'name' => '', 'mode' => '', 'display' => 1, 'left' => 2, 'right' => 9],
			['id' => 3, 'parent' => 2, 'cat' => false, 'name' => 'acp_main', 'mode' => 'main', 'display' => 1, 'left' => 3, 'right' => 4],
			['id' => 4, 'parent' => 2, 'cat' => false, 'name' => 'acp_board', 'mode' => 'settings', 'display' => 1, 'left' => 5, 'right' => 6],
			['id' => 5, 'parent' => 2, 'cat' => false, 'name' => 'acp_board', 'mode' => 'hidden', 'display' => 0, 'left' => 7, 'right' => 8],
			['id' => 6, 'parent' => 0, 'cat' => true, 'name' => '', 'mode' => '', 'display' => 1, 'left' => 11, 'right' => 18],
			['id' => 7, 'parent' => 6, 'cat' => true, 'name' => '', 'mode' => '', 'display' => 1, 'left' => 12, 'right' => 17],
			['id' => 8, 'parent' => 7, 'cat' => false, 'name' => 'acp_board', 'mode' => 'settings', 'display' => 1, 'left' => 13, 'right' => 14],
			['id' => 9, 'parent' => 7, 'cat' => false, 'name' => 'vendor\\ext\\acp\\foo_module', 'mode' => 'manage', 'display' => 1, 'left' => 15, 'right' => 16],
		];

		$this->parents = [
			1 => [],
			2 => [1 => 0],
			3 => [1 => 0, 2 => 1],
			4 => [1 => 0, 2 => 1],
			5 => [1 => 0, 2 => 1],
			6 => [],
			7 => [6 => 0],
			8 => [6 => 0, 7 => 6],
			9 => [6 => 0, 7 => 6],
		];
	}

	public function test_resolve_active_defaults_to_first_displayed_module(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents);

		$this->assertNotNull($resolved);
		$this->assertSame(2, $resolved['row_id']);
		$this->assertSame(3, $resolved['module']['id']);
		$this->assertSame([1 => 0, 2 => 1], $resolved['parents']);
	}

	public function test_resolve_active_by_short_name_and_mode(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'board', 'settings');

		$this->assertNotNull($resolved);
		$this->assertSame(4, $resolved['module']['id']);
	}

	public function test_resolve_active_by_category_id_selects_first_displayed_descendant(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 6);

		$this->assertNotNull($resolved);
		$this->assertSame(8, $resolved['module']['id']);
	}

	public function test_resolve_active_by_module_name_without_mode_selects_first_mode(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'board');

		$this->assertNotNull($resolved);
		$this->assertSame(4, $resolved['module']['id']);
	}

	public function test_resolve_active_hidden_mode_is_accessible_when_explicitly_requested(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'board', 'hidden');

		$this->assertNotNull($resolved);
		$this->assertSame(5, $resolved['module']['id']);
	}

	public function test_resolve_active_with_icat_disambiguates_duplicate_module(): void
	{
		$this->request->method('variable')->willReturnCallback(function (string $name, $default = '') {
			return $name === 'icat' ? '6' : $default;
		});
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'board', 'settings');

		$this->assertNotNull($resolved);
		$this->assertSame(8, $resolved['module']['id']);
	}

	public function test_resolve_active_restores_backslashes_in_extension_class(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'vendor-ext-acp-foo_module', 'manage');

		$this->assertNotNull($resolved);
		$this->assertSame(9, $resolved['module']['id']);
	}

	public function test_resolve_active_falls_back_to_main_in_acp_switchperm_mode(): void
	{
		$this->request->method('variable')->willReturn('');
		$this->user->data = ['user_perm_from' => 42];
		$this->auth->method('acl_get')->with('a_switchperm')->willReturn(true);

		$resolver = new resolver($this->auth, $this->request, $this->user);
		$resolved = $resolver->resolve_active('acp', $this->modules, $this->parents, 'board', 'settings');

		$this->assertNotNull($resolved);
		$this->assertSame(3, $resolved['module']['id']);
	}

	public function test_resolve_active_returns_null_when_not_found(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$this->assertNull($resolver->resolve_active('acp', $this->modules, $this->parents, 'nonexistent', 'foo'));
	}

	public function test_is_loaded_and_is_active(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$this->assertTrue($resolver->is_loaded('acp', $this->modules, 'board'));
		$this->assertTrue($resolver->is_loaded('acp', $this->modules, 'board', 'hidden'));
		$this->assertTrue($resolver->is_loaded('acp', $this->modules, 'vendor\\ext\\acp\\foo_module', 'manage'));
		$this->assertFalse($resolver->is_loaded('acp', $this->modules, 'board', 'nonexistent'));
		$this->assertFalse($resolver->is_loaded('acp', $this->modules, 'missing'));

		$this->assertTrue($resolver->is_active('acp', $this->modules, 'board', 'settings'));
		$this->assertTrue($resolver->is_active('acp', $this->modules, 4, 'settings'));
		$this->assertFalse($resolver->is_active('acp', $this->modules, 'board', 'hidden'));
	}

	public function test_set_display_and_adjust_url(): void
	{
		$this->request->method('variable')->willReturn('');
		$resolver = new resolver($this->auth, $this->request, $this->user);

		$updated = $resolver->set_display('acp', $this->modules, 'board', 'settings', false);
		$this->assertSame(0, $updated[3]['display']);
		$this->assertSame(0, $updated[7]['display']);
		$this->assertSame(1, $this->modules[3]['display']);

		$updated[3]['url_extra'] = 'f=2';
		$updated = $resolver->adjust_url($updated, 3, '&amp;u=42');
		$this->assertSame('f=2&amp;u=42', $updated[3]['url_extra']);

		$updated = $resolver->adjust_url($updated, 3, '&amp;u=42');
		$this->assertSame('f=2&amp;u=42', $updated[3]['url_extra']);
	}

	public function test_p_master_set_active_is_idempotent(): void
	{
		global $phpbb_container, $phpbb_root_path;

		$previous_container = $phpbb_container ?? null;
		$previous_root_path = $phpbb_root_path ?? null;
		$phpbb_root_path = __DIR__ . '/../../phpBB/';

		try
		{
			$this->request->method('variable')->willReturn('');
			$resolver = new resolver($this->auth, $this->request, $this->user);

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->with('module.resolver')->willReturn($resolver);
			$phpbb_container = $container;

			$master = new p_master();
			$master->p_class = 'acp';
			$master->module_ary = $this->modules;
			$master->module_parents = $this->parents;

			$master->set_active('board', 'settings');
			$this->assertSame(4, $master->active_module);
			$this->assertSame(2, $master->p_parent);
			$this->assertSame('acp_board', $master->p_name);

			$master->set_active('vendor-ext-acp-foo_module', 'manage');
			$this->assertSame(9, $master->active_module);
			$this->assertSame(7, $master->p_parent);
			$this->assertSame('vendor\\ext\\acp\\foo_module', $master->p_name);
		}
		finally
		{
			$phpbb_container = $previous_container;
			$phpbb_root_path = $previous_root_path;
		}
	}
}
