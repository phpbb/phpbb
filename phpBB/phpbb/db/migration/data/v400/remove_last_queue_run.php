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

class remove_last_queue_run extends migration
{
	public static function depends_on(): array
	{
		return [
			'\phpbb\db\migration\data\v400\add_messenger_jobs',
		];
	}

	public function effectively_installed(): bool
	{
		return !$this->config->offsetExists('last_queue_run');
	}

	public function update_data(): array
	{
		return [
			['custom', [[$this, 'remove_last_queue_run_config']]],
		];
	}

	public function revert_data(): array
	{
		return [
			['custom', [[$this, 'restore_last_queue_run_config']]],
		];
	}

	public function remove_last_queue_run_config(): void
	{
		if (isset($this->config['last_queue_run']))
		{
			$this->config->delete('last_queue_run');
		}
	}

	public function restore_last_queue_run_config(): void
	{
		if (!isset($this->config['last_queue_run']))
		{
			$this->config->set('last_queue_run', 0, false);
		}
	}
}
