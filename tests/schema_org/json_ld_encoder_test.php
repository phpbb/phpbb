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

class phpbb_schema_org_json_ld_encoder_test extends phpbb_test_case
{
	public function test_encode_array()
	{
		$encoder = new \phpbb\schema_org\json_ld_encoder;

		$data = [
			'@context'	=> 'https://schema.org',
			'@type'		=> 'Thing',
			'name'		=> 'Текст & "кавычки" \'апостроф\'',
			'html'		=> '</script><script>alert(1)</script>',
			'multiline'	=> "Line 1\nLine 2",
		];

		$json = $encoder->encode($data);

		$this->assertEquals($data, json_decode($json, true));
		$this->assertStringNotContainsString('</script>', $json);
		$this->assertStringContainsString('\u003C', $json);
		$this->assertStringContainsString('Текст', $json);
		$this->assertStringContainsString('\u0026', $json);
		$this->assertStringContainsString('\u0022', $json);
		$this->assertStringContainsString('\u0027', $json);
	}

	public function test_encode_throws_on_invalid_utf8()
	{
		$encoder = new \phpbb\schema_org\json_ld_encoder;

		$this->expectException(\JsonException::class);
		$encoder->encode(['name' => "\xB1\x31"]);
	}
}
