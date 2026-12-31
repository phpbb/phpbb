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

/**
* @ignore
*/
if (!defined('IN_PHPBB'))
{
	exit;
}

/**
* Class handling all types of 'plugins' (a future term)
*
* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use phpbb\module\* services instead
*/
#[\AllowDynamicProperties]
class p_master
{
	var $p_id;
	var $p_class;
	var $p_name;
	var $p_mode;
	var $p_parent;

	var $module_cache;
	var $module_parents = array();
	var $p_left;
	var $p_right;

	var $include_path = false;
	var $active_module = false;
	var $active_module_row_id = false;
	var $acl_forum_id = false;
	var $module_ary = array();

	/**
	* Constuctor
	* Set module include path
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0)
	*/
	function __construct($include_path = false)
	{
		global $phpbb_root_path;

		$this->include_path = ($include_path !== false) ? $include_path : $phpbb_root_path . 'includes/';

		// Make sure the path ends with /
		if (substr($this->include_path, -1) !== '/')
		{
			$this->include_path .= '/';
		}
	}

	/**
	* Set custom include path for modules
	* Schema for inclusion is include_path . modulebase
	*
	* @param string $include_path include path to be used.
	* @access public
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0)
	*/
	function set_custom_include_path($include_path)
	{
		$this->include_path = $include_path;

		// Make sure the path ends with /
		if (substr($this->include_path, -1) !== '/')
		{
			$this->include_path .= '/';
		}
	}

	/**
	* List modules
	*
	* This creates a list, stored in $this->module_ary of all available
	* modules for the given class (ucp, mcp and acp). Additionally
	* $this->module_y_ary is created with indentation information for
	* displaying the module list appropriately. Only modules for which
	* the user has access rights are included in these lists.
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.repository and module.tree_builder services instead
	*/
	function list_modules($p_class)
	{
		global $phpbb_container;

		$repository = $phpbb_container->get('module.repository');
		$this->p_class = $repository->sanitize_class((string) $p_class);
		$this->module_cache = $repository->get_modules($this->p_class);
		$this->module_parents = $this->module_cache['parents'] + $this->module_parents;

		$rows = $phpbb_container->get('module.tree_builder')->build(
			$this->p_class,
			$this->module_cache,
			(int) $this->acl_forum_id
		);

		foreach ($rows as $module_row)
		{
			$this->module_ary[] = $module_row;
		}

		unset($this->module_cache['modules']);
	}

	/**
	* Check if a certain main module is accessible/loaded
	* By giving the module mode you are able to additionally check for only one mode within the main module
	*
	* @param string $module_basename The module base name, for example logs, reports, main (for the mcp).
	* @param mixed $module_mode The module mode to check. If provided the mode will be checked in addition for presence.
	*
	* @return bool Returns true if module is loaded and accessible, else returns false
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.resolver service instead
	*/
	function loaded($module_basename, $module_mode = false)
	{
		global $phpbb_container;

		return $phpbb_container->get('module.resolver')->is_loaded(
			(string) $this->p_class,
			$this->module_ary,
			(string) $module_basename,
			$module_mode
		);
	}

	/**
	* Check module authorisation.
	*
	* This is a non-static version that uses $this->acl_forum_id
	* for the forum id.
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.auth service instead
	*/
	function module_auth_self($module_auth)
	{
		return self::module_auth($module_auth, $this->acl_forum_id);
	}

	/**
	* Check module authorisation.
	*
	* This is a static version, it must be given $forum_id.
	* See also module_auth_self.
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.auth service instead
	*/
	static function module_auth($module_auth, $forum_id)
	{
		global $phpbb_container;

		return $phpbb_container->get('module.auth')->is_authorized((string) $module_auth, (int) $forum_id);
	}

	/**
	* Set active module
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.resolver service instead
	*/
	function set_active($id = false, $mode = false)
	{
		global $phpbb_container;

		$this->active_module = false;
		$parents = !empty($this->module_parents)
			? $this->module_parents
			: ($this->module_cache['parents'] ?? array());

		$resolved = $phpbb_container->get('module.resolver')->resolve_active(
			(string) $this->p_class,
			$this->module_ary,
			$parents,
			$id,
			$mode
		);

		if ($resolved === null)
		{
			return;
		}

		$item_ary = $resolved['module'];

		$this->p_id						= $item_ary['id'];
		$this->p_parent					= $item_ary['parent'];
		$this->p_name					= $item_ary['name'];
		$this->p_mode					= $item_ary['mode'];
		$this->p_left					= $item_ary['left'];
		$this->p_right					= $item_ary['right'];
		$this->module_cache['parents']	= $resolved['parents'];
		$this->active_module			= $item_ary['id'];
		$this->active_module_row_id		= $resolved['row_id'];
	}

	/**
	* Loads currently active module
	*
	* This method loads a given module, passing it the relevant id and mode.
	*
	* @param string|false $mode mode, as passed through to the module
	* @param string|false $module_url If supplied, we use this module url
	* @param bool $execute_module If true, at the end we execute the main method for the new instance
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.runner service instead
	*/
	function load_active($mode = false, $module_url = false, $execute_module = true)
	{
		global $phpbb_container;

		if ($this->active_module === false)
		{
			trigger_error('MODULE_NOT_ACCESS', E_USER_ERROR);
		}

		if (!empty($mode))
		{
			$this->p_mode = $mode;
		}

		$active_row = ($this->active_module_row_id !== false && isset($this->module_ary[$this->active_module_row_id]))
			? $this->module_ary[$this->active_module_row_id]
			: null;

		/** @var \phpbb\module\runner $runner */
		$runner = $phpbb_container->get('module.runner');

		$this->module = $runner->instantiate(
			(string) $this->p_class,
			(string) $this->include_path,
			(string) $this->p_name,
			(string) $this->p_mode,
			$active_row,
			$this,
			$module_url
		);

		if ($execute_module)
		{
			$runner->execute($this->module, (string) $this->p_class, (string) $this->p_name, $this->p_mode);

			if (!empty($this->module->url_extra))
			{
				$this->adjust_url($this->module->url_extra);
			}
		}
	}

	/**
	* Appending url parameter to the currently active module.
	*
	* @param string $url_extra Extra url parameters, e.g.: &amp;u=$user_id
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.resolver service instead
	*/
	function adjust_url($url_extra)
	{
		global $phpbb_container;

		if ($this->active_module_row_id === false)
		{
			return;
		}

		$this->module_ary = $phpbb_container->get('module.resolver')->adjust_url(
			$this->module_ary,
			(int) $this->active_module_row_id,
			(string) $url_extra
		);
	}

	/**
	* Check if a module is active
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.resolver service instead
	*/
	function is_active($id, $mode = false)
	{
		global $phpbb_container;

		return $phpbb_container->get('module.resolver')->is_active(
			(string) $this->p_class,
			$this->module_ary,
			$id,
			$mode
		);
	}

	/**
	* Get parents
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.repository service instead
	*/
	function get_parents($parent_id, $left_id, $right_id, &$all_parents)
	{
		global $phpbb_container;

		return $phpbb_container->get('module.repository')->get_parents(
			(int) $parent_id,
			(int) $left_id,
			(int) $right_id,
			$all_parents
		);
	}

	/**
	* Build navigation structure
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.renderer service instead
	*/
	function assign_tpl_vars($module_url)
	{
		global $phpbb_container;

		$active_id = ($this->p_id !== null) ? (int) $this->p_id : null;
		$active_parent = ($this->p_parent !== null) ? (int) $this->p_parent : null;
		$active_parents = ($this->active_module !== false && is_array($this->module_cache) && isset($this->module_cache['parents']) && is_array($this->module_cache['parents']))
			? $this->module_cache['parents']
			: array();

		$phpbb_container->get('module.renderer')->assign_tpl_vars(
			(string) $module_url,
			$this->module_ary,
			$active_id,
			$active_parent,
			$active_parents
		);
	}

	/**
	* Returns desired template name
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.renderer service instead
	*/
	function get_tpl_name()
	{
		global $phpbb_container;

		return $phpbb_container->get('module.renderer')->get_tpl_name($this->module ?? null);
	}

	/**
	* Returns the desired page title
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.renderer service instead
	*/
	function get_page_title()
	{
		global $phpbb_container;

		return $phpbb_container->get('module.renderer')->get_page_title($this->module ?? null);
	}

	/**
	* Load module as the current active one without the need for registering it
	*
	* @param string $class module class (acp/mcp/ucp)
	* @param string $name module name (class name of the module, or its basename
	*                     phpbb_ext_foo_acp_bar_module, ucp_zebra or zebra)
	* @param string $mode mode, as passed through to the module
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.runner service instead
	*/
	function load($class, $name, $mode = false)
	{
		global $phpbb_container;

		$this->p_class = $class;
		$this->p_name = $phpbb_container->get('module.runner')->resolve_module_name((string) $class, (string) $name);
		$this->active_module = true;

		$this->load_active($mode);
	}

	/**
	* Display module
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.renderer service instead
	*/
	function display($page_title, $display_online_list = false)
	{
		global $phpbb_container;

		$phpbb_container->get('module.renderer')->display($this->module ?? null, (string) $page_title, (bool) $display_online_list);
	}

	/**
	* Toggle whether this module will be displayed or not
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.resolver service instead
	*/
	function set_display($id, $mode = false, $display = true)
	{
		global $phpbb_container;

		$this->module_ary = $phpbb_container->get('module.resolver')->set_display(
			(string) $this->p_class,
			$this->module_ary,
			$id,
			$mode,
			(bool) $display
		);
	}

	/**
	* Add custom MOD info language file
	*
	* @deprecated 4.1.0-a1 (To be removed: 5.0.0) Use module.language_loader service instead
	*/
	function add_mod_info($module_class)
	{
		global $phpbb_container;

		$phpbb_container->get('module.language_loader')->load((string) $module_class);
	}
}
