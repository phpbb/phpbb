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
use phpbb\di\service_collection;
use phpbb\storage\adapter_factory;
use phpbb\storage\helper;
use phpbb\storage\provider\provider_interface;
use phpbb\storage\state_helper;

class phpbb_storage_helper_test extends phpbb_test_case
{
	/** @var config */
	protected $config;

	/** @var adapter_factory|\PHPUnit\Framework\MockObject\MockObject */
	protected $adapter_factory;

	/** @var state_helper|\PHPUnit\Framework\MockObject\MockObject */
	protected $state_helper;

	/** @var service_collection|\PHPUnit\Framework\MockObject\MockObject */
	protected $provider_collection;

	/** @var service_collection|\PHPUnit\Framework\MockObject\MockObject */
	protected $adapter_collection;

	/** @var helper */
	protected $helper;

	protected function setUp(): void
	{
		parent::setUp();

		$provider = $this->createMock(provider_interface::class);
		$provider->method('get_options')->willReturn(['path' => []]);

		$this->config = new config([]);
		$this->adapter_factory = $this->createMock(adapter_factory::class);
		$this->state_helper = $this->createMock(state_helper::class);

		$this->provider_collection = $this->createMock(service_collection::class);
		$this->provider_collection->method('get_by_class')->willReturn($provider);

		$this->adapter_collection = $this->createMock(service_collection::class);

		$this->helper = new helper(
			$this->config,
			$this->adapter_factory,
			$this->state_helper,
			$this->provider_collection,
			$this->adapter_collection
		);
	}

	public function test_get_current_adapter_caches_per_instance(): void
	{
		$first_adapter = new \stdClass();
		$second_adapter = new \stdClass();

		$this->adapter_factory->expects($this->exactly(2))
			->method('get')
			->with('attachment')
			->willReturnOnConsecutiveCalls($first_adapter, $second_adapter);

		$second_helper = new helper(
			$this->config,
			$this->adapter_factory,
			$this->state_helper,
			$this->provider_collection,
			$this->adapter_collection
		);

		$this->assertSame($first_adapter, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($first_adapter, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($second_adapter, $second_helper->get_current_adapter('attachment'));
	}

	public function test_reset_adapters_for_specific_storage(): void
	{
		$attachment_current_1 = new \stdClass();
		$attachment_current_2 = new \stdClass();
		$avatar_current = new \stdClass();

		$attachment_new_1 = new \stdClass();
		$attachment_new_2 = new \stdClass();
		$avatar_new = new \stdClass();

		$this->adapter_factory->expects($this->exactly(3))
			->method('get')
			->willReturnOnConsecutiveCalls($attachment_current_1, $avatar_current, $attachment_current_2);

		$this->adapter_factory->expects($this->exactly(3))
			->method('get_with_options')
			->willReturnOnConsecutiveCalls($attachment_new_1, $avatar_new, $attachment_new_2);

		$this->state_helper->method('new_provider')->willReturn('local_provider');
		$this->state_helper->method('new_definition_value')->willReturn('files');

		$this->assertSame($attachment_current_1, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($avatar_current, $this->helper->get_current_adapter('avatar'));
		$this->assertSame($attachment_new_1, $this->helper->get_new_adapter('attachment'));
		$this->assertSame($avatar_new, $this->helper->get_new_adapter('avatar'));

		$this->helper->reset_adapters('attachment');

		$this->assertSame($attachment_current_2, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($avatar_current, $this->helper->get_current_adapter('avatar'));
		$this->assertSame($attachment_new_2, $this->helper->get_new_adapter('attachment'));
		$this->assertSame($avatar_new, $this->helper->get_new_adapter('avatar'));
	}

	public function test_reset_adapters_all(): void
	{
		$attachment_1 = new \stdClass();
		$attachment_2 = new \stdClass();
		$avatar_1 = new \stdClass();
		$avatar_2 = new \stdClass();

		$this->adapter_factory->expects($this->exactly(4))
			->method('get')
			->willReturnOnConsecutiveCalls($attachment_1, $avatar_1, $attachment_2, $avatar_2);

		$this->assertSame($attachment_1, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($avatar_1, $this->helper->get_current_adapter('avatar'));

		$this->helper->reset_adapters();

		$this->assertSame($attachment_2, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($avatar_2, $this->helper->get_current_adapter('avatar'));
	}

	public function test_update_storage_config_resets_adapters(): void
	{
		$current_1 = new \stdClass();
		$current_2 = new \stdClass();
		$new_1 = new \stdClass();
		$new_2 = new \stdClass();

		$this->adapter_factory->expects($this->exactly(2))
			->method('get')
			->with('attachment')
			->willReturnOnConsecutiveCalls($current_1, $current_2);
		$this->adapter_factory->expects($this->exactly(2))
			->method('get_with_options')
			->willReturnOnConsecutiveCalls($new_1, $new_2);

		$this->state_helper->method('new_provider')->with('attachment')->willReturn('new_provider');
		$this->state_helper->method('new_definition_value')->with('attachment', 'path')->willReturn('new_files');

		$this->config->set('storage\\attachment\\provider', 'old_provider');
		$this->config->set('storage\\attachment\\config\\path', 'old_files');

		$this->assertSame($current_1, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($new_1, $this->helper->get_new_adapter('attachment'));

		$this->helper->update_storage_config('attachment');

		$this->assertSame($current_2, $this->helper->get_current_adapter('attachment'));
		$this->assertSame($new_2, $this->helper->get_new_adapter('attachment'));
	}
}
