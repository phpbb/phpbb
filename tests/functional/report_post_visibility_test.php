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
* Only posts visible to the user can be reported
*/
#[Group('functional')]
class phpbb_functional_report_post_visibility_test extends phpbb_functional_test_case
{
	const REPORTER = 'report-visibility-user';
	const POSTER = 'report-visibility-poster';

	public function test_setup()
	{
		$this->add_lang('posting');
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);

		$data = [];

		// Topic with an approved and a soft deleted reply
		$post = $this->create_topic(2, 'Report Post Visibility Topic', 'Report post visibility first post');
		$data['topic_id'] = (int) $post['topic_id'];

		$reply = $this->create_post(2, $data['topic_id'], 'Report Post Visibility approved', 'Approved report post visibility reply');
		$data['posts']['approved'] = (int) $reply['post_id'];

		$reply = $this->create_post(2, $data['topic_id'], 'Report Post Visibility soft deleted', 'Soft deleted report post visibility reply');
		$data['posts']['softdeleted'] = (int) $reply['post_id'];

		$crawler = self::request('GET', "posting.php?mode=delete&f=2&p={$data['posts']['softdeleted']}&sid={$this->sid}");
		$form = $crawler->selectButton('Yes')->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_DELETED', $crawler->text());

		$this->set_flood_interval(15);
		$this->logout();

		// Unapproved reply by a newly registered user
		$this->create_user(self::POSTER);
		$this->add_user_group('NEWLY_REGISTERED', [self::POSTER]);
		$this->login(self::POSTER);
		$this->create_post(2, $data['topic_id'], 'Report Post Visibility unapproved', 'Unapproved report post visibility reply', [], 'POST_STORED_MOD');
		$data['posts']['unapproved'] = $this->get_post_id('Report Post Visibility unapproved');
		$this->logout();

		$this->create_user(self::REPORTER);

		return $data;
	}

	public static function data_report_hidden_post()
	{
		return [
			'soft deleted post'	=> ['softdeleted'],
			'unapproved post'	=> ['unapproved'],
		];
	}

	#[Depends('test_setup')]
	#[DataProvider('data_report_hidden_post')]
	public function test_report_hidden_post($post, $data)
	{
		$this->add_lang('mcp');
		$this->login(self::REPORTER);

		$post_id = $data['posts'][$post];

		// Report form is not available
		$crawler = self::request('GET', "index.php/post/$post_id/report", [], false);
		$this->assert_response_html(404);
		$this->assertContainsLang('POST_NOT_EXIST', $crawler->text());

		// Submitting the report form of a visible post for the hidden post is refused as well
		$crawler = self::request('GET', "index.php/post/{$data['posts']['approved']}/report");
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		$crawler = self::$client->request('POST', str_replace("/post/{$data['posts']['approved']}/", "/post/$post_id/", $form->getUri()), $form->getPhpValues());
		$this->assert_response_html(404);
		$this->assertContainsLang('POST_NOT_EXIST', $crawler->text());

		$this->assertFalse($this->is_post_reported($post_id));

		$this->logout();
	}

	#[Depends('test_setup')]
	public function test_report_visible_post($data)
	{
		$this->add_lang('mcp');
		$this->login(self::REPORTER);

		$crawler = self::request('GET', "index.php/post/{$data['posts']['approved']}/report");
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		$crawler = self::submit($form);
		$this->assertContainsLang('POST_REPORTED_SUCCESS', $crawler->text());

		$this->assertTrue($this->is_post_reported($data['posts']['approved']));

		$this->logout();
	}

	protected function is_post_reported($post_id)
	{
		$sql = 'SELECT post_reported
			FROM ' . POSTS_TABLE . '
			WHERE post_id = ' . (int) $post_id;
		$result = $this->get_db()->sql_query($sql);
		$post_reported = (bool) $this->get_db()->sql_fetchfield('post_reported');
		$this->get_db()->sql_freeresult($result);

		return $post_reported;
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
