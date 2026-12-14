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

/**
 * Interface for messenger job handlers.
 *
 * A handler is responsible for sending messages of one job type. The job type,
 * the messenger method, the priority and the package size of a handler are
 * declared in the `messenger.job_handler` service tag, so that the queue can
 * work with job metadata without instantiating any handler. Handlers are
 * therefore only created when their job type is actually processed.
 */
interface handler_interface
{
	/** Priority of notification jobs. */
	public const PRIORITY_HIGH = 10;

	/** Priority of mass email and other background jobs. */
	public const PRIORITY_NORMAL = 50;

	/**
	 * Send a batch of messages.
	 *
	 * The handler receives a batch of recipients and must return the IDs of
	 * recipients that should be considered processed. Recipients that are not
	 * returned are retried on the next run.
	 *
	 * A handler that fails can throw handler_exception with the IDs of
	 * recipients that were already processed before the failure.
	 *
	 * @param array $job Job row with an additional decoded "data" key
	 * @param array $recipients Recipient rows
	 * @return int[] Processed recipient IDs
	 */
	public function send(array $job, array $recipients): array;
}
