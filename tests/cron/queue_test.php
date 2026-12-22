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

use phpbb\cron\task\core\queue as legacy_queue_task;
use phpbb\messenger\job\queue as job_queue;

class phpbb_cron_queue_test extends phpbb_test_case
{
	/** @var job_queue|\PHPUnit\Framework\MockObject\MockObject */
	protected $job_queue;

	/** @var legacy_queue_task */
	protected $task;

	protected function setUp(): void
	{
		$this->job_queue = $this->createMock(job_queue::class);
		$this->task = new legacy_queue_task($this->job_queue);
	}

	public function test_run_processes_job_queue()
	{
		$this->job_queue->expects($this->once())
			->method('process');

		$this->task->run();
	}

	public function test_task_is_never_scheduled()
	{
		$this->assertFalse($this->task->is_runnable());
		$this->assertFalse($this->task->should_run());
	}
}
