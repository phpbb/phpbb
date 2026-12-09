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

use Symfony\Component\HttpFoundation\RedirectResponse;

define('IN_PHPBB', true);
$phpbb_root_path = (defined('PHPBB_ROOT_PATH')) ? PHPBB_ROOT_PATH : './';
$phpEx = substr(strrchr(__FILE__, '.'), 1);
include($phpbb_root_path . 'common.' . $phpEx);

if (basename($symfony_request->getScriptName()) === 'app.php')
{
	$base_path = $symfony_request->getBasePath();
	$path_info = $symfony_request->getPathInfo();
	$query_string = $symfony_request->getQueryString();

	// Installer URLs have to be handled by the installer's front controller
	if (preg_match('#^/install(?:/|$)#', $path_info))
	{
		$installer_path_info = substr($path_info, strlen('/install'));
		$installer_path_info = ($installer_path_info === '/') ? '' : $installer_path_info;

		$url = $base_path . '/install/index.php' . $installer_path_info . ($query_string ? '?' . $query_string : '');
	}
	else
	{
		$url = $base_path . '/index.php' . $path_info . ($query_string ? '?' . $query_string : '');
	}

	$response = new RedirectResponse($url, 301);
	$response->send();

	exit;
}

// Start session management
$user->session_begin();
$auth->acl($user->data);
$user->setup('app');

/* @var $http_kernel \Symfony\Component\HttpKernel\HttpKernel */
$http_kernel = $phpbb_container->get('http_kernel');

/* @var $symfony_request \phpbb\symfony_request */
$symfony_request = $phpbb_container->get('symfony_request');
$response = $http_kernel->handle($symfony_request);
$response->send();
$http_kernel->terminate($symfony_request, $response);
