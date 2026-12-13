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

class phpbb_search_mysql_match_expression_test extends phpbb_test_case
{
	public static function match_expression_data()
	{
		$title_and_description = "MATCH (t.topic_title, t.topic_desc) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)";
		$title_or_description = "MATCH (p.post_subject) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)"
			. " OR MATCH (t.topic_desc) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)";

		return array(
			'default' => array(
				null,
				null,
				"MATCH (p.post_subject) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)",
			),
			'legacy match columns' => array(
				'p.post_subject, p.post_text',
				null,
				"MATCH (p.post_subject, p.post_text) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)",
			),
			'combined full-text index' => array(
				null,
				$title_and_description,
				"($title_and_description)",
			),
			'alternative match conditions' => array(
				null,
				$title_or_description,
				"($title_or_description)",
			),
		);
	}

	/**
	* @dataProvider match_expression_data
	*/
	public function test_keyword_search_match_expression($columns, $expression, $expected_match)
	{
		global $phpbb_root_path, $phpEx, $cache, $config, $db, $user;

		$cache = new phpbb_mock_cache();
		$config = new \phpbb\config\config(array(
			'fulltext_mysql_min_word_len' => 4,
			'fulltext_mysql_max_word_len' => 84,
			'search_block_size' => 10,
			'search_store_results' => 3600,
		));
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$user = new phpbb_mock_user();
		$user->data['user_id'] = ANONYMOUS;

		$dispatcher = new \phpbb\event\dispatcher();
		if ($columns !== null || $expression !== null)
		{
			$dispatcher->addListener('core.search_mysql_keywords_main_query_before', function ($event) use ($columns, $expression)
			{
				$this->assertNull($event['sql_match_expression']);
				if ($columns !== null)
				{
					$event['sql_match'] = $columns;
				}
				$event['sql_match_expression'] = $expression;
			});
		}

		$search_db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$search_db->method('sql_escape')->willReturnArgument(0);
		$search_db->method('sql_in_set')->with('p.forum_id', array(7), true)->willReturn('p.forum_id <> 7');
		$expected_sql = 'FROM ' . TOPICS_TABLE . ' t, ' . POSTS_TABLE . ' p'
			. " WHERE $expected_match AND t.topic_id = p.topic_id AND p.forum_id <> 7"
			. ' AND p.post_visibility = 1 AND p.post_id = t.topic_first_post_id ORDER BY p.post_time DESC';
		$search_db->expects($this->once())->method('sql_query_limit')
			->with($this->callback(function ($sql) use ($expected_sql)
			{
				return preg_replace('/\s+/', ' ', $sql) === "SELECT DISTINCT t.topic_id, p.post_time $expected_sql";
			}), 10, 0)
			->willReturn(1);
		$search_db->expects($this->once())->method('sql_query')
			->with($this->callback(function ($sql) use ($expected_sql)
			{
				return preg_replace('/\s+/', ' ', $sql) === "SELECT COUNT(DISTINCT t.topic_id, p.post_time) as result_count $expected_sql";
			}))
			->willReturn(2);
		$search_db->method('sql_fetchrow')->with(1)->willReturnOnConsecutiveCalls(array('topic_id' => 42), false);
		$search_db->method('sql_fetchfield')->with('result_count')->willReturn(1);

		$error = null;
		$search = new \phpbb\search\fulltext_mysql($error, $phpbb_root_path, $phpEx, null, $config, $search_db, $user, $dispatcher);
		$keywords = 'samurai champloo';
		$this->assertTrue($search->split_keywords($keywords, 'all'));

		$sort_by_sql = array('t' => 'p.post_time');
		// The first search builds the queries. The second uses the cached result.
		for ($i = 0; $i < 2; $i++)
		{
			$ids = array();
			$start = 0;
			$count = $search->keyword_search('topics', 'titleonly', 'all', $sort_by_sql, 't', 'd', 0,
				array(7), 'p.post_visibility = 1', 0, array(), '', $ids, $start, 10);
			$this->assertSame(1, $count);
			$this->assertSame(array(42), $ids);
		}
	}
}
