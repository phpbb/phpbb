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

use phpbb\config\config;
use phpbb\messenger\job\handler_interface;
use phpbb\messenger\method\email;

/**
 * Mass email job handler.
 */
class email_mass implements handler_interface
{
	/** @var config */
	protected $config;

	/** @var email */
	protected $email_method;

	/**
	 * Constructor.
	 *
	 * @param config $config
	 * @param email $email_method
	 */
	public function __construct(config $config, email $email_method)
	{
		$this->config = $config;
		$this->email_method = $email_method;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_type(): string
	{
		return 'email.mass_email';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_method(): string
	{
		return $this->email_method->get_queue_object_name();
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_enabled(): bool
	{
		return $this->email_method->is_enabled();
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_priority(): int
	{
		return self::PRIORITY_NORMAL;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_package_size(): int
	{
		return (int) $this->config['email_package_size'];
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_chunk_size(): int
	{
		return max(1, (int) $this->config['email_max_chunk_size']);
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(array $job, array $recipients): array
	{
		$package_size = max(1, (int) $job['job_package_size']);
		$chunk_size = max(1, (int) $job['job_chunk_size']);
		$data = $job['data'];
		$consumed = [];
		$emails_sent = 0;

		$chunks = $this->get_chunks($recipients, $chunk_size);
		foreach ($chunks as $chunk)
		{
			if ($emails_sent >= $package_size)
			{
				break;
			}

			$this->send_chunk($data, $chunk);
			$emails_sent++;

			foreach ($chunk as $recipient)
			{
				$consumed[] = (int) $recipient['recipient_id'];
			}
		}

		return $consumed;
	}

	/**
	 * Split recipients into language-aware chunks.
	 *
	 * @param array $recipients Recipient rows
	 * @param int $chunk_size Maximum recipients per email
	 * @return array
	 */
	protected function get_chunks(array $recipients, int $chunk_size): array
	{
		$chunks = [];
		$current = [];
		$current_lang = null;

		foreach ($recipients as $recipient)
		{
			$lang = (string) $recipient['lang'];

			if (count($current) && ($lang !== $current_lang || count($current) >= $chunk_size))
			{
				$chunks[] = $current;
				$current = [];
			}

			if (!count($current))
			{
				$current_lang = $lang;
			}

			$current[] = $recipient;
		}

		if (count($current))
		{
			$chunks[] = $current;
		}

		return $chunks;
	}

	/**
	 * Send one email chunk.
	 *
	 * @param array $data Job payload
	 * @param array $recipients Recipient rows
	 * @return void
	 */
	protected function send_chunk(array $data, array $recipients): void
	{
		$this->email_method->init();
		$this->email_method->set_use_queue(false);
		$this->email_method->template($data['template'], (string) $recipients[0]['lang']);
		$this->email_method->subject($data['subject']);
		$this->email_method->assign_vars($data['template_data']);
		$this->email_method->anti_abuse_headers_from_data($data['anti_abuse'] ?? []);
		$this->email_method->set_mail_priority((int) ($data['priority'] ?? \Symfony\Component\Mime\Email::PRIORITY_NORMAL));

		if (count($recipients) === 1)
		{
			$recipient = $recipients[0];
			$this->email_method->to((string) $recipient['address'], (string) $recipient['name']);
		}
		else
		{
			foreach ($recipients as $recipient)
			{
				$this->email_method->bcc((string) $recipient['address'], (string) $recipient['name']);
			}
		}

		$email = $this->email_method->prepare_email();
		if ($email !== null)
		{
			$this->email_method->send_prepared_email($email);
		}
	}
}
