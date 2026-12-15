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

class add_messenger_jobs_indexes extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\add_messenger_jobs',
		];
	}

	public function effectively_installed(): bool
	{
		// Index names are prefixed with the shortened table name by the DB
		// tools, e.g. "msngrjbs_status_updated", so the existence check must
		// use the same prefixed name that sql_create_index() produces.
		$short_table_name = \phpbb\db\doctrine\table_helper::generate_shortname('messenger_jobs');

		return $this->db_tools->sql_index_exists(
			$this->table_prefix . 'messenger_jobs',
			$short_table_name . '_status_updated'
		);
	}

	public function update_schema(): array
	{
		return [
			'add_index'	=> [
				$this->table_prefix . 'messenger_jobs' => [
					'status_updated'			=> ['job_status', 'job_updated'],
					'method_status_priority'	=> ['job_method', 'job_status', 'job_priority', 'job_created'],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_keys'	=> [
				$this->table_prefix . 'messenger_jobs' => [
					'status_updated',
					'method_status_priority',
				],
			],
		];
	}
}
