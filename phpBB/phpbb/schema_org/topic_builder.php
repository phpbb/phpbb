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
* Builds schema.org DiscussionForumPosting data from prepared topic data.
*/
class topic_builder
{
	/**
	* Build DiscussionForumPosting schema.org data.
	*
	* @param array $topic Prepared topic data
	* @param array $comments Prepared visible comment data
	* @return array
	*/
	public function build(array $topic, array $comments = []): array
	{
		$is_first_page = !empty($topic['is_first_page']);

		$data = [
			'@context'	=> 'https://schema.org',
			'@type'		=> 'DiscussionForumPosting',
		];

		if ($is_first_page && !empty($topic['page_url']))
		{
			$data['mainEntityOfPage'] = $topic['page_url'];
		}

		$data['url'] = $topic['url'];
		$data['headline'] = $topic['headline'];
		$data['datePublished'] = gmdate(DATE_RFC3339, (int) $topic['date_published']);

		if (!empty($topic['date_modified']) && (int) $topic['date_modified'] > (int) $topic['date_published'])
		{
			$data['dateModified'] = gmdate(DATE_RFC3339, (int) $topic['date_modified']);
		}

		$data['author'] = [
			'@type'	=> 'Person',
			'name'	=> $topic['author_name'],
		];

		if (!empty($topic['author_url']))
		{
			$data['author']['url'] = $topic['author_url'];
		}

		if ($is_first_page && isset($topic['text']))
		{
			$text = trim((string) $topic['text']);

			if ($text !== '')
			{
				$data['text'] = $text;
			}
		}

		$comment_count = max(0, (int) ($topic['comment_count'] ?? 0));

		if ($comment_count > 0)
		{
			$data['commentCount'] = $comment_count;
		}

		$schema_comments = [];

		foreach ($comments as $comment)
		{
			$text = isset($comment['text']) ? trim((string) $comment['text']) : '';

			if ($text === '')
			{
				continue;
			}

			$comment_data = [
				'@type'			=> 'Comment',
				'url'			=> $comment['url'],
				'author'		=> [
					'@type'	=> 'Person',
					'name'	=> $comment['author_name'],
				],
				'datePublished'	=> gmdate(DATE_RFC3339, (int) $comment['date_published']),
			];

			if (!empty($comment['author_url']))
			{
				$comment_data['author']['url'] = $comment['author_url'];
			}

			if (!empty($comment['date_modified']) && (int) $comment['date_modified'] > (int) $comment['date_published'])
			{
				$comment_data['dateModified'] = gmdate(DATE_RFC3339, (int) $comment['date_modified']);
			}

			$comment_data['text'] = $text;
			$schema_comments[] = $comment_data;
		}

		if (!empty($schema_comments))
		{
			$data['comment'] = $schema_comments;
		}

		return $data;
	}
}
