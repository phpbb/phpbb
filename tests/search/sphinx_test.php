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

class phpbb_search_sphinx_test extends phpbb_test_case
{
	/** @var \phpbb\search\fulltext_sphinx */
	protected $search;

	/** @var \phpbb\db\tools\tools_interface|\PHPUnit\Framework\MockObject\MockObject */
	protected $db_tools;

	protected function setUp(): void
	{
		global $phpbb_root_path, $phpEx, $phpbb_container;

		parent::setUp();

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$config = new \phpbb\config\config([
			'fulltext_sphinx_id'	=> 'gokw5rvjvvxp8kgj',
			'fulltext_sphinx_host'	=> '127.0.0.1',
			'fulltext_sphinx_port'	=> 9312,
		]);
		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('sql_build_array')->willReturn('(counter_id, max_doc_id) VALUES (1, 0)');

		$this->db_tools = $this->createMock(\phpbb\db\tools\tools_interface::class);
		$phpbb_container = $this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class);
		$phpbb_container->method('get')->with('dbal.tools')->willReturn($this->db_tools);

		$dispatcher = new phpbb_mock_event_dispatcher();
		$user = $this->createMock(\phpbb\user::class);

		$error = false;
		$this->search = new \phpbb\search\fulltext_sphinx(
			$error,
			$phpbb_root_path,
			$phpEx,
			$auth,
			$config,
			$db,
			$user,
			$dispatcher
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

	/**
	 * @dataProvider data_split_keywords
	 */
	public function test_split_keywords(string $keywords, string $terms, bool $expected_result, string $expected_query): void
	{
		$this->assertSame($expected_result, $this->search->split_keywords($keywords, $terms));
		$this->assertSame($expected_query, (string) $this->search->get_search_query());
	}

	public function test_create_index(): void
	{
		$this->db_tools->method('sql_table_exists')->willReturn(false);
		$this->db_tools->expects($this->once())->method('sql_create_table')->with(SPHINX_TABLE);

		$this->assertFalse($this->search->create_index(null, ''));
	}
}
