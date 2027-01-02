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
use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class phpbb_functional_ban_login_test extends phpbb_functional_test_case
{
	private const USERNAME = 'ban-login-user';

	private const USER_EMAIL = 'ban-login-user@example.com';

	/** @var int */
	protected $user_id;

	/** @var int[] */
	protected $ban_ids = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->add_lang('ucp');

		// The user might have been created by a previous test already
		$sql = "SELECT user_id
			FROM phpbb_users
			WHERE username_clean = '" . $this->get_db()->sql_escape(self::USERNAME) . "'";
		$result = $this->get_db()->sql_query($sql);
		$this->user_id = (int) $this->get_db()->sql_fetchfield('user_id');
		$this->get_db()->sql_freeresult($result);

		if (!$this->user_id)
		{
			$this->user_id = (int) $this->create_user(self::USERNAME, self::USER_EMAIL);
		}
	}

	protected function tearDown(): void
	{
		// Other tests would be locked out by a leftover IP ban
		if ($this->ban_ids)
		{
			$this->get_db()->sql_query('DELETE FROM phpbb_bans
				WHERE ' . $this->get_db()->sql_in_set('ban_id', $this->ban_ids));
		}
		$this->purge_cache();

		parent::tearDown();
	}

	public function test_banned_while_logged_in()
	{
		self::login(self::USERNAME);
		$this->ban('user', (string) $this->user_id, $this->user_id);

		// The user should be told about the ban instead of being asked to log in again
		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_USER'), $crawler->filter('#message')->text());
		$this->assertCount(0, $crawler->filter('form#login'));

		// The session is gone, so guests get the login box again
		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertCount(1, $crawler->filter('form#login'));

		// Logging in again results in the ban message
		$crawler = $this->submit_login($crawler, self::USERNAME, self::USERNAME . self::USERNAME);
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_USER'), $crawler->filter('#message')->text());
		$this->assertCount(0, $crawler->filter('form#login'));
	}

	public function test_banned_email()
	{
		self::login(self::USERNAME);
		$this->ban('email', self::USER_EMAIL);

		// The user should be told about the ban instead of being asked to log in again
		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_EMAIL'), $crawler->filter('#message')->text());
		$this->assertCount(0, $crawler->filter('form#login'));

		// The session is gone, so guests get the login box again
		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertCount(1, $crawler->filter('form#login'));

		// Logging in again results in the ban message
		$crawler = $this->submit_login($crawler, self::USERNAME, self::USERNAME . self::USERNAME);
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_EMAIL'), $crawler->filter('#message')->text());
		$this->assertCount(0, $crawler->filter('form#login'));
	}

	public function test_ip_banned_while_logged_in()
	{
		self::login(self::USERNAME);
		$this->ban_client_ip();

		// The user is logged out and gets the login box like any other guest, as founders have to be able to log in
		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertCount(1, $crawler->filter('form#login'));
		$this->assertCount(0, $crawler->filter('#username_logged_in'));

		// Logging in again results in the ban message
		$crawler = $this->submit_login($crawler, self::USERNAME, self::USERNAME . self::USERNAME);
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_IP'), $crawler->filter('#message')->text());

		$crawler = self::request('GET', 'index.php');
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_IP'), $crawler->filter('#message')->text());
	}

	public static function data_founder_login(): array
	{
		return [
			'banned username'	=> ['user'],
			'banned IP'			=> ['ip'],
		];
	}

	#[DataProvider('data_founder_login')]
	public function test_banned_founder_can_login(string $mode)
	{
		self::logout();

		if ($mode === 'user')
		{
			$this->ban('user', '2', 2);
		}
		else
		{
			$this->ban_client_ip();

			// Make sure the ban is in effect for guests
			$crawler = self::request('GET', 'index.php');
			$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_IP'), $crawler->filter('#message')->text());
		}

		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertCount(1, $crawler->filter('form#login'));
		$this->submit_login($crawler, 'admin', 'adminadmin');

		// The founder has to stay logged in on the next page as well
		$crawler = self::request('GET', 'index.php');
		$this->assertCount(0, $crawler->filter('#message'));
		$this->assertStringContainsString('admin', $crawler->filter('#username_logged_in')->text());
	}

	public function test_member_cannot_login_from_banned_ip()
	{
		self::logout();
		$this->ban_client_ip();

		$crawler = self::request('GET', 'ucp.php?mode=login');
		$this->assertCount(1, $crawler->filter('form#login'));

		$crawler = $this->submit_login($crawler, self::USERNAME, self::USERNAME . self::USERNAME);
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_IP'), $crawler->filter('#message')->text());

		$crawler = self::request('GET', 'index.php');
		$this->assertStringContainsString($this->lang('BAN_TRIGGERED_BY_IP'), $crawler->filter('#message')->text());
	}

	private function submit_login($crawler, string $username, string $password)
	{
		$form = $crawler->selectButton($this->lang('LOGIN'))->form([
			'username'	=> $username,
			'password'	=> $password,
		]);

		return self::submit($form);
	}

	private function ban_client_ip(): void
	{
		// Use the address the board sees, which might not be the loopback address
		self::request('GET', 'index.php');
		$sql = "SELECT session_ip
			FROM phpbb_sessions
			WHERE session_id = '" . $this->get_db()->sql_escape($this->get_session_cookie()) . "'";
		$result = $this->get_db()->sql_query($sql);
		$ip = $this->get_db()->sql_fetchfield('session_ip');
		$this->get_db()->sql_freeresult($result);
		$this->assertNotEmpty($ip);

		$this->ban('ip', $ip);
	}

	private function get_session_cookie(): string
	{
		foreach (self::$cookieJar->all() as $cookie)
		{
			if (str_ends_with($cookie->getName(), '_sid'))
			{
				return $cookie->getValue();
			}
		}

		return '';
	}

	private function ban(string $mode, string $item, int $user_id = 0): void
	{
		$sql = 'INSERT INTO phpbb_bans ' . $this->get_db()->sql_build_array('INSERT', [
			'ban_mode'				=> $mode,
			'ban_item'				=> $item,
			'ban_userid'			=> $user_id,
			'ban_start'				=> time(),
			'ban_end'				=> 0,
			'ban_reason'			=> '',
			'ban_reason_display'	=> '',
		]);
		$this->get_db()->sql_query($sql);
		$this->ban_ids[] = (int) $this->get_db()->sql_last_inserted_id();
		$this->purge_cache();
	}
}
