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
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;

/**
* MCP views of a forum require read permissions in that forum
*/
#[Group('functional')]
class phpbb_functional_mcp_forum_read_test extends phpbb_functional_test_case
{
	const MODERATOR = 'forum-read-moderator';
	const POSTER = 'forum-read-poster';

	public function test_setup()
	{
		$this->add_lang(['acp/common', 'acp/forums', 'acp/permissions', 'common', 'mcp', 'posting']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];

		// Readable post for the post id passed to the MCP
		$post = $this->create_topic(2, 'Forum Read Readable Topic', 'Readable forum read topic');
		$data['readable_post_id'] = (int) $post['post_id'];

		// Forum the moderator can not read
		$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('CREATE_FORUM'))->form([
			'forum_name'	=> 'Forum Read Hidden',
		]);
		$crawler = self::submit($form);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form([
			'forum_perm_from'	=> 2,
		]);
		$crawler = self::submit($form);
		$this->assertContainsLang('FORUM_CREATED', $crawler->text());
		$data['forum_id'] = $this->get_forum_id('Forum Read Hidden');

		// Global moderator without f_read in the hidden forum
		$data['user_id'] = $this->create_user(self::MODERATOR);
		$this->add_user_group('GLOBAL_MODERATORS', [self::MODERATOR]);
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_user_local&user_id[0]={$data['user_id']}&forum_id[0]={$data['forum_id']}&type=f_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$form->setValues(["setting[{$data['user_id']}][{$data['forum_id']}][f_read]" => ACL_NEVER]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());

		// Reported topic in the hidden forum
		$post = $this->create_topic($data['forum_id'], 'Forum Read Hidden Topic', 'Hidden forum read topic');
		$crawler = self::request('GET', "index.php/post/{$post['post_id']}/report");
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_REPORTED_SUCCESS', $crawler->text());

		// Locked and permanently deleted topic in the hidden forum
		$post = $this->create_topic($data['forum_id'], 'Forum Read Deleted Topic', 'Deleted forum read topic');
		$data['deleted_topic_id'] = (int) $post['topic_id'];

		$crawler = self::request('GET', "mcp.php?quickmod=1&action=lock&f={$data['forum_id']}&t={$data['deleted_topic_id']}&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('YES'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('TOPIC_LOCKED_SUCCESS', $crawler->text());

		$crawler = self::request('GET', "mcp.php?quickmod=1&action=delete_topic&f={$data['forum_id']}&t={$data['deleted_topic_id']}&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('YES'))->form();
		$form['delete_permanent']->tick();
		$crawler = self::submit($form);
		$this->assertContainsLang('TOPIC_DELETED_SUCCESS', $crawler->text());

		$this->set_flood_interval(15);
		$this->logout();

		// Unapproved topic in the hidden forum
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_topic($data['forum_id'], 'Forum Read Unapproved Topic', 'Unapproved forum read topic', [], 'POST_STORED_MOD');
		$this->logout();

		return $data;
	}

	public static function data_forum_views()
	{
		return [
			'forum view'			=> ['i=main&mode=forum_view', 'Forum Read Hidden Topic', ''],
			'unapproved topics'		=> ['i=queue&mode=unapproved_topics', 'Forum Read Unapproved Topic', 'NOT_MODERATOR'],
			'reports'				=> ['i=reports&mode=reports', 'Forum Read Hidden Topic', 'NOT_MODERATOR'],
		];
	}

	#[Depends('test_setup')]
	#[DataProvider('data_forum_views')]
	public function test_forum_views($url, $topic_title, $error, $data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		// Post ids of existing posts in a readable forum and of non-existent posts
		foreach ([$data['readable_post_id'], 999999] as $post_id)
		{
			$crawler = self::request('GET', "mcp.php?$url&f={$data['forum_id']}&p=$post_id&sid={$this->sid}");
			$this->assertStringNotContainsString($topic_title, $crawler->filter('#page-body')->text());

			if ($error)
			{
				$this->assertContainsLang($error, $crawler->filter('#page-body')->text());
			}
		}

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_deleted_topic_logs($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=logs&mode=topic_logs&t={$data['deleted_topic_id']}&sid={$this->sid}", [], false);
		$this->assert_response_html(403);
		$this->assertContainsLang('NOT_AUTHORISED', $crawler->filter('#page-body')->text());
		$this->assertStringNotContainsString('Forum Read Deleted Topic', $crawler->filter('#page-body')->text());

		$this->logout();
	}

	protected function get_forum_id($forum_name)
	{
		$sql = 'SELECT forum_id
			FROM ' . FORUMS_TABLE . "
			WHERE forum_name = '" . $this->get_db()->sql_escape($forum_name) . "'";
		$result = $this->get_db()->sql_query($sql);
		$forum_id = (int) $this->get_db()->sql_fetchfield('forum_id');
		$this->get_db()->sql_freeresult($result);

		return $forum_id;
	}
}
