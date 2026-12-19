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
 * Builds schema.org ProfilePage data from prepared profile data.
 */
class profile_builder
{
	/**
	 * Build ProfilePage schema.org data.
	 *
	 * @param array $profile Prepared profile data
	 * @return array
	 */
	public function build(array $profile): array
	{
		$person = [
			'@type'			=> 'Person',
			'name'			=> $profile['name'],
			'url'			=> $profile['url'],
			'identifier'	=> (string) $profile['identifier'],
		];

		if (!empty($profile['image']))
		{
			$person['image'] = $profile['image'];
		}

		if (!empty($profile['post_count']) && (int) $profile['post_count'] > 0)
		{
			$person['agentInteractionStatistic'] = [
				'@type'					=> 'InteractionCounter',
				'interactionType'		=> 'https://schema.org/WriteAction',
				'userInteractionCount'	=> (int) $profile['post_count'],
			];
		}

		$data = [
			'@context'		=> 'https://schema.org',
			'@type'			=> 'ProfilePage',
			'mainEntity'	=> $person,
		];

		if (!empty($profile['date_created']))
		{
			$data['dateCreated'] = gmdate(DATE_RFC3339, (int) $profile['date_created']);
		}

		return $data;
	}
}
