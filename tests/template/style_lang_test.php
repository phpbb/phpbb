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

require_once __DIR__ . '/template_test_case.php';

class phpbb_template_style_lang_test extends phpbb_template_template_test_case
{
	public function test_prosilver_default_has_empty_author_credit()
	{
		$this->template->set_custom_style('prosilver', array(
			$this->test_path . '/style_lang_fixtures',
			'phpBB/styles/prosilver/template',
		));

		$this->run_template(
			'page.html',
			array(
				'T_DEFAULT_LANG_NAME'	=> 'en',
				'T_TEMPLATE_LANG_NAME'	=> 'en',
			),
			array(),
			array(),
			'TOGGLE:|TOP:'
		);
	}

	public static function child_style_lang_data(): array
	{
		return array(
			'english_default_and_user' => array(
				'en',
				'en',
				'CREDIT:ChildStyle by <a href="https://example.com/">Author</a>|TOGGLE:Toggle dark mode|TOP:Back to top',
			),
			'per_key_fallback_user_to_default_to_en' => array(
				'de',
				'pt_br',
				'CREDIT:Estilo ChildStyle por <a href="https://example.com/">Autor</a>|TOGGLE:Dunkelmodus umschalten|TOP:Back to top',
			),
			'missing_user_lang_falls_back_to_board_default_and_en' => array(
				'de',
				'fr',
				'CREDIT:ChildStyle by <a href="https://example.com/">Author</a>|TOGGLE:Dunkelmodus umschalten|TOP:Back to top',
			),
			'missing_user_and_default_lang_falls_back_to_en' => array(
				'es',
				'fr',
				'CREDIT:ChildStyle by <a href="https://example.com/">Author</a>|TOGGLE:Toggle dark mode|TOP:Back to top',
			),
		);
	}

	#[DataProvider('child_style_lang_data')]
	public function test_child_style_lang_fallback($default_lang, $user_lang, $expected)
	{
		$this->template->set_custom_style('child', array(
			$this->test_path . '/style_lang_fixtures',
			$this->test_path . '/style_lang_fixtures/child/template',
			'phpBB/styles/prosilver/template',
		));

		$this->run_template(
			'page.html',
			array(
				'T_DEFAULT_LANG_NAME'	=> $default_lang,
				'T_TEMPLATE_LANG_NAME'	=> $user_lang,
			),
			array(),
			array(),
			$expected
		);
	}
}
