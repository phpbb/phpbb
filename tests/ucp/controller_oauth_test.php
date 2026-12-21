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

use phpbb\auth\provider\oauth\oauth as oauth_provider;
use phpbb\auth\provider_collection;
use phpbb\exception\http_exception;
use phpbb\ucp\controller\oauth;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\DataProvider;

class phpbb_ucp_controller_oauth_test extends phpbb_test_case
{
	/** @var provider_collection|\PHPUnit\Framework\MockObject\MockObject */
	protected $auth_collection;

	/** @var \phpbb\request\request_interface|\PHPUnit\Framework\MockObject\MockObject */
	protected $request;

	/** @var \phpbb\controller\helper|\PHPUnit\Framework\MockObject\MockObject */
	protected $helper;

	/** @var oauth */
	protected $controller;

	protected function setUp(): void
	{
		parent::setUp();

		$this->auth_collection = $this->createMock(provider_collection::class);
		$this->request = $this->createMock(\phpbb\request\request::class);
		$this->helper = $this->createMock(\phpbb\controller\helper::class);

		$user = $this->createMock(\phpbb\user::class);
		$user->data = ['user_id' => ANONYMOUS, 'is_registered' => false];

		$this->controller = new oauth(
			$this->auth_collection,
			$this->createMock(\phpbb\captcha\factory::class),
			new \phpbb\config\config([]),
			new phpbb_mock_event_dispatcher(),
			$this->helper,
			$this->createMock(\phpbb\language\language::class),
			$this->request,
			$this->createMock(\phpbb\template\template::class),
			$user,
			'',
			'php'
		);
	}

	public static function non_oauth_provider_data(): array
	{
		return [
			[\phpbb\auth\provider\db::class],
			[\phpbb\auth\provider\apache::class],
			[\phpbb\auth\provider\ldap::class],
			[\phpbb\auth\provider\provider_interface::class],
		];
	}

	public static function controller_action_data(): array
	{
		return [
			['authenticate', ['google']],
			['login', ['google']],
			['link_account', []],
		];
	}

	public static function non_oauth_action_data(): array
	{
		$data = [];

		foreach (self::non_oauth_provider_data() as $provider)
		{
			foreach (self::controller_action_data() as $action)
			{
				$data[] = array_merge($provider, $action);
			}
		}

		return $data;
	}

	#[DataProvider('non_oauth_action_data')]
	public function test_unavailable_without_oauth_provider(string $provider_class, string $action, array $arguments)
	{
		$provider = $this->createMock($provider_class);
		// None of these may be reached if the controller is not available
		$provider->expects($this->never())->method('get_auth_link_data');
		$provider->expects($this->never())->method('login');
		$provider->expects($this->never())->method('login_link_has_necessary_data');
		$provider->expects($this->never())->method('link_account');

		$this->auth_collection->method('get_provider')->willReturn($provider);

		// Request must not be modified before the provider has been checked
		$this->request->expects($this->never())->method('overwrite');

		try
		{
			$this->controller->$action(...$arguments);
			$this->fail('Expected http_exception was not thrown');
		}
		catch (http_exception $e)
		{
			$this->assertEquals(Response::HTTP_NOT_FOUND, $e->getStatusCode());
			$this->assertEquals('PAGE_NOT_FOUND', $e->getMessage());
		}
	}

	public function test_authenticate_available_with_oauth_provider()
	{
		$provider = $this->createMock(oauth_provider::class);
		$provider->expects($this->once())
			->method('get_auth_link_data')
			->willReturn(null);
		$this->auth_collection->method('get_provider')->willReturn($provider);

		$this->request->expects($this->once())
			->method('overwrite')
			->with('oauth_service', 'google');

		// Passing the oauth check leads to the auth link data check
		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('UCP_AUTH_LINK_NOT_SUPPORTED');

		$this->controller->authenticate('google');
	}

	public function test_link_account_available_with_oauth_provider()
	{
		global $phpbb_dispatcher;

		// Needed by build_hidden_fields()
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		$provider = $this->createMock(oauth_provider::class);
		$provider->expects($this->once())
			->method('login_link_has_necessary_data')
			->willReturn('LOGIN_LINK_MISSING_DATA');
		$provider->expects($this->never())->method('link_account');
		$this->auth_collection->method('get_provider')->willReturn($provider);

		$this->request->method('variable_names')->willReturn([]);

		$response = new Response();
		$this->helper->expects($this->once())
			->method('render')
			->with('ucp_login_link.html')
			->willReturn($response);

		$this->assertSame($response, $this->controller->link_account());
	}
}
