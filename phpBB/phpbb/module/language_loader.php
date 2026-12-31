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

namespace phpbb\module;

use phpbb\config\config;
use phpbb\extension\manager;
use phpbb\language\language;

/**
 * Loads module info language files (info_{class}_*) from core and enabled extensions.
 */
class language_loader
{
	/** @var config */
	protected $config;

	/** @var language */
	protected $language;

	/** @var manager */
	protected $extension_manager;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param config	$config				Config object
	 * @param language	$language			Language object
	 * @param manager	$extension_manager	Extension manager
	 * @param string	$php_ext			PHP file extension
	 */
	public function __construct(config $config, language $language, manager $extension_manager, string $php_ext)
	{
		$this->config = $config;
		$this->language = $language;
		$this->extension_manager = $extension_manager;
		$this->php_ext = $php_ext;
	}

	/**
	 * Add custom module info language files for the given module class (acp, mcp, ucp, ...).
	 *
	 * @param string	$module_class	Module class name
	 *
	 * @return void
	 */
	public function load(string $module_class): void
	{
		$finder = $this->extension_manager->get_finder();
		$default_lang = basename((string) $this->config['default_lang']);
		$user_lang = basename($this->language->get_used_language());
		$prefix = 'info_' . strtolower($module_class) . '_';
		$suffix = '.' . $this->php_ext;

		// We grab the language files from the default, English and user's language.
		// So we can fall back to the other files like we do when using add_lang()
		$default_lang_files = $english_lang_files = $user_lang_files = [];

		// Search for board default language if it's not the user language
		if ($default_lang != $user_lang)
		{
			$default_lang_files = $finder
				->prefix($prefix)
				->suffix($suffix)
				->extension_directory('/language/' . $default_lang)
				->core_path('language/' . $default_lang . '/mods/')
				->find();
		}

		// Search for english, if its not the default or user language
		if ($default_lang != 'en' && $user_lang != 'en')
		{
			$english_lang_files = $finder
				->prefix($prefix)
				->suffix($suffix)
				->extension_directory('/language/en')
				->core_path('language/en/mods/')
				->find();
		}

		// Find files in the user's language
		$user_lang_files = $finder
			->prefix($prefix)
			->suffix($suffix)
			->extension_directory('/language/' . $user_lang)
			->core_path('language/' . $user_lang . '/mods/')
			->find();

		$lang_files = array_merge($english_lang_files, $default_lang_files, $user_lang_files);
		foreach ($lang_files as $lang_file => $ext_name)
		{
			$extension_name = ($ext_name === '/' || $ext_name === '') ? null : $ext_name;
			$this->language->add_lang($lang_file, $extension_name);
		}
	}
}
