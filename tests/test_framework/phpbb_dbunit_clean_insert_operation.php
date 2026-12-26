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

use PHPUnit\DbUnit\Database\Connection;
use PHPUnit\DbUnit\DataSet\IDataSet;
use PHPUnit\DbUnit\DataSet\ITable;
use PHPUnit\DbUnit\Operation\Exception as OperationException;
use PHPUnit\DbUnit\Operation\Operation;

/**
* Fast transactional clean-insert DbUnit setup operation.
*
* Replaces per-table TRUNCATE TABLE DDL (and per-table schema introspection on
* insert) with transactional DELETE FROM + selective AUTO_INCREMENT reset on
* InnoDB and direct prepared INSERT statements across all supported engines.
*/
class phpbb_dbunit_clean_insert_operation implements Operation
{
	/** @var \WeakMap<\PDO, bool> */
	private $mysql_is_innodb;

	/** @var \WeakMap<\PDO, array<string, string|null>> */
	private $mssql_identity_columns;

	public function __construct()
	{
		$this->mysql_is_innodb = new \WeakMap();
		$this->mssql_identity_columns = new \WeakMap();
	}

	/**
	* {@inheritdoc}
	*/
	public function execute(Connection $connection, IDataSet $dataSet): void
	{
		$pdo = $connection->getConnection();
		$driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

		if ($driver === 'mysql')
		{
			$this->execute_mysql($connection, $pdo, $dataSet);
			return;
		}

		if (in_array($driver, ['sqlsrv', 'dblib', 'odbc'], true))
		{
			$this->execute_mssql($connection, $pdo, $dataSet);
			return;
		}

		$pdo->beginTransaction();
		try
		{
			foreach ($dataSet->getReverseIterator() as $table)
			{
				$table_name = $table->getTableMetaData()->getTableName();
				$query = 'DELETE FROM ' . $connection->quoteSchemaObject($table_name);
				try
				{
					$pdo->exec($query);
				}
				catch (\PDOException $e)
				{
					throw new OperationException('DELETE_ALL', $query, [], $table, $e->getMessage());
				}
			}

			$this->insert_rows($connection, $pdo, $dataSet, false);
			$pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($pdo->inTransaction())
			{
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	* Execute TRUNCATE TABLE followed by transactional INSERT on MSSQL.
	*
	* Runs TRUNCATE TABLE outside the INSERT transaction and only enables
	* IDENTITY_INSERT on tables whose IDENTITY column is present in the dataset,
	* preventing SQL Server Error 8106 from rolling back active transactions.
	*/
	private function execute_mssql(Connection $connection, \PDO $pdo, IDataSet $dataSet): void
	{
		$truncate_command = $connection->getTruncateCommand();

		foreach ($dataSet->getReverseIterator() as $table)
		{
			$table_name = $table->getTableMetaData()->getTableName();
			$query = $truncate_command . ' ' . $connection->quoteSchemaObject($table_name);
			try
			{
				$pdo->exec($query);
			}
			catch (\PDOException $e)
			{
				throw new OperationException('TRUNCATE', $query, [], $table, $e->getMessage());
			}
		}

		$pdo->beginTransaction();
		try
		{
			$this->insert_rows($connection, $pdo, $dataSet, true);
			$pdo->commit();
		}
		catch (\Throwable $e)
		{
			if ($pdo->inTransaction())
			{
				$pdo->rollBack();
			}
			throw $e;
		}
	}

	/**
	* Execute transactional DELETE + selective AUTO_INCREMENT reset on InnoDB,
	* or TRUNCATE TABLE + prepared INSERT on non-transactional engines (MyISAM).
	*/
	private function execute_mysql(Connection $connection, \PDO $pdo, IDataSet $dataSet): void
	{
		$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

		try
		{
			if (!$this->is_mysql_innodb($pdo))
			{
				$truncate_command = $connection->getTruncateCommand();
				foreach ($dataSet->getReverseIterator() as $table)
				{
					$table_name = $table->getTableMetaData()->getTableName();
					$query = $truncate_command . ' ' . $connection->quoteSchemaObject($table_name);
					try
					{
						$pdo->exec($query);
					}
					catch (\PDOException $e)
					{
						throw new OperationException('TRUNCATE', $query, [], $table, $e->getMessage());
					}
				}

				$this->insert_rows($connection, $pdo, $dataSet, false);
				return;
			}

			$dataset_tables = [];

			$pdo->beginTransaction();
			try
			{
				foreach ($dataSet->getReverseIterator() as $table)
				{
					$table_name = $table->getTableMetaData()->getTableName();
					$dataset_tables[$table_name] = $table;
					$query = 'DELETE FROM ' . $connection->quoteSchemaObject($table_name);
					try
					{
						$pdo->exec($query);
					}
					catch (\PDOException $e)
					{
						throw new OperationException('DELETE_ALL', $query, [], $table, $e->getMessage());
					}
				}
				$pdo->commit();
			}
			catch (\Throwable $e)
			{
				if ($pdo->inTransaction())
				{
					$pdo->rollBack();
				}
				throw $e;
			}

			if (!empty($dataset_tables))
			{
				$stmt = $pdo->query('SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND AUTO_INCREMENT > 1');
				if ($stmt !== false)
				{
					foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $dirty_table)
					{
						$dirty_table = (string) $dirty_table;
						if (isset($dataset_tables[$dirty_table]))
						{
							$pdo->exec('ALTER TABLE ' . $connection->quoteSchemaObject($dirty_table) . ' AUTO_INCREMENT = 1');
						}
					}
				}
			}

			$pdo->beginTransaction();
			try
			{
				$this->insert_rows($connection, $pdo, $dataSet, false);
				$pdo->commit();
			}
			catch (\Throwable $e)
			{
				if ($pdo->inTransaction())
				{
					$pdo->rollBack();
				}
				throw $e;
			}
		}
		finally
		{
			$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
		}
	}

	/**
	* Check whether the MySQL/MariaDB connection uses InnoDB by default.
	*/
	private function is_mysql_innodb(\PDO $pdo): bool
	{
		if (!isset($this->mysql_is_innodb[$pdo]))
		{
			$stmt = $pdo->query('SELECT @@default_storage_engine');
			$engine = $stmt !== false ? strtolower((string) $stmt->fetchColumn()) : '';
			$this->mysql_is_innodb[$pdo] = ($engine === 'innodb');
		}

		return $this->mysql_is_innodb[$pdo];
	}

	/**
	* Check whether IDENTITY_INSERT must be toggled for an MSSQL table insert.
	*
	* @param \PDO $pdo
	* @param string $table_name
	* @param array<int, string> $columns
	* @return bool
	*/
	private function should_toggle_mssql_identity(\PDO $pdo, string $table_name, array $columns): bool
	{
		if (!isset($this->mssql_identity_columns[$pdo]))
		{
			$identity_map = [];
			$sql = 'SELECT t.name AS table_name, c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id';
			$stmt = $pdo->query($sql);
			if ($stmt !== false)
			{
				while ($row = $stmt->fetch(\PDO::FETCH_ASSOC))
				{
					$name = strtolower((string) $row['table_name']);
					$identity_map[$name] = $row['identity_column'] !== null ? strtolower((string) $row['identity_column']) : null;
				}
			}
			$this->mssql_identity_columns[$pdo] = $identity_map;
		}

		$lookup_table = strtolower($table_name);
		$identity_map = $this->mssql_identity_columns[$pdo];

		if (!array_key_exists($lookup_table, $identity_map))
		{
			$sql = 'SELECT c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id
				WHERE LOWER(t.name) = ?';
			$stmt = $pdo->prepare($sql);
			$stmt->execute([$lookup_table]);
			$row = $stmt->fetch(\PDO::FETCH_ASSOC);
			if ($row !== false)
			{
				$identity_map[$lookup_table] = $row['identity_column'] !== null ? strtolower((string) $row['identity_column']) : null;
				$this->mssql_identity_columns[$pdo] = $identity_map;
			}
		}

		$identity_column = $identity_map[$lookup_table] ?? null;
		if ($identity_column === null)
		{
			return false;
		}

		foreach ($columns as $column)
		{
			if (strtolower($column) === $identity_column)
			{
				return true;
			}
		}

		return false;
	}

	/**
	* Insert all non-empty tables from the dataset using prepared statements.
	*/
	private function insert_rows(Connection $connection, \PDO $pdo, IDataSet $dataSet, bool $is_mssql): void
	{
		foreach ($dataSet->getIterator() as $table)
		{
			/** @var ITable $table */
			$row_count = $table->getRowCount();
			if ($row_count === 0)
			{
				continue;
			}

			$table_meta = $table->getTableMetaData();
			$table_name = $table_meta->getTableName();
			$columns = $table_meta->getColumns();
			$column_count = count($columns);

			if ($column_count === 0)
			{
				throw new OperationException('INSERT', '', [], $table, 'Rows requested for insert, but no columns provided!');
			}

			$quoted_columns = [];
			foreach ($columns as $column)
			{
				$quoted_columns[] = $connection->quoteSchemaObject($column);
			}

			$quoted_table = $connection->quoteSchemaObject($table_name);
			$placeholders = implode(', ', array_fill(0, $column_count, '?'));
			$query = 'INSERT INTO ' . $quoted_table
				. ' (' . implode(', ', $quoted_columns) . ') VALUES (' . $placeholders . ')';

			$toggle_identity = $is_mssql && $this->should_toggle_mssql_identity($pdo, $table_name, $columns);
			if ($toggle_identity)
			{
				$pdo->exec('SET IDENTITY_INSERT ' . $quoted_table . ' ON');
			}

			try
			{
				$statement = $pdo->prepare($query);

				for ($i = 0; $i < $row_count; $i++)
				{
					$args = [];
					foreach ($columns as $column_name)
					{
						$args[] = $table->getValue($i, $column_name);
					}

					try
					{
						$statement->execute($args);
					}
					catch (\Exception $e)
					{
						throw new OperationException('INSERT', $query, $args, $table, $e->getMessage());
					}
				}
			}
			finally
			{
				if ($toggle_identity)
				{
					$pdo->exec('SET IDENTITY_INSERT ' . $quoted_table . ' OFF');
				}
			}
		}
	}
}
