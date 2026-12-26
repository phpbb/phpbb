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

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/base.php';

#[Group('functional')]
class phpbb_functional_search_sphinx_test extends phpbb_functional_search_base
{
	protected $search_backend = 'phpbb\search\backend\fulltext_sphinx';
	private static $sphinx_ready;

	protected function setUp(): void
	{
		$sql_layer = substr(self::$config['dbms'], strlen('phpbb\\db\\driver\\'));
		if ($sql_layer !== 'mysqli') // Sphinx search backend runs on MySQL/MariaDB only so far
		{
			$this->markTestSkipped($sql_layer . ': Sphinx search is not supported');
		}

		if (self::$sphinx_ready === null)
		{
			$sphinx_id = self::$config['fulltext_sphinx_id'] ?? 'saw9zf2fdhp1goue';
			$conf_path = is_readable('/etc/sphinxsearch/sphinx.conf')
				? '/etc/sphinxsearch/sphinx.conf'
				: (is_readable('/etc/sphinx/sphinx.conf') ? '/etc/sphinx/sphinx.conf' : '');

			self::$sphinx_ready = $conf_path !== ''
				&& (is_executable('/usr/bin/searchd') || is_executable('/usr/local/bin/searchd'))
				&& strpos((string) file_get_contents($conf_path), 'index_phpbb_' . $sphinx_id . '_main') !== false;
		}

		if (!self::$sphinx_ready)
		{
			$this->markTestSkipped('Sphinx search is not installed or configured for phpBB tests');
		}

		parent::setUp();
	}

	protected function create_search_index($backend = null)
	{
		parent::create_search_index($backend);

		if (!$backend || $this->search_backend == $backend)
		{
			$output = [];
			$retval = null;

			// Rotate index in-place if searchd is running, otherwise build index and start searchd
			exec('sudo -S sh -c "if pidof searchd >/dev/null; then indexer --all --rotate; else indexer --all && service sphinxsearch start; fi" 2>&1', $output, $retval);
			$this->assertSame(0, $retval, "Sphinx index build/start failed:\n" . implode("\n", $output));
		}
	}
}
