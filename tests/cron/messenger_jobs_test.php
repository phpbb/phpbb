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
use phpbb\messenger\job\queue;

class phpbb_cron_messenger_jobs_test extends phpbb_test_case
{
	protected $config;
	protected $job_queue;
	protected $task;

	protected function setUp(): void
	{
		$this->config = new config([
			'last_messenger_job_run'	=> time(),
			'messenger_jobs_pending'	=> 0,
			'queue_interval'			=> 60,
		]);

		$this->job_queue = $this->createMock(queue::class);
		$this->task = new messenger_jobs($this->config, $this->job_queue);
	}

	public function test_is_runnable()
	{
		$this->job_queue->method('has_pending_jobs')
			->willReturn(false);
		$this->job_queue->method('has_failed_jobs_due_cleanup')
			->willReturn(false);

		$this->assertFalse($this->task->is_runnable());

		$this->config['messenger_jobs_pending'] = 1;

		$this->assertTrue($this->task->is_runnable());
	}

	public function test_is_runnable_with_pending_jobs_when_flag_is_missing()
	{
		$this->job_queue->method('has_pending_jobs')
			->willReturn(true);
		$this->job_queue->method('has_failed_jobs_due_cleanup')
			->willReturn(false);

		$this->assertTrue($this->task->is_runnable());
	}

	public function test_is_runnable_with_failed_jobs_due_cleanup()
	{
		$this->job_queue->method('has_pending_jobs')
			->willReturn(false);
		$this->job_queue->method('has_failed_jobs_due_cleanup')
			->willReturn(true);

		$this->assertTrue($this->task->is_runnable());
	}

	public function test_is_not_runnable_with_failed_jobs_not_due_cleanup()
	{
		$this->job_queue->method('has_pending_jobs')
			->willReturn(false);
		$this->job_queue->method('has_failed_jobs_due_cleanup')
			->willReturn(false);

		$this->assertFalse($this->task->is_runnable());
	}

	public function test_should_run()
	{
		$this->assertFalse($this->task->should_run());

		$this->config['last_messenger_job_run'] = time() - 61;

		$this->assertTrue($this->task->should_run());
	}

	public function test_run_processes_queue()
	{
		$this->job_queue->expects($this->once())
			->method('process');

		$this->task->run();
	}
}
