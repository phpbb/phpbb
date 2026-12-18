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

class phpbb_schema_org_collection_builder_test extends phpbb_test_case
{
	public function test_build_collection_with_items()
	{
		$builder = new \phpbb\schema_org\collection_builder;

		$data = $builder->build([
			'url'	=> 'https://example.com/viewforum.php?f=2&start=2',
			'name'	=> 'Test forum',
		], [
			[
				'url'	=> 'https://example.com/viewtopic.php?t=10',
				'name'	=> 'First topic',
			],
			[
				'url'	=> 'https://example.com/viewtopic.php?t=11',
				'name'	=> 'Second & "quoted" topic',
			],
		]);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('CollectionPage', $data['@type']);
		$this->assertSame('https://example.com/viewforum.php?f=2&start=2', $data['url']);
		$this->assertSame('Test forum', $data['name']);
		$this->assertSame('ItemList', $data['mainEntity']['@type']);
		$this->assertCount(2, $data['mainEntity']['itemListElement']);
		$this->assertSame([
			'@type'		=> 'ListItem',
			'position'	=> 1,
			'url'		=> 'https://example.com/viewtopic.php?t=10',
			'name'		=> 'First topic',
		], $data['mainEntity']['itemListElement'][0]);
		$this->assertSame(2, $data['mainEntity']['itemListElement'][1]['position']);
		$this->assertSame('Second & "quoted" topic', $data['mainEntity']['itemListElement'][1]['name']);
	}

	public function test_build_collection_without_items()
	{
		$builder = new \phpbb\schema_org\collection_builder;

		$data = $builder->build([
			'url'	=> 'https://example.com/viewforum.php?f=2',
			'name'	=> 'Empty forum',
		]);

		$this->assertSame('CollectionPage', $data['@type']);
		$this->assertArrayNotHasKey('mainEntity', $data);
	}

	public function test_build_collection_skips_incomplete_items()
	{
		$builder = new \phpbb\schema_org\collection_builder;

		$data = $builder->build([
			'url'	=> 'https://example.com/viewforum.php?f=2',
			'name'	=> 'Forum',
		], [
			[
				'url'	=> '',
				'name'	=> 'No URL',
			],
			[
				'url'	=> 'https://example.com/viewtopic.php?t=10',
				'name'	=> '',
			],
			[
				'url'	=> 'https://example.com/viewtopic.php?t=11',
				'name'	=> 'Valid topic',
			],
		]);

		$this->assertCount(1, $data['mainEntity']['itemListElement']);
		$this->assertSame(1, $data['mainEntity']['itemListElement'][0]['position']);
		$this->assertSame('Valid topic', $data['mainEntity']['itemListElement'][0]['name']);
	}
}
