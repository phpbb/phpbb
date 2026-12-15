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

namespace phpbb\notification\method;

use phpbb\messenger\job\queue as messenger_job_queue;
use phpbb\notification\type\type_interface;
use phpbb\user;
use phpbb\user_loader;
use phpbb\config\config;
use phpbb\db\driver\driver_interface;
use phpbb\di\service_collection;
use phpbb\log\log_interface;

/**
* Email notification method class
* This class handles sending emails for notifications
*/

class email extends messenger_base
{
	/** @var user */
	protected $user;

	/** @var config */
	protected $config;

	/** @var driver_interface */
	protected $db;

	/** @var messenger_job_queue|null */
	protected $job_queue;

	/** @var log_interface|null */
	protected $log;

	/** @var string Notification emails table */
	protected $notification_emails_table;

	/**
	 * Notification Method email Constructor
	 *
	 * @param user_loader $user_loader
	 * @param user $user
	 * @param config $config
	 * @param driver_interface $db
	 * @param string $phpbb_root_path
	 * @param string $php_ext
	 * @param string $notification_emails_table
	 * @param service_collection $messenger
	 * @param messenger_job_queue|null $job_queue
	 * @param log_interface|null $log
	 */
	public function __construct(
		user_loader $user_loader,
		user $user,
		config $config,
		driver_interface $db,
		$phpbb_root_path,
		$php_ext,
		$notification_emails_table,
		service_collection $messenger,
		messenger_job_queue|null $job_queue = null,
		log_interface|null $log = null
	)
	{
		parent::__construct($messenger, $user_loader, $phpbb_root_path, $php_ext);

		$this->user = $user;
		$this->config = $config;
		$this->db = $db;
		$this->notification_emails_table = $notification_emails_table;
		$this->job_queue = $job_queue;
		$this->log = $log;
	}

	/**
	* Get notification method name
	*
	* @return string
	*/
	public function get_type()
	{
		return 'notification.method.email';
	}

	/**
	* Is this method available for the user?
	* This is checked on the notifications options
	*
	* @param type_interface|null $notification_type  An optional instance of a notification type. If provided, this
	*											method additionally checks if the type provides an email template.
	* @return bool
	*/
	public function is_available(type_interface|null $notification_type = null)
	{
		return parent::is_available($notification_type) && $this->config['email_enable'] && !empty($this->user->data['user_email']);
	}

	/**
	* {@inheritdoc}
	*/
	public function get_notified_users($notification_type_id, array $options)
	{
		$notified_users = [];

		$sql = 'SELECT user_id
			FROM ' . $this->notification_emails_table . '
			WHERE notification_type_id = ' . (int) $notification_type_id .
			(isset($options['item_id']) ? ' AND item_id = ' . (int) $options['item_id'] : '') .
			(isset($options['item_parent_id']) ? ' AND item_parent_id = ' . (int) $options['item_parent_id'] : '') .
			(isset($options['user_id']) ? ' AND user_id = ' . (int) $options['user_id'] : '');
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$notified_users[$row['user_id']] = $row;
		}
		$this->db->sql_freeresult($result);

		return $notified_users;
	}

	/**
	* Parse the queue and notify the users
	*/
	public function notify()
	{
		if ($this->job_queue === null)
		{
			if ($this->log !== null)
			{
				$this->log->add('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, ['Email notification job queue is not available.']);
			}

			$this->insert_notification_emails();
			$this->empty_queue();
			return;
		}

		$send_enabled = !empty($this->config['email_enable']);
		$immediate = empty($this->config['email_package_size']);
		$groups = $send_enabled ? $this->build_notification_groups() : [];

		$this->db->sql_transaction('begin');

		try
		{
			$this->insert_notification_emails();

			if ($send_enabled && !$immediate)
			{
				$this->queue_notification_groups($groups);
			}

			$this->db->sql_transaction('commit');
		}
		catch (\Throwable $e)
		{
			$this->db->sql_transaction('rollback');
			throw $e;
		}

		if ($send_enabled && $immediate)
		{
			$this->dispatch_notification_groups($groups);
		}

		$this->empty_queue();
	}

	/**
	 * Insert the email notification deduplication markers.
	 *
	 * @return void
	 */
	protected function insert_notification_emails(): void
	{
		$insert_buffer = new \phpbb\db\sql_insert_buffer($this->db, $this->notification_emails_table);

		/** @var type_interface $notification */
		foreach ($this->queue as $notification)
		{
			$data = self::clean_data($notification->get_insert_array());
			$insert_buffer->insert($data);
		}

		$insert_buffer->flush();
	}

	/**
	 * Group queued notifications into jobs.
	 *
	 * The email template and its variables are rendered here, so sending the
	 * job does not need the notification manager and the notification types.
	 *
	 * @return array Notification groups
	 */
	protected function build_notification_groups(): array
	{
		$user_ids = [];
		foreach ($this->queue as $notification)
		{
			$user_ids[] = $notification->user_id;
		}

		if (!function_exists('phpbb_get_banned_user_ids'))
		{
			include($this->phpbb_root_path . 'includes/functions_user.' . $this->php_ext);
		}
		$banned_users = phpbb_get_banned_user_ids($user_ids);

		$this->user_loader->load_users(array_diff($user_ids, $banned_users), [USER_IGNORE]);

		$groups = [];

		/** @var type_interface $notification */
		foreach ($this->queue as $notification)
		{
			$template = $notification->get_email_template();
			if ($template === false)
			{
				continue;
			}

			$user = $this->user_loader->get_user($notification->user_id);
			if (!is_array($user) || empty($user['user_email']))
			{
				continue;
			}

			if ($user['user_type'] == USER_INACTIVE && $user['user_inactive_reason'] == INACTIVE_MANUAL)
			{
				continue;
			}

			$data = $notification->get_insert_array();
			$group_key = implode(':', [
				$notification->get_type(),
				(int) $data['notification_type_id'],
				(int) $data['item_id'],
				(int) $data['item_parent_id'],
				md5($data['notification_data']),
				$template,
			]);

			$template_vars = $this->get_email_template_variables($notification);

			if ($template_vars === null)
			{
				continue;
			}

			if (!isset($groups[$group_key]))
			{
				$groups[$group_key] = [
					'data'		=> [
						'type_name'				=> $notification->get_type(),
						'template'				=> $template,
						'template_vars'			=> [],
						'template_dir_prefix'	=> '',
					],
					'recipients'	=> [],
				];
			}

			$groups[$group_key]['recipients'][] = [
				'user_id'		=> (int) $notification->user_id,
				'address'		=> $user['user_email'],
				'name'			=> $user['username'],
				'lang'			=> $user['user_lang'],
				'template_vars'	=> $template_vars,
			];
		}

		foreach ($groups as &$group)
		{
			$group = $this->split_notification_template_vars($group);
		}
		unset($group);

		return $groups;
	}

	/**
	 * Move template variables that differ between recipients out of the shared
	 * job payload and into the recipient data, so personal links such as
	 * unsubscribe URLs are rendered correctly for each recipient.
	 *
	 * @param array $group Notification group
	 * @return array Notification group
	 */
	protected function split_notification_template_vars(array $group): array
	{
		$recipients = $group['recipients'];
		$base_template_vars = $recipients[0]['template_vars'];

		foreach ($recipients as $recipient)
		{
			foreach (array_keys($base_template_vars) as $key)
			{
				if (!array_key_exists($key, $recipient['template_vars']) || $recipient['template_vars'][$key] !== $base_template_vars[$key])
				{
					unset($base_template_vars[$key]);
				}
			}
		}

		foreach ($recipients as &$recipient)
		{
			$overrides = [];
			foreach ($recipient['template_vars'] as $key => $value)
			{
				if (!array_key_exists($key, $base_template_vars) || $base_template_vars[$key] !== $value)
				{
					$overrides[$key] = $value;
				}
			}
			unset($recipient['template_vars']);
			$recipient['data'] = $overrides;
		}
		unset($recipient);

		$group['data']['template_vars'] = $base_template_vars;
		$group['recipients'] = $recipients;

		return $group;
	}

	/**
	 * Add notification groups to the job queue.
	 *
	 * @param array $groups Notification groups
	 * @return void
	 */
	protected function queue_notification_groups(array $groups): void
	{
		foreach ($groups as $group)
		{
			$this->job_queue->enqueue(
				'email.notification',
				$group['data'],
				$group['recipients'],
				\phpbb\messenger\job\handler_interface::PRIORITY_HIGH
			);
		}
	}

	/**
	 * Send notification groups immediately through the job handlers.
	 *
	 * @param array $groups Notification groups
	 * @return void
	 */
	protected function dispatch_notification_groups(array $groups): void
	{
		foreach ($groups as $group)
		{
			$this->job_queue->dispatch(
				'email.notification',
				$group['data'],
				$group['recipients'],
				\phpbb\messenger\job\handler_interface::PRIORITY_HIGH
			);
		}
	}

	/**
	 * Render the email template variables of a notification.
	 *
	 * Rendering failures must not break the request that creates the
	 * notification, so they are logged and the notification is skipped.
	 *
	 * @param type_interface $notification
	 * @return array|null Template variables, or null if rendering failed
	 */
	protected function get_email_template_variables(type_interface $notification): array|null
	{
		try
		{
			return $notification->get_email_template_variables();
		}
		catch (\Throwable $e)
		{
			if ($this->log !== null)
			{
				$this->log->add('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, [$e->getMessage()]);
			}
		}

		return null;
	}

	/**
	* {@inheritdoc}
	*/
	public function mark_notifications($notification_type_id, $item_id, $user_id, $time = false, $mark_read = true)
	{
		$sql = 'DELETE FROM ' . $this->notification_emails_table . '
			WHERE ' . ($notification_type_id !== false ? $this->db->sql_in_set('notification_type_id', is_array($notification_type_id) ? $notification_type_id : [$notification_type_id]) : '1=1') .
			($user_id !== false ? ' AND ' . $this->db->sql_in_set('user_id', $user_id) : '') .
			($item_id !== false ? ' AND ' . $this->db->sql_in_set('item_id', $item_id) : '');
		$this->db->sql_query($sql);
	}

	/**
	* {@inheritdoc}
	*/
	public function mark_notifications_by_parent($notification_type_id, $item_parent_id, $user_id, $time = false, $mark_read = true)
	{
		$sql = 'DELETE FROM ' . $this->notification_emails_table . '
			WHERE ' . ($notification_type_id !== false ? $this->db->sql_in_set('notification_type_id', is_array($notification_type_id) ? $notification_type_id : [$notification_type_id]) : '1=1') .
			($user_id !== false ? ' AND ' . $this->db->sql_in_set('user_id', $user_id) : '') .
			($item_parent_id !== false ? ' AND ' . $this->db->sql_in_set('item_parent_id', $item_parent_id, false, true) : '');
		$this->db->sql_query($sql);
	}

	/**
	 * Clean data to contain only what we need for email notifications table
	 *
	 * @param array $data Notification data
	 * @return array Cleaned notification data
	 */
	public static function clean_data(array $data)
	{
		$row = [
			'notification_type_id'	=> null,
			'item_id'				=> null,
			'item_parent_id'		=> null,
			'user_id'				=> null,
		];

		return array_intersect_key($data, $row);
	}
}
