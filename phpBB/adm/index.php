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
*/
define('IN_PHPBB', true);
define('ADMIN_START', true);

// Include files
$phpbb_root_path = (defined('PHPBB_ROOT_PATH')) ? PHPBB_ROOT_PATH : './../';
$phpEx = substr(strrchr(__FILE__, '.'), 1);
require($phpbb_root_path . 'common.' . $phpEx);
require($phpbb_root_path . 'includes/functions_acp.' . $phpEx);
require($phpbb_root_path . 'includes/functions_admin.' . $phpEx);

// Start session management
$user->session_begin();
$auth->acl($user->data);
$user->setup('acp/common');
// End session management

// Have they authenticated (again) as an admin for this session?
if (!isset($user->data['session_admin']) || !$user->data['session_admin'])
{
	login_box('', $user->lang['LOGIN_ADMIN_CONFIRM'], $user->lang['LOGIN_ADMIN_SUCCESS'], true, false);
}

// Is user any type of admin? No, then stop here, each script needs to
// check specific permissions but this is a catchall
if (!$auth->acl_get('a_'))
{
	send_status_line(403, 'Forbidden');
	trigger_error('NO_ADMIN');
}

// We define the admin variables now, because the user is now able to use the admin related features...
define('IN_ADMIN', true);

// Some oft used variables
$file_uploads	= (@ini_get('file_uploads') == '1' || strtolower(@ini_get('file_uploads')) === 'on') ? true : false;
$module_id		= $request->variable('i', '');
$mode			= $request->variable('mode', '');

// Set custom style for admin area
/** @var \phpbb\template\base $template */
$template->set_custom_style(
	[
		[
			'name' 		=> 'adm',
			'ext_path' 	=> 'adm/style/',
		]
	],
	[
		$phpbb_admin_path . 'style',
		$phpbb_root_path . 'styles/all/imgs/',
		$phpbb_root_path . 'styles/all/template/',
	],
);

$template->assign_var('T_ASSETS_PATH', $phpbb_path_helper->update_web_root_path($phpbb_root_path . 'assets'));
$template->assign_var('T_TEMPLATE_PATH', $phpbb_path_helper->update_web_root_path($phpbb_root_path . 'style'));

/** @var \phpbb\module\repository $module_repository */
$module_repository = $phpbb_container->get('module.repository');
/** @var \phpbb\module\tree_builder $module_tree_builder */
$module_tree_builder = $phpbb_container->get('module.tree_builder');
/** @var \phpbb\module\resolver $module_resolver */
$module_resolver = $phpbb_container->get('module.resolver');
/** @var \phpbb\module\runner $module_runner */
$module_runner = $phpbb_container->get('module.runner');
/** @var \phpbb\module\renderer $module_renderer */
$module_renderer = $phpbb_container->get('module.renderer');

// Generate list of available modules and resolve active module
$acp_cache = $module_repository->get_modules('acp');
$acp_modules = $module_tree_builder->build('acp', $acp_cache);
$resolved = $module_resolver->resolve_active('acp', $acp_modules, $acp_cache['parents'], $module_id, $mode);

if ($resolved === null)
{
	trigger_error('MODULE_NOT_ACCESS', E_USER_ERROR);
}

// Assign data to the template engine for the list of modules
// We do this before loading the active module for correct menu display in trigger_error
$active_module = $resolved['module'];
$module_renderer->assign_tpl_vars(
	append_sid("{$phpbb_admin_path}index.$phpEx"),
	$acp_modules,
	(int) $active_module['id'],
	(int) $active_module['parent'],
	$resolved['parents']
);

// Load and execute the relevant module
$module_instance = $module_runner->run(
	'acp',
	$phpbb_root_path . 'includes/',
	(string) $active_module['name'],
	(string) $active_module['mode'],
	$active_module
);

// Generate the page
$module_renderer->display($module_instance, $module_renderer->get_page_title($module_instance));
