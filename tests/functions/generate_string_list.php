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

class phpbb_generate_string_list_test extends phpbb_test_case
{
	public $user;

	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');
		$this->user = $user;
		$this->user->data = array('user_lang' => 'en');
		$this->user->add_lang('common');
	}

	public static function generate_string_list_data()
	{
		return array(
			array(
				array(),
				'',
			),
			array(
				array('A'),
				'A',
			),
			array(
				array(2 => 'A', 3 => 'B'),
				'A and B',
			),
			array(
				array('A' => 'A', 'B' => 'B', 'C' => 'C'),
				'A, B, and C',
			),
			array(
				array('A', 'B', 'C', 'D'),
				'A, B, C, and D',
			)
		);
	}

	#[DataProvider('generate_string_list_data')]
	public function test_generate_string_list($items, $expected_result)
	{
		$result = phpbb_generate_string_list($items, $this->user);
		$this->assertEquals($expected_result, $result);
	}
}
