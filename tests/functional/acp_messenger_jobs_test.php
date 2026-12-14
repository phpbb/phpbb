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

use phpbb\messenger\job\queue;

/**
* @group functional
*/
class phpbb_functional_acp_messenger_jobs_test extends phpbb_functional_test_case
{
	protected $job_ids = [];

	public function test_messenger_job_queue_page()
	{
		$this->login();
		$this->admin_login();
		$this->add_lang(['acp/messenger_jobs']);

		$this->set_config('last_messenger_job_run', time() + 3600);

		$this->job_ids['pending'] = $this->create_job('test.pending', queue::JOB_STATUS_PENDING);
		$this->job_ids['retry'] = $this->create_job('test.retry', queue::JOB_STATUS_FAILED);
		$this->job_ids['delete'] = $this->create_job('test.delete', queue::JOB_STATUS_FAILED);

		// Pending jobs are listed by default.
		$crawler = self::request('GET', 'adm/index.php?i=acp_messenger_jobs&mode=queue&sid=' . $this->sid);
		$this->assertContainsLang('ACP_MESSENGER_JOB_QUEUE', $crawler->text());
		$this->assertSame(1, $crawler->filter('#menu a[href*="i=acp_messenger_jobs"]')->count());
		$this->assertStringContainsString($this->lang('ACP_MESSENGER_JOBS_PENDING', 1), $crawler->text());
		$this->assertStringContainsString('test.pending', $crawler->filter('table.table1')->text());
		$this->assertStringNotContainsString('test.retry', $crawler->filter('table.table1')->text());

		// Failed jobs are listed with the failed status filter.
		$crawler = self::request('GET', 'adm/index.php?i=acp_messenger_jobs&mode=queue&status=' . queue::JOB_STATUS_FAILED . '&sid=' . $this->sid);
		$this->assertStringContainsString('test.retry', $crawler->filter('table.table1')->text());
		$this->assertStringContainsString('test.delete', $crawler->filter('table.table1')->text());
		$this->assertContainsLang('ACP_MESSENGER_JOB_RETRY', $crawler->filter('table.table1')->text());

		// Retry the first failed job.
		$retry_row = $crawler->filter('table.table1 tbody tr')->reduce(function ($node) {
			return str_contains($node->text(), 'test.retry');
		});
		$crawler = self::$client->click($retry_row->selectLink($this->lang('ACP_MESSENGER_JOB_RETRY'))->link());
		$this->assertContainsLang('ACP_MESSENGER_JOB_RETRY_SUCCESS', $crawler->text());
		$this->assertSame(queue::JOB_STATUS_PENDING, $this->get_job_status($this->job_ids['retry']));
		$this->assertSame(0, $this->get_job_attempts($this->job_ids['retry']));

		// Delete the second failed job after confirming.
		$crawler = self::request('GET', 'adm/index.php?i=acp_messenger_jobs&mode=queue&status=' . queue::JOB_STATUS_FAILED . '&sid=' . $this->sid);
		$delete_row = $crawler->filter('table.table1 tbody tr')->reduce(function ($node) {
			return str_contains($node->text(), 'test.delete');
		});
		$crawler = self::$client->click($delete_row->selectLink($this->lang('ACP_MESSENGER_JOB_DELETE'))->link());
		$this->assertContainsLang('ACP_MESSENGER_JOB_DELETE_CONFIRM', $crawler->text());

		$form = $crawler->selectButton('confirm')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('ACP_MESSENGER_JOB_DELETE_SUCCESS', $crawler->text());
		$this->assertSame(0, $this->count_jobs($this->job_ids['delete']));
	}

	public function tearDown(): void
	{
		$db = $this->get_db();

		if (!empty($this->job_ids))
		{
			$sql = 'DELETE FROM ' . $this->get_table_name('messenger_job_recipients') . '
				WHERE ' . $db->sql_in_set('job_id', array_values($this->job_ids));
			$db->sql_query($sql);

			$sql = 'DELETE FROM ' . $this->get_table_name('messenger_jobs') . '
				WHERE ' . $db->sql_in_set('job_id', array_values($this->job_ids));
			$db->sql_query($sql);
		}

		$this->set_config('last_messenger_job_run', 0);

		parent::tearDown();
	}

	protected function create_job(string $job_type, int $status): int
	{
		$db = $this->get_db();

		$sql = 'INSERT INTO ' . $this->get_table_name('messenger_jobs') . ' ' . $db->sql_build_array('INSERT', [
			'job_type'			=> $job_type,
			'job_method'		=> 'email',
			'job_created'		=> time(),
			'job_updated'		=> time(),
			'job_data'			=> '',
			'job_chunk_size'	=> 1,
			'job_package_size'	=> 1,
			'job_total'			=> 1,
			'job_sent'			=> 0,
			'job_priority'		=> 50,
			'job_status'		=> $status,
			'job_attempts'		=> $status === queue::JOB_STATUS_FAILED ? queue::MAX_ATTEMPTS : 0,
			'job_available_at'	=> 0,
			'job_last_error'	=> $status === queue::JOB_STATUS_FAILED ? 'Test failure' : '',
		]);
		$db->sql_query($sql);

		return (int) $db->sql_nextid();
	}

	protected function get_job_status(int $job_id): int
	{
		$db = $this->get_db();

		$sql = 'SELECT job_status
			FROM ' . $this->get_table_name('messenger_jobs') . '
			WHERE job_id = ' . $job_id;
		$result = $db->sql_query($sql);
		$status = (int) $db->sql_fetchfield('job_status');
		$db->sql_freeresult($result);

		return $status;
	}

	protected function get_job_attempts(int $job_id): int
	{
		$db = $this->get_db();

		$sql = 'SELECT job_attempts
			FROM ' . $this->get_table_name('messenger_jobs') . '
			WHERE job_id = ' . $job_id;
		$result = $db->sql_query($sql);
		$attempts = (int) $db->sql_fetchfield('job_attempts');
		$db->sql_freeresult($result);

		return $attempts;
	}

	protected function count_jobs(int $job_id): int
	{
		$db = $this->get_db();

		$sql = 'SELECT COUNT(*) AS num_jobs
			FROM ' . $this->get_table_name('messenger_jobs') . '
			WHERE job_id = ' . $job_id;
		$result = $db->sql_query($sql);
		$num_jobs = (int) $db->sql_fetchfield('num_jobs');
		$db->sql_freeresult($result);

		return $num_jobs;
	}

	protected function set_config(string $name, $value): void
	{
		$db = $this->get_db();

		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $db->sql_escape($value) . "'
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
