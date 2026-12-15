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

namespace phpbb\messenger\job;

use phpbb\config\config;
use phpbb\db\driver\driver_interface;
use phpbb\log\log_interface;

/**
 * Database backed queue for messenger jobs.
 *
 * A job is a unit of work with a shared payload and a list of recipients.
 * The queue is provider agnostic; sending is delegated to job handlers.
 */
class queue
{
	/** @var int */
	public const JOB_STATUS_PENDING = 0;

	/** @var int */
	public const JOB_STATUS_FAILED = 1;

	/** @var int */
	public const MAX_ATTEMPTS = 5;

	/** @var int Failed jobs are removed after this many seconds */
	public const FAILED_JOB_RETENTION = 604800;

	/** @var int Maximum number of failed jobs removed per cleanup run */
	public const CLEANUP_LIMIT = 1000;

	/** @var int Priority aging interval in seconds */
	public const PRIORITY_AGING_INTERVAL = 300;

	/** @var int Priority change per aging interval */
	public const PRIORITY_AGING_STEP = 5;

	/** @var int Lowest priority value reached by aging */
	public const PRIORITY_MIN = 0;

	/** @var int Job lease time in seconds for parallel workers */
	public const JOB_LEASE_TIME = 3600;

	/** @var int Maximum number of jobs processed per messenger method in one process() call */
	public const MAX_JOBS_PER_METHOD = 50;

	/**
	 * @var array<int,int> Maximum number of jobs of a priority processed per
	 *                    process() call. Priorities not listed are unlimited.
	 *
	 *                    The quota is keyed by the numeric priority value, so a
	 *                    normal priority job that has aged down to exactly
	 *                    PRIORITY_HIGH also counts towards the high priority
	 *                    quota for that run.
	 */
	public const PRIORITY_QUOTAS = [
		handler_interface::PRIORITY_HIGH => 1,
	];

	/** @var config */
	protected $config;

	/** @var driver_interface */
	protected $db;

	/** @var handler_collection */
	protected $handler_collection;

	/** @var handler_interface[] Resolved handlers indexed by job type */
	protected $handlers = [];

	/** @var string */
	protected $jobs_table;

	/** @var string */
	protected $recipients_table;

	/** @var log_interface|null */
	protected $log;

	/** @var string Identifier of the current queue worker */
	protected $worker_id = '';

	/**
	 * Constructor.
	 *
	 * @param config $config
	 * @param driver_interface $db
	 * @param handler_collection $handler_collection
	 * @param string $jobs_table
	 * @param string $recipients_table
	 * @param log_interface|null $log
	 */
	public function __construct(
		config $config,
		driver_interface $db,
		handler_collection $handler_collection,
		string $jobs_table,
		string $recipients_table,
		log_interface|null $log = null
	)
	{
		$this->config = $config;
		$this->db = $db;
		$this->handler_collection = $handler_collection;
		$this->jobs_table = $jobs_table;
		$this->recipients_table = $recipients_table;
		$this->log = $log;
	}

	/**
	 * Add a job to the queue.
	 *
	 * @param string $job_type Handler job type
	 * @param array $job_data Job payload
	 * @param array $recipients Recipient rows. Each row may contain user_id,
	 *                          address, name, lang and data.
	 * @param int|null $priority Job priority, defaults to the job type priority
	 * @return int Job ID, or 0 if the job type is not able to queue messages
	 */
	public function enqueue(string $job_type, array $job_data, array $recipients, int|null $priority = null): int
	{
		$metadata = $this->handler_collection->get_metadata($job_type);

		if ($metadata === null)
		{
			$this->log_error('Unknown job type ' . $job_type . '.');
			return 0;
		}

		if (!$metadata->is_enabled())
		{
			$this->log_error('Job type ' . $job_type . ' is disabled.');
			return 0;
		}

		if ($metadata->get_package_size() <= 0)
		{
			$this->log_error('Job type ' . $job_type . ' has no package size.');
			return 0;
		}

		if (!count($recipients))
		{
			$this->log_error('Job type ' . $job_type . ' has no recipients.');
			return 0;
		}

		$now = time();
		$job_row = [
			'job_type'			=> $metadata->get_type(),
			'job_method'		=> $metadata->get_method(),
			'job_created'		=> $now,
			'job_updated'		=> $now,
			'job_data'			=> serialize($job_data),
			'job_chunk_size'	=> $metadata->get_chunk_size(),
			'job_package_size'	=> $metadata->get_package_size(),
			'job_total'			=> count($recipients),
			'job_sent'			=> 0,
			'job_priority'		=> $priority ?? $metadata->get_priority(),
			'job_status'		=> self::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> $now,
			'job_last_error'	=> '',
			'job_aged_at'		=> $now,
			'job_worker'		=> '',
			'job_locked_until'	=> 0,
		];

		$this->db->sql_transaction('begin');

		try
		{
			$this->db->sql_query('INSERT INTO ' . $this->jobs_table . ' ' . $this->db->sql_build_array('INSERT', $job_row));
			$job_id = (int) $this->db->sql_nextid();

			$recipient_rows = [];
			foreach ($recipients as $recipient)
			{
				$recipient_rows[] = [
					'job_id'			=> $job_id,
					'user_id'			=> (int) ($recipient['user_id'] ?? 0),
					'address'			=> (string) ($recipient['address'] ?? ''),
					'name'				=> (string) ($recipient['name'] ?? ''),
					'lang'				=> (string) ($recipient['lang'] ?? ''),
					'recipient_data'	=> isset($recipient['data']) ? serialize($recipient['data']) : '',
				];
			}

			foreach (array_chunk($recipient_rows, 500) as $chunk)
			{
				$this->db->sql_multi_insert($this->recipients_table, $chunk);
			}

			$this->db->sql_transaction('commit');
		}
		catch (\Throwable $e)
		{
			$this->db->sql_transaction('rollback');
			throw $e;
		}

		$this->update_pending_flag();

		return $job_id;
	}

	/**
	 * Send a job immediately through its handler without storing it in the queue.
	 *
	 * This is used for immediate email delivery when queuing is disabled. The
	 * handler receives the same job structure as a queued job, but all
	 * recipients are processed in one call.
	 *
	 * @param string $job_type Handler job type
	 * @param array $job_data Job payload
	 * @param array $recipients Recipient rows
	 * @param int|null $priority Job priority, defaults to the job type priority
	 * @return bool Whether the job was handled and all recipients were processed
	 */
	public function dispatch(string $job_type, array $job_data, array $recipients, int|null $priority = null): bool
	{
		$metadata = $this->handler_collection->get_metadata($job_type);

		if ($metadata === null)
		{
			$this->log_error('Unknown job type ' . $job_type . '.');
			return false;
		}

		if (!$metadata->is_enabled())
		{
			$this->log_error('Job type ' . $job_type . ' is disabled.');
			return false;
		}

		if (!count($recipients))
		{
			$this->log_error('Job type ' . $job_type . ' has no recipients.');
			return false;
		}

		$handler = $this->get_handler($job_type);

		if ($handler === null)
		{
			$this->log_error('Invalid handler for job type ' . $job_type);
			return false;
		}

		$now = time();
		$job = [
			'job_id'			=> 0,
			'job_type'			=> $metadata->get_type(),
			'job_method'		=> $metadata->get_method(),
			'job_created'		=> $now,
			'job_updated'		=> $now,
			'job_data'			=> serialize($job_data),
			'job_chunk_size'	=> $metadata->get_chunk_size(),
			'job_package_size'	=> count($recipients),
			'job_total'			=> count($recipients),
			'job_sent'			=> 0,
			'job_priority'		=> $priority ?? $metadata->get_priority(),
			'job_status'		=> self::JOB_STATUS_PENDING,
			'job_attempts'		=> 0,
			'job_available_at'	=> $now,
			'job_last_error'	=> '',
			'job_aged_at'		=> $now,
			'job_worker'		=> '',
			'job_locked_until'	=> 0,
			'job_immediate'		=> true,
			'data'				=> $job_data,
		];

		$recipient_rows = [];
		foreach (array_values($recipients) as $index => $recipient)
		{
			$recipient_rows[] = [
				'recipient_id'		=> $index + 1,
				'job_id'			=> 0,
				'user_id'			=> (int) ($recipient['user_id'] ?? 0),
				'address'			=> (string) ($recipient['address'] ?? ''),
				'name'				=> (string) ($recipient['name'] ?? ''),
				'lang'				=> (string) ($recipient['lang'] ?? ''),
				'recipient_data'	=> isset($recipient['data']) ? serialize($recipient['data']) : '',
			];
		}

		try
		{
			$consumed = $handler->send($job, $recipient_rows);
		}
		catch (\Throwable $e)
		{
			$this->log_error($e->getMessage());
			return false;
		}

		$consumed = array_values(array_unique(array_map('intval', $consumed)));
		$expected = array_map('intval', array_column($recipient_rows, 'recipient_id'));
		sort($consumed);
		sort($expected);

		return $consumed === $expected;
	}

	/**
	 * Process one batch of jobs.
	 *
	 * Each messenger method is processed independently. Small jobs are
	 * processed until the per-method limit or priority quota is reached, and
	 * processing of a method stops after a partially processed job. This keeps
	 * email and other providers progressing independently while bounding the
	 * work done in a single cron run.
	 *
	 * @return int Number of jobs that were processed
	 */
	public function process(): int
	{
		$this->cleanup();
		$this->age_jobs();
		$this->fail_orphaned_jobs();

		$this->worker_id = bin2hex(random_bytes(16));
		$processed = 0;
		$priority_counts = [];
		$methods = $this->handler_collection->get_methods();

		foreach ($methods as $method)
		{
			$processed += $this->process_method($method, $priority_counts);
		}

		$this->config->set('last_messenger_job_run', time(), false);
		$this->update_pending_flag();

		return $processed;
	}

	/**
	 * Process one batch of a single job.
	 *
	 * The job is claimed with the same lease rules as the cron batch and is
	 * processed by its handler. If the job cannot be claimed, is not pending
	 * or is not available yet, false is returned.
	 *
	 * @param int $job_id Job ID
	 * @return bool Whether the job batch was processed successfully
	 */
	public function process_job(int $job_id): bool
	{
		$sql = 'SELECT *
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$job || (int) $job['job_status'] !== self::JOB_STATUS_PENDING || !$this->claim_job($job_id))
		{
			return false;
		}

		$job = $this->get_job($job_id);
		if ($job === false || (int) $job['job_status'] !== self::JOB_STATUS_PENDING)
		{
			$this->update_pending_flag();
			return false;
		}

		$processed = $this->process_claimed_job($job);
		$this->update_pending_flag();

		return $processed > 0;
	}

	/**
	 * Whether there are pending jobs.
	 *
	 * @return bool
	 */
	public function has_pending_jobs(): bool
	{
		$sql = 'SELECT job_id
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_PENDING;
		$result = $this->db->sql_query_limit($sql, 1);
		$pending = (bool) $this->db->sql_fetchfield('job_id');
		$this->db->sql_freeresult($result);

		return $pending;
	}

	/**
	 * Whether there are failed jobs.
	 *
	 * @return bool
	 */
	public function has_failed_jobs(): bool
	{
		$sql = 'SELECT job_id
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_FAILED;
		$result = $this->db->sql_query_limit($sql, 1);
		$failed = (bool) $this->db->sql_fetchfield('job_id');
		$this->db->sql_freeresult($result);

		return $failed;
	}

	/**
	 * Whether there are failed jobs due for cleanup.
	 *
	 * @param int $retention Retention period in seconds
	 * @return bool
	 */
	public function has_failed_jobs_due_cleanup(int $retention = self::FAILED_JOB_RETENTION): bool
	{
		$sql = 'SELECT job_id
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_FAILED . '
				AND job_updated < ' . (time() - $retention);
		$result = $this->db->sql_query_limit($sql, 1);
		$due = (bool) $this->db->sql_fetchfield('job_id');
		$this->db->sql_freeresult($result);

		return $due;
	}

	/**
	 * Get jobs with the given status.
	 *
	 * Pending jobs are returned in the order they are processed, failed
	 * jobs are returned with the most recently updated job first. The job
	 * payload is not included in the result.
	 *
	 * @param int $status Job status
	 * @param int $limit Maximum number of jobs, 0 for no limit
	 * @param int $start Offset
	 * @return array Job rows
	 */
	public function get_jobs(int $status, int $limit = 0, int $start = 0): array
	{
		$order_by = $status === self::JOB_STATUS_FAILED
			? 'job_updated DESC, job_id DESC'
			: 'job_priority ASC, job_created ASC, job_id ASC';

		$sql = 'SELECT job_id, job_type, job_method, job_created, job_updated,
				job_chunk_size, job_package_size, job_total, job_sent, job_priority,
				job_status, job_attempts, job_available_at, job_last_error
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . $status . '
			ORDER BY ' . $order_by;

		$result = $limit > 0 ? $this->db->sql_query_limit($sql, $limit, $start) : $this->db->sql_query($sql);
		$jobs = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		return $jobs;
	}

	/**
	 * Count jobs with the given status.
	 *
	 * @param int $status Job status
	 * @return int Number of jobs
	 */
	public function count_jobs(int $status): int
	{
		$sql = 'SELECT COUNT(job_id) AS num_jobs
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . $status;
		$result = $this->db->sql_query($sql);
		$num_jobs = (int) $this->db->sql_fetchfield('num_jobs');
		$this->db->sql_freeresult($result);

		return $num_jobs;
	}

	/**
	 * Delete a job and its remaining recipients.
	 *
	 * @param int $job_id Job ID
	 * @return bool Whether the job existed and was deleted
	 */
	public function delete(int $job_id): bool
	{
		$sql = 'SELECT job_id, job_status
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$job)
		{
			return false;
		}

		$sql = 'DELETE FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id . '
				AND job_status = ' . (int) $job['job_status'];
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			return false;
		}

		$sql = 'DELETE FROM ' . $this->recipients_table . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);

		$this->update_pending_flag();

		return true;
	}

	/**
	 * Remove failed jobs that exceeded the retention period.
	 *
	 * @param int $retention Retention period in seconds
	 * @return int Number of removed jobs
	 */
	public function cleanup(int $retention = self::FAILED_JOB_RETENTION): int
	{
		$sql = 'SELECT job_id
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_FAILED . '
				AND job_updated < ' . (time() - $retention);
		$result = $this->db->sql_query_limit($sql, self::CLEANUP_LIMIT);
		$job_ids = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$job_ids[] = (int) $row['job_id'];
		}
		$this->db->sql_freeresult($result);

		if (!count($job_ids))
		{
			return 0;
		}

		$sql = 'DELETE FROM ' . $this->recipients_table . '
			WHERE ' . $this->db->sql_in_set('job_id', $job_ids);
		$this->db->sql_query($sql);

		$sql = 'DELETE FROM ' . $this->jobs_table . '
			WHERE ' . $this->db->sql_in_set('job_id', $job_ids);
		$this->db->sql_query($sql);

		return count($job_ids);
	}

	/**
	 * Retry a failed job.
	 *
	 * Resets the job to the pending state and makes it available
	 * for processing in the next cron run.
	 *
	 * @param int $job_id Job ID
	 * @return bool Whether the job was queued for another attempt
	 */
	public function retry(int $job_id): bool
	{
		$sql = 'SELECT job_id, job_status
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$job || (int) $job['job_status'] !== self::JOB_STATUS_FAILED)
		{
			return false;
		}

		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_status'		=> self::JOB_STATUS_PENDING,
				'job_attempts'		=> 0,
				'job_available_at'	=> time(),
				'job_updated'		=> time(),
				'job_last_error'	=> '',
				'job_aged_at'		=> time(),
				'job_worker'		=> '',
				'job_locked_until'	=> 0,
			]) . '
			WHERE job_id = ' . $job_id . '
				AND job_status = ' . self::JOB_STATUS_FAILED;
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			return false;
		}

		$this->update_pending_flag();

		return true;
	}

	/**
	 * Update the pending jobs flag from the current queue state.
	 *
	 * @return void
	 */
	protected function update_pending_flag(): void
	{
		$this->config->set('messenger_jobs_pending', $this->has_pending_jobs() ? 1 : 0, false);
	}

	/**
	 * Lower the priority of pending jobs that have been waiting for a while.
	 *
	 * Aging keeps lower priority jobs, such as mass email, from being starved
	 * by a continuous stream of high priority notification jobs. Jobs at or
	 * below PRIORITY_HIGH are not aged, so that high priority jobs keep their
	 * priority and remain subject to the high priority quota.
	 *
	 * A normal priority job ages in PRIORITY_AGING_STEP increments and can
	 * land exactly on PRIORITY_HIGH, where it shares the high priority value
	 * and is counted by the high priority quota (see PRIORITY_QUOTAS).
	 *
	 * @return int Number of aged jobs
	 */
	protected function age_jobs(): int
	{
		$now = time();
		$threshold = $now - self::PRIORITY_AGING_INTERVAL;

		$sql = 'SELECT job_id, job_priority, job_aged_at, job_created
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_PENDING . '
				AND job_priority > ' . handler_interface::PRIORITY_HIGH . '
				AND (
					(job_aged_at > 0 AND job_aged_at <= ' . $threshold . ')
					OR (job_aged_at = 0 AND job_created > 0 AND job_created <= ' . $threshold . ')
				)';
		$result = $this->db->sql_query($sql);
		$aged = 0;

		while ($row = $this->db->sql_fetchrow($result))
		{
			$aged_at = (int) $row['job_aged_at'] ?: (int) $row['job_created'];
			$steps = intdiv($now - $aged_at, self::PRIORITY_AGING_INTERVAL);

			if ($steps <= 0)
			{
				continue;
			}

			$priority = max(self::PRIORITY_MIN, (int) $row['job_priority'] - $steps * self::PRIORITY_AGING_STEP);
			$next_aged_at = $aged_at + $steps * self::PRIORITY_AGING_INTERVAL;

			$sql = 'UPDATE ' . $this->jobs_table . '
				SET ' . $this->db->sql_build_array('UPDATE', [
					'job_priority'	=> $priority,
					'job_aged_at'	=> $next_aged_at,
				]) . '
				WHERE job_id = ' . (int) $row['job_id'];
			$this->db->sql_query($sql);

			$aged++;
		}
		$this->db->sql_freeresult($result);

		return $aged;
	}

	/**
	 * Process jobs for the given messenger method.
	 *
	 * Small jobs are processed until the per-method limit is reached or the
	 * priority quota is exhausted. Processing stops after a partially
	 * processed job, so a large job does not monopolize the cron run.
	 *
	 * @param string $method Messenger method
	 * @param array $priority_counts Processed job counts indexed by priority
	 * @return int Number of processed jobs
	 */
	protected function process_method(string $method, array &$priority_counts): int
	{
		$processed_jobs = 0;
		$excluded_ids = [];

		while ($processed_jobs < self::MAX_JOBS_PER_METHOD)
		{
			$excluded_priorities = [];
			foreach (self::PRIORITY_QUOTAS as $priority => $quota)
			{
				if ($quota > 0 && ($priority_counts[$priority] ?? 0) >= $quota)
				{
					$excluded_priorities[] = (int) $priority;
				}
			}

			$job = false;

			while (true)
			{
				$candidate = $this->get_next_job($method, $excluded_priorities, $excluded_ids);

				if (!$candidate)
				{
					return $processed_jobs;
				}

				$job_id = (int) $candidate['job_id'];
				if ($this->claim_job($job_id))
				{
					$job = $this->get_job($job_id);
					if ($job !== false)
					{
						break;
					}
				}

				// Another worker claimed the job or it was removed before we could claim it.
				$excluded_ids[] = $job_id;
			}

			$processed = $this->process_claimed_job($job);

			if (!$processed)
			{
				return $processed_jobs;
			}

			$processed_jobs++;
			$priority = (int) $job['job_priority'];
			$priority_counts[$priority] = ($priority_counts[$priority] ?? 0) + 1;

			// A partially processed job keeps its recipients; stop this method
			// for the current run.
			if ($this->get_job((int) $job['job_id']) !== false)
			{
				return $processed_jobs;
			}
		}

		return $processed_jobs;
	}

	/**
	 * Process a job claimed by this worker.
	 *
	 * @param array $job Job row
	 * @return int Number of processed batches (0 or 1)
	 */
	protected function process_claimed_job(array $job): int
	{
		$metadata = $this->handler_collection->get_metadata($job['job_type']);

		if ($metadata === null)
		{
			$this->fail_job_permanently($job, 'No handler registered for job type ' . $job['job_type']);
			return 0;
		}

		if (!$metadata->is_enabled())
		{
			$this->release_job((int) $job['job_id']);
			return 0;
		}

		$handler = $this->get_handler($job['job_type']);

		if ($handler === null)
		{
			$this->fail_job_permanently($job, 'Invalid handler for job type ' . $job['job_type']);
			return 0;
		}

		$job_data = $job['job_data'] ? @unserialize($job['job_data'], ['allowed_classes' => false]) : [];
		if (!is_array($job_data))
		{
			$this->fail_job_permanently($job, 'Invalid job data for job type ' . $job['job_type'] . '.');
			return 0;
		}
		$job['data'] = $job_data;
		$recipients = $this->get_recipients($job);

		if (!count($recipients))
		{
			$this->delete_job((int) $job['job_id']);
			return 1;
		}

		try
		{
			$consumed = $handler->send($job, $recipients);
		}
		catch (\Throwable $e)
		{
			$processed = $e instanceof handler_exception ? $e->get_processed_recipients() : [];

			if (count($processed))
			{
				$this->delete_recipients((int) $job['job_id'], $processed);
			}

			if ($e instanceof handler_exception && $e->is_permanent())
			{
				$this->fail_job_permanently($job, $e->getMessage());
			}
			else
			{
				$this->fail_job($job, $e->getMessage(), count($processed));
			}

			return 0;
		}

		$consumed = array_values(array_unique(array_map('intval', $consumed)));
		if (!count($consumed))
		{
			$this->fail_job($job, 'No recipients were processed by the job handler.');
			return 0;
		}

		$this->delete_recipients((int) $job['job_id'], $consumed);

		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_sent'			=> (int) $job['job_sent'] + count($consumed),
				'job_updated'		=> time(),
				'job_attempts'		=> 0,
				'job_last_error'	=> '',
				'job_worker'		=> '',
				'job_locked_until'	=> 0,
			]) . '
			WHERE job_id = ' . (int) $job['job_id'] . '
				AND job_worker = \'' . $this->db->sql_escape($this->get_worker_id()) . '\'';
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			$this->log_lost_lease((int) $job['job_id']);
			return 0;
		}

		if (!$this->has_recipients((int) $job['job_id']))
		{
			$this->delete_job((int) $job['job_id']);
		}

		return 1;
	}

	/**
	 * Claim a job for this worker.
	 *
	 * @param int $job_id Job ID
	 * @return bool Whether the job was claimed
	 */
	protected function claim_job(int $job_id): bool
	{
		$now = time();
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_worker'		=> $this->get_worker_id(),
				'job_locked_until'	=> $now + self::JOB_LEASE_TIME,
			]) . '
			WHERE job_id = ' . $job_id . '
				AND job_status = ' . self::JOB_STATUS_PENDING . '
				AND job_available_at <= ' . $now . '
				AND (job_locked_until = 0 OR job_locked_until <= ' . $now . ')';
		$this->db->sql_query($sql);

		return $this->db->sql_affectedrows() === 1;
	}

	/**
	 * Release the lock of a job claimed by this worker.
	 *
	 * @param int $job_id Job ID
	 * @return void
	 */
	protected function release_job(int $job_id): void
	{
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_worker'		=> '',
				'job_locked_until'	=> 0,
			]) . '
			WHERE job_id = ' . $job_id . '
				AND job_worker = \'' . $this->db->sql_escape($this->get_worker_id()) . '\'';
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			$this->log_lost_lease($job_id);
		}
	}

	/**
	 * Get a job row.
	 *
	 * @param int $job_id Job ID
	 * @return array|false Job row, or false if the job does not exist
	 */
	public function get_job(int $job_id): array|false
	{
		$sql = 'SELECT *
			FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query($sql);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $job;
	}

	/**
	 * Get the identifier of the current worker.
	 *
	 * @return string
	 */
	protected function get_worker_id(): string
	{
		if ($this->worker_id === '')
		{
			$this->worker_id = bin2hex(random_bytes(16));
		}

		return $this->worker_id;
	}

	/**
	 * Get the next job for a messenger method.
	 *
	 * @param string $method Messenger method
	 * @param int[] $excluded_priorities Priorities to skip
	 * @param int[] $excluded_ids Job IDs to skip
	 * @return array|false Job row
	 */
	protected function get_next_job(string $method, array $excluded_priorities = [], array $excluded_ids = [])
	{
		$now = time();
		$sql = 'SELECT *
			FROM ' . $this->jobs_table . '
			WHERE job_method = \'' . $this->db->sql_escape($method) . '\'
				AND job_status = ' . self::JOB_STATUS_PENDING . '
				AND job_available_at <= ' . $now . '
				AND (job_locked_until = 0 OR job_locked_until <= ' . $now . ')';

		if (count($excluded_priorities))
		{
			$sql .= ' AND ' . $this->db->sql_in_set('job_priority', array_map('intval', $excluded_priorities), true);
		}

		if (count($excluded_ids))
		{
			$sql .= ' AND ' . $this->db->sql_in_set('job_id', array_map('intval', $excluded_ids), true);
		}

		$sql .= ' ORDER BY job_priority ASC, job_created ASC, job_id ASC';
		$result = $this->db->sql_query_limit($sql, 1);
		$job = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $job;
	}

	/**
	 * Get the next recipient batch for a job.
	 *
	 * @param array $job Job row
	 * @return array Recipient rows
	 */
	protected function get_recipients(array $job): array
	{
		$limit = max(1, (int) $job['job_package_size']) * max(1, (int) $job['job_chunk_size']);
		$sql = 'SELECT *
			FROM ' . $this->recipients_table . '
			WHERE job_id = ' . (int) $job['job_id'] . '
			ORDER BY lang ASC, recipient_id ASC';
		$result = $this->db->sql_query_limit($sql, $limit);

		$recipients = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$recipients[] = $row;
		}
		$this->db->sql_freeresult($result);

		return $recipients;
	}

	/**
	 * Whether a job still has recipients.
	 *
	 * @param int $job_id Job ID
	 * @return bool
	 */
	protected function has_recipients(int $job_id): bool
	{
		$sql = 'SELECT recipient_id
			FROM ' . $this->recipients_table . '
			WHERE job_id = ' . $job_id;
		$result = $this->db->sql_query_limit($sql, 1);
		$has_recipients = (bool) $this->db->sql_fetchfield('recipient_id');
		$this->db->sql_freeresult($result);

		return $has_recipients;
	}

	/**
	 * Delete processed recipients.
	 *
	 * @param int $job_id Job ID
	 * @param int[] $recipient_ids Recipient IDs
	 * @return void
	 */
	protected function delete_recipients(int $job_id, array $recipient_ids): void
	{
		if (!count($recipient_ids))
		{
			return;
		}

		$sql = 'DELETE FROM ' . $this->recipients_table . '
			WHERE job_id = ' . $job_id . '
				AND ' . $this->db->sql_in_set('recipient_id', $recipient_ids);
		$this->db->sql_query($sql);
	}

	/**
	 * Delete a job and any remaining recipients.
	 *
	 * Callers only invoke this once the job has no recipients left, so it can
	 * never discard recipients that were not yet sent. Workers remove a
	 * recipient only after sending it, and the lease is released before this
	 * call, so a concurrent worker that claims the same job either finds the
	 * remaining recipients and processes them, or finds none and repeats this
	 * cleanup — the extra DELETE is a harmless no-op.
	 *
	 * @param int $job_id Job ID
	 * @return void
	 */
	protected function delete_job(int $job_id): void
	{
		$sql = 'DELETE FROM ' . $this->recipients_table . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);

		$sql = 'DELETE FROM ' . $this->jobs_table . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);
	}

	/**
	 * Mark a job as failed for this attempt.
	 *
	 * @param array $job Job row
	 * @param string $error Error message
	 * @param int $sent Number of recipients processed before the failure
	 * @return void
	 */
	protected function fail_job(array $job, string $error, int $sent = 0): void
	{
		$attempts = (int) $job['job_attempts'] + 1;
		$failed = $attempts >= self::MAX_ATTEMPTS;

		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_sent'			=> (int) $job['job_sent'] + $sent,
				'job_attempts'		=> $attempts,
				'job_status'		=> $failed ? self::JOB_STATUS_FAILED : self::JOB_STATUS_PENDING,
				'job_available_at'	=> $failed ? 0 : time() + min(300, 30 * $attempts),
				'job_updated'		=> time(),
				'job_last_error'	=> $error,
				'job_worker'		=> '',
				'job_locked_until'	=> 0,
			]) . '
			WHERE job_id = ' . (int) $job['job_id'] . '
				AND job_worker = \'' . $this->db->sql_escape($this->get_worker_id()) . '\'';
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			$this->log_lost_lease((int) $job['job_id']);
			return;
		}

		$this->log_error($this->format_job_error($job, $error));
	}

	/**
	 * Mark a job as permanently failed.
	 *
	 * @param array $job Job row
	 * @param string $error Error message
	 * @return void
	 */
	protected function fail_job_permanently(array $job, string $error): void
	{
		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_status'		=> self::JOB_STATUS_FAILED,
				'job_updated'		=> time(),
				'job_last_error'	=> $error,
				'job_worker'		=> '',
				'job_locked_until'	=> 0,
			]) . '
			WHERE job_id = ' . (int) $job['job_id'] . '
				AND job_worker = \'' . $this->db->sql_escape($this->get_worker_id()) . '\'';
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() !== 1)
		{
			$this->log_lost_lease((int) $job['job_id']);
			return;
		}

		$this->log_error($this->format_job_error($job, $error));
	}

	/**
	 * Fail pending jobs whose job type or method has no registered handler.
	 *
	 * Disabled handlers still have metadata, so their jobs stay pending.
	 *
	 * @return void
	 */
	protected function fail_orphaned_jobs(): void
	{
		$sql = 'SELECT job_id, job_type, job_method
			FROM ' . $this->jobs_table . '
			WHERE job_status = ' . self::JOB_STATUS_PENDING;
		$result = $this->db->sql_query($sql);

		$orphaned_jobs = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$metadata = $this->handler_collection->get_metadata($row['job_type']);
			if ($metadata !== null && $metadata->get_method() === $row['job_method'])
			{
				continue;
			}

			$orphaned_jobs[] = [
				'job_id'	=> (int) $row['job_id'],
				'job_type'	=> $row['job_type'],
				'error'		=> $metadata === null
					? 'No handler registered for job type ' . $row['job_type']
					: 'No handler registered for job method ' . $row['job_method'] . ' for job type ' . $row['job_type'],
			];
		}
		$this->db->sql_freeresult($result);

		foreach ($orphaned_jobs as $orphaned_job)
		{
			$sql = 'UPDATE ' . $this->jobs_table . '
				SET ' . $this->db->sql_build_array('UPDATE', [
					'job_status'		=> self::JOB_STATUS_FAILED,
					'job_updated'		=> time(),
					'job_last_error'	=> $orphaned_job['error'],
					'job_worker'		=> '',
					'job_locked_until'	=> 0,
				]) . '
				WHERE job_id = ' . $orphaned_job['job_id'] . '
					AND job_status = ' . self::JOB_STATUS_PENDING;
			$this->db->sql_query($sql);

			if ($this->db->sql_affectedrows() === 1)
			{
				$this->log_error($this->format_job_error($orphaned_job, $orphaned_job['error']));
			}
		}
	}

	/**
	 * Format a job error with the job identifier and type.
	 *
	 * @param array $job Job row with job_id and job_type
	 * @param string $error Error message
	 * @return string
	 */
	protected function format_job_error(array $job, string $error): string
	{
		return 'Job #' . (int) $job['job_id'] . ' (' . $job['job_type'] . '): ' . $error;
	}

	/**
	 * Log a lost job lease.
	 *
	 * @param int $job_id Job ID
	 * @return void
	 */
	protected function log_lost_lease(int $job_id): void
	{
		$this->log_error('Lease lost for job #' . $job_id . '.');
	}

	/**
	 * Log a queue error.
	 *
	 * @param string $error Error message
	 * @return void
	 */
	protected function log_error(string $error): void
	{
		if ($this->log)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, [$error]);
		}
	}

	/**
	 * Get a job handler by job type.
	 *
	 * The handler service is only created when it is requested.
	 *
	 * @param string $job_type Job type
	 * @return handler_interface|null
	 */
	protected function get_handler(string $job_type): handler_interface|null
	{
		if (!isset($this->handlers[$job_type]))
		{
			$handler = $this->handler_collection->get_handler($job_type);

			if ($handler === null)
			{
				return null;
			}

			$this->handlers[$job_type] = $handler;
		}

		return $this->handlers[$job_type];
	}
}
