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
 * Builds schema.org BreadcrumbList data from prepared breadcrumb data.
 */
class breadcrumb_builder
{
	/**
	 * Build BreadcrumbList schema.org data.
	 *
	 * @param array $items Prepared breadcrumb items
	 * @return array
	 */
	public function build(array $items): array
	{
		$data = [
			'@context'	=> 'https://schema.org',
			'@type'		=> 'BreadcrumbList',
		];

		$list_items = [];
		$position = 1;

		foreach ($items as $item)
		{
			$name = isset($item['name']) ? trim((string) $item['name']) : '';
			$url = isset($item['url']) ? trim((string) $item['url']) : '';

			if ($name === '' || $url === '')
			{
				continue;
			}

			$list_items[] = [
				'@type'		=> 'ListItem',
				'position'	=> $position++,
				'name'		=> $name,
				'item'		=> $url,
			];
		}

		if (!empty($list_items))
		{
			$data['itemListElement'] = $list_items;
		}

		return $data;
	}
}
