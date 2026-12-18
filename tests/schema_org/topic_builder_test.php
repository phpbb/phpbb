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

class phpbb_schema_org_topic_builder_test extends phpbb_test_case
{
	public function test_first_page_with_comments()
	{
		$builder = new \phpbb\schema_org\topic_builder;

		$data = $builder->build([
			'url'				=> 'https://example.com/viewtopic.php?t=10',
			'page_url'			=> 'https://example.com/viewtopic.php?t=10',
			'is_first_page'		=> true,
			'headline'			=> 'Topic title',
			'author_name'		=> 'Alice',
			'author_url'		=> 'https://example.com/memberlist.php?mode=viewprofile&u=2',
			'date_published'	=> 1766053200,
			'date_modified'		=> 1766056800,
			'text'				=> "Post body\nsecond line",
			'comment_count'		=> 2,
		], [
			[
				'url'				=> 'https://example.com/viewtopic.php?p=11#p11',
				'author_name'		=> 'Bob',
				'author_url'		=> null,
				'date_published'	=> 1766053260,
				'date_modified'		=> null,
				'text'				=> 'Reply body',
			],
			[
				'url'				=> 'https://example.com/viewtopic.php?p=12#p12',
				'author_name'		=> 'Guest',
				'author_url'		=> null,
				'date_published'	=> 1766053320,
				'date_modified'		=> 1766053380,
				'text'				=> 'Second reply',
			],
		]);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('DiscussionForumPosting', $data['@type']);
		$this->assertSame('https://example.com/viewtopic.php?t=10', $data['mainEntityOfPage']);
		$this->assertSame('https://example.com/viewtopic.php?t=10', $data['url']);
		$this->assertSame('Topic title', $data['headline']);
		$this->assertSame(gmdate(DATE_RFC3339, 1766053200), $data['datePublished']);
		$this->assertSame(gmdate(DATE_RFC3339, 1766056800), $data['dateModified']);
		$this->assertSame([
			'@type'	=> 'Person',
			'name'	=> 'Alice',
			'url'	=> 'https://example.com/memberlist.php?mode=viewprofile&u=2',
		], $data['author']);
		$this->assertSame("Post body\nsecond line", $data['text']);
		$this->assertSame(2, $data['commentCount']);
		$this->assertCount(2, $data['comment']);
		$this->assertSame('Comment', $data['comment'][0]['@type']);
		$this->assertSame('https://example.com/viewtopic.php?p=11#p11', $data['comment'][0]['url']);
		$this->assertSame('Bob', $data['comment'][0]['author']['name']);
		$this->assertArrayNotHasKey('url', $data['comment'][0]['author']);
		$this->assertArrayNotHasKey('dateModified', $data['comment'][0]);
		$this->assertSame(gmdate(DATE_RFC3339, 1766053380), $data['comment'][1]['dateModified']);
	}

	public function test_first_page_without_comments()
	{
		$builder = new \phpbb\schema_org\topic_builder;

		$data = $builder->build([
			'url'				=> 'https://example.com/viewtopic.php?t=10',
			'page_url'			=> 'https://example.com/viewtopic.php?t=10',
			'is_first_page'		=> true,
			'headline'			=> 'No replies',
			'author_name'		=> 'Alice',
			'author_url'		=> null,
			'date_published'	=> 1766053200,
			'date_modified'		=> null,
			'text'				=> 'Only post',
			'comment_count'		=> 0,
		]);

		$this->assertArrayNotHasKey('comment', $data);
		$this->assertArrayNotHasKey('commentCount', $data);
		$this->assertArrayNotHasKey('dateModified', $data);
	}

	public function test_later_page()
	{
		$builder = new \phpbb\schema_org\topic_builder;

		$data = $builder->build([
			'url'				=> 'https://example.com/viewtopic.php?t=10',
			'page_url'			=> 'https://example.com/viewtopic.php?t=10&start=10',
			'is_first_page'		=> false,
			'headline'			=> 'Topic title',
			'author_name'		=> 'Alice',
			'author_url'		=> null,
			'date_published'	=> 1766053200,
			'date_modified'		=> null,
			'text'				=> 'Must not be included',
			'comment_count'		=> 12,
		], [
			[
				'url'				=> 'https://example.com/viewtopic.php?p=20#p20',
				'author_name'		=> 'Bob',
				'author_url'		=> null,
				'date_published'	=> 1766053260,
				'date_modified'		=> null,
				'text'				=> 'Page two reply',
			],
		]);

		$this->assertArrayNotHasKey('mainEntityOfPage', $data);
		$this->assertArrayNotHasKey('text', $data);
		$this->assertArrayNotHasKey('dateModified', $data);
		$this->assertSame('https://example.com/viewtopic.php?t=10', $data['url']);
		$this->assertSame(12, $data['commentCount']);
		$this->assertCount(1, $data['comment']);
		$this->assertSame('Page two reply', $data['comment'][0]['text']);
	}

	public function test_empty_comment_is_skipped()
	{
		$builder = new \phpbb\schema_org\topic_builder;

		$data = $builder->build([
			'url'				=> 'https://example.com/viewtopic.php?t=10',
			'page_url'			=> 'https://example.com/viewtopic.php?t=10',
			'is_first_page'		=> true,
			'headline'			=> 'Topic title',
			'author_name'		=> 'Alice',
			'author_url'		=> null,
			'date_published'	=> 1766053200,
			'date_modified'		=> null,
			'text'				=> 'Only post',
			'comment_count'		=> 1,
		], [
			[
				'url'				=> 'https://example.com/viewtopic.php?p=11#p11',
				'author_name'		=> 'Bob',
				'author_url'		=> null,
				'date_published'	=> 1766053260,
				'date_modified'		=> null,
				'text'				=> " \n ",
			],
		]);

		$this->assertArrayNotHasKey('comment', $data);
		$this->assertSame(1, $data['commentCount']);
	}
}
