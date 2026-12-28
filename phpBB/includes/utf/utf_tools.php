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
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

// Enforce ASCII only string handling
setlocale(LC_CTYPE, 'C');

/**
 * UTF-8 portability layer is provided by
 * symfony/polyfill-mbstring, symfony/polyfill-intl-normalizer, symfony/polyfill-php72
 */

/**
* UTF-8 tools
*
* Whenever possible, these functions will try to use PHP's built-in functions or
* extensions, otherwise they will default to custom routines.
*
*/

/**
 * Replace some special UTF-8 chars that are not in ASCII with their UCR.
 * using their Numeric Character Reference's Hexadecimal notation.
 *
 * Doesn't interfere with Japanese or Cyrillic etc.
 * Unicode character visualization will depend on the character support
 * of your web browser and the fonts installed on your system.
 *
 * @see https://en.wikibooks.org/wiki/Unicode/Character_reference/1F000-1FFFF
 *
 * @param	string	$text		UTF-8 string in NFC
 * @return	string				ASCII string using NCR for non-ASCII chars
 */
function utf8_encode_ucr($text)
{
	return mb_encode_numericentity($text, [0x10000, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
}

/**
* Convert Numeric Character References to UTF-8 chars
*
* Notes:
*	- we do not convert NCRs recursively, if you pass &#38;#38; it will return &#38;
*	- we DO NOT check for the existence of the Unicode characters, therefore an entity may be converted to an inexistent codepoint
*
* @param	string	$text		String to convert, encoded in UTF-8 (no normal form required)
* @return	string				UTF-8 string where NCRs have been replaced with the actual chars
*/
function utf8_decode_ncr($text)
{
	if (str_contains($text, '&#X'))
	{
		$text = preg_replace('/&#X([0-9a-fA-F]+;)/', '&#x$1', $text);
	}

	return mb_decode_numericentity($text, [0x0, 0xD7FF, 0, 0x1FFFFF, 0xE000, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
}

/**
* This function is used to generate a "clean" version of a string.
* Clean means that it is a case insensitive form (case folding) and that it is normalized (NFC).
* Additionally a homographs of one character are transformed into one specific character (preferably ASCII
* if it is an ASCII character).
*
* Please be aware that if you change something within this function or within
* functions used here you need to rebuild/update the username_clean column in the users table. And all other
* columns that store a clean string otherwise you will break this functionality.
*
* @param	string	$text	An unclean string, mabye user input (has to be valid UTF-8!)
* @return	string			Cleaned up version of the input string
*/
function utf8_clean_string($text)
{
	global $phpbb_root_path, $phpEx;

	static $homographs = array();
	if (empty($homographs))
	{
		$homographs = include($phpbb_root_path . 'includes/utf/data/confusables.' . $phpEx);
	}

	$text = (new \Symfony\Component\String\UnicodeString((string) $text))->folded()->toString();
	$text = strtr($text, $homographs);
	// Other control characters
	$text = preg_replace('#(?:[\x00-\x1F\x7F]+|(?:\xC2[\x80-\x9F])+)#', '', $text);

	// Collapse multiple spaces to a single one and trim
	return (new \Symfony\Component\String\UnicodeString($text))->collapseWhitespace()->toString();
}

/**
* Trying to convert returned system message to utf8
*
* PHP assumes such messages are ISO-8859-1 so we'll do that too
* and if it breaks messages we'll blame it on them ;-)
*/
function utf8_convert_message($message)
{
	// First of all check if conversion is neded at all, as there is no point
	// in converting ASCII messages from ISO-8859-1 to UTF-8
	if (!preg_match('/[\x80-\xFF]/', $message))
	{
		return htmlspecialchars($message, ENT_COMPAT, 'UTF-8');
	}

	// else we need to convert some part of the message
	return htmlspecialchars(mb_convert_encoding($message, 'UTF-8', 'Windows-1252'), ENT_COMPAT, 'UTF-8');
}

/**
* UTF8-compatible wordwrap replacement
*
* @param	string	$string	The input string
* @param	int		$width	The column width. Defaults to 75.
* @param	string	$break	The line is broken using the optional break parameter. Defaults to '\n'.
* @param	bool	$cut	If the cut is set to TRUE, the string is always wrapped at the specified width. So if you have a word that is larger than the given width, it is broken apart.
*
* @return	string			the given string wrapped at the specified column.
*
*/
function utf8_wordwrap($string, $width = 75, $break = "\n", $cut = false)
{
	return (new \Symfony\Component\String\UnicodeString((string) $string))->wordwrap($width, $break, $cut)->toString();
}

/**
* UTF8-safe basename() function
*
* basename() has some limitations and is dependent on the locale setting
* according to the PHP manual. Therefore we provide our own locale independent
* basename function.
*
* @param string $filename The filename basename() should be applied to
* @return string The basenamed filename
*/
function utf8_basename($filename): string
{
	if (!$filename)
	{
		return '';
	}

	return (new \Symfony\Component\String\UnicodeString((string) $filename))->afterLast(['/', '\\'])->toString();
}
