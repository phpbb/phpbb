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

use Minishlink\WebPush\WebPush;
use phpbb\log\log_interface;
use phpbb\webpush\logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LogLevel;

class phpbb_webpush_logger_test extends phpbb_test_case
{
	public static function log_data(): array
	{
		return [
			'debug'		=> [LogLevel::DEBUG, false],
			'info'		=> [LogLevel::INFO, false],
			'notice'	=> [LogLevel::NOTICE, false],
			'warning'	=> [LogLevel::WARNING, true],
			'error'		=> [LogLevel::ERROR, true],
			'critical'	=> [LogLevel::CRITICAL, true],
		];
	}

	#[DataProvider('log_data')]
	public function test_log(string $level, bool $expect_logged): void
	{
		$log = $this->createMock(log_interface::class);
		$log->expects($expect_logged ? $this->once() : $this->never())
			->method('add')
			->with('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, ['message']);

		(new logger($log))->log($level, 'message');
	}

	public function test_library_does_not_trigger_errors(): void
	{
		$errors = [];
		set_error_handler(static function (int $errno, string $message) use (&$errors): bool {
			$errors[] = $message;
			return true;
		}, E_USER_NOTICE | E_USER_WARNING);

		try
		{
			new WebPush([], [], new \GuzzleHttp\Client(), logger: new logger($this->createMock(log_interface::class)));
		}
		finally
		{
			restore_error_handler();
		}

		$this->assertSame([], $errors);
	}
}
