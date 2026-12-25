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

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../mock/lang.php';

class phpbb_datetime_from_format_test extends phpbb_test_case
{
	/** @var \phpbb\language\language */
	protected $lang;

	/** @var \phpbb\user */
	protected $user;

	protected function setUp(): void
	{
		global $phpbb_dispatcher, $phpbb_root_path, $phpEx;

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$this->lang = new \phpbb\language\language($lang_loader);
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();

		// Set up language data for testing
		$reflection_class = new ReflectionClass('\phpbb\language\language');
		// Set default language files loaded flag to true
		$common_language_files_loaded_flag = $reflection_class->getProperty('common_language_files_loaded');
		$common_language_files_loaded_flag->setValue($this->lang, true);
		// Set up test language data
		$lang_array = $reflection_class->getProperty('lang');
		$lang_array->setValue($this->lang, [
			'datetime' => [
				'TODAY'		=> 'Today',
				'TOMORROW'	=> 'Tomorrow',
				'YESTERDAY'	=> 'Yesterday',
				'AGO'		=> [
					0		=> 'less than a minute ago',
					1		=> '%d minute ago',
					2		=> '%d minutes ago',
				],
			],
		]);

		$this->user = new \phpbb\user($this->lang, '\phpbb\datetime');
	}

	public static function from_format_data()
	{
		return [
			[
				'UTC',
				'Y-m-d',
				'2012-06-08',
			],

			[
				'Europe/Berlin',
				'Y-m-d H:i:s',
				'2012-06-08 14:01:02',
			],
		];
	}

	#[DataProvider('from_format_data')]
	public function test_from_format($timezone, $format, $expected)
	{
		$this->user->timezone = new DateTimeZone($timezone);
		$timestamp = $this->user->get_timestamp_from_format($format, $expected, new DateTimeZone($timezone));
		$this->assertEquals($expected, $this->user->format_date($timestamp, $format, true));
	}

	public static function relative_format_date_data()
	{
		return [
			['+2 days', null, false, null],
			['+1 day', null, false, 'Tomorrow'],
			['+1 day', null, true, null],
			['0 days', null, false, 'Today'],
			['0 days', null, true, null],
			['-1 day', null, false, 'Yesterday'],
			['-1 day', null, true, null],
			['-2 days', null, false, null],

			// Relative "ago" window (exercised regardless of current time of day)
			['-30 minutes', 'current', false, null],
			['-30 minutes', 'current', true, null],

			// Midnight boundary edge cases: Yesterday 00:00, Today 00:00, Tomorrow 00:00, +2 days 00:00
			['-2 days', '23:59', false, null],
			['-1 day', '00:00', false, 'Yesterday'],
			['-1 day', '23:59', false, 'Yesterday'],
			['0 days', '00:00', false, 'Today'],
			['0 days', '00:00', true, null],
			['+1 day', '00:00', false, 'Tomorrow'],
			['+1 day', '00:00', true, null],
			['+1 day', '23:59', false, 'Tomorrow'],
			['+2 days', '00:00', false, null],
		];
	}

	#[DataProvider('relative_format_date_data')]
	public function test_relative_format_date($offset, $time_of_day, $forcedate, $expected_prefix)
	{
		$this->user->timezone = new DateTimeZone('UTC');
		$utc = new DateTimeZone('UTC');

		// Retry if the wall-clock second ticks mid-calculation so $now_ts and format_date() observe the exact same second
		do
		{
			$now_ts = time();
			$target = (new DateTimeImmutable('@' . $now_ts))->modify($offset);
			$date = $target->format('Y-m-d');

			// If the current time is too close to the testing time,
			// the relative time will use "x minutes ago" instead of "today ..."
			// So we use 18:01 in the morning and 06:01 in the afternoon.
			if ($time_of_day === null)
			{
				$resolved_time = (int) gmdate('H', $now_ts) <= 12 ? '18:01' : '06:01';
			}
			else if ($time_of_day === 'current')
			{
				$resolved_time = $target->format('H:i');
			}
			else
			{
				$resolved_time = $time_of_day;
			}

			$timestamp = (int) $this->user->get_timestamp_from_format('!Y-m-d H:i', $date . ' ' . $resolved_time, $utc);
			$expected = ($expected_prefix !== null ? $expected_prefix : $date) . ' ' . $resolved_time;

			/* This code is equal to the one from \phpbb\datetime function format()
			 * If the delta is less than or equal to 1 hour
			 * and the delta not more than a minute in the past
			 * and the delta is either greater than -5 seconds
			 * or timestamp and current time are of the same minute
			 * format_date() will return relative date format using "... ago" options
			 */
			$delta = $now_ts - $timestamp;
			if (!$forcedate && $delta <= 3600 && $delta > -60 &&
				($delta >= -5 || ((int) ($now_ts / 60) % 60) === ((int) ($timestamp / 60) % 60))
			)
			{
				$expected = $this->lang->lang(['datetime', 'AGO'], max(0, (int) floor($delta / 60)));
			}

			$actual = $this->user->format_date($timestamp, '|Y-m-d| H:i', $forcedate);
		}
		while (time() !== $now_ts);

		$this->assertEquals($expected, $actual);
	}

	public function test_relative_format_date_future_within_minute()
	{
		$this->user->timezone = new DateTimeZone('UTC');

		do
		{
			$now_ts = time();
			// delta = -20 always evaluates the same-minute modulo check (-60 < delta < -5)
			$timestamp = $now_ts + 20;

			if ((int) ($now_ts / 60) % 60 === (int) ($timestamp / 60) % 60)
			{
				$expected = $this->lang->lang(['datetime', 'AGO'], 0);
			}
			else
			{
				$prefix = gmdate('Y-m-d', $timestamp) === gmdate('Y-m-d', $now_ts) ? 'Today' : 'Tomorrow';
				$expected = $prefix . ' ' . gmdate('H:i', $timestamp);
			}

			$actual = $this->user->format_date($timestamp, '|Y-m-d| H:i', false);
			$actual_forced = $this->user->format_date($timestamp, '|Y-m-d| H:i', true);
		}
		while (time() !== $now_ts);

		$this->assertEquals($expected, $actual);
		$this->assertEquals(gmdate('Y-m-d H:i', $timestamp), $actual_forced);
	}
}
