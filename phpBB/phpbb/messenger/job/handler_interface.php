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
 * A handler is responsible for one job type (for example mass email or
 * notification email). The queue itself only stores jobs and recipients,
 * while handlers know how to turn them into messages and send them.
 */
interface handler_interface
{
	/** Priority of notification jobs. */
	public const PRIORITY_HIGH = 10;

	/** Priority of mass email and other background jobs. */
	public const PRIORITY_NORMAL = 50;

	/**
	 * Get the job type handled by this handler.
	 *
	 * @return string Job type, e.g. "email.mass_email"
	 */
	public function get_type(): string;

	/**
	 * Get the messenger method name used by this handler.
	 *
	 * @return string Messenger method, e.g. "email"
	 */
	public function get_method(): string;

	/**
	 * Whether this handler can currently send messages.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool;

	/**
	 * Get the job priority.
	 *
	 * Lower values are processed first.
	 *
	 * @return int
	 */
	public function get_priority(): int;

	/**
	 * Get the maximum number of messages sent in one cron run.
	 *
	 * @return int
	 */
	public function get_package_size(): int;

	/**
	 * Get the maximum number of recipients per message.
	 *
	 * @return int
	 */
	public function get_chunk_size(): int;

	/**
	 * Send a batch of messages.
	 *
	 * The handler receives a batch of recipients and must return the IDs of
	 * recipients that should be considered processed. Recipients that are not
	 * returned are retried on the next run.
	 *
	 * @param array $job Job row with an additional decoded "data" key
	 * @param array $recipients Recipient rows
	 * @return int[] Processed recipient IDs
	 */
	public function send(array $job, array $recipients): array;
}
