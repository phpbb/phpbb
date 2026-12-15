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

use phpbb\messenger\job\handler_exception;
use phpbb\messenger\job\handler\email_activation_remind;
use phpbb\messenger\method\email;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_job_email_activation_remind_test extends phpbb_test_case
{
	/** @var email|\PHPUnit\Framework\MockObject\MockObject */
	protected $email_method;

	/** @var email_activation_remind */
	protected $handler;

	protected function setUp(): void
	{
		$this->email_method = $this->createMock(email::class);
		$this->email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$this->email_method->method('send_prepared_email')
			->willReturn(true);

		$this->handler = new email_activation_remind($this->email_method);
	}

	public function test_sends_personalized_reminder_email()
	{
		$templates = [];
		$addresses = [];
		$assigned_vars = [];

		$this->email_method->expects($this->exactly(2))
			->method('template')
			->willReturnCallback(function ($template, $lang) use (&$templates) {
				$templates[] = [$template, $lang];
			});
		$this->email_method->expects($this->exactly(2))
			->method('to')
			->willReturnCallback(function ($address, $name) use (&$addresses) {
				$addresses[] = [$address, $name];
			});
		$this->email_method->expects($this->exactly(2))
			->method('anti_abuse_headers_from_data')
			->with(['server_name' => 'example.com']);
		$this->email_method->expects($this->exactly(2))
			->method('assign_vars')
			->willReturnCallback(function ($vars) use (&$assigned_vars) {
				$assigned_vars[] = $vars;
			});

		$consumed = $this->handler->send($this->get_job(), $this->get_recipients());

		$this->assertSame([5, 6], $consumed);
		$this->assertSame([
			['user_remind_inactive', 'en'],
			['user_remind_inactive', 'de'],
		], $templates);
		$this->assertSame([
			['user2@example.com', 'User 2'],
			['user3@example.com', 'User 3'],
		], $addresses);
		$this->assertSame([
			'USERNAME'		=> 'User 2',
			'REGISTER_DATE'	=> '2026-01-02',
			'U_ACTIVATE'	=> 'https://example.com/ucp.php?mode=activate&u=2&k=key2',
		], $assigned_vars[0]);
		$this->assertSame([
			'USERNAME'		=> 'User 3',
			'REGISTER_DATE'	=> '2026-01-03',
			'U_ACTIVATE'	=> 'https://example.com/ucp.php?mode=activate&u=3&k=key3',
		], $assigned_vars[1]);
	}

	public function test_respects_package_size()
	{
		$this->email_method->expects($this->once())
			->method('to')
			->with('user2@example.com', 'User 2');

		$job = $this->get_job(1);
		$consumed = $this->handler->send($job, $this->get_recipients());

		$this->assertSame([5], $consumed);
	}

	public function test_skips_recipient_without_email_address()
	{
		$this->email_method->expects($this->never())
			->method('template');
		$this->email_method->expects($this->never())
			->method('send_prepared_email');

		$recipients = $this->get_recipients();
		$recipients[0]['address'] = '';
		$recipients = [$recipients[0]];

		$this->assertSame([5], $this->handler->send($this->get_job(), $recipients));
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
			$this->assertSame('Email activation reminder template is missing.', $e->getMessage());
			$this->assertSame([], $e->get_processed_recipients());
			$this->assertTrue($e->is_permanent());
		}
	}

	public function test_send_failure_throws_exception()
	{
		$email_method = $this->createMock(email::class);
		$email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$email_method->expects($this->once())
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(false);
		$email_method->expects($this->never())
			->method('error');

		$handler = new email_activation_remind($email_method);

		try
		{
			$handler->send($this->get_job(), $this->get_recipients());
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Failed to send activation reminder email message.', $e->getMessage());
			$this->assertSame([], $e->get_processed_recipients());
		}
	}

	public function test_immediate_job_uses_immediate_send_path()
	{
		$email_method = $this->createMock(email::class);
		$email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$email_method->expects($this->never())
			->method('send_prepared_email');
		$email_method->expects($this->once())
			->method('send_prepared_email_immediate')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(true);

		$handler = new email_activation_remind($email_method);
		$job = $this->get_job(1);
		$job['job_immediate'] = true;

		$this->assertSame([5], $handler->send($job, $this->get_recipients()));
	}

	protected function get_job(int $package_size = 2): array
	{
		return [
			'job_package_size'	=> $package_size,
			'data'				=> [
				'template'		=> 'user_remind_inactive',
				'anti_abuse'	=> [
					'server_name'	=> 'example.com',
				],
			],
		];
	}

	protected function get_recipients(): array
	{
		return [
			[
				'recipient_id'		=> 5,
				'user_id'			=> 2,
				'address'			=> 'user2@example.com',
				'name'				=> 'User 2',
				'lang'				=> 'en',
				'recipient_data'	=> serialize([
					'USERNAME'		=> 'User 2',
					'REGISTER_DATE'	=> '2026-01-02',
					'U_ACTIVATE'	=> 'https://example.com/ucp.php?mode=activate&u=2&k=key2',
				]),
			],
			[
				'recipient_id'		=> 6,
				'user_id'			=> 3,
				'address'			=> 'user3@example.com',
				'name'				=> 'User 3',
				'lang'				=> 'de',
				'recipient_data'	=> serialize([
					'USERNAME'		=> 'User 3',
					'REGISTER_DATE'	=> '2026-01-03',
					'U_ACTIVATE'	=> 'https://example.com/ucp.php?mode=activate&u=3&k=key3',
				]),
			],
		];
	}
}
