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

namespace phpbb\cron\task\core;

use phpbb\config\config;
use phpbb\messenger\job\queue;

/**
 * Messenger job queue cron task.
 */
class messenger_jobs extends \phpbb\cron\task\base
{
	/** @var config */
	protected $config;

	/** @var queue */
	protected $job_queue;

	/**
	 * Constructor.
	 *
	 * @param config $config
	 * @param queue $job_queue
	 */
	public function __construct(config $config, queue $job_queue)
	{
		$this->config = $config;
		$this->job_queue = $job_queue;
	}

	/**
	 * {@inheritdoc}
	 */
	public function run()
	{
		$this->job_queue->process();
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_runnable()
	{
		return (bool) $this->config['messenger_jobs_pending']
			|| $this->job_queue->has_pending_jobs()
			|| $this->job_queue->has_failed_jobs_due_cleanup();
	}

	/**
	 * {@inheritdoc}
	 */
	public function should_run()
	{
		return $this->config['last_messenger_job_run'] < time() - $this->config['queue_interval'];
	}
}
