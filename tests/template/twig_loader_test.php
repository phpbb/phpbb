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

use phpbb\filesystem\helper as filesystem_helper;
use PHPUnit\Framework\Attributes\DataProvider;

class phpbb_template_twig_loader_test extends phpbb_test_case
{
	/** @var \phpbb\template\twig\loader */
	protected $loader;

	/** @var string */
	protected $fixture_path;

	protected function setUp(): void
	{
		parent::setUp();

		$this->fixture_path = __DIR__ . '/loader_fixtures';

		$this->loader = new \phpbb\template\twig\loader([]);
		$this->loader->setPaths($this->fixture_path . '/safe/template');
		$this->loader->setPaths($this->fixture_path . '/safe/template', 'safe_ns');
		$this->loader->addSafeDirectory($this->fixture_path . '/safe');
	}

	public function test_load_normal_and_namespaced_templates()
	{
		$this->assertTrue($this->loader->exists('normal.html'));
		$this->assertTrue($this->loader->exists('@safe_ns/namespaced.html'));

		$this->assertSame('normal', trim($this->loader->getSourceContext('normal.html')->getCode()));
		$this->assertSame('namespaced', trim($this->loader->getSourceContext('@safe_ns/namespaced.html')->getCode()));
	}

	public function test_safe_directory_allows_traversal()
	{
		$expected_path = realpath($this->fixture_path . '/safe/theme/style.css');

		foreach (array('../theme/style.css', '@safe_ns/../theme/style.css') as $name)
		{
			$this->assertTrue($this->loader->exists($name));

			$source = $this->loader->getSourceContext($name);
			$this->assertSame('/* safe */', trim($source->getCode()));
			$this->assertSame($expected_path, $source->getPath());

			$cache_key = $this->loader->getCacheKey($name);
			$this->assertNotSame('', $cache_key);
			$this->assertStringEndsWith('/safe/theme/style.css', str_replace('\\', '/', $cache_key));
		}
	}

	public static function forbidden_template_data(): array
	{
		return array(
			array('../../outside/secret.html'),
			array('../../safe-evil/secret.html'),
			array('@safe_ns/../../safe-evil/secret.html'),
		);
	}

	#[DataProvider('forbidden_template_data')]
	public function test_traversal_outside_safe_directories_is_rejected($name)
	{
		$this->assertFalse($this->loader->exists($name));

		try
		{
			$this->loader->getSourceContext($name);
			$this->fail('Expected LoaderError for ' . $name);
		}
		catch (\Twig\Error\LoaderError $e)
		{
			$this->assertStringContainsString('outside configured directories', $e->getRawMessage());
		}
	}

	public function test_exists_returns_false_for_missing_templates()
	{
		$this->assertFalse($this->loader->exists('missing.html'));
		$this->assertFalse($this->loader->exists('@unknown/missing.html'));
	}

	public function test_add_path_without_check_uses_realpath_when_directory_exists()
	{
		$loader = new \phpbb\template\twig\loader([]);
		$path = $this->fixture_path . '/safe/../safe/template';

		$loader->addPath($path, 'custom', false);

		$this->assertSame(array(filesystem_helper::realpath($path)), $loader->getPaths('custom'));
	}

	public function test_add_path_without_check_keeps_missing_directory_path()
	{
		$loader = new \phpbb\template\twig\loader([]);
		$path = $this->fixture_path . '/missing';

		$loader->addPath($path, 'missing', false);

		$this->assertSame(array($path), $loader->getPaths('missing'));
	}

	public function test_add_path_rejects_missing_directory_when_checked()
	{
		$loader = new \phpbb\template\twig\loader([]);

		$this->expectException(\Twig\Error\LoaderError::class);
		$loader->addPath($this->fixture_path . '/missing');
	}
}
