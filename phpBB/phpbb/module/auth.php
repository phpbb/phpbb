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

namespace phpbb\module;

use phpbb\auth\auth as phpbb_auth;
use phpbb\config\config;
use phpbb\event\dispatcher_interface;
use phpbb\extension\manager;
use phpbb\request\request_interface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Evaluates module authorisation expressions (module_auth).
 */
class auth
{
	/** @var phpbb_auth */
	protected $auth;

	/** @var config */
	protected $config;

	/** @var ContainerInterface */
	protected $container;

	/** @var request_interface */
	protected $request;

	/** @var manager */
	protected $extension_manager;

	/** @var dispatcher_interface */
	protected $dispatcher;

	/**
	 * Constructor
	 *
	 * @param phpbb_auth			$auth				Auth object
	 * @param config				$config				Config object
	 * @param ContainerInterface	$container			Service container
	 * @param request_interface		$request			Request object
	 * @param manager				$extension_manager	Extension manager
	 * @param dispatcher_interface	$dispatcher			Event dispatcher
	 */
	public function __construct(
		phpbb_auth $auth,
		config $config,
		ContainerInterface $container,
		request_interface $request,
		manager $extension_manager,
		dispatcher_interface $dispatcher
	)
	{
		$this->auth = $auth;
		$this->config = $config;
		$this->container = $container;
		$this->request = $request;
		$this->extension_manager = $extension_manager;
		$this->dispatcher = $dispatcher;
	}

	/**
	 * Check module authorisation.
	 *
	 * @param string	$module_auth	Module authorisation expression
	 * @param int		$forum_id		Forum ID for local permission checks
	 *
	 * @return bool
	 */
	public function is_authorized(string $module_auth, int $forum_id = 0): bool
	{
		$module_auth = trim($module_auth);

		// Generally allowed to access module if module_auth is empty
		if (!$module_auth)
		{
			return true;
		}

		$auth = $this->auth;
		$config = $this->config;
		$phpbb_container = $this->container;
		$request = $this->request;
		$phpbb_extension_manager = $this->extension_manager;

		// With the code below we make sure only those elements get eval'd we really want to be checked
		preg_match_all('/(?:
			"[^"\\\\]*(?:\\\\.[^"\\\\]*)*"         |
			\'[^\'\\\\]*(?:\\\\.[^\'\\\\]*)*\'     |
			[(),]                                  |
			[^\s(),]+)/x', $module_auth, $match);

		// Valid tokens for auth and their replacements
		$valid_tokens = [
			'acl_([a-z0-9_]+)(,\$id)?'		=> '(int) $auth->acl_get(\'\\1\'\\2)',
			'\$id'							=> '(int) $forum_id',
			'aclf_([a-z0-9_]+)'				=> '(int) $auth->acl_getf_global(\'\\1\')',
			'cfg_([a-z0-9_]+)'				=> '(int) $config[\'\\1\']',
			'diparam_([a-z0-9_\.]+)'		=> '(int) ($phpbb_container->hasParameter(\'\\1\') && $phpbb_container->getParameter(\'\\1\'))',
			'request_([a-zA-Z0-9_]+)'		=> '$request->variable(\'\\1\', false)',
			'ext_([a-zA-Z0-9_/]+)'			=> 'array_key_exists(\'\\1\', $phpbb_extension_manager->all_enabled())',
			'authmethod_([a-z0-9_\\\\]+)'	=> '($config[\'auth_method\'] === \'\\1\')',
		];

		/**
		 * Alter tokens for module authorisation check
		 *
		 * @event core.module_auth
		 * @var	array	valid_tokens		Valid tokens and their auth check
		 *									replacements
		 * @var	string	module_auth			The module_auth of the current
		 *									module
		 * @var	int		forum_id			The current forum_id
		 * @since 3.1.0-a3
		 */
		$vars = ['valid_tokens', 'module_auth', 'forum_id'];
		extract($this->dispatcher->trigger_event('core.module_auth', compact($vars)));

		$tokens = $match[0];
		for ($i = 0, $size = count($tokens); $i < $size; $i++)
		{
			$token = &$tokens[$i];

			switch ($token)
			{
				case ')':
				case '(':
				case '&&':
				case '||':
				case ',':
				break;

				default:
					if (!preg_match('#(?:' . implode(')|(?:', array_keys($valid_tokens)) . ')#', $token))
					{
						$token = '';
					}
				break;
			}
		}

		$module_auth = implode(' ', $tokens);

		// Make sure $id separation is working fine
		$module_auth = str_replace(' , ', ',', $module_auth);

		$module_auth = (string) preg_replace(
			// Array keys with # prepended/appended
			array_map(function ($value) {
				return '#' . $value . '#';
			}, array_keys($valid_tokens)),
			array_values($valid_tokens),
			$module_auth
		);

		$is_auth = false;
		// phpcs:disable Squiz.PHP.Eval
		eval('$is_auth = (int) (' . $module_auth . ');');
		// phpcs:enable Squiz.PHP.Eval

		return (bool) $is_auth;
	}
}
