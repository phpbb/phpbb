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

class phpbb_migrations_add_schema_org_migration_test extends phpbb_migration_test_base
{
	protected $migration_class = '\phpbb\db\migration\data\v400\add_schema_org';
	protected $fixture = '/fixtures/migration_add_schema_org.xml';

	public function test_add_schema_org_migration()
	{
		$sql = "SELECT config_value FROM phpbb_config
			WHERE config_name = 'load_schema_org'";
		$result = $this->db->sql_query($sql);
		$this->assertFalse($this->db->sql_fetchfield('config_value'));
		$this->db->sql_freeresult($result);

		$this->apply_migration();

		$sql = "SELECT config_value FROM phpbb_config
			WHERE config_name = 'load_schema_org'";
		$result = $this->db->sql_query($sql);
		$this->assertSame('1', $this->db->sql_fetchfield('config_value'));
		$this->db->sql_freeresult($result);

		$this->revert_migration();

		$sql = "SELECT config_value FROM phpbb_config
			WHERE config_name = 'load_schema_org'";
		$result = $this->db->sql_query($sql);
		$this->assertFalse($this->db->sql_fetchfield('config_value'));
		$this->db->sql_freeresult($result);

		// Apply migration back
		$this->apply_migration();
	}
}
