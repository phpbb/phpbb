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

namespace phpbb\schema_org;

use phpbb\textformatter\parser_interface;
use phpbb\textformatter\utils_interface;

/**
 * Converts formatted post text to plain text for schema.org properties.
 */
class text_converter
{
	/** @var parser_interface */
	protected $parser;

	/** @var utils_interface */
	protected $utils;

	/**
	 * Constructor
	 *
	 * @param parser_interface $parser
	 * @param utils_interface $utils
	 */
	public function __construct(parser_interface $parser, utils_interface $utils)
	{
		$this->parser = $parser;
		$this->utils = $utils;
	}

	/**
	 * Convert stored or raw post text to plain text.
	 *
	 * @param string $text Stored parsed text or raw text
	 * @return string Plain text without BBCode markup or HTML
	 */
	public function convert(string $text): string
	{
		if ($text === '')
		{
			return '';
		}

		$xml = preg_match('#^<[rt][ >]#', $text) ? $text : $this->parser->parse($text);
		$plain_text = $this->utils->clean_formatting($xml);
		$plain_text = str_replace(["\r\n", "\r"], "\n", $plain_text);

		if (preg_match('//u', $plain_text))
		{
			$plain_text = str_replace("\xC2\xA0", ' ', $plain_text);
			$plain_text = preg_replace('/[ \t]+/u', ' ', $plain_text);
			$plain_text = preg_replace('/ *\n */u', "\n", $plain_text);
		}

		return trim($plain_text);
	}
}
