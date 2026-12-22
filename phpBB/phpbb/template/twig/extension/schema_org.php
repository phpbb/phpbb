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

use phpbb\schema_org\breadcrumb_builder;
use phpbb\schema_org\json_ld_encoder;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

class schema_org extends AbstractExtension
{
	/** @var json_ld_encoder */
	protected $encoder;

	/** @var breadcrumb_builder */
	protected $breadcrumb_builder;

	/**
	 * Constructor
	 *
	 * @param json_ld_encoder $encoder
	 * @param breadcrumb_builder $breadcrumb_builder
	 */
	public function __construct(json_ld_encoder $encoder, breadcrumb_builder $breadcrumb_builder)
	{
		$this->encoder = $encoder;
		$this->breadcrumb_builder = $breadcrumb_builder;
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
	 * Returns a list of functions to add to the existing list.
	 *
	 * @return TwigFunction[] An array of functions
	 */
	public function getFunctions(): array
	{
		return [
			new TwigFunction('schema_org_breadcrumbs', [$this, 'breadcrumbs'], ['is_safe' => ['html']]),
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

	/**
	 * Encode breadcrumb navigation data as a safe BreadcrumbList JSON string.
	 *
	 * @param array $items Breadcrumb items with name and url keys
	 * @param string $board_url Board URL used to make relative URLs absolute
	 * @return string Safe JSON or an empty string if there are no items or encoding fails
	 */
	public function breadcrumbs(array $items, string $board_url = ''): string
	{
		$prepared = [];

		foreach ($items as $item)
		{
			if (!is_array($item))
			{
				continue;
			}

			$name = $this->plain_text($item['name'] ?? '');
			$url = $this->absolute_url((string) ($item['url'] ?? ''), $board_url);

			if ($name === '' || $url === '')
			{
				continue;
			}

			$prepared[] = [
				'name'	=> $name,
				'url'	=> $url,
			];
		}

		if (empty($prepared))
		{
			return '';
		}

		try
		{
			return $this->encoder->encode($this->breadcrumb_builder->build($prepared));
		}
		catch (\JsonException $e)
		{
			return '';
		}
	}

	/**
	 * Convert a breadcrumb name to plain text.
	 *
	 * @param mixed $name Raw name
	 * @return string
	 */
	protected function plain_text($name): string
	{
		$name = trim(html_entity_decode(strip_tags((string) $name), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if (preg_match('//u', $name))
		{
			$name = str_replace("\xC2\xA0", ' ', $name);
			$name = preg_replace('/\s+/u', ' ', $name);
		}

		return trim($name);
	}

	/**
	 * Convert a breadcrumb URL to an absolute URL without session IDs.
	 *
	 * @param string $url Raw URL
	 * @param string $board_url Board URL
	 * @return string
	 */
	protected function absolute_url(string $url, string $board_url): string
	{
		$url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

		if ($url === '')
		{
			return '';
		}

		$url = str_replace('&amp;', '&', $url);
		$parts = parse_url($url);

		if ($parts === false)
		{
			return '';
		}

		$query = '';

		if (isset($parts['query']))
		{
			$params = [];

			foreach (explode('&', $parts['query']) as $param)
			{
				if ($param === '')
				{
					continue;
				}

				$key = strtolower(explode('=', $param, 2)[0]);

				if ($key === 'sid')
				{
					continue;
				}

				$params[] = $param;
			}

			$query = implode('&', $params);
		}

		$fragment = isset($parts['fragment']) ? '#' . $parts['fragment'] : '';
		$board_parts = parse_url($board_url);
		$board_scheme = (isset($board_parts['scheme']) && strtolower($board_parts['scheme']) === 'http') ? 'http' : 'https';
		$board_authority = ($board_parts['host'] ?? '') . (isset($board_parts['port']) ? ':' . $board_parts['port'] : '');

		if (isset($parts['host']))
		{
			$scheme = (isset($parts['scheme']) && in_array(strtolower($parts['scheme']), ['http', 'https'], true)) ? strtolower($parts['scheme']) : $board_scheme;
			$port = isset($parts['port']) ? ':' . $parts['port'] : '';
			$result = $scheme . '://' . $parts['host'] . $port . ($parts['path'] ?? '');
		}
		else if (str_starts_with($url, '/'))
		{
			$result = $board_scheme . '://' . $board_authority . ($parts['path'] ?? $url);
		}
		else
		{
			$path = preg_replace('#^\./#', '', $parts['path'] ?? $url);
			$result = rtrim($board_url, '/') . '/' . ltrim($path, '/');
		}

		if ($query !== '')
		{
			$result .= '?' . $query;
		}

		return $result . $fragment;
	}
}
