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

abstract class phpbb_database_test_case extends TestCase
{
	static private $already_connected;

	/** @var phpbb_database_test_connection_manager|null */
	private static $connection_manager;

	/** @var array<string, list<string>>|null Cached MSSQL identity columns indexed by table name */
	private static $mssql_identity_columns;

	/** @var string|null Cached core migration schema file path */
	private static $core_schema_file;

	private $db_connections = [];

	protected $test_case_helpers;

	protected $fixture_xml_data;

	/** @var array<string, PHPUnit\DbUnit\DataSet\DefaultDataSet|PHPUnit\DbUnit\DataSet\XmlDataSet> */
	private $xml_data_sets = [];

	static protected $schema_file;

	static protected $phpbb_schema_copy;

	static protected $install_schema_file;

	static protected $phpunit_version;

	public function __construct($name = NULL, array $data = [], $dataName = '')
	{
		parent::__construct($name, $data, $dataName);

		self::$phpunit_version = PHPUnit\Runner\Version::id();

		$backupStaticAttributesBlacklist = [
			'SebastianBergmann\CodeCoverage\CodeCoverage' => ['instance'],
			'SebastianBergmann\CodeCoverage\Filter' => ['instance'],
			'SebastianBergmann\CodeCoverage\Util' => ['ignoredLines', 'templateMethods'],
			'SebastianBergmann\Timer\Timer' => ['startTimes'],
			'PHP_Token_Stream' => ['customTokens'],
			'PHP_Token_Stream_CachingFactory' => ['cache'],

			'phpbb_database_test_case' => ['already_connected', 'connection_manager', 'mssql_identity_columns', 'core_schema_file'],
		];

		if (version_compare(self::$phpunit_version, '9.0', '>='))
		{
			$this->backupStaticAttributesExcludeList += $backupStaticAttributesBlacklist;
		}
		else
		{
			$this->backupStaticAttributesBlacklist += $backupStaticAttributesBlacklist;
		}

		$this->db_connections = [];
	}

	/**
	* @return array List of extensions that should be set up
	*/
	static protected function setup_extensions()
	{
		return array();
	}

	static public function setUpBeforeClass(): void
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
			$finder = new \phpbb\finder(new \phpbb\filesystem\filesystem(), $phpbb_root_path, null, $phpEx);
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
				global $table_prefix;

				$classes = $finder->get_classes_from_files($files);

				$db = new \phpbb\db\driver\sqlite3();
				$factory = new \phpbb\db\tools\factory();
				$db_tools = $factory->get($db, true);

				$schema_generator = new \phpbb\db\migration\schema_generator($classes, new \phpbb\config\config(array()), $db, $db_tools, $phpbb_root_path, $phpEx, $table_prefix);
				file_put_contents(self::$schema_file, json_encode($schema_generator->get_schema()));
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
		foreach ($files as $file)
		{
			$paths[] = $phpbb_root_path . $file;
		}

		return sha1(serialize([$table_prefix, $files, array_map('sha1_file', $paths)]));
	}

	static public function tearDownAfterClass(): void
	{
		if (file_exists(self::$install_schema_file))
		{
			unlink(self::$install_schema_file);
		}

		parent::tearDownAfterClass();
	}

	protected function tearDown(): void
	{
		parent::tearDown();

		$this->xml_data_sets = [];
		$this->fixture_xml_data = null;

		// Close all database connections from this test
		if (!empty($this->db_connections))
		{
			foreach ($this->db_connections as $db)
			{
				$db->sql_close();
			}
			$this->db_connections = [];
		}
	}

	protected function setUp(): void
	{
		parent::setUp();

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
		if (isset($this->xml_data_sets[$path]))
		{
			$this->fixture_xml_data = $this->xml_data_sets[$path];
			return $this->fixture_xml_data;
		}

		$this->fixture_xml_data = parent::createXMLDataSet($path);

		// Extend XML data set on MSSQL
		if (strpos($this->get_database_config()['dbms'], 'mssql') !== false)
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

		$this->xml_data_sets[$path] = $this->fixture_xml_data;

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

	public function getConnection()
	{
		$manager = $this->get_connection_manager();

		if (!self::$already_connected)
		{
			$manager->recreate_db();
			$manager->connect();
			$manager->load_schema($this->new_dbal());
			self::$already_connected = true;
			self::$mssql_identity_columns = null;
		}
		else if ($manager->get_pdo() === null)
		{
			$manager->connect();
		}

		return $this->createDefaultDBConnection($manager->get_pdo(), 'testdb');
	}

	public function new_dbal() : \phpbb\db\driver\driver_interface
	{
		$config = $this->get_database_config();

		$db = new $config['dbms']();
		$db->sql_connect($config['dbhost'], $config['dbuser'], $config['dbpasswd'], $config['dbname'], $config['dbport']);

		$this->db_connections[] = $db;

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

	public function setExpectedTriggerError($errno, $message = '')
	{
		$this->get_test_case_helpers()->setExpectedTriggerError($errno, $message);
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

	/**
	 * PHPUnit deprecates several methods and properties in its recent versions
	 * Provide BC layer to be able to test in multiple environment settings
	 */
	public function expectException(string $exception): void
	{
		if (version_compare(self::$phpunit_version, '9.0', '>='))
		{
			switch ($exception) {
				case PHPUnit\Framework\Error\Deprecated::class:
					parent::expectDeprecation();
				break;

				case PHPUnit\Framework\Error\Error::class:
					parent::expectError();
				break;

				case PHPUnit\Framework\Error\Notice::class:
					parent::expectNotice();
				break;

				case PHPUnit\Framework\Error\Warning::class:
					parent::expectWarning();
				break;

				default:
					parent::expectException($exception);
				break;
			}
		}
		else
		{
			parent::expectException($exception);
		}
	}

	/**
	 * PHPUnit deprecates several methods and properties in its recent versions
	 * Provide BC layer to be able to test in multiple environment settings
	 */
	public static function assertFileNotExists(string $filename, string $message = ''): void
	{
		if (version_compare(self::$phpunit_version, '9.0', '>='))
		{
			parent::assertFileDoesNotExist($filename, $message);
		}
		else
		{
			parent::assertFileNotExists($filename, $message);
		}
	}
}
