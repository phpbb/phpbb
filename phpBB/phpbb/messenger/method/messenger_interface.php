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

namespace phpbb\messenger\method;

/**
 * Messenger method interface class
 */
interface messenger_interface
{
	/**
	 * Check if the messenger method is enabled
	 *
	 * @return bool
	 */
	public function is_enabled(): bool;

	/**
	 * Set up subject for the message
	 *
	 * @param string	$subject	Email subject
	 *
	 * @return void
	 */
	public function subject(string $subject = ''): void;

	/**
	 * Send out messages
	 *
	 * @return bool
	 */
	public function send(): bool;

	/**
	 * Add error message to log
	 *
	 * @param string	$msg	Error message text
	 *
	 * @return void
	 */

	public function error(string $msg): void;

	/**
	 * Add message header
	 *
	 * @param string	$header_name	Message header name
	 * @param mixed		$header_value	Message header value
	 *
	 * @return void
	 */
	public function header(string $header_name, mixed $header_value): void;

	/**
	 * Set the URL recipients can use to unsubscribe from this message
	 *
	 * One-click requests are only advertised for HTTPS URLs, as required by RFC 8058.
	 *
	 * @param string	$url	Absolute URL that accepts one-click requests as defined by RFC 8058
	 *
	 * @return void
	 */
	public function set_list_unsubscribe(string $url): void;
}
