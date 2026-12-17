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

use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

class phpbb_cache_service_test extends phpbb_test_case
{
	public function test_deferred_purge_runs_at_cli_termination_and_can_be_scheduled_again()
	{
		$purges = 0;
		$driver = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$driver->method('purge')->willReturnCallback(static function () use (&$purges) {
			++$purges;
		});
		$dispatcher = new \phpbb\event\dispatcher();
		$config = new \phpbb\config\config([]);
		$cache = new \phpbb\cache\service(
			$driver,
			$config,
			$this->createMock(\phpbb\db\driver\driver_interface::class),
			$dispatcher,
			'',
			'php'
		);

		$language = $this->createMock(\phpbb\language\language::class);
		$language->method('lang')->willReturnArgument(0);
		$application = new \phpbb\console\application('phpBB Console', 'test', $language, $config);
		$application->setAutoExit(false);
		$application->set_dispatcher_with_cache_purge($dispatcher, $cache);
		$application->register('test:defer-purge')->setCode(static function () use ($cache, &$purges) {
			$cache->deferred_purge();
			$cache->deferred_purge();
			self::assertSame(0, $purges);

			return 0;
		});

		$this->assertSame(0, $application->run(new ArrayInput(['command' => 'test:defer-purge']), new NullOutput()));
		$this->assertSame(1, $purges);
		$dispatcher->trigger_event('core.garbage_collection');
		$this->assertSame(1, $purges);

		$cache->deferred_purge();
		$dispatcher->trigger_event('core.garbage_collection');
		$this->assertSame(2, $purges);
		$cache->purge_deferred();
		$this->assertSame(2, $purges);
	}
}
