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
class phpbb_functional_ucp_pm_quotepost_unapproved_test extends phpbb_functional_test_case
{
	public function test_moderator_quotes_unapproved_post_in_pm()
	{
		// Unapproved post of a newly registered user
		$this->login();
		$this->admin_login();
		$this->set_flood_interval(0);
		$this->create_user('pm_quote_unapproved_user');
		$this->add_user_group('NEWLY_REGISTERED', ['pm_quote_unapproved_user']);
		$this->logout();

		$this->login('pm_quote_unapproved_user');
		$this->create_topic(2, 'PM Quote Unapproved Topic', 'Unapproved message to quote in a PM.', [], 'POST_STORED_MOD');
		$this->logout();

		$db = $this->get_db();
		$sql = 'SELECT post_id
			FROM phpbb_posts
			WHERE post_visibility = ' . ITEM_UNAPPROVED . "
				AND post_subject = 'PM Quote Unapproved Topic'";
		$result = $db->sql_query($sql);
		$post_id = (int) $db->sql_fetchfield('post_id');
		$db->sql_freeresult($result);
		$this->assertGreaterThan(0, $post_id);

		// The moderator quotes it in a PM
		$this->login();
		$crawler = self::request('GET', "ucp.php?i=pm&mode=compose&action=quotepost&p=$post_id&sid={$this->sid}");

		$this->assertStringContainsString('Unapproved message to quote in a PM.', $crawler->filter('textarea#message')->text());
	}
}
