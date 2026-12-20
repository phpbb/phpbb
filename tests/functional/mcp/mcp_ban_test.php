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

/**
 * @group functional
 */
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
}
