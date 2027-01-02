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

require_once __DIR__ . '/migration_test_base.php';

class phpbb_migrations_ban_table_p3_migration_test extends phpbb_migration_test_base
{
	protected $migration_class = '\phpbb\db\migration\data\v400\ban_table_p3';
	protected $fixture = '/fixtures/migration_ban_table_p3.xml';

	protected function setUp(): void
	{
		global $phpbb_log;

		parent::setUp();

		$container = (new \ReflectionProperty($this->migrator, 'container'))->getValue($this->migrator);
		$container->set('log', $phpbb_log);
	}

	/**
	 * @param array $bans List of bans as [mode, item, end]
	 */
	protected function add_bans(array $bans): void
	{
		$insert_ary = [];
		foreach ($bans as [$mode, $item, $end])
		{
			$insert_ary[] = [
				'ban_userid'			=> $mode === 'user' ? (int) $item : 0,
				'ban_mode'				=> $mode,
				'ban_item'				=> $item,
				'ban_start'				=> 1111,
				'ban_end'				=> $end,
				'ban_reason'			=> '',
				'ban_reason_display'	=> '',
			];
		}
		$this->db->sql_multi_insert('phpbb_bans', $insert_ary);
	}

	protected function get_bans(): array
	{
		$sql = 'SELECT ban_mode, ban_item, ban_end
			FROM phpbb_bans
			ORDER BY ban_id';
		$result = $this->db->sql_query($sql);
		$bans = [];
		while ($row = $this->db->sql_fetchrow($result))
		{
			$bans[] = [$row['ban_mode'], $row['ban_item'], (int) $row['ban_end']];
		}
		$this->db->sql_freeresult($result);

		return $bans;
	}

	protected function get_logs(): array
	{
		$sql = 'SELECT log_type, log_operation, log_data
			FROM phpbb_log';
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		return $rows;
	}

	public function test_convert_and_revert()
	{
		$this->add_bans([
			['user', '2', 0],
			['ip', '127.0.0.1', 0],
			['ip', '192.168.1.*', 0],
			['ip', '10.20.*', 0],
			['ip', '172.*.*.*', 0],
			['ip', '2001:db8::1', 0],
			['ip', '2001:db8:*', 0],
			['email', 'Foo@Example.ORG', 0],
			['email', '*@Spam.com', 0],
			['custom_mode', 'Foo.*', 0],
		]);

		$this->apply_migration();
		$this->assertSame([
			['user', '2', 0],
			['ip', '127.0.0.1', 0],
			['ip', '192.168.1.0/24', 0],
			['ip', '10.20.0.0/16', 0],
			['ip', '172.0.0.0/8', 0],
			['ip', '2001:db8::1', 0],
			['ip', '2001:db8::/32', 0],
			['email', 'foo@example.org', 0],
			['email', '*@spam.com', 0],
			['custom_mode', 'Foo.*', 0],
		], $this->get_bans());
		$this->assertEmpty($this->get_logs());

		$this->revert_migration();
		$this->assertSame([
			['user', '2', 0],
			['ip', '127.0.0.1', 0],
			['ip', '192.168.1.*', 0],
			['ip', '10.20.*', 0],
			['ip', '172.*', 0],
			['ip', '2001:db8::1', 0],
			['ip', '2001:db8:*', 0],
			['email', 'foo@example.org', 0],
			['email', '*@spam.com', 0],
			['custom_mode', 'Foo.*', 0],
		], $this->get_bans());
	}

	public static function data_revert_ip_ranges(): array
	{
		return [
			['10.0.0.0/8', '10.*'],
			['172.16.5.4/16', '172.16.*'],
			['127.0.0.1/32', '127.0.0.1'],
			['2001:db8::1/128', '2001:db8::1'],
			// Can't be represented by wildcards
			['10.0.0.0/28', '10.0.0.0/28'],
			['0.0.0.0/0', '0.0.0.0/0'],
		];
	}

	#[DataProvider('data_revert_ip_ranges')]
	public function test_revert_ip_ranges($ip, $expected)
	{
		$this->apply_migration();
		$this->add_bans([['ip', $ip, 0]]);
		$this->revert_migration();

		$this->assertSame([['ip', $expected, 0]], $this->get_bans());
	}

	public static function data_duplicate_bans(): array
	{
		$sooner = time() + 86400;
		$later = time() + 2 * 86400;

		return [
			'banned again after update' => [
				[['ip', '192.168.1.*', 0], ['ip', '192.168.1.0/24', 0]],
				[['ip', '192.168.1.0/24', 0]],
			],
			'permanent ban overrides existing temporary ban' => [
				[['ip', '192.168.1.*', 0], ['ip', '192.168.1.0/24', $later]],
				[['ip', '192.168.1.0/24', 0]],
			],
			'existing permanent ban overrides temporary ban' => [
				[['ip', '192.168.1.*', $later], ['ip', '192.168.1.0/24', 0]],
				[['ip', '192.168.1.0/24', 0]],
			],
			'longer ban overrides existing ban' => [
				[['ip', '192.168.1.*', $later], ['ip', '192.168.1.0/24', $sooner]],
				[['ip', '192.168.1.0/24', $later]],
			],
			'different notations of same range' => [
				[['ip', '10.20.*', $sooner], ['ip', '10.20.*.*', 0], ['ip', '10.20.*.*', $later]],
				[['ip', '10.20.0.0/16', 0]],
			],
			'email with different case' => [
				[['email', 'Foo@example.org', $sooner], ['email', 'foo@example.org', $later], ['email', 'FOO@example.org', 0]],
				[['email', 'foo@example.org', 0]],
			],
		];
	}

	#[DataProvider('data_duplicate_bans')]
	public function test_duplicate_bans($bans, $expected)
	{
		$this->add_bans($bans);
		$this->apply_migration();

		$this->assertSame($expected, $this->get_bans());
	}

	public function test_remove_unconverted_ip_bans()
	{
		$this->add_bans([
			['ip', '192.*.1.1', 0],
			['ip', '193.*.1.1', 1234], // already expired
			['ip', '2001:db8::*', 0],
			['ip', '127.0.0.1', 0],
			['email', '*@spam.com', 0],
		]);
		$this->apply_migration();

		$this->assertSame([
			['ip', '127.0.0.1', 0],
			['email', '*@spam.com', 0],
		], $this->get_bans());

		$logs = $this->get_logs();
		$this->assertCount(1, $logs);
		$this->assertEquals(LOG_ADMIN, $logs[0]['log_type']);
		$this->assertEquals('LOG_BAN_IP_NOT_CONVERTED', $logs[0]['log_operation']);
		$this->assertEquals(['192.*.1.1, 2001:db8::*'], unserialize($logs[0]['log_data']));
	}

	public function test_convert_more_bans_than_batch_size()
	{
		$bans = $expected = [];
		for ($i = 0; $i < 1234; $i++)
		{
			$range = '10.' . intdiv($i, 256) . '.' . ($i % 256);
			$bans[] = ['ip', $range . '.*', 0];
			$expected[] = ['ip', $range . '.0/24', 0];
		}
		$this->add_bans($bans);

		$this->apply_migration();
		$this->assertSame($expected, $this->get_bans());

		$this->revert_migration();
		$this->assertSame($bans, $this->get_bans());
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
		$migration = $this->migrator->get_migration($this->migration_class);
		$method = new \ReflectionMethod($migration, 'convert_ip_wildcard');

		$this->assertSame($expected, $method->invoke($migration, $ip));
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
		$this->add_bans([
			['ip', '127.0.0.1', 0],
			['ip', '192.168.1.*', 0],
			['ip', '10.20.*', 0],
			['ip', '172.*.*.*', 0],
			['ip', '2001:db8:*', 0],
			['ip', '192.*.1.1', 0],
		]);
		$this->apply_migration();

		$ip_type = new \phpbb\ban\type\ip($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_rows = array_map(function ($ban) {
			return ['item' => $ban[1], 'end' => $ban[2], 'reason' => ''];
		}, $this->get_bans());

		$this->assertSame($expected_banned, $ip_type->check($ban_rows, ['user_ip' => $ip]) !== false);
	}
}
