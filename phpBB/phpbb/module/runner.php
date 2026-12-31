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

use phpbb\language\language;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;

/**
 * Stateless service that loads, instantiates, configures, and executes module classes.
 */
class runner
{
	/** @var language */
	protected $language;

	/** @var request_interface */
	protected $request;

	/** @var template */
	protected $template;

	/** @var user */
	protected $user;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $phpbb_admin_path;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param language			$language			Language service
	 * @param request_interface	$request			Request service
	 * @param template			$template			Template service
	 * @param user				$user				User service
	 * @param string			$phpbb_root_path	phpBB root path
	 * @param string			$adm_relative_path	Relative admin directory path
	 * @param string			$php_ext			PHP file extension
	 */
	public function __construct(
		language $language,
		request_interface $request,
		template $template,
		user $user,
		string $phpbb_root_path,
		string $adm_relative_path,
		string $php_ext
	)
	{
		$this->language = $language;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->phpbb_admin_path = defined('PHPBB_ADMIN_PATH') ? PHPBB_ADMIN_PATH : $phpbb_root_path . $adm_relative_path;
		$this->php_ext = $php_ext;
	}

	/**
	 * Normalise a standalone module name for a given class (e.g. 'board' -> 'acp_board').
	 *
	 * @param string	$module_class
	 * @param string	$module_name
	 *
	 * @return string
	 */
	public function resolve_module_name(string $module_class, string $module_name): string
	{
		if (!class_exists($module_name) && substr($module_name, 0, strlen($module_class) + 1) !== $module_class . '_')
		{
			return $module_class . '_' . $module_name;
		}

		return $module_name;
	}

	/**
	 * Load the module file if needed, instantiate the module class, and configure its style and u_action.
	 *
	 * @param string					$module_class	Module class (acp, mcp, ucp)
	 * @param string					$include_path	Base include directory
	 * @param string					$module_name	Module class/basename
	 * @param string					$module_mode	Active module mode
	 * @param array<string, mixed>|null	$active_row		Optional active row from the built module list
	 * @param object|null				$parent			Optional parent object passed to the module constructor
	 * @param bool|string				$module_url		Optional base URL override (non-admin)
	 *
	 * @return object
	 */
	public function instantiate(
		string $module_class,
		string $include_path,
		string $module_name,
		string $module_mode = '',
		array|null $active_row = null,
		object|null $parent = null,
		bool|string $module_url = false
	): object
	{
		if ($include_path !== '' && substr($include_path, -1) !== '/')
		{
			$include_path .= '/';
		}

		$module_path = $include_path . $module_class;
		$icat = (string) $this->request->variable('icat', '');

		// new modules use the full class names, old ones are always called <type>_<name>, e.g. acp_board
		if (!class_exists($module_name))
		{
			$file_path = "$module_path/$module_name.{$this->php_ext}";
			if (!file_exists($file_path))
			{
				trigger_error($this->language->lang('MODULE_NOT_FIND', $file_path), E_USER_ERROR);
			}

			$this->include_module_file($file_path);

			if (!class_exists($module_name))
			{
				trigger_error($this->language->lang('MODULE_FILE_INCORRECT_CLASS', $file_path, $module_name), E_USER_ERROR);
			}
		}

		$instance = new $module_name($parent);
		$identifier = $this->get_module_identifier($module_name);

		// We pre-define the action parameter we are using all over the place
		if (defined('IN_ADMIN') && $module_url === false)
		{
			/*
			 * If this is an extension module, we'll try to automatically set
			 * the style paths for the extension (the ext author can change them
			 * if necessary).
			 */
			$module_dir = explode('\\', get_class($instance));

			// 0 vendor, 1 extension name, ...
			if (isset($module_dir[1]))
			{
				$module_style_dir = $this->phpbb_root_path . 'ext/' . $module_dir[0] . '/' . $module_dir[1] . '/adm/style';

				if (is_dir($module_style_dir))
				{
					$this->template->set_custom_style(
						[
							[
								'name'		=> 'adm',
								'ext_path'	=> 'adm/style/',
							],
						],
						[
							$module_style_dir,
							$this->phpbb_admin_path . 'style',
							$this->phpbb_root_path . 'styles/all/imgs/',
							$this->phpbb_root_path . 'styles/all/template/',
						]
					);
				}
			}

			// Is first module automatically enabled a duplicate and the category not passed yet?
			if ($icat === '' && $active_row !== null && !empty($active_row['is_duplicate']))
			{
				$icat = (string) $active_row['parent'];
			}

			$u_action = append_sid("{$this->phpbb_admin_path}index.{$this->php_ext}", 'i=' . $identifier)
				. ($icat !== '' ? '&amp;icat=' . $icat : '')
				. "&amp;mode={$module_mode}";
		}
		else
		{
			/*
			 * If this is an extension module, we'll try to automatically set
			 * the style paths for the extension (the ext author can change them
			 * if necessary).
			 */
			$module_dir = explode('\\', get_class($instance));

			// 0 vendor, 1 extension name, ...
			if (isset($module_dir[1]))
			{
				$module_style_dir = 'ext/' . $module_dir[0] . '/' . $module_dir[1] . '/styles';

				if (is_dir($this->phpbb_root_path . $module_style_dir))
				{
					$this->template->set_style([$module_style_dir, 'styles']);
				}
			}

			// If user specified the module url we will use it...
			if ($module_url !== false)
			{
				$base_url = (string) $module_url;
			}
			else
			{
				$page_dir = !empty($this->user->page['page_dir']) ? $this->user->page['page_dir'] . '/' : '';
				$base_url = $this->phpbb_root_path . $page_dir . $this->user->page['page_name'];
			}

			$u_action = append_sid($base_url, 'i=' . $identifier)
				. ($icat !== '' ? '&amp;icat=' . $icat : '')
				. "&amp;mode={$module_mode}";
		}

		// Add url_extra parameter to u_action url
		if ($active_row !== null && !empty($active_row['url_extra']))
		{
			$u_action .= '&amp;' . (string) $active_row['url_extra'];
		}

		$instance->u_action = $u_action;

		// Assign the module path for re-usage
		if (property_exists($instance, 'module_path'))
		{
			$instance->module_path = $module_path . '/';
		}

		return $instance;
	}

	/**
	 * Execute the main() entry point of an instantiated module.
	 *
	 * @param object			$instance
	 * @param string			$module_class
	 * @param string			$module_name
	 * @param bool|string|null	$module_mode
	 *
	 * @return void
	 */
	public function execute(
		object $instance,
		string $module_class,
		string $module_name,
		bool|string|null $module_mode = false
	): void
	{
		$short_name = (string) preg_replace("#^{$module_class}_#", '', $module_name);
		$instance->main($short_name, $module_mode);
	}

	/**
	 * Instantiate and optionally execute a module in a single call.
	 *
	 * @param string					$module_class
	 * @param string					$include_path
	 * @param string					$module_name
	 * @param bool|string|null			$module_mode
	 * @param array<string, mixed>|null	$active_row
	 * @param object|null				$parent
	 * @param bool|string				$module_url
	 * @param bool						$execute_module
	 *
	 * @return object
	 */
	public function run(
		string $module_class,
		string $include_path,
		string $module_name,
		bool|string|null $module_mode = '',
		array|null $active_row = null,
		object|null $parent = null,
		bool|string $module_url = false,
		bool $execute_module = true
	): object
	{
		$instance = $this->instantiate(
			$module_class,
			$include_path,
			$module_name,
			(string) $module_mode,
			$active_row,
			$parent,
			$module_url
		);

		if ($execute_module)
		{
			$this->execute($instance, $module_class, $module_name, $module_mode);
		}

		return $instance;
	}

	/**
	 * Format a module basename for URL query parameters (encoding backslashes as dashes).
	 *
	 * @param string	$basename
	 *
	 * @return string
	 */
	protected function get_module_identifier(string $basename): string
	{
		if (strpos($basename, '\\') === false)
		{
			return $basename;
		}

		return str_replace('\\', '-', $basename);
	}

	/**
	 * Include a legacy module PHP file with standard phpBB path variables in scope.
	 *
	 * @param string	$file_path
	 *
	 * @return void
	 */
	protected function include_module_file(string $file_path): void
	{
		$phpbb_root_path = $this->phpbb_root_path;
		$phpbb_admin_path = $this->phpbb_admin_path;
		$phpEx = $this->php_ext;

		include($file_path);
	}
}
