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

require_once __DIR__ . '/base.php';

/**
* @group functional
*/
class phpbb_functional_search_native_test extends phpbb_functional_search_base
{
	protected $search_backend = 'phpbb\search\backend\fulltext_native';

	public function test_common_word_cleanup_does_not_remove_search_word()
	{
		$this->add_lang('common');

		$this->login();
		$this->admin_login();

		$db = $this->get_db();

		// Ensure the native search backend is active before rebuilding the index.
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $db->sql_escape($this->search_backend) . "'
			WHERE config_name = 'search_type'";
		$db->sql_query($sql);
		$this->purge_cache();

		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = 'flood_interval'";
		$result = $db->sql_query($sql);
		$flood_interval = (int) $db->sql_fetchfield('config_value');
		$db->sql_freeresult($result);
		$this->set_flood_interval(0);

		$topic = $this->create_topic(2, 'Commonwordregression search topic', 'Commonwordregression search post.');
		$this->create_post(2, $topic['topic_id'], 'Re: Commonwordregression search topic', 'Commonwordregression search reply 1.');
		$this->create_post(2, $topic['topic_id'], 'Re: Commonwordregression search topic', 'Commonwordregression search reply 2.');

		$this->set_flood_interval($flood_interval);

		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = 'num_posts'";
		$result = $db->sql_query($sql);
		$num_posts = $db->sql_fetchfield('config_value');
		$db->sql_freeresult($result);

		// Simulate a board with 100+ posts as left behind by other functional
		// tests. The test word then has a word_count above the common word
		// threshold (100 * 5 / 100 = 5) and would be removed by tidy().
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '100'
			WHERE config_name = 'num_posts'";
		$db->sql_query($sql);
		$this->purge_cache();

		$this->delete_search_index();
		$this->create_search_index();

		// Restore num_posts before deleting the test topic so the real post
		// counter is decremented correctly.
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '" . $db->sql_escape((string) $num_posts) . "'
			WHERE config_name = 'num_posts'";
		$db->sql_query($sql);
		$this->purge_cache();

		$this->assert_search_found('commonwordregression', 3, 6);

		$this->delete_search_index();
		$this->delete_topic($topic['topic_id']);
	}
}
