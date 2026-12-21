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
* Reports of posts the moderator can not see are not listed
*/
#[Group('functional')]
class phpbb_functional_mcp_reports_visibility_test extends phpbb_functional_test_case
{
	const MODERATOR = 'report-moderator';
	const POSTER = 'report-poster';

	public function test_setup()
	{
		$this->add_lang(['acp/common', 'acp/forums', 'acp/permissions', 'mcp', 'posting']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];

		// Forum
		$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('CREATE_FORUM'))->form([
			'forum_name'	=> 'Report Visibility #1',
		]);
		$crawler = self::submit($form);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form([
			'forum_perm_from'	=> 2,
		]);
		$crawler = self::submit($form);
		$this->assertContainsLang('FORUM_CREATED', $crawler->text());
		$data['forum_id'] = $this->get_forum_id('Report Visibility #1');

		// Global moderator without m_approve
		$data['user_id'] = $this->create_user(self::MODERATOR);
		$this->add_user_group('GLOBAL_MODERATORS', [self::MODERATOR]);
		$this->set_moderator_m_approve($data['user_id'], ACL_NEVER);

		// Topic with an approved and a soft deleted reported reply
		$post = $this->create_topic($data['forum_id'], 'Report Visibility Topic', 'Report visibility first post');
		$data['topic_id'] = (int) $post['topic_id'];

		$reply = $this->create_post($data['forum_id'], $data['topic_id'], 'Report Visibility approved', 'Approved report visibility reply');
		$data['posts']['approved'] = (int) $reply['post_id'];

		$reply = $this->create_post($data['forum_id'], $data['topic_id'], 'Report Visibility soft deleted', 'Soft deleted report visibility reply');
		$data['posts']['softdeleted'] = (int) $reply['post_id'];

		// Unapproved reply by a newly registered user
		$this->logout();
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_post($data['forum_id'], $data['topic_id'], 'Report Visibility unapproved', 'Unapproved report visibility reply', [], 'POST_STORED_MOD');
		$data['posts']['unapproved'] = $this->get_post_id('Report Visibility unapproved');
		$this->logout();

		// Report all replies and soft delete one of them afterwards
		$this->login();
		foreach ($data['posts'] as $post_id)
		{
			$crawler = self::request('GET', "index.php/post/$post_id/report");
			$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
			$crawler = self::submit($form);
			$this->assertContainsLang('POST_REPORTED_SUCCESS', $crawler->text());
		}

		$crawler = self::request('GET', "posting.php?mode=delete&f={$data['forum_id']}&p={$data['posts']['softdeleted']}&sid={$this->sid}");
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED', $crawler->text());

		$this->admin_login();
		$this->set_flood_interval(15);
		$this->logout();

		return $data;
	}

	#[Depends('test_setup')]
	public function test_report_notifications($data)
	{
		// Moderators without m_approve are not notified about reports of unapproved posts
		$this->assertTrue($this->has_report_notification($data['user_id'], $data['posts']['approved']));
		$this->assertFalse($this->has_report_notification($data['user_id'], $data['posts']['unapproved']));
	}

	#[Depends('test_setup')]
	public function test_reports_list($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=reports&mode=reports&f={$data['forum_id']}&sid={$this->sid}");
		$this->assertStringContainsString('Report Visibility approved', $crawler->filter('#page-body')->text());
		$this->assertStringNotContainsString('Report Visibility soft deleted', $crawler->filter('#page-body')->text());
		$this->assertStringNotContainsString('Report Visibility unapproved', $crawler->filter('#page-body')->text());
		$this->assertMatchesRegularExpression('/\b1 report\b/', $crawler->filter('#page-body')->text());

		// All forums
		$crawler = self::request('GET', "mcp.php?i=reports&mode=reports&sid={$this->sid}");
		$this->assertStringContainsString('Report Visibility approved', $crawler->filter('#page-body')->text());
		$this->assertStringNotContainsString('Report Visibility soft deleted', $crawler->filter('#page-body')->text());
		$this->assertStringNotContainsString('Report Visibility unapproved', $crawler->filter('#page-body')->text());
		$this->assert_reports_total($crawler);

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_reports_all_forums_with_local_m_approve($data)
	{
		$this->add_lang('acp/permissions');
		$this->login();
		$this->admin_login();
		$this->set_moderator_local_m_approve($data['user_id'], $data['forum_id'], ACL_YES);
		$this->logout();

		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=reports&mode=reports&sid={$this->sid}");
		$this->assertStringContainsString('Report Visibility approved', $crawler->filter('#page-body')->text());
		$this->assertStringContainsString('Report Visibility soft deleted', $crawler->filter('#page-body')->text());
		$this->assertStringContainsString('Report Visibility unapproved', $crawler->filter('#page-body')->text());
		$this->assert_reports_total($crawler);

		$crawler = self::request('GET', "mcp.php?i=main&mode=front&sid={$this->sid}");
		$reports = $this->get_front_reports_panel($crawler);
		$this->assertStringContainsString('Report Visibility soft deleted', $reports);
		$this->assertStringContainsString('Report Visibility unapproved', $reports);

		$this->logout();

		// Restore the moderator's permissions
		$this->login();
		$this->admin_login();
		$this->set_moderator_local_m_approve($data['user_id'], $data['forum_id'], ACL_NO);
		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_mcp_front_reports($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=main&mode=front&sid={$this->sid}");
		$reports = $this->get_front_reports_panel($crawler);
		$this->assertStringContainsString('Report Visibility approved', $reports);
		$this->assertStringNotContainsString('Report Visibility soft deleted', $reports);
		$this->assertStringNotContainsString('Report Visibility unapproved', $reports);

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_reports_list_with_m_approve($data)
	{
		$this->add_lang('acp/permissions');
		$this->login();
		$this->admin_login();
		$this->set_moderator_m_approve($data['user_id'], ACL_YES);
		$this->logout();

		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?i=reports&mode=reports&f={$data['forum_id']}&sid={$this->sid}");
		$this->assertStringContainsString('Report Visibility approved', $crawler->filter('#page-body')->text());
		$this->assertStringContainsString('Report Visibility soft deleted', $crawler->filter('#page-body')->text());
		$this->assertStringContainsString('Report Visibility unapproved', $crawler->filter('#page-body')->text());
		$this->assertMatchesRegularExpression('/\b3 reports\b/', $crawler->filter('#page-body')->text());

		$crawler = self::request('GET', "mcp.php?i=main&mode=front&sid={$this->sid}");
		$reports = $this->get_front_reports_panel($crawler);
		$this->assertStringContainsString('Report Visibility soft deleted', $reports);
		$this->assertStringContainsString('Report Visibility unapproved', $reports);

		$this->logout();

		// Restore the moderator's permissions
		$this->login();
		$this->admin_login();
		$this->set_moderator_m_approve($data['user_id'], ACL_NEVER);
		$this->logout();
	}

	/**
	 * Assert the reports total matches the number of listed reports
	 *
	 * @param \Symfony\Component\DomCrawler\Crawler $crawler
	 */
	protected function assert_reports_total($crawler)
	{
		$this->assertEquals(1, preg_match('/\b(\d+) reports?\b/', $crawler->filter('#page-body')->text(), $matches));
		$this->assertLessThanOrEqual(25, (int) $matches[1], 'More reports than fit on one page');
		$this->assertCount((int) $matches[1], $crawler->filter('ul.cplist li.row'));
	}

	/**
	 * Set local m_approve for the moderator, requires an admin session
	 *
	 * @param int $user_id User ID
	 * @param int $forum_id Forum ID
	 * @param int $setting ACL_YES, ACL_NO or ACL_NEVER
	 */
	protected function set_moderator_local_m_approve($user_id, $forum_id, $setting)
	{
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_mod_local&user_id[0]=$user_id&forum_id[0]=$forum_id&type=m_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$form->setValues(["setting[$user_id][$forum_id][m_approve]" => $setting]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());
	}

	/**
	 * Get the text of the latest reports panel on the MCP front page
	 *
	 * @param \Symfony\Component\DomCrawler\Crawler $crawler
	 * @return string
	 */
	protected function get_front_reports_panel($crawler)
	{
		$panel = $crawler->filterXPath("//h3[text()='" . $this->lang('LATEST_REPORTED') . "']/ancestor::div[contains(concat(' ', @class, ' '), ' panel ')][1]");
		$this->assertCount(1, $panel);

		return $panel->text();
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

	protected function has_report_notification($user_id, $post_id)
	{
		$sql = 'SELECT n.notification_id
			FROM ' . NOTIFICATIONS_TABLE . ' n, ' . NOTIFICATION_TYPES_TABLE . " nt
			WHERE nt.notification_type_name = 'notification.type.report_post'
				AND n.notification_type_id = nt.notification_type_id
				AND n.user_id = " . (int) $user_id . '
				AND n.item_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$notification_id = $this->get_db()->sql_fetchfield('notification_id');
		$this->get_db()->sql_freeresult($result);

		return $notification_id !== false;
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
