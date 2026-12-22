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

namespace phpbb\db\migration\data\v400;

use phpbb\db\migration\migration;

class acp_messenger_jobs_module extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\add_messenger_jobs',
		];
	}

	public function effectively_installed(): bool
	{
		$sql = 'SELECT module_id
			FROM ' . $this->tables['modules'] . "
			WHERE module_class = 'acp'
				AND module_langname = 'ACP_MESSENGER_JOB_QUEUE'";
		$result = $this->db->sql_query($sql);
		$module_id = (int) $this->db->sql_fetchfield('module_id');
		$this->db->sql_freeresult($result);

		return !empty($module_id);
	}

	public function update_data(): array
	{
		return [
			['module.add', ['acp', 'ACP_CAT_MAINTENANCE', 'ACP_CAT_MESSENGER']],
			['module.add', [
				'acp',
				'ACP_CAT_MESSENGER',
				[
					'module_basename'	=> 'acp_messenger_jobs',
					'module_langname'	=> 'ACP_MESSENGER_JOB_QUEUE',
					'module_mode'		=> 'queue',
					'module_auth'		=> 'acl_a_email',
				],
			]],
		];
	}

	public function revert_data(): array
	{
		return [
			['module.remove', ['acp', 'ACP_CAT_MESSENGER', 'ACP_MESSENGER_JOB_QUEUE']],
			['module.remove', ['acp', 'ACP_CAT_MAINTENANCE', 'ACP_CAT_MESSENGER']],
		];
	}
}
