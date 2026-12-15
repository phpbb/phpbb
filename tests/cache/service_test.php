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

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Contracts\EventDispatcher\Event;

class phpbb_cache_service_test extends phpbb_test_case
{
	public function test_deferred_purge_runs_once_and_can_be_scheduled_again()
	{
		$purges = 0;
		$driver = $this->createMock(\phpbb\cache\driver\driver_interface::class);
		$driver->method('purge')->willReturnCallback(static function () use (&$purges) {
			++$purges;
		});
		$dispatcher = new \phpbb\event\dispatcher();
		$cache = new \phpbb\cache\service(
			$driver,
			new \phpbb\config\config([]),
			$this->createMock(\phpbb\db\driver\driver_interface::class),
			$dispatcher,
			'',
			'php'
		);

		$cache->deferred_purge();
		$cache->deferred_purge();
		$dispatcher->dispatch(new Event(), ConsoleEvents::TERMINATE);
		$this->assertSame(0, $purges);
		$cache->purge_deferred();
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
