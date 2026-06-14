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

class phpbb_functions_link_hash_test extends phpbb_test_case
{
	/** @var \phpbb\user */
	protected $user;

	public function setUp()
	{
		global $user, $phpbb_root_path, $phpEx;

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$this->user = new \phpbb\user($lang, '\phpbb\datetime');
		$user = $this->user;
		$user->data['user_form_salt'] = 'test_salt';
	}

	public static function data_link_hash(): array
	{
		return [
			['', '7809eaafeecd7af4'],
			['a', '3d09f9000f612310'],
			['abc', 'c15ae9446f007325'],
		];
	}

	/**
	 * @dataProvider data_link_hash
	 */
	public function test_link_hash($input, $expected)
	{
		// Generate link hash
		$this->assertEmpty($this->user->data["hash_$input"]);
		$first_hash = generate_link_hash($input);
		$this->assertEquals($expected, $first_hash);
		$this->assertNotEmpty($this->user->data["hash_$input"]);
		$second_hash = generate_link_hash($input);
		$this->assertEquals($expected, $second_hash);
		$this->assertEquals(16, strlen($first_hash));
		$this->assertEquals(16, strlen($second_hash));

		// Verify link hash
		$this->assertTrue(check_link_hash($expected, $input));
	}
}
