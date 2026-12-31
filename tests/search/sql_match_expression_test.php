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

class phpbb_search_sql_match_expression_test extends phpbb_test_case
{
	public static function match_expression_data()
	{
		$mysql_title_and_description = "MATCH (t.topic_title, t.topic_desc) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)";
		$mysql_title_or_description = "MATCH (p.post_subject) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)"
			. " OR MATCH (t.topic_desc) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)";
		$postgres_query = "to_tsquery ('simple', 'samurai &champloo ')";
		$postgres_title = "to_tsvector ('simple', p.post_subject) @@ $postgres_query";
		$postgres_title_and_description = "to_tsvector ('simple', t.topic_title || ' ' || t.topic_desc) @@ $postgres_query";
		$postgres_title_or_description = "$postgres_title OR to_tsvector ('simple', t.topic_desc) @@ $postgres_query";

		return array(
			'mysql default' => array(
				'mysql',
				null,
				null,
				"MATCH (p.post_subject) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)",
			),
			'mysql legacy match columns' => array(
				'mysql',
				'p.post_subject, p.post_text',
				null,
				"MATCH (p.post_subject, p.post_text) AGAINST ('+samurai +champloo ' IN BOOLEAN MODE)",
			),
			'mysql combined full-text index' => array(
				'mysql',
				null,
				$mysql_title_and_description,
				"($mysql_title_and_description)",
			),
			'mysql alternative match conditions' => array(
				'mysql',
				null,
				$mysql_title_or_description,
				"($mysql_title_or_description)",
			),
			'postgres default' => array(
				'postgres',
				null,
				null,
				"($postgres_title)",
			),
			'postgres legacy match columns' => array(
				'postgres',
				'p.post_subject, p.post_text',
				null,
				"(to_tsvector ('simple', p.post_subject || ' ' || p.post_text) @@ $postgres_query)",
			),
			'postgres combined full-text index' => array(
				'postgres',
				null,
				$postgres_title_and_description,
				"($postgres_title_and_description)",
			),
			'postgres alternative match conditions' => array(
				'postgres',
				null,
				$postgres_title_or_description,
				"($postgres_title_or_description)",
			),
		);
	}

	/**
	* @dataProvider match_expression_data
	*/
	public function test_keyword_search_match_expression($backend, $columns, $expression, $expected_match)
	{
		global $phpbb_root_path, $phpEx, $cache, $config, $db, $user;

		$cache = new phpbb_mock_cache();
		$config = new \phpbb\config\config(array(
			"fulltext_{$backend}_min_word_len" => 4,
			"fulltext_{$backend}_max_word_len" => 84,
			'fulltext_postgres_ts_name' => 'simple',
			'search_block_size' => 10,
			'search_store_results' => 3600,
		));
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$user = new phpbb_mock_user();
		$user->data['user_id'] = ANONYMOUS;

		$dispatcher = new \phpbb\event\dispatcher();
		if ($columns !== null || $expression !== null)
		{
			$dispatcher->addListener("core.search_{$backend}_keywords_main_query_before", function ($event) use ($columns, $expression)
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
			. ' AND p.post_visibility = 1 AND p.post_id = t.topic_first_post_id';
		$order = ' ORDER BY p.post_time DESC';
		$count_sql = $backend === 'mysql'
			? "SELECT COUNT(DISTINCT t.topic_id, p.post_time) as result_count $expected_sql$order"
			: "SELECT COUNT(DISTINCT t.topic_id) as result_count $expected_sql";
		$search_db->expects($this->once())->method('sql_query_limit')
			->with($this->callback(function ($sql) use ($expected_sql, $order)
			{
				return preg_replace('/\s+/', ' ', $sql) === "SELECT DISTINCT t.topic_id, p.post_time $expected_sql$order";
			}), 10, 0)
			->willReturn(1);
		$search_db->expects($this->once())->method('sql_query')
			->with($this->callback(function ($sql) use ($count_sql)
			{
				return preg_replace('/\s+/', ' ', $sql) === $count_sql;
			}))
			->willReturn(2);
		$search_db->method('sql_fetchrow')->with(1)->willReturnOnConsecutiveCalls(array('topic_id' => 42), false);
		$search_db->method('sql_fetchfield')->with('result_count')->willReturn(1);

		$error = null;
		$class = '\phpbb\search\fulltext_' . $backend;
		$search = new $class($error, $phpbb_root_path, $phpEx, null, $config, $search_db, $user, $dispatcher);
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
