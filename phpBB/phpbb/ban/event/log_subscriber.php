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

namespace phpbb\ban\event;

use phpbb\event\data;
use phpbb\language\language;
use phpbb\user;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Displays the end of a ban in the log entries created by the ban manager
 */
class log_subscriber implements EventSubscriberInterface
{
	/** @var language */
	protected $language;

	/** @var user */
	protected $user;

	/**
	 * Constructor
	 *
	 * @param language	$language	Language object
	 * @param user		$user		User object
	 */
	public function __construct(language $language, user $user)
	{
		$this->language = $language;
		$this->user = $user;
	}

	/**
	 * Selects the language string matching the ban's end and formats the end
	 * date for the user viewing the log.
	 *
	 * Entries without a stored ban end (created before it was logged) and ban types
	 * without the additional language strings are not changed.
	 *
	 * @param data	$event	The event object
	 */
	public function display_ban_end(data $event): void
	{
		$row = $event['row'];
		$log_entry_data = $event['log_entry_data'];
		$log_operation = $row['log_operation'];

		// Leave the entry alone if it isn't a ban or an extension already changed its text
		if (strpos($log_operation, 'LOG_BAN_') !== 0 || $log_entry_data['action'] !== $log_operation)
		{
			return;
		}

		// The ban manager stores the reason, the banned items and the ban end
		$log_data = !empty($row['log_data']) ? unserialize($row['log_data'], ['allowed_classes' => false]) : false;
		if (!is_array($log_data) || !isset($log_data[2]) || !is_int($log_data[2]))
		{
			return;
		}

		$ban_end = $log_data[2];
		$lang_key = $log_operation . ($ban_end ? '_UNTIL' : '_PERMANENT');
		if (!$this->language->is_set($lang_key))
		{
			return;
		}

		if ($ban_end)
		{
			$log_data[2] = $this->user->format_date($ban_end, false, true);
			$row['log_data'] = serialize($log_data);
		}

		$row['log_operation'] = $lang_key;
		$log_entry_data['action'] = $lang_key;

		$event['row'] = $row;
		$event['log_entry_data'] = $log_entry_data;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function getSubscribedEvents(): array
	{
		// Run late, so extensions receive the original log operation
		return [
			'core.get_logs_modify_entry_data'	=> ['display_ban_end', -100],
		];
	}
}
