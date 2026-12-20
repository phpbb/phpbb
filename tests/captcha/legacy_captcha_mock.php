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

interface phpbb_captcha_legacy_captcha_mock
{
	public function is_available();
	public function has_config();
	public function get_name();
	public function set_name($name);
	public function init($type);
	public function get_hidden_fields();
	public function validate();
	public function is_solved();
	public function reset();
	public function get_attempt_count();
	public function get_template();
	public function get_demo_template();
	public function garbage_collect($type);
	public function acp_page($id, $module);
}
