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

use PHPUnit\Framework\Attributes\Group;

#[Group('functional')]
class phpbb_functional_acp_users_test extends phpbb_functional_test_case
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->login();
		$this->admin_login();
		$this->add_lang('acp/users');
	}

	public function test_founder_deletion()
	{
		$username = 'founder-account';
		$user_id = $this->create_user($username);
		$this->make_founder($user_id);

		$crawler = self::request('GET', "adm/index.php?i=users&mode=overview&u=$user_id&sid={$this->sid}");
		$form = $crawler->filter('#user_delete')->selectButton($this->lang('SUBMIT'))->form();
		$crawler = self::submit($form);
		$this->assertStringContainsString($this->lang('CANNOT_REMOVE_FOUNDER'), $this->get_content());
	}

	public function test_ban_email_of_founder()
	{
		$this->add_lang('common');

		$sql = 'SELECT user_email
			FROM ' . USERS_TABLE . "
			WHERE username_clean = 'admin'";
		$result = $this->get_db()->sql_query($sql);
		$founder_email = $this->get_db()->sql_fetchfield('user_email');
		$this->get_db()->sql_freeresult($result);

		// Emails of founders can't be banned, also if they are used by another user
		$user_id = $this->create_user('shared-founder-email', $founder_email);

		$crawler = self::request('GET', "adm/index.php?i=users&mode=overview&u=$user_id&sid={$this->sid}");
		$form = $crawler->filter('#user_quick_tools')->selectButton($this->lang('SUBMIT'))->form(['action' => 'banemail']);
		$crawler = self::submit($form);

		$this->assertStringContainsString($this->lang('NO_EMAILS_DEFINED'), $crawler->filter('.errorbox')->text());
		$this->assertStringContainsString($this->lang('BACK_TO_PREV'), $crawler->filter('.errorbox')->text());
	}

	public function test_quick_bans()
	{
		$user_id = $this->create_user('quick-ban-user', 'quick-ban@example.net');

		$sql = 'UPDATE ' . USERS_TABLE . "
			SET user_ip = '192.0.2.10'
			WHERE user_id = " . (int) $user_id;
		$this->get_db()->sql_query($sql);

		$expected_bans = [
			'ip'	=> '192.0.2.10',
			'email'	=> 'quick-ban@example.net',
			'user'	=> (string) $user_id,
		];

		foreach ($expected_bans as $mode => $ban_item)
		{
			$crawler = self::request('GET', "adm/index.php?i=users&mode=overview&u=$user_id&sid={$this->sid}");
			$form = $crawler->filter('#user_quick_tools')->selectButton($this->lang('SUBMIT'))->form(['action' => 'ban' . $mode]);
			$crawler = self::submit($form);
			$this->assertStringContainsString($this->lang('BAN_SUCCESSFUL'), $crawler->filter('.successbox')->text());

			$sql = 'SELECT ban_end
				FROM ' . BANS_TABLE . "
				WHERE ban_mode = '" . $this->get_db()->sql_escape($mode) . "'
					AND ban_item = '" . $this->get_db()->sql_escape($ban_item) . "'";
			$result = $this->get_db()->sql_query($sql);
			$rows = $this->get_db()->sql_fetchrowset($result);
			$this->get_db()->sql_freeresult($result);

			// Bans of the quick tools are permanent
			$this->assertCount(1, $rows);
			$this->assertEquals(0, (int) $rows[0]['ban_end']);
		}
	}

	protected function make_founder($user_id)
	{
		$crawler = self::request('GET', "adm/index.php?i=users&mode=overview&u=$user_id&sid={$this->sid}");
		$form = $crawler->filter('#user_overview')->selectButton($this->lang('SUBMIT'))->form();
		$data = array('user_founder' => '1');
		$form->setValues($data);
		$crawler = self::submit($form);
		$this->assertStringContainsString($this->lang('USER_OVERVIEW_UPDATED'), $this->get_content());
	}
}
