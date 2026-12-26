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

class phpbb_search_sphinx_test extends phpbb_test_case
{
	protected \phpbb\search\backend\fulltext_sphinx $search;
	protected \phpbb\db\tools\tools_interface $db_tools;

	protected function setUp(): void
	{
		global $phpbb_root_path, $phpEx;

		parent::setUp();

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$config = new \phpbb\config\config([
			'fulltext_sphinx_id'	=> 'saw9zf2fdhp1goue',
			'fulltext_sphinx_host'	=> '127.0.0.1',
			'fulltext_sphinx_port'	=> 9312,
		]);
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_build_array')->willReturn('(counter_id, max_doc_id) VALUES (1, 0)');

		$schema_manager = $this->createMock(\Doctrine\DBAL\Schema\AbstractSchemaManager::class);
		$schema_manager->method('tablesExist')->willReturn(false);
		$schema_manager->method('introspectSchema')->willReturn(new \Doctrine\DBAL\Schema\Schema());
		$schema_manager->method('createComparator')->willReturn(
			new \Doctrine\DBAL\Schema\Comparator(new \Doctrine\DBAL\Platforms\SQLitePlatform())
		);

		$doctrine = $this->createMock(\Doctrine\DBAL\Connection::class);
		$doctrine->method('createSchemaManager')->willReturn($schema_manager);
		$doctrine->method('getDatabasePlatform')->willReturn(new \Doctrine\DBAL\Platforms\SQLitePlatform());
		$this->db_tools = (new \phpbb\db\tools\factory())->get($doctrine, true);

		$dispatcher = new phpbb_mock_event_dispatcher();
		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$log = $this->createMock(\phpbb\log\log::class);
		$user = $this->createMock(\phpbb\user::class);

		$this->search = new \phpbb\search\backend\fulltext_sphinx(
			$auth,
			$config,
			$db,
			$this->db_tools,
			$dispatcher,
			$language,
			$log,
			$user,
			$phpbb_root_path,
			$phpEx
		);
	}

	public static function data_split_keywords(): array
	{
		return [
			['fooo baar', 'all', true, 'fooo baar'],
			['fooo baar', 'any', true, 'fooo baar'],
			['+fooo -baar |baaz', 'any', true, 'fooo baar baaz'],
			['fooo OR baar', 'all', true, 'fooo | baar'],
			['fooo |baar NOT baaz', 'all', true, 'fooo |baar -baaz'],
			['barsearch-testing', 'all', true, 'barsearch-testing'],
			['barsearch - testing', 'all', true, 'barsearch testing'],
			['barsearch -testing', 'all', true, 'barsearch -testing'],
			['loremipsumdedo -', 'all', true, 'loremipsumdedo'],
			['"exact phrase" -excluded', 'all', true, '&quot;exact phrase&quot; -excluded'],
			['"hello world"~10', 'all', true, '&quot;hello world&quot;~10'],
			['"the world is a wonderful place"/3', 'all', true, '&quot;the world is a wonderful place&quot;/3'],
			['aaa << bbb << ccc', 'all', true, 'aaa << bbb << ccc'],
			['=cats =&quot;exact phrase&quot;', 'all', true, '=cats =&quot;exact phrase&quot;'],
			['AT&amp;T P &amp; L $100 100% @user #tag', 'all', true, 'AT&amp;T P &amp; L $100 100% @user #tag'],
			['| fooo || baar |', 'all', true, 'fooo | baar'],
			['fooo - ()', 'all', true, 'fooo'],
			['   -   ', 'all', false, ''],
			['   +   ', 'all', false, ''],
			['   |   ', 'all', false, ''],
			['""', 'all', false, ''],
			['', 'all', false, ''],
		];
	}

	#[DataProvider('data_split_keywords')]
	public function test_split_keywords(string $keywords, string $terms, bool $expected_result, string $expected_query): void
	{
		$this->assertSame($expected_result, $this->search->split_keywords($keywords, $terms));
		$this->assertSame($expected_query, $this->search->get_search_query());
	}

	public static function data_keyword_search_query(): array
	{
		return [
			['fooo OR baar', 'all', 'fooo | baar'],
			['fooo |baar NOT baaz', 'all', 'fooo |baar -baaz'],
			['barsearch-testing', 'all', '("barsearch testing"|barsearchtesting*)'],
			['barsearch - testing', 'all', 'barsearch testing'],
			['barsearch -testing', 'all', 'barsearch -testing'],
			['loremipsumdedo -', 'all', 'loremipsumdedo'],
			['"hello world"~10', 'all', '"hello world"~10'],
			['"the world is a wonderful place"/3', 'all', '"the world is a wonderful place"/3'],
			['aaa << bbb << ccc', 'all', 'aaa << bbb << ccc'],
			['=cats =&quot;exact phrase&quot;', 'all', '=cats ="exact phrase"'],
			['AT&amp;T P &amp; L $100 100% @user #tag', 'all', 'AT&T P & L \$100 100% \@user #tag'],
		];
	}

	#[DataProvider('data_keyword_search_query')]
	public function test_keyword_search_preserves_sphinx_syntax(string $keywords, string $terms, string $expected_sphinx_query): void
	{
		$sphinx_client = $this->createMock(\SphinxClient::class);
		$sphinx_client->expects($this->once())
			->method('Query')
			->with($expected_sphinx_query, 'index_phpbb_saw9zf2fdhp1goue_delta;index_phpbb_saw9zf2fdhp1goue_main')
			->willReturn(['total_found' => 0]);
		$sphinx_client->method('GetLastError')->willReturn('');

		$reflection = new \ReflectionProperty($this->search, 'sphinx');
		$reflection->setValue($this->search, $sphinx_client);

		$this->assertTrue($this->search->split_keywords($keywords, $terms));

		$id_ary = [];
		$start = 0;
		$this->assertFalse($this->search->keyword_search(
			'posts',
			'all',
			$terms,
			[],
			't',
			'd',
			'0',
			[],
			'',
			0,
			[],
			'',
			$id_ary,
			$start,
			10
		));
	}

	public function test_create_index_with_default_db_tools_prefix(): void
	{
		// Verifies create_index() succeeds even when set_table_prefix() has not been called explicitly
		$this->assertNull($this->search->create_index());
	}
}
