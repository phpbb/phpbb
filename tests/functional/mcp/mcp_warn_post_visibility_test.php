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
* Warning users for posts as a moderator with m_warn but without m_approve
*/
#[Group('functional')]
class phpbb_functional_mcp_warn_post_visibility_test extends phpbb_functional_test_case
{
	const MODERATOR = 'warn-moderator';
	const POSTER = 'warn-poster';

	public function test_setup()
	{
		$this->add_lang(['acp/common', 'acp/forums', 'acp/permissions']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		// Forum
		$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('CREATE_FORUM'))->form([
			'forum_name'	=> 'Warn Visibility #1',
		]);
		$crawler = self::submit($form);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form([
			'forum_perm_from'	=> 2,
		]);
		$crawler = self::submit($form);
		$this->assertContainsLang('FORUM_CREATED', $crawler->text());
		$forum_id = $this->get_forum_id('Warn Visibility #1');

		// Global moderator without m_approve
		$data['user_id'] = $this->create_user(self::MODERATOR);
		$this->add_user_group('GLOBAL_MODERATORS', [self::MODERATOR]);
		$this->set_moderator_m_approve($data['user_id'], ACL_NEVER);

		// Topic with an approved and a soft deleted reply
		$post = $this->create_topic($forum_id, 'Warn Visibility Topic', 'This is the first post.');
		$data['topic_id'] = (int) $post['topic_id'];

		$reply = $this->create_post($forum_id, $post['topic_id'], 'Re: Warn Visibility approved', 'Approved warn visibility reply');
		$data['posts']['approved'] = (int) $reply['post_id'];

		$reply = $this->create_post($forum_id, $post['topic_id'], 'Re: Warn Visibility soft deleted', 'Soft deleted warn visibility reply');
		$data['posts']['softdeleted'] = (int) $reply['post_id'];

		$this->add_lang('posting');
		$crawler = self::request('GET', "posting.php?mode=delete&f=$forum_id&p={$data['posts']['softdeleted']}&sid={$this->sid}");
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED', $crawler->text());

		// Unapproved reply by a newly registered user
		$this->logout();
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_post($forum_id, $data['topic_id'], 'Re: Warn Visibility unapproved', 'Unapproved warn visibility reply', [], 'POST_STORED_MOD');
		$data['posts']['unapproved'] = $this->get_post_id('Re: Warn Visibility unapproved');

		$this->set_flood_interval(15);
		$this->logout();

		return $data;
	}

	public static function data_warn_post()
	{
		return [
			'approved post'		=> ['approved', 'Approved warn visibility reply', true],
			'soft deleted post'	=> ['softdeleted', 'Soft deleted warn visibility reply', false],
			'unapproved post'	=> ['unapproved', 'Unapproved warn visibility reply', false],
		];
	}

	#[Depends('test_setup')]
	#[DataProvider('data_warn_post')]
	public function test_warn_post($post, $post_text, $is_visible, $data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=warn&mode=warn_post&p={$data['posts'][$post]}&sid={$this->sid}");

		if ($is_visible)
		{
			$this->assertContainsLang('MCP_WARN_POST', $crawler->text());
			$this->assertStringContainsString($post_text, $crawler->text());
		}
		else
		{
			$this->assertContainsLang('NO_POST', $crawler->text());
			$this->assertNotContainsLang('MCP_WARN_POST', $crawler->text());
			$this->assertStringNotContainsString($post_text, $crawler->text());
		}

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_warn_hidden_post_with_m_approve($data)
	{
		// Grant m_approve to the moderator
		$this->add_lang('acp/permissions');
		$this->login();
		$this->admin_login();
		$this->set_moderator_m_approve($data['user_id'], ACL_YES);
		$this->logout();

		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=warn&mode=warn_post&p={$data['posts']['softdeleted']}&sid={$this->sid}");
		$this->assertContainsLang('MCP_WARN_POST', $crawler->text());
		$this->assertStringContainsString('Soft deleted warn visibility reply', $crawler->text());

		$this->logout();

		// Restore the moderator's permissions
		$this->login();
		$this->admin_login();
		$this->set_moderator_m_approve($data['user_id'], ACL_NEVER);
		$this->logout();
	}

	/**
	 * Set m_approve for the moderator, requires an admin session
	 *
	 * @param int $user_id User ID
	 * @param int $setting ACL_YES, ACL_NO or ACL_NEVER
	 */
	protected function set_moderator_m_approve($user_id, $setting)
	{
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&icat=16&mode=setting_user_global&user_id[0]=$user_id&type=m_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_PERMISSIONS'))->form();
		$form->setValues(["setting[$user_id][0][m_approve]" => $setting]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());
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

	protected function get_post_id($post_subject)
	{
		$sql = 'SELECT post_id
			FROM ' . POSTS_TABLE . "
			WHERE post_subject = '" . $this->get_db()->sql_escape($post_subject) . "'";
		$result = $this->get_db()->sql_query($sql);
		$post_id = (int) $this->get_db()->sql_fetchfield('post_id');
		$this->get_db()->sql_freeresult($result);

		return $post_id;
	}
}
