<?php

use PHPUnit\Framework\Attributes\DataProvider;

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

class phpbb_migrations_ban_table_migration_test extends phpbb_database_test_case
{
	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var \phpbb\db\tools\tools_interface */
	protected $db_tools;

	/** @var \phpbb\db\migration\data\v400\ban_table_p1 */
	protected $migration;

	public function getDataSet()
	{
		$factory = new \phpbb\db\tools\factory();
		$db_tools = $factory->get($this->new_doctrine_dbal());
		$db_tools->set_table_prefix('phpbb_');

		// The 3.3.x banlist table no longer exists, re-add it to test the conversion
		if (!$db_tools->sql_table_exists('phpbb_banlist'))
		{
			$db_tools->sql_create_table('phpbb_banlist', [
				'COLUMNS'	=> [
					'ban_id'			=> ['ULINT', null, 'auto_increment'],
					'ban_userid'		=> ['ULINT', 0],
					'ban_ip'			=> ['VCHAR:40', ''],
					'ban_email'			=> ['VCHAR_UNI:100', ''],
					'ban_start'			=> ['TIMESTAMP', 0],
					'ban_end'			=> ['TIMESTAMP', 0],
					'ban_exclude'		=> ['BOOL', 0],
					'ban_reason'		=> ['VCHAR_UNI', ''],
					'ban_give_reason'	=> ['VCHAR_UNI', ''],
				],
				'PRIMARY_KEY'	=> 'ban_id',
			]);
		}

		return $this->createXMLDataSet(__DIR__ . '/fixtures/migration_ban_table.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $phpbb_root_path, $phpEx;

		$this->db = $this->new_dbal();
		$factory = new \phpbb\db\tools\factory();
		$this->db_tools = $factory->get($this->new_doctrine_dbal());
		$this->db_tools->set_table_prefix('phpbb_');

		$this->migration = new \phpbb\db\migration\data\v400\ban_table_p1(
			new \phpbb\config\config([]),
			$this->db,
			$this->db_tools,
			$phpbb_root_path,
			$phpEx,
			'phpbb_',
			self::get_core_tables()
		);

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$container = new \phpbb_mock_container_builder();
		$container->set('log', new \phpbb\log\log(
			$this->db,
			new \phpbb\user($language, '\phpbb\datetime'),
			new \phpbb\auth\auth(),
			new \phpbb_mock_event_dispatcher(),
			$phpbb_root_path,
			'adm/',
			$phpEx,
			'phpbb_log'
		));
		$this->migration->setContainer($container);
	}

	protected function tearDown(): void
	{
		if ($this->db_tools->sql_table_exists('phpbb_banlist'))
		{
			$this->db_tools->sql_table_drop('phpbb_banlist');
		}

		parent::tearDown();
	}

	protected function convert_bans(): array
	{
		$start = 0;
		do
		{
			$start = $this->migration->old_to_new($start);
		}
		while ($start !== null);

		$sql = 'SELECT ban_mode, ban_item, ban_userid, ban_start, ban_end, ban_reason, ban_reason_display
			FROM phpbb_bans
			ORDER BY ban_mode, ban_item';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$bans = [];
		foreach ($rows as $row)
		{
			$bans[$row['ban_mode']][$row['ban_item']] = $row;
		}

		return $bans;
	}

	public function test_convert_user_and_email_bans()
	{
		$bans = $this->convert_bans();

		$this->assertEquals(['2'], array_keys($bans['user']));
		$this->assertEquals(2, (int) $bans['user']['2']['ban_userid']);
		$this->assertEquals('user ban', $bans['user']['2']['ban_reason']);
		$this->assertEquals('user ban display', $bans['user']['2']['ban_reason_display']);

		$this->assertEqualsCanonicalizing(['foo@example.org', '*@spam.com'], array_keys($bans['email']));
	}

	public function test_convert_email_bans_to_lowercase()
	{
		$this->db->sql_query("UPDATE phpbb_banlist
			SET ban_email = 'Foo@Example.ORG'
			WHERE ban_email = 'foo@example.org'");
		$this->db->sql_query("UPDATE phpbb_banlist
			SET ban_email = '*@Spam.com'
			WHERE ban_email = '*@spam.com'");

		$bans = $this->convert_bans();

		$this->assertEqualsCanonicalizing(['foo@example.org', '*@spam.com'], array_keys($bans['email']));
	}

	public function test_convert_ip_bans()
	{
		$bans = $this->convert_bans();

		// Wildcard IPs of 3.3.x have to be converted to CIDR notation
		$this->assertEqualsCanonicalizing([
			'127.0.0.1',
			'192.168.1.0/24',
			'10.20.0.0/16',
			'172.0.0.0/8',
			'2001:db8::1',
			'2001:db8::/32',
			// 192.*.1.1 is not converted as wildcards inside the IP can't be converted to CIDR notation
			// 10.99.99.99 is not converted as the ban has already expired
		], array_keys($bans['ip']));

		$this->assertEquals('ip ban display', $bans['ip']['127.0.0.1']['ban_reason_display']);
	}

	public function test_convert_bans_with_exclusions()
	{
		$bans = $this->convert_bans();

		// Bans overridden by an exclusion are not converted
		$this->assertArrayNotHasKey('3', $bans['user']);
		$this->assertArrayNotHasKey('boss@example.org', $bans['email']);
		$this->assertArrayNotHasKey('127.0.0.2', $bans['ip']);

		// Wildcard bans are still converted even if there was an exclusion for a matching item
		$this->assertArrayHasKey('*@spam.com', $bans['email']);

		$this->migration->log_removed_exclusions();

		$sql = 'SELECT log_type, log_operation, log_data
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$this->assertCount(1, $rows);
		$this->assertEquals(LOG_ADMIN, $rows[0]['log_type']);
		$this->assertEquals('LOG_BAN_EXCLUSIONS_REMOVED', $rows[0]['log_operation']);
		$this->assertEquals(['excluded_user, Boss@Example.org, ok@spam.com, 127.0.0.2'], unserialize($rows[0]['log_data']));
	}

	public function test_convert_bans_with_expired_exclusion()
	{
		$this->db->sql_query('UPDATE phpbb_banlist
			SET ban_end = 1234
			WHERE ban_exclude = 1');

		$bans = $this->convert_bans();

		// Expired exclusions did not have any effect in phpBB 3.3.x
		$this->assertArrayHasKey('3', $bans['user']);
		$this->assertArrayHasKey('boss@example.org', $bans['email']);
		$this->assertArrayHasKey('127.0.0.2', $bans['ip']);

		$this->migration->log_removed_exclusions();

		$sql = 'SELECT log_id
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$this->assertFalse($this->db->sql_fetchrow($result));
		$this->db->sql_freeresult($result);
	}

	public function test_convert_bans_with_active_exclusion()
	{
		$this->db->sql_query('UPDATE phpbb_banlist
			SET ban_end = ' . (time() + 100) . '
			WHERE ban_exclude = 1');

		$bans = $this->convert_bans();

		// Active exclusions did have effect in 3.3.x but won't be used to remove ban
		$this->assertArrayHasKey('3', $bans['user']);
		$this->assertArrayHasKey('boss@example.org', $bans['email']);
		$this->assertArrayHasKey('127.0.0.2', $bans['ip']);

		$this->migration->log_removed_exclusions();

		// Exclusions will have been removed
		$sql = 'SELECT log_id
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$this->assertNotFalse($this->db->sql_fetchrow($result));
		$this->db->sql_freeresult($result);
	}

	public function test_convert_bans_with_permanent_exclusion()
	{
		$this->db->sql_query('UPDATE phpbb_banlist
			SET ban_end = 0
			WHERE ban_exclude = 1');

		$bans = $this->convert_bans();

		// Permanent exclusions will result in bans being removed
		$this->assertArrayNotHasKey('3', $bans['user']);
		$this->assertArrayNotHasKey('boss@example.org', $bans['email']);
		$this->assertArrayNotHasKey('127.0.0.2', $bans['ip']);

		$this->migration->log_removed_exclusions();

		$sql = 'SELECT log_id
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$this->assertNotFalse($this->db->sql_fetchrow($result));
		$this->db->sql_freeresult($result);
	}

	public function test_log_unconverted_ip_bans()
	{
		$this->migration->log_unconverted_ip_bans();

		$sql = 'SELECT log_type, log_operation, log_data
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$this->assertCount(1, $rows);
		$this->assertEquals(LOG_ADMIN, $rows[0]['log_type']);
		$this->assertEquals('LOG_BAN_IP_NOT_CONVERTED', $rows[0]['log_operation']);
		$this->assertEquals(['192.*.1.1'], unserialize($rows[0]['log_data']));
	}

	public static function data_convert_ip_wildcard(): array
	{
		return [
			['192.168.1.1', '192.168.1.1'],
			['192.168.1.*', '192.168.1.0/24'],
			['10.20.*.*', '10.20.0.0/16'],
			['10.*', '10.0.0.0/8'],
			['2001:db8:*', '2001:db8::/32'],
			['2001:0DB8:*', '2001:0DB8::/32'],
			['2001:db8:1:2:3:4:5:*', '2001:db8:1:2:3:4:5::/112'],
			// Can't be converted
			['*', '*'],
			['192.*.1.1', '192.*.1.1'],
			['192.168.1*', '192.168.1*'],
			['192.168.001.*', '192.168.001.*'],
			['256.1.*', '256.1.*'],
			['1.2..*', '1.2..*'],
			['.*', '.*'],
			['1.2.3.4.*', '1.2.3.4.*'],
			['1.2.3.4:*', '1.2.3.4:*'],
			['1.2.3.*:80', '1.2.3.*:80'],
			['2001:db8*', '2001:db8*'],
			['2001:db8::*', '2001:db8::*'],
			['12345:*', '12345:*'],
			['gggg:*', 'gggg:*'],
			[':*', ':*'],
			[':2001:*', ':2001:*'],
			['2001:1.2.3.4:*', '2001:1.2.3.4:*'],
			['1:2:3:4:5:6:7:8:*', '1:2:3:4:5:6:7:8:*'],
			["10\n.*", "10\n.*"],
		];
	}

	#[DataProvider('data_convert_ip_wildcard')]
	public function test_convert_ip_wildcard($ip, $expected)
	{
		$method = new \ReflectionMethod($this->migration, 'convert_ip_wildcard');

		$this->assertSame($expected, $method->invoke($this->migration, $ip));
	}

	public function test_log_no_unconverted_ip_bans()
	{
		$this->db->sql_query("DELETE FROM phpbb_banlist WHERE ban_ip = '192.*.1.1'");

		$this->migration->log_unconverted_ip_bans();

		$sql = 'SELECT log_id
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$this->assertFalse($this->db->sql_fetchrow($result));
		$this->db->sql_freeresult($result);
	}

	public function test_log_no_removed_exclusions()
	{
		$this->db->sql_query('DELETE FROM phpbb_banlist WHERE ban_exclude = 1');

		$this->migration->log_removed_exclusions();

		$sql = 'SELECT log_id
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$this->assertFalse($this->db->sql_fetchrow($result));
		$this->db->sql_freeresult($result);
	}

	public function test_revert_bans()
	{
		$this->db->sql_query('DELETE FROM phpbb_banlist');

		$bans = [
			['ip', '10.0.0.0/8', 0],
			['ip', '192.168.1.0/24', 0],
			['ip', '172.16.5.4/16', 0],
			['ip', '127.0.0.1/32', 0],
			['ip', '127.0.0.2', 0],
			['ip', '10.0.0.0/28', 0], // can't be represented by wildcards
			['ip', '2001:db8::/32', 0],
			['ip', '2001:db8::1/128', 0],
			['ip', 'ffff:ffff:ffff:ffff:ffff:ffff:ffff:fff0/124', 0], // too long for old banlist table
			['email', 'foo@example.org', 0],
			['user', '3', 3],
			['custom_mode', 'foo', 0], // not supported by old banlist table
		];

		$insert_ary = [];
		foreach ($bans as [$mode, $item, $user_id])
		{
			$insert_ary[] = [
				'ban_userid'			=> $user_id,
				'ban_mode'				=> $mode,
				'ban_item'				=> $item,
				'ban_start'				=> 1111,
				'ban_end'				=> 0,
				'ban_reason'			=> '',
				'ban_reason_display'	=> '',
			];
		}
		$this->db->sql_multi_insert('phpbb_bans', $insert_ary);

		$start = 0;
		do
		{
			$start = $this->migration->new_to_old($start);
		}
		while ($start !== null);

		$sql = 'SELECT ban_userid, ban_ip, ban_email
			FROM phpbb_banlist
			ORDER BY ban_id';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		$this->assertEquals([
			['ban_userid' => 0, 'ban_ip' => '10.*', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '192.168.1.*', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '172.16.*', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '127.0.0.1', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '127.0.0.2', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '10.0.0.0/28', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '2001:db8:*', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '2001:db8::1', 'ban_email' => ''],
			['ban_userid' => 0, 'ban_ip' => '', 'ban_email' => 'foo@example.org'],
			['ban_userid' => 3, 'ban_ip' => '', 'ban_email' => ''],
		], $rows);
	}

	public function test_convert_more_bans_than_batch_size()
	{
		$this->db->sql_query('DELETE FROM phpbb_banlist');

		$bans = [];
		for ($i = 1; $i <= 1234; $i++)
		{
			$bans[] = [
				'ban_userid'		=> 0,
				'ban_ip'			=> '10.0.' . intdiv($i, 256) . '.' . ($i % 256),
				'ban_email'			=> '',
				'ban_start'			=> 1111,
				'ban_end'			=> 0,
				'ban_exclude'		=> 0,
				'ban_reason'		=> '',
				'ban_give_reason'	=> '',
			];
		}
		$this->db->sql_multi_insert('phpbb_banlist', $bans);

		$converted_bans = $this->convert_bans();

		$sql = 'SELECT COUNT(ban_id) AS num_bans
			FROM phpbb_bans';
		$result = $this->db->sql_query($sql);
		$num_bans = (int) $this->db->sql_fetchfield('num_bans');
		$this->db->sql_freeresult($result);

		$this->assertEquals(1234, $num_bans);
		$this->assertCount(1234, $converted_bans['ip']);
	}

	public static function data_converted_ip_bans_match(): array
	{
		return [
			['127.0.0.1', true],
			['192.168.1.77', true],
			['192.168.2.1', false],
			['10.20.30.40', true],
			['10.21.0.1', false],
			['172.31.255.1', true],
			['2001:db8::1', true],
			['2001:db8:1::5', true],
			['2001:db9::1', false],
			['192.0.1.1', false],
			['8.8.8.8', false],
		];
	}

	#[DataProvider('data_converted_ip_bans_match')]
	public function test_converted_ip_bans_match($ip, $expected_banned)
	{
		$bans = $this->convert_bans();

		$ip_type = new \phpbb\ban\type\ip($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_rows = array_map(function ($row) {
			return ['item' => $row['ban_item'], 'end' => $row['ban_end'], 'reason' => $row['ban_reason_display']];
		}, array_values($bans['ip']));

		$this->assertSame($expected_banned, $ip_type->check($ban_rows, ['user_ip' => $ip]) !== false);
	}
}
