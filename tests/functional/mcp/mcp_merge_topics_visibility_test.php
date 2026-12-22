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
* Merging topics as a moderator with m_merge but without m_approve
*/
#[Group('functional')]
class phpbb_functional_mcp_merge_topics_visibility_test extends phpbb_functional_test_case
{
	const MODERATOR = 'merge-moderator';
	const POSTER = 'merge-poster';

	public function test_setup()
	{
		$this->add_lang(['acp/common', 'acp/forums', 'acp/permissions']);
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [
			'forums'	=> [
				'moderated'	=> $this->create_forum('Merge Visibility #1'),
				'foreign'	=> $this->create_forum('Merge Visibility #2'),
			],
		];

		// Moderator with m_merge in the first forum only and without m_approve
		$data['user_id'] = $this->create_user(self::MODERATOR);
		$forum_id = $data['forums']['moderated'];
		$user_id = $data['user_id'];
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_mod_local&user_id[0]=$user_id&forum_id[0]=$forum_id&type=m_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$form->setValues([
			"setting[$user_id][$forum_id][m_merge]"		=> ACL_YES,
			"setting[$user_id][$forum_id][m_approve]"	=> ACL_NEVER,
		]);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());

		// Destination topic
		$post = $this->create_topic($forum_id, 'Merge Visibility Target', 'This is the destination topic.');
		$data['topics']['target'] = (int) $post['topic_id'];

		// Source topic with a soft deleted reply the moderator can't see
		$post = $this->create_topic($forum_id, 'Merge Visibility Source', 'This is a source topic.');
		$data['topics']['source'] = (int) $post['topic_id'];
		$reply = $this->create_post($forum_id, $post['topic_id'], 'Re: Merge Visibility Source', 'This reply will be soft deleted.');
		$data['posts']['hidden_reply'] = (int) $reply['post_id'];
		$this->softdelete_post($forum_id, $data['posts']['hidden_reply']);

		// Second source topic for the foreign topic test
		$post = $this->create_topic($forum_id, 'Merge Visibility Second Source', 'This is another source topic.');
		$data['topics']['second_source'] = (int) $post['topic_id'];

		// Soft deleted topic the moderator can't see
		$post = $this->create_topic($forum_id, 'Merge Visibility Hidden', 'This topic will be soft deleted.');
		$data['topics']['hidden'] = (int) $post['topic_id'];
		$this->softdelete_topic($data['topics']['hidden']);

		// Topic in a forum where the moderator has no m_merge, bookmarked by the admin
		$post = $this->create_topic($data['forums']['foreign'], 'Merge Visibility Foreign', 'This topic is in another forum.');
		$data['topics']['foreign'] = (int) $post['topic_id'];
		$this->add_lang('viewtopic');
		$crawler = self::request('GET', "viewtopic.php?t={$data['topics']['foreign']}&sid={$this->sid}");
		$crawler = self::request('GET', $crawler->filter('a.bookmark-link')->attr('href'));
		$this->assertContainsLang('BOOKMARK_ADDED', $crawler->text());

		// Source topic for the destination tests, which must never be merged
		$post = $this->create_topic($forum_id, 'Merge Visibility Spare Source', 'This topic must not be merged.');
		$data['topics']['spare_source'] = (int) $post['topic_id'];

		// Unapproved reply in the source topic, posted by a newly registered user
		$this->logout();
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_post($forum_id, $data['topics']['source'], 'Re: Merge Visibility Source unapproved', 'This reply needs approval.', [], 'POST_STORED_MOD');
		$data['posts']['unapproved_reply'] = $this->get_post_id('Re: Merge Visibility Source unapproved');
		$this->assertEquals(ITEM_UNAPPROVED, $this->get_post_visibility($data['posts']['unapproved_reply']));

		$this->set_flood_interval(15);
		$this->logout();

		return $data;
	}

	#[Depends('test_setup')]
	public function test_merge_moves_all_posts($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		// Target, source, second and spare source topic are approved, the hidden topic is soft deleted.
		// The source topic contains a soft deleted and an unapproved reply.
		$this->assert_forum_details($data['forums']['moderated'], [
			'forum_posts_approved'		=> 4,
			'forum_posts_unapproved'	=> 1,
			'forum_posts_softdeleted'	=> 2,
			'forum_topics_approved'		=> 4,
			'forum_topics_unapproved'	=> 0,
			'forum_topics_softdeleted'	=> 1,
		], 'before merging');

		$crawler = self::request('GET', "mcp.php?f={$data['forums']['moderated']}&t={$data['topics']['source']}&i=main&mode=forum_view&action=merge_topic&to_topic_id={$data['topics']['target']}&sid={$this->sid}");
		$this->assertContainsLang('MERGE_TOPICS_CONFIRM', $crawler->text());

		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POSTS_MERGED_SUCCESS', $crawler->text());

		// All posts including the soft deleted and unapproved replies were moved and the source topic is gone
		$this->assertEquals(0, $this->count_posts($data['topics']['source']));
		$this->assertFalse($this->topic_exists($data['topics']['source']));
		$this->assertEquals($data['topics']['target'], $this->get_post_topic_id($data['posts']['hidden_reply']));
		$this->assertEquals($data['topics']['target'], $this->get_post_topic_id($data['posts']['unapproved_reply']));
		$this->assertEquals(4, $this->count_posts($data['topics']['target']));

		// Counters keep track of the hidden posts
		$this->assert_topic_details($data['topics']['target'], [
			'topic_posts_approved'		=> 2,
			'topic_posts_unapproved'	=> 1,
			'topic_posts_softdeleted'	=> 1,
			'topic_visibility'			=> ITEM_APPROVED,
		], 'after merging');

		$this->assert_forum_details($data['forums']['moderated'], [
			'forum_posts_approved'		=> 4,
			'forum_posts_unapproved'	=> 1,
			'forum_posts_softdeleted'	=> 2,
			'forum_topics_approved'		=> 3,
			'forum_topics_unapproved'	=> 0,
			'forum_topics_softdeleted'	=> 1,
		], 'after merging');

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_merge_only_forum($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$foreign_posts = $this->count_posts($data['topics']['foreign']);
		$this->assertEquals(1, $foreign_posts);
		$this->assertEquals([$data['topics']['foreign']], $this->get_bookmarked_topics(2));

		$topic_id_list = "topic_id_list[0]={$data['topics']['second_source']}&topic_id_list[1]={$data['topics']['foreign']}";
		$crawler = self::request('GET', "mcp.php?f={$data['forums']['moderated']}&i=main&mode=forum_view&action=merge_topics&$topic_id_list&to_topic_id={$data['topics']['target']}&sid={$this->sid}");
		$this->assertContainsLang('MERGE_TOPICS_CONFIRM', $crawler->text());

		// The confirm box must only contain the topic the moderator may merge
		$form = $crawler->selectButton('Yes')->form();
		$values = $form->getPhpValues();
		$this->assertEquals([$data['topics']['second_source']], array_map('intval', array_values($values['topic_id_list'])));

		// Sneak the foreign topic back into the confirmed request
		$values['topic_id_list'][] = $data['topics']['foreign'];
		$crawler = self::$client->request('POST', $form->getUri(), $values);
		self::assert_response_html();
		$this->assertContainsLang('POSTS_MERGED_SUCCESS', $crawler->text());

		// The permitted source topic was merged
		$this->assertFalse($this->topic_exists($data['topics']['second_source']));

		// The foreign topic, its posts and its bookmarks are untouched
		$this->assertTrue($this->topic_exists($data['topics']['foreign']));
		$this->assertEquals($foreign_posts, $this->count_posts($data['topics']['foreign']));
		$this->assertEquals([$data['topics']['foreign']], $this->get_bookmarked_topics(2));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_merge_not_available($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$crawler = self::request('GET', "mcp.php?f={$data['forums']['moderated']}&i=main&mode=forum_view&action=merge_topics&topic_id_list[0]={$data['topics']['hidden']}&to_topic_id={$data['topics']['target']}&sid={$this->sid}");
		$this->assertContainsLang('NO_TOPIC_SELECTED', $crawler->text());
		$this->assertNotContainsLang('MERGE_TOPICS_CONFIRM', $crawler->text());

		$this->assertTrue($this->topic_exists($data['topics']['hidden']));
		$this->assertEquals(1, $this->count_posts($data['topics']['hidden']));

		$this->logout();
	}

	public static function data_merge_destination_not_available()
	{
		return [
			'soft deleted destination'		=> ['hidden'],
			'destination in other forum'	=> ['foreign'],
		];
	}

	#[Depends('test_setup')]
	#[DataProvider('data_merge_destination_not_available')]
	public function test_merge_destination_not_available($destination, $data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$to_topic_id = $data['topics'][$destination];
		$destination_posts = $this->count_posts($to_topic_id);

		$crawler = self::request('GET', "mcp.php?f={$data['forums']['moderated']}&i=main&mode=forum_view&action=merge_topics&topic_id_list[0]={$data['topics']['spare_source']}&to_topic_id=$to_topic_id&sid={$this->sid}");
		$this->assertContainsLang('NO_FINAL_TOPIC_SELECTED', $crawler->text());
		$this->assertNotContainsLang('MERGE_TOPICS_CONFIRM', $crawler->text());

		$this->assertTrue($this->topic_exists($data['topics']['spare_source']));
		$this->assertEquals(1, $this->count_posts($data['topics']['spare_source']));
		$this->assertEquals($destination_posts, $this->count_posts($to_topic_id));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_merge_destination_as_source($data)
	{
		$this->add_lang('mcp');
		$this->login(self::MODERATOR);

		$target_posts = $this->count_posts($data['topics']['target']);

		$crawler = self::request('GET', "mcp.php?f={$data['forums']['moderated']}&i=main&mode=forum_view&action=merge_topics&topic_id_list[0]={$data['topics']['target']}&to_topic_id={$data['topics']['target']}&sid={$this->sid}");
		$this->assertContainsLang('NO_TOPIC_SELECTED', $crawler->text());
		$this->assertNotContainsLang('MERGE_TOPICS_CONFIRM', $crawler->text());

		$this->assertTrue($this->topic_exists($data['topics']['target']));
		$this->assertEquals($target_posts, $this->count_posts($data['topics']['target']));

		$this->logout();
	}

	protected function assert_forum_details($forum_id, $details, $additional_error_message = '')
	{
		$sql = 'SELECT ' . implode(', ', array_keys($details)) . '
			FROM ' . FORUMS_TABLE . '
			WHERE forum_id = ' . (int) $forum_id;
		$result = $this->get_db()->sql_query($sql);
		$row = $this->get_db()->sql_fetchrow($result);
		$this->get_db()->sql_freeresult($result);

		$this->assertEquals($details, array_map('intval', $row), "Forum $forum_id does not match expected $additional_error_message");
	}

	protected function assert_topic_details($topic_id, $details, $additional_error_message = '')
	{
		$sql = 'SELECT ' . implode(', ', array_keys($details)) . '
			FROM ' . TOPICS_TABLE . '
			WHERE topic_id = ' . (int) $topic_id;
		$result = $this->get_db()->sql_query($sql);
		$row = $this->get_db()->sql_fetchrow($result);
		$this->get_db()->sql_freeresult($result);

		$this->assertEquals($details, array_map('intval', $row), "Topic $topic_id does not match expected $additional_error_message");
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

	protected function get_post_visibility($post_id)
	{
		$sql = 'SELECT post_visibility
			FROM ' . POSTS_TABLE . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$visibility = (int) $this->get_db()->sql_fetchfield('post_visibility');
		$this->get_db()->sql_freeresult($result);

		return $visibility;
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

	protected function softdelete_post($forum_id, $post_id)
	{
		$this->add_lang('posting');
		$crawler = self::request('GET', "posting.php?mode=delete&f=$forum_id&p=$post_id&sid={$this->sid}");
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED', $crawler->text());
	}

	protected function softdelete_topic($topic_id)
	{
		$this->add_lang(['posting', 'mcp']);
		$crawler = $this->get_quickmod_page($topic_id, 'DELETE_TOPIC');
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('TOPIC_DELETED_SUCCESS', $crawler->text());
	}

	protected function count_posts($topic_id)
	{
		$sql = 'SELECT COUNT(post_id) AS num_posts
			FROM ' . POSTS_TABLE . '
			WHERE topic_id = ' . (int) $topic_id;
		$result = $this->get_db()->sql_query($sql);
		$num_posts = (int) $this->get_db()->sql_fetchfield('num_posts');
		$this->get_db()->sql_freeresult($result);

		return $num_posts;
	}

	protected function topic_exists($topic_id)
	{
		$sql = 'SELECT topic_id
			FROM ' . TOPICS_TABLE . '
			WHERE topic_id = ' . (int) $topic_id;
		$result = $this->get_db()->sql_query($sql);
		$row = $this->get_db()->sql_fetchrow($result);
		$this->get_db()->sql_freeresult($result);

		return $row !== false;
	}

	protected function get_post_topic_id($post_id)
	{
		$sql = 'SELECT topic_id
			FROM ' . POSTS_TABLE . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$topic_id = (int) $this->get_db()->sql_fetchfield('topic_id');
		$this->get_db()->sql_freeresult($result);

		return $topic_id;
	}

	protected function get_bookmarked_topics($user_id)
	{
		$sql = 'SELECT topic_id
			FROM ' . BOOKMARKS_TABLE . '
			WHERE user_id = ' . (int) $user_id . '
			ORDER BY topic_id';
		$result = $this->get_db()->sql_query($sql);
		$topic_ids = [];
		while ($row = $this->get_db()->sql_fetchrow($result))
		{
			$topic_ids[] = (int) $row['topic_id'];
		}
		$this->get_db()->sql_freeresult($result);

		return $topic_ids;
	}
}
