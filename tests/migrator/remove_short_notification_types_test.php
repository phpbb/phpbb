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

class phpbb_migrator_remove_short_notification_types_test extends phpbb_database_test_case
{
	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/remove_short_notification_types.xml');
	}

	public function test_remove_short_notification_types()
	{
		global $phpbb_root_path, $phpEx;

		$db = $this->new_dbal();
		$factory = new \phpbb\db\tools\factory();

		$migration = new \phpbb\db\migration\data\v33x\remove_short_notification_types(
			new \phpbb\config\config([]),
			$db,
			$factory->get($db),
			$phpbb_root_path,
			$phpEx,
			'phpbb_'
		);
		$migration->remove_short_notification_types();

		$sql = 'SELECT notification_type_name
			FROM phpbb_notification_types
			ORDER BY notification_type_id ASC';
		$result = $db->sql_query($sql);
		$names = array_column($db->sql_fetchrowset($result), 'notification_type_name');
		$db->sql_freeresult($result);

		$this->assertSame([
			'notification.type.report_post',
			'vendor.extension.notification.type.topic',
		], $names);
	}
}
