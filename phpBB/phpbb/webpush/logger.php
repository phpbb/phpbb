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

namespace phpbb\webpush;

use phpbb\log\log_interface;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Logger for the web push library
 *
 * Without a logger, the library reports messages using trigger_error(), which
 * would end the current request with a full-page message.
 */
class logger extends AbstractLogger
{
	/** @var string[] Log levels that are not worth an entry in the error log */
	private const IGNORED_LEVELS = [
		LogLevel::NOTICE,
		LogLevel::INFO,
		LogLevel::DEBUG,
	];

	/** @var log_interface */
	protected $log;

	/**
	 * Constructor
	 *
	 * @param log_interface $log
	 */
	public function __construct(log_interface $log)
	{
		$this->log = $log;
	}

	/**
	 * {@inheritDoc}
	 */
	public function log($level, \Stringable|string $message, array $context = []): void
	{
		// Notices are recommendations only, e.g. to install gmp or bcmath, and repeated on every send
		if (in_array($level, self::IGNORED_LEVELS, true))
		{
			return;
		}

		$this->log->add('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [(string) $message]);
	}
}
