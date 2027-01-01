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

class phpbb_schema_org_profile_builder_test extends phpbb_test_case
{
	public function test_build_profile_with_optional_fields()
	{
		$builder = new \phpbb\schema_org\profile_builder;

		$data = $builder->build([
			'name'			=> 'Alice',
			'url'			=> 'https://example.com/memberlist.php?mode=viewprofile&u=42',
			'identifier'	=> '42',
			'image'			=> 'https://example.com/images/avatars/upload/avatar.jpg',
			'date_created'	=> 1741608000,
			'post_count'	=> 128,
		]);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('ProfilePage', $data['@type']);
		$this->assertSame(gmdate(DATE_RFC3339, 1741608000), $data['dateCreated']);
		$this->assertSame([
			'@type'					=> 'Person',
			'name'					=> 'Alice',
			'url'					=> 'https://example.com/memberlist.php?mode=viewprofile&u=42',
			'identifier'			=> '42',
			'image'					=> 'https://example.com/images/avatars/upload/avatar.jpg',
			'agentInteractionStatistic'	=> [
				'@type'					=> 'InteractionCounter',
				'interactionType'		=> 'https://schema.org/WriteAction',
				'userInteractionCount'	=> 128,
			],
		], $data['mainEntity']);
	}

	public function test_build_profile_without_optional_fields()
	{
		$builder = new \phpbb\schema_org\profile_builder;

		$data = $builder->build([
			'name'			=> 'Guest user',
			'url'			=> 'https://example.com/memberlist.php?mode=viewprofile&u=7',
			'identifier'	=> 7,
			'image'			=> '',
			'date_created'	=> null,
			'post_count'	=> 0,
		]);

		$this->assertArrayNotHasKey('dateCreated', $data);
		$this->assertSame([
			'@type'			=> 'Person',
			'name'			=> 'Guest user',
			'url'			=> 'https://example.com/memberlist.php?mode=viewprofile&u=7',
			'identifier'	=> '7',
		], $data['mainEntity']);
	}
}
