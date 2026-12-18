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

class phpbb_schema_org_twig_extension_test extends phpbb_test_case
{
	protected function get_environment(): \Twig\Environment
	{
		$twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader([
			'jsonld'	=> '<script type="application/ld+json">{{ data|schema_org_json }}</script>',
			'crumbs'	=> '<script type="application/ld+json">{{ schema_org_breadcrumbs(items, board_url) }}</script>',
		]), ['autoescape' => 'html']);

		$twig->addExtension(new \phpbb\template\twig\extension\schema_org(
			new \phpbb\schema_org\json_ld_encoder,
			new \phpbb\schema_org\breadcrumb_builder
		));

		return $twig;
	}

	public function test_filter_outputs_safe_json()
	{
		$data = [
			'@context'	=> 'https://schema.org',
			'@type'		=> 'WebPage',
			'name'		=> 'Tom & "Jerry" </script>',
		];

		$html = $this->get_environment()->render('jsonld', ['data' => $data]);

		$this->assertSame(1, substr_count($html, '</script>'));
		$this->assertSame(1, substr_count($html, '<script'));
		$this->assertStringContainsString('\u0026', $html);
		$this->assertStringContainsString('\u0022', $html);
		$this->assertStringContainsString('\u003C', $html);

		$json = trim(substr($html, strlen('<script type="application/ld+json">'), -strlen('</script>')));
		$this->assertSame($data, json_decode($json, true));
	}

	public function test_filter_returns_empty_string_on_invalid_data()
	{
		$twig = $this->get_environment();

		$html = $twig->render('jsonld', ['data' => ['name' => "\xB1\x31"]]);
		$this->assertSame('<script type="application/ld+json"></script>', $html);

		$html = $twig->render('jsonld', ['data' => 'not an array']);
		$this->assertSame('<script type="application/ld+json"></script>', $html);
	}

	public function test_breadcrumbs_normalizes_names_and_urls()
	{
		$html = $this->get_environment()->render('crumbs', [
			'board_url'	=> 'http://example.com/forum/',
			'items'		=> [
				[
					'name'	=> ' Board &amp; <b>index</b> ',
					'url'	=> './index.php?sid=secret',
				],
				[
					'name'	=> 'Forum',
					'url'	=> 'viewforum.php?f=2&amp;sid=secret',
				],
				[
					'name'	=> 'Topic',
					'url'	=> '/viewtopic.php?t=10&start=10',
				],
				[
					'name'	=> 'External',
					'url'	=> '//other.example/path',
				],
				[
					'name'	=> 'Empty URL',
					'url'	=> '',
				],
			],
		]);

		$json = trim(substr($html, strlen('<script type="application/ld+json">'), -strlen('</script>')));
		$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame('BreadcrumbList', $data['@type']);
		$this->assertCount(4, $data['itemListElement']);
		$this->assertSame('Board & index', $data['itemListElement'][0]['name']);
		$this->assertSame('http://example.com/forum/index.php', $data['itemListElement'][0]['item']);
		$this->assertSame('http://example.com/forum/viewforum.php?f=2', $data['itemListElement'][1]['item']);
		$this->assertSame('http://example.com/viewtopic.php?t=10&start=10', $data['itemListElement'][2]['item']);
		$this->assertSame('http://other.example/path', $data['itemListElement'][3]['item']);
		$this->assertSame([1, 2, 3, 4], array_column($data['itemListElement'], 'position'));
	}

	public function test_breadcrumbs_returns_empty_string_without_items()
	{
		$twig = $this->get_environment();

		$html = $twig->render('crumbs', [
			'board_url'	=> 'http://example.com/',
			'items'		=> [],
		]);

		$this->assertSame('<script type="application/ld+json"></script>', $html);
	}
}
