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

namespace phpbb\template\twig\extension;

use phpbb\schema_org\json_ld_encoder;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class schema_org extends AbstractExtension
{
	/** @var json_ld_encoder */
	protected $encoder;

	/**
	* Constructor
	*
	* @param json_ld_encoder $encoder
	*/
	public function __construct(json_ld_encoder $encoder)
	{
		$this->encoder = $encoder;
	}

	/**
	* Get the name of this extension
	*
	* @return string
	*/
	public function getName(): string
	{
		return 'schema_org';
	}

	/**
	* Returns a list of filters to add to the existing list.
	*
	* @return TwigFilter[] An array of filters
	*/
	public function getFilters(): array
	{
		return [
			new TwigFilter('schema_org_json', [$this, 'encode'], ['is_safe' => ['html']]),
		];
	}

	/**
	* Encode schema.org data for embedding in a JSON-LD script element.
	*
	* @param mixed $data Schema.org data
	* @return string Safe JSON or an empty string if encoding fails
	*/
	public function encode($data): string
	{
		if (!is_array($data))
		{
			return '';
		}

		try
		{
			return $this->encoder->encode($data);
		}
		catch (\JsonException $e)
		{
			return '';
		}
	}
}
