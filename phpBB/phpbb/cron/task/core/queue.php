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

use phpbb\messenger\job\queue as job_queue;

/**
* Legacy queue cron task wrapper.
*
* The messenger job queue is processed by cron.task.core.messenger_jobs, so
* this task never reports itself as runnable or due to avoid running the queue
* twice. run() only delegates to the job queue for compatibility with manual
* calls.
*
* @deprecated 4.0.0-a1 Use cron.task.core.messenger_jobs instead.
*/
class queue extends \phpbb\cron\task\base
{
	/** var job_queue */
	protected $job_queue;

	/**
	 * Constructor.
	 *
	 * @param job_queue $job_queue The messenger job queue
	 */
	public function __construct(job_queue $job_queue)
	{
		$this->job_queue = $job_queue;
	}

	/**
	* Runs this cron task.
	*
	* @return void
	*/
	public function run()
	{
		$this->job_queue->process();
	}

	/**
	* Returns whether this cron task can run, given current board configuration.
	*
	* @return bool
	*/
	public function is_runnable()
	{
		return false;
	}

	/**
	* Returns whether this cron task should run now.
	*
	* @return bool
	*/
	public function should_run()
	{
		return false;
	}
}
