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
class phpbb_functional_acp_ban_test extends phpbb_functional_test_case
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->login();
		$this->admin_login();
		$this->add_lang(['acp/ban', 'acp/common']);
	}

	public static function data_ban_error(): array
	{
		return [
			['10.11.12.13', '-1', 'invalid', 'LENGTH_BAN_INVALID'],
			['10.11.12.13', '-1', '', 'LENGTH_BAN_INVALID'],
			['10.11.12.13', '-1', '2045-01-12', 'LENGTH_BAN_INVALID'],
			['10.11.12.13', '-1', '2020-01-01', 'BAN_END_PASSED'],
			['invalid', '0', '', 'NO_VALID_IPS_DEFINED'],
		];
	}

	#[DataProvider('data_ban_error')]
	public function test_ban_error($ban, $ban_length, $ban_length_other, $expected)
	{
		$crawler = self::request('GET', "adm/index.php?i=acp_ban&mode=ip&sid={$this->sid}");
		$form = $crawler->filter('#acp_ban')->selectButton('bansubmit')->form([
			'ban'				=> $ban,
			'banlength'			=> $ban_length,
			'banlengthother'	=> $ban_length_other,
		]);
		$crawler = self::submit($form);

		$this->assertStringContainsString(strip_tags($this->lang($expected)), $crawler->filter('.errorbox')->text());
		$this->assertStringContainsString($this->lang('BACK_TO_PREV'), $crawler->filter('.errorbox')->text());
	}
}
