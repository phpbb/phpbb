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
use phpbb\messenger\job\handler\email_legacy;
use phpbb\messenger\method\email;
use Symfony\Component\Mime\Email as symfony_email;

class phpbb_messenger_job_email_legacy_test extends phpbb_test_case
{
	/** @var email|\PHPUnit\Framework\MockObject\MockObject */
	protected $email_method;

	/** @var email_legacy */
	protected $handler;

	protected function setUp(): void
	{
		$this->email_method = $this->createMock(email::class);
		$this->handler = new email_legacy($this->email_method);
	}

	public function test_prepared_email_round_trip()
	{
		$email = (new symfony_email())
			->from(new \Symfony\Component\Mime\Address('sender@example.com', 'Sender'))
			->to(new \Symfony\Component\Mime\Address('user@example.com', 'User Name'))
			->replyTo('reply@example.com')
			->subject('Legacy subject')
			->text('Plain body')
			->html('<p>HTML body</p>')
			->priority(symfony_email::PRIORITY_HIGH)
			->date(new \DateTimeImmutable('2026-01-02 03:04:05 UTC'));
		$email->getHeaders()->addIdHeader('Message-ID', 'message@example.com');
		$email->getHeaders()->addPathHeader('Return-Path', 'bounce@example.com');
		$email->attach('Attachment content', 'file.txt', 'text/plain');

		$decoded = email_legacy::decode_email(email_legacy::encode_email($email));

		$this->assertInstanceOf(symfony_email::class, $decoded);
		$this->assertSame('Legacy subject', $decoded->getSubject());
		$this->assertSame('Plain body', $decoded->getTextBody());
		$this->assertSame('<p>HTML body</p>', $decoded->getHtmlBody());
		$this->assertSame(symfony_email::PRIORITY_HIGH, $decoded->getPriority());
		$this->assertSame('user@example.com', $decoded->getTo()[0]->getAddress());
		$this->assertSame('User Name', $decoded->getTo()[0]->getName());
		$this->assertSame('sender@example.com', $decoded->getFrom()[0]->getAddress());
		$this->assertSame('reply@example.com', $decoded->getReplyTo()[0]->getAddress());
		$this->assertSame('2026-01-02 03:04:05', $decoded->getHeaders()->get('Date')->getDateTime()->format('Y-m-d H:i:s'));
		$this->assertSame(['message@example.com'], $decoded->getHeaders()->get('Message-ID')->getBody());
		$this->assertSame('bounce@example.com', $decoded->getHeaders()->get('Return-Path')->getAddress()->getAddress());
		$this->assertCount(1, $decoded->getAttachments());
		$this->assertSame('file.txt', $decoded->getAttachments()[0]->getFilename());
		$this->assertSame('Attachment content', $decoded->getAttachments()[0]->getBody());
	}

	public function test_decode_invalid_email_returns_null()
	{
		$this->assertNull(email_legacy::decode_email('not base64!'));
		$this->assertNull(email_legacy::decode_email(base64_encode('not serialized data')));
		$this->assertNull(email_legacy::decode_email(base64_encode(serialize(new \stdClass()))));
	}

	public function test_sends_prepared_email_and_consumes_recipient()
	{
		$this->email_method->expects($this->once())
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(true);
		$this->email_method->expects($this->never())
			->method('send_prepared_email_immediate');

		$consumed = $this->handler->send($this->get_job(), $this->get_recipients(1));

		$this->assertSame([1], $consumed);
	}

	public function test_respects_package_size()
	{
		$this->email_method->expects($this->once())
			->method('send_prepared_email')
			->willReturn(true);

		$job = $this->get_job(1);
		$consumed = $this->handler->send($job, $this->get_recipients(2));

		$this->assertSame([1], $consumed);
	}

	public function test_send_failure_throws_exception()
	{
		$this->email_method->expects($this->once())
			->method('send_prepared_email')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(false);
		$this->email_method->expects($this->never())
			->method('error');

		try
		{
			$this->handler->send($this->get_job(), $this->get_recipients(1));
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Failed to send legacy email message.', $e->getMessage());
			$this->assertSame([], $e->get_processed_recipients());
			$this->assertFalse($e->is_permanent());
		}
	}

	public function test_partial_failure_reports_processed_recipients()
	{
		$this->email_method->expects($this->exactly(2))
			->method('send_prepared_email')
			->willReturnOnConsecutiveCalls(true, false);

		try
		{
			$this->handler->send($this->get_job(2), $this->get_recipients(2));
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame([1], $e->get_processed_recipients());
		}
	}

	public function test_unexpected_send_exception_reports_processed_recipients()
	{
		$this->email_method->expects($this->exactly(2))
			->method('send_prepared_email')
			->willReturnCallback(function () {
				static $calls = 0;
				$calls++;
				if ($calls === 2)
				{
					throw new \RuntimeException('Unexpected mailer failure.');
				}

				return true;
			});

		try
		{
			$this->handler->send($this->get_job(2), $this->get_recipients(2));
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Unexpected mailer failure.', $e->getMessage());
			$this->assertSame([1], $e->get_processed_recipients());
		}
	}

	public function test_immediate_job_uses_immediate_send_path()
	{
		$this->email_method->expects($this->never())
			->method('send_prepared_email');
		$this->email_method->expects($this->once())
			->method('send_prepared_email_immediate')
			->with($this->isInstanceOf(symfony_email::class), false)
			->willReturn(true);

		$job = $this->get_job();
		$job['job_immediate'] = true;

		$this->assertSame([1], $this->handler->send($job, $this->get_recipients(1)));
	}

	public function test_invalid_payload_throws_permanent_exception()
	{
		$recipients = $this->get_recipients(1);
		$recipients[0]['recipient_data'] = serialize(['email' => 'invalid']);

		try
		{
			$this->handler->send($this->get_job(), $recipients);
			$this->fail('Expected a handler exception.');
		}
		catch (handler_exception $e)
		{
			$this->assertSame('Invalid legacy email payload.', $e->getMessage());
			$this->assertTrue($e->is_permanent());
			$this->assertSame([], $e->get_processed_recipients());
		}
	}

	protected function get_job(int $package_size = 2): array
	{
		return [
			'job_package_size'	=> $package_size,
			'data'				=> [],
		];
	}

	protected function get_recipients(int $count): array
	{
		$email = (new symfony_email())->to('user@example.com')->text('Body');
		$encoded = email_legacy::encode_email($email);
		$recipients = [];

		for ($i = 1; $i <= $count; $i++)
		{
			$recipients[] = [
				'recipient_id'		=> $i,
				'address'			=> 'user' . $i . '@example.com',
				'name'				=> 'User ' . $i,
				'lang'				=> '',
				'recipient_data'	=> serialize(['email' => $encoded]),
			];
		}

		return $recipients;
	}
}
