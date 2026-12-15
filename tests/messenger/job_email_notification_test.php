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
use phpbb\messenger\job\handler_exception;
use phpbb\messenger\job\handler\email_notification;
use phpbb\messenger\method\email;
use phpbb\user_loader;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_job_email_notification_test extends phpbb_test_case
{
	protected $config;
	protected $email_method;
	protected $handler;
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

		$this->email_method = $this->createMock(email::class);
		$this->user_loader = $this->createMock(user_loader::class);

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
			$this->user_loader,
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
			$this->user_loader,
			$this->email_method,
			'php'
		);

		$this->email_method->expects($this->never())
			->method('template');

		$this->assertSame([5], $this->handler->send($this->get_job(), $this->get_recipients()));
	}

	public function test_missing_template_throws_permanent_exception()
	{
		$job = $this->get_job();
		$job['data']['template'] = '';

		$this->email_method->expects($this->never())
			->method('send_prepared_email');

		try
		{
			$this->handler->send($job, $this->get_recipients());
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Email notification template is missing.', $e->getMessage());
			$this->assertSame([], $e->get_processed_recipients());
			$this->assertTrue($e->is_permanent());
		}
	}

	public function test_send_failure_throws_exception()
	{
		$this->email_method = $this->createMock(email::class);
		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$this->email_method->expects($this->once())
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(false);
		$this->email_method->expects($this->never())
			->method('error');

		$this->handler = new email_notification(
			$this->user_loader,
			$this->email_method,
			'php'
		);

		try
		{
			$this->handler->send($this->get_job(), $this->get_recipients());
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Failed to send notification email message.', $e->getMessage());
			$this->assertSame([], $e->get_processed_recipients());
		}
	}

	public function test_partial_batch_failure_reports_processed_recipients()
	{
		$this->email_method = $this->createMock(email::class);
		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$this->email_method->expects($this->exactly(2))
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturnOnConsecutiveCalls(true, false);

		$this->handler = new email_notification(
			$this->user_loader,
			$this->email_method,
			'php'
		);

		$recipients = array_merge($this->get_recipients(), [[
			'recipient_id'	=> 6,
			'user_id'		=> 3,
			'address'		=> 'user3@example.com',
			'name'			=> 'User 3',
			'lang'			=> 'en',
		]]);

		try
		{
			$this->handler->send($this->get_job(), $recipients);
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame([5], $e->get_processed_recipients());
		}
	}

	public function test_immediate_job_uses_immediate_send_path()
	{
		$this->email_method = $this->createMock(email::class);
		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$this->email_method->expects($this->never())
			->method('send_prepared_email');
		$this->email_method->expects($this->once())
			->method('send_prepared_email_immediate')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(true);

		$this->handler = new email_notification(
			$this->user_loader,
			$this->email_method,
			'php'
		);

		$job = $this->get_job();
		$job['job_immediate'] = true;

		$this->assertSame([5], $this->handler->send($job, $this->get_recipients()));
	}

	public function test_merges_recipient_template_var_overrides()
	{
		$assigned_vars = [];
		$this->email_method->expects($this->exactly(2))
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$assigned_vars) {
				$assigned_vars[] = $vars;
			});

		$job = $this->get_job();
		$job['data']['template_vars'] = [
			'SHARED_VAR'	=> 'shared value',
			'TEST_VAR'		=> 'base value',
		];

		$recipients = [
			[
				'recipient_id'		=> 5,
				'user_id'			=> 2,
				'address'			=> 'user2@example.com',
				'name'				=> 'User 2',
				'lang'				=> 'en',
				'recipient_data'	=> serialize([
					'TEST_VAR'		=> 'user 2 value',
					'PERSONAL_VAR'	=> 'only user 2',
				]),
			],
			[
				'recipient_id'		=> 6,
				'user_id'			=> 3,
				'address'			=> 'user3@example.com',
				'name'				=> 'User 3',
				'lang'				=> 'en',
				'recipient_data'	=> serialize([
					'TEST_VAR'	=> 'user 3 value',
				]),
			],
		];

		$this->assertSame([5, 6], $this->handler->send($job, $recipients));
		$this->assertSame('shared value', $assigned_vars[0]['SHARED_VAR']);
		$this->assertSame('user 2 value', $assigned_vars[0]['TEST_VAR']);
		$this->assertSame('only user 2', $assigned_vars[0]['PERSONAL_VAR']);
		$this->assertSame('User 2', $assigned_vars[0]['USERNAME']);
		$this->assertSame('shared value', $assigned_vars[1]['SHARED_VAR']);
		$this->assertSame('user 3 value', $assigned_vars[1]['TEST_VAR']);
		$this->assertArrayNotHasKey('PERSONAL_VAR', $assigned_vars[1]);
		$this->assertSame('User 3', $assigned_vars[1]['USERNAME']);
	}

	public function test_unexpected_send_exception_reports_processed_recipients()
	{
		$failure = new \RuntimeException('Unexpected mailer failure.');
		$this->email_method = $this->createMock(email::class);
		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$calls = 0;
		$this->email_method->expects($this->exactly(2))
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturnCallback(function () use (&$calls, $failure) {
				$calls++;
				if ($calls === 2)
				{
					throw $failure;
				}

				return true;
			});

		$this->handler = new email_notification(
			$this->user_loader,
			$this->email_method,
			'php'
		);

		$recipients = array_merge($this->get_recipients(), [[
			'recipient_id'	=> 6,
			'user_id'		=> 3,
			'address'		=> 'user3@example.com',
			'name'			=> 'User 3',
			'lang'			=> 'en',
		]]);

		try
		{
			$this->handler->send($this->get_job(), $recipients);
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Unexpected mailer failure.', $e->getMessage());
			$this->assertSame([5], $e->get_processed_recipients());
			$this->assertSame($failure, $e->getPrevious());
		}
	}

	protected function get_job(): array
	{
		return [
			'job_package_size'	=> 2,
			'job_chunk_size'	=> 1,
			'data'				=> [
				'type_name'				=> 'notification.type.test',
				'template'				=> 'test_template',
				'template_vars'			=> ['TEST_VAR' => 'test value'],
				'template_dir_prefix'	=> '',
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
