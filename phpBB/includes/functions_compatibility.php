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
* @ignore
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

/**
 * Parse cfg file
 * @param string $filename
 * @param bool|array $lines
 * @return array
 *
 * @deprecated 4.0.0-a1 (To be removed: 5.0.0)
 */
function parse_cfg_file($filename, $lines = false)
{
	$parsed_items = array();

	if ($lines === false)
	{
		$lines = file($filename);
	}

	foreach ($lines as $line)
	{
		$line = trim($line);

		if (!$line || $line[0] == '#' || ($delim_pos = strpos($line, '=')) === false)
		{
			continue;
		}

		// Determine first occurrence, since in values the equal sign is allowed
		$key = htmlspecialchars(strtolower(trim(substr($line, 0, $delim_pos))), ENT_COMPAT);
		$value = trim(substr($line, $delim_pos + 1));

		if (in_array($value, array('off', 'false', '0')))
		{
			$value = false;
		}
		else if (in_array($value, array('on', 'true', '1')))
		{
			$value = true;
		}
		else if (!trim($value))
		{
			$value = '';
		}
		else if (($value[0] == "'" && $value[strlen($value) - 1] == "'") || ($value[0] == '"' && $value[strlen($value) - 1] == '"'))
		{
			$value = htmlspecialchars(substr($value, 1, strlen($value) - 2), ENT_COMPAT);
		}
		else
		{
			$value = htmlspecialchars($value, ENT_COMPAT);
		}

		$parsed_items[$key] = $value;
	}

	if (isset($parsed_items['parent']) && isset($parsed_items['name']) && $parsed_items['parent'] == $parsed_items['name'])
	{
		unset($parsed_items['parent']);
	}

	return $parsed_items;
}

/**
* UTF-8 aware alternative to strrpos
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_strrpos() instead
* @ignore
*/
function utf8_strrpos($str, $needle, $offset = null)
{
	return mb_strrpos($str, $needle, $offset ?? 0, 'UTF-8');
}

/**
* UTF-8 aware alternative to strpos
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_strpos() instead
* @ignore
*/
function utf8_strpos($str, $needle, $offset = null)
{
	return mb_strpos($str, $needle, $offset ?? 0, 'UTF-8');
}

/**
* UTF-8 aware alternative to stripos
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_stripos() instead
* @ignore
*/
function utf8_stripos($str, $needle, $offset = null)
{
	return mb_stripos($str, $needle, $offset ?? 0, 'UTF-8');
}

/**
* UTF-8 aware alternative to strtolower
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_strtolower() instead
* @ignore
*/
function utf8_strtolower($str)
{
	return mb_strtolower($str, 'UTF-8');
}

/**
* UTF-8 aware alternative to strtoupper
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_strtoupper() instead
* @ignore
*/
function utf8_strtoupper($str)
{
	return mb_strtoupper($str, 'UTF-8');
}

/**
* UTF-8 aware alternative to substr
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_substr() instead
* @ignore
*/
function utf8_substr($str, $offset, $length = null)
{
	return mb_substr($str, $offset, $length, 'UTF-8');
}

/**
* Return the length (in characters) of a UTF-8 string
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_strlen() instead
* @ignore
*/
function utf8_strlen($text)
{
	return mb_strlen($text, 'UTF-8');
}

/**
* UTF-8 aware alternative to str_split
* Convert a string to an array
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_str_split() instead
* @author Harry Fuecks
* @param string $str UTF-8 encoded
* @param int $split_len number to characters to split string by
* @return array characters in string reverses
*/
function utf8_str_split($str, $split_len = 1)
{
	return mb_str_split($str, $split_len, 'UTF-8');
}

/**
* UTF-8 aware alternative to strspn
* Find length of initial segment matching the mask
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0)
* @author Harry Fuecks
*/
function utf8_strspn($str, $mask, $start = null, $length = null)
{
	if ($start !== null || $length !== null)
	{
		$str = mb_substr($str, $start ?? 0, $length, 'UTF-8');
	}

	preg_match('/^[' . $mask . ']+/u', $str, $matches);

	if (isset($matches[0]))
	{
		return mb_strlen($matches[0], 'UTF-8');
	}

	return 0;
}

/**
* UTF-8 aware alternative to ucfirst
* Make a string's first character uppercase
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_ucfirst() instead
* @author Harry Fuecks
* @param string $str
* @return string with first character as upper case (if applicable)
*/
function utf8_ucfirst($str)
{
	return mb_ucfirst($str, 'UTF-8');
}

/**
* Recode a string to UTF-8
*
* If the encoding is not supported, the string is returned as-is
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_convert_encoding() instead
* @param	string	$string		Original string
* @param	string	$encoding	Original encoding (lowered)
* @return	string				The string, encoded in UTF-8
*/
function utf8_recode($string, $encoding)
{
	$encoding = strtolower($encoding);

	if ($encoding == 'utf-8' || !is_string($string) || empty($string))
	{
		return $string;
	}

	// we force iso-8859-1 to be cp1252
	if ($encoding == 'iso-8859-1')
	{
		$encoding = 'cp1252';
	}
	// convert iso-8859-8-i to iso-8859-8
	else if ($encoding == 'iso-8859-8-i')
	{
		$encoding = 'iso-8859-8';
		$string = hebrev($string);
	}

	// First, try iconv()
	if (function_exists('iconv'))
	{
		$ret = @iconv($encoding, 'utf-8', $string);

		if (!empty($ret))
		{
			return $ret;
		}
	}

	// Try the mbstring extension
	try
	{
		$ret = @mb_convert_encoding($string, 'UTF-8', $encoding);

		if (!empty($ret))
		{
			return $ret;
		}
	}
	catch (\ValueError $e)
	{
	}

	trigger_error('Unknown encoding: ' . $encoding, E_USER_ERROR);
}

/**
 * Replace all UTF-8 chars that are not in ASCII with their NCR
 * using their Numeric Character Reference's Hexadecimal notation.
 *
 * @deprecated 4.0.0-b1 (To be removed: 4.1.0)
 * @param	string	$text		UTF-8 string in NFC
 * @return	string				ASCII string using NCRs for non-ASCII chars
 */
function utf8_encode_ncr($text)
{
	return mb_encode_numericentity($text, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8');
}

/**
 * Callback used in utf8_encode_ncr() and utf8_encode_ucr()
 *
 * Takes a UTF-8 char and replaces it with its NCR. Attention, $m is an array
 *
 * @deprecated 4.0.0-b1 (To be removed: 4.1.0)
 * @param	array	$m			0-based numerically indexed array passed by preg_replace_callback()
 * @return	string				A HTML NCR if the character is valid, or the original string otherwise
 */
function utf8_encode_ncr_callback($m)
{
	return '&#' . mb_ord($m[0], 'UTF-8') . ';';
}

/**
* Converts a UTF-8 char to an NCR
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_ord() instead
* @param string $chr UTF-8 char
* @return int|false UNICODE code point, or false on failure
*/
function utf8_ord($chr)
{
	return mb_ord($chr, 'UTF-8');
}

/**
* Converts an NCR to a UTF-8 char
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use mb_chr() instead
* @param	int		$cp	UNICODE code point
* @return	string|false	UTF-8 char, or false on failure
*/
function utf8_chr($cp)
{
	return mb_chr((int) $cp, 'UTF-8');
}

/**
* Callback used in decode_ncr()
*
* Takes a NCR (in decimal or hexadecimal) and returns a UTF-8 char. Attention, $m is an array.
* It will ignore most of invalid NCRs, but not all!
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0)
* @param	array	$m			0-based numerically indexed array passed by preg_replace_callback()
* @return	string				UTF-8 char
*/
function utf8_decode_ncr_callback($m)
{
	$cp = (strncasecmp($m[1], 'x', 1)) ? $m[1] : hexdec(substr($m[1], 1));

	return (string) mb_chr((int) $cp, 'UTF-8');
}

/**
* Case folds a unicode string
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use \Symfony\Component\String\UnicodeString::folded() instead
* @param	string	$text	text to be case folded
* @param	string	$option	determines how we will fold the cases
* @return	string			case folded text
*/
function utf8_case_fold($text, $option = 'full')
{
	return (new \Symfony\Component\String\UnicodeString((string) $text))->folded(false)->toString();
}

/**
* Takes the input and does a "special" case fold. It does minor normalization
* and returns NFKC compatable text
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use \Symfony\Component\String\UnicodeString::folded() instead
* @param	string	$text	text to be case folded
* @param	string	$option	determines how we will fold the cases
* @return	string			case folded text
*/
function utf8_case_fold_nfkc($text, $option = 'full')
{
	return (new \Symfony\Component\String\UnicodeString((string) $text))->folded()->toString();
}

/**
* Assume the input is NFC:
* Takes the input and does a "special" case fold. It does minor normalization as well.
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use \Symfony\Component\String\UnicodeString::folded(false) instead
* @param	string	$text	text to be case folded
* @param	string	$option	determines how we will fold the cases
* @return	string			case folded text
*/
function utf8_case_fold_nfc($text, $option = 'full')
{
	return (new \Symfony\Component\String\UnicodeString((string) $text))->folded(false)->toString();
}

/**
* wrapper around PHP's native normalizer from intl
* previously a PECL extension, included in the core since PHP 5.3.0
* http://php.net/manual/en/normalizer.normalize.php
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use \Normalizer::normalize() instead
* @param	mixed	$strings	a string or an array of strings to normalize
* @return	mixed				the normalized content, preserving array keys if array given.
*/
function utf8_normalize_nfc($strings)
{
	if (empty($strings))
	{
		return $strings;
	}

	if (is_array($strings))
	{
		return array_map('utf8_normalize_nfc', $strings);
	}

	return Normalizer::isNormalized($strings) ? $strings : (string) Normalizer::normalize($strings);
}

/**
* A wrapper for htmlspecialchars($value, ENT_COMPAT, 'UTF-8')
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use htmlspecialchars($value, ENT_COMPAT, 'UTF-8') instead
*/
function utf8_htmlspecialchars($value)
{
	return htmlspecialchars($value, ENT_COMPAT, 'UTF-8');
}

/**
* Trying to convert returned system message to utf8
*
* PHP assumes such messages are ISO-8859-1 so we'll do that too
* and if it breaks messages we'll blame it on them ;-)
*
* @deprecated 4.0.0-b1 (To be removed: 4.1.0) Use htmlspecialchars() instead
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
