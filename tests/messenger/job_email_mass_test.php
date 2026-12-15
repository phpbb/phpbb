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
use phpbb\messenger\job\handler\email_mass;
use phpbb\messenger\method\email;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_job_email_mass_test extends phpbb_test_case
{
	protected $email_method;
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

		$this->handler = new email_mass($this->email_method);
	}

	public function test_sends_language_aware_chunks_and_respects_package_size()
	{
		$recipients = $this->get_recipients([
			['en', 'one@example.com'],
			['en', 'two@example.com'],
			['de', 'drei@example.com'],
			['de', 'vier@example.com'],
			['fr', 'cinq@example.com'],
			['fr', 'six@example.com'],
		]);

		$this->email_method->expects($this->exactly(2))
			->method('template');
		$this->email_method->expects($this->exactly(4))
			->method('bcc');

		$consumed = $this->handler->send($this->get_job(), $recipients);

		$this->assertSame([1, 2, 3, 4], $consumed);
	}

	public function test_single_recipient_uses_to()
	{
		$recipients = $this->get_recipients([
			['en', 'one@example.com'],
		]);

		$this->email_method->expects($this->once())
			->method('to')
			->with('one@example.com', 'User 1');
		$this->email_method->expects($this->never())
			->method('bcc');

		$this->assertSame([1], $this->handler->send($this->get_job(), $recipients));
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

		$handler = new email_mass($email_method);

		try
		{
			$handler->send($this->get_job(), $this->get_recipients([['en', 'one@example.com']]));
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Failed to send mass email message.', $e->getMessage());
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

		$handler = new email_mass($email_method);
		$job = $this->get_job();
		$job['job_immediate'] = true;

		$this->assertSame([1], $handler->send($job, $this->get_recipients([['en', 'one@example.com']])));
	}

	public function test_partial_chunk_failure_reports_processed_recipients()
	{
		$email_method = $this->createMock(email::class);
		$email_method->method('prepare_email')
			->willReturnCallback(function () {
				return new symfony_email();
			});
		$email_method->expects($this->exactly(2))
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturnOnConsecutiveCalls(true, false);

		$handler = new email_mass($email_method);
		$job = $this->get_job();
		$job['job_chunk_size'] = 1;

		try
		{
			$handler->send($job, $this->get_recipients([
				['en', 'one@example.com'],
				['en', 'two@example.com'],
			]));
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame([1], $e->get_processed_recipients());
		}
	}

	protected function get_job(): array
	{
		return [
			'job_package_size'	=> 2,
			'job_chunk_size'	=> 2,
			'data'				=> [
				'template'		=> 'admin_send_email',
				'subject'		=> 'Subject',
				'template_data'	=> ['MESSAGE' => 'Hello'],
				'priority'		=> symfony_email::PRIORITY_NORMAL,
				'anti_abuse'	=> [],
			],
		];
	}

	protected function get_recipients(array $recipients): array
	{
		$rows = [];
		foreach ($recipients as $index => $recipient)
		{
			$rows[] = [
				'recipient_id'	=> $index + 1,
				'address'		=> $recipient[1],
				'name'			=> 'User ' . ($index + 1),
				'lang'			=> $recipient[0],
			];
		}

		return $rows;
	}
}
