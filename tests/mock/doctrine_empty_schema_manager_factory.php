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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\SchemaManagerFactory;
use Doctrine\DBAL\Schema\SQLiteSchemaManager;

/**
 * Creates schema managers which report a database without any tables, without
 * ever connecting to one
 */
class phpbb_mock_doctrine_empty_schema_manager_factory implements SchemaManagerFactory
{
	public function createSchemaManager(Connection $connection): AbstractSchemaManager
	{
		return new class($connection, new SQLitePlatform()) extends SQLiteSchemaManager
		{
			public function listTableNames(): array
			{
				return [];
			}

			public function introspectTableNames(): array
			{
				return [];
			}
		};
	}
}
