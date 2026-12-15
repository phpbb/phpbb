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

/**
 * Inactive account activation reminder email job handler.
 */
class email_activation_remind implements handler_interface
{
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
	 * {@inheritdoc}
	 */
	public function send(array $job, array $recipients): array
	{
		$data = $job['data'];
		$template = (string) ($data['template'] ?? '');
		$immediate = !empty($job['job_immediate']);
		$package_size = max(1, (int) $job['job_package_size']);
		$consumed = [];
		$sent = 0;

		if ($template === '')
		{
			throw new handler_exception('Email activation reminder template is missing.', $consumed, null, true);
		}

		foreach ($recipients as $recipient)
		{
			if ($sent >= $package_size)
			{
				break;
			}

			if (empty($recipient['address']))
			{
				$consumed[] = (int) $recipient['recipient_id'];
				$sent++;
				continue;
			}

			$recipient_data = $recipient['recipient_data'] ?? [];
			if (is_string($recipient_data))
			{
				$recipient_data = $recipient_data !== '' ? @unserialize($recipient_data, ['allowed_classes' => false]) : [];
			}
			if (!is_array($recipient_data))
			{
				$recipient_data = [];
			}

			try
			{
				$this->email_method->init();
				$this->email_method->set_use_queue(false);
				$this->email_method->template($template, (string) $recipient['lang']);
				$this->email_method->to((string) $recipient['address'], (string) $recipient['name']);
				$this->email_method->anti_abuse_headers_from_data($data['anti_abuse'] ?? []);
				$this->email_method->assign_vars($recipient_data);

				$email = $this->email_method->prepare_email();
			}
			catch (\Throwable $e)
			{
				throw new handler_exception($e->getMessage(), $consumed, $e);
			}

			if ($email !== null)
			{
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
					throw new handler_exception('Failed to send activation reminder email message.', $consumed);
				}
			}

			$consumed[] = (int) $recipient['recipient_id'];
			$sent++;
		}

		return $consumed;
	}
}
