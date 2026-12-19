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

require_once __DIR__ . '/migration_test_base.php';

class phpbb_migrations_ban_table_mode_index_migration_test extends phpbb_migration_test_base
{
	protected $migration_class = '\phpbb\db\migration\data\v400\ban_table_mode_index';
	protected $fixture = '/fixtures/migration_ban_table_mode_index.xml';

	public function test_ban_table_mode_index_migration()
	{
		// Index is part of the generated schema, remove it to test adding it on update
		$this->db_tools->sql_index_drop('phpbb_bans', 'bans_ban_mode');
		$this->assertFalse($this->db_tools->sql_index_exists('phpbb_bans', 'bans_ban_mode'));

		$this->apply_migration();
		$this->assertTrue($this->db_tools->sql_index_exists('phpbb_bans', 'bans_ban_mode'));

		$this->revert_migration();
		$this->assertFalse($this->db_tools->sql_index_exists('phpbb_bans', 'bans_ban_mode'));

		// Apply migration back
		$this->apply_migration();
		$this->assertTrue($this->db_tools->sql_index_exists('phpbb_bans', 'bans_ban_mode'));
	}
}
