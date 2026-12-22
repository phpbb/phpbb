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
* Splitting and merging posts only moves posts of the source topic
*/
#[Group('functional')]
class phpbb_functional_mcp_split_merge_posts_test extends phpbb_functional_test_case
{
	public function test_setup()
	{
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];

		$post = $this->create_topic(2, 'Split Merge Source', 'This is the source topic.');
		$data['topics']['source'] = (int) $post['topic_id'];
		foreach ([1, 2] as $i)
		{
			$reply = $this->create_post(2, $post['topic_id'], "Re: Split Merge Source #$i", "Source reply #$i");
			$data['posts']["source_$i"] = (int) $reply['post_id'];
		}

		$post = $this->create_topic(2, 'Split Merge Other', 'This is another topic.');
		$data['topics']['other'] = (int) $post['topic_id'];
		$reply = $this->create_post(2, $post['topic_id'], 'Re: Split Merge Other', 'Other reply');
		$data['posts']['other'] = (int) $reply['post_id'];

		$post = $this->create_topic(2, 'Split Merge Target', 'This is the merge destination.');
		$data['topics']['target'] = (int) $post['topic_id'];

		$this->set_flood_interval(15);
		$this->logout();

		return $data;
	}

	#[Depends('test_setup')]
	public function test_split_all_only_topic_posts($data)
	{
		$this->add_lang('mcp');
		$this->login();

		$post_id_list = "post_id_list[0]={$data['posts']['source_1']}&post_id_list[1]={$data['posts']['other']}";
		$crawler = self::request('GET', "mcp.php?i=main&mode=topic_view&t={$data['topics']['source']}&action=split_all&$post_id_list&subject=" . urlencode('Split Merge New') . "&to_forum_id=2&sid={$this->sid}");
		$this->assertContainsLang('SPLIT_TOPIC_ALL_CONFIRM', $crawler->text());

		$form = $crawler->selectButton($this->lang('YES'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('TOPIC_SPLIT_SUCCESS', $crawler->text());

		// Only the post of the source topic was split off and got the new subject
		$new_topic_id = $this->get_post_topic_id($data['posts']['source_1']);
		$this->assertNotEquals($data['topics']['source'], $new_topic_id);
		$this->assertEquals(1, $this->count_posts($new_topic_id));
		$this->assertEquals('Split Merge New', $this->get_post_subject($data['posts']['source_1']));

		// The post of the other topic was not touched
		$this->assertEquals($data['topics']['other'], $this->get_post_topic_id($data['posts']['other']));
		$this->assertEquals(2, $this->count_posts($data['topics']['other']));
		$this->assertEquals('Re: Split Merge Other', $this->get_post_subject($data['posts']['other']));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_merge_posts_only_topic_posts($data)
	{
		$this->add_lang('mcp');
		$this->login();

		$post_id_list = "post_id_list[0]={$data['posts']['source_2']}&post_id_list[1]={$data['posts']['other']}";
		$crawler = self::request('GET', "mcp.php?i=main&mode=topic_view&t={$data['topics']['source']}&action=merge_posts&to_topic_id={$data['topics']['target']}&$post_id_list&sid={$this->sid}");
		$this->assertContainsLang('MERGE_POSTS_CONFIRM', $crawler->text());

		// The confirm box must only contain posts of the source topic
		$form = $crawler->selectButton($this->lang('YES'))->form();
		$values = $form->getPhpValues();
		$this->assertEquals([$data['posts']['source_2']], array_map('intval', array_values($values['post_id_list'])));

		// Sneak the post of the other topic back into the confirmed request
		$values['post_id_list'][] = $data['posts']['other'];
		$crawler = self::$client->request('POST', $form->getUri(), $values);
		self::assert_response_html();
		$this->assertContainsLang('POSTS_MERGED_SUCCESS', $crawler->text());

		// Only the post of the source topic was merged
		$this->assertEquals($data['topics']['target'], $this->get_post_topic_id($data['posts']['source_2']));
		$this->assertEquals(2, $this->count_posts($data['topics']['target']));

		// The post of the other topic was not touched
		$this->assertEquals($data['topics']['other'], $this->get_post_topic_id($data['posts']['other']));
		$this->assertEquals(2, $this->count_posts($data['topics']['other']));

		$this->logout();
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

	protected function get_post_subject($post_id)
	{
		$sql = 'SELECT post_subject
			FROM ' . POSTS_TABLE . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$post_subject = (string) $this->get_db()->sql_fetchfield('post_subject');
		$this->get_db()->sql_freeresult($result);

		return $post_subject;
	}
}
