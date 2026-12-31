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

use phpbb\config\config;
use phpbb\extension\manager;
use phpbb\finder\finder;
use phpbb\language\language;
use phpbb\module\language_loader;
use Symfony\Component\DependencyInjection\ContainerInterface;

require_once __DIR__ . '/../../phpBB/includes/functions_module.php';

class phpbb_module_language_loader_test extends phpbb_test_case
{
	public function test_load_single_language_when_user_and_default_are_english(): void
	{
		$config = new config(['default_lang' => 'en']);

		$language = $this->createMock(language::class);
		$language->method('get_used_language')->willReturn('en');

		$loaded = [];
		$language->method('add_lang')->willReturnCallback(function ($component, $ext_name = null) use (&$loaded) {
			$loaded[] = [$component, $ext_name];
		});

		$finder = $this->createMock(finder::class);
		$finder->expects($this->once())->method('prefix')->with('info_acp_')->willReturnSelf();
		$finder->expects($this->once())->method('suffix')->with('.php')->willReturnSelf();
		$finder->expects($this->once())->method('extension_directory')->with('/language/en')->willReturnSelf();
		$finder->expects($this->once())->method('core_path')->with('language/en/mods/')->willReturnSelf();
		$finder->expects($this->once())->method('find')->willReturn([
			'ext/vendor/foo/language/en/info_acp_ext.php'	=> 'vendor/foo',
			'language/en/mods/info_acp_core.php'			=> '/',
		]);

		$ext_manager = $this->createMock(manager::class);
		$ext_manager->expects($this->once())->method('get_finder')->willReturn($finder);

		$loader = new language_loader($config, $language, $ext_manager, 'php');
		$loader->load('ACP');

		$this->assertSame([
			['ext/vendor/foo/language/en/info_acp_ext.php', 'vendor/foo'],
			['language/en/mods/info_acp_core.php', null],
		], $loaded);
	}

	public function test_load_fallback_order_english_default_user(): void
	{
		$config = new config(['default_lang' => 'es']);

		$language = $this->createMock(language::class);
		$language->method('get_used_language')->willReturn('fr');

		$loaded = [];
		$language->method('add_lang')->willReturnCallback(function ($component, $ext_name = null) use (&$loaded) {
			$loaded[] = [$component, $ext_name];
		});

		$queried_dirs = [];
		$current_dir = '';
		$finder = $this->createMock(finder::class);
		$finder->method('prefix')->willReturnSelf();
		$finder->method('suffix')->willReturnSelf();
		$finder->method('extension_directory')->willReturnCallback(function ($dir) use (&$current_dir, &$queried_dirs, $finder) {
			$current_dir = $dir;
			$queried_dirs[] = $dir;
			return $finder;
		});
		$finder->method('core_path')->willReturnSelf();
		$finder->method('find')->willReturnCallback(function () use (&$current_dir) {
			if ($current_dir === '/language/en')
			{
				return ['ext/vendor/a/language/en/info_mcp_en.php' => 'vendor/a'];
			}
			if ($current_dir === '/language/es')
			{
				return ['ext/vendor/b/language/es/info_mcp_es.php' => 'vendor/b'];
			}
			if ($current_dir === '/language/fr')
			{
				return ['language/fr/mods/info_mcp_fr.php' => '/'];
			}
			return [];
		});

		$ext_manager = $this->createMock(manager::class);
		$ext_manager->expects($this->once())
			->method('get_finder')
			->willReturn($finder);

		$loader = new language_loader($config, $language, $ext_manager, 'php');
		$loader->load('mcp');

		$this->assertSame(['/language/es', '/language/en', '/language/fr'], $queried_dirs);
		$this->assertSame([
			['ext/vendor/a/language/en/info_mcp_en.php', 'vendor/a'],
			['ext/vendor/b/language/es/info_mcp_es.php', 'vendor/b'],
			['language/fr/mods/info_mcp_fr.php', null],
		], $loaded);
	}

	public function test_p_master_delegates_to_container_service(): void
	{
		global $phpbb_container, $phpbb_root_path;

		$previous_container = $phpbb_container ?? null;
		$previous_root_path = $phpbb_root_path ?? null;
		$phpbb_root_path = __DIR__ . '/../../phpBB/';

		try
		{
			$loader = $this->createMock(language_loader::class);
			$loader->expects($this->once())
				->method('load')
				->with('ucp');

			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')
				->with('module.language_loader')
				->willReturn($loader);

			$phpbb_container = $container;

			$master = new p_master();
			$master->add_mod_info('ucp');
		}
		finally
		{
			$phpbb_container = $previous_container;
			$phpbb_root_path = $previous_root_path;
		}
	}
}
