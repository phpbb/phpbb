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

		if ($metadata === null || !$metadata->is_enabled() || $metadata->get_package_size() <= 0 || !count($recipients))
		{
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
		];

		$this->config->set('messenger_jobs_pending', 1, false);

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

		return $job_id;
	}

	/**
	 * Process one batch of jobs.
	 *
	 * One job per messenger method is processed per call. This keeps email
	 * and other providers progressing independently while bounding the work
	 * done in a single cron run.
	 *
	 * @return int Number of jobs that were processed
	 */
	public function process(): int
	{
		$this->cleanup();

		$processed = 0;
		$methods = $this->handler_collection->get_methods();

		foreach ($methods as $method)
		{
			$processed += $this->process_method($method);
		}

		$this->config->set('last_messenger_job_run', time(), false);

		if (!$this->has_pending_jobs())
		{
			$this->config->set('messenger_jobs_pending', 0, false);
		}

		return $processed;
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

		$this->delete_job($job_id);

		// The cron task does not need to run for deleted pending jobs.
		if ((int) $job['job_status'] === self::JOB_STATUS_PENDING && !$this->has_pending_jobs())
		{
			$this->config->set('messenger_jobs_pending', 0, false);
		}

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
			]) . '
			WHERE job_id = ' . $job_id;
		$this->db->sql_query($sql);

		$this->config->set('messenger_jobs_pending', 1, false);

		return true;
	}

	/**
	 * Process one job for the given messenger method.
	 *
	 * @param string $method Messenger method
	 * @return int Number of processed jobs
	 */
	protected function process_method(string $method): int
	{
		$job = $this->get_next_job($method);

		if (!$job)
		{
			return 0;
		}

		$metadata = $this->handler_collection->get_metadata($job['job_type']);

		if ($metadata === null)
		{
			$this->fail_job_permanently($job, 'No handler registered for job type ' . $job['job_type']);
			return 0;
		}

		if (!$metadata->is_enabled())
		{
			return 0;
		}

		$handler = $this->get_handler($job['job_type']);

		if ($handler === null)
		{
			$this->fail_job_permanently($job, 'Invalid handler for job type ' . $job['job_type']);
			return 0;
		}

		$job['data'] = $job['job_data'] ? unserialize($job['job_data'], ['allowed_classes' => false]) : [];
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
			$this->fail_job($job, $e->getMessage());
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
			]) . '
			WHERE job_id = ' . (int) $job['job_id'];
		$this->db->sql_query($sql);

		if (!$this->has_recipients((int) $job['job_id']))
		{
			$this->delete_job((int) $job['job_id']);
		}

		return 1;
	}

	/**
	 * Get the next job for a messenger method.
	 *
	 * @param string $method Messenger method
	 * @return array|false Job row
	 */
	protected function get_next_job(string $method)
	{
		$sql = 'SELECT *
			FROM ' . $this->jobs_table . '
			WHERE job_method = \'' . $this->db->sql_escape($method) . '\'
				AND job_status = ' . self::JOB_STATUS_PENDING . '
				AND job_available_at <= ' . time() . '
			ORDER BY job_priority ASC, job_created ASC, job_id ASC';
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
	 * @return void
	 */
	protected function fail_job(array $job, string $error): void
	{
		$attempts = (int) $job['job_attempts'] + 1;
		$failed = $attempts >= self::MAX_ATTEMPTS;

		$sql = 'UPDATE ' . $this->jobs_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'job_attempts'		=> $attempts,
				'job_status'		=> $failed ? self::JOB_STATUS_FAILED : self::JOB_STATUS_PENDING,
				'job_available_at'	=> $failed ? 0 : time() + min(300, 30 * $attempts),
				'job_updated'		=> time(),
				'job_last_error'	=> $error,
			]) . '
			WHERE job_id = ' . (int) $job['job_id'];
		$this->db->sql_query($sql);

		if ($this->log)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, [$error]);
		}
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
			]) . '
			WHERE job_id = ' . (int) $job['job_id'];
		$this->db->sql_query($sql);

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
