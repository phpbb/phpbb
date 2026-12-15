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
use phpbb\user_loader;

/**
 * Email notification job handler.
 *
 * The email template and its variables are rendered when the notification is
 * queued, so this handler only sends the prepared message.
 */
class email_notification implements handler_interface
{
	/** @var user_loader */
	protected $user_loader;

	/** @var email */
	protected $email_method;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor.
	 *
	 * @param user_loader $user_loader
	 * @param email $email_method
	 * @param string $php_ext
	 */
	public function __construct(
		user_loader $user_loader,
		email $email_method,
		string $php_ext
	)
	{
		$this->user_loader = $user_loader;
		$this->email_method = $email_method;
		$this->php_ext = $php_ext;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(array $job, array $recipients): array
	{
		$data = $job['data'];
		$template = (string) ($data['template'] ?? '');
		$immediate = !empty($job['job_immediate']);
		$base_template_vars = $data['template_vars'] ?? [];
		if (!is_array($base_template_vars))
		{
			$base_template_vars = [];
		}
		$package_size = max(1, (int) $job['job_package_size']);
		$consumed = [];
		$sent = 0;

		if ($template === '')
		{
			throw new handler_exception('Email notification template is missing.', $consumed, null, true);
		}

		$user_ids = [];
		foreach ($recipients as $recipient)
		{
			$user_ids[] = (int) $recipient['user_id'];
		}
		$this->user_loader->load_users(array_unique($user_ids), [USER_IGNORE]);

		foreach ($recipients as $recipient)
		{
			if ($sent >= $package_size)
			{
				break;
			}

			// The user data is loaded again, so changed or removed email
			// addresses are not used for queued notifications.
			$user = $this->user_loader->get_user((int) $recipient['user_id']);
			if (!is_array($user) || empty($user['user_email']))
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
			$template_vars = array_merge($base_template_vars, $recipient_data);

			try
			{
				$this->email_method->init();
				$this->email_method->set_use_queue(false);
				$this->email_method->template($template, $recipient['lang'] ?: $user['user_lang'], '', $data['template_dir_prefix'] ?? '');
				$this->email_method->set_addresses($user);
				$this->email_method->assign_vars(array_merge([
					'USERNAME'					=> $user['username'],
					'U_NOTIFICATION_SETTINGS'	=> generate_board_url() . '/ucp.' . $this->php_ext . '?i=ucp_notifications&mode=notification_options',
				], $template_vars));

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
					throw new handler_exception('Failed to send notification email message.', $consumed);
				}
			}

			$consumed[] = (int) $recipient['recipient_id'];
			$sent++;
		}

		return $consumed;
	}
}
