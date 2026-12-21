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
class phpbb_functional_mcp_delete_post_test extends phpbb_functional_test_case
{
	public function test_permanently_delete_softdeleted_posts()
	{
		$this->add_lang(['common', 'mcp', 'posting']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$topic = $this->create_topic(2, 'Soft delete permanent delete test', 'Soft delete permanent delete topic');
		$reply_from_topic = $this->create_post(2, $topic['topic_id'], 'Re: Soft delete permanent delete test (topic)', 'Soft deleted reply deleted from topic');
		$reply_from_mcp = $this->create_post(2, $topic['topic_id'], 'Re: Soft delete permanent delete test (MCP)', 'Soft deleted reply deleted from MCP');

		$this->set_flood_interval(15);

		foreach ([$reply_from_topic, $reply_from_mcp] as $reply)
		{
			$crawler = self::request('GET', "posting.php?mode=delete&f=2&p={$reply['post_id']}&sid={$this->sid}");
			$form = $crawler->selectButton($this->lang('YES'))->form();
			$crawler = self::submit($form);
			$this->assertContainsLang('POST_DELETED', $crawler->text());
			$this->assertEquals(ITEM_DELETED, $this->get_post_visibility($reply['post_id']));
		}

		// Permanently delete a soft deleted post using the Delete button in the topic
		$crawler = self::request('GET', "viewtopic.php?t={$topic['topic_id']}&sid={$this->sid}");
		$form = $crawler->filter('#p' . $reply_from_topic['post_id'])->selectButton($this->lang('DELETE'))->form();
		$crawler = self::submit($form);
		$this->assertStringContainsString('Permanently delete this post', $crawler->filter('html')->text());

		$form = $crawler->selectButton($this->lang('YES'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED_SUCCESS', $crawler->text());
		$this->assertFalse($this->get_post_visibility($reply_from_topic['post_id']));

		// Permanently delete a soft deleted post via MCP topic view
		$crawler = self::request('GET', "mcp.php?i=main&mode=topic_view&t={$topic['topic_id']}&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form()->disableValidation()->setValues([
			'action' => 'delete_post',
			'post_id_list' => [$reply_from_mcp['post_id']],
		]);
		$crawler = self::submit($form);
		$this->assertStringContainsString('Permanently delete this post', $crawler->filter('html')->text());

		$form = $crawler->selectButton($this->lang('YES'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED_SUCCESS', $crawler->text());
		$this->assertFalse($this->get_post_visibility($reply_from_mcp['post_id']));
	}

	protected function get_post_visibility($post_id)
	{
		$sql = 'SELECT post_visibility
			FROM ' . POSTS_TABLE . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$visibility = $this->get_db()->sql_fetchfield('post_visibility');
		$this->get_db()->sql_freeresult($result);

		return $visibility === false ? false : (int) $visibility;
	}
}
