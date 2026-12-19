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
 * Builds schema.org CollectionPage and ItemList data from prepared collection data.
 */
class collection_builder
{
	/**
	 * Build CollectionPage schema.org data.
	 *
	 * @param array $page Prepared page data
	 * @param array $items Prepared collection items
	 * @return array
	 */
	public function build(array $page, array $items = []): array
	{
		$data = [
			'@context'	=> 'https://schema.org',
			'@type'		=> 'CollectionPage',
		];

		if (!empty($page['url']))
		{
			$data['url'] = $page['url'];
		}

		$name = isset($page['name']) ? trim((string) $page['name']) : '';

		if ($name !== '')
		{
			$data['name'] = $name;
		}

		$list_items = [];
		$position = 1;

		foreach ($items as $item)
		{
			$item_url = isset($item['url']) ? trim((string) $item['url']) : '';
			$item_name = isset($item['name']) ? trim((string) $item['name']) : '';

			if ($item_url === '' || $item_name === '')
			{
				continue;
			}

			$list_items[] = [
				'@type'		=> 'ListItem',
				'position'	=> $position++,
				'url'		=> $item_url,
				'name'		=> $item_name,
			];
		}

		if (!empty($list_items))
		{
			$data['mainEntity'] = [
				'@type'				=> 'ItemList',
				'itemListElement'	=> $list_items,
			];
		}

		return $data;
	}
}
