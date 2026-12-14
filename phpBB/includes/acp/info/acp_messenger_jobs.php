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

class acp_messenger_jobs_info
{
	function module()
	{
		return array(
			'filename'	=> 'acp_messenger_jobs',
			'title'		=> 'ACP_MESSENGER_JOB_QUEUE',
			'modes'		=> array(
				'queue'		=> array('title' => 'ACP_MESSENGER_JOB_QUEUE', 'auth' => 'acl_a_email', 'cat' => array('ACP_CAT_MAINTENANCE')),
			),
		);
	}

	function install()
	{
	}

	function uninstall()
	{
	}
}
