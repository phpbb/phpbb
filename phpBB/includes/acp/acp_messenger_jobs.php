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
* @ignore
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

class acp_messenger_jobs
{
	/** @var \phpbb\language\language */
	protected $lang;

	/** @var \phpbb\log\log_interface */
	protected $log;

	/** @var \phpbb\pagination */
	protected $pagination;

	/** @var queue */
	protected $queue;

	/** @var \phpbb\request\request */
	protected $request;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\user */
	protected $user;

	/** @var string */
	public $page_title;

	/** @var string */
	public $tpl_name;

	/** @var string */
	public $u_action;

	public function main($id, $mode)
	{
		global $phpbb_container;

		$this->lang = $phpbb_container->get('language');
		$this->log = $phpbb_container->get('log');
		$this->pagination = $phpbb_container->get('pagination');
		$this->queue = $phpbb_container->get('messenger.job_queue');
		$this->request = $phpbb_container->get('request');
		$this->template = $phpbb_container->get('template');
		$this->user = $phpbb_container->get('user');

		$this->lang->add_lang(['acp/messenger_jobs']);

		$this->tpl_name = 'acp_messenger_jobs';
		$this->page_title = 'ACP_MESSENGER_JOB_QUEUE';

		$action = $this->request->variable('action', '');
		$job_id = $this->request->variable('job_id', 0);

		if ($action)
		{
			$this->handle_action($action, $job_id);
		}

		$this->display_jobs();
	}

	/**
	 * Handle a run, retry or delete action on a single job.
	 *
	 * The action links are protected by a link hash. Running and deletion
	 * additionally require a confirmation.
	 *
	 * @param string $action Action name
	 * @param int $job_id Job ID
	 * @return void
	 */
	protected function handle_action(string $action, int $job_id): void
	{
		if (!check_link_hash($this->request->variable('hash', ''), 'acp_messenger_jobs'))
		{
			trigger_error($this->lang->lang('FORM_INVALID') . adm_back_link($this->u_action), E_USER_WARNING);
		}

		switch ($action)
		{
			case 'run':
				if (confirm_box(true))
				{
					$job = $this->queue->get_job($job_id);
					if ($job === false)
					{
						trigger_error($this->lang->lang('ACP_MESSENGER_JOB_RUN_ERROR_NOT_FOUND') . adm_back_link($this->get_jobs_url(queue::JOB_STATUS_PENDING)), E_USER_WARNING);
					}

					if ((int) $job['job_status'] !== queue::JOB_STATUS_PENDING)
					{
						trigger_error($this->lang->lang('ACP_MESSENGER_JOB_RUN_ERROR_NOT_PENDING') . adm_back_link($this->get_jobs_url(queue::JOB_STATUS_PENDING)), E_USER_WARNING);
					}

					if (!$this->queue->process_job($job_id))
					{
						trigger_error($this->lang->lang($this->get_run_error_lang_key($job_id)) . adm_back_link($this->get_jobs_url(queue::JOB_STATUS_PENDING)), E_USER_WARNING);
					}

					$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MESSENGER_JOB_RUN', false, [$job_id]);

					$message_key = $this->queue->get_job($job_id) === false
						? 'ACP_MESSENGER_JOB_RUN_SUCCESS'
						: 'ACP_MESSENGER_JOB_RUN_SUCCESS_PARTIAL';

					trigger_error($this->lang->lang($message_key) . adm_back_link($this->get_jobs_url(queue::JOB_STATUS_PENDING)));
				}

				confirm_box(false, $this->lang->lang('ACP_MESSENGER_JOB_RUN_CONFIRM'), build_hidden_fields([
					'action'	=> 'run',
					'job_id'	=> $job_id,
					'hash'		=> generate_link_hash('acp_messenger_jobs'),
				]));
			break;

			case 'retry':
				if (!$this->queue->retry($job_id))
				{
					trigger_error($this->lang->lang('ACP_MESSENGER_JOB_RETRY_ERROR') . adm_back_link($this->u_action), E_USER_WARNING);
				}

				$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MESSENGER_JOB_RETRY', false, [$job_id]);

				trigger_error($this->lang->lang('ACP_MESSENGER_JOB_RETRY_SUCCESS') . adm_back_link($this->get_jobs_url(queue::JOB_STATUS_FAILED)));
			break;

			case 'delete':
				if (confirm_box(true))
				{
					if (!$this->queue->delete($job_id))
					{
						trigger_error($this->lang->lang('ACP_MESSENGER_JOB_DELETE_ERROR') . adm_back_link($this->u_action), E_USER_WARNING);
					}

					$this->log->add('admin', $this->user->data['user_id'], $this->user->ip, 'LOG_MESSENGER_JOB_DELETED', false, [$job_id]);

					trigger_error($this->lang->lang('ACP_MESSENGER_JOB_DELETE_SUCCESS') . adm_back_link($this->u_action));
				}

				confirm_box(false, $this->lang->lang('ACP_MESSENGER_JOB_DELETE_CONFIRM'), build_hidden_fields([
					'action'	=> 'delete',
					'job_id'	=> $job_id,
					'hash'		=> generate_link_hash('acp_messenger_jobs'),
				]));
			break;
		}
	}

	/**
	 * Get the language key describing why a job could not be run.
	 *
	 * @param int $job_id Job ID
	 * @return string Language key
	 */
	protected function get_run_error_lang_key(int $job_id): string
	{
		$job = $this->queue->get_job($job_id);

		if ($job === false)
		{
			return 'ACP_MESSENGER_JOB_RUN_ERROR_NOT_FOUND';
		}

		if ((int) $job['job_status'] === queue::JOB_STATUS_FAILED)
		{
			return 'ACP_MESSENGER_JOB_RUN_ERROR_FAILED';
		}

		$now = time();
		if ((int) $job['job_locked_until'] > $now && $job['job_worker'] !== '')
		{
			return 'ACP_MESSENGER_JOB_RUN_ERROR_LOCKED';
		}

		if ((int) $job['job_available_at'] > $now)
		{
			return 'ACP_MESSENGER_JOB_RUN_ERROR_NOT_AVAILABLE';
		}

		return 'ACP_MESSENGER_JOB_RUN_ERROR';
	}

	/**
	 * Display the jobs of the selected status.
	 *
	 * @return void
	 */
	protected function display_jobs(): void
	{
		$status = $this->request->variable('status', queue::JOB_STATUS_PENDING);

		if (!in_array($status, [queue::JOB_STATUS_PENDING, queue::JOB_STATUS_FAILED], true))
		{
			$status = queue::JOB_STATUS_PENDING;
		}

		$start = max(0, $this->request->variable('start', 0));
		$per_page = 50;
		$total = $this->queue->count_jobs($status);
		$jobs = $this->queue->get_jobs($status, $per_page, $start);

		$this->pagination->generate_template_pagination($this->get_jobs_url($status), 'pagination', 'start', $total, $per_page, $start);

		$status_labels = [
			queue::JOB_STATUS_PENDING	=> $this->lang->lang('ACP_MESSENGER_JOB_STATUS_PENDING'),
			queue::JOB_STATUS_FAILED	=> $this->lang->lang('ACP_MESSENGER_JOB_STATUS_FAILED'),
		];

		$jobs_data = [];
		foreach ($jobs as $job)
		{
			$job_id = (int) $job['job_id'];

			$jobs_data[] = [
				'job_id'		=> $job_id,
				'job_type'		=> $job['job_type'],
				'job_method'	=> $job['job_method'],
				'status'		=> $status_labels[(int) $job['job_status']],
				'priority'		=> (int) $job['job_priority'],
				'progress'		=> $this->lang->lang('ACP_MESSENGER_JOB_PROGRESS_VALUE', (int) $job['job_sent'], (int) $job['job_total']),
				'created'		=> $this->user->format_date((int) $job['job_created']),
				'updated'		=> $this->user->format_date((int) $job['job_updated']),
				'attempts'		=> (int) $job['job_attempts'],
				'last_error'	=> $job['job_last_error'],
				'u_run'			=> (int) $job['job_status'] === queue::JOB_STATUS_PENDING
					? $this->get_action_url('run', $job_id, $status)
					: '',
				'u_retry'		=> (int) $job['job_status'] === queue::JOB_STATUS_FAILED
					? $this->get_action_url('retry', $job_id, $status)
					: '',
				'u_delete'		=> $this->get_action_url('delete', $job_id, $status),
			];
		}

		$this->template->assign_vars([
			'L_TITLE'			=> $this->lang->lang('ACP_MESSENGER_JOB_QUEUE'),
			'L_EXPLAIN'			=> $this->lang->lang('ACP_MESSENGER_JOB_QUEUE_EXPLAIN'),

			'JOBS'				=> $jobs_data,

			'U_JOBS_PENDING'	=> $this->get_jobs_url(queue::JOB_STATUS_PENDING),
			'U_JOBS_FAILED'		=> $this->get_jobs_url(queue::JOB_STATUS_FAILED),
			'PENDING_COUNT'		=> $this->queue->count_jobs(queue::JOB_STATUS_PENDING),
			'FAILED_COUNT'		=> $this->queue->count_jobs(queue::JOB_STATUS_FAILED),
			'S_STATUS_PENDING'	=> $status === queue::JOB_STATUS_PENDING,
			'S_STATUS_FAILED'	=> $status === queue::JOB_STATUS_FAILED,
		]);
	}

	/**
	 * Get the URL of the job list for a status.
	 *
	 * @param int $status Job status
	 * @return string
	 */
	protected function get_jobs_url(int $status): string
	{
		return $this->u_action . '&amp;status=' . $status;
	}

	/**
	 * Get the URL of a job action.
	 *
	 * @param string $action Action name
	 * @param int $job_id Job ID
	 * @param int $status Status of the displayed job list
	 * @return string
	 */
	protected function get_action_url(string $action, int $job_id, int $status): string
	{
		return $this->u_action . '&amp;status=' . $status
			. '&amp;action=' . $action
			. '&amp;job_id=' . $job_id
			. '&amp;hash=' . generate_link_hash('acp_messenger_jobs');
	}
}
