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
abstract class phpbb_functional_search_base extends phpbb_functional_test_case
{
	protected $search_backend;

	/** @var string|null */
	protected $saved_fulltext_native_common_thres = null;

	/**
	* Remove cached search results and cached SQL queries
	*
	* Unlike purge_cache(), this keeps the compiled container, routes and
	* templates, so the board does not have to rebuild them for every search.
	*/
	protected function purge_search_cache($include_global = false)
	{
		$patterns = ['data_search_results_*', 'sql_*'];

		if ($include_global)
		{
			$patterns[] = 'data_global.*';
		}

		$this->purge_data_cache($patterns);
	}

	protected function setUp(): void
	{
		parent::setUp();

		// Other functional tests share the board and leave posts behind, so
		// common word cleanup in fulltext_native::tidy() can remove test words
		// from the index. Disable it for search tests and restore afterwards.
		$db = $this->get_db();
		$sql = 'SELECT config_value
			FROM ' . CONFIG_TABLE . "
			WHERE config_name = 'fulltext_native_common_thres'";
		$result = $db->sql_query($sql);
		$this->saved_fulltext_native_common_thres = $db->sql_fetchfield('config_value');
		$db->sql_freeresult($result);

		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = '0'
			WHERE config_name = 'fulltext_native_common_thres'";
		$db->sql_query($sql);
		$this->purge_search_cache(true);
	}

	protected function tearDown(): void
	{
		if ($this->saved_fulltext_native_common_thres !== null)
		{
			$db = $this->get_db();
			$sql = 'UPDATE ' . CONFIG_TABLE . "
				SET config_value = '" . $db->sql_escape((string) $this->saved_fulltext_native_common_thres) . "'
				WHERE config_name = 'fulltext_native_common_thres'";
			$db->sql_query($sql);
			$this->purge_search_cache(true);
		}

		parent::tearDown();
	}

	protected function assert_search_found($keywords, $posts_found, $words_highlighted, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', 'search.php?keywords=' . $keywords . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($posts_found, $crawler->filter('.postbody')->count(), $this->search_backend);
		$this->assertEquals($words_highlighted, $crawler->filter('.posthilit')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $posts_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_found_topics($keywords, $topics_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', 'search.php?sr=topics&keywords=' . $keywords . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($topics_found, $crawler->filter('.row')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $topics_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_posts_by_author($author, $posts_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', 'search.php?author=' . $author . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($posts_found, $crawler->filter('.postbody')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $posts_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_topics_by_author($author, $topics_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', 'search.php?sr=topics&author=' . $author . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($topics_found, $crawler->filter('.row')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $topics_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_posts_by_author_id($author_id, $posts_found, $sort_key = '', $sort_dir = '')
	{
		// Test obtaining data from cache if sorting direction is set
		if (!$sort_dir)
		{
			$this->purge_search_cache();
		}
		$crawler = self::request('GET', 'search.php?author_id=' . $author_id . ($sort_key ? "&sk=$sort_key" : '') . ($sort_dir ? "&sd=$sort_dir" : ''));
		$this->assertEquals($posts_found, $crawler->filter('.postbody')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $posts_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_topics_by_author_id($author_id, $topics_found, $sort_key = '', $sort_dir = '')
	{
		// Test obtaining data from cache if sorting direction is set
		if (!$sort_dir)
		{
			$this->purge_search_cache();
		}
		$crawler = self::request('GET', 'search.php?sr=topics&author_id=' . $author_id . ($sort_key ? "&sk=$sort_key" : '') . ($sort_dir ? "&sd=$sort_dir" : ''));
		$this->assertEquals($topics_found, $crawler->filter('.row')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $topics_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_in_topic($topic_id, $keywords, $posts_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', "search.php?t=$topic_id&sf=msgonly&keywords=$keywords" . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($posts_found, $crawler->filter('.postbody')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $posts_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_in_forum($forum_id, $keywords, $posts_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', "search.php?fid[]=$forum_id&keywords=$keywords" . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($posts_found, $crawler->filter('.postbody')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $posts_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_topics_in_forum($forum_id, $keywords, $topics_found, $sort_key = '')
	{
		$this->purge_search_cache();
		$crawler = self::request('GET', "search.php?fid[]=$forum_id&sr=topics&keywords=$keywords" . ($sort_key ? "&sk=$sort_key" : ''));
		$this->assertEquals($topics_found, $crawler->filter('.row')->count(), $this->search_backend);
		$this->assertStringContainsString("Search found $topics_found match", $crawler->filter('.searchresults-title')->text(), $this->search_backend);
	}

	protected function assert_search_not_found($keywords)
	{
		$crawler = self::request('GET', 'search.php?keywords=' . $keywords);
		$this->assertEquals(0, $crawler->filter('.postbody')->count(), $this->search_backend);
		$split_keywords_string = str_replace('+', ' ', $keywords);
		$this->assertEquals($split_keywords_string, $crawler->filter('#keywords')->attr('value'), $this->search_backend);
	}

	protected function assert_search_for_author_not_found($author)
	{
		$this->add_lang('search');
		$crawler = self::request('GET', 'search.php?author=' . $author);
		$this->assertContainsLang('NO_SEARCH_RESULTS', $crawler->text(), $this->search_backend);
	}

	public function test_search_backend()
	{
		$this->add_lang('common');

		// Create a new standard user if needed, topic and post to test searh for author
		if (!$searchforauthoruser_id = $this->user_exists('searchforauthoruser'))
		{
			$searchforauthoruser_id = $this->create_user('searchforauthoruser');
		}
		else
		{
			$searchforauthoruser_id = key($searchforauthoruser_id);
		}
		$this->remove_user_group('NEWLY_REGISTERED', ['searchforauthoruser']);
		$this->set_flood_interval(0);
		$this->login('searchforauthoruser');
		$topic_by_author = $this->create_topic(2, 'Test Topic from searchforauthoruser', 'This is a test topic posted by searchforauthoruser to test searching by author.');
		$this->create_post(2, $topic_by_author['topic_id'], 'Re: Test Topic from searchforauthoruser', 'This is a test post posted by searchforauthoruser');
		$this->logout();

		$this->login();
		$this->admin_login();

		$post = $this->create_topic(2, 'Test Topic 1 foosubject', 'This is a test topic posted by the barsearch testing framework.');
		$topic_multiple_results_count1 = $this->create_topic(2, 'Test Topic for multiple search results', 'This is a test topic posted to test multiple results count.');
		$this->create_post(2, $topic_multiple_results_count1['topic_id'], 'Re: Test Topic for multiple search results', 'This is a test post 2 posted to test multiple results count.');
		$topic_multiple_results_count2 = $this->create_topic(2, 'Test Topic 2 for multiple search results', 'This is a test topic 2 posted to test multiple results count.');
		$list_topics_forum_id = $this->get_list_topics_forum_id();
		$topic_list_topics = $this->create_topic($list_topics_forum_id, 'Listtopics foodescription', 'Listtopics bartext message.');
		$this->create_post($list_topics_forum_id, $topic_list_topics['topic_id'], 'Re: Listtopics foodescription', 'Listtopics bartext reply.');
		$this->set_flood_interval(15);

		$crawler = self::request('GET', 'adm/index.php?i=acp_search&mode=settings&sid=' . $this->sid);
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		$values = $form->getValues();

		if ($values["config[search_type]"] != $this->search_backend)
		{
			$values["config[search_type]"] = $this->search_backend;

			if (strpos($this->search_backend, 'fulltext_sphinx') !== false)
			{
				// Set board Sphinx id in according to respective setup-sphinx.sh $ID value
				$sphinx_id = self::$config['fulltext_sphinx_id'] ?? 'saw9zf2fdhp1goue';
				$sql = 'UPDATE ' . CONFIG_TABLE . "
					SET config_value = '" . $this->db->sql_escape($sphinx_id) . "'
					WHERE config_name = 'fulltext_sphinx_id'";
				$this->db->sql_query($sql);
			}

			try
			{
				$form->setValues($values);
			}
			catch(\InvalidArgumentException $e)
			{
				// Search backed is not supported because don't appear in the select
				$this->delete_topic($post['topic_id']);
				$this->delete_topic($topic_by_author['topic_id']);
				$this->delete_topic($topic_multiple_results_count1['topic_id']);
				$this->delete_topic($topic_multiple_results_count2['topic_id']);
				$this->delete_topic($topic_list_topics['topic_id']);
				if (strpos($this->search_backend, 'fulltext_sphinx') !== false && getenv('PHPBB_TEST_SPHINX') === '1')
				{
					$this->fail('Sphinx search backend could not be selected');
				}
				$this->markTestSkipped("Search backend is not supported/running");
			}

			$crawler = self::submit($form);
			$this->purge_search_cache(true);

			$form = $crawler->selectButton($this->lang('YES'))->form();
			$values = $form->getValues();
			$crawler = self::submit($form);

			// Unknown error selecting search backend
			if ($crawler->filter('.errorbox')->count() > 0)
			{
				$this->fail('Error when trying to select available search backend');
			}
		}

		// Rebuild the index from scratch so stale entries left by other search
		// backends or earlier functional tests cannot affect this test.
		$this->delete_search_index();
		$this->create_search_index();

		$this->logout();

		$this->assert_search_found('phpbb+installation', 1, 4);
		$this->assert_search_found('foosubject+barsearch', 1, 2);
		$this->assert_search_found('barsearch-testing', 1, 2); // test hyphen ignored
		$this->assert_search_found('barsearch+-+testing', 1, 2); // test hyphen wrapped with space ignored
		$this->assert_search_found('multiple+results+count', 3, 15); // test multiple results count - posts
		$this->assert_search_found_topics('multiple+results+count', 2); // test multiple results count - topics
		$this->assert_search_found_topics('phpbb+installation', 1);
		$this->assert_search_found_topics('foosubject+barsearch', 1);

		$this->assert_search_in_forum(2, 'multiple+search+results', 3); // test multiple results count - forum search - posts
		$this->assert_search_topics_in_forum(2, 'multiple+search+results', 2); // test multiple results count - forum search - topics
		$this->assert_search_in_topic((int) $topic_multiple_results_count1['topic_id'], 'multiple+results', 2); // test multiple results count - topic search

		$this->assert_search_posts_by_author('searchforauthoruser', 2);
		$this->assert_search_topics_by_author('searchforauthoruser', 1);

		$this->assert_search_posts_by_author_id($searchforauthoruser_id, 2);
		$this->assert_search_topics_by_author_id($searchforauthoruser_id, 1);
		$this->assert_search_posts_by_author_id($searchforauthoruser_id, 2, '', 'a'); // search asc order
		$this->assert_search_topics_by_author_id($searchforauthoruser_id, 1, '', 'a'); // search asc order

		foreach (['a', 't', 'f', 'i', 's'] as $sort_key)
		{
			$this->assert_search_found('multiple+results+count', 3, 15, $sort_key);
			$this->assert_search_found_topics('multiple+results+count', 2, $sort_key);
			$this->assert_search_posts_by_author_id($searchforauthoruser_id, 2, $sort_key, 'a');
			$this->assert_search_topics_by_author_id($searchforauthoruser_id, 1, $sort_key, 'a');
		}

		$this->assert_search_not_found('loremipsumdedo');
		$this->assert_search_not_found('loremipsumdedo+-'); // test search query ending with the space followed by hyphen
		$this->assert_search_not_found('barsearch+-testing'); // test excluding keyword
		$this->assert_search_for_author_not_found('authornotexists');

		$this->assert_search_list_topics_permission($list_topics_forum_id, (int) $topic_list_topics['topic_id']);

		$this->login();
		$this->admin_login();
		$this->delete_search_index();
		$this->delete_topic($post['topic_id']);
		$this->delete_topic($topic_by_author['topic_id']);
		$this->delete_topic($topic_multiple_results_count1['topic_id']);
		$this->delete_topic($topic_multiple_results_count2['topic_id']);
		$this->delete_topic($topic_list_topics['topic_id']);
	}

	public function test_caching_search_results()
	{
		global $phpbb_root_path;

		// Sphinx search doesn't use phpBB search results caching
		if (strpos($this->search_backend, 'fulltext_sphinx'))
		{
			$this->markTestSkipped("Sphinx search doesn't use phpBB search results caching");
		}

		$this->purge_search_cache();
		$this->login();
		$this->admin_login();

		$crawler = self::request('GET', 'search.php?author_id=2&sr=posts');
		$posts_found_text = $crawler->filter('.searchresults-title')->text();

		// Get total user's post count
		preg_match('!(\d+)!', $posts_found_text, $matches);
		$posts_count = (int) $matches[1];

		// Ensure enough posts exist for multi-page and multi-block cache pagination
		$topic = null;
		$min_posts = 10;
		if ($posts_count < $min_posts)
		{
			$posts_to_create = $min_posts - $posts_count;
			$topic = $this->create_topic(2, 'Search cache pagination topic', 'Search cache pagination post 0');
			for ($i = 1; $i < $posts_to_create; $i++)
			{
				$this->create_post(2, $topic['topic_id'], 'Re: Search cache pagination topic', 'Search cache pagination post ' . $i);
			}

			$this->purge_search_cache();
			$crawler = self::request('GET', 'search.php?author_id=2&sr=posts');
			$posts_found_text = $crawler->filter('.searchresults-title')->text();
			preg_match('!(\d+)!', $posts_found_text, $matches);
			$posts_count = (int) $matches[1];
		}

		$this->assertStringContainsString("Search found $posts_count match", $posts_found_text, $this->search_backend);

		// Set this value to cache less results than total count
		$sql = 'UPDATE ' . CONFIG_TABLE . '
			SET config_value = ' . max(1, (int) floor($posts_count / 3)) . "
			WHERE config_name = '" . $this->db->sql_escape('search_block_size') . "'";
		$this->db->sql_query($sql);

		// Temporarily set posts_per_page to the value allowing to get several pages (4+)
		$crawler = self::request('GET', 'adm/index.php?sid=' . $this->sid . '&i=acp_board&mode=post');
		$form = $crawler->selectButton('Submit')->form();
		$values = $form->getValues();
		$current_posts_per_page = $values['config[posts_per_page]'];
		$values['config[posts_per_page]'] = max(1, (int) floor($posts_count / 5));
		$form->setValues($values);
		$crawler = self::submit($form);
		$this->assertEquals(1, $crawler->filter('.successbox')->count(), $this->search_backend);

		// Now actually test caching search results
		$this->purge_search_cache(true);

		// Default sort direction is 'd' (descending), browse  the 1st page
		$crawler = self::request('GET', 'search.php?author_id=2&sr=posts');
		$pagination = $crawler->filter('.pagination')->eq(0);
		$posts_found_text = $pagination->text();

		$this->assertStringContainsString("Search found $posts_count match", $posts_found_text, $this->search_backend);

		// Filter all search result page links on the 1st page
		$pagination = $pagination->filter('li > a')->reduce(
			function ($node, $i)
			{
				return ($node->attr('class') == 'button');
			}
		);

		// Get last page number
		$last_page = (int) $pagination->last()->text();

		// Browse the last search page
		$crawler = self::$client->click($pagination->selectLink($last_page)->link());
		$pagination = $crawler->filter('.pagination')->eq(0);

		// Filter all search result page links on the last page
		$pagination = $pagination->filter('li > a')->reduce(
			function ($node, $i)
			{
				return ($node->attr('class') == 'button');
			}
		);

		// Now change sort direction to ascending
		$form = $crawler->selectButton('sort')->form();
		$values = $form->getValues();
		$values['sd'] = 'a';
		$form->setValues($values);
		$crawler = self::submit($form);

		$pagination = $crawler->filter('.pagination')->eq(0);

		// Filter all search result page links on the 1st page with new sort direction
		$pagination = $pagination->filter('li > a')->reduce(
			function ($node, $i)
			{
				return ($node->attr('class') == 'button');
			}
		);

		// Browse the rest of search results pages with new sort direction
		$pages = range(2, $last_page);
		foreach ($pages as $page_number)
		{
			$crawler = self::$client->click($pagination->selectLink($page_number)->link());
			$pagination = $crawler->filter('.pagination')->eq(0);
			$pagination = $pagination->filter('li > a')->reduce(
				function ($node, $i)
				{
					return ($node->attr('class') == 'button');
				}
			);
		}

		// Get search results cache varname
		$finder = new \Symfony\Component\Finder\Finder();
		$finder
			->name('data_search_results_*.php')
			->files()
			->in($phpbb_root_path . 'cache/' . PHPBB_ENVIRONMENT);
		$iterator = $finder->getIterator();
		$iterator->rewind();
		$cache_filename = $iterator->current();
		$cache_varname = substr($cache_filename->getBasename('.php'), 4);

		// Get cached post ids data
		$cache = $this->get_cache_driver();
		$post_ids_cached = $cache->get($cache_varname);

		$cached_results_count = count($post_ids_cached) - 2; // Don't count '-1' and '-2' indexes

		$post_ids_cached_backup = $post_ids_cached;

		// Cached data still should have initial 'd' sort direction
		$this->assertTrue($post_ids_cached[-2] === 'd', $this->search_backend);

		// Cached search results count should be equal to displayed on search results page
		$this->assertEquals($posts_count, $post_ids_cached[-1], $this->search_backend);

		// Actual cached data array count should be equal to displayed on search results page too
		$this->assertEquals($posts_count, $cached_results_count, $this->search_backend);

		// Cached data array shouldn't change after removing duplicates. That is, it shouldn't have any duplicates.
		unset($post_ids_cached[-2], $post_ids_cached[-1]);
		unset($post_ids_cached_backup[-2], $post_ids_cached_backup[-1]);
		$post_ids_cached = array_unique($post_ids_cached);
		$this->assertEquals($post_ids_cached_backup, $post_ids_cached, $this->search_backend);

		// Restore this value to default
		$sql = 'UPDATE ' . CONFIG_TABLE . "
			SET config_value = 250
			WHERE config_name = '" . $this->db->sql_escape('search_block_size') . "'";
		$this->db->sql_query($sql);

		// Restore posts_per_page value
		$crawler = self::request('GET', 'adm/index.php?sid=' . $this->sid . '&i=acp_board&mode=post');
		$form = $crawler->selectButton('Submit')->form();
		$values = $form->getValues();
		$values['config[posts_per_page]'] = $current_posts_per_page;
		$form->setValues($values);
		$crawler = self::submit($form);
		$this->assertEquals(1, $crawler->filter('.successbox')->count(), $this->search_backend);

		if ($topic !== null)
		{
			$this->delete_topic($topic['topic_id']);
		}

		$this->purge_search_cache(true);
	}

	protected function assert_search_list_topics_permission($forum_id, $topic_id)
	{
		$this->add_lang('acp/permissions');

		if (!$user_id = $this->user_exists('searchlisttopicsuser'))
		{
			$user_id = $this->create_user('searchlisttopicsuser');
		}
		else
		{
			$user_id = key($user_id);
		}
		$this->remove_user_group('NEWLY_REGISTERED', ['searchlisttopicsuser']);

		// Users with read permissions find the posts
		$this->assert_search_found('bartext', 2, 2);

		// Users may see the topics in the forum, but not read them
		$this->login();
		$this->admin_login();
		$this->set_forum_user_permissions($forum_id, $user_id, [
			'f_list_topics'	=> ACL_YES,
			'f_read'		=> ACL_NEVER,
		]);
		$this->logout();

		$this->login('searchlisttopicsuser');

		// Topic is listed in the forum, quick search shows the topic title without link
		$crawler = self::request('GET', "viewforum.php?f=$forum_id");
		$this->assertStringContainsString('Listtopics foodescription', $crawler->filter('.topiclist.topics')->text(), $this->search_backend);
		$this->assertEquals(0, $crawler->filter('.topiclist.topics a.topictitle')->count(), $this->search_backend);

		$this->purge_search_cache();
		$form = $crawler->filter('#forum-search')->form(['keywords' => 'foodescription']);
		$crawler = self::submit($form);
		$this->assertEquals(1, $crawler->filter('li.row')->count(), $this->search_backend);
		$this->assertStringContainsString('Listtopics foodescription', $crawler->filter('li.row')->text(), $this->search_backend);
		$this->assertEquals(0, $crawler->filter('li.row a.topictitle')->count(), $this->search_backend);

		// Searches must not return any posts from the forum or links to its topics
		$search_queries = [
			'keywords=foodescription&sr=topics&sf=titleonly',
			'keywords=bartext&sr=topics&sf=titleonly',
			"keywords=foodescription&fid[]=$forum_id&sr=topics&sf=titleonly",
			"keywords=foodescription&t=$topic_id&sr=topics&sf=titleonly",
			'author_id=2&sr=topics&sf=titleonly',
			'keywords=foodescription&sr=posts&sf=all',
			'keywords=bartext&sr=posts&sf=all',
			"keywords=foodescription&fid[]=$forum_id&sr=posts&sf=all",
			"keywords=foodescription&t=$topic_id&sr=posts&sf=all",
			'author_id=2&sr=posts&sf=all',
			'keywords=foodescription&sr=posts&sf=titleonly',
			'keywords=bartext&sr=topics&sf=all',
			'keywords=bartext&sr=topics&sf=msgonly',
			'keywords=bartext&sr=topics&sf=firstpost',
		];

		foreach ($search_queries as $query)
		{
			$this->purge_search_cache();
			$crawler = self::request('GET', 'search.php?' . $query);

			$this->assertEquals(0, $crawler->filter('.search.post')->reduce(
				function ($node) use ($forum_id)
				{
					return $node->filter('a[href*="viewforum.php?f=' . $forum_id . '&"], a[href$="viewforum.php?f=' . $forum_id . '"]')->count() > 0;
				}
			)->count(), "$query {$this->search_backend}");
			$this->assertStringNotContainsString('bartext', implode(' ', $crawler->filter('.search.post .content')->each(
				function ($node)
				{
					return $node->text();
				}
			)), "$query {$this->search_backend}");
			$this->assertEquals(0, $crawler->filter('.search.post a, li.row a')->reduce(
				function ($node) use ($topic_id)
				{
					return preg_match('#viewtopic\.php\?(?:.*&)?t=' . $topic_id . '(?:&|$)#', (string) $node->attr('href')) === 1;
				}
			)->count(), "$query {$this->search_backend}");
		}

		$this->logout();
	}

	protected function get_list_topics_forum_id()
	{
		$db = $this->get_db();
		$sql = 'SELECT forum_id
			FROM ' . FORUMS_TABLE . "
			WHERE forum_name = 'List topics forum'";
		$result = $db->sql_query($sql);
		$forum_id = (int) $db->sql_fetchfield('forum_id');
		$db->sql_freeresult($result);

		if (!$forum_id)
		{
			$crawler = self::request('GET', "adm/index.php?i=acp_forums&mode=manage&sid={$this->sid}");
			$form = $crawler->selectButton('addforum')->form(['forum_name' => 'List topics forum']);
			$crawler = self::submit($form);
			$form = $crawler->selectButton('update')->form(['forum_perm_from' => 2]);
			self::submit($form);

			return $this->get_list_topics_forum_id();
		}

		return $forum_id;
	}

	protected function set_forum_user_permissions($forum_id, $user_id, array $permissions)
	{
		$crawler = self::request('GET', "adm/index.php?i=acp_permissions&mode=setting_user_local&user_id[0]=$user_id&forum_id[0]=$forum_id&type=f_&sid={$this->sid}");
		$form = $crawler->selectButton($this->lang('APPLY_ALL_PERMISSIONS'))->form();
		$values = [];
		foreach ($permissions as $permission => $setting)
		{
			$values["setting[$user_id][$forum_id][$permission]"] = $setting;
		}
		$form->setValues($values);
		$crawler = self::submit($form);
		$this->assertContainsLang('AUTH_UPDATED', $crawler->text());
	}

	public function test_search_result_snippet_with_empty_bbcode_uid()
	{
		// Sphinx uses its own index instead of the posts table for author searches
		if (strpos($this->search_backend, 'fulltext_sphinx') !== false)
		{
			$this->markTestSkipped('Sphinx author search uses its own index');
		}

		global $config, $phpbb_container, $phpbb_dispatcher;

		$this->login();

		$message = '[size=85]Snippettestmarker[/size] ' .
			str_repeat('Long message for search result snippet test. ', 10);
		$topic = $this->create_topic(2, 'Test snippet without bbcode_uid', $message);

		// Store the post text the same way extensions
		// using generate_text_for_storage() do
		$config = new \phpbb\config\config(array());
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('config', $config);
		$this->get_test_case_helpers()->set_s9e_services($phpbb_container);

		$stored_message = $message;
		$bbcode_uid = $bbcode_bitfield = '';
		$bbcode_options = 0;
		generate_text_for_storage($stored_message, $bbcode_uid, $bbcode_bitfield,
			$bbcode_options, true, true, true);

		$sql = 'UPDATE ' . POSTS_TABLE . '
			SET ' . $this->db->sql_build_array('UPDATE', array(
				'post_text'			=> $stored_message,
				'bbcode_uid'		=> $bbcode_uid,
				'bbcode_bitfield'	=> $bbcode_bitfield,
			)) . '
			WHERE post_id = ' . (int) $topic['post_id'];
		$this->db->sql_query($sql);

		$this->purge_search_cache();
		$crawler = self::request('GET', 'search.php?author_id=2&sr=posts');

		$page_text = $crawler->filter('#page-body')->text();
		$this->assertStringContainsString('Snippettestmarker', $page_text);
		$this->assertStringNotContainsString('[size=85]', $page_text);
		$post_body_html = $crawler->filter('.postbody')->html();
		$this->assertStringNotContainsString('<r>', $post_body_html);

		$this->delete_topic($topic['topic_id']);
	}

	protected function create_search_index($backend = null)
	{
		$this->add_lang('acp/search');
		$search_type = $backend ?? $this->search_backend;
		$crawler = self::request('GET', 'adm/index.php?i=acp_search&mode=index&sid=' . $this->sid);
		$form = $crawler->selectButton($this->lang('CREATE_INDEX'))->form();
		$form_values = $form->getValues();
		$form_values = array_merge($form_values,
			[
				'search_type'	=> $search_type,
				'action'		=> 'create',
			]
		);
		$form->setValues($form_values);
		$crawler = self::submit($form);

		$meta_refresh = $crawler->filter('meta[http-equiv="refresh"]');

		if ($meta_refresh->count() > 0)
		{
			// Wait for posts to be fully indexed
			while ($meta_refresh->count() > 0)
			{
				preg_match('#url=.+/(adm+.+)#', $meta_refresh->attr('content'), $match);
				$url = $match[1];
				$crawler = self::request('POST', $url);
				$meta_refresh = $crawler->filter('meta[http-equiv="refresh"]');
			}
		}

		$this->assertContainsLang('SEARCH_INDEX_CREATED', $crawler->text());

		// Ensure search index has been actually created
		$crawler = self::request('GET', 'adm/index.php?i=acp_search&mode=index&sid=' . $this->sid);
		$posts_indexed = (int) $crawler->filter('#acp_search_index_' . str_replace('\\', '-', $search_type) . ' td')->reduce(
			function ($node, $i) {
				// Find the value of total posts indexed
				return (strpos($node->text(), $this->lang('FULLTEXT_MYSQL_TOTAL_POSTS')) !== false  || strpos($node->text(), $this->lang('TOTAL_WORDS')) !== false);
			})
		->nextAll()->eq(0)->text();
		$this->assertTrue($posts_indexed > 0);
	}

	protected function delete_search_index()
	{
		$this->add_lang('acp/search');
		$backend_id = '#acp_search_index_' . str_replace('\\', '-', $this->search_backend);

		$crawler = self::request('GET', 'adm/index.php?i=acp_search&mode=index&sid=' . $this->sid);
		$backend_form = $crawler->filter($backend_id);

		// The backend has no index to remove.
		if ($backend_form->count() === 0 || $backend_form->filter('input[name="action"][value="delete"]')->count() === 0)
		{
			return;
		}

		$form = $backend_form->form();
		$form_values = $form->getValues();
		$form_values = array_merge($form_values,
			[
				'search_type'	=> $this->search_backend,
				'action'		=> 'delete',
			]
		);
		$form->setValues($form_values);
		$crawler = self::submit($form);

		$meta_refresh = $crawler->filter('meta[http-equiv="refresh"]');

		if ($meta_refresh->count() > 0)
		{
			// Wait for index to be fully deleted
			while ($meta_refresh->count() > 0)
			{
				preg_match('#url=.+/(adm+.+)#', $meta_refresh->attr('content'), $match);
				$url = $match[1];
				$crawler = self::request('POST', $url);
				$meta_refresh = $crawler->filter('meta[http-equiv="refresh"]');
			}
		}

		$this->assertContainsLang('SEARCH_INDEX_REMOVED', $crawler->text());

		// Ensure search index has been actually removed
		$crawler = self::request('GET', 'adm/index.php?i=acp_search&mode=index&sid=' . $this->sid);
		$posts_indexed = (int) $crawler->filter('#acp_search_index_' . str_replace('\\', '-', $this->search_backend) . ' td')->reduce(
			function ($node, $i) {
				// Find the value of total posts indexed
				return (strpos($node->text(), $this->lang('FULLTEXT_MYSQL_TOTAL_POSTS')) !== false  || strpos($node->text(), $this->lang('TOTAL_WORDS')) !== false);
			})
		->nextAll()->eq(0)->text();
		$this->assertEquals(0, $posts_indexed);
	}
}
