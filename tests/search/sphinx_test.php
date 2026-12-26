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
			['fooo baar', 'all', true, '+fooo +baar '],
			['fooo baar', 'any', true, 'fooo baar '],
			['barsearch-testing', 'all', true, '+barsearch +testing '],
			['barsearch - testing', 'all', true, '+barsearch +testing '],
			['barsearch -testing', 'all', true, '+barsearch -testing '],
			['loremipsumdedo -', 'all', true, '+loremipsumdedo '],
			['fooo |baar NOT baaz', 'all', true, '+fooo baar -baaz '],
			['"exact phrase" -excluded', 'all', true, '+&quot;exact +phrase&quot; -excluded '],
			['   -   ', 'all', false, ''],
			['', 'all', false, ''],
		];
	}

	#[DataProvider('data_split_keywords')]
	public function test_split_keywords(string $keywords, string $terms, bool $expected_result, string $expected_query): void
	{
		$this->assertSame($expected_result, $this->search->split_keywords($keywords, $terms));
		$this->assertSame($expected_query, $this->search->get_search_query());
	}

	public function test_create_index_with_default_db_tools_prefix(): void
	{
		// Verifies create_index() succeeds even when set_table_prefix() has not been called explicitly
		$this->assertNull($this->search->create_index());
	}
}
