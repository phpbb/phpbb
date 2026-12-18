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

class phpbb_schema_org_breadcrumb_builder_test extends phpbb_test_case
{
	public function test_build_breadcrumbs()
	{
		$builder = new \phpbb\schema_org\breadcrumb_builder;

		$data = $builder->build([
			[
				'name'	=> 'Board index',
				'url'	=> 'https://example.com/index.php',
			],
			[
				'name'	=> 'Test forum',
				'url'	=> 'https://example.com/viewforum.php?f=2',
			],
			[
				'name'	=> 'Topic & "quotes"',
				'url'	=> 'https://example.com/viewtopic.php?t=10&start=10',
			],
		]);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('BreadcrumbList', $data['@type']);
		$this->assertCount(3, $data['itemListElement']);
		$this->assertSame([
			'@type'		=> 'ListItem',
			'position'	=> 1,
			'name'		=> 'Board index',
			'item'		=> 'https://example.com/index.php',
		], $data['itemListElement'][0]);
		$this->assertSame(2, $data['itemListElement'][1]['position']);
		$this->assertSame(3, $data['itemListElement'][2]['position']);
		$this->assertSame('Topic & "quotes"', $data['itemListElement'][2]['name']);
	}

	public function test_build_breadcrumbs_skips_incomplete_items()
	{
		$builder = new \phpbb\schema_org\breadcrumb_builder;

		$data = $builder->build([
			[
				'name'	=> '',
				'url'	=> 'https://example.com/index.php',
			],
			[
				'name'	=> 'Forum',
				'url'	=> '',
			],
			[
				'name'	=> 'Topic',
				'url'	=> 'https://example.com/viewtopic.php?t=10',
			],
		]);

		$this->assertCount(1, $data['itemListElement']);
		$this->assertSame(1, $data['itemListElement'][0]['position']);
		$this->assertSame('Topic', $data['itemListElement'][0]['name']);
	}
}
