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

namespace phpbb\tests\unit\ban;

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../phpBB/includes/functions_content.php';

class log_subscriber_test extends \phpbb_database_test_case
{
	/** @var \phpbb\ban\manager */
	protected $ban_manager;

	/** @var \phpbb\language\language */
	protected $language;

	/** @var \phpbb\log\log */
	protected $log;

	/** @var \phpbb\user */
	protected $user;

	protected function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/ban_logs.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		global $auth, $cache, $config, $phpbb_dispatcher, $user, $phpbb_root_path, $phpEx;

		$db = $this->new_dbal();
		$cache = new \phpbb_mock_cache();
		$config = new \phpbb\config\config([]);

		$auth = $this->createMock(\phpbb\auth\auth::class);

		$this->language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$this->language->add_lang('acp/common');

		$user = $this->user = new \phpbb\user($this->language, '\phpbb\datetime');
		$this->user->data['user_id'] = 2;
		$this->user->data['user_email'] = 'admin@foo.bar';
		$this->user->ip = '127.0.0.1';
		$this->user->timezone = new \DateTimeZone('UTC');
		$this->user->date_format = 'Y-m-d H:i';

		// Use the real dispatcher, so the log class triggers the subscriber
		$phpbb_dispatcher = new \phpbb\event\dispatcher();
		$phpbb_dispatcher->addSubscriber(new \phpbb\ban\event\log_subscriber($this->language, $this->user));

		$this->log = new \phpbb\log\log($db, $this->user, $auth, $phpbb_dispatcher, $phpbb_root_path, 'adm/', $phpEx, 'phpbb_log');

		// Do not censor or link anything, this test is about the log text only
		$this->log->set_is_admin(true);

		$phpbb_container = new \phpbb_mock_container_builder();
		$collection = new \phpbb\di\service_collection($phpbb_container);
		foreach (['email', 'ip', 'user'] as $type)
		{
			$class = '\phpbb\ban\type\\' . $type;
			$phpbb_container->set('ban.type.' . $type, new $class($db, 'phpbb_bans', 'phpbb_users', 'phpbb_sessions', 'phpbb_sessions_keys'));
			$collection->add('ban.type.' . $type);
		}

		$this->ban_manager = new \phpbb\ban\manager($collection, new \phpbb\cache\driver\dummy(), $db, $this->language, $this->log, $this->user, 'phpbb_bans', 'phpbb_users');
	}

	/**
	 * Returns the displayed texts of all entries of a log
	 *
	 * @param string	$mode	The log mode
	 *
	 * @return array
	 */
	protected function get_log_texts(string $mode): array
	{
		return array_column($this->log->get_logs($mode, true, 10), 'action');
	}

	public static function data_new_bans(): array
	{
		return [
			'user until'		=> ['user', 'normal_user', 2051222400, '<strong>Banned user</strong> until 2035-01-01 00:00 for reason “<em>spam</em>”<br />» normal_user'],
			'user permanent'	=> ['user', 'normal_user', 0, '<strong>Permanently banned user</strong> for reason “<em>spam</em>”<br />» normal_user'],
			'ip until'			=> ['ip', '192.0.2.1', 2051222400, '<strong>Banned IP</strong> until 2035-01-01 00:00 for reason “<em>spam</em>”<br />» 192.0.2.1'],
			'ip permanent'		=> ['ip', '192.0.2.1', 0, '<strong>Permanently banned IP</strong> for reason “<em>spam</em>”<br />» 192.0.2.1'],
			'email until'		=> ['email', 'spam@example.org', 2051222400, '<strong>Banned email</strong> until 2035-01-01 00:00 for reason “<em>spam</em>”<br />» spam@example.org'],
			'email permanent'	=> ['email', 'spam@example.org', 0, '<strong>Permanently banned email</strong> for reason “<em>spam</em>”<br />» spam@example.org'],
		];
	}

	#[DataProvider('data_new_bans')]
	public function test_new_bans(string $mode, string $item, int $end, string $expected)
	{
		$this->ban_manager->ban($mode, [$item], new \DateTime(), (new \DateTime())->setTimestamp($end), 'spam');

		$this->assertSame([$expected], $this->get_log_texts('admin'));
		$this->assertSame([$expected], $this->get_log_texts('mod'));

		// Only the user bans affect an existing user and add a user note
		$this->assertSame($mode === 'user' ? [$expected] : [], $this->get_log_texts('users'));
	}

	public function test_viewer_timezone()
	{
		$this->ban_manager->ban('user', ['normal_user'], new \DateTime(), (new \DateTime())->setTimestamp(2051222400), 'spam');

		$this->user->timezone = new \DateTimeZone('America/New_York');

		$this->assertStringContainsString('until 2034-12-31 19:00 for', $this->get_log_texts('admin')[0]);
	}

	public static function data_unchanged_entries(): array
	{
		return [
			'user ban without end'	=> ['LOG_BAN_USER', ['spam', 'normal_user'], '<strong>Banned user</strong> for reason “<em>spam</em>”<br />» normal_user'],
			'ip ban without end'	=> ['LOG_BAN_IP', ['spam', '192.0.2.1'], '<strong>Banned IP</strong> for reason “<em>spam</em>”<br />» 192.0.2.1'],
			'email ban without end'	=> ['LOG_BAN_EMAIL', ['spam', 'spam@example.org'], '<strong>Banned email</strong> for reason “<em>spam</em>”<br />» spam@example.org'],
			'custom ban type'		=> ['LOG_BAN_CUSTOM', ['spam', 'item', 2051222400], 'Custom ban: spam, item'],
			'ban without data'		=> ['LOG_BAN_USER', [], '<strong>Banned user</strong> for reason “<em>%1$s</em>”<br />» %2$s'],
			'other log entry'		=> ['LOG_UNBAN_USER', ['normal_user'], '<strong>Unbanned user</strong><br />» normal_user'],
		];
	}

	#[DataProvider('data_unchanged_entries')]
	public function test_unchanged_entries(string $log_operation, array $log_data, string $expected)
	{
		// Add the string of a ban type which has no strings for the ban end
		$lang = new \ReflectionProperty($this->language, 'lang');
		$lang->setValue($this->language, $lang->getValue($this->language) + ['LOG_BAN_CUSTOM' => 'Custom ban: %1$s, %2$s']);

		$this->log->add('admin', 2, '127.0.0.1', $log_operation, false, $log_data);

		$this->assertSame([$expected], $this->get_log_texts('admin'));
	}
}
