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

namespace phpbb\tests\composer;

use phpbb\cache\driver\driver_interface;
use phpbb\composer\exception\managed_with_clean_error_exception;
use phpbb\composer\exception\runtime_exception;
use phpbb\composer\extension_manager;
use phpbb\composer\installer;
use phpbb\composer\io\null_io;
use phpbb\exception\runtime_exception as base_runtime_exception;
use phpbb\extension\manager as phpbb_extension_manager;
use phpbb\filesystem\exception\filesystem_exception;
use phpbb\filesystem\filesystem;

/**
 * Tests Composer-managed phpBB extension lifecycle handling.
 */
class extension_manager_test extends \phpbb_test_case
{
	public function test_remove_without_purge_disables_extension_and_preserves_files(): void
	{
		$phpbb_extension_manager = $this->createMock(phpbb_extension_manager::class);
		$phpbb_extension_manager->expects($this->once())
			->method('is_enabled')
			->with('vendor/extension')
			->willReturn(true);
		$phpbb_extension_manager->expects($this->once())
			->method('disable')
			->with('vendor/extension');
		$phpbb_extension_manager->expects($this->once())
			->method('is_configured')
			->with('vendor/extension')
			->willReturn(true);
		$phpbb_extension_manager->expects($this->never())
			->method('purge');

		$manager = $this->get_manager($phpbb_extension_manager);
		$manager->set_purge_on_remove(false);

		try
		{
			$manager->pre_remove(['vendor/extension' => '*'], new null_io());
			$this->fail('Removing a configured extension without purging should fail.');
		}
		catch (runtime_exception $e)
		{
			$this->assertSame('EXTENSIONS_REMOVE_REQUIRES_PURGE', $e->getMessage());
			$this->assertSame(['vendor/extension'], $e->get_parameters());
		}
	}

	public function test_remove_without_purge_allows_unconfigured_extension(): void
	{
		$phpbb_extension_manager = $this->createMock(phpbb_extension_manager::class);
		$phpbb_extension_manager->expects($this->once())
			->method('is_enabled')
			->with('vendor/extension')
			->willReturn(false);
		$phpbb_extension_manager->expects($this->once())
			->method('is_configured')
			->with('vendor/extension')
			->willReturn(false);

		$manager = $this->get_manager($phpbb_extension_manager);
		$manager->set_purge_on_remove(false);
		$manager->pre_remove(['vendor/extension' => '*'], new null_io());

		$this->addToAssertionCount(1);
	}

	public function test_remove_with_purge_deletes_extension_data(): void
	{
		$phpbb_extension_manager = $this->createMock(phpbb_extension_manager::class);
		$phpbb_extension_manager->expects($this->once())
			->method('is_configured')
			->with('vendor/extension')
			->willReturn(true);
		$phpbb_extension_manager->expects($this->once())
			->method('purge')
			->with('vendor/extension');
		$phpbb_extension_manager->expects($this->never())
			->method('disable');

		$manager = $this->get_manager($phpbb_extension_manager);
		$manager->set_purge_on_remove(true);
		$manager->pre_remove(['vendor/extension' => '*'], new null_io());

		$this->addToAssertionCount(1);
	}

	public function test_start_managing_restores_extension_when_install_fails(): void
	{
		$install_error = new base_runtime_exception('COMPOSER_OPERATION_IN_PROGRESS');

		$phpbb_extension_manager = $this->get_manageable_extension_manager();
		$phpbb_extension_manager->expects($this->once())
			->method('disable')
			->with('vendor/extension');
		$phpbb_extension_manager->expects($this->once())
			->method('enable')
			->with('vendor/extension');

		$installer = $this->createMock(installer::class);
		$installer->method('get_installed_packages')->willReturn([]);
		$installer->expects($this->once())
			->method('install')
			->willThrowException($install_error);

		$renames = [];
		$filesystem = $this->createMock(filesystem::class);
		$filesystem->expects($this->exactly(2))
			->method('rename')
			->willReturnCallback(function (...$arguments) use (&$renames) {
				$renames[] = $arguments;
			});
		$filesystem->expects($this->never())
			->method('remove');

		try
		{
			$this->get_manager($phpbb_extension_manager, $installer, $filesystem)
				->start_managing('vendor/extension', new null_io());
			$this->fail('A failed install should be reported.');
		}
		catch (runtime_exception $e)
		{
			$this->assertSame('EXTENSIONS_CANNOT_MANAGE_INSTALL_ERROR', $e->getMessage());
			$this->assertSame($install_error, $e->getPrevious());
		}

		$this->assertSame(['./ext/vendor/extension/', './ext/vendor/extension__backup__'], array_slice($renames[0], 0, 2));
		$this->assertSame(['./ext/vendor/extension__backup__', './ext/vendor/extension/', true], $renames[1]);
	}

	public function test_start_managing_keeps_installed_files_when_cleanup_fails(): void
	{
		$phpbb_extension_manager = $this->get_manageable_extension_manager();

		$installer = $this->createMock(installer::class);
		$installer->method('get_installed_packages')->willReturn([]);
		$installer->expects($this->once())
			->method('install');

		$filesystem = $this->createMock(filesystem::class);
		// Only the initial backup, the new files must not be replaced again
		$filesystem->expects($this->once())
			->method('rename');
		$filesystem->expects($this->once())
			->method('remove')
			->with('./ext/vendor/extension__backup__')
			->willThrowException(new filesystem_exception('FILESYSTEM_CANNOT_DELETE_FILES'));

		$this->expectException(managed_with_clean_error_exception::class);
		$this->expectExceptionMessage('EXTENSIONS_MANAGED_WITH_CLEAN_ERROR');

		$this->get_manager($phpbb_extension_manager, $installer, $filesystem)
			->start_managing('vendor/extension', new null_io());
	}

	/**
	 * Creates a phpBB extension manager with an enabled, manually installed extension.
	 *
	 * @return phpbb_extension_manager&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function get_manageable_extension_manager(): phpbb_extension_manager
	{
		$phpbb_extension_manager = $this->createMock(phpbb_extension_manager::class);
		$phpbb_extension_manager->method('is_available')->willReturn(true);
		$phpbb_extension_manager->method('is_enabled')->willReturn(true);
		$phpbb_extension_manager->method('all_available')->willReturn([]);
		$phpbb_extension_manager->method('get_extension_path')->willReturn('./ext/vendor/extension/');

		return $phpbb_extension_manager;
	}

	/**
	 * Creates an extension manager with mocked dependencies.
	 *
	 * @param phpbb_extension_manager $phpbb_extension_manager phpBB extension manager
	 * @param installer|null          $installer               Composer installer
	 * @param filesystem|null         $filesystem              Filesystem
	 *
	 * @return extension_manager Composer extension manager
	 */
	private function get_manager(phpbb_extension_manager $phpbb_extension_manager, installer|null $installer = null, filesystem|null $filesystem = null): extension_manager
	{
		$installer ??= $this->createMock(installer::class);
		$filesystem ??= $this->createMock(filesystem::class);

		return new extension_manager(
			$installer,
			$this->createMock(driver_interface::class),
			$phpbb_extension_manager,
			$filesystem,
			'phpbb-extension',
			'EXTENSIONS_',
			'./'
		);
	}
}
