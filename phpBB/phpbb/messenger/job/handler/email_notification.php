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
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Email notification job handler.
 */
class email_notification implements handler_interface
{
	/** @var config */
	protected $config;

	/** @var ContainerInterface */
	protected $container;

	/** @var email */
	protected $email_method;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor.
	 *
	 * @param config $config
	 * @param ContainerInterface $container
	 * @param email $email_method
	 * @param string $php_ext
	 */
	public function __construct(
		config $config,
		ContainerInterface $container,
		email $email_method,
		string $php_ext
	)
	{
		$this->config = $config;
		$this->container = $container;
		$this->email_method = $email_method;
		$this->php_ext = $php_ext;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_type(): string
	{
		return 'email.notification';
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
		return self::PRIORITY_HIGH;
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
		return 1;
	}

	/**
	 * {@inheritdoc}
	 */
	public function send(array $job, array $recipients): array
	{
		$data = $job['data'];
		$package_size = max(1, (int) $job['job_package_size']);
		$consumed = [];
		$sent = 0;

		/** @var \phpbb\user_loader $user_loader */
		$user_loader = $this->container->get('user_loader');

		$user_ids = [];
		foreach ($recipients as $recipient)
		{
			$user_ids[] = (int) $recipient['user_id'];
		}
		$user_ids = array_merge($user_ids, array_map('intval', $data['users_to_query'] ?? []));
		$user_loader->load_users(array_unique($user_ids), [USER_IGNORE]);

		/** @var \phpbb\notification\manager $notification_manager */
		$notification_manager = $this->container->get('notification_manager');

		foreach ($recipients as $recipient)
		{
			if ($sent >= $package_size)
			{
				break;
			}

			$consumed[] = (int) $recipient['recipient_id'];
			$sent++;

			$user = $user_loader->get_user((int) $recipient['user_id']);
			if (!is_array($user) || empty($user['user_email']))
			{
				continue;
			}

			try
			{
				$row = [
					'notification_type_id'	=> (int) $data['type_id'],
					'item_id'				=> (int) $data['item_id'],
					'item_parent_id'		=> (int) $data['item_parent_id'],
					'user_id'				=> (int) $recipient['user_id'],
					'notification_time'		=> (int) $data['notification_time'],
					'notification_data'		=> $data['notification_data'],
				];
				$notification = $notification_manager->get_item_type_class($data['type_name'], $row);
				$template = $notification->get_email_template();

				if ($template === false)
				{
					continue;
				}

				$this->email_method->init();
				$this->email_method->set_use_queue(false);
				$this->email_method->template($template, $recipient['lang'] ?: $user['user_lang'], '', $data['template_dir_prefix'] ?? '');
				$this->email_method->set_addresses($user);
				$this->email_method->assign_vars(array_merge([
					'USERNAME'					=> $user['username'],
					'U_NOTIFICATION_SETTINGS'	=> generate_board_url() . '/ucp.' . $this->php_ext . '?i=ucp_notifications&mode=notification_options',
				], $notification->get_email_template_variables()));

				$email = $this->email_method->prepare_email();
				if ($email !== null)
				{
					$this->email_method->send_prepared_email($email);
				}
			}
			catch (\Throwable $e)
			{
				$this->email_method->error($e->getMessage());
			}
		}

		return $consumed;
	}
}
