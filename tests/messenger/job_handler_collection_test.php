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
use phpbb\messenger\job\handler_collection;
use phpbb\messenger\job\handler_interface;
use Symfony\Component\DependencyInjection\ContainerInterface;

class phpbb_messenger_job_handler_collection_test extends phpbb_test_case
{
	public function test_metadata_and_methods_without_creating_handlers()
	{
		$config = new config(['test_package_size' => 5]);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())
			->method('get');

		$collection = new handler_collection($container, $config);
		$collection->add('test.handler', [
			'type'			=> 'test.job',
			'method'		=> 'test',
			'package_size'	=> 'test_package_size',
		]);
		$collection->add('other.handler', [
			'type'		=> 'other.job',
			'method'	=> 'test',
			'chunk_size'	=> 2,
		]);

		$this->assertSame(['test'], $collection->get_methods());
		$this->assertSame(5, $collection->get_metadata('test.job')->get_package_size());
		$this->assertNull($collection->get_metadata('unknown.job'));
	}

	public function test_handler_is_created_on_request()
	{
		$config = new config([]);
		$handler = $this->createMock(handler_interface::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with('test.handler')
			->willReturn($handler);

		$collection = new handler_collection($container, $config);
		$collection->add('test.handler', [
			'type'		=> 'test.job',
			'method'	=> 'test',
		]);

		$this->assertSame($handler, $collection->get_handler('test.job'));
		$this->assertNull($collection->get_handler('unknown.job'));
	}

	public function test_invalid_handler_service()
	{
		$config = new config([]);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->willReturn(new \stdClass());

		$collection = new handler_collection($container, $config);
		$collection->add('test.handler', [
			'type'		=> 'test.job',
			'method'	=> 'test',
		]);

		$this->assertNull($collection->get_handler('test.job'));
	}
}
