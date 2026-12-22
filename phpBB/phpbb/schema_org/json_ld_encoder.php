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

/**
 * Serializes schema.org data to JSON that is safe to embed in a script element.
 */
class json_ld_encoder
{
	const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

	/**
	 * Encode schema.org data as JSON.
	 *
	 * The returned string is safe to place between <script type="application/ld+json">
	 * tags. It does not contain the script tag itself.
	 *
	 * @param array $data Schema.org data
	 * @return string JSON string
	 * @throws \JsonException If the data cannot be encoded
	 */
	public function encode(array $data): string
	{
		return json_encode($data, self::JSON_FLAGS);
	}
}
