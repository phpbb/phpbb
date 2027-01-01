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
class phpbb_functional_schema_org_test extends phpbb_functional_test_case
{
	protected function get_json_ld($crawler): array
	{
		$nodes = $crawler->filter('script[type="application/ld+json"]');
		$this->assertGreaterThan(0, $nodes->count(), 'Expected a JSON-LD block');

		foreach ($nodes as $node)
		{
			$data = json_decode($node->textContent, true, 512, JSON_THROW_ON_ERROR);

			if (($data['@type'] ?? '') !== 'BreadcrumbList')
			{
				return $data;
			}
		}

		$this->fail('Expected a non-breadcrumb JSON-LD block');
	}

	protected function assert_no_json_ld($crawler): void
	{
		$this->assertCount(0, $crawler->filter('script[type="application/ld+json"]'));
	}

	protected function assert_no_main_json_ld($crawler): void
	{
		foreach ($crawler->filter('script[type="application/ld+json"]') as $node)
		{
			$data = json_decode($node->textContent, true, 512, JSON_THROW_ON_ERROR);
			$this->assertSame('BreadcrumbList', $data['@type'] ?? '');
		}
	}

	protected function update_config_value(string $name, $value): void
	{
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $this->db->sql_escape((string) $value) . "'
			WHERE config_name = '" . $this->db->sql_escape($name) . "'";
		$this->db->sql_query($sql);
		$this->purge_cache();
	}

	protected function update_post_visibility(int $post_id, int $visibility): void
	{
		$sql = 'UPDATE ' . POSTS_TABLE . '
			SET post_visibility = ' . $visibility . '
			WHERE post_id = ' . $post_id;
		$this->db->sql_query($sql);
	}

	protected function update_topic_visibility(int $topic_id, int $visibility): void
	{
		$sql = 'UPDATE ' . TOPICS_TABLE . '
			SET topic_visibility = ' . $visibility . '
			WHERE topic_id = ' . $topic_id;
		$this->db->sql_query($sql);
	}

	protected function create_forum(string $forum_name): int
	{
		$this->add_lang(['acp/forums', 'acp/common']);

		$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('CREATE_FORUM'))->form([
			'forum_name'	=> $forum_name,
		]);
		$crawler = self::submit($form);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form([
			'forum_perm_from'	=> 2,
		]);
		$crawler = self::submit($form);
		$this->assertContainsLang('FORUM_CREATED', $crawler->text());

		$sql = 'SELECT forum_id
			FROM ' . FORUMS_TABLE . "
			WHERE forum_name = '" . $this->db->sql_escape($forum_name) . "'";
		$result = $this->db->sql_query($sql);
		$forum_id = (int) $this->db->sql_fetchfield('forum_id');
		$this->db->sql_freeresult($result);

		return $forum_id;
	}

	protected function get_item_names(array $data): array
	{
		return array_column($data['mainEntity']['itemListElement'] ?? [], 'name');
	}

	public function test_topic_json_ld()
	{
		$this->login();

		$subject = 'Schema topic & "quotes"';
		$post = $this->create_topic(2, $subject, "Hello [b]world[/b] & \"quotes\" </script>\nSecond line");
		$reply = $this->create_post(2, $post['topic_id'], 'Re: Schema topic', 'Reply with [i]BBCode[/i]');

		$crawler = self::request('GET', "posting.php?mode=edit&p={$post['post_id']}&sid={$this->sid}");
		$form = $crawler->selectButton('Submit')->form();
		$form->setValues([
			'message' => "Hello [b]world[/b] & \"quotes\" </script>\nSecond line edited",
		]);
		$this->submit($form);

		// Make sure the edit timestamp differs from the posting timestamp
		$sql = 'UPDATE ' . POSTS_TABLE . "
			SET post_edit_time = post_time + 60
			WHERE post_id = " . (int) $post['post_id'];
		$this->db->sql_query($sql);

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);

		$topic_url = $data['url'];
		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('DiscussionForumPosting', $data['@type']);
		$this->assertSame($topic_url, $data['mainEntityOfPage']);
		$this->assertStringEndsWith("viewtopic.php?t={$post['topic_id']}", $topic_url);
		$this->assertStringNotContainsString('sid=', $topic_url);
		$this->assertStringNotContainsString('&amp;', $topic_url);
		$this->assertSame($subject, $data['headline']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $data['datePublished']);
		$this->assertArrayHasKey('dateModified', $data);
		$this->assertNotSame($data['datePublished'], $data['dateModified']);
		$this->assertSame('admin', $data['author']['name']);
		$this->assertStringContainsString('memberlist.php?mode=viewprofile&u=2', $data['author']['url']);
		$this->assertStringNotContainsString('&amp;', $data['author']['url']);
		$this->assertSame("Hello world & \"quotes\" </script>\nSecond line edited", $data['text']);
		$this->assertSame(1, $data['commentCount']);
		$this->assertCount(1, $data['comment']);

		$comment = $data['comment'][0];
		$this->assertSame('Comment', $comment['@type']);
		$this->assertStringEndsWith("viewtopic.php?p={$reply['post_id']}#p{$reply['post_id']}", $comment['url']);
		$this->assertSame('Reply with BBCode', $comment['text']);
		$this->assertSame('admin', $comment['author']['name']);
		$this->assertArrayNotHasKey('dateModified', $comment);

		$profile_crawler = self::request('GET', "memberlist.php?mode=viewprofile&u=2&sid={$this->sid}");
		$profile_data = $this->get_json_ld($profile_crawler);
		$this->assertSame($profile_data['mainEntity']['url'], $data['author']['url']);

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&view=print&sid={$this->sid}");
		$this->assert_no_json_ld($crawler);

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&view=show&sid={$this->sid}");
		$this->assert_no_main_json_ld($crawler);
	}

	public function test_multipage_topic_json_ld()
	{
		$this->login();

		$post = $this->create_topic(2, 'Schema multipage topic', 'Opening post text');

		for ($i = 1; $i <= 11; $i++)
		{
			$this->create_post(2, $post['topic_id'], 'Re: Schema multipage topic', 'Multipage reply ' . $i);
		}

		$this->logout();

		$first_page = self::request('GET', "viewtopic.php?t={$post['topic_id']}");
		$first_data = $this->get_json_ld($first_page);

		$this->assertArrayHasKey('mainEntityOfPage', $first_data);
		$this->assertStringEndsWith("viewtopic.php?t={$post['topic_id']}", $first_data['url']);
		$this->assertArrayHasKey('text', $first_data);
		$this->assertSame('Opening post text', $first_data['text']);
		$this->assertSame(11, $first_data['commentCount']);
		$this->assertCount(9, $first_data['comment']);

		$second_page = self::request('GET', "viewtopic.php?t={$post['topic_id']}&start=10");
		$second_data = $this->get_json_ld($second_page);

		$this->assertArrayNotHasKey('mainEntityOfPage', $second_data);
		$this->assertArrayNotHasKey('text', $second_data);
		$this->assertArrayNotHasKey('dateModified', $second_data);
		$this->assertStringEndsWith("viewtopic.php?t={$post['topic_id']}", $second_data['url']);
		$this->assertSame(11, $second_data['commentCount']);
		$this->assertCount(2, $second_data['comment']);
		$this->assertSame('Multipage reply 10', $second_data['comment'][0]['text']);
		$this->assertSame('Multipage reply 11', $second_data['comment'][1]['text']);
	}

	public function test_forum_collection_json_ld()
	{
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$forum_id = $this->create_forum('Schema collection forum');
		$empty_forum_id = $this->create_forum('Schema empty forum');
		$stored_title = 'Forum topic C &lt;/script&gt; & "quotes"';
		$escaped_title = 'Forum topic C </script> & "quotes"';

		$topic_a = $this->create_topic($forum_id, 'Forum topic A', 'Topic A body');
		$topic_b = $this->create_topic($forum_id, 'Forum topic B', 'Topic B body');
		$topic_c = $this->create_topic($forum_id, $escaped_title, 'Topic C body');

		$sql = 'UPDATE ' . TOPICS_TABLE . "
			SET topic_title = '" . $this->db->sql_escape($stored_title) . "',
				topic_last_post_subject = '" . $this->db->sql_escape($stored_title) . "'
			WHERE topic_id = " . (int) $topic_c['topic_id'];
		$this->db->sql_query($sql);
		$this->purge_cache();

		$sql = 'UPDATE ' . FORUMS_TABLE . '
			SET forum_topics_per_page = 2
			WHERE forum_id = ' . (int) $forum_id;
		$this->db->sql_query($sql);

		$topic_d = $this->create_topic($forum_id, 'Forum topic D unapproved', 'Topic D body');
		$topic_e = $this->create_topic($forum_id, 'Forum topic E deleted', 'Topic E body');
		$this->update_topic_visibility((int) $topic_d['topic_id'], ITEM_UNAPPROVED);
		$this->update_topic_visibility((int) $topic_e['topic_id'], ITEM_DELETED);

		$this->logout();

		$crawler = self::request('GET', "viewforum.php?f={$forum_id}");
		$data = $this->get_json_ld($crawler);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('CollectionPage', $data['@type']);
		$this->assertStringEndsWith("viewforum.php?f={$forum_id}", $data['url']);
		$this->assertStringNotContainsString('sid=', $data['url']);
		$this->assertStringNotContainsString('&amp;', $data['url']);
		$this->assertSame('Schema collection forum', $data['name']);
		$this->assertSame('ItemList', $data['mainEntity']['@type']);
		$this->assertCount(2, $data['mainEntity']['itemListElement']);
		$this->assertSame([$escaped_title, 'Forum topic B'], $this->get_item_names($data));

		$items = $data['mainEntity']['itemListElement'];
		$this->assertSame(1, $items[0]['position']);
		$this->assertSame(2, $items[1]['position']);
		$this->assertStringEndsWith("viewtopic.php?t={$topic_c['topic_id']}", $items[0]['url']);
		$this->assertStringEndsWith("viewtopic.php?t={$topic_b['topic_id']}", $items[1]['url']);
		$this->assertStringNotContainsString('&amp;', $items[0]['url']);
		$this->assertStringNotContainsString('sid=', $items[0]['url']);

		$crawler = self::request('GET', "viewforum.php?f={$forum_id}&start=2");
		$second_data = $this->get_json_ld($crawler);
		$this->assertStringEndsWith("viewforum.php?f={$forum_id}&start=2", $second_data['url']);
		$this->assertStringNotContainsString('&amp;', $second_data['url']);
		$this->assertSame(['Forum topic A'], $this->get_item_names($second_data));
		$this->assertSame(1, $second_data['mainEntity']['itemListElement'][0]['position']);
		$this->assertStringEndsWith("viewtopic.php?t={$topic_a['topic_id']}", $second_data['mainEntity']['itemListElement'][0]['url']);

		$crawler = self::request('GET', "viewforum.php?f={$empty_forum_id}");
		$empty_data = $this->get_json_ld($crawler);
		$this->assertSame('CollectionPage', $empty_data['@type']);
		$this->assertSame('Schema empty forum', $empty_data['name']);
		$this->assertArrayNotHasKey('mainEntity', $empty_data);

		// Moderators can see unapproved and deleted topics in the list, but they must not be marked up
		$sql = 'UPDATE ' . FORUMS_TABLE . '
			SET forum_topics_per_page = 10
			WHERE forum_id = ' . (int) $forum_id;
		$this->db->sql_query($sql);

		$this->login();
		$crawler = self::request('GET', "viewforum.php?f={$forum_id}&sid={$this->sid}");
		$moderator_data = $this->get_json_ld($crawler);
		$moderator_names = $this->get_item_names($moderator_data);
		$this->assertNotContains('Forum topic D unapproved', $moderator_names);
		$this->assertNotContains('Forum topic E deleted', $moderator_names);
		$this->assertContains($escaped_title, $moderator_names);

		$this->update_config_value('load_schema_org', 0);

		try
		{
			$crawler = self::request('GET', "viewforum.php?f={$forum_id}&sid={$this->sid}");
			$this->assert_no_json_ld($crawler);
		}
		finally
		{
			$this->update_config_value('load_schema_org', 1);
		}

		$this->admin_login();
		$this->set_flood_interval(15);
	}

	public function test_topic_attachment_media_json_ld()
	{
		$this->login();

		$post = $this->create_topic(2, 'Schema attachment topic', 'Post with [attachment=0]Image[/attachment]', ['upload_files' => 1]);
		$this->create_post(2, $post['topic_id'], 'Re: Schema attachment topic', 'Reply with [attachment=0]Image[/attachment]', ['upload_files' => 1]);

		$this->logout();

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}");
		$data = $this->get_json_ld($crawler);

		$this->assertArrayHasKey('image', $data);
		$this->assertCount(1, $data['image']);
		$this->assertSame('ImageObject', $data['image'][0]['@type']);
		$this->assertStringContainsString('/download/attachment/', $data['image'][0]['contentUrl']);
		$this->assertStringContainsString('valid.jpg', $data['image'][0]['contentUrl']);
		$this->assertMatchesRegularExpression('#^https?://#', $data['image'][0]['contentUrl']);
		$this->assertStringNotContainsString('sid=', $data['image'][0]['contentUrl']);
		$this->assertStringNotContainsString('&amp;', $data['image'][0]['contentUrl']);
		$this->assertSame('image/jpeg', $data['image'][0]['encodingFormat']);

		$this->assertCount(1, $data['comment']);
		$this->assertArrayHasKey('image', $data['comment'][0]);
		$this->assertSame('ImageObject', $data['comment'][0]['image'][0]['@type']);
		$this->assertStringContainsString('/download/attachment/', $data['comment'][0]['image'][0]['contentUrl']);
	}

	public function test_profile_json_ld_and_avatar()
	{
		$user_id = $this->create_user('schema_org_profile_user');

		$this->login('schema_org_profile_user');

		$crawler = self::request('GET', "memberlist.php?mode=viewprofile&u={$user_id}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);

		$this->assertSame('https://schema.org', $data['@context']);
		$this->assertSame('ProfilePage', $data['@type']);
		$this->assertSame('Person', $data['mainEntity']['@type']);
		$this->assertSame('schema_org_profile_user', $data['mainEntity']['name']);
		$this->assertStringEndsWith("memberlist.php?mode=viewprofile&u={$user_id}", $data['mainEntity']['url']);
		$this->assertStringNotContainsString('&amp;', $data['mainEntity']['url']);
		$this->assertSame((string) $user_id, $data['mainEntity']['identifier']);
		$this->assertArrayNotHasKey('image', $data['mainEntity']);
		$this->assertArrayNotHasKey('agentInteractionStatistic', $data['mainEntity']);
		$this->assertArrayNotHasKey('dateCreated', $data['mainEntity']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $data['dateCreated']);

		$topic = $this->create_topic(2, 'Schema profile user topic', 'Post by profile user');

		$crawler = self::request('GET', "memberlist.php?mode=viewprofile&u={$user_id}&sid={$this->sid}");
		$profile_data = $this->get_json_ld($crawler);
		$this->assertSame(1, $profile_data['mainEntity']['agentInteractionStatistic']['userInteractionCount']);
		$this->assertSame('https://schema.org/WriteAction', $profile_data['mainEntity']['agentInteractionStatistic']['interactionType']);

		$crawler = self::request('GET', "viewtopic.php?t={$topic['topic_id']}&sid={$this->sid}");
		$topic_data = $this->get_json_ld($crawler);
		$this->assertSame($profile_data['mainEntity']['url'], $topic_data['author']['url']);

		$this->update_config_value('allow_avatar_gravatar', 1);
		$sql = 'UPDATE ' . USERS_TABLE . "
			SET user_avatar = 'schema@example.com',
				user_avatar_type = 'avatar.driver.gravatar',
				user_avatar_width = 80,
				user_avatar_height = 80
			WHERE user_id = " . (int) $user_id;
		$this->db->sql_query($sql);

		try
		{
			$crawler = self::request('GET', "memberlist.php?mode=viewprofile&u={$user_id}&sid={$this->sid}");
			$avatar_data = $this->get_json_ld($crawler);

			$this->assertArrayHasKey('image', $avatar_data['mainEntity']);
			$this->assertMatchesRegularExpression('#^https?://gravatar\.com/avatar/#', $avatar_data['mainEntity']['image']);
		}
		finally
		{
			$this->update_config_value('allow_avatar_gravatar', 0);
		}
	}

	public function test_visibility_and_schema_org_switch()
	{
		$this->login();

		$post = $this->create_topic(2, 'Schema visibility topic', 'Visibility opening post');

		$this->logout();
		$reply_user_id = $this->create_user('schema_org_visibility_user');
		$this->login('schema_org_visibility_user');
		$reply = $this->create_post(2, $post['topic_id'], 'Re: Schema visibility topic', 'Visibility reply');
		$this->logout();

		$this->login();

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);
		$this->assertCount(1, $data['comment']);

		$this->update_post_visibility((int) $reply['post_id'], ITEM_DELETED);
		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);
		$this->assertArrayNotHasKey('comment', $data);
		$this->update_post_visibility((int) $reply['post_id'], ITEM_APPROVED);

		$this->update_post_visibility((int) $reply['post_id'], ITEM_UNAPPROVED);
		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);
		$this->assertArrayNotHasKey('comment', $data);
		$this->update_post_visibility((int) $reply['post_id'], ITEM_APPROVED);

		$sql = 'INSERT INTO ' . ZEBRA_TABLE . ' ' . $this->db->sql_build_array('INSERT', [
			'user_id'	=> 2,
			'zebra_id'	=> (int) $reply_user_id,
			'friend'	=> 0,
			'foe'		=> 1,
		]);
		$this->db->sql_query($sql);

		try
		{
			$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
			$data = $this->get_json_ld($crawler);
			$this->assertArrayNotHasKey('comment', $data);
		}
		finally
		{
			$sql = 'DELETE FROM ' . ZEBRA_TABLE . ' WHERE user_id = 2 AND zebra_id = ' . (int) $reply_user_id;
			$this->db->sql_query($sql);
		}

		$this->admin_login();
		$this->add_lang(['acp/board', 'acp/common']);

		try
		{
			$crawler = self::request('GET', 'adm/index.php?i=acp_board&mode=settings&sid=' . $this->sid);
			$this->assertContainsLang('LOAD_SCHEMA_ORG', $crawler->text());

			$form = $crawler->selectButton('submit')->form();
			$form['config[load_schema_org]']->select(0);
			$crawler = self::submit($form);
			$this->assertContainsLang('CONFIG_UPDATED', $crawler->text());

			$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
			$this->assert_no_json_ld($crawler);

			$crawler = self::request('GET', "memberlist.php?mode=viewprofile&u=2&sid={$this->sid}");
			$this->assert_no_json_ld($crawler);
		}
		finally
		{
			$crawler = self::request('GET', 'adm/index.php?i=acp_board&mode=settings&sid=' . $this->sid);
			$form = $crawler->selectButton('submit')->form();
			$form['config[load_schema_org]']->select(1);
			$crawler = self::submit($form);
			$this->assertContainsLang('CONFIG_UPDATED', $crawler->text());
		}

		$crawler = self::request('GET', "viewtopic.php?t={$post['topic_id']}&sid={$this->sid}");
		$data = $this->get_json_ld($crawler);
		$this->assertCount(1, $data['comment']);
	}
}
