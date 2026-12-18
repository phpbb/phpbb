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
			'jsonld' => '<script type="application/ld+json">{{ data|schema_org_json }}</script>',
		]), ['autoescape' => 'html']);

		$twig->addExtension(new \phpbb\template\twig\extension\schema_org(new \phpbb\schema_org\json_ld_encoder));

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
}
