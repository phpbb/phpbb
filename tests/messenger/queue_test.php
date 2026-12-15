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

use phpbb\log\log_interface;
use phpbb\messenger\job\handler\email_legacy;
use phpbb\messenger\job\queue as job_queue;
use phpbb\messenger\queue;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_queue_test extends phpbb_test_case
{
	/** @var job_queue|\PHPUnit\Framework\MockObject\MockObject */
	protected $job_queue;

	/** @var log_interface|\PHPUnit\Framework\MockObject\MockObject */
	protected $log;

	/** @var queue */
	protected $messenger_queue;

	protected function setUp(): void
	{
		$this->job_queue = $this->createMock(job_queue::class);
		$this->log = $this->createMock(log_interface::class);
		$this->messenger_queue = new queue($this->job_queue, $this->log);
	}

	public function test_init_and_put()
	{
		$this->messenger_queue->init('email', 5);
		$this->assertEquals([
			'email' => [
				'package_size'	=> 5,
				'data'			=> [],
			],
		], $this->get_data());

		$this->messenger_queue->put('email', ['email' => new symfony_email()]);
		$this->assertCount(1, $this->get_data()['email']['data']);

		$this->messenger_queue->init('email', 9);
		$this->assertEquals([
			'email' => [
				'package_size'	=> 9,
				'data'			=> [],
			],
		], $this->get_data());
	}

	public function test_save_no_data()
	{
		$this->job_queue->expects($this->never())
			->method('enqueue');

		$this->messenger_queue->save();
		$this->assertEquals([], $this->get_data());
	}

	public function test_save_empty_email_data()
	{
		$this->job_queue->expects($this->never())
			->method('enqueue');

		$this->messenger_queue->init('email', 5);
		$this->messenger_queue->init('jabber', 10);
		$this->messenger_queue->save();

		$this->assertEquals([], $this->get_data());
	}

	public function test_save_enqueues_legacy_email_job()
	{
		$email = (new symfony_email())
			->from('sender@example.com')
			->to(new \Symfony\Component\Mime\Address('user@example.com', 'User Name'))
			->subject('Legacy subject')
			->text('Legacy body');

		$this->job_queue->expects($this->once())
			->method('enqueue')
			->with(
				email_legacy::TYPE,
				[],
				$this->callback(function (array $recipients) {
					if (count($recipients) !== 1)
					{
						return false;
					}

					$recipient = $recipients[0];
					$decoded = email_legacy::decode_email($recipient['data']['email'] ?? '');

					return $recipient['user_id'] === 0
						&& $recipient['address'] === 'user@example.com'
						&& $recipient['name'] === 'User Name'
						&& $recipient['lang'] === ''
						&& $decoded instanceof symfony_email
						&& $decoded->getSubject() === 'Legacy subject'
						&& $decoded->getTextBody() === 'Legacy body';
				})
			)
			->willReturn(42);

		$this->messenger_queue->init('email', 5);
		$this->messenger_queue->put('email', ['email' => $email]);
		$this->messenger_queue->save();

		$this->assertEquals([], $this->get_data());
	}

	public function test_save_twice_enqueues_new_jobs()
	{
		$this->job_queue->expects($this->exactly(2))
			->method('enqueue')
			->willReturnOnConsecutiveCalls(1, 2);

		$email = (new symfony_email())->to('user@example.com')->text('Body');

		$this->messenger_queue->init('email', 5);
		$this->messenger_queue->put('email', ['email' => $email]);
		$this->messenger_queue->save();
		$this->assertEquals([], $this->get_data());

		$this->messenger_queue->put('email', ['email' => $email]);
		$this->messenger_queue->save();
		$this->assertEquals([], $this->get_data());
	}

	public function test_save_unsupported_object_throws_and_keeps_data()
	{
		$this->job_queue->expects($this->never())
			->method('enqueue');
		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				$this->callback(function (array $data) {
					return count($data) === 1 && str_contains($data[0], 'jabber');
				})
			);

		$this->messenger_queue->init('jabber', 10);
		$this->messenger_queue->put('jabber', ['data' => 'value']);

		try
		{
			$this->messenger_queue->save();
			$this->fail('Expected an exception for an unsupported legacy queue object.');
		}
		catch (\RuntimeException $e)
		{
			$this->assertStringContainsString('jabber', $e->getMessage());
		}

		$this->assertCount(1, $this->get_data()['jabber']['data']);
	}

	public function test_save_unsupported_email_message_throws()
	{
		$this->job_queue->expects($this->never())
			->method('enqueue');
		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				$this->callback(function (array $data) {
					return count($data) === 1 && str_contains($data[0], 'prepared email');
				})
			);

		$this->messenger_queue->init('email', 5);
		$this->messenger_queue->put('email', ['email' => 'not an email object']);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Legacy messenger queue only supports prepared email messages.');

		$this->messenger_queue->save();
	}

	public function test_save_enqueue_failure_throws_and_keeps_data()
	{
		$this->job_queue->expects($this->once())
			->method('enqueue')
			->willReturn(0);
		$this->log->expects($this->once())
			->method('add')
			->with('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, ['Failed to queue legacy email messages.']);

		$this->messenger_queue->init('email', 5);
		$this->messenger_queue->put('email', ['email' => new symfony_email()]);

		try
		{
			$this->messenger_queue->save();
			$this->fail('Expected an exception when the job cannot be queued.');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('Failed to queue legacy email messages.', $e->getMessage());
		}

		$this->assertCount(1, $this->get_data()['email']['data']);
	}

	public function test_process_delegates_to_job_queue()
	{
		$this->job_queue->expects($this->once())
			->method('process');

		$this->messenger_queue->process();
	}

	public function test_missing_job_queue_throws()
	{
		$queue = new queue();

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Messenger job queue is not available.');

		$queue->process();
	}

	protected function get_data(): array
	{
		$data_reflection = new \ReflectionProperty(queue::class, 'data');

		return $data_reflection->getValue($this->messenger_queue);
	}
}
