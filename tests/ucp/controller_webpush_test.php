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

use phpbb\exception\http_exception;
use phpbb\notification\type\quote;
use phpbb\request\request_interface;
use phpbb\ucp\controller\webpush;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\DataProvider;

class test_ucp_controller_webpush_test extends phpbb_database_test_case
{
	private const SUBSCRIPTION_PUBLIC_KEY = 'BIcGkq1Ncj3a2-J0UW-1A0NETLjvxZzNLiYBiPVMKNjgwmwPi5jyK87VfS4FZn9n7S9pLMQzjV3LmFuOnRSOvmI';
	private const SUBSCRIPTION_AUTH_TOKEN = 'AAAAAAAAAAAAAAAAAAAAAA';

	protected $auth;
	protected $avatar_helper;
	protected $config;
	protected $controller;
	protected $controller_helper;
	protected $db;
	protected $dispatcher;
	protected $form_helper;
	protected $language;
	protected $notification_manager;
	protected $path_helper;
	protected $phpbb_root_path;
	protected $php_ext;
	protected $request;
	protected $template;
	protected $user;
	protected $user_loader;

	protected function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/webpush.xml');
	}

	protected function setUp(): void
	{
		global $auth, $config, $phpbb_dispatcher, $user, $phpbb_root_path, $phpEx;

		parent::setUp();

		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		$this->auth = $this->createMock(\phpbb\auth\auth::class);
		$auth = $this->auth;
		$this->avatar_helper = $this->createMock(\phpbb\avatar\helper::class);
		$this->config = new \phpbb\config\config([
			'allow_nocensors'	=> false,
			'sitename'			=> 'yourdomain.com',
			'force_server_vars'	=> true,
			'server_protocol'	=> 'https://',
			'server_name'		=> 'example.com',
			'server_port'		=> 443,
			'script_path'		=> '/forum',
			'cookie_secure'		=> true,
		]);
		$config = $this->config;
		$this->controller_helper = $this->createMock(\phpbb\controller\helper::class);
		$this->db = $this->new_dbal();
		$this->dispatcher = $this->createMock(\phpbb\event\dispatcher::class);
		$this->form_helper = $this->createMock(\phpbb\form\form_helper::class);
		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$this->language = new \phpbb\language\language($lang_loader);
		$this->notification_manager = $this->createMock(\phpbb\notification\manager::class);
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $phpEx;
		$symfony_request = $this->createMock(\phpbb\symfony_request::class);
		$this->request = $this->createMock(request_interface::class);
		$this->template = $this->createMock(\Twig\Environment::class);
		$this->user = new \phpbb\user($this->language, '\phpbb\datetime');

		$user = $this->user;
		$this->user_loader = new \phpbb\user_loader($this->avatar_helper, $this->db, $this->phpbb_root_path, $this->php_ext, 'phpbb_users');
		$this->path_helper = new \phpbb\path_helper($symfony_request, $this->request, $phpbb_root_path, $phpEx);

		$this->controller = new webpush(
			$this->config,
			$this->controller_helper,
			$this->db,
			$this->dispatcher,
			$this->form_helper,
			$this->language,
			$this->notification_manager,
			$this->path_helper,
			$this->request,
			$this->user_loader,
			$this->user,
			$this->template,
			'phpbb_notification_push',
			'phpbb_push_subscriptions'
		);
	}

	public static function data_notification_exceptions(): array
	{
		return [
			'not_ajax' => [
				false,
				false,
				USER_NORMAL,
				2,
				[],
				'NO_AUTH_OPERATION',
			],
			'is_bot' => [
				true,
				true,
				USER_NORMAL,
				2,
				[],
				'NO_AUTH_OPERATION',
			],
			'inactive_user' => [
				true,
				false,
				USER_INACTIVE,
				2,
				[],
				'NO_AUTH_OPERATION',
			],
			'ignore_user' => [
				true,
				false,
				USER_IGNORE,
				2,
				[],
				'NO_AUTH_OPERATION',
			],
			'no_notification' => [
				true,
				false,
				USER_NORMAL,
				2,
				[],
				'AJAX_ERROR_TEXT',
			],
			'no_notification_anonymous' => [
				true,
				false,
				USER_NORMAL,
				ANONYMOUS,
				[
					['token', '', false, request_interface::REQUEST, 'foobar'],
				],
				'AJAX_ERROR_TEXT',
			],
			'no_notification_anonymous_no_token' => [
				true,
				false,
				USER_NORMAL,
				ANONYMOUS,
				[],
				'NO_AUTH_OPERATION',
			],
		];
	}

	#[DataProvider('data_notification_exceptions')]
	public function test_notification_no_data($is_ajax, $is_bot, $user_type, $user_id, $request_data, $expected_message)
	{
		$this->request->method('is_ajax')->willReturn($is_ajax);
		$this->request->expects($this->any())
			->method('variable')
			->willReturnMap($request_data);
		$this->user->data = [
			'is_bot'		=> $is_bot,
			'user_type'		=> $user_type,
			'user_id'		=> $user_id,
		];

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage($expected_message);

		$this->controller->notification();
	}

	public function test_get_user_notification()
	{
		global $cache;
		$cache = $this->createMock(\phpbb\cache\service::class);
		$cache->method('obtain_word_list')->willReturn([]);

		$this->auth->method('acl_get')->willReturn(true);

		$this->notification_manager->method('get_item_type_class')
			->willReturnCallback(function(string $type_name, array $row_data) {
				$notification_type = new quote(
					$this->avatar_helper,
					$this->controller_helper,
					$this->db,
					$this->language,
					$this->user,
					$this->auth,
					$this->phpbb_root_path,
					$this->php_ext,
					'phpbb_notifications'
				);

				$notification_type->set_user_loader($this->user_loader);
				$notification_type->set_initial_data($row_data);

				return $notification_type;
			});

		$this->request->method('is_ajax')->willReturn(true);
		$this->request->expects($this->any())
			->method('variable')
			->willReturnMap([
				['token', '', false, request_interface::REQUEST, 'foobar'],
				['item_id', 0, false, request_interface::REQUEST, 1],
				['type_id', 0, false, request_interface::REQUEST, 4],
			]);
		$this->user->data = [
			'is_bot'		=> false,
			'user_type'		=> USER_NORMAL,
			'user_id'		=> 2,
			'user_options'	=> 230271,
		];

		$json_response = $this->controller->notification();

		$response_data = json_decode($json_response->getContent(), true);

		$this->assertEquals([
			'heading' => 'yourdomain.com',
			'title' => 'Quoted by Guest in:',
			'text' => '"Welcome to phpBB"',
			'url' => 'https://example.com/forum/phpBB/viewtopic.php?p=1#p1',
			'avatar' => [],
		], $response_data);
	}

	public function test_get_user_notification_anonymous()
	{
		global $cache;
		$cache = $this->createMock(\phpbb\cache\service::class);
		$cache->method('obtain_word_list')->willReturn([]);

		$this->auth->method('acl_get')->willReturn(true);

		$this->notification_manager->method('get_item_type_class')
			->willReturnCallback(function(string $type_name, array $row_data) {
				$notification_type = new quote(
					$this->avatar_helper,
					$this->controller_helper,
					$this->db,
					$this->language,
					$this->user,
					$this->auth,
					$this->phpbb_root_path,
					$this->php_ext,
					'phpbb_notifications'
				);

				$notification_type->set_user_loader($this->user_loader);
				$notification_type->set_initial_data($row_data);

				return $notification_type;
			});

		$this->request->method('is_ajax')->willReturn(true);
		$this->request->expects($this->any())
			->method('variable')
			->willReturnMap([
				['token', '', false, request_interface::REQUEST, '0ccf8fcd96a66297b77b66109cbe9870e1a6fa66e42b9bf36d1f2c7263240058'],
				['item_id', 0, false, request_interface::REQUEST, 1],
				['type_id', 0, false, request_interface::REQUEST, 4],
				['user_id', 0, false, request_interface::REQUEST, 2],
			]);
		$this->user->data = [
			'is_bot'		=> false,
			'user_type'		=> USER_NORMAL,
			'user_id'		=> ANONYMOUS,
			'user_options'	=> 230271,
		];

		$json_response = $this->controller->notification();

		$response_data = json_decode($json_response->getContent(), true);

		$this->assertEquals([
			'heading' => 'yourdomain.com',
			'title' => 'Quoted by Guest in:',
			'text' => '"Welcome to phpBB"',
			'url' => 'https://example.com/forum/phpBB/viewtopic.php?p=1#p1',
			'avatar' => [],
		], $response_data);
	}

	public function test_get_user_notification_anonymous_invalid_token()
	{
		global $cache;
		$cache = $this->createMock(\phpbb\cache\service::class);
		$cache->method('obtain_word_list')->willReturn([]);

		$this->auth->method('acl_get')->willReturn(true);

		$this->notification_manager->method('get_item_type_class')
			->willReturnCallback(function(string $type_name, array $row_data) {
				$notification_type = new quote(
					$this->avatar_helper,
					$this->controller_helper,
					$this->db,
					$this->language,
					$this->user,
					$this->auth,
					$this->phpbb_root_path,
					$this->php_ext,
					'phpbb_notifications'
				);

				$notification_type->set_user_loader($this->user_loader);
				$notification_type->set_initial_data($row_data);

				return $notification_type;
			});

		$this->request->method('is_ajax')->willReturn(true);
		$this->request->expects($this->any())
			->method('variable')
			->willReturnMap([
				['token', '', false, request_interface::REQUEST, '488c17afe4f18714c235b395e21b78df1c3d78bf1e13d0633ed9425d2eebf967'],
				['item_id', 0, false, request_interface::REQUEST, 1],
				['type_id', 0, false, request_interface::REQUEST, 4],
				['user_id', 0, false, request_interface::REQUEST, 2],
			]);
		$this->user->data = [
			'is_bot'		=> false,
			'user_type'		=> USER_NORMAL,
			'user_id'		=> ANONYMOUS,
			'user_options'	=> 230271,
		];

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NO_AUTH_OPERATION');

		$this->controller->notification();
	}

	public function test_get_user_notification_legacy()
	{
		global $cache;
		$cache = $this->createMock(\phpbb\cache\service::class);
		$cache->method('obtain_word_list')->willReturn([]);

		$this->auth->method('acl_get')->willReturn(true);

		$this->notification_manager->method('get_item_type_class')
			->willReturnCallback(function(string $type_name, array $row_data) {
				$notification_type = new quote(
					$this->avatar_helper,
					$this->controller_helper,
					$this->db,
					$this->language,
					$this->user,
					$this->auth,
					$this->phpbb_root_path,
					$this->php_ext,
					'phpbb_notifications'
				);

				$notification_type->set_user_loader($this->user_loader);
				$notification_type->set_initial_data($row_data);

				return $notification_type;
			});

		$this->request->method('is_ajax')->willReturn(true);
		$this->request->expects($this->any())
			->method('variable')
			->willReturnMap([
				['token', '', false, request_interface::REQUEST, 'foobar'],
				['item_id', 0, false, request_interface::REQUEST, 2],
				['type_id', 0, false, request_interface::REQUEST, 4],
			]);
		$this->user->data = [
			'is_bot'		=> false,
			'user_type'		=> USER_NORMAL,
			'user_id'		=> 2,
			'user_options'	=> 230271,
		];

		$json_response = $this->controller->notification();

		$response_data = json_decode($json_response->getContent(), true);

		$this->assertEquals([
			'heading' => 'yourdomain.com',
			'title' => 'Quoted by Guest in:',
			'text' => '"Welcome to phpBB"',
			'url' => 'https://example.com/forum/phpBB/viewtopic.php?p=1#p1',
			'avatar' => [],
		], $response_data);
	}

	public function test_worker()
	{
		$this->config['assets_version'] = '1.0';
		$this->config['force_server_vars'] = true;
		$this->config['server_protocol'] = 'https://';
		$this->config['server_name'] = 'example.com';
		$this->config['server_port'] = 443;
		$this->config['script_path'] = '/forum';
		$this->config['cookie_secure'] = true;
		$this->controller_helper->expects($this->once())
			->method('route')
			->with('phpbb_ucp_push_get_notification_controller')
			->willReturn('test_route');
		$this->template->expects($this->once())
			->method('render')
			->with('push_worker.js.twig', [
				'U_WEBPUSH_GET_NOTIFICATION'	=> 'test_route',
				'ASSETS_VERSION'				=> '1.0',
			])
			->willReturn('rendered_content');

		$response = $this->controller->worker();

		$this->assertInstanceOf(Response::class, $response);
		$this->assertEquals('application/javascript; charset=UTF-8', $response->headers->get('Content-Type'));
		$this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
		$this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
		$this->assertStringContainsString('must-revalidate', $response->headers->get('Cache-Control'));
		$this->assertEquals('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
		$this->assertEquals('rendered_content', $response->getContent());
		$this->assertNull($response->headers->get('X-PHPBB-IS-BOT'));
	}

	public function test_worker_bot()
	{
		$this->template->method('render')->willReturn('rendered_content');
		$this->controller_helper->method('route')->willReturn('test_route');
		$this->config['assets_version'] = '1.0';
		$this->user->data['is_bot'] = true;

		$response = $this->controller->worker();

		$this->assertEquals('yes', $response->headers->get('X-PHPBB-IS-BOT'));
	}

	public function test_check_subscribe_requests_invalid_form_token()
	{
		$this->form_helper->method('check_form_tokens')->willReturn(false);

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('FORM_INVALID');

		$check_subscribe_reflection = new ReflectionMethod($this->controller, 'check_subscribe_requests');
		$check_subscribe_reflection->invoke($this->controller);
	}

	public function test_check_subscribe_requests_anonymous_user()
	{
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = ANONYMOUS;

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NO_AUTH_OPERATION');

		$check_subscribe_reflection = new ReflectionMethod($this->controller, 'check_subscribe_requests');
		$check_subscribe_reflection->invoke($this->controller);
	}

	public function test_subscribe_success()
	{
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request([
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint',
			'expiration_time' => 0,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN]
		]);

		$response = $this->controller->subscribe($symfony_request);

		$this->assertInstanceOf(JsonResponse::class, $response);
		$this->assertEquals(['success' => true, 'form_tokens' => $this->form_helper->get_form_tokens(webpush::FORM_TOKEN_UCP)], json_decode($response->getContent(), true));

		// Get subscription data from database
		$sql = 'SELECT *
				FROM phpbb_push_subscriptions
				WHERE user_id = 2';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$this->assertEquals([
			'user_id' => '2',
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint',
			'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
			'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			'expiration_time' => 0,
			'subscription_id' => '1',
		], $row);
	}

	public static function data_subscribe_missing_endpoint(): array
	{
		return [
			'missing_endpoint'	=> [[
				'expiration_time'	=> 0,
				'keys'				=> ['p256dh' => 'test_p256dh', 'auth' => 'test_auth'],
			]],
			'null_endpoint'		=> [[
				'endpoint'			=> null,
				'expiration_time'	=> 0,
				'keys'				=> ['p256dh' => 'test_p256dh', 'auth' => 'test_auth'],
			]],
			'array_endpoint'	=> [[
				'endpoint'			=> ['https://fcm.googleapis.com/fcm/send/test_endpoint'],
				'expiration_time'	=> 0,
				'keys'				=> ['p256dh' => 'test_p256dh', 'auth' => 'test_auth'],
			]],
		];
	}

	#[DataProvider('data_subscribe_missing_endpoint')]
	public function test_subscribe_missing_endpoint(array $payload): void
	{
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request($payload);

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');

		$this->controller->subscribe($symfony_request);
	}

	public static function scalar_json_data(): array
	{
		return [
			'boolean' => ['true'],
			'number' => ['42'],
			'string' => ['"subscription"'],
			'null' => ['null'],
		];
	}

	#[DataProvider('scalar_json_data')]
	public function test_subscribe_rejects_scalar_json(string $payload): void
	{
		$this->configure_valid_subscription_request();

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');
		$this->controller->subscribe($this->create_raw_symfony_request($payload));
	}

	#[DataProvider('scalar_json_data')]
	public function test_unsubscribe_rejects_scalar_json(string $payload): void
	{
		$this->configure_valid_subscription_request();

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');
		$this->controller->unsubscribe($this->create_raw_symfony_request($payload));
	}

	public static function unsupported_endpoint_data(): array
	{
		return [
			'not a URL' => ['test_endpoint'],
			'deceptive exact host' => ['https://evilfcm.googleapis.com/fcm/send/test_endpoint'],
			'deceptive suffix host' => ['https://push.apple.com.attacker.example/3/device/test_endpoint'],
			'credentials' => ['https://user:pass@fcm.googleapis.com/fcm/send/test_endpoint'],
			'non-HTTPS port' => ['https://fcm.googleapis.com:8443/fcm/send/test_endpoint'],
		];
	}

	#[DataProvider('unsupported_endpoint_data')]
	public function test_subscribe_unsupported_endpoint(string $endpoint)
	{
		$this->dispatcher->method('trigger_event')->willReturnCallback(static function($event_name, $args) {
			return $args;
		});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request([
			'endpoint' => $endpoint,
			'expiration_time' => 0,
			'keys' => ['p256dh' => 'test_p256dh', 'auth' => 'test_auth']
		]);

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');

		$this->controller->subscribe($symfony_request);
	}
	public static function data_provider_subscribe_supported_endpoint(): array
	{
		return [
			'fcm' => ['https://fcm.googleapis.com/fcm/send/test_endpoint'],
			'google jmt' => ['https://jmt17.google.com/fcm/send/test_endpoint'],
			'apns' => ['https://api.push.apple.com/3/device/test_endpoint'],
			'apns_sandbox' => ['https://api.sandbox.push.apple.com/3/device/test_endpoint'],
		];
	}

	#[DataProvider('data_provider_subscribe_supported_endpoint')]
	public function test_subscribe_supported_endpoint($data_provider)
	{
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request([
			'endpoint' => $data_provider,
			'expiration_time' => 0,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN]
		]);

		$response = $this->controller->subscribe($symfony_request);

		$this->assertInstanceOf(JsonResponse::class, $response);
	}

	public function test_subscribe_success_event_endpoint()
	{
		// Mock triggering of expected event and add new valid endpoint
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				$args['allowed_services'][] = 'test.endpoint.com';
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request([
			'endpoint' => 'https://test.endpoint.com/send/candy/test_endpoint',
			'expiration_time' => 0,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN]
		]);

		$response = $this->controller->subscribe($symfony_request);

		$this->assertEquals(['success' => true, 'form_tokens' => $this->form_helper->get_form_tokens(webpush::FORM_TOKEN_UCP)], json_decode($response->getContent(), true));

		// Get subscription data from database
		$sql = 'SELECT *
				FROM phpbb_push_subscriptions
				WHERE user_id = 2
				ORDER BY subscription_id DESC';
		$result = $this->db->sql_query_limit($sql, 1);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$this->assertEquals([
			'user_id' => '2',
			'endpoint' => 'https://test.endpoint.com/send/candy/test_endpoint',
			'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
			'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			'expiration_time' => 0,
			'subscription_id' => $row['subscription_id'] ?? 0, // will have to take ID from database
		], $row);
	}

	public function test_unsubscribe_success()
	{
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$symfony_request = $this->create_symfony_request([
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint',
			'expiration_time' => 0,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN]
		]);

		$response = $this->controller->subscribe($symfony_request);

		$this->assertInstanceOf(JsonResponse::class, $response);
		$this->assertEquals(['success' => true, 'form_tokens' => $this->form_helper->get_form_tokens(webpush::FORM_TOKEN_UCP)], json_decode($response->getContent(), true));

		// Get subscription data from database
		$sql = 'SELECT *
				FROM phpbb_push_subscriptions
				WHERE user_id = 2';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$this->assertEquals([
			'user_id' => '2',
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint',
			'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
			'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			'expiration_time' => 0,
			'subscription_id' => '1',
		], $row);

		// Now unsubscribe
		$response = $this->controller->unsubscribe($symfony_request);

		$this->assertInstanceOf(JsonResponse::class, $response);
		$this->assertEquals(['success' => true, 'form_tokens' => $this->form_helper->get_form_tokens(webpush::FORM_TOKEN_UCP)], json_decode($response->getContent(), true));

		// Get subscription data from database
		$sql = 'SELECT *
				FROM phpbb_push_subscriptions
				WHERE user_id = 2
				  AND subscription_id = 1';
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		$this->assertEmpty($row);
	}

	public function test_subscribe_replaces_previous_subscription(): void
	{
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$sql = 'INSERT INTO phpbb_push_subscriptions ' . $this->db->sql_build_array('INSERT', [
			'user_id'			=> 2,
			'endpoint'			=> 'https://fcm.googleapis.com/fcm/send/old_endpoint',
			'expiration_time'	=> 0,
			'p256dh'			=> 'old_p256dh',
			'auth'				=> 'old_auth',
		]);
		$this->db->sql_query($sql);

		$symfony_request = $this->create_symfony_request([
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/new_endpoint',
			'previous_endpoint' => 'https://fcm.googleapis.com/fcm/send/old_endpoint',
			'expirationTime' => 42000,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN]
		]);

		$response = $this->controller->subscribe($symfony_request);

		$this->assertInstanceOf(JsonResponse::class, $response);
		$this->assertEquals(['success' => true, 'form_tokens' => $this->form_helper->get_form_tokens(webpush::FORM_TOKEN_UCP)], json_decode($response->getContent(), true));

		$subscriptions = $this->get_all_subscriptions(2);
		$this->assertCount(1, $subscriptions);
		$this->assertEquals([
			'user_id' => '2',
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/new_endpoint',
			'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
			'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			'expiration_time' => '42',
			'subscription_id' => '2',
		], $subscriptions[0]);
	}

	public function test_subscribe_keeps_only_newest_subscriptions_for_current_user(): void
	{
		$this->configure_valid_subscription_request();
		$this->dispatcher->method('trigger_event')->willReturnArgument(1);
		$subscriptions = [];
		for ($i = 0; $i < 1021; $i++)
		{
			$subscriptions[] = [
				'user_id' => 2,
				'endpoint' => 'https://fcm.googleapis.com/fcm/send/old_' . $i,
				'expiration_time' => 0,
				'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
				'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			];
		}
		for ($i = 0; $i < 3; $i++)
		{
			$subscriptions[] = [
				'user_id' => 3,
				'endpoint' => 'https://fcm.googleapis.com/fcm/send/other_' . $i,
				'expiration_time' => 0,
				'p256dh' => self::SUBSCRIPTION_PUBLIC_KEY,
				'auth' => self::SUBSCRIPTION_AUTH_TOKEN,
			];
		}
		$this->db->sql_multi_insert('phpbb_push_subscriptions', $subscriptions);

		$endpoint = 'https://fcm.googleapis.com/fcm/send/newest';
		$response = $this->controller->subscribe($this->create_symfony_request([
			'endpoint' => $endpoint,
			'expiration_time' => 0,
			'keys' => ['p256dh' => self::SUBSCRIPTION_PUBLIC_KEY, 'auth' => self::SUBSCRIPTION_AUTH_TOKEN],
		]));

		$this->assertInstanceOf(JsonResponse::class, $response);
		$expected_endpoints = [];
		for ($i = 1002; $i < 1021; $i++)
		{
			$expected_endpoints[] = 'https://fcm.googleapis.com/fcm/send/old_' . $i;
		}
		$expected_endpoints[] = $endpoint;
		$user_subscriptions = $this->get_all_subscriptions(2);
		$this->assertCount(webpush::MAX_SUBSCRIPTIONS_PER_USER, $user_subscriptions);
		$this->assertSame($expected_endpoints, array_column($user_subscriptions, 'endpoint'));
		$this->assertCount(3, $this->get_all_subscriptions(3));
	}

	public function test_subscribe_invalid_payload_preserves_existing_subscription(): void
	{
		$this->dispatcher->method('trigger_event')
			->with(
				$this->equalTo('core.ucp_webpush_controller_verify_endpoint'),
				$this->anything()
			)
			->willReturnCallback(function($event_name, $args) {
				return $args;
			});
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		$sql = 'INSERT INTO phpbb_push_subscriptions ' . $this->db->sql_build_array('INSERT', [
			'user_id'			=> 2,
			'endpoint'			=> 'https://fcm.googleapis.com/fcm/send/old_endpoint',
			'expiration_time'	=> 10,
			'p256dh'			=> 'old_p256dh',
			'auth'				=> 'old_auth',
		]);
		$this->db->sql_query($sql);

		$symfony_request = $this->create_symfony_request([
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/new_endpoint',
			'previous_endpoint' => 'https://fcm.googleapis.com/fcm/send/old_endpoint',
			'expirationTime' => 42000,
			'keys' => ['auth' => 'new_auth']
		]);

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('AJAX_ERROR_TEXT');

		try
		{
			$this->controller->subscribe($symfony_request);
		}
		finally
		{
			$subscriptions = $this->get_all_subscriptions(2);
			$this->assertCount(1, $subscriptions);
			$this->assertEquals([
				'user_id' => '2',
				'endpoint' => 'https://fcm.googleapis.com/fcm/send/old_endpoint',
				'p256dh' => 'old_p256dh',
				'auth' => 'old_auth',
				'expiration_time' => '10',
				'subscription_id' => '1',
			], $subscriptions[0]);
		}
	}

	/**
	 * Controller for test notification requests, with a mocked Web Push method and optional cache
	 *
	 * @param \phpbb\notification\method\webpush $webpush_method
	 * @param \phpbb\cache\driver\driver_interface|null $cache
	 * @return webpush
	 */
	private function get_test_controller($webpush_method, $cache = null): webpush
	{
		$this->notification_manager->method('get_method_class')
			->with('notification.method.webpush')
			->willReturn($webpush_method);

		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;

		return new webpush(
			$this->config,
			$this->controller_helper,
			$this->db,
			$this->dispatcher,
			$this->form_helper,
			$this->language,
			$this->notification_manager,
			$this->path_helper,
			$this->request,
			$this->user_loader,
			$this->user,
			$this->template,
			'phpbb_notification_push',
			'phpbb_push_subscriptions',
			$cache
		);
	}

	private function insert_test_subscription(): void
	{
		$sql = 'INSERT INTO phpbb_push_subscriptions ' . $this->db->sql_build_array('INSERT', [
			'user_id'			=> 2,
			'endpoint'			=> 'https://fcm.googleapis.com/fcm/send/test_endpoint',
			'expiration_time'	=> 0,
			'p256dh'			=> 'test_p256dh',
			'auth'				=> 'test_auth',
		]);
		$this->db->sql_query($sql);
	}

	public function test_test_unavailable()
	{
		$webpush_method = $this->createMock(\phpbb\notification\method\webpush::class);
		$webpush_method->method('is_available')->willReturn(false);
		$webpush_method->expects($this->never())->method('send_test');

		$controller = $this->get_test_controller($webpush_method);

		$this->expectException(http_exception::class);
		$this->expectExceptionMessage('NO_AUTH_OPERATION');

		$controller->test($this->create_symfony_request(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint']));
	}

	public function test_test_unknown_endpoint()
	{
		$webpush_method = $this->createMock(\phpbb\notification\method\webpush::class);
		$webpush_method->method('is_available')->willReturn(true);
		$webpush_method->expects($this->never())->method('send_test');

		$controller = $this->get_test_controller($webpush_method);
		$response = $controller->test($this->create_symfony_request(['endpoint' => 'https://fcm.googleapis.com/fcm/send/unknown']));
		$data = json_decode($response->getContent(), true);

		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertFalse($data['success']);
		$this->assertSame('expired', $data['status']);
	}

	public function test_test_sent()
	{
		$this->insert_test_subscription();

		$webpush_method = $this->createMock(\phpbb\notification\method\webpush::class);
		$webpush_method->method('is_available')->willReturn(true);
		$webpush_method->expects($this->once())
			->method('send_test')
			->with(
				$this->callback(function($subscription) {
					return $subscription['endpoint'] === 'https://fcm.googleapis.com/fcm/send/test_endpoint'
						&& $subscription['p256dh'] === 'test_p256dh';
				}),
				$this->callback(function($payload) {
					$payload = json_decode($payload, true);
					return $payload['test'] === true && $payload['heading'] === 'yourdomain.com'
						&& str_contains($payload['url'], 'mode=notification_options');
				})
			)
			->willReturn('sent');

		$cache = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$cache->method('get')->willReturn(false);
		$cache->expects($this->once())
			->method('put')
			->with('_webpush_test_2', $this->greaterThan(0), webpush::TEST_INTERVAL);

		$controller = $this->get_test_controller($webpush_method, $cache);
		$response = $controller->test($this->create_symfony_request(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint']));
		$data = json_decode($response->getContent(), true);

		$this->assertTrue($data['success']);
		$this->assertSame('sent', $data['status']);
		$this->assertSame(webpush::TEST_INTERVAL, $data['retry_after']);
		$this->assertArrayHasKey('form_tokens', $data);
	}

	public static function data_test_not_sent(): array
	{
		return [
			'expired'	=> ['expired'],
			'failed'	=> ['failed'],
		];
	}

	/**
	 * @dataProvider data_test_not_sent
	 */
	public function test_test_not_sent(string $status)
	{
		$this->insert_test_subscription();

		$webpush_method = $this->createMock(\phpbb\notification\method\webpush::class);
		$webpush_method->method('is_available')->willReturn(true);
		$webpush_method->method('send_test')->willReturn($status);

		$controller = $this->get_test_controller($webpush_method);
		$response = $controller->test($this->create_symfony_request(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint']));
		$data = json_decode($response->getContent(), true);

		$this->assertFalse($data['success']);
		$this->assertSame($status, $data['status']);
		$this->assertNotEmpty($data['message']);
	}

	public function test_test_rate_limited()
	{
		$this->insert_test_subscription();

		$webpush_method = $this->createMock(\phpbb\notification\method\webpush::class);
		$webpush_method->method('is_available')->willReturn(true);
		$webpush_method->expects($this->never())->method('send_test');

		$cache = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$cache->method('get')->with('_webpush_test_2')->willReturn(time() - 5);

		$controller = $this->get_test_controller($webpush_method, $cache);
		$response = $controller->test($this->create_symfony_request(['endpoint' => 'https://fcm.googleapis.com/fcm/send/test_endpoint']));
		$data = json_decode($response->getContent(), true);

		$this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
		$this->assertSame('wait', $data['status']);
		$this->assertSame('', $data['message']);
		$this->assertGreaterThanOrEqual(webpush::TEST_INTERVAL - 6, $data['retry_after']);
		$this->assertLessThanOrEqual(webpush::TEST_INTERVAL - 5, $data['retry_after']);
		$this->assertSame((string) $data['retry_after'], $response->headers->get('Retry-After'));
	}

	private function create_symfony_request(array $data): \phpbb\symfony_request
	{
		return $this->create_raw_symfony_request(json_encode($data));
	}

	private function create_raw_symfony_request(string $data): \phpbb\symfony_request
	{
		$phpbb_request = $this->createMock(\phpbb\request\request_interface::class);
		$phpbb_request->method('get_super_global')->willReturnMap([
			[\phpbb\request\request_interface::POST, ['data' => $data]],
			[\phpbb\request\request_interface::GET, []],
			[\phpbb\request\request_interface::SERVER, []],
			[\phpbb\request\request_interface::FILES, []],
			[\phpbb\request\request_interface::COOKIE, []],
		]);
		return new \phpbb\symfony_request($phpbb_request);
	}

	private function configure_valid_subscription_request(): void
	{
		$this->form_helper->method('check_form_tokens')->willReturn(true);
		$this->request->method('is_ajax')->willReturn(true);
		$this->user->data['user_id'] = 2;
		$this->user->data['is_bot'] = false;
		$this->user->data['user_type'] = USER_NORMAL;
	}

	private function get_all_subscriptions(int $user_id): array
	{
		$sql = 'SELECT *
			FROM phpbb_push_subscriptions
			WHERE user_id = ' . $user_id . '
			ORDER BY subscription_id ASC';
		$result = $this->db->sql_query($sql);
		$rows = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$rows[] = $row;
		}
		$this->db->sql_freeresult($result);
		return $rows;
	}
}
