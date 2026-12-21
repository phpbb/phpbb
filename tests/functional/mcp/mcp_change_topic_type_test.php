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

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;

/**
* Changing the topic type requires moderator permissions in the forum or being the topic poster
*/
#[Group('functional')]
class phpbb_functional_mcp_change_topic_type_test extends phpbb_functional_test_case
{
	const USER = 'topic-type-user';

	public function test_setup()
	{
		$this->add_lang(['acp/common', 'acp/forums', 'acp/permissions']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];
		$data['forums']['user'] = $this->create_forum('Topic Type #1');
		$data['forums']['moderator'] = $this->create_forum('Topic Type #2');

		// Topics of another user
		foreach (['quickmod', 'topic_list'] as $topic)
		{
			$post = $this->create_topic($data['forums']['user'], "Topic Type Other $topic", 'Topic of another user');
			$data['topics'][$topic] = (int) $post['topic_id'];
		}

		// User with f_sticky but without moderator permissions
		$data['user_id'] = $this->create_user(self::USER);
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_user_local&user_id[0]={$data['user_id']}&forum_id[0]={$data['forums']['user']}&type=f_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$form->setValues(["setting[{$data['user_id']}][{$data['forums']['user']}][f_sticky]" => ACL_YES]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());

		$this->set_flood_interval(15);
		$this->logout();

		// Own topic of the user
		$this->login(self::USER);
		$post = $this->create_topic($data['forums']['user'], 'Topic Type Own', 'Topic of the user');
		$data['topics']['own'] = (int) $post['topic_id'];
		$data['posts']['own'] = (int) $post['post_id'];
		$this->logout();

		foreach ($data['topics'] as $topic_id)
		{
			$this->assertEquals(POST_NORMAL, $this->get_topic_type($topic_id));
		}

		return $data;
	}

	#[Depends('test_setup')]
	public function test_make_own_topic_sticky($data)
	{
		$this->login(self::USER);

		$this->change_topic_type("mcp.php?quickmod=1&action=make_sticky&f={$data['forums']['user']}&t={$data['topics']['own']}&sid={$this->sid}");
		$this->assertEquals(POST_STICKY, $this->get_topic_type($data['topics']['own']));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_make_other_topic_sticky_quickmod($data)
	{
		$this->login(self::USER);

		// Post of the own topic but topic id of another user's topic
		$this->change_topic_type("mcp.php?quickmod=1&action=make_sticky&f={$data['forums']['user']}&p={$data['posts']['own']}&t={$data['topics']['quickmod']}&sid={$this->sid}");
		$this->assertEquals(POST_NORMAL, $this->get_topic_type($data['topics']['quickmod']));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_make_other_topic_sticky_moderator_elsewhere($data)
	{
		// Make the user a moderator of another forum
		$this->add_lang('acp/permissions');
		$this->login();
		$this->admin_login();
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_mod_local&user_id[0]={$data['user_id']}&forum_id[0]={$data['forums']['moderator']}&type=m_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$form->setValues(["setting[{$data['user_id']}][{$data['forums']['moderator']}][m_lock]" => ACL_YES]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());
		$this->logout();

		$this->login(self::USER);

		$this->change_topic_type("mcp.php?i=main&mode=forum_view&f={$data['forums']['moderator']}&action=make_sticky&topic_id_list[0]={$data['topics']['topic_list']}&sid={$this->sid}");
		$this->assertEquals(POST_NORMAL, $this->get_topic_type($data['topics']['topic_list']));

		$this->logout();
	}

	/**
	 * Request a topic type change and confirm it if a confirm box is shown
	 *
	 * @param string $url MCP url
	 */
	protected function change_topic_type($url)
	{
		$this->add_lang('common');
		$crawler = self::request('GET', $url);

		$confirm = $crawler->selectButton($this->lang('YES'));
		if ($confirm->count())
		{
			self::submit($confirm->form());
		}
	}

	protected function create_forum($forum_name)
	{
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
			WHERE forum_name = '" . $this->get_db()->sql_escape($forum_name) . "'";
		$result = $this->get_db()->sql_query($sql);
		$forum_id = (int) $this->get_db()->sql_fetchfield('forum_id');
		$this->get_db()->sql_freeresult($result);

		return $forum_id;
	}

	protected function get_topic_type($topic_id)
	{
		$sql = 'SELECT topic_type
			FROM ' . TOPICS_TABLE . '
			WHERE topic_id = ' . (int) $topic_id;
		$result = $this->get_db()->sql_query($sql);
		$topic_type = (int) $this->get_db()->sql_fetchfield('topic_type');
		$this->get_db()->sql_freeresult($result);

		return $topic_type;
	}
}
