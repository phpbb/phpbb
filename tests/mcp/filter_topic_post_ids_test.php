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

require_once __DIR__ . '/../../phpBB/includes/functions_mcp.php';

class phpbb_mcp_filter_topic_post_ids_test extends phpbb_database_test_case
{
	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/filter_topic_post_ids.xml');
	}

	protected function setUp(): void
	{
		global $db;

		parent::setUp();

		$db = $this->new_dbal();
	}

	public static function data_filter_topic_post_ids()
	{
		return [
			'all posts of topic'				=> [[1, 2, 3], 1, [1, 2, 3]],
			'order is kept'						=> [[3, 1, 2], 1, [3, 1, 2]],
			'posts of other topic removed'		=> [[4, 1, 3], 1, [1, 3]],
			'string ids'						=> [['3', '1'], 1, [3, 1]],
			'only posts of other topic'			=> [[1, 2], 2, []],
			'non existent posts'				=> [[99, 2], 1, [2]],
			'non existent topic'				=> [[1, 2], 99, []],
			'empty list'						=> [[], 1, []],
		];
	}

	#[DataProvider('data_filter_topic_post_ids')]
	public function test_filter_topic_post_ids($post_ids, $topic_id, $expected)
	{
		$this->assertEquals($expected, phpbb_filter_topic_post_ids($post_ids, $topic_id));
	}
}
