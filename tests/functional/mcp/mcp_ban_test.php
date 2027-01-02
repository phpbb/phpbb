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
class phpbb_functional_mcp_ban_test extends phpbb_functional_test_case
{
	public function test_ban_invalid_ip()
	{
		$this->login();
		$this->add_lang(['common', 'acp/ban']);

		$crawler = self::request('GET', "mcp.php?i=ban&mode=ip&sid={$this->sid}");
		$form = $crawler->filter('#mcp_ban')->selectButton('bansubmit')->form(['ban' => 'invalid']);
		$crawler = self::submit($form);

		// Confirm the ban
		$form = $crawler->selectButton('confirm')->form();
		$crawler = self::submit($form);

		$this->assertStringContainsString($this->lang('NO_VALID_IPS_DEFINED'), $crawler->filter('#message')->text());
		$this->assertStringContainsString($this->lang('BACK_TO_PREV'), $crawler->filter('#message')->text());
	}

	protected function get_ip_bans(): array
	{
		$sql = 'SELECT ban_id, ban_item, ban_end
			FROM ' . BANS_TABLE . "
			WHERE ban_mode = 'ip'
				AND " . $this->get_db()->sql_in_set('ban_item', ['192.0.2.1', '198.51.100.0/24']) . '
			ORDER BY ban_item';
		$result = $this->get_db()->sql_query($sql);
		$rows = $this->get_db()->sql_fetchrowset($result);
		$this->get_db()->sql_freeresult($result);

		return $rows;
	}

	public function test_ban_and_unban_ips()
	{
		$this->login();
		$this->add_lang(['common', 'acp/ban']);

		$ban_end = date('Y-m-d', strtotime('+30 days'));

		$crawler = self::request('GET', "mcp.php?i=ban&mode=ip&sid={$this->sid}");
		$form = $crawler->filter('#mcp_ban')->selectButton('bansubmit')->form([
			'ban'				=> "192.0.2.1\n192.0.2.1 \n\n198.51.100.0/24",
			'banlength'			=> '-1',
			'banlengthother'	=> $ban_end,
		]);
		$crawler = self::submit($form);
		$crawler = self::submit($crawler->selectButton('confirm')->form());
		$this->assertStringContainsString($this->lang('BAN_UPDATE_SUCCESSFUL'), $crawler->filter('#message')->text());

		// Every item should have been banned once until the given date
		$bans = $this->get_ip_bans();
		$this->assertEquals(['192.0.2.1', '198.51.100.0/24'], array_column($bans, 'ban_item'));
		foreach ($bans as $ban)
		{
			$this->assertEquals($ban_end, date('Y-m-d', (int) $ban['ban_end']));
		}

		// Remove the bans again
		$crawler = self::request('GET', "mcp.php?i=ban&mode=ip&sid={$this->sid}");
		$form = $crawler->filter('#mcp_ban')->selectButton('unbansubmit')->form();
		$form['unban']->select(array_column($bans, 'ban_id'));
		$crawler = self::submit($form);
		$crawler = self::submit($crawler->selectButton('confirm')->form());
		$this->assertStringContainsString($this->lang('BAN_UPDATE_SUCCESSFUL'), $crawler->filter('#message')->text());

		$this->assertEmpty($this->get_ip_bans());
	}
}
