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

class phpbb_help_manager_test extends phpbb_test_case
{
	/** @var \phpbb\help\manager */
	protected $manager;
	/** @var \phpbb\template\template */
	protected $template;
	/** @var \phpbb\language\language */
	protected $language;

	protected function setUp(): void
	{
		$this->template = $this->getMockBuilder('\phpbb\template\template')
			->disableOriginalConstructor()
			->getMock();
		$this->language = $this->getMockBuilder('\phpbb\language\language')
			->disableOriginalConstructor()
			->getMock();

		$this->manager = new \phpbb\help\manager(
			new \phpbb_mock_event_dispatcher(),
			$this->language,
			$this->template
		);
	}

	public static function add_block_data()
	{
		return array(
			array('abc', false, array(), false),
			array('def', true, array(), true),
			array(
				'abc',
				false,
				array(
					'question1' => 'answer1',
					'question2' => 'answer2',
					'question3' => 'answer3',
				),
				false
			),
		);
	}

	/**
	 *
	 * @param string $block_name
	 * @param bool $switch
	 * @param array $questions
	 * @param bool $switch_expected
	 */
	#[DataProvider('add_block_data')]
	public function test_add_block($block_name, $switch, $questions, $switch_expected)
	{
		$question_ary = $question_ary_upper = $template_call_args = [];
		foreach ($questions as $question => $answer)
		{
			$question_ary = array_merge($question_ary, [[$question], [$answer]]);
			$question_ary_upper = array_merge($question_ary_upper, [strtoupper($question), strtoupper($answer)]);
			$template_call_args = array_merge($template_call_args, [['faq_block.faq_row', [
					'FAQ_QUESTION' => strtoupper($question),
					'FAQ_ANSWER' => strtoupper($answer),
				]
			]]);
		}

		$this->language->expects($this->exactly(count($questions)*2 + 1))
			->method('lang')
			->willReturnCallback(fn(string $arg) => strtoupper($arg));

		$expected_calls = [
			['faq_block', [
				'BLOCK_TITLE' => strtoupper($block_name),
				'SWITCH_COLUMN' => $switch_expected,
			]],
			...$template_call_args
		];

		$this->template->expects($this->exactly(count($questions) + 1))
			->method('assign_block_vars')
			->willReturnCallback(function($blockName, $blockVars) use (&$expected_calls) {
				static $call = 0;
				$this->assertEquals($expected_calls[$call][0], $blockName);
				$this->assertEquals($expected_calls[$call][1], $blockVars);
				$call++;
			});

		$this->manager->add_block($block_name, $switch, $questions);

		$this->assertEquals($switch_expected, $this->manager->switched_column());
	}

	public static function add_question_data()
	{
		return array(
			array('question1', 'answer1'),
			array('question2', 'answer2'),
		);
	}

	/**
	 *
	 * @param string $question
	 * @param string $answer
	 */
	#[DataProvider('add_question_data')]
	public function test_add_question($question, $answer)
	{
		$this->language->expects($this->exactly(2))
			->method('lang')
			->willReturnCallback(fn(string $arg) => strtoupper($arg));

		$this->template->expects($this->once())
			->method('assign_block_vars')
			->with('faq_block.faq_row', array(
				'FAQ_QUESTION' => strtoupper($question),
				'FAQ_ANSWER' => strtoupper($answer),
			));

		$this->manager->add_question($question, $answer);
	}

	public function test_add_block_double_switch()
	{
		$block_name = ['abc', 'def'];
		$switch_expected = [true, false];

		$this->language->expects($this->exactly(2))
			->method('lang')
			->willReturnCallback(fn(string $arg) => strtoupper($arg));

		$expected_calls = [
			['faq_block', [
				'BLOCK_TITLE' => strtoupper($block_name[0]),
				'SWITCH_COLUMN' => $switch_expected[0],
			]],
			['faq_block', [
				'BLOCK_TITLE' => strtoupper($block_name[1]),
				'SWITCH_COLUMN' => $switch_expected[1],
			]]
		];

		$this->template->expects($this->exactly(count($expected_calls)))
			->method('assign_block_vars')
			->willReturnCallback(function($blockName, $blockVars) use (&$expected_calls) {
				static $call = 0;
				$this->assertEquals($expected_calls[$call][0], $blockName);
				$this->assertEquals($expected_calls[$call][1], $blockVars);
				$call++;
			});

		$this->manager->add_block($block_name[0], true);
		$this->assertTrue($this->manager->switched_column());

		// Add a second block with switch
		$this->manager->add_block($block_name[1], true);
		$this->assertTrue($this->manager->switched_column());
	}
}
