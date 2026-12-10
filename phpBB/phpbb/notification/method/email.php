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

	/** @var string Notification emails table */
	protected $notification_emails_table;

	/** @var service_collection */
	protected $messenger;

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
		messenger_job_queue|null $job_queue = null
	)
	{
		parent::__construct($messenger, $user_loader, $phpbb_root_path, $php_ext);

		$this->user = $user;
		$this->config = $config;
		$this->db = $db;
		$this->notification_emails_table = $notification_emails_table;
		$this->messenger = $messenger;
		$this->job_queue = $job_queue;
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
		$use_jobs = $this->job_queue !== null && !empty($this->config['email_package_size']) && !empty($this->config['email_enable']);

		if (!$use_jobs)
		{
			$this->insert_notification_emails();
			$this->notify_using_messenger('messenger.method.email');
			return;
		}

		$this->db->sql_transaction('begin');

		try
		{
			$this->insert_notification_emails();
			$this->queue_notifications();
			$this->db->sql_transaction('commit');
		}
		catch (\Throwable $e)
		{
			$this->db->sql_transaction('rollback');
			throw $e;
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
	 * Group queued notifications into jobs and add them to the job queue.
	 *
	 * @return void
	 */
	protected function queue_notifications(): void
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

			if (!isset($groups[$group_key]))
			{
				$groups[$group_key] = [
					'data'		=> [
						'type_name'			=> $notification->get_type(),
						'type_id'			=> (int) $data['notification_type_id'],
						'item_id'			=> (int) $data['item_id'],
						'item_parent_id'	=> (int) $data['item_parent_id'],
						'notification_time'	=> (int) $data['notification_time'],
						'notification_data'	=> $data['notification_data'],
						'template'			=> $template,
						'template_dir_prefix'	=> '',
						'users_to_query'	=> [],
					],
					'recipients'	=> [],
					'users'			=> [],
				];
			}

			$groups[$group_key]['recipients'][] = [
				'user_id'	=> (int) $notification->user_id,
				'address'	=> $user['user_email'],
				'name'		=> $user['username'],
				'lang'		=> $user['user_lang'],
			];
			$groups[$group_key]['users'] = array_merge($groups[$group_key]['users'], $notification->users_to_query());
		}

		foreach ($groups as $group)
		{
			$group['data']['users_to_query'] = array_values(array_unique(array_map('intval', $group['users'])));
			$this->job_queue->enqueue(
				'email.notification',
				$group['data'],
				$group['recipients'],
				\phpbb\messenger\job\handler_interface::PRIORITY_HIGH
			);
		}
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
