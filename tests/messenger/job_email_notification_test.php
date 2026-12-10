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
use phpbb\messenger\job\handler\email_notification;
use phpbb\messenger\method\email;
use phpbb\notification\manager as notification_manager;
use phpbb\notification\type\type_interface;
use phpbb\user_loader;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_job_email_notification_test extends phpbb_test_case
{
	protected $config;
	protected $container;
	protected $email_method;
	protected $handler;
	protected $notification;
	protected $notification_manager;
	protected $user_loader;

	protected function setUp(): void
	{
		global $config, $user, $phpbb_root_path, $phpEx;

		$this->config = new config([
			'cookie_secure'		=> 0,
			'email_package_size'	=> 2,
			'force_server_vars'	=> true,
			'script_path'		=> '/',
			'server_name'		=> 'example.com',
			'server_port'		=> 80,
			'server_protocol'	=> 'http://',
		]);
		$config = $this->config;
		$user = new \phpbb\user(new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx)), '\phpbb\datetime');

		$this->container = $this->createMock(ContainerInterface::class);
		$this->email_method = $this->createMock(email::class);
		$this->notification_manager = $this->createMock(notification_manager::class);
		$this->notification = $this->createMock(type_interface::class);
		$this->user_loader = $this->createMock(user_loader::class);

		$this->container->method('get')
			->willReturnCallback(function ($service) {
				return $service === 'notification_manager' ? $this->notification_manager : $this->user_loader;
			});

		$this->notification_manager->method('get_item_type_class')
			->willReturn($this->notification);
		$this->notification->method('get_email_template')
			->willReturn('test_template');
		$this->notification->method('get_email_template_variables')
			->willReturn(['TEST_VAR' => 'test value']);

		$this->user_loader->method('get_user')
			->willReturnCallback(function ($user_id) {
				return [
					'user_id'		=> $user_id,
					'user_email'	=> 'user' . $user_id . '@example.com',
					'username'		=> 'User ' . $user_id,
					'user_lang'		=> 'en',
				];
			});

		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$this->email_method->method('send_prepared_email')
			->willReturn(true);

		$this->handler = new email_notification(
			$this->config,
			$this->container,
			$this->email_method,
			'php'
		);
	}

	public function test_sends_personalized_notification_email()
	{
		$this->email_method->expects($this->once())
			->method('template')
			->with('test_template', 'en', '', '');
		$this->email_method->expects($this->once())
			->method('set_addresses')
			->with($this->callback(function ($user) {
				return $user['user_id'] === 2 && $user['user_email'] === 'user2@example.com';
			}));
		$this->email_method->expects($this->once())
			->method('assign_vars')
			->with($this->callback(function ($vars) {
				return $vars['USERNAME'] === 'User 2'
					&& $vars['TEST_VAR'] === 'test value'
					&& str_contains($vars['U_NOTIFICATION_SETTINGS'], 'ucp.php');
			}));

		$consumed = $this->handler->send($this->get_job(), $this->get_recipients());

		$this->assertSame([5], $consumed);
	}

	public function test_skips_recipient_without_email_address()
	{
		$this->user_loader = $this->createMock(user_loader::class);
		$this->user_loader->method('get_user')
			->willReturn([
				'user_id'		=> 2,
				'user_email'	=> '',
				'username'		=> 'User 2',
				'user_lang'		=> 'en',
			]);

		$this->handler = new email_notification(
			$this->config,
			$this->container,
			$this->email_method,
			'php'
		);

		$this->email_method->expects($this->never())
			->method('template');

		$this->assertSame([5], $this->handler->send($this->get_job(), $this->get_recipients()));
	}

	protected function get_job(): array
	{
		return [
			'job_package_size'	=> 2,
			'job_chunk_size'	=> 1,
			'data'				=> [
				'type_name'				=> 'notification.type.test',
				'type_id'				=> 1,
				'item_id'				=> 10,
				'item_parent_id'		=> 20,
				'notification_time'		=> 123,
				'notification_data'		=> serialize([]),
				'template'				=> 'test_template',
				'template_dir_prefix'	=> '',
				'users_to_query'		=> [3],
			],
		];
	}

	protected function get_recipients(): array
	{
		return [[
			'recipient_id'	=> 5,
			'user_id'		=> 2,
			'address'		=> 'user2@example.com',
			'name'			=> 'User 2',
			'lang'			=> 'en',
		]];
	}
}
