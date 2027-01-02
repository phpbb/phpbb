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

namespace phpbb\ban\type;

use phpbb\ban\exception\no_valid_emails_exception;

class email extends base
{
	/**
	 * {@inheritDoc}
	 */
	public function get_type(): string
	{
		return 'email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_user_column(): string|null
	{
		return 'user_email';
	}

	/**
	 * {@inheritDoc}
	 */
	public function prepare_for_storage(array $items): array
	{
		$this->get_excluded();

		$regex = '#^.*?@.*|(([a-z0-9\-]+\.)+([a-z]{2,3}))$#i';

		// Emails are compared case-insensitively
		$excluded = array_map('utf8_strtolower', array_map('strval', $this->excluded));

		$ban_items = [];
		foreach ($items as $item)
		{
			$item = trim($item);
			if (strlen($item) > 100 || !preg_match($regex, $item) || in_array(utf8_strtolower($item), $excluded, true))
			{
				continue;
			}
			$ban_items[] = utf8_strtolower($item);
		}

		if (empty($ban_items))
		{
			throw new no_valid_emails_exception('NO_EMAILS_DEFINED');
		}

		return array_unique($ban_items);
	}
}
