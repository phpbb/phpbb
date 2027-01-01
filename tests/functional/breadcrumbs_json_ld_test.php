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

use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class phpbb_functional_breadcrumbs_json_ld_test extends phpbb_functional_test_case
{
	protected function get_breadcrumb_ld($crawler): array
	{
		foreach ($crawler->filter('script[type="application/ld+json"]') as $node)
		{
			$data = json_decode($node->textContent, true, 512, JSON_THROW_ON_ERROR);

			if (($data['@type'] ?? '') === 'BreadcrumbList')
			{
				return $data;
			}
		}

		$this->fail('Expected a BreadcrumbList JSON-LD block');
	}

	protected function assert_breadcrumb_entries(array $data, int $count): void
	{
		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('BreadcrumbList', $data['@type']);
		$this->assertCount($count, $data['itemListElement']);

		$expected_position = 1;
		foreach ($data['itemListElement'] as $item)
		{
			$this->assertSame('ListItem', $item['@type']);
			$this->assertSame($expected_position++, $item['position']);
			$this->assertNotSame('', $item['name']);
			$this->assertMatchesRegularExpression('#^https?://#', $item['item']);
			$this->assertStringNotContainsString('sid=', $item['item']);
			$this->assertStringNotContainsString('&amp;', $item['item']);
		}
	}

	public function test_breadcrumbs_json_ld_pages()
	{
		$crawler = self::request('GET', 'index.php');
		$data = $this->get_breadcrumb_ld($crawler);
		$this->assert_breadcrumb_entries($data, 1);
		$this->assertStringEndsWith('index.php', rtrim($data['itemListElement'][0]['item'], '/'));
		$this->assertCount(0, $crawler->filter('#nav-breadcrumbs [itemscope], #nav-breadcrumbs [itemtype], #nav-breadcrumbs [itemprop]'));

		$this->login();
		$topic = $this->create_topic(2, 'Breadcrumb topic', 'Breadcrumb post');
		$this->logout();

		$crawler = self::request('GET', "viewtopic.php?t={$topic['topic_id']}");
		$data = $this->get_breadcrumb_ld($crawler);
		$this->assert_breadcrumb_entries($data, 3);
		$this->assertStringEndsWith('viewforum.php?f=2', $data['itemListElement'][2]['item']);
		$this->assertCount(0, $crawler->filter('#nav-breadcrumbs [itemscope], #nav-breadcrumbs [itemtype], #nav-breadcrumbs [itemprop]'));

		$crawler = self::request('GET', 'viewforum.php?f=2');
		$data = $this->get_breadcrumb_ld($crawler);
		$this->assert_breadcrumb_entries($data, 3);
		$this->assertStringEndsWith('viewforum.php?f=2', $data['itemListElement'][2]['item']);

		$this->login();
		$user_id = $this->create_user('breadcrumb_profile_user');
		$crawler = self::request('GET', "memberlist.php?mode=viewprofile&u={$user_id}&sid={$this->sid}");
		$data = $this->get_breadcrumb_ld($crawler);
		$this->assert_breadcrumb_entries($data, 3);
		$this->assertSame('breadcrumb_profile_user', $data['itemListElement'][2]['name']);
		$this->assertStringEndsWith("memberlist.php?mode=viewprofile&u={$user_id}", $data['itemListElement'][2]['item']);

		$crawler = self::request('GET', 'index.php/help/faq');
		$data = $this->get_breadcrumb_ld($crawler);
		$this->assert_breadcrumb_entries($data, 2);
		$this->assertStringEndsWith('help/faq', $data['itemListElement'][1]['item']);

		$this->logout();
	}
}
