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
use phpbb\cron\task\core\messenger_jobs;
use phpbb\messenger\job\handler_exception;
use phpbb\messenger\job\handler_collection;
use phpbb\messenger\job\handler_interface;
use phpbb\messenger\job\queue;

class phpbb_messenger_job_queue_test extends phpbb_database_test_case
{
	protected $config;
	protected $db;
	protected $handler;
	protected $job_queue;
	protected $jobs_table;
	protected $log;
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
			'test_enabled'				=> 1,
			'test_package_size'			=> 2,
		]);

		$this->jobs_table = $table_prefix . 'messenger_jobs';
		$this->recipients_table = $table_prefix . 'messenger_job_recipients';

		$this->handler = new phpbb_messenger_job_queue_test_handler();

		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);

		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());

		$this->log = $this->createMock(\phpbb\log\log_interface::class);

		$this->job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->log
		);
	}

	protected function get_handler_attributes(): array
	{
		return [
			'type'			=> 'test.job',
			'method'		=> 'test',
			'priority'		=> handler_interface::PRIORITY_NORMAL,
			'enabled_key'	=> 'test_enabled',
			'package_size'	=> 'test_package_size',
			'chunk_size'	=> 1,
		];
	}

	public function test_enqueue_creates_job_and_recipients()
	{
		$job_id = $this->job_queue->enqueue('test.job', ['foo' => 'bar'], $this->get_recipients(3));

		$this->assertGreaterThan(0, $job_id);
		$this->assertEquals(1, $this->count_rows($this->jobs_table));
		$this->assertEquals(3, $this->count_rows($this->recipients_table));
		$this->assertEquals(1, $this->config['messenger_jobs_pending']);
	}

	public function test_enqueue_rolls_back_on_recipient_insert_failure()
	{
		$real_db = $this->db;
		$is_myisam = false;
		if ($real_db->get_sql_layer() === 'mysqli')
		{
			$sql = "SHOW TABLE STATUS LIKE '" . $real_db->sql_escape($this->jobs_table) . "'";
			$result = $real_db->sql_query($sql);
			$table_status = $real_db->sql_fetchrow($result);
			$real_db->sql_freeresult($result);
			$is_myisam = isset($table_status['Engine']) && $table_status['Engine'] === 'MyISAM';
		}

		$transactions = [];
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_transaction')
			->willReturnCallback(function ($status = 'begin') use (&$transactions, $real_db) {
				$transactions[] = $status;
				return $real_db->sql_transaction($status);
			});
		$db->method('sql_build_array')
			->willReturnCallback(function ($query, $assoc_ary = []) use ($real_db) {
				return $real_db->sql_build_array($query, $assoc_ary);
			});
		$db->method('sql_query')
			->willReturnCallback(function ($query = '', $cache_ttl = 0) use ($real_db) {
				return $real_db->sql_query($query, $cache_ttl);
			});
		$db->method('sql_nextid')
			->willReturnCallback(function () use ($real_db) {
				return $real_db->sql_nextid();
			});
		$db->method('sql_multi_insert')
			->willThrowException(new \RuntimeException('Recipient insert failed.'));

		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);
		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());

		$job_queue = new queue(
			$this->config,
			$db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);

		try
		{
			$job_queue->enqueue('test.job', ['foo' => 'bar'], $this->get_recipients(2));
			$this->fail('Expected a recipient insert exception.');
		}
		catch (\RuntimeException $e)
		{
			$this->assertSame('Recipient insert failed.', $e->getMessage());
		}

		$this->assertSame(['begin', 'rollback'], $transactions);
		if ($is_myisam)
		{
			// Rollback does not work on MyISAM, so the job row remains.
			$this->assertEquals(1, $this->count_rows($this->jobs_table));
		}
		else
		{
			$this->assertEquals(0, $this->count_rows($this->jobs_table));
		}
		$this->assertEquals(0, $this->count_rows($this->recipients_table));
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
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
		$this->assertArrayNotHasKey('job_immediate', $this->handler->jobs[0]);
	}

	public function test_process_respects_priority()
	{
		$this->job_queue->enqueue('test.job', ['name' => 'normal'], $this->get_recipients(1), handler_interface::PRIORITY_NORMAL);
		$this->job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);

		$this->job_queue->process();

		$this->assertSame('high', $this->handler->jobs[0]['data']['name']);
	}

	public function test_process_ages_waiting_jobs()
	{
		$normal_job = $this->job_queue->enqueue('test.job', ['name' => 'normal'], $this->get_recipients(3), handler_interface::PRIORITY_NORMAL);
		$this->job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(3), handler_interface::PRIORITY_HIGH);

		$aged_at = time() - queue::PRIORITY_AGING_INTERVAL * 10;
		$this->db->sql_query('UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_created'	=> $aged_at,
				'job_aged_at'	=> $aged_at,
			]) . '
			WHERE job_id = ' . $normal_job);

		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame('normal', $this->handler->jobs[0]['data']['name']);
		$this->assertSame(queue::PRIORITY_MIN, $this->get_job_priority($normal_job));
	}

	public function test_process_respects_priority_quota()
	{
		$other_handler = new phpbb_messenger_job_queue_test_handler();
		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);
		$container->set('other.handler', $other_handler);

		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());
		$handler_collection->add('other.handler', array_merge($this->get_handler_attributes(), [
			'type'		=> 'other.job',
			'method'	=> 'other',
		]));

		$job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);

		$job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);
		$job_queue->enqueue('other.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);
		$normal_job = $job_queue->enqueue('other.job', ['name' => 'normal'], $this->get_recipients(1), handler_interface::PRIORITY_NORMAL);

		$this->assertSame(2, $job_queue->process());
		$this->assertSame('high', $this->handler->jobs[0]['data']['name']);
		$this->assertSame('normal', $other_handler->jobs[0]['data']['name']);
		$this->assertSame(0, $this->count_job_rows($normal_job));
		$this->assertSame(1, $this->count_rows($this->jobs_table));
	}

	public function test_process_ages_normal_but_not_high_priority_jobs()
	{
		$normal_job = $this->job_queue->enqueue('test.job', ['name' => 'normal'], $this->get_recipients(3), handler_interface::PRIORITY_NORMAL);
		$high_job = $this->job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(3), handler_interface::PRIORITY_HIGH);

		$aged_at = time() - queue::PRIORITY_AGING_INTERVAL * 10;
		$this->db->sql_query('UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_created'	=> $aged_at,
				'job_aged_at'	=> $aged_at,
			]) . '
			WHERE job_id IN (' . $normal_job . ', ' . $high_job . ')');

		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame(queue::PRIORITY_MIN, $this->get_job_priority($normal_job));
		$this->assertSame(handler_interface::PRIORITY_HIGH, $this->get_job_priority($high_job));
		$this->assertSame('normal', $this->handler->jobs[0]['data']['name']);
	}

	public function test_aged_high_job_does_not_bypass_priority_quota()
	{
		$other_handler = new phpbb_messenger_job_queue_test_handler();
		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);
		$container->set('other.handler', $other_handler);

		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());
		$handler_collection->add('other.handler', array_merge($this->get_handler_attributes(), [
			'type'		=> 'other.job',
			'method'	=> 'other',
		]));

		$job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);

		$test_job = $job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);
		$other_job = $job_queue->enqueue('other.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);

		$aged_at = time() - queue::PRIORITY_AGING_INTERVAL * 10;
		$this->db->sql_query('UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_created'	=> $aged_at,
				'job_aged_at'	=> $aged_at,
			]) . '
			WHERE job_id IN (' . $test_job . ', ' . $other_job . ')');

		$this->assertSame(1, $job_queue->process());
		$pending_jobs = $job_queue->get_jobs(queue::JOB_STATUS_PENDING);
		$this->assertCount(1, $pending_jobs);
		$this->assertSame(handler_interface::PRIORITY_HIGH, (int) $pending_jobs[0]['job_priority']);
		$this->assertSame(1, $this->handler->sent_count + $other_handler->sent_count);
	}

	public function test_aged_normal_job_at_high_priority_respects_quota()
	{
		$other_handler = new phpbb_messenger_job_queue_test_handler();
		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);
		$container->set('other.handler', $other_handler);

		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());
		$handler_collection->add('other.handler', array_merge($this->get_handler_attributes(), [
			'type'		=> 'other.job',
			'method'	=> 'other',
		]));

		$job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);

		$normal_job = $job_queue->enqueue('test.job', ['name' => 'aged-normal'], $this->get_recipients(1), handler_interface::PRIORITY_NORMAL);
		$high_job = $job_queue->enqueue('other.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);

		// Age the normal job down to exactly PRIORITY_HIGH (50 - 8 * 5).
		$aged_at = time() - queue::PRIORITY_AGING_INTERVAL * 8;
		$this->db->sql_query('UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_created'	=> $aged_at,
				'job_aged_at'	=> $aged_at,
			]) . '
			WHERE job_id = ' . $normal_job);

		// The aged normal job now shares the high priority value, so it counts
		// towards the single high priority quota: after it is processed, the
		// high job of the other method is deferred to the next run.
		$this->assertSame(1, $job_queue->process());

		$pending_jobs = $job_queue->get_jobs(queue::JOB_STATUS_PENDING);
		$this->assertCount(1, $pending_jobs);
		$this->assertSame($high_job, (int) $pending_jobs[0]['job_id']);
		$this->assertSame(handler_interface::PRIORITY_HIGH, (int) $pending_jobs[0]['job_priority']);
		$this->assertSame(1, $this->handler->sent_count + $other_handler->sent_count);
	}

	public function test_process_processes_multiple_small_jobs_in_one_call()
	{
		$this->job_queue->enqueue('test.job', ['name' => 'one'], $this->get_recipients(1));
		$this->job_queue->enqueue('test.job', ['name' => 'two'], $this->get_recipients(1));
		$this->job_queue->enqueue('test.job', ['name' => 'three'], $this->get_recipients(1));

		$this->assertSame(3, $this->job_queue->process());
		$this->assertSame(0, $this->count_rows($this->jobs_table));
		$this->assertSame(0, $this->count_rows($this->recipients_table));
		$this->assertSame(3, $this->handler->sent_count);
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
	}

	public function test_process_stops_method_after_partial_job()
	{
		$partial_job = $this->job_queue->enqueue('test.job', ['name' => 'partial'], $this->get_recipients(3));
		$next_job = $this->job_queue->enqueue('test.job', ['name' => 'next'], $this->get_recipients(1));

		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame(2, $this->handler->sent_count);
		$this->assertSame(1, $this->count_job_rows($partial_job));
		$this->assertSame(1, count($this->get_recipient_ids($partial_job)));
		$this->assertSame(1, $this->count_job_rows($next_job));
		$this->assertSame(1, count($this->get_recipient_ids($next_job)));

		$this->assertSame(2, $this->job_queue->process());
		$this->assertSame(4, $this->handler->sent_count);
		$this->assertSame(0, $this->count_rows($this->jobs_table));
		$this->assertSame(0, $this->count_rows($this->recipients_table));
	}

	public function test_dispatch_sends_job_immediately_without_queue()
	{
		$this->config['test_package_size'] = 0;

		$this->assertTrue($this->job_queue->dispatch('test.job', ['name' => 'immediate'], $this->get_recipients(3)));
		$this->assertSame(3, $this->handler->sent_count);
		$this->assertSame('immediate', $this->handler->jobs[0]['data']['name']);
		$this->assertTrue($this->handler->jobs[0]['job_immediate']);
		$this->assertSame(3, $this->handler->jobs[0]['job_package_size']);
		$this->assertSame(0, $this->count_rows($this->jobs_table));
		$this->assertSame(0, $this->count_rows($this->recipients_table));
		$this->assertSame(0, $this->config['messenger_jobs_pending']);
	}

	public function test_dispatch_invalid_handler_or_failure_returns_false()
	{
		$this->config['test_enabled'] = 0;
		$this->assertFalse($this->job_queue->dispatch('test.job', [], $this->get_recipients(1)));
		$this->assertSame(0, $this->handler->sent_count);

		$this->config['test_enabled'] = 1;
		$this->handler->throw = true;
		$this->assertFalse($this->job_queue->dispatch('test.job', [], $this->get_recipients(1)));
	}

	public function test_dispatch_checks_metadata_before_empty_recipients()
	{
		$this->log->expects($this->exactly(3))
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				$this->logicalOr(
					$this->equalTo(['Unknown job type unknown.job.']),
					$this->equalTo(['Job type test.job is disabled.']),
					$this->equalTo(['Job type test.job has no recipients.'])
				)
			);

		$this->assertFalse($this->job_queue->dispatch('unknown.job', [], []));

		$this->config['test_enabled'] = 0;
		$this->assertFalse($this->job_queue->dispatch('test.job', [], []));

		$this->config['test_enabled'] = 1;
		$this->assertFalse($this->job_queue->dispatch('test.job', [], []));
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_process_skips_locked_job_and_reclaims_expired_lock()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->set_job_lock($job_id, 'other-worker', time() + 600);

		$this->assertSame(0, $this->job_queue->process());
		$this->assertSame(0, $this->handler->sent_count);
		$this->assertSame(1, $this->count_job_rows($job_id));

		$this->set_job_lock($job_id, 'other-worker', time() - 1);

		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame(1, $this->handler->sent_count);
		$this->assertSame(0, $this->count_job_rows($job_id));
	}

	public function test_process_releases_lock_on_failure()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->handler->throw = true;

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(1, (int) $job['job_attempts']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
	}

	public function test_process_does_not_overwrite_job_after_losing_lease()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(3));
		$locked_until = time() + 600;
		$job_updated = time() - 100;
		$db = $this->db;
		$jobs_table = $this->jobs_table;
		$this->handler->send_callback = function (array $job) use ($db, $jobs_table, $locked_until, $job_updated) {
			$sql = 'UPDATE ' . $jobs_table . '
				SET ' . $db->sql_build_array('UPDATE', [
					'job_worker'		=> 'other-worker',
					'job_locked_until'	=> $locked_until,
					'job_sent'			=> 4,
					'job_attempts'		=> 2,
					'job_last_error'	=> 'other owner error',
					'job_updated'		=> $job_updated,
				]) . '
				WHERE job_id = ' . (int) $job['job_id'];
			$db->sql_query($sql);
		};

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Lease lost for job #' . $job_id . '.']
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame('other-worker', $job['job_worker']);
		$this->assertSame($locked_until, (int) $job['job_locked_until']);
		$this->assertSame(4, (int) $job['job_sent']);
		$this->assertSame(2, (int) $job['job_attempts']);
		$this->assertSame('other owner error', $job['job_last_error']);
		$this->assertSame($job_updated, (int) $job['job_updated']);
		$this->assertSame(1, $this->count_job_rows($job_id));
	}

	public function test_process_does_not_overwrite_failure_after_losing_lease()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$locked_until = time() + 600;
		$db = $this->db;
		$jobs_table = $this->jobs_table;
		$this->handler->send_callback = function (array $job) use ($db, $jobs_table, $locked_until) {
			$sql = 'UPDATE ' . $jobs_table . '
				SET ' . $db->sql_build_array('UPDATE', [
					'job_worker'		=> 'other-worker',
					'job_locked_until'	=> $locked_until,
					'job_attempts'		=> 3,
					'job_last_error'	=> 'other failure',
				]) . '
				WHERE job_id = ' . (int) $job['job_id'];
			$db->sql_query($sql);
		};
		$this->handler->throw = true;

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Lease lost for job #' . $job_id . '.']
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame('other-worker', $job['job_worker']);
		$this->assertSame($locked_until, (int) $job['job_locked_until']);
		$this->assertSame(3, (int) $job['job_attempts']);
		$this->assertSame('other failure', $job['job_last_error']);
		$this->assertSame(1, $this->count_job_rows($job_id));
	}

	public function test_process_removes_partially_processed_recipients_on_failure()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(3));
		$recipient_ids = $this->get_recipient_ids($job_id);
		$this->handler->fail_after = 1;

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job #' . $job_id . ' (test.job): Handler partial failure.']
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(1, (int) $job['job_attempts']);
		$this->assertSame(1, (int) $job['job_sent']);
		$this->assertSame('Handler partial failure.', $job['job_last_error']);
		$this->assertSame([$recipient_ids[1], $recipient_ids[2]], $this->get_recipient_ids($job_id));

		// The next attempt only processes the recipients that were not sent yet.
		$this->handler->fail_after = null;
		$this->set_job_available_at($job_id, 0);
		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame(3, $this->handler->sent_count);
		$this->assertSame(0, $this->count_rows($this->jobs_table));
	}

	public function test_disabled_handler_does_not_queue()
	{
		$this->config['test_enabled'] = 0;

		$this->assertSame(0, $this->job_queue->enqueue('test.job', [], $this->get_recipients(1)));
		$this->assertEquals(0, $this->count_rows($this->jobs_table));
		$this->assertEquals(0, $this->count_rows($this->recipients_table));
	}

	public function test_enqueue_does_not_create_handler()
	{
		$container = $this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class);
		$container->method('get')
			->willThrowException(new \RuntimeException('Job handlers must not be created on enqueue.'));

		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());

		$job_queue = new queue(
			$this->config,
			$this->db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);

		$this->assertGreaterThan(0, $job_queue->enqueue('test.job', [], $this->get_recipients(1)));
	}

	public function test_enqueue_unknown_job_type()
	{
		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Unknown job type unknown.job.']
			);

		$this->assertSame(0, $this->job_queue->enqueue('unknown.job', [], $this->get_recipients(1)));
		$this->assertEquals(0, $this->count_rows($this->jobs_table));
		$this->assertEquals(0, $this->count_rows($this->recipients_table));
	}

	public function test_enqueue_disabled_handler_logs_reason()
	{
		$this->config['test_enabled'] = 0;

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job type test.job is disabled.']
			);

		$this->assertSame(0, $this->job_queue->enqueue('test.job', [], $this->get_recipients(1)));
	}

	public function test_process_fails_job_with_unknown_type()
	{
		$sql = 'INSERT INTO ' . $this->jobs_table . ' ' . $this->db->sql_build_array('INSERT', [
			'job_type'			=> 'unknown.job',
			'job_method'		=> 'test',
			'job_created'		=> time(),
			'job_updated'		=> time(),
			'job_data'			=> '',
			'job_chunk_size'	=> 1,
			'job_package_size'	=> 1,
			'job_total'			=> 1,
			'job_sent'			=> 0,
			'job_priority'		=> handler_interface::PRIORITY_NORMAL,
			'job_status'		=> queue::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> 0,
			'job_last_error'	=> '',
		]);
		$this->db->sql_query($sql);
		$job_id = (int) $this->db->sql_nextid();

		$this->assertSame(0, $this->job_queue->process());
		$this->assertEquals(queue::JOB_STATUS_FAILED, $this->get_job_status($job_id));
	}

	public function test_process_fails_job_with_invalid_data()
	{
		$sql = 'INSERT INTO ' . $this->jobs_table . ' ' . $this->db->sql_build_array('INSERT', [
			'job_type'			=> 'test.job',
			'job_method'		=> 'test',
			'job_created'		=> time(),
			'job_updated'		=> time(),
			'job_data'			=> 'not serialized data',
			'job_chunk_size'	=> 1,
			'job_package_size'	=> 1,
			'job_total'			=> 1,
			'job_sent'			=> 0,
			'job_priority'		=> handler_interface::PRIORITY_NORMAL,
			'job_status'		=> queue::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> 0,
			'job_last_error'	=> '',
		]);
		$this->db->sql_query($sql);
		$job_id = (int) $this->db->sql_nextid();

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job #' . $job_id . ' (test.job): Invalid job data for job type test.job.']
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_FAILED, (int) $job['job_status']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame('Invalid job data for job type test.job.', $job['job_last_error']);
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_process_permanently_fails_job_on_permanent_handler_exception()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->handler->permanent_failure = 'Email notification template is missing.';

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job #' . $job_id . ' (test.job): Email notification template is missing.']
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_FAILED, (int) $job['job_status']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame('Email notification template is missing.', $job['job_last_error']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_process_fails_orphaned_job_with_unknown_method()
	{
		$sql = 'INSERT INTO ' . $this->jobs_table . ' ' . $this->db->sql_build_array('INSERT', [
			'job_type'			=> 'test.job',
			'job_method'		=> 'removed.method',
			'job_created'		=> time(),
			'job_updated'		=> time(),
			'job_data'			=> serialize([]),
			'job_chunk_size'	=> 1,
			'job_package_size'	=> 1,
			'job_total'			=> 1,
			'job_sent'			=> 0,
			'job_priority'		=> handler_interface::PRIORITY_NORMAL,
			'job_status'		=> queue::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> 0,
			'job_last_error'	=> '',
			'job_aged_at'		=> time(),
			'job_worker'		=> 'old-worker',
			'job_locked_until'	=> time() + 600,
		]);
		$this->db->sql_query($sql);
		$job_id = (int) $this->db->sql_nextid();
		$this->config['messenger_jobs_pending'] = 1;

		$error = 'No handler registered for job method removed.method for job type test.job';
		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job #' . $job_id . ' (test.job): ' . $error]
			);

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_FAILED, (int) $job['job_status']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame($error, $job['job_last_error']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_process_keeps_disabled_job_pending_and_releases_lock()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->config['test_enabled'] = 0;

		$this->assertSame(0, $this->job_queue->process());

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame(1, count($this->get_recipient_ids($job_id)));
		$this->assertSame(1, (int) $this->config['messenger_jobs_pending']);
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_has_failed_jobs()
	{
		$this->assertFalse($this->job_queue->has_failed_jobs());

		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->assertFalse($this->job_queue->has_failed_jobs());

		$this->mark_job($job_id, queue::JOB_STATUS_FAILED);

		$this->assertTrue($this->job_queue->has_failed_jobs());
	}

	public function test_has_failed_jobs_due_cleanup_respects_retention()
	{
		$this->assertFalse($this->job_queue->has_failed_jobs_due_cleanup());

		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->mark_job($job_id, queue::JOB_STATUS_FAILED);
		$this->assertFalse($this->job_queue->has_failed_jobs_due_cleanup());

		$this->mark_job($job_id, queue::JOB_STATUS_FAILED, time() - queue::FAILED_JOB_RETENTION - 1);
		$this->assertTrue($this->job_queue->has_failed_jobs_due_cleanup());

		$this->assertSame(1, $this->job_queue->cleanup());
		$this->assertFalse($this->job_queue->has_failed_jobs_due_cleanup());
	}

	public function test_cleanup_removes_only_expired_failed_jobs()
	{
		$expired_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$recent_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$pending_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));

		$this->mark_job($expired_job, queue::JOB_STATUS_FAILED, time() - queue::FAILED_JOB_RETENTION - 1);
		$this->mark_job($recent_job, queue::JOB_STATUS_FAILED);

		$this->assertSame(1, $this->job_queue->cleanup());
		$this->assertEquals(2, $this->count_rows($this->jobs_table));
		$this->assertEquals(2, $this->count_rows($this->recipients_table));
		$this->assertEquals(0, $this->count_job_rows($expired_job));

		$this->assertSame(0, $this->job_queue->cleanup());
		$this->assertEquals(1, $this->count_job_rows($pending_job));
	}

	public function test_retry_failed_job()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->mark_job($job_id, queue::JOB_STATUS_FAILED);
		$this->config['messenger_jobs_pending'] = 0;

		$this->assertTrue($this->job_queue->retry($job_id));
		$this->assertEquals(queue::JOB_STATUS_PENDING, $this->get_job_status($job_id));
		$this->assertEquals(0, $this->get_job_attempts($job_id));
		$this->assertEquals(1, $this->config['messenger_jobs_pending']);

		// A job which is not failed cannot be retried.
		$this->assertFalse($this->job_queue->retry($job_id));
		$this->assertFalse($this->job_queue->retry(0));
	}

	public function test_process_job_processes_only_selected_job_batch()
	{
		$selected_job = $this->job_queue->enqueue('test.job', ['name' => 'selected'], $this->get_recipients(3));
		$other_job = $this->job_queue->enqueue('test.job', ['name' => 'other'], $this->get_recipients(1));
		$this->config['messenger_jobs_pending'] = 0;

		$this->assertTrue($this->job_queue->process_job($selected_job));
		$this->assertSame('selected', $this->handler->jobs[0]['data']['name']);
		$this->assertSame(2, $this->handler->sent_count);
		$this->assertSame(1, $this->count_job_rows($other_job));
		$this->assertSame(1, count($this->get_recipient_ids($other_job)));

		$job = $this->get_job($selected_job);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(2, (int) $job['job_sent']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame(1, count($this->get_recipient_ids($selected_job)));
		$this->assertSame(1, $this->config['messenger_jobs_pending']);

		// The next batch finishes the selected job without touching the other one.
		$this->assertTrue($this->job_queue->process_job($selected_job));
		$this->assertSame(0, $this->count_job_rows($selected_job));
		$this->assertSame(3, $this->handler->sent_count);
		$this->assertSame(1, $this->count_job_rows($other_job));
		$this->assertSame(1, $this->config['messenger_jobs_pending']);

		$this->assertTrue($this->job_queue->process_job($other_job));
		$this->assertSame(0, $this->count_rows($this->jobs_table));
		$this->assertSame(0, $this->count_rows($this->recipients_table));
		$this->assertSame(0, $this->config['messenger_jobs_pending']);
	}

	public function test_process_job_rejects_unavailable_and_failed_jobs()
	{
		$failed_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->mark_job($failed_job, queue::JOB_STATUS_FAILED);

		$future_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->set_job_available_at($future_job, time() + 600);

		$locked_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->set_job_lock($locked_job, 'other-worker', time() + 600);

		$this->assertFalse($this->job_queue->process_job($failed_job));
		$this->assertFalse($this->job_queue->process_job($future_job));
		$this->assertFalse($this->job_queue->process_job($locked_job));
		$this->assertFalse($this->job_queue->process_job(0));
		$this->assertSame(0, $this->handler->sent_count);

		// An expired lease can be reclaimed.
		$this->set_job_lock($locked_job, 'other-worker', time() - 1);
		$this->assertTrue($this->job_queue->process_job($locked_job));
		$this->assertSame(1, $this->handler->sent_count);
		$this->assertSame(0, $this->count_job_rows($locked_job));
	}

	public function test_process_job_failure_follows_retry_rules()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(3));
		$recipient_ids = $this->get_recipient_ids($job_id);
		$this->handler->fail_after = 1;

		$this->log->expects($this->once())
			->method('add')
			->with(
				'critical',
				ANONYMOUS,
				'',
				'LOG_ERROR_EMAIL',
				false,
				['Job #' . $job_id . ' (test.job): Handler partial failure.']
			);

		$this->assertFalse($this->job_queue->process_job($job_id));

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(1, (int) $job['job_attempts']);
		$this->assertSame(1, (int) $job['job_sent']);
		$this->assertSame('Handler partial failure.', $job['job_last_error']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame([$recipient_ids[1], $recipient_ids[2]], $this->get_recipient_ids($job_id));
		$this->assertSame(1, $this->config['messenger_jobs_pending']);
	}

	public function test_process_job_releases_lock_for_disabled_handler()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->config['test_enabled'] = 0;

		$this->assertFalse($this->job_queue->process_job($job_id));

		$job = $this->get_job($job_id);
		$this->assertSame(queue::JOB_STATUS_PENDING, (int) $job['job_status']);
		$this->assertSame(0, (int) $job['job_attempts']);
		$this->assertSame('', $job['job_worker']);
		$this->assertSame(0, (int) $job['job_locked_until']);
		$this->assertSame(1, count($this->get_recipient_ids($job_id)));
		$this->assertSame(0, $this->handler->sent_count);
	}

	public function test_count_and_get_jobs_by_status()
	{
		$normal_job = $this->job_queue->enqueue('test.job', ['name' => 'normal'], $this->get_recipients(1), handler_interface::PRIORITY_NORMAL);
		$high_job = $this->job_queue->enqueue('test.job', ['name' => 'high'], $this->get_recipients(1), handler_interface::PRIORITY_HIGH);
		$failed_job = $this->job_queue->enqueue('test.job', ['name' => 'failed'], $this->get_recipients(1));
		$this->mark_job($failed_job, queue::JOB_STATUS_FAILED);

		$this->assertSame(2, $this->job_queue->count_jobs(queue::JOB_STATUS_PENDING));
		$this->assertSame(1, $this->job_queue->count_jobs(queue::JOB_STATUS_FAILED));

		$pending_jobs = $this->job_queue->get_jobs(queue::JOB_STATUS_PENDING);
		$this->assertSame([$high_job, $normal_job], array_map('intval', array_column($pending_jobs, 'job_id')));

		$failed_jobs = $this->job_queue->get_jobs(queue::JOB_STATUS_FAILED);
		$this->assertSame([$failed_job], array_map('intval', array_column($failed_jobs, 'job_id')));

		// Limit and offset
		$jobs = $this->job_queue->get_jobs(queue::JOB_STATUS_PENDING, 1, 1);
		$this->assertSame([$normal_job], array_map('intval', array_column($jobs, 'job_id')));

		$this->assertSame($normal_job, (int) $this->job_queue->get_job($normal_job)['job_id']);
		$this->assertFalse($this->job_queue->get_job(0));
	}

	public function test_delete_removes_job_and_recipients()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(2));
		$other_job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));

		$this->assertTrue($this->job_queue->delete($job_id));
		$this->assertSame(0, $this->count_job_rows($job_id));
		$this->assertSame(1, $this->count_rows($this->jobs_table));
		$this->assertSame(1, $this->count_rows($this->recipients_table));

		// Deleting a job that does not exist is not an error, but returns false.
		$this->assertFalse($this->job_queue->delete($job_id));
		$this->assertSame(1, $this->count_job_rows($other_job_id));

		// Deleting the last pending job clears the pending flag for the cron task.
		$this->assertTrue($this->job_queue->delete($other_job_id));
		$this->assertSame(0, $this->config['messenger_jobs_pending']);
	}

	public function test_delete_failed_job_keeps_pending_flag()
	{
		$pending_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$failed_job = $this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->mark_job($failed_job, queue::JOB_STATUS_FAILED);

		$this->assertTrue($this->job_queue->delete($failed_job));
		$this->assertSame(1, $this->config['messenger_jobs_pending']);
		$this->assertSame(1, $this->count_job_rows($pending_job));
	}

	public function test_process_restores_pending_flag_when_pending_jobs_remain()
	{
		$job_id = $this->job_queue->enqueue('test.job', [], $this->get_recipients(3));
		$this->config['messenger_jobs_pending'] = 0;

		$this->assertSame(1, $this->job_queue->process());
		$this->assertSame(1, $this->config['messenger_jobs_pending']);
		$this->assertSame(1, $this->count_job_rows($job_id));
	}

	public function test_retry_does_nothing_when_job_status_changes_before_update()
	{
		$queries = [];
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')
			->willReturnCallback(function ($query = '', $cache_ttl = 0) use (&$queries) {
				$queries[] = $query;
				return 'result';
			});
		$db->method('sql_fetchrow')
			->willReturn(['job_id' => 42, 'job_status' => queue::JOB_STATUS_FAILED]);
		$db->method('sql_build_array')
			->willReturn('job_status = ' . queue::JOB_STATUS_PENDING);
		$db->method('sql_affectedrows')
			->willReturn(0);

		$job_queue = $this->create_job_queue_with_db($db);
		$this->config['messenger_jobs_pending'] = 0;

		$this->assertFalse($job_queue->retry(42));
		$this->assertStringContainsString('AND job_status = ' . queue::JOB_STATUS_FAILED, $queries[1]);
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
	}

	public function test_delete_does_nothing_when_job_status_changes_before_delete()
	{
		$queries = [];
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_query')
			->willReturnCallback(function ($query = '', $cache_ttl = 0) use (&$queries) {
				$queries[] = $query;
				return 'result';
			});
		$db->method('sql_fetchrow')
			->willReturn(['job_id' => 42, 'job_status' => queue::JOB_STATUS_PENDING]);
		$db->method('sql_affectedrows')
			->willReturn(0);

		$job_queue = $this->create_job_queue_with_db($db);

		$this->assertFalse($job_queue->delete(42));
		$this->assertCount(2, $queries);
		$this->assertStringContainsString('DELETE FROM ' . $this->jobs_table, $queries[1]);
		$this->assertStringContainsString('AND job_status = ' . queue::JOB_STATUS_PENDING, $queries[1]);
	}

	public function test_cron_task_runs_pending_job_without_pending_flag()
	{
		$this->job_queue->enqueue('test.job', [], $this->get_recipients(1));
		$this->config['messenger_jobs_pending'] = 0;

		$task = new messenger_jobs($this->config, $this->job_queue);
		$this->assertTrue($task->is_runnable());

		$task->run();

		$this->assertSame(0, $this->count_rows($this->jobs_table));
		$this->assertSame(0, (int) $this->config['messenger_jobs_pending']);
	}

	protected function create_job_queue_with_db(\phpbb\db\driver\driver_interface $db): queue
	{
		$container = new phpbb_mock_container_builder();
		$container->set('test.handler', $this->handler);
		$handler_collection = new handler_collection($container, $this->config);
		$handler_collection->add('test.handler', $this->get_handler_attributes());

		return new queue(
			$this->config,
			$db,
			$handler_collection,
			$this->jobs_table,
			$this->recipients_table,
			$this->createMock(\phpbb\log\log_interface::class)
		);
	}

	protected function mark_job(int $job_id, int $status, int|null $updated = null): void
	{
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_status'	=> $status,
				'job_updated'	=> $updated ?? time(),
				'job_attempts'	=> $status === queue::JOB_STATUS_FAILED ? queue::MAX_ATTEMPTS : 0,
			]) . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);
	}

	protected function get_recipient_ids(int $job_id): array
	{
		$sql = 'SELECT recipient_id
			FROM ' . $this->recipients_table . '
			WHERE job_id = ' . $job_id . '
			ORDER BY lang ASC, recipient_id ASC';
		$result = $this->db->sql_query($sql);
		$recipient_ids = array_map('intval', array_column($this->db->sql_fetchrowset($result), 'recipient_id'));
		$this->db->sql_freeresult($result);

		return $recipient_ids;
	}

	protected function get_job(int $job_id): array
	{
		$sql = 'SELECT *
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $job ?: [];
	}

	protected function get_job_status(int $job_id): int
	{
		return (int) ($this->get_job($job_id)['job_status'] ?? 0);
	}

	protected function get_job_priority(int $job_id): int
	{
		return (int) ($this->get_job($job_id)['job_priority'] ?? 0);
	}

	protected function set_job_lock(int $job_id, string $worker, int $locked_until): void
	{
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_worker'		=> $worker,
				'job_locked_until'	=> $locked_until,
			]) . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);
	}

	protected function set_job_available_at(int $job_id, int $available_at): void
	{
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_available_at'	=> $available_at,
			]) . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);
	}

	protected function get_job_attempts(int $job_id): int
	{
		$sql = 'SELECT job_attempts
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$attempts = (int) $this->db->sql_fetchfield('job_attempts');
		$this->db->sql_freeresult($result);

		return $attempts;
	}

	protected function count_job_rows(int $job_id): int
	{
		$sql = 'SELECT COUNT(*) AS num_rows
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$num_rows = (int) $this->db->sql_fetchfield('num_rows');
		$this->db->sql_freeresult($result);

		return $num_rows;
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
	public $jobs = [];
	public $sent_count = 0;
	public $throw = false;
	public $fail_after = null;
	public $permanent_failure = null;
	public $send_callback = null;

	public function send(array $job, array $recipients): array
	{
		if ($this->send_callback !== null)
		{
			($this->send_callback)($job, $recipients);
		}

		if ($this->permanent_failure !== null)
		{
			throw new handler_exception($this->permanent_failure, [], null, true);
		}

		if ($this->throw)
		{
			throw new \RuntimeException('Handler failure.');
		}

		$recipient_ids = array_map('intval', array_column($recipients, 'recipient_id'));

		if ($this->fail_after !== null)
		{
			$processed = array_slice($recipient_ids, 0, $this->fail_after);
			$this->sent_count += count($processed);

			throw new handler_exception('Handler partial failure.', $processed);
		}

		$this->jobs[] = $job;
		$this->sent_count += count($recipients);

		return $recipient_ids;
	}
}
