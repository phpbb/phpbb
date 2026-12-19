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
 * Exception thrown by a job handler when sending a batch failed.
 *
 * It carries the IDs of recipients that were already processed before the
 * failure, so the queue can remove them and retry only the remaining ones.
 */
class handler_exception extends \RuntimeException
{
	/** @var int[] */
	protected $processed_recipients = [];

	/** @var bool Whether the failure is permanent and must not be retried */
	protected $permanent;

	/**
	 * Constructor.
	 *
	 * @param string $message Error message
	 * @param int[] $processed_recipients IDs of recipients processed in the batch
	 * @param \Throwable|null $previous Previous exception
	 * @param bool $permanent Whether the failure is permanent and must not be retried
	 */
	public function __construct(string $message = '', array $processed_recipients = [], \Throwable|null $previous = null, bool $permanent = false)
	{
		parent::__construct($message, 0, $previous);

		$this->processed_recipients = array_values(array_unique(array_map('intval', $processed_recipients)));
		$this->permanent = $permanent;
	}

	/**
	 * Get IDs of recipients that were processed before the failure.
	 *
	 * @return int[]
	 */
	public function get_processed_recipients(): array
	{
		return $this->processed_recipients;
	}

	/**
	 * Whether the failure is permanent and the job must not be retried.
	 *
	 * @return bool
	 */
	public function is_permanent(): bool
	{
		return $this->permanent;
	}
}
