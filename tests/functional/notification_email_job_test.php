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
