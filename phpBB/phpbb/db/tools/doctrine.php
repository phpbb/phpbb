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

namespace phpbb\db\tools;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\OraclePlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Schema\AbstractAsset;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaException;
use Doctrine\DBAL\Schema\Sequence;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use phpbb\db\doctrine\comparator;
use phpbb\db\doctrine\table_helper;

/**
 * BC layer for database tools.
 *
 * In general, it is recommended to use Doctrine directly instead of this class as this
 * implementation is only a BC layer.
 */
class doctrine implements tools_interface
{
	private const MYSQL_MAX_INDEX_LENGTH = 1000;
	private const MYSQL_UTF8_BYTES_PER_CHAR = 3;

	/**
	 * @var AbstractSchemaManager
	 */
	private $schema_manager;

	/**
	 * @var Connection
	 */
	private $connection;

	/**
	 * @var bool
	 */
	private $return_statements;

	/**
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Database tools constructors.
	 *
	 * @param Connection $connection
	 * @param bool       $return_statements
	 */
	public function __construct(Connection $connection, bool $return_statements = false)
	{
		$this->return_statements = $return_statements;
		$this->connection = $connection;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_connection(): Connection
	{
		return $this->connection;
	}

	/**
	 * @return AbstractSchemaManager
	 *
	 * @throws Exception
	 */
	protected function get_schema_manager(): AbstractSchemaManager
	{
		if ($this->schema_manager == null)
		{
			$this->schema_manager = $this->connection->createSchemaManager();
		}

		return $this->schema_manager;
	}

	/**
	 * @return Schema
	 *
	 * @throws Exception
	 */
	protected function get_schema(): Schema
	{
		return $this->get_schema_manager()->introspectSchema();
	}

	/**
	 * {@inheritDoc}
	 */
	public function set_table_prefix($table_prefix): void
	{
		$this->table_prefix = $table_prefix;
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_list_tables(): array
	{
		try
		{
			$tables = array_map('strtolower', $this->get_schema_manager()->listTableNames());
			return array_combine($tables, $tables);
		}
		catch (Exception $e)
		{
			return [];
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_table_exists(string $table_name): bool
	{
		try
		{
			return $this->get_schema_manager()->tablesExist([$table_name]);
		}
		catch (Exception $e)
		{
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_list_columns(string $table_name): array
	{
		try
		{
			return $this->get_asset_names($this->get_schema_manager()->listTableColumns($table_name));
		}
		catch (Exception $e)
		{
			return [];
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_column_exists(string $table_name, string $column_name): bool
	{
		try
		{
			return $this->asset_exists($column_name, $this->get_schema_manager()->listTableColumns($table_name));
		}
		catch (Exception $e)
		{
			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_list_index(string $table_name): array
	{
		return $this->get_asset_names($this->get_filtered_index_list($table_name, true));
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_index_exists(string $table_name, string $index_name): bool
	{
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));
		$index_name = !str_starts_with($index_name, $short_table_name) ? self::add_prefix($index_name, $short_table_name) : $index_name;

		return $this->asset_exists($index_name, $this->get_filtered_index_list($table_name, true));
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_unique_index_exists(string $table_name, string $index_name): bool
	{
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));
		$index_name = !str_starts_with($index_name, $short_table_name) ? self::add_prefix($index_name, $short_table_name) : $index_name;

		return $this->asset_exists($index_name, $this->get_filtered_index_list($table_name, false));
	}

	/**
	 * {@inheritDoc}
	 */
	public function perform_schema_changes(array $schema_changes)
	{
		if (empty($schema_changes))
		{
			return true;
		}

		return $this->alter_schema(
			function (Schema $schema) use ($schema_changes): void
			{
				$this->schema_perform_changes($schema, $schema_changes);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_create_table(string $table_name, array $table_data)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $table_data): void
			{
				$this->schema_create_table($schema, $table_name, $table_data, true);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_table_drop(string $table_name)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name): void
			{
				$this->schema_drop_table($schema, $table_name, true);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_column_add(string $table_name, string $column_name, array $column_data)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $column_name, $column_data): void
			{
				$this->schema_column_add($schema, $table_name, $column_name, $column_data);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_column_change(string $table_name, string $column_name, array $column_data)
	{
		$column_indexes = $this->get_filtered_index_list($table_name, true);

		$column_indexes = array_filter($column_indexes, function($index) use ($column_name) {
			$index_columns = array_map('strtolower', $index->getUnquotedColumns());
			return in_array($column_name, $index_columns, true);
		});

		if (count($column_indexes))
		{
			$ret = $this->alter_schema(
				function (Schema $schema) use ($table_name, $column_name, $column_data, $column_indexes): void
				{
					foreach ($column_indexes as $index)
					{
						$this->schema_index_drop($schema, $table_name, $index->getName());
					}
				}
			);

			if ($ret !== true)
			{
				return $ret;
			}
		}

		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $column_name, $column_data, $column_indexes): void
			{
				$this->schema_column_change($schema, $table_name, $column_name, $column_data);

				if (count($column_indexes))
				{
					foreach ($column_indexes as $index)
					{
						$this->schema_create_index($schema, $table_name, $index->getName(), $index->getColumns());
					}
				}
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_column_remove(string $table_name, string $column_name)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $column_name): void
			{
				$this->schema_column_remove($schema, $table_name, $column_name);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_create_index(string $table_name, string $index_name, $column)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $index_name, $column): void
			{
				$this->schema_create_index($schema, $table_name, $index_name, $column);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_rename_index(string $table_name, string $index_name_old, string $index_name_new)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $index_name_old, $index_name_new): void
			{
				$this->schema_rename_index($schema, $table_name, $index_name_old, $index_name_new);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_index_drop(string $table_name, string $index_name)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $index_name): void
			{
				$this->schema_index_drop($schema, $table_name, $index_name);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_create_unique_index(string $table_name, string $index_name, $column)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $index_name, $column): void
			{
				$this->schema_create_unique_index($schema, $table_name, $index_name, $column);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_create_primary_key(string $table_name, $column)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name, $column): void
			{
				$this->schema_create_primary_key($schema, $table_name, $column);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_drop_primary_key(string $table_name)
	{
		return $this->alter_schema(
			function (Schema $schema) use ($table_name): void
			{
				$this->schema_drop_primary_key($schema, $table_name);
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sql_truncate_table(string $table_name): void
	{
		try
		{
			$this->connection->executeQuery($this->connection->getDatabasePlatform()->getTruncateTableSQL($table_name));
		}
		catch (Exception $e)
		{
			return;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public static function add_prefix(string $name, string $prefix): string
	{
		return str_ends_with($prefix, '_') ? $prefix . $name : $prefix . '_' . $name;
	}

	/**
	 * {@inheritDoc}
	 */
	public static function remove_prefix(string $name, string $prefix = ''): string
	{
		$prefix = str_ends_with($prefix, '_') ? $prefix : $prefix . '_';
		return $prefix && str_starts_with($name, $prefix) ? substr($name, strlen($prefix)) : $name;
	}

	/**
	 * Returns an array of the table index names and relevant data in format
	 * [
	 *		[$index_name] = [
	 *			'columns'	=> (array) $index_columns,
	 *			'flags'		=> (array) $index_flags,
	 *			'options'	=> (array) $index_options,
	 *			'is_primary'=> (bool) $isPrimary,
	 *			'is_unique'	=> (bool) $isUnique,
	 *			'is_simple'	=> (bool) $isSimple,
	 *		]
	 *
	 * @param string $table_name
	 *
	 * @return array
	 */
	public function sql_get_table_index_data(string $table_name): array
	{
		$schema = $this->get_schema();
		$table = $schema->getTable($table_name);
		$indexes = [];
		foreach ($table->getIndexes() as $index)
		{
			$indexes[$index->getName()] = [
				'columns'	=> array_map('strtolower', $index->getUnquotedColumns()),
				'flags'		=> $index->getFlags(),
				'options'	=> $index->getOptions(),
				'is_primary'=> $index->isPrimary(),
				'is_unique'	=> $index->isUnique(),
				'is_simple'	=> $index->isSimpleIndex(),
			];
		}

		return $indexes;
	}

	/**
	 * Returns an array of indices for either unique and primary keys, or simple indices.
	 *
	 * @param string $table_name    The name of the table.
	 * @param bool   $is_non_unique Whether to return simple indices or primary and unique ones.
	 *
	 * @return Index[] The filtered index array.
	 */
	protected function get_filtered_index_list(string $table_name, bool $is_non_unique): array
	{
		try
		{
			$indices = $this->get_schema_manager()->listTableIndexes($table_name);
		}
		catch (Exception $e)
		{
			return [];
		}

		if ($is_non_unique)
		{
			return array_filter($indices, function (Index $index)
			{
				return $index->isSimpleIndex();
			});
		}

		return array_filter($indices, function (Index $index)
		{
			return !$index->isSimpleIndex();
		});
	}

	/**
	 * Returns an array of lowercase asset names.
	 *
	 * @param array $assets Array of assets.
	 *
	 * @return array An array of lowercase asset names.
	 */
	protected function get_asset_names(array $assets): array
	{
		return array_map(
			function (AbstractAsset $asset)
			{
				return strtolower($asset->getName());
			},
			$assets
		);
	}

	/**
	 * Returns whether an asset name exists in a list of assets (case insensitive).
	 *
	 * @param string $needle The asset name to search for.
	 * @param array  $assets The array of assets.
	 *
	 * @return bool Whether the asset name exists in a list of assets.
	 */
	protected function asset_exists(string $needle, array $assets): bool
	{
		return in_array(strtolower($needle), $this->get_asset_names($assets), true);
	}

	/**
	 * Alter the current database representation using a callback and execute the changes.
	 * Returns false in case of error.
	 *
	 * @param callable $callback Callback taking the schema as parameters and returning it altered (or null in case of error)
	 *
	 * @return bool|string[]
	 */
	protected function alter_schema(callable $callback)
	{
		$current_schema = $this->get_schema();
		$new_schema = clone $current_schema;
		call_user_func($callback, $new_schema);

		$platform = $this->connection->getDatabasePlatform();
		$comparator = new comparator($platform);
		$schemaDiff = $comparator->compareSchemas($current_schema, $new_schema);
		$queries = $platform->getAlterSchemaSQL($schemaDiff);

		if ($this->return_statements)
		{
			return $queries;
		}

		foreach ($queries as $query)
		{
			// executeQuery() must be used here because $query might return a result set, for instance REPAIR does
			$this->connection->executeQuery($query);
		}
		return true;
	}

	/**
	 * Alter table.
	 *
	 * @param string   $table_name Table name.
	 * @param callable $callback   Callback function to modify the table.
	 *
	 * @throws SchemaException
	 */
	protected function alter_table(Schema $schema, string $table_name, callable $callback): void
	{
		$table = $schema->getTable($table_name);
		call_user_func($callback, $table);
	}

	/**
	 * Perform schema changes
	 *
	 * @param Schema $schema
	 * @param array $schema_changes
	 */
	protected function schema_perform_changes(Schema $schema, array $schema_changes): void
	{
		$mapping = [
			'drop_tables' => [
				'method' => 'schema_drop_table',
				'use_key' => false,
			],
			'add_tables' => [
				'method' => 'schema_create_table',
				'use_key' => true,
			],
			'change_columns' => [
				'method' => 'schema_column_change_add',
				'use_key' => true,
				'per_table' => true,
			],
			'add_columns' => [
				'method' => 'schema_column_add',
				'use_key' => true,
				'per_table' => true,
			],
			'drop_columns' => [
				'method' => 'schema_column_remove',
				'use_key' => false,
				'per_table' => true,
			],
			'drop_keys' => [
				'method' => 'schema_index_drop',
				'use_key' => false,
				'per_table' => true,
			],
			'drop_primary_keys' => [
				'method' => 'schema_drop_primary_key',
				'use_key' => false,
				'per_table' => true,
			],
			'add_primary_keys' => [
				'method' => 'schema_create_primary_key',
				'use_key' => false,
				'per_table' => true,
			],
			'add_unique_index' => [
				'method' => 'schema_create_unique_index',
				'use_key' => true,
				'per_table' => true,
			],
			'add_index' => [
				'method' => 'schema_create_index',
				'use_key' => true,
				'per_table' => true,
			],
			'rename_index' => [
				'method' => 'schema_rename_index',
				'use_key' => true,
				'per_table' => true,
			],
		];

		foreach ($mapping as $action => $params)
		{
			if (array_key_exists($action, $schema_changes))
			{
				foreach ($schema_changes[$action] as $table_name => $table_data)
				{
					if (array_key_exists('per_table', $params) && $params['per_table'])
					{
						foreach ($table_data as $key => $data)
						{
							if ($params['use_key'] == false)
							{
								$this->{$params['method']}($schema, $table_name, $data, true);
							}
							else
							{
								$this->{$params['method']}($schema, $table_name, $key, $data, true);
							}
						}
					}
					else
					{
						if ($params['use_key'] == false)
						{
							$this->{$params['method']}($schema, $table_data, true);
						}
						else
						{
							$this->{$params['method']}($schema, $table_name, $table_data, true);
						}
					}
				}
			}
		}
	}

	/**
	 * Update the schema representation with a new table.
	 * Returns null in case of errors
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param array  $table_data
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_create_table(Schema $schema, string $table_name, array $table_data, bool $safe_check = false): void
	{
		if ($safe_check && $this->sql_table_exists($table_name))
		{
			return;
		}

		$table = $schema->createTable($table_name);
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));
		$dbms_name = $this->get_dbms_name();

		foreach ($table_data['COLUMNS'] as $column_name => $column_data)
		{
			list($type, $options) = table_helper::convert_column_data(
				$column_data,
				$dbms_name
			);
			$table->addColumn($column_name, $type, $options);
		}

		if (array_key_exists('PRIMARY_KEY', $table_data))
		{
			$table_data['PRIMARY_KEY'] = (!is_array($table_data['PRIMARY_KEY']))
				? [$table_data['PRIMARY_KEY']]
				: $table_data['PRIMARY_KEY'];

			$table->setPrimaryKey($table_data['PRIMARY_KEY']);
		}

		if (array_key_exists('KEYS', $table_data))
		{
			foreach ($table_data['KEYS'] as $key_name => $key_data)
			{
				$columns = (is_array($key_data[1])) ? $key_data[1] : [$key_data[1]];
				$key_name = !str_starts_with($key_name, $short_table_name) ? self::add_prefix($key_name, $short_table_name) : $key_name;

				$options = [];
				$this->schema_get_index_key_data($columns, $options, $table, $dbms_name);

				if ($key_data[0] === 'UNIQUE')
				{
					$table->addUniqueIndex($columns, $key_name, $options);
				}
				else
				{
					$table->addIndex($columns, $key_name, [], $options);
				}
			}
		}

		switch ($dbms_name)
		{
			case 'mysql':
				$table->addOption('charset', 'utf8');
				$table->addOption('collation', 'utf8_bin');
			break;
		}
	}

	/**
	 * Removes a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_drop_table(Schema $schema, string $table_name, bool $safe_check = false): void
	{
		if ($safe_check && !$schema->hasTable($table_name))
		{
			return;
		}

		$schema->dropTable($table_name);
	}

	/**
	 * Adds column to a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $column_name
	 * @param array  $column_data
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_column_add(Schema $schema, string $table_name, string $column_name, array $column_data, bool $safe_check = false): void
	{
		$this->alter_table(
			$schema,
			$table_name,
			function (Table $table) use ($column_name, $column_data, $safe_check)
			{
				if ($safe_check && $table->hasColumn($column_name))
				{
					return false;
				}

				$dbms_name = $this->get_dbms_name();

				list($type, $options) = table_helper::convert_column_data($column_data, $dbms_name);
				$table->addColumn($column_name, $type, $options);
				return $table;
			}
		);
	}

	/**
	 * Alters column properties
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $column_name
	 * @param array  $column_data
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_column_change(Schema $schema, string $table_name, string $column_name, array $column_data, bool $safe_check = false): void
	{
		$this->alter_table(
			$schema,
			$table_name,
			function (Table $table) use ($column_name, $column_data, $safe_check): void
			{
				if ($safe_check && !$table->hasColumn($column_name))
				{
					return;
				}

				$dbms_name = $this->get_dbms_name();

				list($type, $options) = table_helper::convert_column_data($column_data, $dbms_name);
				$options['type'] = Type::getType($type);

				// modifyColumn() only changes the options it is given, so clear the
				// old default if the new column definition has none (e.g. MySQL TEXT)
				$options += ['default' => null];

				$table->modifyColumn($column_name, $options);
			}
		);
	}

	/**
	 * Alters column properties or adds a column
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $column_name
	 * @param array  $column_data
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_column_change_add(Schema $schema, string $table_name, string $column_name, array $column_data, bool $safe_check = false): void
	{
		$table = $schema->getTable($table_name);
		if ($table->hasColumn($column_name))
		{
			$this->schema_column_change($schema, $table_name, $column_name, $column_data, $safe_check);
		}
		else
		{
			$this->schema_column_add($schema, $table_name, $column_name, $column_data, $safe_check);
		}
	}

	/**
	 * Removes a column in a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $column_name
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_column_remove(Schema $schema, string $table_name, string $column_name, bool $safe_check = false): void
	{
		$this->alter_table(
			$schema,
			$table_name,
			function (Table $table) use ($schema, $table_name, $column_name, $safe_check): void
			{
				if ($safe_check && !$table->hasColumn($column_name))
				{
					return;
				}

				/*
				 * As our sequences does not have the same name as these generated
				 * by default by doctrine or the DBMS, we have to manage them ourselves.
				 */
				if ($table->getColumn($column_name)->getAutoincrement())
				{
					foreach ($schema->getSequences() as $sequence)
					{
						if ($this->isSequenceAutoIncrementsFor($sequence, $table))
						{
							$schema->dropSequence($sequence->getName());
						}
					}
				}

				// Re-create / delete the indices using this column
				foreach ($table->getIndexes() as $index)
				{
					$index_columns = array_map('strtolower', $index->getUnquotedColumns());
					$key = array_search($column_name, $index_columns, true);
					if ($key !== false)
					{
						unset($index_columns[$key]);
						$this->recreate_index($table, $index, $index_columns);
					}
				}

				$table->dropColumn($column_name);
			}
		);
	}

	/**
	 * Creates non-unique index for a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $index_name
	 * @param string|array $column
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_create_index(Schema $schema, string $table_name, string $index_name, $column, bool $safe_check = false): void
	{
		$columns = (is_array($column)) ? $column : [$column];
		$table = $schema->getTable($table_name);
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));
		$index_name = !str_starts_with($index_name, $short_table_name) ? self::add_prefix($index_name, $short_table_name) : $index_name;

		if ($safe_check && $table->hasIndex($index_name))
		{
			return;
		}

		$options = [];
		$this->schema_get_index_key_data($columns, $options, $table, $this->get_dbms_name());

		$table->addIndex($columns, $index_name, [], $options);
	}

	/**
	 * Renames table index
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $index_name_old
	 * @param string $index_name_new
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_rename_index(Schema $schema, string $table_name, string $index_name_old, string $index_name_new, bool $safe_check = false): void
	{
		$table = $schema->getTable($table_name);
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));

		if (!$table->hasIndex($index_name_old))
		{
			$index_name_old = !str_starts_with($index_name_old, $short_table_name) ? self::add_prefix($index_name_old, $short_table_name) : self::remove_prefix($index_name_old, $short_table_name);
		}
		$index_name_new = !str_starts_with($index_name_new, $short_table_name) ? self::add_prefix($index_name_new, $short_table_name) : $index_name_new;

		if ($safe_check && !$table->hasIndex($index_name_old))
		{
			return;
		}

		$table->renameIndex($index_name_old, $index_name_new);
	}

	/**
	 * Creates unique (non-primary) index for a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $index_name
	 * @param string|array $column
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_create_unique_index(Schema $schema, string $table_name, string $index_name, $column, bool $safe_check = false): void
	{
		$columns = (is_array($column)) ? $column : [$column];
		$table = $schema->getTable($table_name);
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));
		$index_name = !str_starts_with($index_name, $short_table_name) ? self::add_prefix($index_name, $short_table_name) : $index_name;

		if ($safe_check && $table->hasIndex($index_name))
		{
			return;
		}

		$options = [];
		$this->schema_get_index_key_data($columns, $options, $table, $this->get_dbms_name());

		$table->addUniqueIndex($columns, $index_name, $options);
	}

	/**
	 * Removes table index
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param string $index_name
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_index_drop(Schema $schema, string $table_name, string $index_name, bool $safe_check = false): void
	{
		$table = $schema->getTable($table_name);
		$short_table_name = table_helper::generate_shortname(self::remove_prefix($table_name, $this->table_prefix));

		if (!$table->hasIndex($index_name))
		{
			$index_name = !str_starts_with($index_name, $short_table_name) ? self::add_prefix($index_name, $short_table_name) : self::remove_prefix($index_name, $short_table_name);
		}

		if ($safe_check && !$table->hasIndex($index_name))
		{
			return;
		}

		$table->dropIndex($index_name);
	}

	/**
	 * Drops primary key from a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_drop_primary_key(Schema $schema, string $table_name, bool $safe_check = false): void
	{
		$table = $schema->getTable($table_name);

		if ($safe_check && !$table->getPrimaryKey())
		{
			return;
		}

		$table->dropPrimaryKey();
	}

	/**
	 * Creates primary key for a table
	 *
	 * @param Schema $schema
	 * @param string $table_name
	 * @param array|string $column_name
	 * @param bool   $safe_check
	 *
	 * @throws SchemaException
	 */
	protected function schema_create_primary_key(Schema $schema, string $table_name, array|string $column_name, bool $safe_check = false): void
	{
		$columns = (is_array($column_name)) ? $column_name : [$column_name];
		$table = $schema->getTable($table_name);
		$table->dropPrimaryKey();
		$table->setPrimaryKey($columns);
	}

	/**
	 * Checks if index data contains key length
	 * and put it into $options['lengths'] array.
	 * Handles key length in formats of 'keyname:123' or 'keyname(123)'
	 *
	 * @param array  $columns
	 * @param array  $options
	 */
	protected function schema_get_index_key_data(
		array &$columns,
		array &$options,
		Table|null $table = null,
		string|null $dbms_name = null
	): void
	{
		if (!empty($columns))
		{
			$columns_with_explicit_lengths = [];
			$columns = array_map(function (string $column) use (&$options, &$columns_with_explicit_lengths)
			{
				if (preg_match('/^([a-zA-Z0-9_]+)(?:(?:\:|\()([0-9]{1,3})\)?)?$/', $column, $parts))
				{
					$options['lengths'][] = $parts[2] ?? null;
					$columns_with_explicit_lengths[] = isset($parts[2]);
					return $parts[1];
				}

				$columns_with_explicit_lengths[] = false;
				return $column;
			}, $columns);

			if ($dbms_name === 'mysql' && $table !== null)
			{
				$this->schema_add_mysql_index_lengths($table, $columns, $options, $columns_with_explicit_lengths);
			}
		}
	}

	/**
	 * Adds prefix lengths to MySQL string indexes that exceed MyISAM's key limit.
	 *
	 * @param Table $table
	 * @param array $columns
	 * @param array $options
	 * @param array $columns_with_explicit_lengths
	 */
	private function schema_add_mysql_index_lengths(
		Table $table,
		array $columns,
		array &$options,
		array $columns_with_explicit_lengths
	): void
	{
		$indexed_string_columns = [];
		$index_length = 0;

		foreach ($columns as $column_index => $column_name)
		{
			if (!$table->hasColumn($column_name))
			{
				continue;
			}

			$column = $table->getColumn($column_name);
			if (!$this->is_mysql_indexed_string_column($column))
			{
				continue;
			}

			$length = $options['lengths'][$column_index] ?? null;
			$length = ($length !== null) ? (int) $length : $this->get_mysql_indexed_string_column_length($column);
			$index_length += $length * self::MYSQL_UTF8_BYTES_PER_CHAR;

			if (empty($columns_with_explicit_lengths[$column_index]))
			{
				$indexed_string_columns[$column_index] = $column;
			}
		}

		if ($index_length <= self::MYSQL_MAX_INDEX_LENGTH || empty($indexed_string_columns))
		{
			return;
		}

		$explicit_index_length = $index_length;
		foreach ($indexed_string_columns as $column_index => $column)
		{
			$explicit_index_length -= $this->get_mysql_indexed_string_column_length($column)
				* self::MYSQL_UTF8_BYTES_PER_CHAR;
		}

		$available_length = (int) floor(
			max(0, self::MYSQL_MAX_INDEX_LENGTH - $explicit_index_length) / self::MYSQL_UTF8_BYTES_PER_CHAR
		);
		$length_per_column = (int) floor($available_length / count($indexed_string_columns));

		if ($length_per_column < 1)
		{
			return;
		}

		foreach ($indexed_string_columns as $column_index => $column)
		{
			$options['lengths'][$column_index] = min(
				$this->get_mysql_indexed_string_column_length($column),
				$length_per_column
			);
		}
	}

	private function is_mysql_indexed_string_column(Column $column): bool
	{
		return in_array(Type::lookupName($column->getType()), ['ascii_string', 'string', 'string_ci', 'text'], true);
	}

	private function get_mysql_indexed_string_column_length(Column $column): int
	{
		return $column->getLength() ?? 255;
	}

	/**
	 * Recreate an index of a table
	 *
	 * @param Table $table
	 * @param Index $index
	 * @param array $new_columns Columns to use in the new (recreated) index
	 *
	 * @throws SchemaException
	 */
	protected function recreate_index(Table $table, Index $index, array $new_columns): void
	{
		if ($index->isPrimary())
		{
			$table->dropPrimaryKey();
		}
		else
		{
			$table->dropIndex($index->getName());
		}

		if (count($new_columns) > 0)
		{
			if ($index->isPrimary())
			{
				$table->setPrimaryKey(
					$new_columns,
					$index->getName(),
				);
			}
			else if ($index->isUnique())
			{
				$table->addUniqueIndex(
					$new_columns,
					$index->getName(),
					$index->getOptions(),
				);
			}
			else
			{
				$table->addIndex(
					$new_columns,
					$index->getName(),
					$index->getFlags(),
					$index->getOptions(),
				);
			}
		}
	}

	/**
	 * @param Sequence $sequence
	 * @param Table    $table
	 *
	 * @return bool
	 * @throws SchemaException
	 *
	 * @see Sequence
	 */
	private function isSequenceAutoIncrementsFor(Sequence $sequence, Table $table): bool
	{
		$primaryKey = $table->getPrimaryKey();

		if ($primaryKey === null)
		{
			return false;
		}

		$pkColumns = $primaryKey->getColumns();

		if (count($pkColumns) !== 1)
		{
			return false;
		}

		$column = $table->getColumn($pkColumns[0]);

		if (! $column->getAutoincrement())
		{
			return false;
		}

		$sequenceName      = $sequence->getShortestName($table->getNamespaceName());
		$tableName         = $table->getShortestName($table->getNamespaceName());
		$tableSequenceName = sprintf('%s_seq', $tableName);

		return $tableSequenceName === $sequenceName;
	}

	/**
	 * @return string phpBB DBMS layer name.
	 */
	private function get_dbms_name(): string
	{
		$platform = $this->connection->getDatabasePlatform();

		if ($platform instanceof AbstractMySQLPlatform)
		{
			return 'mysql';
		}

		if ($platform instanceof OraclePlatform)
		{
			return 'oracle';
		}

		if ($platform instanceof PostgreSQLPlatform)
		{
			return 'postgresql';
		}

		if ($platform instanceof SQLServerPlatform)
		{
			return 'mssql';
		}

		if ($platform instanceof SQLitePlatform)
		{
			return 'sqlite';
		}

		throw new \InvalidArgumentException(
			sprintf('Unsupported Doctrine DBAL platform "%s".', $platform::class)
		);
	}
}
