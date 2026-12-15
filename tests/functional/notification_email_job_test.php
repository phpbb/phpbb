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

/**
* @group functional
*/
class phpbb_functional_notification_email_job_test extends phpbb_functional_test_case
{
	/** @var array */
	protected $saved_config = array();

	public function setUp(): void
	{
		parent::setUp();

		$this->saved_config = array(
			'email_enable'		=> $this->get_config('email_enable'),
			'email_package_size'	=> $this->get_config('email_package_size'),
			'last_messenger_job_run'	=> $this->get_config('last_messenger_job_run'),
			'smtp_delivery'		=> $this->get_config('smtp_delivery'),
			'smtp_host'			=> $this->get_config('smtp_host'),
			'smtp_port'			=> $this->get_config('smtp_port'),
			'smtp_username'		=> $this->get_config('smtp_username'),
			'smtp_password'		=> $this->get_config('smtp_password'),
		);
	}

	public function tearDown(): void
	{
		foreach ($this->saved_config as $name => $value)
		{
			$this->set_config($name, $value);
		}

		$this->delete_jobs();
		$this->set_config('messenger_jobs_pending', 0);

		parent::tearDown();
	}

	public function test_reply_queues_notification_job()
	{
		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', 2);

		// Keep the cron task from consuming the job before it is inspected.
		$this->set_config('last_messenger_job_run', time() + 3600);

		$this->delete_jobs();

		// Remove any file based queue left over by other tests.
		$queue_file = $this->get_messenger_queue_file();
		if (file_exists($queue_file))
		{
			@unlink($queue_file);
		}

		// Reply as another user so the admin is notified.
		$user_id = $this->create_user('notificationjobuser');
		$this->add_user_group('REGISTERED', ['notificationjobuser']);

		// Create a topic as the admin.
		$this->login();
		$post = $this->create_topic(2, 'Notification email job test', 'This topic should create an email notification job.');
		$topic_id = (int) $post['topic_id'];

		// Make the admin watch the topic, so a reply results in an email notification.
		$db = $this->get_db();
		$sql = 'INSERT INTO ' . $this->get_table_name('topics_watch') . ' ' .
			$db->sql_build_array('INSERT', [
				'topic_id'		=> $topic_id,
				'user_id'		=> 2,
				'notify_status'	=> NOTIFY_YES,
			]);
		$db->sql_query($sql);
		$this->logout();

		$this->login('notificationjobuser');
		$reply = $this->create_post(2, $topic_id, 'Re: Notification email job test', 'This reply should queue an email notification job.');
		$this->logout();

		$jobs_table = $this->get_table_name('messenger_jobs');
		$recipients_table = $this->get_table_name('messenger_job_recipients');

		$sql = 'SELECT job_id, job_type, job_method, job_total, job_priority, job_status
			FROM ' . $jobs_table . "
			WHERE job_type = 'email.notification'";
		$result = $db->sql_query($sql);
		$job = $db->sql_fetchrow($result);
		$db->sql_freeresult($result);

		$this->assertNotEmpty($job, 'A notification email job should have been queued.');
		$this->assertEquals('email', $job['job_method']);
		$this->assertEquals(1, (int) $job['job_total']);
		$this->assertEquals(\phpbb\messenger\job\handler_interface::PRIORITY_HIGH, (int) $job['job_priority']);
		$this->assertEquals(\phpbb\messenger\job\queue::JOB_STATUS_PENDING, (int) $job['job_status']);

		$sql = 'SELECT user_id, address
			FROM ' . $recipients_table . '
			WHERE job_id = ' . (int) $job['job_id'];
		$result = $db->sql_query($sql);
		$recipients = $db->sql_fetchrowset($result);
		$db->sql_freeresult($result);

		$this->assertCount(1, $recipients);
		$this->assertEquals(2, (int) $recipients[0]['user_id']);

		$sql = 'SELECT user_email
			FROM ' . $this->get_table_name('users') . '
			WHERE user_id = 2';
		$result = $db->sql_query($sql);
		$admin_email = $db->sql_fetchfield('user_email');
		$db->sql_freeresult($result);

		$this->assertEquals($admin_email, $recipients[0]['address']);

		// The legacy file based queue must not be used for this notification.
		$this->assertFalse(file_exists($queue_file), 'The legacy file based messenger queue should not be used.');

		// The deduplication ledger still contains the notified user.
		$sql = 'SELECT COUNT(*) AS num_notified
			FROM ' . $this->get_table_name('notification_emails') . '
			WHERE user_id = 2
				AND item_id = ' . (int) $reply['post_id'];
		$result = $db->sql_query($sql);
		$num_notified = (int) $db->sql_fetchfield('num_notified');
		$db->sql_freeresult($result);

		$this->assertEquals(1, $num_notified);

		// Clean up the watch entry so it does not affect other tests.
		$sql = 'DELETE FROM ' . $this->get_table_name('topics_watch') . '
			WHERE topic_id = ' . $topic_id . '
				AND user_id = 2';
		$db->sql_query($sql);

		$this->assertGreaterThan(0, $user_id);
	}

	public function test_reply_groups_notifications_with_personal_template_vars()
	{
		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', 2);

		// Keep the cron task from consuming the job before it is inspected.
		$this->set_config('last_messenger_job_run', time() + 3600);

		$this->delete_jobs();

		$watcher1 = $this->create_user('notificationwatcher1');
		$this->add_user_group('REGISTERED', ['notificationwatcher1']);
		$watcher2 = $this->create_user('notificationwatcher2');
		$this->add_user_group('REGISTERED', ['notificationwatcher2']);

		$this->login();
		$post = $this->create_topic(2, 'Notification personal vars test', 'This topic tests personal template variables.');
		$topic_id = (int) $post['topic_id'];

		$db = $this->get_db();
		$watch_table = $this->get_table_name('topics_watch');
		$user_notifications_table = $this->get_table_name('user_notifications');
		foreach ([$watcher1, $watcher2] as $watcher_id)
		{
			$sql = 'INSERT INTO ' . $watch_table . ' ' . $db->sql_build_array('INSERT', [
				'topic_id'		=> $topic_id,
				'user_id'		=> $watcher_id,
				'notify_status'	=> NOTIFY_YES,
			]);
			$db->sql_query($sql);

			$sql = 'INSERT INTO ' . $user_notifications_table . ' ' . $db->sql_build_array('INSERT', [
				'item_type'	=> 'notification.type.post',
				'item_id'	=> 0,
				'user_id'	=> $watcher_id,
				'method'	=> 'notification.method.email',
				'notify'	=> 1,
			]);
			$db->sql_query($sql);
		}

		// The admin replies, so only the two watchers are notified.
		$this->create_post(2, $topic_id, 'Re: Notification personal vars test', 'This reply notifies both watchers.');
		$this->logout();

		$jobs_table = $this->get_table_name('messenger_jobs');
		$recipients_table = $this->get_table_name('messenger_job_recipients');

		$sql = 'SELECT job_id, job_total, job_data
			FROM ' . $jobs_table . "
			WHERE job_type = 'email.notification'";
		$result = $db->sql_query($sql);
		$jobs = $db->sql_fetchrowset($result);
		$db->sql_freeresult($result);

		$this->assertCount(1, $jobs, 'Both watchers should share a single notification job.');
		$this->assertEquals(2, (int) $jobs[0]['job_total']);

		$job_data = unserialize($jobs[0]['job_data'], ['allowed_classes' => false]);
		$this->assertIsArray($job_data);
		$this->assertArrayHasKey('TOPIC_TITLE', $job_data['template_vars']);
		$this->assertArrayNotHasKey('U_STOP_WATCHING_TOPIC', $job_data['template_vars']);

		$sql = 'SELECT user_id, recipient_data
			FROM ' . $recipients_table . '
			WHERE job_id = ' . (int) $jobs[0]['job_id'] . '
			ORDER BY user_id ASC';
		$result = $db->sql_query($sql);
		$recipients = $db->sql_fetchrowset($result);
		$db->sql_freeresult($result);

		$this->assertCount(2, $recipients);
		foreach ($recipients as $recipient)
		{
			$overrides = unserialize($recipient['recipient_data'], ['allowed_classes' => false]);
			$this->assertIsArray($overrides);
			$this->assertArrayNotHasKey('TOPIC_TITLE', $overrides);
			$this->assertStringContainsString(
				'uid=' . $recipient['user_id'] . '&t=' . $topic_id . '&unwatch=topic',
				$overrides['U_STOP_WATCHING_TOPIC']
			);
		}

		$sql = 'DELETE FROM ' . $watch_table . '
			WHERE topic_id = ' . $topic_id;
		$db->sql_query($sql);

		$sql = 'DELETE FROM ' . $user_notifications_table . '
			WHERE ' . $db->sql_in_set('user_id', [$watcher1, $watcher2]) . "
				AND item_type = 'notification.type.post'";
		$db->sql_query($sql);
	}

	public function test_queued_notification_job_failure_is_retried()
	{
		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', 2);
		$this->set_config('last_messenger_job_run', 0);

		// Point SMTP to a closed port so sending fails.
		$this->set_config('smtp_delivery', 1);
		$this->set_config('smtp_host', '127.0.0.1');
		$this->set_config('smtp_port', 1);
		$this->set_config('smtp_username', '');
		$this->set_config('smtp_password', '');

		$this->delete_jobs();

		$db = $this->get_db();
		$jobs_table = $this->get_table_name('messenger_jobs');
		$recipients_table = $this->get_table_name('messenger_job_recipients');

		$sql = 'SELECT user_email
			FROM ' . $this->get_table_name('users') . '
			WHERE user_id = 2';
		$result = $db->sql_query($sql);
		$admin_email = $db->sql_fetchfield('user_email');
		$db->sql_freeresult($result);

		$sql = 'INSERT INTO ' . $jobs_table . ' ' . $db->sql_build_array('INSERT', [
			'job_type'			=> 'email.notification',
			'job_method'		=> 'email',
			'job_created'		=> time(),
			'job_updated'		=> time(),
			'job_data'			=> serialize([
				'type_name'				=> 'notification.type.post',
				'template'				=> 'admin_send_email',
				'template_vars'			=> [
					'CONTACT_EMAIL'	=> (string) $admin_email,
					'MESSAGE'		=> 'Test message',
				],
				'template_dir_prefix'	=> '',
			]),
			'job_chunk_size'	=> 1,
			'job_package_size'	=> 2,
			'job_total'			=> 1,
			'job_sent'			=> 0,
			'job_priority'		=> \phpbb\messenger\job\handler_interface::PRIORITY_HIGH,
			'job_status'		=> \phpbb\messenger\job\queue::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> 0,
			'job_last_error'	=> '',
			'job_aged_at'		=> time(),
			'job_worker'		=> '',
			'job_locked_until'	=> 0,
		]);
		$db->sql_query($sql);
		$job_id = (int) $db->sql_nextid();

		$sql = 'INSERT INTO ' . $recipients_table . ' ' . $db->sql_build_array('INSERT', [
			'job_id'			=> $job_id,
			'user_id'			=> 2,
			'address'			=> (string) $admin_email,
			'name'				=> 'admin',
			'lang'				=> 'en',
			'recipient_data'	=> '',
		]);
		$db->sql_query($sql);

		$this->set_config('messenger_jobs_pending', 1);

		self::request('GET', 'index.php/cron/cron.task.core.messenger_jobs', [], false);

		$timeout = microtime(true) + 15;
		do
		{
			$sql = 'SELECT job_status, job_attempts, job_sent, job_last_error
				FROM ' . $jobs_table . '
				WHERE job_id = ' . $job_id;
			$result = $db->sql_query($sql);
			$job = $db->sql_fetchrow($result);
			$db->sql_freeresult($result);

			if ($job && (int) $job['job_attempts'] > 0)
			{
				break;
			}

			usleep(100000);
		}
		while (microtime(true) < $timeout);

		$this->assertNotEmpty($job, 'The queued notification job should not be removed on a send failure.');
		$this->assertEquals(\phpbb\messenger\job\queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertEquals(1, (int) $job['job_attempts']);
		$this->assertEquals(0, (int) $job['job_sent']);
		$this->assertSame('Failed to send notification email message.', $job['job_last_error']);

		$sql = 'SELECT COUNT(*) AS num_recipients
			FROM ' . $recipients_table . '
			WHERE job_id = ' . $job_id;
		$result = $db->sql_query($sql);
		$num_recipients = (int) $db->sql_fetchfield('num_recipients');
		$db->sql_freeresult($result);

		$this->assertEquals(1, $num_recipients, 'The failed recipient should be kept for a retry.');
	}

	protected function get_config(string $name)
	{
		$db = $this->get_db();
		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = '" . $db->sql_escape($name) . "'";
		$result = $db->sql_query($sql);
		$value = $db->sql_fetchfield('config_value');
		$db->sql_freeresult($result);

		return $value;
	}

	protected function set_config(string $name, $value): void
	{
		$db = $this->get_db();
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $db->sql_escape((string) $value) . "'
			WHERE config_name = '" . $db->sql_escape($name) . "'";
		$db->sql_query($sql);

		// Non-dynamic configuration is served from the cache, so drop it.
		$this->purge_cache();
	}

	protected function delete_jobs(): void
	{
		$db = $this->get_db();
		$db->sql_query('DELETE FROM ' . $this->get_table_name('messenger_job_recipients'));
		$db->sql_query('DELETE FROM ' . $this->get_table_name('messenger_jobs'));
	}

	protected function get_messenger_queue_file(): string
	{
		global $phpEx;

		return $this->get_cache_dir() . 'queue.' . $phpEx;
	}

	protected function get_cache_dir(): string
	{
		global $phpbb_root_path;

		return $phpbb_root_path . 'cache/' . PHPBB_ENVIRONMENT . '/';
	}

	protected function get_table_name(string $name): string
	{
		return self::$config['table_prefix'] . $name;
	}
}
