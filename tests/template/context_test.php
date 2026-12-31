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

class context_test extends phpbb_test_case
{
	protected $context;
	protected function setUp(): void
	{
		$this->context = new \phpbb\template\context();

		for ($i = 0; $i < 10; $i++)
		{
			$this->context->assign_block_vars('block' . $i, array(
				'FOO' . $i	=> 'foo' . $i,
				'BAR' . $i	=> 'bar' . $i,
			));

			for ($j = 0; $j < 10; $j++)
			{
				$this->context->assign_block_vars('block' . $i . '.subblock', array(
					'SUBFOO'	=> 'subfoo' . $j,
					'SUBBAR'	=> 'subbar' . $j,
				));

				for ($k = 0; $k < 10; $k++)
				{
					$this->context->assign_block_vars('block' . $i . '.subblock.subsubblock', array(
						'SUBSUBFOO'	=> 'subsubfoo' . $k,
						'SUBSUBBAR'	=> 'subsubbar' . $k,
					));
				}
			}
		}
	}

	public static function retrieve_block_vars_data()
	{
		return array(
			array('foo', array(), array()), // non-existent top-level block
			array('block1.foo', array(), array()), // non-existent sub-level block
			array('block1', array(), array( // top-level block, all vars
				'FOO1'	=> 'foo1',
				'BAR1'	=> 'bar1',
			)),
			array('block1', array('FOO1'), array( // top-level block, one var
				'FOO1'	=> 'foo1',
			)),
			array('block2.subblock', array(), array( // sub-level block, all vars
				'SUBFOO'	=> 'subfoo9',
				'SUBBAR'	=> 'subbar9',
			)),
			array('block2.subblock', array('SUBBAR'), array( // sub-level block, one var
				'SUBBAR'	=> 'subbar9',
			)),
			array('block2.subblock.subsubblock', array(), array( // sub-sub-level block, all vars
				'SUBSUBFOO'	=> 'subsubfoo9',
				'SUBSUBBAR'	=> 'subsubbar9',
			)),
			array('block2.subblock.subsubblock', array('SUBSUBBAR'), array( // sub-sub-level block, one var
				'SUBSUBBAR'	=> 'subsubbar9',
			)),
			array('block3.subblock[2]', array(), array( // sub-level, exact index, all vars
				'SUBFOO'	=> 'subfoo2',
				'SUBBAR'	=> 'subbar2',
			)),
			array('block3.subblock[2]', array('SUBBAR'), array( // sub-level, exact index, one var
				'SUBBAR'	=> 'subbar2',
			)),
			array('block3.subblock[3].subsubblock[5]', array(), array( // sub-sub-level, exact index, all vars
				'SUBSUBFOO'	=> 'subsubfoo5',
				'SUBSUBBAR'	=> 'subsubbar5',
			)),
			array('block3.subblock[4].subsubblock[6]', array('SUBSUBFOO'), array( // sub-sub-level, exact index, one var
				'SUBSUBFOO'	=> 'subsubfoo6',
			)),
		);
	}

	#[DataProvider('retrieve_block_vars_data')]
	public function test_retrieve_block_vars($blockname, $vararray, $result)
	{
		$this->assertEquals($result, $this->context->retrieve_block_vars($blockname, $vararray));
	}

	/**
	 * Build a context with rows a, b and c, each holding two inner rows
	 */
	protected function get_nested_context(): \phpbb\template\context
	{
		$context = new \phpbb\template\context();

		foreach (['a', 'b', 'c'] as $outer)
		{
			$context->assign_block_vars('outer', ['NAME' => $outer]);
			$context->assign_block_vars('outer.inner', ['NAME' => $outer . '1']);
			$context->assign_block_vars('outer.inner', ['NAME' => $outer . '2']);
		}

		return $context;
	}

	/**
	 * Reduce template data to the names of the outer rows and their inner rows
	 */
	protected function get_names(\phpbb\template\context $context): array
	{
		$names = [];
		foreach ($context->get_data_ref()['outer'] ?? [] as $row)
		{
			$names[$row['NAME']] = array_column($row['inner'] ?? [], 'NAME');
		}

		return $names;
	}

	public static function destroy_block_vars_data(): array
	{
		$all = ['a' => ['a1', 'a2'], 'b' => ['b1', 'b2'], 'c' => ['c1', 'c2']];

		return [
			'whole top-level block' => ['outer', []],
			'whole nested block of last row' => ['outer.inner', ['c' => []] + $all],
			'whole nested block, empty index' => ['outer[].inner', ['c' => []] + $all],
			'whole nested block of first row' => ['outer[0].inner', ['a' => []] + $all],
			'single top-level row' => ['outer[1]', ['a' => ['a1', 'a2'], 'c' => ['c1', 'c2']]],
			'last top-level row' => ['outer[]', ['a' => ['a1', 'a2'], 'b' => ['b1', 'b2']]],
			'single nested row' => ['outer[1].inner[0]', ['b' => ['b2']] + $all],
			'last nested row' => ['outer[1].inner[]', ['b' => ['b1']] + $all],
			'row index out of bounds' => ['outer[3]', $all],
			'nested row index out of bounds' => ['outer[1].inner[2]', $all],
			'missing block' => ['missing', $all],
			'missing row' => ['missing[0]', $all],
			'missing parent block' => ['missing.inner', $all],
			'missing indexed parent block' => ['missing[1].inner', $all],
			'missing nested block' => ['outer[0].missing', $all],
		];
	}

	#[DataProvider('destroy_block_vars_data')]
	public function test_destroy_block_vars(string $blockname, array $expected): void
	{
		$context = $this->get_nested_context();

		$this->assertTrue($context->destroy_block_vars($blockname));
		$this->assertEquals($expected, $this->get_names($context));
		$this->assertArrayNotHasKey('missing', $context->get_data_ref());
	}

	public function test_destroy_block_vars_updates_row_vars(): void
	{
		$context = $this->get_nested_context();
		$context->destroy_block_vars('outer[0]');

		$rows = $context->get_data_ref()['outer'];
		$this->assertSame([0, 1], array_column($rows, 'S_ROW_NUM'));
		$this->assertSame([2, 2], array_column($rows, 'S_NUM_ROWS'));
		$this->assertTrue($rows[0]['S_FIRST_ROW']);
		$this->assertTrue($rows[1]['S_LAST_ROW']);
	}

	public function test_delete_only_row(): void
	{
		$context = new \phpbb\template\context();
		$context->assign_block_vars('outer', ['NAME' => 'a']);
		$context->assign_block_vars('outer.inner', ['NAME' => 'a1']);

		$this->assertTrue($context->alter_block_array('outer.inner', [], true, 'delete'));
		$this->assertArrayNotHasKey('inner', $context->get_data_ref()['outer'][0]);

		$this->assertTrue($context->alter_block_array('outer', [], true, 'delete'));
		$this->assertArrayNotHasKey('outer', $context->get_data_ref());
	}

	public static function alter_missing_parent_data(): array
	{
		return [
			['missing.inner', 'insert'],
			['missing.inner', 'change'],
			['missing.inner', 'delete'],
			['missing[1].inner', 'insert'],
			['outer.missing.inner', 'insert'],
		];
	}

	#[DataProvider('alter_missing_parent_data')]
	public function test_alter_block_array_missing_parent(string $blockname, string $mode): void
	{
		$context = $this->get_nested_context();
		$expected = $context->get_data_ref();

		$this->assertFalse($context->alter_block_array($blockname, ['NAME' => 'new'], true, $mode));
		$this->assertEquals($expected, $context->get_data_ref());
	}

	public function test_search_key_missing_in_some_rows(): void
	{
		$context = new \phpbb\template\context();
		$context->assign_block_vars('outer', ['OTHER' => 'x']);
		$context->assign_block_vars('outer', ['NAME' => 'b']);

		$this->assertSame(1, $context->find_key_index('outer', ['NAME' => 'b']));
		$this->assertFalse($context->find_key_index('outer', ['NAME' => 'c']));

		$this->assertTrue($context->alter_block_array('outer', ['NAME' => 'changed'], ['NAME' => 'b'], 'change'));
		$this->assertSame(['NAME' => 'changed'], $context->retrieve_block_vars('outer[1]', ['NAME']));
		$this->assertFalse($context->alter_block_array('outer', [], ['NAME' => 'c'], 'delete'));
	}
}
