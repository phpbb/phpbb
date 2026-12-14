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

use phpbb\config\config;
use phpbb\messenger\job\handler_interface;
use phpbb\messenger\job\handler_metadata;

class phpbb_messenger_job_handler_metadata_test extends phpbb_test_case
{
	public function test_resolves_sizes_from_config()
	{
		$config = new config([
			'email_enable'			=> 1,
			'email_package_size'	=> 20,
			'email_max_chunk_size'	=> 50,
		]);

		$metadata = new handler_metadata($config, 'messenger.job.handler.email_mass', [
			'type'			=> 'email.mass_email',
			'method'		=> 'email',
			'priority'		=> handler_interface::PRIORITY_NORMAL,
			'enabled_key'	=> 'email_enable',
			'package_size'	=> 'email_package_size',
			'chunk_size'	=> 'email_max_chunk_size',
		]);

		$this->assertSame('messenger.job.handler.email_mass', $metadata->get_service_id());
		$this->assertSame('email.mass_email', $metadata->get_type());
		$this->assertSame('email', $metadata->get_method());
		$this->assertSame(handler_interface::PRIORITY_NORMAL, $metadata->get_priority());
		$this->assertTrue($metadata->is_enabled());
		$this->assertSame(20, $metadata->get_package_size());
		$this->assertSame(50, $metadata->get_chunk_size());
	}

	public function test_defaults_and_literal_sizes()
	{
		$config = new config([]);

		$metadata = new handler_metadata($config, 'test.handler', [
			'type'			=> 'test.job',
			'method'		=> 'test',
			'package_size'	=> 3,
			'chunk_size'	=> 1,
		]);

		$this->assertSame(handler_interface::PRIORITY_NORMAL, $metadata->get_priority());
		$this->assertTrue($metadata->is_enabled());
		$this->assertSame(3, $metadata->get_package_size());
		$this->assertSame(1, $metadata->get_chunk_size());
	}

	public function test_disabled_and_missing_options()
	{
		$config = new config(['email_enable' => 0]);

		$metadata = new handler_metadata($config, 'test.handler', [
			'type'			=> 'test.job',
			'method'		=> 'test',
			'enabled_key'	=> 'email_enable',
			'package_size'	=> 'email_package_size',
			'chunk_size'	=> 'missing_option',
		]);

		$this->assertFalse($metadata->is_enabled());
		$this->assertSame(0, $metadata->get_package_size());
		$this->assertSame(1, $metadata->get_chunk_size());
	}
}
