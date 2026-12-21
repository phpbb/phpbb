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

require_once __DIR__ . '/../../phpBB/includes/bbcode.php';

class phpbb_quote_bbcode_test extends phpbb_test_case
{
	public static function quote_bbcode_data()
	{
		$uncited = '<blockquote class="uncited"><div>';
		$cited = '<blockquote><div><cite>Alice wrote:</cite>';
		$close = '</div></blockquote>';

		return array(
			'adjacent unattributed quotes' => array(
				'[quote:uid][quote:uid]Validation note[/quote:uid][/quote:uid]',
				$uncited . $uncited . 'Validation note' . $close . $close,
			),
			'adjacent quotes with an attributed inner quote' => array(
				'[quote:uid][quote=&quot;Alice&quot;:uid]Validation note[/quote:uid][/quote:uid]',
				$uncited . $cited . 'Validation note' . $close . $close,
			),
			'adjacent quotes with an attributed outer quote' => array(
				'[quote=&quot;Alice&quot;:uid][quote:uid]Validation note[/quote:uid][/quote:uid]',
				$cited . $uncited . 'Validation note' . $close . $close,
			),
			'standalone unattributed quote' => array(
				'[quote:uid]Validation note[/quote:uid]',
				$uncited . 'Validation note' . $close,
			),
			'standalone attributed quote' => array(
				'[quote=&quot;Alice&quot;:uid]Validation note[/quote:uid]',
				$cited . 'Validation note' . $close,
			),
			'unattributed quote with a leading newline' => array(
				"[quote:uid]\nValidation note[/quote:uid]",
				$uncited . 'Validation note' . $close,
			),
		);
	}

	#[DataProvider('quote_bbcode_data')]
	public function test_quote_second_pass($message, $expected)
	{
		global $phpbb_dispatcher, $phpbb_root_path, $phpEx, $user;

		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');

		$bitfield = new bitfield();
		$bitfield->set(BBCODE_ID_QUOTE);

		$bbcode = new class extends bbcode
		{
			public $template_filename = __DIR__ . '/../../phpBB/styles/prosilver/template/bbcode.html';
		};
		$bbcode->template_bitfield = $bitfield;
		$bbcode->bbcode_second_pass($message, 'uid', $bitfield->get_base64());

		$this->assertSame($expected, $message);
	}
}
