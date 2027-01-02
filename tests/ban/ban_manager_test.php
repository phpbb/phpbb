<?php


namespace phpbb\tests\unit\ban;

use phpbb\ban\exception\invalid_length_exception;
use phpbb\ban\exception\no_valid_emails_exception;
use phpbb\ban\exception\no_valid_ips_exception;
use phpbb\ban\exception\no_valid_users_exception;
use phpbb\ban\exception\type_not_found_exception;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../test_framework/phpbb_session_test_case.php';

class ban_manager_test extends \phpbb_session_test_case
{
	protected $ban_manager;

	protected $phpbb_container;

	/** @var \phpbb\user */
	protected $user;


	protected function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/sessions_banlist.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $config, $phpbb_dispatcher, $phpbb_root_path, $phpEx;

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');
		$user->data['user_id'] = 2;
		$user->data['user_email'] = 'foo@bar.com';
		$user->data['user_timezone'] = 0;
		$config = new \phpbb\config\config([]);
		$phpbb_dispatcher = new \phpbb_mock_event_dispatcher();

		$phpbb_container = new \phpbb_mock_container_builder();
		$ban_type_email = new \phpbb\ban\type\email($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_user = new \phpbb\ban\type\user($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_ip = new \phpbb\ban\type\ip($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$phpbb_container->set('ban.type.email', $ban_type_email);
		$phpbb_container->set('ban.type.user', $ban_type_user);
		$phpbb_container->set('ban.type.ip', $ban_type_ip);
		$collection = new \phpbb\di\service_collection($phpbb_container);
		$collection->add('ban.type.email');
		$collection->add('ban.type.user');
		$collection->add('ban.type.ip');
		$phpbb_log = new \phpbb\log\dummy();

		$this->ban_manager = new \phpbb\ban\manager($collection, new \phpbb\cache\driver\dummy(), $this->db, $language, $phpbb_log, $user, 'phpbb_bans', 'phpbb_users');
		$phpbb_container->set('ban.manager', $this->ban_manager);
		$this->phpbb_container = $phpbb_container;
		$this->user = $user;
	}

	public static function data_check_ban(): array
	{
		return [
			[
				[],
				false
			],
			[
				['user_ip' => '127.0.0.1'],
				[
					'item'		=> '127.0.0.1',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '10.0.0.1'], // first IP for 10.0.0.1/28 range
				[
					'item'		=> '10.0.0.1/28',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '10.0.0.14'], // last IP for 10.0.0.1/28 range
				[
					'item'		=> '10.0.0.1/28',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '10.0.0.15'], // first IP outside 10.0.0.1/28 range
				[
					'item'		=> '10.0.0.1/28',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '2001:4860:4860::8888'], // first IP in 2001:4860:4860::8888/12 range
				[
					'item'		=> '2001:4860:4860::8888/12',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '200F:FFFF:FFFF:FFFF:FFFF:FFFF:FFFF:FFFF'], // last IP in 2001:4860:4860::8888/12 range
				[
					'item'		=> '2001:4860:4860::8888/12',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'ip',
				],
			],
			[
				['user_ip' => '2010:4860:4860::1'], // IP outside the 2001:4860:4860::8888/12 range
				false,
			],
			[
				['user_id'	=> 2],
				false,
			],
			[
				['user_id'	=> 5], // there is only an expired ban
				false,
			],
			[
				['user_id'	=> 4],
				[
					'item'		=> '4',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'user',
				],
			],
			[
				['user_email'	=> 'test@phpbb.com'],
				false,
			],
			[
				['user_email'	=> 'bar@example.org'],
				[
					'item'		=> 'bar@example.org',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'email',
				],
			],
			[
				['user_email'	=> 'test@foo.bar'],
				[
					'item'		=> '*@foo.bar',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'email',
				],
			],
			[
				['user_ip' => '192.168.100.1'], // there is only an expired ban
				false,
			],
			[
				['user_email'	=> 'BAR@EXAMPLE.ORG'], // email ban is case-insensitive
				[
					'item'		=> 'bar@example.org',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'email',
				],
			],
			[
				['user_email'	=> 'Bar@Example.org'], // email ban is case-insensitive
				[
					'item'		=> 'bar@example.org',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'email',
				],
			],
			[
				['user_email'	=> 'Test@FOO.bar'], // wildcard email ban is case-insensitive
				[
					'item'		=> '*@foo.bar',
					'end'		=> '0',
					'reason'	=> '1',
					'mode'		=> 'email',
				],
			],
		];
	}

	#[DataProvider('data_check_ban')]
	public function test_check_ban($user_data, $expected)
	{
		$this->assertEquals($expected, $this->ban_manager->check($user_data));
	}

	public static function data_check_ban_email_utf8(): array
	{
		return [
			'same case'					=> ['üser@example.com', 'üser@example.com', true],
			'uppercase ban'				=> ['ÜSER@example.com', 'üser@example.com', true],
			'uppercase user'			=> ['üser@example.com', 'ÜSER@example.com', true],
			'different character'		=> ['üser@example.com', 'user@example.com', false],
			'wildcard uppercase ban'	=> ['*@MÜNCHEN.example', 'user@münchen.example', true],
			'wildcard uppercase user'	=> ['*@münchen.example', 'user@MÜNCHEN.example', true],
			'wildcard other domain'		=> ['*@münchen.example', 'user@munchen.example', false],
		];
	}

	#[DataProvider('data_check_ban_email_utf8')]
	public function test_check_ban_email_utf8($ban_item, $user_email, $expected_banned)
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$this->ban_manager->ban('email', [$ban_item], $start_time, $end_time, '');

		$this->assertSame($expected_banned, $this->ban_manager->check(['user_email' => $user_email]) !== false);
	}

	public static function data_get_bans(): array
	{
		return [
			[
				'foo',
				'',
				type_not_found_exception::class
			],
			[
				'ip',
				[
					[
						'ban_id' => '6',
						'ban_userid' => 0,
						'ban_item' => '10.0.0.1/28',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'ip',
					],
					[
						'ban_id' => '2',
						'ban_userid' => 0,
						'ban_item' => '127.0.0.1',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'ip',
					],
					[
						'ban_id' => '3',
						'ban_userid' => 0,
						'ban_item' => '127.1.1.1',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'ip',
					],
					[
						'ban_id' => '7',
						'ban_userid' => 0,
						'ban_item' => '2001:4860:4860::8888/12',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'ip',
					],
				],
			],
			[
				'email',
				[
					[
						'ban_id' => '9',
						'ban_userid' => 0,
						'ban_item' => '*@foo.bar',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'email',
					],
					[
						'ban_id' => '5',
						'ban_userid' => 0,
						'ban_item' => 'bar@example.org',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'email',
					],
				],
			],
			[
				'user',
				[
					[
						'ban_id' => '4',
						'ban_item' => '4',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'user',
						'ban_userid' => 4,
						'user_id' => '4',
						'username' => 'ipv6_user',
						'username_clean' => 'ipv6_user',
						'label' => 'ipv6_user',
					],
				],
			],
		];
	}

	#[DataProvider('data_get_bans')]
	public function test_get_bans($ban_type, $expected, $expected_exception = false)
	{
		if ($expected_exception !== false)
		{
			$this->expectException($expected_exception);
		}

		$actual = $this->ban_manager->get_bans($ban_type);
		// Sort both arrays by ban_item to be synced
		if (is_array($expected) && !empty($actual))
		{
			usort($expected, function($a, $b)
			{
				return strcmp($a['ban_item'], $b['ban_item']) <=> 0;
			}
			);
			usort($actual, function($a, $b)
			{
				return strcmp($a['ban_item'], $b['ban_item']) <=> 0;
			}
			);
		}
		$this->assertEquals($expected, $actual);
	}

	public static function data_get_ban_end(): array
	{
		return [
			[
				0,
				20,
				0,
			],
			[
				80, // 1 minute plus 20 seconds
				20,
				1,
			],
			[
				0,
				20,
				-1,
				'', // missing end date
				invalid_length_exception::class,
			],
			[
				2 * 86400, // Ban end should be before this time
				20,
				-1,
				'1970-01-02',
			],
			[
				0,
				20,
				-1,
				'1970-01-02-15:30', // wrong format
				invalid_length_exception::class,
			],
			[
				0,
				20,
				-1,
				'2030-02-31', // day does not exist
				invalid_length_exception::class,
			],
			[
				0,
				20,
				-1,
				'2030-13-01', // month does not exist
				invalid_length_exception::class,
			],
			[
				0,
				20,
				-1,
				'2030-6-1', // missing leading zeros
				invalid_length_exception::class,
			],
			[
				0,
				20,
				-1,
				'invalid',
				invalid_length_exception::class,
			],
		];
	}

	#[DataProvider('data_get_ban_end')]
	public function test_get_ban_end($expected, $ban_start, $length, $end_date = '', $expected_exception = false)
	{
		if ($expected_exception)
		{
			$this->expectException($expected_exception);
		}

		$start_time = new \DateTime();
		$start_time->setTimestamp($ban_start);

		$expected_end = new \DateTime();
		$expected_end->setTimestamp($expected);

		$ban_end = $this->ban_manager->get_ban_end($start_time, $length, $end_date);

		if ($length >= 0 || !$end_date)
		{
			$this->assertEquals($expected_end, $ban_end);
		}
		else
		{
			$this->assertLessThan($expected_end, $ban_end);
			$this->assertGreaterThan($start_time, $ban_end);
		}
	}

	public static function data_get_ban_end_date_timezone(): array
	{
		return [
			'UTC'					=> ['UTC', '2030-01-15', '2030-01-15 00:00:00'],
			'ahead of UTC'			=> ['Asia/Tokyo', '2030-01-15', '2030-01-14 15:00:00'],
			'behind UTC'			=> ['America/Phoenix', '2030-01-15', '2030-01-15 07:00:00'],
			'fractional offset'		=> ['Asia/Kolkata', '2030-01-15', '2030-01-14 18:30:00'],
			'standard time'			=> ['Europe/Berlin', '2030-01-15', '2030-01-14 23:00:00'],
			'daylight saving time'	=> ['Europe/Berlin', '2030-07-15', '2030-07-14 22:00:00'],
		];
	}

	#[DataProvider('data_get_ban_end_date_timezone')]
	public function test_get_ban_end_date_timezone($timezone, $end_date, $expected_utc)
	{
		$this->user->timezone = new \DateTimeZone($timezone);

		$start_time = new \DateTime('2030-01-10 15:30:45 UTC');
		$ban_end = $this->ban_manager->get_ban_end($start_time, -1, $end_date);

		// Bans end at midnight in the timezone of the user and not at the current time of day
		$this->assertSame($expected_utc, gmdate('Y-m-d H:i:s', $ban_end->getTimestamp()));
	}

	public function test_get_banned_users()
	{
		$banned_users = $this->ban_manager->get_banned_users();
		$this->assertEquals(
			[
				4	=> 0,
				5	=> 0,
			],
			$banned_users
		);
	}

	public static function data_get_banned_users_email_case(): array
	{
		return [
			['bar@example.org', [4 => 0, 5 => 0]],
			['BAR@EXAMPLE.ORG', [4 => 0, 5 => 0]], // emails of users are stored in lowercase
			['Mixed@Example.ORG', [4 => 0, 6 => 0]], // also matches the exact email
		];
	}

	#[DataProvider('data_get_banned_users_email_case')]
	public function test_get_banned_users_email_case($ban_item, $expected)
	{
		$this->db->sql_query("UPDATE phpbb_bans
			SET ban_item = '" . $this->db->sql_escape($ban_item) . "'
			WHERE ban_id = 5");

		$this->assertEquals($expected, $this->ban_manager->get_banned_users());
	}

	public function test_get_banned_users_own_method()
	{
		global $phpbb_root_path, $phpEx;

		$phpbb_container = new \phpbb_mock_container_builder();
		$ban_type_email = new \phpbb\ban\type\email($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_user = new \phpbb\ban\type\user($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_ip = $this->getMockBuilder(\phpbb\ban\type\ip::class)
			->setConstructorArgs([$this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys'])
			->getMock();
		$ban_type_ip->method('get_banned_users')
			->willReturn([19 => 1234, 20 => 0]);
		$phpbb_container->set('ban.type.email', $ban_type_email);
		$phpbb_container->set('ban.type.user', $ban_type_user);
		$phpbb_container->set('ban.type.ip', $ban_type_ip);
		$collection = new \phpbb\di\service_collection($phpbb_container);
		$collection->add('ban.type.email');
		$collection->add('ban.type.user');
		$collection->add('ban.type.ip');

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');
		$phpbb_log = new \phpbb\log\dummy();

		$ban_manager = new \phpbb\ban\manager($collection, new \phpbb\cache\driver\dummy(), $this->db, $language, $phpbb_log, $user, 'phpbb_bans', 'phpbb_users');

		$this->assertEquals(
			[
				4 => 0,
				5 => 0,
				20 => 0, // 19 is not included as the ban has already expired
			],
			$ban_manager->get_banned_users()
		);

		$ban_type_ip_reflection = new \ReflectionClass($ban_type_ip);
		$get_excluded_reflection = $ban_type_ip_reflection->getMethod('get_excluded');
		$this->assertFalse($get_excluded_reflection->invoke($ban_type_ip));
	}

	protected function get_ban_manager_with_ip_banned_users(array $ip_banned_users): \phpbb\ban\manager
	{
		global $phpbb_root_path, $phpEx;

		$phpbb_container = new \phpbb_mock_container_builder();
		$ban_type_email = new \phpbb\ban\type\email($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_user = new \phpbb\ban\type\user($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_ip = $this->getMockBuilder(\phpbb\ban\type\ip::class)
			->setConstructorArgs([$this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys'])
			->getMock();
		$ban_type_ip->method('get_type')
			->willReturn('ip');
		$ban_type_ip->method('get_banned_users')
			->willReturn($ip_banned_users);
		$phpbb_container->set('ban.type.email', $ban_type_email);
		$phpbb_container->set('ban.type.user', $ban_type_user);
		$phpbb_container->set('ban.type.ip', $ban_type_ip);
		$collection = new \phpbb\di\service_collection($phpbb_container);
		$collection->add('ban.type.email');
		$collection->add('ban.type.user');
		$collection->add('ban.type.ip');

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');

		return new \phpbb\ban\manager($collection, new \phpbb\cache\driver\dummy(), $this->db, $language, new \phpbb\log\dummy(), $user, 'phpbb_bans', 'phpbb_users');
	}

	public function test_get_banned_users_permanent_overrides_temporary()
	{
		$future_end = time() + 86400;

		// Temporary user ban for user 3, permanent IP ban for user 3
		$this->db->sql_query('INSERT INTO phpbb_bans ' . $this->db->sql_build_array('INSERT', [
			'ban_userid'			=> 3,
			'ban_mode'				=> 'user',
			'ban_item'				=> '3',
			'ban_start'				=> 1111,
			'ban_end'				=> $future_end,
			'ban_reason'			=> 'temporary',
			'ban_reason_display'	=> '',
		]));

		// Permanent IP ban for user 3, temporary IP ban for permanently banned user 4
		$ban_manager = $this->get_ban_manager_with_ip_banned_users([3 => 0, 4 => $future_end]);

		$banned_users = $ban_manager->get_banned_users();
		$this->assertSame(0, $banned_users[3]);
		$this->assertSame(0, $banned_users[4]);
	}

	public function test_get_banned_users_ignores_expired()
	{
		$this->db->sql_query('INSERT INTO phpbb_bans ' . $this->db->sql_build_array('INSERT', [
			'ban_userid'			=> 3,
			'ban_mode'				=> 'user',
			'ban_item'				=> '3',
			'ban_start'				=> 1111,
			'ban_end'				=> 1234,
			'ban_reason'			=> 'expired',
			'ban_reason_display'	=> '',
		]));

		$ban_manager = $this->get_ban_manager_with_ip_banned_users([19 => 1234, 20 => 0]);

		$this->assertEquals([
			4	=> 0,
			5	=> 0,
			20	=> 0,
		], $ban_manager->get_banned_users());
	}

	public function test_ban_empty_ban_items()
	{
		global $phpbb_root_path, $phpEx;

		$phpbb_container = new \phpbb_mock_container_builder();
		$ban_type_email = new \phpbb\ban\type\email($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_user = new \phpbb\ban\type\user($this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys');
		$ban_type_ip = $this->getMockBuilder(\phpbb\ban\type\ip::class)
			->setConstructorArgs([$this->db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys'])
			->getMock();
		$ban_type_ip->method('prepare_for_storage')
			->willReturn([]);
		$ban_type_ip->method('get_type')
			->willReturn('ip');
		$phpbb_container->set('ban.type.email', $ban_type_email);
		$phpbb_container->set('ban.type.user', $ban_type_user);
		$phpbb_container->set('ban.type.ip', $ban_type_ip);
		$collection = new \phpbb\di\service_collection($phpbb_container);
		$collection->add('ban.type.email');
		$collection->add('ban.type.user');
		$collection->add('ban.type.ip');

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');
		$phpbb_log = new \phpbb\log\dummy();

		$ban_manager = new \phpbb\ban\manager($collection, new \phpbb\cache\driver\dummy(), $this->db, $language, $phpbb_log, $user, 'phpbb_bans', 'phpbb_users');

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$this->assertFalse($ban_manager->ban(
			'ip',
			['192.168.1.1'],
			$start_time,
			$end_time,
			''
		));
	}

	public static function data_test_ban(): array
	{
		return [
			[
				'user',
				['normal_user'],
				1000,
				500, // end before start
				'',
				'',
				false,
				invalid_length_exception::class,
			],
			[
				'foo', // invalid ban type
				['normal_user'],
				1000,
				0, // end before start
				'',
				'',
				false,
				type_not_found_exception::class,
			],
			[
				'user',
				[], // empty user list
				1000,
				0,
				'',
				'',
				false,
				no_valid_users_exception::class,
			],
			[
				'user',
				['founder'], // user same as current user
				1000,
				0,
				'',
				'',
				false,
				no_valid_users_exception::class,
			],
			[
				'user',
				['normal_user'],
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'user',
				['normal_u*'],
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'ip',
				[],
				1000,
				0,
				'',
				'',
				false,
				no_valid_ips_exception::class,
			],
			[
				'ip',
				['192.168.I.1'], // invalid IP
				1000,
				0,
				'',
				'',
				false,
				no_valid_ips_exception::class,
			],
			[
				'ip',
				['192.168.1.1'],
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'email',
				['this_is_not_an_email'],
				1000,
				0,
				'',
				'',
				false,
				no_valid_emails_exception::class
			],
			[
				'email',
				['test@example.com'],
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'email',
				['*@foo.bar'],
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'email',
				['test@example.com', str_repeat('a', 100) . '@example.com'], // one email too long, shouldn't cause any issues though
				1000,
				0,
				'',
				'',
				true,
			],
			[
				'email',
				['ADMIN@Foo.Bar'], // email of founder in different case
				1000,
				0,
				'',
				'',
				false,
				no_valid_emails_exception::class
			],
		];
	}

	protected function ban_until(string $end_date): int
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(time());
		$end_time = $this->ban_manager->get_ban_end($start_time, -1, $end_date);

		$this->assertTrue($this->ban_manager->ban('ip', ['10.11.12.13'], $start_time, $end_time, 'reason'));

		$sql = "SELECT ban_end
			FROM phpbb_bans
			WHERE ban_item = '10.11.12.13'";
		$result = $this->db->sql_query($sql);
		$ban_end = (int) $this->db->sql_fetchfield('ban_end');
		$this->db->sql_freeresult($result);

		return $ban_end;
	}

	public function test_ban_end_date()
	{
		$end_date = date('Y-m-d', strtotime('+30 days'));

		$this->assertEquals($end_date, date('Y-m-d', $this->ban_until($end_date)));
	}

	public static function data_ban_end_passed(): array
	{
		return [
			'date in the past'			=> [-1, '2030-01-14'],
			'start of the current day'	=> [-1, '2030-01-15'],
			'negative length'			=> [-5, ''],
		];
	}

	#[DataProvider('data_ban_end_passed')]
	public function test_ban_end_passed($length, $end_date)
	{
		$this->expectException(invalid_length_exception::class);
		$this->expectExceptionMessage('BAN_END_PASSED');

		$this->ban_manager->get_ban_end(new \DateTime('2030-01-15 15:30:45 UTC'), $length, $end_date);
	}

	public function test_ban_end_next_day()
	{
		$ban_end = $this->ban_manager->get_ban_end(new \DateTime('2030-01-15 15:30:45 UTC'), -1, '2030-01-16');

		$this->assertSame('2030-01-16 00:00:00', gmdate('Y-m-d H:i:s', $ban_end->getTimestamp()));
	}

	public static function data_ban_invalid_end(): array
	{
		return [
			'end before start'				=> ['2030-01-15 15:30:45', '2030-01-15 15:30:44', 'BAN_END_PASSED'],
			'end equals start'				=> ['2030-01-15 15:30:45', '2030-01-15 15:30:45', 'BAN_END_PASSED'],
			'end in same second'			=> ['2030-01-15 15:30:45.1', '2030-01-15 15:30:45.9', 'BAN_END_PASSED'],
			'end exceeds 32-bit timestamp'	=> ['2030-01-15 15:30:45', '2038-01-19 03:14:08', 'LENGTH_BAN_INVALID'],
		];
	}

	#[DataProvider('data_ban_invalid_end')]
	public function test_ban_invalid_end($start, $end, $expected_message)
	{
		$this->expectException(invalid_length_exception::class);
		$this->expectExceptionMessage($expected_message);

		$utc = new \DateTimeZone('UTC');
		$this->ban_manager->ban('ip', ['10.11.12.13'], new \DateTime($start, $utc), new \DateTime($end, $utc), '');
	}

	public static function data_ban_valid_end(): array
	{
		return [
			'next second'				=> ['2030-01-15 15:30:45.9', '2030-01-15 15:30:46'],
			'maximum 32-bit timestamp'	=> ['2030-01-15 15:30:45', '2038-01-19 03:14:07'],
		];
	}

	#[DataProvider('data_ban_valid_end')]
	public function test_ban_valid_end($start, $end)
	{
		$utc = new \DateTimeZone('UTC');
		$this->assertTrue($this->ban_manager->ban('ip', ['10.11.12.13'], new \DateTime($start, $utc), new \DateTime($end, $utc), ''));
	}

	protected function get_ban_manager_with_log_mock(array &$log_entries, ?\phpbb\cache\driver\driver_interface $cache = null): \phpbb\ban\manager
	{
		global $phpbb_root_path, $phpEx;

		$collection = new \phpbb\di\service_collection($this->phpbb_container);
		$collection->add('ban.type.email');
		$collection->add('ban.type.user');
		$collection->add('ban.type.ip');

		$phpbb_log = $this->createMock(\phpbb\log\log_interface::class);
		$phpbb_log->method('add')
			->willReturnCallback(function ($mode, $user_id, $log_ip, $log_operation, $log_time = false, $additional_data = []) use (&$log_entries) {
				$log_entries[] = [$mode, $log_operation, $additional_data];
				return 1;
			});

		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = new \phpbb\user($language, '\phpbb\datetime');
		$user->data['user_id'] = 2;
		$user->data['user_email'] = 'foo@bar.com';

		return new \phpbb\ban\manager($collection, $cache ?? new \phpbb\cache\driver\dummy(), $this->db, $language, $phpbb_log, $user, 'phpbb_bans', 'phpbb_users');
	}

	public static function data_ban_log_entries(): array
	{
		return [
			'user' => [
				'user',
				['normal_user'],
				'normal_user',
				[3 => 'normal_user'],
			],
			'user that does not exist is not logged' => [
				'user',
				['normal_user', 'does_not_exist'],
				'normal_user',
				[3 => 'normal_user'],
			],
			'founder is not logged' => [
				'user',
				['founder', 'normal_user'],
				'normal_user',
				[3 => 'normal_user'],
			],
			'user wildcard is logged as usernames' => [
				'user',
				['*_user'],
				'another_user, ipv6_user, mixed_case_user, normal_user',
				[3 => 'normal_user', 4 => 'ipv6_user', 5 => 'another_user', 6 => 'mixed_case_user'],
			],
			'invalid IPs are not logged' => [
				'ip',
				['192.168.1.*', '10.9.9.1-10.9.9.5', '10.0.0.1', '192.168.2.0/24'],
				'10.0.0.1, 192.168.2.0/24',
				[],
			],
			'invalid email is not logged' => [
				'email',
				['not_an_email', 'bar@example.org'],
				'bar@example.org',
				[5 => 'bar@example.org'],
			],
		];
	}

	#[DataProvider('data_ban_log_entries')]
	public function test_ban_log_entries($mode, $items, $expected_items, $expected_user_notes)
	{
		$log_entries = [];
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries);

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$ban_manager->ban($mode, $items, $start_time, $end_time, 'internal', 'display');

		// The order of the user notes depends on the database
		usort($log_entries, function ($a, $b) {
			return ($a[2]['reportee_id'] ?? 0) <=> ($b[2]['reportee_id'] ?? 0);
		});

		$log_operation = 'LOG_BAN_' . strtoupper($mode);
		$expected = [
			['admin', $log_operation, ['internal', $expected_items]],
			['mod', $log_operation, ['forum_id' => 0, 'topic_id' => 0, 'internal', $expected_items]],
		];
		foreach ($expected_user_notes as $user_id => $expected_note)
		{
			$expected[] = ['user', $log_operation, ['reportee_id' => $user_id, 'internal', $expected_note]];
		}

		$this->assertEquals($expected, $log_entries);
	}

	public static function data_unban_log_entries(): array
	{
		return [
			[
				'user',
				[4],
				[
					['admin', 'LOG_UNBAN_USER', ['ipv6_user']],
					['mod', 'LOG_UNBAN_USER', ['forum_id' => 0, 'topic_id' => 0, 'ipv6_user']],
					['user', 'LOG_UNBAN_USER', ['reportee_id' => 4, 'ipv6_user']],
				],
			],
			[
				'ip',
				[2, 3],
				[
					['admin', 'LOG_UNBAN_IP', ['127.0.0.1, 127.1.1.1']],
					['mod', 'LOG_UNBAN_IP', ['forum_id' => 0, 'topic_id' => 0, '127.0.0.1, 127.1.1.1']],
				],
			],
			[
				'email',
				[5],
				[
					['admin', 'LOG_UNBAN_EMAIL', ['bar@example.org']],
					['mod', 'LOG_UNBAN_EMAIL', ['forum_id' => 0, 'topic_id' => 0, 'bar@example.org']],
				],
			],
		];
	}

	#[DataProvider('data_unban_log_entries')]
	public function test_unban_log_entries($mode, $ban_ids, $expected)
	{
		$log_entries = [];
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries);

		$ban_manager->unban($mode, $ban_ids);

		$this->assertEquals($expected, $log_entries);
	}

	public function test_unban_multiple_users_log_entries()
	{
		$log_entries = [];
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries);

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$ban_manager->ban('user', ['normal_user'], $start_time, $end_time, 'internal');

		$sql = "SELECT ban_id
			FROM phpbb_bans
			WHERE ban_mode = 'user'";
		$result = $this->db->sql_query($sql);
		$ban_ids = array_column($this->db->sql_fetchrowset($result), 'ban_id');
		$this->db->sql_freeresult($result);
		$this->assertCount(2, $ban_ids);

		$log_entries = [];
		$ban_manager->unban('user', $ban_ids);

		// The order of the user notes depends on the database
		usort($log_entries, function ($a, $b) {
			return ($a[2]['reportee_id'] ?? 0) <=> ($b[2]['reportee_id'] ?? 0);
		});

		// Only the admin and moderator logs contain all users
		$this->assertEquals([
			['admin', 'LOG_UNBAN_USER', ['ipv6_user, normal_user']],
			['mod', 'LOG_UNBAN_USER', ['forum_id' => 0, 'topic_id' => 0, 'ipv6_user, normal_user']],
			['user', 'LOG_UNBAN_USER', ['reportee_id' => 3, 'normal_user']],
			['user', 'LOG_UNBAN_USER', ['reportee_id' => 4, 'ipv6_user']],
		], $log_entries);
	}

	public function test_cache_is_cleared_before_logging()
	{
		$log_entries = [];
		$log_count_on_destroy = [];
		$cache = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$cache->method('destroy')
			->willReturnCallback(function ($key) use (&$log_entries, &$log_count_on_destroy) {
				$log_count_on_destroy[$key] = count($log_entries);
			});
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries, $cache);
		$expected = [
			\phpbb\ban\manager::CACHE_KEY_INFO	=> 0,
			\phpbb\ban\manager::CACHE_KEY_USERS	=> 0,
		];

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$ban_manager->ban('user', ['normal_user'], $start_time, $end_time, 'internal');
		$this->assertNotEmpty($log_entries);
		$this->assertSame($expected, $log_count_on_destroy);

		$log_entries = $log_count_on_destroy = [];
		$ban_manager->unban('user', [4]);
		$this->assertNotEmpty($log_entries);
		$this->assertSame($expected, $log_count_on_destroy);
	}

	public function test_email_ban_logs_out_users_case_insensitive()
	{
		$ban_type_email = $this->phpbb_container->get('ban.type.email');
		$ban_type_email->prepare_for_storage(['BAR@EXAMPLE.ORG', 'mixed@example.org']);

		$logged_out_users = $ban_type_email->after_ban(['items' => ['BAR@EXAMPLE.ORG', 'mixed@example.org']]);
		sort($logged_out_users);

		$this->assertEquals([5, 6], $logged_out_users);
	}

	public static function data_ban_logs_out_users(): array
	{
		return [
			['user', 'normal_user', [4, 5]],
			['email', 'bar@example.org', [3, 4]],
			['email', '*@example.org', [3, 4]],
		];
	}

	#[DataProvider('data_ban_logs_out_users')]
	public function test_ban_logs_out_users($mode, $item, $expected_user_ids)
	{
		$this->db->sql_query('DELETE FROM phpbb_sessions');
		$this->db->sql_query('DELETE FROM phpbb_sessions_keys');

		$sessions = $sessions_keys = [];
		foreach ([3, 4, 5] as $user_id)
		{
			$sessions[] = [
				'session_id'		=> md5('session' . $user_id),
				'session_user_id'	=> $user_id,
				'session_ip'		=> '127.0.0.1',
				'session_browser'	=> '',
			];
			$sessions_keys[] = [
				'key_id'	=> md5('key' . $user_id),
				'user_id'	=> $user_id,
				'last_ip'	=> '127.0.0.1',
			];
		}
		$this->db->sql_multi_insert('phpbb_sessions', $sessions);
		$this->db->sql_multi_insert('phpbb_sessions_keys', $sessions_keys);

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$this->assertTrue($this->ban_manager->ban($mode, [$item], $start_time, $end_time, ''));

		// Only sessions and login keys of users that are not banned are kept
		$this->assertEquals($expected_user_ids, $this->get_user_ids('phpbb_sessions', 'session_user_id'));
		$this->assertEquals($expected_user_ids, $this->get_user_ids('phpbb_sessions_keys', 'user_id'));
	}

	protected function get_user_ids(string $table, string $column): array
	{
		$sql = "SELECT $column
			FROM $table
			ORDER BY $column";
		$result = $this->db->sql_query($sql);
		$rows = $this->db->sql_fetchrowset($result);
		$this->db->sql_freeresult($result);

		return array_map('intval', array_column($rows, $column));
	}

	#[DataProvider('data_test_ban')]
	public function test_ban($mode, $items, $start, $end, $reason, $display_reason, $expected, $expected_exception = '')
	{
		if ($expected_exception)
		{
			$this->expectException($expected_exception);
		}

		$start_time = new \DateTime();
		$start_time->setTimestamp($start);
		$end_time = new \DateTime();
		$end_time->setTimestamp($end);

		$ban_return = $this->ban_manager->ban($mode, $items, $start_time, $end_time, $reason, $display_reason);

		$this->assertEquals($expected, $ban_return);
	}

	public static function data_ban_user_wildcard(): array
	{
		return [
			'wildcard ignores bots'				=> [['normal_*'], [3]],
			'bot by exact name'					=> [['normal_bot'], [7]],
			'bot by exact name and wildcard'	=> [['normal_bot', 'normal_*'], [3, 7]],
			'only wildcard is skipped'			=> [['*', 'normal_user'], [3]],
		];
	}

	#[DataProvider('data_ban_user_wildcard')]
	public function test_ban_user_wildcard($items, $expected_user_ids)
	{
		$this->db->sql_query('DELETE FROM phpbb_bans');

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$this->assertTrue($this->ban_manager->ban('user', $items, $start_time, $end_time, ''));

		$this->assertSame($expected_user_ids, $this->get_user_ids('phpbb_bans', 'ban_userid'));
	}

	public static function data_ban_user_wildcard_no_users(): array
	{
		return [
			'only wildcard'			=> ['*'],
			'multiple wildcards'	=> ['***'],
			'only matches bot'		=> ['normal_b*'],
			'only matches guest'	=> ['anonym*'],
			'only matches founder'	=> ['found*'],
		];
	}

	#[DataProvider('data_ban_user_wildcard_no_users')]
	public function test_ban_user_wildcard_no_users($item)
	{
		$this->expectException(no_valid_users_exception::class);
		$this->expectExceptionMessage('NO_USER_SPECIFIED');

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);
		$this->ban_manager->ban('user', [$item], $start_time, $end_time, '');
	}

	public function test_ban_ip_with_whitespace()
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		// Items as passed from the ACP ban form
		$this->assertTrue($this->ban_manager->ban('ip', explode("\n", " 121.122.123.124 \n10.11.12.13\t"), $start_time, $end_time, '', 'because'));

		$this->assertEquals('121.122.123.124', $this->ban_manager->check(['user_ip' => '121.122.123.124'])['item']);
		$this->assertEquals('10.11.12.13', $this->ban_manager->check(['user_ip' => '10.11.12.13'])['item']);
	}

	public static function data_ban_duplicate_items(): array
	{
		return [
			['ip', ['10.11.12.13', '10.11.12.13'], ['10.11.12.13']],
			['ip', ['10.11.12.13', " 10.11.12.13\t", '10.11.12.0/24'], ['10.11.12.0/24', '10.11.12.13']],
			['email', ['first@example.com', 'first@example.com '], ['first@example.com']],
			['email', ['First@Example.com', 'second@example.com', 'first@example.COM'], ['first@example.com', 'second@example.com']],
			['email', ['*@Example.com', '*@example.com'], ['*@example.com']],
		];
	}

	#[DataProvider('data_ban_duplicate_items')]
	public function test_ban_duplicate_items($mode, $items, $expected)
	{
		$this->db->sql_query('DELETE FROM phpbb_bans');

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$this->assertTrue($this->ban_manager->ban($mode, $items, $start_time, $end_time, '', 'because'));
		$this->assertEqualsCanonicalizing($expected, array_column($this->ban_manager->get_bans($mode), 'ban_item'));
	}

	public function test_ban_email_again_in_different_case()
	{
		$this->db->sql_query('DELETE FROM phpbb_bans');

		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$this->assertTrue($this->ban_manager->ban('email', ['First@Example.com'], $start_time, $end_time, '', 'first'));
		$this->assertTrue($this->ban_manager->ban('email', ['first@example.com'], $start_time, $end_time, '', 'second'));

		// The existing ban should have been replaced
		$bans = $this->ban_manager->get_bans('email');
		$this->assertCount(1, $bans);
		$this->assertEquals('first@example.com', $bans[0]['ban_item']);
		$this->assertEquals('second', $bans[0]['ban_reason_display']);

		// Removing it should completely unban the email
		$this->ban_manager->unban('email', [$bans[0]['ban_id']]);
		$this->assertFalse($this->ban_manager->check(['user_email' => 'first@example.com']));
	}

	public static function data_ban_ip_cidr(): array
	{
		return [
			['10.11.12.0/24', '10.11.12.13', true],
			['10.11.12.0/24', '10.11.13.1', false],
			['10.0.0.0/8', '10.200.1.1', true],
			['2001:db8::/32', '2001:db8:1::5', true],
			['2001:db8::/32', 'fd00::1', false],
		];
	}

	#[DataProvider('data_ban_ip_cidr')]
	public function test_ban_ip_cidr($range, $ip, $expected_banned)
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$this->assertTrue($this->ban_manager->ban('ip', [$range], $start_time, $end_time, '', 'because'));
		$this->assertSame($expected_banned, $this->ban_manager->check(['user_ip' => $ip]) !== false);
	}

	public static function data_ban_ip_invalid(): array
	{
		return [
			['10.11.12.0/33'],
			['2001:db8::/129'],
			['10.11.12.0/'],
			['10.11.12.0/abc'],
			['10.11.12/24'],
			['not-an-ip/24'],
			['0.0.0.0/0'],
			['192.168.1.0/0'],
			['192.168.1.0/00'],
			['::/0'],
		];
	}

	#[DataProvider('data_ban_ip_invalid')]
	public function test_ban_ip_invalid($item)
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$this->expectException(no_valid_ips_exception::class);
		$this->ban_manager->ban('ip', [$item], $start_time, $end_time, '', 'because');
	}

	public function test_ban_actual()
	{
		$start_time = new \DateTime();
		$start_time->setTimestamp(1000);
		$end_time = new \DateTime();
		$end_time->setTimestamp(0);

		$ban_return = $this->ban_manager->ban('ip', ['121.122.123.124'], $start_time, $end_time, '', 'because');

		$this->assertTrue($ban_return);

		$this->assertEquals(
			[
				'item'		=> '121.122.123.124',
				'end'		=> 0,
				'reason'	=> 'because',
				'mode'		=> 'ip'
			],
			$this->ban_manager->check(['user_ip' => '121.122.123.124'])
		);
	}

	public static function data_test_unban(): array
	{
		return [
			[
				'does_not_exist',
				[10],
				[],
				type_not_found_exception::class
			],
			[
				'user',
				[4],
				[
					[
						'ban_id' => '4',
						'ban_userid' => '4',
						'ban_item' => '4',
						'ban_start' => '1111',
						'ban_end' => '0',
						'ban_reason' => 'HAHAHA',
						'ban_reason_display' => '1',
						'ban_mode' => 'user',
						'user_id' => '4',
						'username' => 'ipv6_user',
						'username_clean' => 'ipv6_user',
						'label' => 'ipv6_user',
					],
				],
			],
		];
	}

	#[DataProvider('data_test_unban')]
	public function test_unban($mode, $items, $expected, $expected_exception = '')
	{
		if ($expected_exception)
		{
			$this->expectException($expected_exception);
		}

		$before_bans = $this->ban_manager->get_bans($mode);

		$this->ban_manager->unban($mode, $items);

		$after_bans = $this->ban_manager->get_bans($mode);

		$ban_diff = array_diff_assoc($before_bans, count($after_bans) ? $after_bans : []);

		$this->assertEquals($expected, $ban_diff);
	}

	public function test_unban_other_mode()
	{
		$log_entries = [];
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries);

		// Ban ID 4 is a user ban, ban ID 2 an IP ban
		$ban_manager->unban('ip', [2, 4]);

		$this->assertEqualsCanonicalizing(['127.1.1.1', '10.0.0.1/28', '2001:4860:4860::8888/12'], array_column($ban_manager->get_bans('ip'), 'ban_item'));
		$this->assertContains('4', array_column($ban_manager->get_bans('user'), 'ban_item'));
		$this->assertEquals(['admin', 'LOG_UNBAN_IP', ['127.0.0.1']], $log_entries[0]);
	}

	public static function data_unban_no_matching_bans(): array
	{
		return [
			['user', [1234]], // ban does not exist
			['user', [10]], // ban has already expired
			['user', [2]], // ban of other mode
			['ip', [1234]],
			['email', [1234]],
		];
	}

	#[DataProvider('data_unban_no_matching_bans')]
	public function test_unban_no_matching_bans($mode, $items)
	{
		$log_entries = [];
		$ban_manager = $this->get_ban_manager_with_log_mock($log_entries);
		$before_bans = $ban_manager->get_bans($mode);

		$ban_manager->unban($mode, $items);

		$this->assertEquals($before_bans, $ban_manager->get_bans($mode));
		$this->assertEmpty($log_entries);
	}

	public function test_unban_invalid_type()
	{
		$this->expectException(type_not_found_exception::class);

		$this->ban_manager->unban('does_not_exist', []);
	}

	public function test_base_type_methods()
	{
		$ban_type_ip = $this->phpbb_container->get('ban.type.ip');
		$base_type_reflection = new \ReflectionClass(\phpbb\ban\type\base::class);
		$after_unban = $base_type_reflection->getMethod('after_unban');
		$this->assertEquals([], $after_unban->invoke($ban_type_ip, ['items' => ['foo']]));

		$check = $base_type_reflection->getMethod('check');
		$this->assertFalse($check->invoke($ban_type_ip, [], []));
	}

	public static function data_get_ban_message(): array
	{
		return [
			[
				[
					'end'	=> 0,
				],
				'foobar',
				'http://foo.bar',
				'You have been <strong>permanently</strong> banned from this board.<br><br>Please contact the <a href="http://foo.bar">Board Administrator</a> for more information.<br><br><em>BAN_TRIGGERED_BY_FOOBAR</em>',
			],
			[
				[
					'end'	=> 1,
				],
				'foobar',
				'http://foo.bar',
				'You have been banned from this board until <strong></strong>.<br><br>Please contact the <a href="http://foo.bar">Board Administrator</a> for more information.<br><br><em>BAN_TRIGGERED_BY_FOOBAR</em>',
			],
			[
				[
					'end'	=> 1,
					'reason'	=> 'just because',
				],
				'foobar',
				'http://foo.bar',
				'You have been banned from this board until <strong></strong>.<br><br>Please contact the <a href="http://foo.bar">Board Administrator</a> for more information.<br><br>Reason given for ban: <strong>just because</strong><br><br><em>BAN_TRIGGERED_BY_FOOBAR</em>',
			],
		];
	}

	#[DataProvider('data_get_ban_message')]
	public function test_get_ban_message($ban_row, $ban_triggered_by, $contact_link, $expected)
	{
		$this->assertEquals($expected, $this->ban_manager->get_ban_message($ban_row, $ban_triggered_by, $contact_link));
	}

	public function test_get_ban_options_user()
	{
		$foo = $this->ban_manager->get_bans('user');

		$this->assertEquals(
			[
				[
					'ban_id'	=> 4,
					'ban_userid' => '4',
					'ban_mode' => 'user',
					'ban_item' => '4',
					'ban_start' => '1111',
					'ban_end' => '0',
					'ban_reason' => 'HAHAHA',
					'ban_reason_display' => '1',
					'user_id' => '4',
					'username' => 'ipv6_user',
					'username_clean' => 'ipv6_user',
					'label' => 'ipv6_user',
				],
			],
			$foo
		);
	}
}
