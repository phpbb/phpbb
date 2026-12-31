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

use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\db\driver\driver_interface as db_interface;
use phpbb\module\repository;

class phpbb_module_repository_test extends phpbb_test_case
{
	public function test_sanitize_class(): void
	{
		$repository = new repository(
			$this->createMock(cache_interface::class),
			$this->createMock(db_interface::class),
			'phpbb_modules'
		);

		$this->assertSame('acp', $repository->sanitize_class('acp'));
		$this->assertSame('acp', $repository->sanitize_class('../a.c.p'));
		$this->assertSame('acp', $repository->sanitize_class('..\\acp'));
	}

	public function test_get_modules_returns_cached_data_without_querying_db(): void
	{
		$cached = [
			'modules'	=> [
				['module_id' => 1, 'parent_id' => 0, 'left_id' => 1, 'right_id' => 2],
			],
			'parents'	=> [
				1 => [],
			],
		];

		$cache = $this->createMock(cache_interface::class);
		$cache->expects($this->once())
			->method('get')
			->with('_modules_acp')
			->willReturn($cached);
		$cache->expects($this->never())->method('put');

		$db = $this->createMock(db_interface::class);
		$db->expects($this->never())->method('sql_query');

		$repository = new repository($cache, $db, 'phpbb_modules');

		$this->assertSame($cached, $repository->get_modules('acp'));
	}

	public function test_get_modules_queries_db_builds_parents_and_caches(): void
	{
		$db_rows = [
			['module_id' => '1', 'parent_id' => '0', 'left_id' => '1', 'right_id' => '8'],
			['module_id' => '2', 'parent_id' => '1', 'left_id' => '2', 'right_id' => '5'],
			['module_id' => '3', 'parent_id' => '2', 'left_id' => '3', 'right_id' => '4'],
			['module_id' => '4', 'parent_id' => '1', 'left_id' => '6', 'right_id' => '7'],
			['module_id' => '5', 'parent_id' => '0', 'left_id' => '9', 'right_id' => '10'],
		];

		$cache = $this->createMock(cache_interface::class);
		$cache->expects($this->once())
			->method('get')
			->with('_modules_mcp')
			->willReturn(false);

		$stored_cache = null;
		$cache->expects($this->once())
			->method('put')
			->with('_modules_mcp', $this->isType('array'))
			->willReturnCallback(function (string $key, array $data) use (&$stored_cache) {
				$stored_cache = $data;
			});

		$db = $this->createMock(db_interface::class);
		$db->method('sql_escape')->willReturnArgument(0);
		$db->expects($this->once())->method('sql_query')->willReturn(true);

		$idx = 0;
		$db->method('sql_fetchrow')->willReturnCallback(function () use ($db_rows, &$idx) {
			return $db_rows[$idx++] ?? false;
		});
		$db->expects($this->once())->method('sql_freeresult');

		$repository = new repository($cache, $db, 'phpbb_modules');
		$result = $repository->get_modules('mcp');

		$this->assertSame($db_rows, $result['modules']);
		$this->assertSame([
			1 => [],
			2 => [1 => '0'],
			3 => [1 => '0', 2 => '1'],
			4 => [1 => '0'],
			5 => [],
		], $result['parents']);
		$this->assertSame($result, $stored_cache);
	}

	public function test_get_modules_handles_empty_cached_payload(): void
	{
		$cache = $this->createMock(cache_interface::class);
		$cache->method('get')->willReturn([]);

		$db = $this->createMock(db_interface::class);

		$repository = new repository($cache, $db, 'phpbb_modules');

		$this->assertSame(['modules' => [], 'parents' => []], $repository->get_modules('ucp'));
	}
}
