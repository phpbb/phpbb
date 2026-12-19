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

namespace phpbb\messenger\job\handler;

use phpbb\messenger\job\handler_exception;
use phpbb\messenger\job\handler_interface;
use phpbb\messenger\method\email;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email as symfony_email;
use Symfony\Component\Mime\Header\AbstractHeader;
use Symfony\Component\Mime\Header\DateHeader;
use Symfony\Component\Mime\Header\Headers;
use Symfony\Component\Mime\Header\IdentificationHeader;
use Symfony\Component\Mime\Header\MailboxHeader;
use Symfony\Component\Mime\Header\MailboxListHeader;
use Symfony\Component\Mime\Header\ParameterizedHeader;
use Symfony\Component\Mime\Header\PathHeader;
use Symfony\Component\Mime\Header\UnstructuredHeader;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\Part\AbstractMultipartPart;
use Symfony\Component\Mime\Part\AbstractPart;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\File;
use Symfony\Component\Mime\Part\MessagePart;
use Symfony\Component\Mime\Part\Multipart\AlternativePart;
use Symfony\Component\Mime\Part\Multipart\DigestPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Component\Mime\Part\Multipart\MixedPart;
use Symfony\Component\Mime\Part\Multipart\RelatedPart;
use Symfony\Component\Mime\Part\TextPart;
use Symfony\Component\Mime\RawMessage;

/**
 * Job handler for prepared emails queued through the legacy messenger API.
 */
class email_legacy implements handler_interface
{
	/** @var string Job type */
	public const TYPE = 'email.legacy';

	/**
	 * Classes allowed when unserializing a stored Symfony Email.
	 *
	 * Only the classes that make up a Symfony Mime message are allowed, so
	 * arbitrary objects can never be instantiated from queue data.
	 *
	 * @var array<string>
	 */
	protected const ALLOWED_CLASSES = [
		\DateTime::class,
		\DateTimeImmutable::class,
		\DateTimeZone::class,
		symfony_email::class,
		Message::class,
		RawMessage::class,
		Address::class,
		Headers::class,
		AbstractHeader::class,
		DateHeader::class,
		IdentificationHeader::class,
		MailboxHeader::class,
		MailboxListHeader::class,
		ParameterizedHeader::class,
		PathHeader::class,
		UnstructuredHeader::class,
		AbstractPart::class,
		AbstractMultipartPart::class,
		TextPart::class,
		DataPart::class,
		File::class,
		MessagePart::class,
		AlternativePart::class,
		DigestPart::class,
		FormDataPart::class,
		MixedPart::class,
		RelatedPart::class,
	];

	/** @var email */
	protected $email_method;

	/**
	 * Constructor.
	 *
	 * @param email $email_method
	 */
	public function __construct(email $email_method)
	{
		$this->email_method = $email_method;
	}

	/**
	 * Encode a prepared email for storage in recipient data.
	 *
	 * @param symfony_email $email Prepared email
	 * @return string
	 */
	public static function encode_email(symfony_email $email): string
	{
		return base64_encode(serialize($email));
	}

	/**
	 * Decode a prepared email stored in recipient data.
	 *
	 * @param string $encoded Encoded email
	 * @return symfony_email|null
	 */
	public static function decode_email(string $encoded): symfony_email|null
	{
		$serialized = base64_decode($encoded, true);
		if ($serialized === false)
		{
			return null;
		}

		try
		{
			$email = @unserialize($serialized, ['allowed_classes' => self::ALLOWED_CLASSES]);
		}
		catch (\Throwable $e)
		{
			return null;
		}

		return $email instanceof symfony_email ? $email : null;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(array $job, array $recipients): array
	{
		$package_size = max(1, (int) $job['job_package_size']);
		$immediate = !empty($job['job_immediate']);
		$consumed = [];
		$sent = 0;

		foreach ($recipients as $recipient)
		{
			if ($sent >= $package_size)
			{
				break;
			}

			$email = $this->get_recipient_email($recipient);
			if ($email === null)
			{
				throw new handler_exception('Invalid legacy email payload.', $consumed, null, true);
			}

			try
			{
				$email_sent = $immediate
					? $this->email_method->send_prepared_email_immediate($email, false)
					: $this->email_method->send_prepared_email($email, false);
			}
			catch (\Throwable $e)
			{
				throw new handler_exception($e->getMessage(), $consumed, $e);
			}

			if (!$email_sent)
			{
				throw new handler_exception('Failed to send legacy email message.', $consumed);
			}

			$consumed[] = (int) $recipient['recipient_id'];
			$sent++;
		}

		return $consumed;
	}

	/**
	 * Decode the prepared email of a recipient.
	 *
	 * @param array $recipient Recipient row
	 * @return symfony_email|null
	 */
	protected function get_recipient_email(array $recipient): symfony_email|null
	{
		$recipient_data = $recipient['recipient_data'] ?? [];
		if (is_string($recipient_data))
		{
			$recipient_data = $recipient_data !== '' ? @unserialize($recipient_data, ['allowed_classes' => false]) : [];
		}

		if (!is_array($recipient_data) || !isset($recipient_data['email']) || !is_string($recipient_data['email']))
		{
			return null;
		}

		return self::decode_email($recipient_data['email']);
	}
}
