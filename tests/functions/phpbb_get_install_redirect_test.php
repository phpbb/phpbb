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

class phpbb_get_install_redirect_test extends phpbb_test_case
{
	public static function data_redirect(): array
	{
		return [
			[
				[
					'SCRIPT_NAME'	=> '/foo/bar/index.php',
					'REQUEST_URI'	=> '/foo/bar/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'SCRIPT_NAME'	=> '/foo/bar/index.php',
					'REQUEST_URI'	=> '/foo/bar/index.php',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'SCRIPT_NAME'	=> '/foo/bar/index.php',
					'REQUEST_URI'	=> '/foo/bar/some/route',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'SCRIPT_NAME'	=> '/foo/bar/app.php',
					'REQUEST_URI'	=> '/foo/bar/app.php/install/',
					'PATH_INFO'		=> '/install/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/bar/app.php/install/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/bar/index.php/install/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/install/forum/index.php',
				],
				'/',
				'/install/forum/install/index.php',
			],
			[
				[
					'PHP_SELF'		=> '/foo/bar/app.php/install/',
					'REQUEST_URI'	=> '/foo/bar/app.php/install/',
					'PATH_INFO'		=> '/install/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/bar/',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/bar/index.php',
				],
				'/',
				'/foo/bar/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/bar',
				],
				'/',
				'/foo/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/',
				],
				'/',
				'/foo/install/index.php',
			],
			[
				[
					'REQUEST_URI'	=> '/foo/index.php',
				],
				'/',
				'/foo/install/index.php',
			],
			[
				[
					'PHP_SELF'		=> '/foo/bar/index.php',
					'REQUEST_URI'	=> '',
				],
				'/',
				'/foo/bar/install/index.php',
			],
		];
	}

	/**
	 * @backupGlobals enabled
	 * @dataProvider data_redirect
	 */
	public function test_install_redirect($server_vars, $phpbb_root_path, $expected)
	{
		$phpEx = 'php';

		unset($_SERVER['SCRIPT_NAME'], $_SERVER['PHP_SELF'], $_SERVER['PATH_INFO'], $_SERVER['REQUEST_URI']);
		$_SERVER = array_merge($_SERVER, $server_vars);

		$this->assertEquals($expected, phpbb_get_install_redirect($phpbb_root_path, $phpEx));
	}
}
