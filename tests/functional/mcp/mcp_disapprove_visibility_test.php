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
* Disapproving only deletes posts that are waiting for approval
*/
#[Group('functional')]
class phpbb_functional_mcp_disapprove_visibility_test extends phpbb_functional_test_case
{
	const POSTER = 'disapprove-poster';

	public function test_setup()
	{
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];

		// Topic with an approved and a soft deleted reply
		$post = $this->create_topic(2, 'Disapprove Visibility Topic', 'Disapprove visibility first post');
		$data['topic_id'] = (int) $post['topic_id'];
		$data['posts']['first'] = $this->get_post_id('Disapprove Visibility Topic');

		$reply = $this->create_post(2, $post['topic_id'], 'Re: Disapprove Visibility approved', 'Approved disapprove visibility reply');
		$data['posts']['approved'] = (int) $reply['post_id'];

		$reply = $this->create_post(2, $post['topic_id'], 'Re: Disapprove Visibility soft deleted', 'Soft deleted disapprove visibility reply');
		$data['posts']['softdeleted'] = (int) $reply['post_id'];

		$this->add_lang('posting');
		$crawler = self::request('GET', "posting.php?mode=delete&f=2&p={$data['posts']['softdeleted']}&sid={$this->sid}");
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED', $crawler->text());
		$this->assertEquals(ITEM_DELETED, $this->get_post_visibility($data['posts']['softdeleted']));

		// Unapproved reply by a newly registered user
		$this->logout();
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_post(2, $data['topic_id'], 'Re: Disapprove Visibility unapproved', 'Unapproved disapprove visibility reply', [], 'POST_STORED_MOD');
		$data['posts']['unapproved'] = $this->get_post_id('Re: Disapprove Visibility unapproved');
		$this->assertEquals(ITEM_UNAPPROVED, $this->get_post_visibility($data['posts']['unapproved']));
		$this->logout();

		$this->login();
		$this->admin_login();
		$this->set_flood_interval(15);
		$this->logout();

		return $data;
	}

	public static function data_disapprove_not_in_queue()
	{
		return [
			'approved first post'	=> ['first', ITEM_APPROVED],
			'approved reply'		=> ['approved', ITEM_APPROVED],
			'soft deleted reply'	=> ['softdeleted', ITEM_DELETED],
		];
	}

	#[Depends('test_setup')]
	#[DataProvider('data_disapprove_not_in_queue')]
	public function test_disapprove_not_in_queue($post, $visibility, $data)
	{
		$this->add_lang('mcp');
		$this->login();

		$post_id = $data['posts'][$post];
		$crawler = self::request('GET', "mcp.php?i=queue&mode=unapproved_posts&action=disapprove&post_id_list[0]=$post_id&sid={$this->sid}");
		$this->assertContainsLang('NO_POST_SELECTED', $crawler->text());
		$this->assertNotContainsLang('DISAPPROVE_POST', $crawler->text());

		// Post and topic were not touched
		$this->assertEquals($visibility, $this->get_post_visibility($post_id));
		$this->assertEquals(4, $this->count_posts($data['topic_id']));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_disapprove_only_queue($data)
	{
		$this->add_lang('mcp');
		$this->login();

		$post_id_list = "post_id_list[0]={$data['posts']['unapproved']}&post_id_list[1]={$data['posts']['approved']}&post_id_list[2]={$data['posts']['softdeleted']}";
		$crawler = self::request('GET', "mcp.php?i=queue&mode=unapproved_posts&action=disapprove&$post_id_list&sid={$this->sid}");
		$this->assertContainsLang('DISAPPROVE_POST', $crawler->text());

		// Sneak the posts that are not waiting for approval into the confirmed request
		$form = $crawler->selectButton($this->lang('YES'))->form();
		$values = $form->getPhpValues();
		$values['post_id_list'] = [
			$data['posts']['unapproved'],
			$data['posts']['first'],
			$data['posts']['approved'],
			$data['posts']['softdeleted'],
		];
		$crawler = self::$client->request('POST', $form->getUri(), $values);
		self::assert_response_html();
		$this->assertContainsLang('POST_DISAPPROVED_SUCCESS', $crawler->text());

		// Only the unapproved post was deleted
		$this->assertFalse($this->get_post_visibility($data['posts']['unapproved']));
		$this->assertEquals(ITEM_APPROVED, $this->get_post_visibility($data['posts']['first']));
		$this->assertEquals(ITEM_APPROVED, $this->get_post_visibility($data['posts']['approved']));
		$this->assertEquals(ITEM_DELETED, $this->get_post_visibility($data['posts']['softdeleted']));
		$this->assertEquals(3, $this->count_posts($data['topic_id']));

		$this->logout();
	}

	/**
	 * @return int|false Post visibility or false if the post does not exist
	 */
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
