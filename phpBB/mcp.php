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
define('IN_PHPBB', true);
$phpbb_root_path = (defined('PHPBB_ROOT_PATH')) ? PHPBB_ROOT_PATH : './';
$phpEx = substr(strrchr(__FILE__, '.'), 1);
include($phpbb_root_path . 'common.' . $phpEx);
include($phpbb_root_path . 'includes/functions_admin.' . $phpEx);
include($phpbb_root_path . 'includes/functions_mcp.' . $phpEx);

// Start session management
$user->session_begin();
$auth->acl($user->data);
$user->setup('mcp');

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

// Setting a variable to let the style designer know where he is...
$template->assign_var('S_IN_MCP', true);

// Basic parameter data
$id = $request->variable('i', '');

$mode = $request->variable('mode', array(''));
$mode = count($mode) ? array_shift($mode) : $request->variable('mode', '');

// Only Moderators can go beyond this point
if (!$user->data['is_registered'])
{
	if ($user->data['is_bot'])
	{
		/** @var \phpbb\controller\helper $controller_helper */
		$controller_helper = $phpbb_container->get('controller.helper');
		redirect($controller_helper->route('phpbb_index_controller'));
	}

	login_box('', $user->lang['LOGIN_EXPLAIN_MCP']);
}

$quickmod = (isset($_REQUEST['quickmod'])) ? true : false;
$action = $request->variable('action', '');
$action_ary = $request->variable('action', array('' => 0));

$forum_action = $request->variable('forum_action', '');
if ($forum_action !== '' && $request->variable('sort', false, false, \phpbb\request\request_interface::POST))
{
	$action = $forum_action;
}

if (count($action_ary))
{
	$action = key($action_ary);
}
unset($action_ary);

if ($mode == 'topic_logs')
{
	$id = 'logs';
	$quickmod = false;
}

$post_id = $request->variable('p', 0);
$topic_id = $request->variable('t', 0);
$forum_id = $request->variable('f', 0);
$report_id = $request->variable('r', 0);
$user_id = $request->variable('u', 0);
$username = $request->variable('username', '', true);

if ($post_id)
{
	// We determine the topic and forum id here, to make sure the moderator really has moderative rights on this post
	$sql = 'SELECT topic_id, forum_id
		FROM ' . POSTS_TABLE . '
		WHERE post_id = ' . (int) $post_id;
	$result = $db->sql_query($sql);
	$row = $db->sql_fetchrow($result);
	$db->sql_freeresult($result);

	$topic_id = $row['topic_id'] ?? false;
	$forum_id = $row['forum_id'] ?? false;
}
else if ($topic_id)
{
	$sql = 'SELECT forum_id
		FROM ' . TOPICS_TABLE . '
		WHERE topic_id = ' . (int) $topic_id;
	$result = $db->sql_query($sql);
	$row = $db->sql_fetchrow($result);
	$db->sql_freeresult($result);

	$forum_id = $row['forum_id'] ?? false;
}

// If the user doesn't have any moderator powers (globally or locally) he can't access the mcp
if (!$auth->acl_getf_global('m_'))
{
	// Except he is using one of the quickmod tools for users
	$user_quickmod_actions = array(
		'lock'			=> 'f_user_lock',
		'make_sticky'	=> 'f_sticky',
		'make_announce'	=> 'f_announce',
		'make_global'	=> 'f_announce_global',
		'make_normal'	=> array('f_announce', 'f_announce_global', 'f_sticky')
	);

	$allow_user = false;
	if ($quickmod && isset($user_quickmod_actions[$action]) && $user->data['is_registered'] && $auth->acl_gets($user_quickmod_actions[$action], $forum_id))
	{
		$topic_info = phpbb_get_topic_data([$topic_id]);
		if (isset($topic_info[$topic_id]) && $topic_info[$topic_id]['topic_poster'] == $user->data['user_id'])
		{
			$allow_user = true;
		}
	}

	/**
	* Allow modification of the permissions to access the mcp file
	*
	* @event core.mcp_modify_permissions
	* @var	array		user_quickmod_actions			Array holding the quickmod actions and their respectiev permissions
	* @var	bool		quickmod						Whether or not the action is performed via QuickMod
	* @var	bool		allow_user						Boolean holding if the user can access the mcp
	* @var	int			forum_id						The current forum ID
	* @var	int			topic_id						The current topic ID
	* @since 3.3.3-RC1
	*/
	$vars = array(
		'user_quickmod_actions',
		'quickmod',
		'allow_user',
		'forum_id',
		'topic_id',
	);
	extract($phpbb_dispatcher->trigger_event('core.mcp_modify_permissions', compact($vars)));

	if (!$allow_user)
	{
		send_status_line(403, 'Forbidden');
		trigger_error('NOT_AUTHORISED');
	}
}

// if the user cannot read the forum he tries to access then we won't allow mcp access either
if ($forum_id && !$auth->acl_get('f_read', $forum_id))
{
	send_status_line(403, 'Forbidden');
	trigger_error('NOT_AUTHORISED');
}

/**
* Allow applying additional permissions to MCP access besides f_read
*
* @event core.mcp_global_f_read_auth_after
* @var	string		action			The action the user tried to execute
* @var	int			forum_id		The forum the user tried to access
* @var	string		mode			The MCP module the user is trying to access
* @var	bool		quickmod		True if the user is accessing using quickmod tools
* @var	int			topic_id		The topic the user tried to access
* @since 3.1.3-RC1
* @changed 4.0.0-a3 Removed module variable
*/
$vars = array(
	'action',
	'forum_id',
	'mode',
	'quickmod',
	'topic_id',
);
extract($phpbb_dispatcher->trigger_event('core.mcp_global_f_read_auth_after', compact($vars)));

// Generate list of available modules
$mcp_cache = $module_repository->get_modules('mcp');
$mcp_modules = $module_tree_builder->build('mcp', $mcp_cache, (int) $forum_id);

$resolved = null;

if ($quickmod)
{
	$mode = 'quickmod';

	switch ($action)
	{
		case 'lock':
		case 'unlock':
		case 'lock_post':
		case 'unlock_post':
		case 'make_sticky':
		case 'make_announce':
		case 'make_global':
		case 'make_normal':
		case 'fork':
		case 'move':
		case 'delete_post':
		case 'delete_topic':
		case 'restore_topic':
			$module_runner->run('mcp', $phpbb_root_path . 'includes/', $module_runner->resolve_module_name('mcp', 'main'), 'quickmod');
			return;
		break;

		case 'topic_logs':
			// Reset start parameter if we jumped from the quickmod dropdown
			if ($request->variable('start', 0))
			{
				$request->overwrite('start', 0);
			}

			$resolved = $module_resolver->resolve_active('mcp', $mcp_modules, $mcp_cache['parents'], 'logs', 'topic_logs');
		break;

		case 'merge_topic':
			$resolved = $module_resolver->resolve_active('mcp', $mcp_modules, $mcp_cache['parents'], 'main', 'forum_view');
		break;

		case 'split':
		case 'merge':
			$resolved = $module_resolver->resolve_active('mcp', $mcp_modules, $mcp_cache['parents'], 'main', 'topic_view');
		break;

		default:
			// If needed, the flag can be set to true within event listener
			// to indicate that the action was handled properly
			// and to pass by the trigger_error() call below
			$is_valid_action = false;

			/**
			* This event allows you to add custom quickmod options
			*
			* @event core.modify_quickmod_options
			* @var	string		action			Quickmod option
			* @var	bool		is_valid_action	Flag indicating if the action was handled properly
			* @var	array		mcp_modules		Array of MCP module rows
			* @var	array|null	resolved		Resolved active module data
			* @since 3.1.0-a4
			* @changed 4.0.0-a3 Replaced module with mcp_modules and resolved
			*/
			$vars = array('action', 'is_valid_action', 'mcp_modules', 'resolved');
			extract($phpbb_dispatcher->trigger_event('core.modify_quickmod_options', compact($vars)));

			if (!$is_valid_action)
			{
				trigger_error($user->lang('QUICKMOD_ACTION_NOT_ALLOWED', $action), E_USER_ERROR);
			}

			if ($resolved === null)
			{
				return;
			}
		break;
	}
}
else
{
	// Select the active module
	$resolved = $module_resolver->resolve_active('mcp', $mcp_modules, $mcp_cache['parents'], $id, $mode);
}

// Hide some of the options if we don't have the relevant information to use them
if (!$post_id)
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'main', 'post_details', false);
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'warn', 'warn_post', false);
}

if ($mode == '' || $mode == 'unapproved_topics' || $mode == 'unapproved_posts' || $mode == 'deleted_topics' || $mode == 'deleted_posts')
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'queue', 'approve_details', false);
}

if ($mode == '' || $mode == 'reports' || $mode == 'reports_closed' || $mode == 'pm_reports' || $mode == 'pm_reports_closed' || $mode == 'pm_report_details')
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'reports', 'report_details', false);
}

if ($mode == '' || $mode == 'reports' || $mode == 'reports_closed' || $mode == 'pm_reports' || $mode == 'pm_reports_closed' || $mode == 'report_details')
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'pm_reports', 'pm_report_details', false);
}

if (!$topic_id)
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'main', 'topic_view', false);
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'logs', 'topic_logs', false);
}

if (!$forum_id)
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'main', 'forum_view', false);
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'logs', 'forum_logs', false);
}

if (!$user_id && $username == '')
{
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'notes', 'user_notes', false);
	$mcp_modules = $module_resolver->set_display('mcp', $mcp_modules, 'warn', 'warn_user', false);
}

/**
* This event allows you to set display option for custom MCP modules
*
* @event core.modify_mcp_modules_display_option
* @var	array		mcp_modules		Array of MCP module rows
* @var	string		mode			MCP mode
* @var	int			user_id			User id
* @var	int			forum_id		Forum id
* @var	int			topic_id		Topic id
* @var	int			post_id			Post id
* @var	string		username		User name
* @var	int			id				Parent module id
* @since 3.1.0-b2
* @changed 4.0.0-a3 Replaced module with mcp_modules
*/
$vars = array(
	'mcp_modules',
	'mode',
	'user_id',
	'forum_id',
	'topic_id',
	'post_id',
	'username',
	'id',
);
extract($phpbb_dispatcher->trigger_event('core.modify_mcp_modules_display_option', compact($vars)));

$template->assign_block_vars('navlinks', array(
	'BREADCRUMB_NAME'	=> $user->lang('MCP'),
	'U_BREADCRUMB'		=> append_sid("{$phpbb_root_path}mcp.$phpEx"),
));

// Generate urls for letting the moderation control panel being accessed in different modes
$template->assign_vars(array(
	'U_MCP'			=> append_sid("{$phpbb_root_path}mcp.$phpEx", 'i=main'),
	'U_MCP_FORUM'	=> ($forum_id) ? append_sid("{$phpbb_root_path}mcp.$phpEx", "i=main&amp;mode=forum_view&amp;f=$forum_id") : '',
	'U_MCP_TOPIC'	=> ($forum_id && $topic_id) ? append_sid("{$phpbb_root_path}mcp.$phpEx", "i=main&amp;mode=topic_view&amp;t=$topic_id") : '',
	'U_MCP_POST'	=> ($forum_id && $topic_id && $post_id) ? append_sid("{$phpbb_root_path}mcp.$phpEx", "i=main&amp;mode=post_details&amp;t=$topic_id&amp;p=$post_id") : '',
));

if ($resolved === null)
{
	trigger_error('MODULE_NOT_ACCESS', E_USER_ERROR);
}

$active_module = $resolved['module'];

// Load and execute the relevant module
$module_instance = $module_runner->run(
	'mcp',
	$phpbb_root_path . 'includes/',
	(string) $active_module['name'],
	(string) $active_module['mode'],
	$mcp_modules[$resolved['row_id']] ?? $active_module
);

if (!empty($module_instance->url_extra))
{
	$mcp_modules = $module_resolver->adjust_url($mcp_modules, $resolved['row_id'], (string) $module_instance->url_extra);
}

// Assign data to the template engine for the list of modules
$module_renderer->assign_tpl_vars(
	append_sid("{$phpbb_root_path}mcp.$phpEx"),
	$mcp_modules,
	(int) $active_module['id'],
	(int) $active_module['parent'],
	$resolved['parents']
);

// Generate the page, do not display/query online list
$module_renderer->display($module_instance, $module_renderer->get_page_title($module_instance));
