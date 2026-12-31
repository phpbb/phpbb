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
use phpbb\auth\auth as phpbb_auth;
use phpbb\config\config;
use phpbb\event\dispatcher_interface;
use phpbb\module\auth as module_auth;
use phpbb\request\request_interface;
use Symfony\Component\DependencyInjection\ContainerInterface;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_module_auth_test extends phpbb_test_case
{
	/** @var module_auth */
	protected $module_auth;

	/** @var \PHPUnit\Framework\MockObject\MockObject&phpbb_auth */
	protected $auth;

	/** @var config */
	protected $config;

	/** @var \PHPUnit\Framework\MockObject\MockObject&ContainerInterface */
	protected $container;

	/** @var \PHPUnit\Framework\MockObject\MockObject&request_interface */
	protected $request;

	/** @var phpbb_mock_extension_manager */
	protected $extension_manager;

	/** @var phpbb_mock_event_dispatcher */
	protected $dispatcher;

	protected function setUp(): void
	{
		$this->auth = $this->createMock(phpbb_auth::class);
		$this->auth->method('acl_get')->willReturnCallback(function ($opt, $f = 0) {
			if ($opt === 'a_board')
			{
				return true;
			}
			if ($opt === 'm_approve')
			{
				return (int) $f === 5;
			}
			return false;
		});
		$this->auth->method('acl_getf_global')->willReturnCallback(function ($opt) {
			return $opt === 'm_approve';
		});

		$this->config = new config([
			'email_enable'	=> '1',
			'allow_avatar'	=> '0',
			'auth_method'	=> 'oauth',
		]);

		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('hasParameter')->willReturnCallback(function ($param) {
			return in_array($param, ['extensions.enable_catalog', 'disabled.param'], true);
		});
		$this->container->method('getParameter')->willReturnCallback(function ($param) {
			return $param === 'extensions.enable_catalog';
		});

		$this->request = $this->createMock(request_interface::class);
		$this->request->method('variable')->willReturnCallback(function ($var, $default = false) {
			return $var === 'special_flag' ? '1' : $default;
		});

		$this->extension_manager = new phpbb_mock_extension_manager(
			__DIR__ . '/',
			[
				'vendor/enabled' => [
					'ext_name'		=> 'vendor/enabled',
					'ext_active'	=> '1',
					'ext_path'		=> 'ext/vendor/enabled/',
				],
				'vendor/disabled' => [
					'ext_name'		=> 'vendor/disabled',
					'ext_active'	=> '0',
					'ext_path'		=> 'ext/vendor/disabled/',
				],
			]
		);

		$this->dispatcher = new phpbb_mock_event_dispatcher();

		$this->module_auth = new module_auth(
			$this->auth,
			$this->config,
			$this->container,
			$this->request,
			$this->extension_manager,
			$this->dispatcher
		);
	}

	public static function is_authorized_data(): array
	{
		return [
			'empty string allows access'			=> ['', 0, true],
			'whitespace only allows access'			=> ['   ', 0, true],
			'acl true'								=> ['acl_a_board', 0, true],
			'acl false'								=> ['acl_a_nonexistent', 0, false],
			'acl with forum id true'				=> ['acl_m_approve,$id', 5, true],
			'acl with spaced forum id true'			=> ['acl_m_approve , $id', 5, true],
			'acl with forum id false'				=> ['acl_m_approve,$id', 2, false],
			'aclf true'								=> ['aclf_m_approve', 0, true],
			'aclf false'							=> ['aclf_m_warn', 0, false],
			'cfg true'								=> ['cfg_email_enable', 0, true],
			'cfg false'								=> ['cfg_allow_avatar', 0, false],
			'diparam true'							=> ['diparam_extensions.enable_catalog', 0, true],
			'diparam false'							=> ['diparam_disabled.param', 0, false],
			'diparam missing'						=> ['diparam_missing.param', 0, false],
			'request true'							=> ['request_special_flag', 0, true],
			'request false'							=> ['request_other_flag', 0, false],
			'ext enabled'							=> ['ext_vendor/enabled', 0, true],
			'ext disabled'							=> ['ext_vendor/disabled', 0, false],
			'ext missing'							=> ['ext_vendor/missing', 0, false],
			'authmethod match'						=> ['authmethod_oauth', 0, true],
			'authmethod mismatch'					=> ['authmethod_db', 0, false],
			'forum id truthy'						=> ['$id', 5, true],
			'forum id falsy'						=> ['$id', 0, false],
			'negated forum id when 0'				=> ['!$id', 0, true],
			'negated forum id when non-zero'		=> ['!$id', 5, false],
			'and true'								=> ['acl_a_board && cfg_email_enable', 0, true],
			'and false'								=> ['acl_a_board && cfg_allow_avatar', 0, false],
			'or true'								=> ['cfg_allow_avatar || acl_a_board', 0, true],
			'or false'								=> ['cfg_allow_avatar || acl_a_nonexistent', 0, false],
			'precedence and binds tighter than or'	=> ['acl_a_board || acl_a_nonexistent && cfg_allow_avatar', 0, true],
			'mcp approve_details with forum 5'		=> ['acl_m_approve,$id || (!$id && aclf_m_approve)', 5, true],
			'mcp approve_details with forum 0'		=> ['acl_m_approve,$id || (!$id && aclf_m_approve)', 0, true],
			'mcp approve_details with forum 2'		=> ['acl_m_approve,$id || (!$id && aclf_m_approve)', 2, false],
		];
	}

	#[DataProvider('is_authorized_data')]
	public function test_is_authorized(string $module_auth, int $forum_id, bool $expected): void
	{
		$this->assertSame($expected, $this->module_auth->is_authorized($module_auth, $forum_id));
	}

	public function test_custom_event_token(): void
	{
		$dispatcher = $this->createMock(dispatcher_interface::class);
		$dispatcher->method('trigger_event')->willReturnCallback(function ($event_name, $data) {
			if ($event_name === 'core.module_auth')
			{
				$data['valid_tokens']['custom_([a-z]+)'] = '(\'\\1\' === \'ok\')';
			}
			return $data;
		});

		$authorizer = new module_auth(
			$this->auth,
			$this->config,
			$this->container,
			$this->request,
			$this->extension_manager,
			$dispatcher
		);

		$this->assertTrue($authorizer->is_authorized('custom_ok', 0));
		$this->assertFalse($authorizer->is_authorized('custom_no', 0));
	}

	public function test_p_master_delegates_to_container_service(): void
	{
		global $phpbb_container;

		$previous_container = $phpbb_container ?? null;

		try
		{
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')
				->with('module.auth')
				->willReturn($this->module_auth);

			$phpbb_container = $container;

			$this->assertTrue(p_master::module_auth('acl_a_board && cfg_email_enable', 0));
			$this->assertFalse(p_master::module_auth('acl_a_board && cfg_allow_avatar', 0));
		}
		finally
		{
			$phpbb_container = $previous_container;
		}
	}
}
