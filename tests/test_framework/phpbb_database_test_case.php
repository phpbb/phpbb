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

use PHPUnit\DbUnit\TestCase;
use Symfony\Component\Yaml\Yaml;

abstract class phpbb_database_test_case extends TestCase
{
	private static $already_connected;

	/** @var phpbb_database_test_connection_manager|null */
	private static $connection_manager;

	/** @var array<string, list<string>>|null Cached MSSQL identity columns indexed by table name */
	private static $mssql_identity_columns;

	/** @var string|null Cached core migration schema file path */
	private static $core_schema_file;

	/** @var PHPUnit\DbUnit\Operation\Operation|null */
	private static $setup_operation;

	/** @var PHPUnit\DbUnit\Database\DefaultConnection|null */
	private static $dbunit_connection;

	/** @var array<string, PHPUnit\DbUnit\DataSet\DefaultDataSet|PHPUnit\DbUnit\DataSet\XmlDataSet> */
	private static $xml_data_sets = [];

	/** @var \phpbb\db\driver\driver_interface|null */
	private static $shared_db;

	/** @var \Doctrine\DBAL\Connection|null */
	private static $shared_doctrine_db;

	private $db_connections = [];

	private $shared_db_in_use = false;

	private $shared_doctrine_db_in_use = false;

	protected $test_case_helpers;

	protected $fixture_xml_data;

	protected static $schema_file;

	protected static $phpbb_schema_copy;

	protected static $install_schema_file;

	/**
	 * @var \Doctrine\DBAL\Connection[]
	 */
	private $db_connections_doctrine = [];

	/**
	* @return array List of extensions that should be set up
	*/
	protected static function setup_extensions()
	{
		return array();
	}

	public static function setUpBeforeClass(): void
	{
		global $phpbb_root_path, $phpEx;

		$setup_extensions = static::setup_extensions();
		self::$install_schema_file = __DIR__ . '/../../phpBB/install/schemas/schema.json';

		if (empty($setup_extensions) && self::$core_schema_file !== null && file_exists(self::$core_schema_file))
		{
			self::$schema_file = self::$core_schema_file;
		}
		else
		{
			$finder = new \phpbb\finder\finder(null, false, $phpbb_root_path, $phpEx);
			$finder->core_path('phpbb/db/migration/data/')
				->suffix('.' . $phpEx);
			if (!empty($setup_extensions))
			{
				$finder->set_extensions($setup_extensions)
					->extension_directory('/migrations');
			}
			$files = $finder->find();

			self::$schema_file = __DIR__ . '/../tmp/' . self::get_schema_hash($files) . '.json';

			if (!file_exists(self::$schema_file))
			{
				$classes = $finder->get_classes_from_files($files);
				file_put_contents(self::$schema_file, json_encode(self::generate_schema($classes)));
			}

			if (empty($setup_extensions))
			{
				self::$core_schema_file = self::$schema_file;
			}
		}

		copy(self::$schema_file, self::$install_schema_file);

		parent::setUpBeforeClass();
	}

	/**
	 * Generate the database schema defined by the given migrations
	 *
	 * @param array $classes Migration class names
	 * @return array Database schema
	 */
	public static function generate_schema(array $classes): array
	{
		global $phpbb_root_path, $phpEx, $table_prefix;

		// Some migrations inspect the existing tables, so generate against an
		// empty database to not be affected by leftovers in the test database.
		// The driver is only needed to create the connection object, it never
		// connects and therefore does not require the SQLite extension.
		$configuration = new \Doctrine\DBAL\Configuration();
		$configuration->setSchemaManagerFactory(new phpbb_mock_doctrine_empty_schema_manager_factory());
		$doctrine = new \Doctrine\DBAL\Connection([], new \Doctrine\DBAL\Driver\SQLite3\Driver(), $configuration);
		$factory = new \phpbb\db\tools\factory();
		$db_tools = $factory->get($doctrine, true);
		$db_tools->set_table_prefix($table_prefix);

		$schema_generator = new \phpbb\db\migration\schema_generator($classes, new \phpbb\config\config([]), new \phpbb\db\driver\sqlite3(), $db_tools, $phpbb_root_path, $phpEx, $table_prefix, self::get_core_tables());

		return $schema_generator->get_schema();
	}

	/**
	 * Get hash of everything the generated schema depends on, so that the cached
	 * schema file is regenerated whenever any of it changes
	 *
	 * @param array $files Migration files as returned by the finder
	 * @return string SHA1 hash
	 */
	protected static function get_schema_hash(array $files): string
	{
		global $phpbb_root_path, $table_prefix;

		$files = array_keys($files);
		$paths = glob($phpbb_root_path . 'phpbb/db/migration/*.php');
		$paths[] = $phpbb_root_path . 'config/default/container/tables.yml';
		foreach ($files as $file)
		{
			$paths[] = $phpbb_root_path . $file;
		}

		return sha1(serialize([$table_prefix, $files, array_map('sha1_file', $paths)]));
	}

	public static function tearDownAfterClass(): void
	{
		if (file_exists(self::$install_schema_file))
		{
			unlink(self::$install_schema_file);
		}

		parent::tearDownAfterClass();
	}

	protected function tearDown(): void
	{
		if ($this->getTearDownOperation() instanceof \PHPUnit\DbUnit\Operation\None)
		{
			\PHPUnit\Framework\TestCase::tearDown();
			$this->databaseTester = null;
		}
		else
		{
			parent::tearDown();
		}

		$this->fixture_xml_data = null;
		$this->shared_db_in_use = false;
		$this->shared_doctrine_db_in_use = false;

		if (self::$shared_db !== null)
		{
			if (!self::$shared_db->get_db_connect_id() || self::$shared_db->transaction || self::$shared_db->transactions > 0 || self::$shared_db->sql_error_triggered)
			{
				if (self::$shared_db->transaction || self::$shared_db->transactions > 0)
				{
					@self::$shared_db->sql_transaction('rollback');
				}
				@self::$shared_db->sql_close();
				self::$shared_db = null;
			}
			else
			{
				self::$shared_db->sql_return_on_error(false);
				self::$shared_db->num_queries = [
					'cached'	=> 0,
					'normal'	=> 0,
					'total'		=> 0,
				];
				self::$shared_db->sql_time = 0;
				self::$shared_db->open_queries = [];
			}
		}

		if (self::$shared_doctrine_db !== null && self::$shared_doctrine_db->isTransactionActive())
		{
			try
			{
				self::$shared_doctrine_db->rollBack();
			}
			catch (\Throwable $e)
			{
			}
			self::$shared_doctrine_db->close();
			self::$shared_doctrine_db = null;
		}

		// Close any extra database connections opened during this test
		if (!empty($this->db_connections))
		{
			foreach ($this->db_connections as $db)
			{
				$db->sql_close();
			}
			$this->db_connections = [];
		}

		if (!empty($this->db_connections_doctrine))
		{
			foreach ($this->db_connections_doctrine as $db)
			{
				$db->close();
			}
			$this->db_connections_doctrine = [];
		}
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->setBackupStaticPropertiesExcludeList([
			'SebastianBergmann\CodeCoverage\CodeCoverage' => ['instance'],
			'SebastianBergmann\CodeCoverage\Filter' => ['instance'],
			'SebastianBergmann\CodeCoverage\Util' => ['ignoredLines', 'templateMethods'],
			'SebastianBergmann\Timer\Timer' => ['startTimes'],
			'PHP_Token_Stream' => ['customTokens'],
			'PHP_Token_Stream_CachingFactory' => ['cache'],

			'phpbb_database_test_case' => [
				'already_connected',
				'connection_manager',
				'mssql_identity_columns',
				'core_schema_file',
				'setup_operation',
				'dbunit_connection',
				'xml_data_sets',
				'shared_db',
				'shared_doctrine_db',
			],
		]);

		// Resynchronise tables if a fixture was loaded
		if (isset($this->fixture_xml_data))
		{
			$this->get_connection_manager(true)->post_setup_synchronisation($this->fixture_xml_data);
		}
	}

	/**
	* Performs synchronisations for a given table/column set on the database
	*
	* @param	array	$table_column_map		Information about the tables/columns to synchronise
	*
	* @return null
	*/
	protected function database_synchronisation($table_column_map)
	{
		$this->get_connection_manager(true)->database_synchronisation($table_column_map);
	}

	/**
	 * Create xml data set for insertion into database
	 *
	 * @param string $path Path to fixture XML
	 * @return PHPUnit\DbUnit\DataSet\DefaultDataSet|PHPUnit\DbUnit\DataSet\XmlDataSet
	 */
	public function createXMLDataSet($path)
	{
		$dbms = $this->get_database_config()['dbms'];
		$cache_key = $dbms . ':' . $path;

		if (isset(self::$xml_data_sets[$cache_key]))
		{
			$this->fixture_xml_data = self::$xml_data_sets[$cache_key];
			return $this->fixture_xml_data;
		}

		$this->fixture_xml_data = parent::createXMLDataSet($path);

		// Extend XML data set on MSSQL
		if (strpos($dbms, 'mssql') !== false)
		{
			$pdo = $this->get_connection_manager(true)->get_pdo();

			$newXmlData = new PHPUnit\DbUnit\DataSet\DefaultDataSet([]);
			foreach ($this->fixture_xml_data as $key => $value)
			{
				/** @var PHPUnit\DbUnit\DataSet\DefaultTableMetaData $tableMetaData */
				$tableMetaData = $value->getTableMetaData();
				$columns = $tableMetaData->getColumns();
				$primaryKeys = $tableMetaData->getPrimaryKeys();

				$identity_columns = $this->get_mssql_identity_columns($pdo, $key);
				$has_default_identity = false;
				$add_primary_keys = false;

				// Iterate over identity columns to check for missing primary
				// keys in data set and special identity column 'mssqlindex'
				// that might have been added when no default identity column
				// exists in the current table.
				foreach ($identity_columns as $identity_column)
				{
					if (in_array($identity_column, $columns) && !in_array($identity_column, $primaryKeys))
					{
						$primaryKeys[] = $identity_column;
						$add_primary_keys = true;
					}

					if ($identity_column === 'mssqlindex')
					{
						$has_default_identity = true;
						break;
					}
				}

				if ($has_default_identity || $add_primary_keys)
				{
					// Add default identity column to columns list
					if ($has_default_identity)
					{
						$columns[] = 'mssqlindex';
					}

					$newMetaData = new PHPUnit\DbUnit\DataSet\DefaultTableMetaData($key, $columns, $primaryKeys);
					$newTable = new PHPUnit\DbUnit\DataSet\DefaultTable($newMetaData);
					for ($i = 0; $i < $value->getRowCount(); $i++)
					{
						$dataRow = $value->getRow($i);
						if ($has_default_identity)
						{
							$dataRow['mssqlindex'] = $i + 1;
						}
						$newTable->addRow($dataRow);
					}
					$newXmlData->addTable($newTable);
				}
				else
				{
					$newXmlData->addTable($value);
				}
			}

			$this->fixture_xml_data = $newXmlData;
		}

		self::$xml_data_sets[$cache_key] = $this->fixture_xml_data;

		return $this->fixture_xml_data;
	}

	public function get_test_case_helpers()
	{
		if (!$this->test_case_helpers)
		{
			$this->test_case_helpers = new phpbb_test_case_helpers($this);
		}

		return $this->test_case_helpers;
	}

	public function get_database_config()
	{
		$config = phpbb_test_case_helpers::get_test_config();

		if (!isset($config['dbms']))
		{
			$this->markTestSkipped('Missing test_config.php: See first error.');
		}

		return $config;
	}

	protected function get_mssql_identity_columns(\PDO $pdo, string $table): array
	{
		if (self::$mssql_identity_columns === null)
		{
			self::$mssql_identity_columns = [];
			$sql = 'SELECT t.name AS table_name, c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id';
			$stmt = $pdo->query($sql);
			while ($row = $stmt->fetch(PDO::FETCH_ASSOC))
			{
				$table_name = $row['table_name'];
				self::$mssql_identity_columns[$table_name] = self::$mssql_identity_columns[$table_name] ?? [];
				if ($row['identity_column'] !== null)
				{
					self::$mssql_identity_columns[$table_name][] = $row['identity_column'];
				}
			}
		}

		if (!array_key_exists($table, self::$mssql_identity_columns))
		{
			$sql = 'SELECT c.name AS identity_column
				FROM sys.tables t
				LEFT JOIN sys.identity_columns c ON c.object_id = t.object_id
				WHERE t.name = ?';
			$stmt = $pdo->prepare($sql);
			$stmt->execute([$table]);
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
			if (!empty($rows))
			{
				self::$mssql_identity_columns[$table] = array_values(array_filter(
					array_column($rows, 'identity_column'),
					static function ($column)
					{
						return $column !== null;
					}
				));
			}
		}

		return self::$mssql_identity_columns[$table] ?? [];
	}

	protected function get_connection_manager(bool $connect = false): phpbb_database_test_connection_manager
	{
		if (self::$connection_manager === null)
		{
			self::$connection_manager = $this->create_connection_manager($this->get_database_config());
		}

		if ($connect && self::$connection_manager->get_pdo() === null)
		{
			self::$connection_manager->connect();
		}

		return self::$connection_manager;
	}

	protected function getSetUpOperation()
	{
		if (self::$setup_operation === null)
		{
			self::$setup_operation = new phpbb_dbunit_clean_insert_operation();
		}

		return self::$setup_operation;
	}

	public function getConnection()
	{
		$manager = $this->get_connection_manager();

		if (!self::$already_connected)
		{
			if (self::$shared_db !== null)
			{
				@self::$shared_db->sql_close();
				self::$shared_db = null;
			}
			if (self::$shared_doctrine_db !== null)
			{
				self::$shared_doctrine_db->close();
				self::$shared_doctrine_db = null;
			}
			self::$dbunit_connection = null;

			$manager->recreate_db();
			$manager->connect();
			$db = $this->new_dbal();
			$doctrine = $this->new_doctrine_dbal();
			$manager->load_schema($db, $doctrine);
			$this->shared_db_in_use = false;
			$this->shared_doctrine_db_in_use = false;
			self::$already_connected = true;
			self::$mssql_identity_columns = null;
		}
		else if ($manager->get_pdo() === null)
		{
			$manager->connect();
			self::$dbunit_connection = null;
		}

		if (self::$dbunit_connection === null || self::$dbunit_connection->getConnection() !== $manager->get_pdo())
		{
			self::$dbunit_connection = $this->createDefaultDBConnection($manager->get_pdo());
		}

		return self::$dbunit_connection;
	}

	public function new_dbal() : \phpbb\db\driver\driver_interface
	{
		$config = $this->get_database_config();

		if (strpos($config['dbms'], 'sqlite3') === false && !$this->shared_db_in_use)
		{
			if (self::$shared_db === null || !self::$shared_db->get_db_connect_id())
			{
				/** @var \phpbb\db\driver\driver_interface $shared_db */
				$shared_db = new $config['dbms']();
				$shared_db->sql_connect($config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
				self::$shared_db = $shared_db;
			}

			$this->shared_db_in_use = true;
			return self::$shared_db;
		}

		/** @var \phpbb\db\driver\driver_interface $db */
		$db = new $config['dbms']();
		$db->sql_connect($config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);

		$this->db_connections[] = $db;

		return $db;
	}

	public function new_doctrine_dbal(): \Doctrine\DBAL\Connection
	{
		$config = $this->get_database_config();

		if (strpos($config['dbms'], 'sqlite3') === false && !$this->shared_doctrine_db_in_use)
		{
			if (self::$shared_doctrine_db === null)
			{
				self::$shared_doctrine_db = \phpbb\db\doctrine\connection_factory::get_connection_from_params($config['dbms'], $config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
			}

			$this->shared_doctrine_db_in_use = true;
			return self::$shared_doctrine_db;
		}

		$db = \phpbb\db\doctrine\connection_factory::get_connection_from_params($config['dbms'], $config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);
		$this->db_connections_doctrine[] = $db;

		return $db;
	}

	public function assertSqlResultEquals($expected, $sql, $message = '')
	{
		$db = $this->new_dbal();

		$result = $db->sql_query($sql);
		$rows = $db->sql_fetchrowset($result);
		$db->sql_freeresult($result);

		$this->assertEquals($expected, $rows, $message);
	}

	public function create_mock_builder(string $class_name)
	{
		return $this->getMockBuilder($class_name);
	}

	public function setExpectedTriggerError($errno, $message = '')
	{
		$this->get_test_case_helpers()->setExpectedTriggerError($errno, $message);
		$this->expectException(Exception::class);
		$this->expectExceptionCode($errno);
		if ($message)
		{
			$this->expectExceptionMessage((string) $message);
		}
	}

	protected function create_connection_manager($config)
	{
		return new phpbb_database_test_connection_manager($config);
	}

	/** array_diff() does not corretly compare multidimensionsl arrays
	 *  This solution used for that https://www.codeproject.com/Questions/780780/PHP-Finding-differences-in-two-multidimensional-ar
	 */
	function array_diff_assoc_recursive($array1, $array2)
	{
		$difference = array();
		foreach ($array1 as $key => $value)
		{
			if (is_array($value))
			{
				if (!isset($array2[$key]))
				{
					$difference[$key] = $value;
				}
				else if (!is_array($array2[$key]))
				{
					$difference[$key] = $value;
				}
				else
				{
					$new_diff = $this->array_diff_assoc_recursive($value, $array2[$key]);
					if (!empty($new_diff))
					{
						$difference[$key] = $new_diff;
					}
				}
			}
			else if (!isset($array2[$key]) || $array2[$key] != $value)
			{
				$difference[$key] = $value;
			}
		}
		return $difference;
	}

	public function assert_array_content_equals($one, $two)
	{
		// one-way comparison is not enough!
		if (count($this->array_diff_assoc_recursive($one, $two)) || count($this->array_diff_assoc_recursive($two, $one)))
		{
			// get a nice error message
			$this->assertEquals($one, $two);
		}
		else
		{
			// increase assertion count
			$this->assertTrue(true);
		}
	}

	public static function get_core_tables() : array
	{
		global $phpbb_root_path, $table_prefix;

		static $core_tables = [];

		if (empty($core_tables))
		{
			$tables_yml_data = Yaml::parseFile($phpbb_root_path . '/config/default/container/tables.yml', Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);

			foreach ($tables_yml_data['parameters'] as $parameter => $table)
			{
				$core_tables[str_replace('tables.', '', $parameter)] = str_replace('%core.table_prefix%', $table_prefix, $table);
			}
		}

		return $core_tables;
	}
}
