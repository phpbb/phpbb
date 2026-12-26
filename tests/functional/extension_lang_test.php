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
class phpbb_functional_extension_lang_test extends phpbb_functional_test_case
{
	private static $helper;

	protected static $fixtures = array(
		'./',
	);

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		self::$helper = new phpbb_test_case_helpers(__CLASS__);
		self::$helper->copy_ext_fixtures(__DIR__ . '/fixtures/ext/', self::$fixtures);

		self::install_ext('foo/bar');
	}

	public static function tearDownAfterClass(): void
	{
		parent::tearDownAfterClass();

		self::uninstall_ext('foo/bar');
		self::$helper->restore_original_ext_dir();
	}

	public function test_load_extension_lang_globally()
	{
		// The board index, which should contain an overwritten translation
		$crawler = self::request('GET', 'index.php');

		// language from language/en/common.php
		$this->assertStringNotContainsString('Skip to content', $crawler->filter('.skiplink')->text());

		// language from ext/foo/bar/language/en/foo_global.php
		$this->assertStringContainsString('Overwritten by foo', $crawler->filter('.skiplink')->text());
	}

	public function test_auto_include_permission_lang_from_extensions()
	{
		$this->login();
		$this->admin_login();
		$this->add_lang('acp/permissions');

		// User permissions
		$crawler = self::request('GET', 'adm/index.php?i=acp_permissions&icat=16&mode=setting_user_global&sid=' . $this->sid);

		// Select admin
		$form = $crawler->selectButton($this->lang('SUBMIT'))->form();
		$data = array('username[0]' => 'admin');
		$form->setValues($data);
		$crawler = self::submit($form);

		// language from language/en/acp/permissions_phpbb.php
		$this->assertStringContainsString('Can attach files', $crawler->filter('body')->text());

		// language from ext/foo/bar/language/en/permissions_foo.php
		$this->assertStringContainsString('Can view foobar', $crawler->filter('body')->text());
	}
}
