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
class phpbb_functional_acp_email_test extends phpbb_functional_test_case
{
	/** @var array */
	protected $saved_config = [];

	public function setUp(): void
	{
		parent::setUp();

		foreach (['email_enable', 'email_package_size'] as $name)
		{
			$this->saved_config[$name] = $this->get_config($name);
		}
	}

	public function tearDown(): void
	{
		foreach ($this->saved_config as $name => $value)
		{
			$this->set_config($name, $value);
		}

		$this->set_config('messenger_jobs_pending', 0);
		$this->set_config('last_messenger_job_run', 0);

		parent::tearDown();
	}

	public function test_mass_email_is_queued()
	{
		$this->login();
		$this->admin_login();
		$this->add_lang(['acp/email']);

		$db = $this->get_db();

		$this->set_config('email_enable', 1);
		$this->set_config('email_package_size', 2);

		// Keep the cron task from consuming the job before it is inspected.
		$this->set_config('last_messenger_job_run', time() + 3600);

		$crawler = self::request('GET', 'adm/index.php?i=acp_email&mode=email&sid=' . $this->sid);
		$form = $crawler->selectButton($this->lang('SEND_EMAIL'))->form([
			'usernames'	=> 'admin',
			'subject'	=> 'Queued mass email test',
			'message'	=> 'This message should be queued as a job.',
		]);
		$form['send_immediately']->untick();

		$crawler = self::submit($form);
		$this->assertStringContainsString($this->lang('EMAIL_SENT_QUEUE'), $crawler->text());

		$sql = 'SELECT COUNT(*) AS num_jobs
			FROM ' . $this->get_table_name('messenger_jobs');
		$result = $db->sql_query($sql);
		$num_jobs = (int) $db->sql_fetchfield('num_jobs');
		$db->sql_freeresult($result);

		$this->assertGreaterThan(0, $num_jobs);

		$sql = 'SELECT COUNT(*) AS num_recipients
			FROM ' . $this->get_table_name('messenger_job_recipients');
		$result = $db->sql_query($sql);
		$num_recipients = (int) $db->sql_fetchfield('num_recipients');
		$db->sql_freeresult($result);

		$this->assertGreaterThan(0, $num_recipients);

		$sql = 'DELETE FROM ' . $this->get_table_name('messenger_job_recipients');
		$db->sql_query($sql);
		$sql = 'DELETE FROM ' . $this->get_table_name('messenger_jobs');
		$db->sql_query($sql);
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

	protected function get_table_name(string $name): string
	{
		return self::$config['table_prefix'] . $name;
	}
}
