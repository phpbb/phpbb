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

require_once __DIR__ . '/../test_framework/phpbb_search_test_case.php';

class phpbb_search_native_test extends phpbb_search_test_case
{
	protected $db;
	protected $search;
	protected $dispatcher;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/posts.xml');
	}

	protected function setUp(): void
	{
		global $phpbb_root_path, $phpEx, $config, $cache;

		parent::setUp();

		// dbal uses cache
		$cache = new phpbb_mock_cache();

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');;

		$this->db = $this->new_dbal();
		$this->dispatcher = new \phpbb\event\dispatcher();
		$error = null;
		$class = self::get_search_wrapper('\phpbb\search\fulltext_native');
		$config['fulltext_native_min_chars'] = 2;
		$config['fulltext_native_max_chars'] = 14;
		$config['fulltext_native_load_upd'] = true;
		$config['max_num_search_keywords'] = 10;
		$config['search_block_size'] = 10;
		$config['search_store_results'] = 3600;
		$this->search = new $class($error, $phpbb_root_path, $phpEx, null, $config, $this->db, $user, $this->dispatcher);
	}

	public function test_search_title_includes_words_added_by_extension()
	{
		global $db, $user;

		$db = $this->db;
		$user = new phpbb_mock_user();
		$user->data['user_id'] = ANONYMOUS;

		$db->sql_query('INSERT INTO ' . TOPICS_TABLE . ' ' . $db->sql_build_array('INSERT', array(
			'topic_first_post_id' => 1,
			'topic_title' => 'Samurai',
		)));
		$topic_id = (int) $db->sql_nextid();
		$db->sql_query('UPDATE ' . POSTS_TABLE . ' SET topic_id = ' . $topic_id . ', post_visibility = 1 WHERE post_id IN (1, 2)');

		$description = 'Champloo';
		$search = $this->search;
		$this->dispatcher->addListener('core.search_native_index_before', function ($event) use (&$description, $search)
		{
			// A topic description belongs to its first post.
			if ((int) $event['post_id'] !== 1)
			{
				return;
			}
			$title_words = array_unique(array_merge($event['split_title'], $search->split_message($description)));
			$current_words = array_keys($event['cur_words']['title']);
			$words = $event['words'];
			$words['add']['title'] = array_diff($title_words, $current_words);
			$words['del']['title'] = array_diff($current_words, $title_words);
			$event['words'] = $words;
		});

		$subject = 'Samurai';
		$message = 'Japanese series';
		$search->index('post', 1, $message, $subject, ANONYMOUS, 2);

		$this->assert_title_search('champloo', array($topic_id));
		$this->assert_title_search('samurai champloo', array($topic_id));
		$this->assert_title_search('japanese', array());

		$description = 'Adventure';
		$search->index('edit', 1, $message, $subject, ANONYMOUS, 2);

		$this->assert_title_search('champloo', array());
		$this->assert_title_search('samurai adventure', array($topic_id));
	}

	protected function assert_title_search($keywords, array $expected_ids)
	{
		$ids = array();
		$start = 0;
		if ($this->search->split_keywords($keywords, 'all'))
		{
			$count = $this->search->keyword_search('topics', 'titleonly', 'all', array('t' => 'p.post_time'), 't', 'd', 0,
				array(), 'p.post_visibility = 1', 0, array(), '', $ids, $start, 10);
			$this->assertSame(count($expected_ids), (int) $count);
		}
		$this->assertSame($expected_ids, $ids);
	}

	public function keywords()
	{
		return array(
			// keywords
			// terms
			// ok
			// must contain ids
			// must not contain ids
			// common words
			array(
				'foo',
				'all',
				true,
				array(1),
				array(),
				array(),
			),
			array(
				'baaz*',
				'all',
				true,
				array('\'baaz%\''),
				array(),
				array(),
			),
			array(
				'ba*az',
				'all',
				true,
				array(4),
				array(),
				array(),
			),
			array(
				'ba*z',
				'all',
				true,
				array(), // <= 3 chars after removing *
				array(),
				array(),
			),
			array(
				'baa* baaz*',
				'all',
				true,
				array('\'baa%\'', 4),
				array(),
				array(),
			),
			array(
				'ba*z baa*',
				'all',
				true,
				array('\'baa%\''), // baz is <= 3 chars, only baa* is left
				array(),
				array(),
			),
			array(
				'baaz* commonword',
				'all',
				true,
				array('\'baaz%\''),
				array(),
				array('commonword'),
			),
			array(
				'foo bar',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			// leading, trailing and multiple spaces
			array(
				'      foo    bar   ',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			// words too short
			array(
				'f',
				'all',
				false,
				null,
				null,
				// short words count as "common" words
				array('f'),
			),
			array(
				'f o o',
				'all',
				false,
				null,
				null,
				array('f', 'o', 'o'),
			),
			array(
				'f -o -o',
				'all',
				false,
				null,
				null,
				array('f', 'o', 'o'),
			),
			array(
				'foo -bar',
				'all',
				true,
				array(1),
				array(2),
				array(),
			),
			// all negative
			array(
				'-foo',
				'all',
				true,
				array(),
				array(1),
				array(),
			),
			array(
				'-foo -bar',
				'all',
				true,
				array(),
				array(1, 2),
				array(),
			),
			array(
				'foo -foo',
				'all',
				true,
				array(1),
				array(1),
				array(),
			),
			array(
				'-foo foo',
				'all',
				true,
				array(1),
				array(1),
				array(),
			),
			// some creative edge cases
			array(
				'foo foo-',
				'all',
				true,
				array(1, 1),
				array(),
				array(),
			),
			array(
				'foo- foo',
				'all',
				true,
				array(1, 1),
				array(),
				array(),
			),
			array(
				'foo-bar',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			array(
				'foo-bar-foo',
				'all',
				true,
				array(1, 2, 1),
				array(),
				array(),
			),
			// all common
			array(
				'commonword',
				'all',
				false,
				null,
				null,
				array('commonword'),
			),
			// some common
			array(
				'commonword foo',
				'all',
				true,
				array(1),
				array(),
				array('commonword'),
			),
		);
	}

	/**
	* @dataProvider keywords
	*/
	public function test_split_keywords($keywords, $terms, $ok, $must_contain, $must_not_contain, $common)
	{
		$rv = $this->search->split_keywords($keywords, $terms);
		$this->assertEquals($ok, $rv);
		if ($ok)
		{
			// only check criteria if the search is going to be performed
			$this->assert_array_content_equals($must_contain, $this->search->get_must_contain_ids());
			$this->assert_array_content_equals($must_not_contain, $this->search->get_must_not_contain_ids());
		}
		$this->assert_array_content_equals($common, $this->search->get_common_words());
	}

	public function data_split_keywords_max(): array
	{
		return [
			'character count within limits separated by more spaces' => [
				'foo    bar    baz    boo    far   faz    roo     rar    raz    zoo',
				'all',
				false,
			],
			'character count within limits separated by spaces' => [
				'foo bar baz boo far faz roo rar raz zoo',
				'all',
				false,
			],
			'character count within limits separated by +, spaces after +' => [
				'foo+ bar+ baz+ boo+ far+ faz+ roo+ rar+ raz+ zoo',
				'all',
				false,
			],
			'character count within limits separated by +, no spaces' => [
				'foo+bar+baz+boo+far+faz+roo+rar+raz+zoo',
				'all',
				false,
			],
			'character count outside limits separated by +, no spaces' => [
				'foo+bar+baz+boo+far+faz+roo+rar+raz+zoo+zar',
				'all',
				true,
			],
			'character count outside limits separated by + and spaces' => [
				'foo +bar +baz +boo +far +faz +roo +rar +raz +zoo +zar',
				'all',
				true,
			],
			'character count outside limits separated by spaces' => [
				'foo bar baz boo far faz roo rar raz zoo zar',
				'all',
				true,
			],
			'character count outside limits separated by -, no spaces' => [
				'foo-bar-baz-boo-far-faz-roo-rar-raz-zoo-zar',
				'all',
				true,
			],
			'character count outside limits separated by - and spaces' => [
				'foo -bar -baz -boo -far -faz -roo -rar -raz -zoo -zar',
				'all',
				true,
			],
			'character count outside limits separated by |, no spaces' => [
				'foo|bar|baz|boo|far|faz|roo|rar|raz|zoo|zar',
				'all',
				true,
			],
			'character count outside limits separated by | and spaces' => [
				'foo |bar |baz |boo |far |faz |roo |rar |raz |zoo |zar',
				'all',
				true,
			],
		];
	}

	/**
	 * @dataProvider data_split_keywords_max
	 */
	public function test_split_max_keywords($keywords, $terms, $expect_error)
	{
		if ($expect_error)
		{
			$this->setExpectedTriggerError(E_USER_NOTICE, 'MAX_NUM_SEARCH_KEYWORDS_REFINE');
		}

		$this->assertTrue($this->search->split_keywords($keywords, $terms));
	}
}
