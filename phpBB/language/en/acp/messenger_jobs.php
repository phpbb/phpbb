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

/**
* DO NOT CHANGE
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = array();
}

// DEVELOPERS PLEASE NOTE
//
// All language files should use UTF-8 as their encoding and the files must not contain a BOM.
//
// Placeholders can now contain order information, e.g. instead of
// 'Page %s of %s' you can (and should) write 'Page %1$s of %2$s', this allows
// translators to re-order the output of data while ensuring it remains correct
//
// You do not need this where single placeholders are used, e.g. 'Message %d' is fine
// equally where a string contains only two placeholders which are used to wrap text
// in a url you again do not need to specify an order e.g., 'Click %sHERE%s' is fine

$lang = array_merge($lang, [
	'ACP_MESSENGER_JOB_ACTIONS'			=> 'Actions',
	'ACP_MESSENGER_JOB_ATTEMPTS'		=> 'Attempts',
	'ACP_MESSENGER_JOB_CREATED'			=> 'Created',
	'ACP_MESSENGER_JOB_DELETE'			=> 'Delete',
	'ACP_MESSENGER_JOB_DELETE_CONFIRM'	=> 'Are you sure you want to delete this job and its remaining recipients?',
	'ACP_MESSENGER_JOB_DELETE_ERROR'	=> 'The job could not be deleted.',
	'ACP_MESSENGER_JOB_DELETE_SUCCESS'	=> 'The job has been deleted.',
	'ACP_MESSENGER_JOB_ID'				=> 'ID',
	'ACP_MESSENGER_JOB_LAST_ERROR'		=> 'Last error',
	'ACP_MESSENGER_JOB_METHOD'			=> 'Messenger method',
	'ACP_MESSENGER_JOB_PRIORITY'		=> 'Priority',
	'ACP_MESSENGER_JOB_PROGRESS'		=> 'Progress',
	'ACP_MESSENGER_JOB_PROGRESS_VALUE'	=> '%1$d / %2$d',
	'ACP_MESSENGER_JOB_QUEUE_EXPLAIN'	=> 'Here you can inspect the messages queued for sending by the board. Pending jobs are processed by the cron task and can also be run manually. Failed jobs exceeded the maximum number of attempts or could not be handled; you can retry or delete them.',
	'ACP_MESSENGER_JOB_RETRY'			=> 'Retry',
	'ACP_MESSENGER_JOB_RETRY_ERROR'		=> 'The job could not be retried.',
	'ACP_MESSENGER_JOB_RETRY_SUCCESS'	=> 'The job has been queued for another attempt.',
	'ACP_MESSENGER_JOB_RUN'				=> 'Run',
	'ACP_MESSENGER_JOB_RUN_CONFIRM'		=> 'Are you sure you want to process this job now?',
	'ACP_MESSENGER_JOB_RUN_ERROR'		=> 'The job could not be processed. See the job last error for details.',
	'ACP_MESSENGER_JOB_RUN_ERROR_FAILED'		=> 'The job could not be processed and was marked as failed. See the job last error for details.',
	'ACP_MESSENGER_JOB_RUN_ERROR_LOCKED'		=> 'The job is currently locked by another worker.',
	'ACP_MESSENGER_JOB_RUN_ERROR_NOT_AVAILABLE'	=> 'The job is not available for processing yet.',
	'ACP_MESSENGER_JOB_RUN_ERROR_NOT_FOUND'		=> 'The job no longer exists.',
	'ACP_MESSENGER_JOB_RUN_ERROR_NOT_PENDING'	=> 'Only pending jobs can be run.',
	'ACP_MESSENGER_JOB_RUN_SUCCESS'				=> 'The job has been processed.',
	'ACP_MESSENGER_JOB_RUN_SUCCESS_PARTIAL'		=> 'A batch of the job has been processed. Remaining recipients are still queued.',
	'ACP_MESSENGER_JOB_STATUS'			=> 'Status',
	'ACP_MESSENGER_JOB_STATUS_FAILED'	=> 'Failed',
	'ACP_MESSENGER_JOB_STATUS_PENDING'	=> 'Pending',
	'ACP_MESSENGER_JOB_TYPE'			=> 'Job type',
	'ACP_MESSENGER_JOB_UPDATED'			=> 'Updated',
	'ACP_MESSENGER_JOBS_EMPTY'			=> 'There are no jobs with this status.',
	'ACP_MESSENGER_JOBS_FAILED'			=> 'Failed jobs (%d)',
	'ACP_MESSENGER_JOBS_PENDING'		=> 'Pending jobs (%d)',
]);
