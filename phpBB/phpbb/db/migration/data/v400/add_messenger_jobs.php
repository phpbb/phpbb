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

class add_messenger_jobs extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\dev',
		];
	}

	public function effectively_installed(): bool
	{
		return $this->db_tools->sql_table_exists($this->table_prefix . 'messenger_jobs');
	}

	public function update_schema(): array
	{
		return [
			'add_tables'	=> [
				$this->table_prefix . 'messenger_jobs' => [
					'COLUMNS'	=> [
						'job_id'			=> ['ULINT', null, 'auto_increment'],
						'job_type'			=> ['VCHAR:100', ''],
						'job_method'		=> ['VCHAR:100', ''],
						'job_created'		=> ['TIMESTAMP', 0],
						'job_updated'		=> ['TIMESTAMP', 0],
						'job_data'			=> ['MTEXT', ''],
						'job_chunk_size'	=> ['UINT', 0],
						'job_package_size'	=> ['UINT', 0],
						'job_total'			=> ['ULINT', 0],
						'job_sent'			=> ['ULINT', 0],
						'job_priority'		=> ['UINT', 50],
						'job_status'		=> ['USINT', 0],
						'job_attempts'		=> ['USINT', 0],
						'job_available_at'	=> ['TIMESTAMP', 0],
						'job_last_error'	=> ['TEXT', ''],
					],
					'PRIMARY_KEY'	=> ['job_id'],
					'KEYS'			=> [
						'priority'		=> ['INDEX', ['job_priority', 'job_created']],
						'method'		=> ['INDEX', ['job_method', 'job_created']],
						'available'		=> ['INDEX', 'job_available_at'],
					],
				],
				$this->table_prefix . 'messenger_job_recipients' => [
					'COLUMNS'	=> [
						'recipient_id'		=> ['ULINT', null, 'auto_increment'],
						'job_id'			=> ['ULINT', 0],
						'user_id'			=> ['ULINT', 0],
						'address'			=> ['VCHAR:255', ''],
						'name'				=> ['VCHAR:255', ''],
						'lang'				=> ['VCHAR:30', ''],
						'recipient_data'	=> ['MTEXT', ''],
					],
					'PRIMARY_KEY'	=> ['recipient_id'],
					'KEYS'			=> [
						'job'	=> ['INDEX', ['job_id', 'lang', 'recipient_id']],
					],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_tables' => [
				$this->table_prefix . 'messenger_jobs',
				$this->table_prefix . 'messenger_job_recipients',
			],
		];
	}

	public function update_data(): array
	{
		return [
			['config.add', ['messenger_jobs_pending', 0, true]],
			['config.add', ['last_messenger_job_run', 0, true]],
		];
	}

	public function revert_data(): array
	{
		return [
			['config.remove', ['messenger_jobs_pending']],
			['config.remove', ['last_messenger_job_run']],
		];
	}
}
