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
class phpbb_functional_messenger_legacy_queue_test extends phpbb_functional_test_case
{
	/** @var array */
	protected $saved_config = [];

	/** @var array */
	protected $created_users = [];

	public function setUp(): void
	{
		parent::setUp();

		foreach ([
			'email_enable',
			'email_package_size',
			'require_activation',
			'last_messenger_job_run',
			'smtp_delivery',
			'smtp_host',
			'smtp_port',
			'smtp_username',
			'smtp_password',
		] as $name)
		{
			$this->saved_config[$name] = $this->get_config($name);
		}

		$this->delete_jobs();
	}

	public function tearDown(): void
	{
		$db = $this->get_db();

		foreach ($this->created_users as $user)
		{
			$sql = 'UPDATE ' . $this->get_table_name('users') . '
				SET ' . $db->sql_build_array('UPDATE', [
					'user_email'			=> $user['email'],
					'user_type'				=> USER_NORMAL,
					'user_inactive_reason'	=> 0,
					'user_inactive_time'	=> 0,
					'user_actkey'			=> '',
					'user_newpasswd'		=> '',
					'user_reminded'			=> 0,
					'user_reminded_time'	=> 0,
				]) . '
				WHERE user_id = ' . (int) $user['user_id'];
			$db->sql_query($sql);
		}

		foreach ($this->saved_config as $name => $value)
		{
			$this->set_config($name, $value);
		}

		$this->delete_jobs();
		$this->set_config('messenger_jobs_pending', 0);

		$this->assertFileDoesNotExist($this->get_legacy_queue_file());

		parent::tearDown();
	}

	public function test_acp_inactive_remind_creates_job_and_cron_sends_email()
	{
		$this->add_lang(['acp/common', 'acp/messenger_jobs']);

		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', 2);
		$this->set_config('require_activation', USER_ACTIVATION_NONE);
		$this->set_config('last_messenger_job_run', time() + 3600);
		$this->set_config('smtp_delivery', 1);
		$this->set_config('smtp_host', '');
		$this->set_config('smtp_port', 25);
		$this->set_config('smtp_username', '');
		$this->set_config('smtp_password', '');

		$username = 'inactivereminduser';
		$email = 'inactivereminduser@example.com';
		$user_id = $this->create_user($username, $email);
		$this->created_users[] = ['user_id' => $user_id, 'email' => $email];

		$db = $this->get_db();
		$sql = 'UPDATE ' . $this->get_table_name('users') . '
			SET ' . $db->sql_build_array('UPDATE', [
				'user_type'				=> USER_INACTIVE,
				'user_inactive_reason'	=> INACTIVE_REGISTER,
				'user_inactive_time'	=> time(),
				'user_regdate'			=> time() - 3600,
				'user_actkey'			=> 'testactkey',
			]) . '
			WHERE user_id = ' . (int) $user_id;
		$db->sql_query($sql);

		$this->login();
		$this->admin_login();

		$url = 'adm/index.php?i=acp_inactive&mode=list&sid=' . $this->sid;
		$crawler = self::request('GET', $url);
		$this->assertStringContainsString($username, $crawler->text());

		$form_data = array_merge($this->get_hidden_fields($crawler, $url), [
			'action'	=> 'remind',
			'mark'		=> [$user_id],
			'submit'	=> $this->lang('SUBMIT'),
		]);
		self::request('POST', $url, $form_data);

		$sql = 'SELECT *
			FROM ' . $this->get_table_name('messenger_jobs') . "
			WHERE job_type = 'email.activation_remind'";
		$result = $db->sql_query($sql);
		$job = $db->sql_fetchrow($result);
		$db->sql_freeresult($result);

		$this->assertNotEmpty($job, 'A reminder job should have been queued.');
		$this->assertSame('email', $job['job_method']);
		$this->assertEquals(1, (int) $job['job_total']);
		$this->assertEquals(\phpbb\messenger\job\handler_interface::PRIORITY_NORMAL, (int) $job['job_priority']);

		$sql = 'SELECT user_id, address, name, lang, recipient_data
			FROM ' . $this->get_table_name('messenger_job_recipients') . '
			WHERE job_id = ' . (int) $job['job_id'];
		$result = $db->sql_query($sql);
		$recipient = $db->sql_fetchrow($result);
		$db->sql_freeresult($result);

		$this->assertEquals($user_id, (int) $recipient['user_id']);
		$this->assertSame($email, $recipient['address']);
		$this->assertSame($username, $recipient['name']);
		$this->assertSame('en', $recipient['lang']);

		$recipient_data = unserialize($recipient['recipient_data'], ['allowed_classes' => false]);
		$this->assertSame($username, $recipient_data['USERNAME']);
		$this->assertArrayHasKey('REGISTER_DATE', $recipient_data);
		$this->assertStringContainsString('mode=activate&u=' . $user_id . '&k=testactkey', $recipient_data['U_ACTIVATE']);

		$crawler = self::request('GET', 'adm/index.php?i=acp_messenger_jobs&mode=queue&sid=' . $this->sid);
		$row = $crawler->filter('table.table1 tbody tr')->reduce(function ($node) use ($job) {
			return trim($node->filter('td')->first()->text()) === (string) $job['job_id'];
		});
		$this->assertStringContainsString('email.activation_remind', $row->text());

		$this->set_config('last_messenger_job_run', 0);
		self::request('GET', 'index.php/cron/cron.task.core.messenger_jobs', [], false);

		$timeout = microtime(true) + 15;
		do
		{
			$sql = 'SELECT COUNT(*) AS num_jobs
				FROM ' . $this->get_table_name('messenger_jobs') . '
				WHERE job_id = ' . (int) $job['job_id'];
			$result = $db->sql_query($sql);
			$num_jobs = (int) $db->sql_fetchfield('num_jobs');
			$db->sql_freeresult($result);

			if ($num_jobs === 0)
			{
				break;
			}

			usleep(100000);
		}
		while (microtime(true) < $timeout);

		$this->assertSame(0, $num_jobs, 'The reminder job should be processed by cron.');

		$sql = 'SELECT COUNT(*) AS num_recipients
			FROM ' . $this->get_table_name('messenger_job_recipients') . '
			WHERE job_id = ' . (int) $job['job_id'];
		$result = $db->sql_query($sql);
		$num_recipients = (int) $db->sql_fetchfield('num_recipients');
		$db->sql_freeresult($result);

		$this->assertSame(0, $num_recipients);
		$this->assertEquals(0, (int) $this->get_config('messenger_jobs_pending'));
	}

	public function data_ucp_email_change()
	{
		return [
			[0],
			[2],
		];
	}

	/**
	 * @dataProvider data_ucp_email_change
	 */
	public function test_ucp_email_change_dispatches_email(int $package_size)
	{
		$db = $this->get_db();

		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', $package_size);
		$this->set_config('require_activation', USER_ACTIVATION_SELF);
		$this->set_config('smtp_delivery', 1);
		$this->set_config('smtp_host', '127.0.0.1');
		$this->set_config('smtp_port', 1);
		$this->set_config('smtp_username', '');
		$this->set_config('smtp_password', '');

		$username = 'ucpemailjob' . $package_size;
		$old_email = $username . '@example.com';
		$new_email = 'new.' . $username . '@example.com';
		$user_id = $this->create_user($username, $old_email);
		$this->created_users[] = ['user_id' => $user_id, 'email' => $old_email];

		self::init_http_client();
		$this->login($username);
		$this->add_lang('ucp');

		$crawler = self::request('GET', 'ucp.php?i=ucp_profile&mode=reg_details&sid=' . $this->sid);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form([
			'email'			=> $new_email,
			'cur_password'	=> $username . $username,
		]);

		$sql = 'SELECT MAX(log_id) AS max_log_id
			FROM ' . LOG_TABLE;
		$result = $db->sql_query($sql);
		$max_log_id = (int) $db->sql_fetchfield('max_log_id');
		$db->sql_freeresult($result);

		$crawler = self::submit($form);
		$this->assertContainsLang('ACCOUNT_EMAIL_CHANGED', $crawler->filter('#message')->text());

		$sql = 'SELECT user_email, user_type
			FROM ' . $this->get_table_name('users') . '
			WHERE user_id = ' . (int) $user_id;
		$result = $db->sql_query($sql);
		$user_row = $db->sql_fetchrow($result);
		$db->sql_freeresult($result);

		$this->assertSame($new_email, $user_row['user_email']);
		$this->assertEquals(USER_INACTIVE, (int) $user_row['user_type']);

		$sql = 'SELECT log_data
			FROM ' . LOG_TABLE . '
			WHERE log_id > ' . $max_log_id . "
				AND log_operation = 'LOG_ERROR_EMAIL'
			ORDER BY log_id DESC";
		$result = $db->sql_query_limit($sql, 1);
		$log_data = $db->sql_fetchfield('log_data');
		$db->sql_freeresult($result);

		$this->assertNotEmpty($log_data, 'The email change should have attempted to send a message.');
		$log_data = unserialize($log_data, ['allowed_classes' => false]);
		$this->assertStringContainsString('Failed to send mass email message.', $log_data[0]);

		$sql = 'SELECT COUNT(*) AS num_jobs
			FROM ' . $this->get_table_name('messenger_jobs');
		$result = $db->sql_query($sql);
		$num_jobs = (int) $db->sql_fetchfield('num_jobs');
		$db->sql_freeresult($result);

		$this->assertSame(0, $num_jobs, 'The immediate email change message should not be queued.');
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

	protected function get_legacy_queue_file(): string
	{
		return dirname(__DIR__, 2) . '/phpBB/cache/' . PHPBB_ENVIRONMENT . '/queue.php';
	}

	protected function get_table_name(string $name): string
	{
		return self::$config['table_prefix'] . $name;
	}
}
