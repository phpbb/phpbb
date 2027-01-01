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

class phpbb_schema_org_text_converter_test extends phpbb_test_case
{
	protected function get_converter()
	{
		$container = $this->get_test_case_helpers()->set_s9e_services();

		return new \phpbb\schema_org\text_converter(
			$container->get('text_formatter.parser'),
			$container->get('text_formatter.utils')
		);
	}

	#[DataProvider('convert_data')]
	public function test_convert($original, $expected)
	{
		$converter = $this->get_converter();

		$this->assertSame($expected, $converter->convert($original));
	}

	public static function convert_data()
	{
		return [
			[
				'',
				'',
			],
			[
				'Plain text',
				'Plain text',
			],
			[
				'<t>Plain text</t>',
				'Plain text',
			],
			[
				'<t>Tom &amp; Jerry &lt;3</t>',
				'Tom & Jerry <3',
			],
			[
				'[b]Bold[/b] and [i]italic[/i] text',
				'Bold and italic text',
			],
			[
				'[quote="Alice"]Quoted text[/quote]Reply',
				'Quoted text Reply',
			],
			[
				'[url=https://example.com/page]Example link[/url]',
				'Example link',
			],
			[
				'Hello :)',
				'Hello :)',
			],
			[
				"<t>Line 1<br/>\nLine 2<br/>\nLine 3</t>",
				"Line 1\nLine 2\nLine 3",
			],
			[
				'<r><ATTACHMENT index="0" filename="image.png"><s>[attachment=0]</s><e>[/attachment]</e></ATTACHMENT></r>',
				'',
			],
			[
				"<t>Multiple   spaces\tand\xC2\xA0non-breaking space</t>",
				'Multiple spaces and non-breaking space',
			],
			[
				'[code]line 1' . "\n" . 'line 2[/code]',
				"line 1\nline 2",
			],
		];
	}
}
