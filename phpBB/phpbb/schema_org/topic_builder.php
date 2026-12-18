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

		$images = $this->build_images($topic['images'] ?? []);
		if (!empty($images))
		{
			$data['image'] = $images;
		}

		$videos = $this->build_videos($topic['videos'] ?? []);
		if (!empty($videos))
		{
			$data['video'] = $videos;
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
			$images = $this->build_images($comment['images'] ?? []);
			$videos = $this->build_videos($comment['videos'] ?? []);

			if ($text === '' && empty($images) && empty($videos))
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

			if ($text !== '')
			{
				$comment_data['text'] = $text;
			}

			if (!empty($images))
			{
				$comment_data['image'] = $images;
			}

			if (!empty($videos))
			{
				$comment_data['video'] = $videos;
			}

			$schema_comments[] = $comment_data;
		}

		if (!empty($schema_comments))
		{
			$data['comment'] = $schema_comments;
		}

		return $data;
	}

	/**
	 * Build ImageObject entries from prepared image data.
	 *
	 * @param array $images Prepared images
	 * @return array
	 */
	protected function build_images(array $images): array
	{
		$result = [];

		foreach ($images as $image)
		{
			$url = isset($image['url']) ? trim((string) $image['url']) : '';

			if ($url === '')
			{
				continue;
			}

			$object = [
				'@type'		=> 'ImageObject',
				'contentUrl'	=> $url,
			];

			if (!empty($image['mime_type']))
			{
				$object['encodingFormat'] = (string) $image['mime_type'];
			}

			$result[] = $object;
		}

		return $result;
	}

	/**
	 * Build VideoObject entries from prepared video data.
	 *
	 * @param array $videos Prepared videos
	 * @return array
	 */
	protected function build_videos(array $videos): array
	{
		$result = [];

		foreach ($videos as $video)
		{
			$url = isset($video['url']) ? trim((string) $video['url']) : '';

			if ($url === '')
			{
				continue;
			}

			$object = [
				'@type'		=> 'VideoObject',
				'contentUrl'	=> $url,
			];

			$name = isset($video['name']) ? trim((string) $video['name']) : '';

			if ($name !== '')
			{
				$object['name'] = $name;
			}

			if (!empty($video['mime_type']))
			{
				$object['encodingFormat'] = (string) $video['mime_type'];
			}

			if (!empty($video['upload_date']) && (int) $video['upload_date'] > 0)
			{
				$object['uploadDate'] = gmdate(DATE_RFC3339, (int) $video['upload_date']);
			}

			$result[] = $object;
		}

		return $result;
	}
}
