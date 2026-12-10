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

use phpbb\config\config;
use phpbb\messenger\job\handler_interface;
use phpbb\messenger\job\queue;

class phpbb_messenger_job_queue_test extends phpbb_database_test_case
{
	protected $config;
	protected $db;
	protected $handler;
	protected $job_queue;
	protected $jobs_table;
	protected $recipients_table;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/job_queue.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $table_prefix;

		$this->db = $this->new_dbal();
		$this->config = new config([
			'last_messenger_job_run'	=> 0,
			'messenger_jobs_pending'	=> 0,
			'queue_interval'			=> 60,
		]);

		$this->jobs_table = $table_prefix . 'messenger_jobs';
		$this->recipients_table = $table_prefix . 'messenger_job_recipients';

		$this->handler = new phpbb_messenger_job_queue_test_handler();

		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);

		$handler_collection = new \phpbb\di\service_collection($container);
		$handler_collection->add('test.handler');

		$this->job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);
	}

	public function test_enqueue_creates_job_and_recipients()
	{
		$job_id = $this->job_queue->enqueue('test.job', ['foo' => 'bar'], $this->get_recipients(3));

		$this->assertGreaterThan(0, $job_id);
		$this->assertEquals(1, $this->count_rows($this->jobs_table));
		$this->assertEquals(3, $this->count_rows($this->recipients_table));
		$this->assertEquals(1, $this->config['messenger_jobs_pending']);
	}

	public function test_process_sends_batches_until_job_is_done()
	{
		$job_id = $this->job_queue->enqueue('test.job', ['foo' => 'bar'], $this->get_recipients(3));

		$this->assertEquals(1, $this->job_queue->process());
		$this->assertEquals(1, $this->count_rows($this->jobs_table));
		$this->assertEquals(1, $this->count_rows($this->recipients_table));
		$this->assertEquals(2, $this->handler->sent_count);

		$this->assertEquals(1, $this->job_queue->process());
		$this->assertEquals(0, $this->count_rows($this->jobs_table));
		$this->assertEquals(0, $this->count_rows($this->recipients_table));
		$this->assertEquals(3, $this->handler->sent_count);
		$this->assertEquals(0, $this->config['messenger_jobs_pending']);

		$this->assertEquals($job_id, $this->handler->jobs[0]['job_id']);
	}

	public function test_process_respects_priority()
	{
		$this->job_queue->enqueue('test.job', ['name' => 'normal'], $this->get_recipients(1), handler_interface::PRIORITY_NORMAL);
		$this->job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);

		$this->job_queue->process();

		$this->assertSame('high', $this->handler->jobs[0]['data']['name']);
	}

	public function test_disabled_handler_does_not_queue()
	{
		$this->handler->enabled = false;

		$this->assertSame(0, $this->job_queue->enqueue('test.job', [], $this->get_recipients(1)));
		$this->assertEquals(0, $this->count_rows($this->jobs_table));
		$this->assertEquals(0, $this->count_rows($this->recipients_table));
	}

	protected function get_recipients(int $count): array
	{
		$recipients = [];
		for ($i = 1; $i <= $count; $i++)
		{
			$recipients[] = [
				'user_id'	=> $i,
				'address'	=> 'user' . $i . '@example.com',
				'name'		=> 'User ' . $i,
				'lang'		=> 'en',
			];
		}

		return $recipients;
	}

	protected function count_rows(string $table): int
	{
		$sql = 'SELECT COUNT(*) AS num_rows FROM ' . $table;
		$result = $this->db->sql_query($sql);
		$num_rows = (int) $this->db->sql_fetchfield('num_rows');
		$this->db->sql_freeresult($result);

		return $num_rows;
	}
}

class phpbb_messenger_job_queue_test_handler implements handler_interface
{
	public $enabled = true;
	public $jobs = [];
	public $sent_count = 0;

	public function get_type(): string
	{
		return 'test.job';
	}

	public function get_method(): string
	{
		return 'test';
	}

	public function is_enabled(): bool
	{
		return $this->enabled;
	}

	public function get_priority(): int
	{
		return self::PRIORITY_NORMAL;
	}

	public function get_package_size(): int
	{
		return 2;
	}

	public function get_chunk_size(): int
	{
		return 1;
	}

	public function send(array $job, array $recipients): array
	{
		$this->jobs[] = $job;
		$this->sent_count += count($recipients);

		return array_map('intval', array_column($recipients, 'recipient_id'));
	}
}
