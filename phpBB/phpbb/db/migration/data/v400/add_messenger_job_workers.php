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

class add_messenger_job_workers extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\add_messenger_jobs',
		];
	}

	public function effectively_installed(): bool
	{
		return $this->db_tools->sql_column_exists($this->table_prefix . 'messenger_jobs', 'job_worker');
	}

	public function update_schema(): array
	{
		return [
			'add_columns'	=> [
				$this->table_prefix . 'messenger_jobs' => [
					'job_aged_at'		=> ['TIMESTAMP', 0],
					'job_worker'		=> ['VCHAR:64', ''],
					'job_locked_until'	=> ['TIMESTAMP', 0],
				],
			],
		];
	}

	public function revert_schema(): array
	{
		return [
			'drop_columns'	=> [
				$this->table_prefix . 'messenger_jobs' => [
					'job_aged_at',
					'job_worker',
					'job_locked_until',
				],
			],
		];
	}
}
