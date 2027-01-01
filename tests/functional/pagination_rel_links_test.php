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
class phpbb_functional_pagination_rel_links_test extends phpbb_functional_test_case
{
	protected function update_config_value(string $name, $value): void
	{
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $this->db->sql_escape((string) $value) . "'
			WHERE config_name = '" . $this->db->sql_escape($name) . "'";
		$this->db->sql_query($sql);
		$this->purge_cache();
	}

	protected function get_config_value(string $name): string
	{
		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = '" . $this->db->sql_escape($name) . "'";
		$result = $this->db->sql_query($sql);
		$value = (string) $this->db->sql_fetchfield('config_value');
		$this->db->sql_freeresult($result);

		return $value;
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

	protected function get_rel_link($crawler, string $rel): ?string
	{
		$nodes = $crawler->filter("link[rel=\"{$rel}\"]");
		if ($nodes->count() === 0)
		{
			return null;
		}

		$href = $nodes->attr('href');
		$this->assertStringNotContainsString('sid=', $href);
		$this->assertStringNotContainsString('&amp;', $href);
		$this->assertMatchesRegularExpression('#^https?://#', $href);

		return $href;
	}

	public function test_topic_rel_links()
	{
		$old_posts_per_page = $this->get_config_value('posts_per_page');
		$old_flood_interval = $this->get_config_value('flood_interval');

		$this->login();
		$this->admin_login();
		$this->update_config_value('flood_interval', 0);

		try
		{
			$forum_id = $this->create_forum('Rel links forum');

			$single = $this->create_topic($forum_id, 'Rel single page topic', 'Single page post');

			$this->update_config_value('posts_per_page', 2);

			$topic = $this->create_topic($forum_id, 'Rel multipage topic', 'Page post 1');
			for ($i = 2; $i <= 5; $i++)
			{
				$this->create_post($forum_id, $topic['topic_id'], 'Re: Rel multipage topic', 'Page post ' . $i);
			}

			$this->logout();

			$crawler = self::request('GET', "viewtopic.php?t={$single['topic_id']}");
			$this->assertStringEndsWith("viewtopic.php?t={$single['topic_id']}", $this->get_rel_link($crawler, 'canonical'));
			$this->assertNull($this->get_rel_link($crawler, 'prev'));
			$this->assertNull($this->get_rel_link($crawler, 'next'));

			$topic_url = "viewtopic.php?t={$topic['topic_id']}";

			$crawler = self::request('GET', $topic_url);
			$this->assertNull($this->get_rel_link($crawler, 'prev'));
			$next = $this->get_rel_link($crawler, 'next');
			$this->assertStringEndsWith($topic_url . '&start=2', $next);

			$crawler = self::request('GET', $topic_url . '&start=2');
			$this->assertStringEndsWith($topic_url, $this->get_rel_link($crawler, 'prev'));
			$this->assertStringEndsWith($topic_url . '&start=4', $this->get_rel_link($crawler, 'next'));

			$crawler = self::request('GET', $topic_url . '&start=4');
			$this->assertStringEndsWith($topic_url . '&start=2', $this->get_rel_link($crawler, 'prev'));
			$this->assertNull($this->get_rel_link($crawler, 'next'));

			$crawler = self::request('GET', $topic_url . '&view=print');
			$this->assertNull($this->get_rel_link($crawler, 'prev'));
			$this->assertNull($this->get_rel_link($crawler, 'next'));

			$crawler = self::request('GET', $topic_url . '&view=show');
			$this->assertNull($this->get_rel_link($crawler, 'prev'));
			$this->assertNull($this->get_rel_link($crawler, 'next'));

			$sql = 'UPDATE ' . FORUMS_TABLE . '
				SET forum_topics_per_page = 2
				WHERE forum_id = ' . (int) $forum_id;
			$this->db->sql_query($sql);

			$this->login();
			for ($i = 1; $i <= 2; $i++)
			{
				$this->create_topic($forum_id, 'Rel forum topic ' . $i, 'Rel forum post ' . $i);
			}

			$this->logout();

			$forum_url = "viewforum.php?f={$forum_id}";
			$crawler = self::request('GET', $forum_url);
			$this->assertStringEndsWith($forum_url, $this->get_rel_link($crawler, 'canonical'));
			$this->assertNull($this->get_rel_link($crawler, 'prev'));
			$this->assertStringEndsWith($forum_url . '&start=2', $this->get_rel_link($crawler, 'next'));

			$crawler = self::request('GET', $forum_url . '&start=2');
			$this->assertStringEndsWith($forum_url, $this->get_rel_link($crawler, 'prev'));
			$this->assertNull($this->get_rel_link($crawler, 'next'));
		}
		finally
		{
			$this->update_config_value('posts_per_page', $old_posts_per_page);
			$this->update_config_value('flood_interval', $old_flood_interval);
		}
	}
}
