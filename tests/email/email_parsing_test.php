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

use PHPUnit\Framework\Attributes\DataProvider;

class phpbb_email_parsing_test extends phpbb_test_case
{
	/** @var \messenger */
	protected $messenger;

	/** @var \ReflectionProperty */
	protected $reflection_template_property;

	/** @var \phpbb\messenger\method\email */
	protected $email;

	protected function setUp(): void
	{
		global $phpbb_container, $config, $phpbb_root_path, $phpEx, $request, $user;

		$phpbb_container = new phpbb_mock_container_builder;

		$config = new \phpbb\config\config(array(
			'board_email_sig'     => '-- Thanks, The Management',
			'sitename' 			=> 'yourdomain.com',
			'default_lang'		=> 'en',
		));
		$phpbb_container->set('config', $config);

		$request = new phpbb_mock_request;
		$symfony_request = new \phpbb\symfony_request(
			$request
		);
		$filesystem = new \phpbb\filesystem\filesystem();
		$phpbb_path_helper = new \phpbb\path_helper(
			$symfony_request,
			$request,
			$phpbb_root_path,
			$phpEx
		);
		$phpbb_container->set('path_helper', $phpbb_path_helper);
		$phpbb_container->set('filesystem', $filesystem);

		$cache_path = $phpbb_root_path . 'cache/' . PHPBB_ENVIRONMENT . '/twig';
		$phpbb_container->setParameter('core.template.cache_path', $cache_path);

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');
		$user->data['user_lang'] = 'en';
		$phpbb_container->set('user', $user);
		$extension_manager = new phpbb_mock_extension_manager(
			__DIR__ . '/',
			array(
				'vendor2/foo' => array(
					'ext_name' => 'vendor2/foo',
					'ext_active' => '1',
					'ext_path' => 'ext/vendor2/foo/',
				),
			)
		);
		$phpbb_container->set('ext.manager', $extension_manager);

		$assets_bag = new \phpbb\template\assets_bag();
		$phpbb_container->set('assets.bag', $assets_bag);

		$context = new \phpbb\template\context();
		$dispatcher = new \phpbb\event\dispatcher();
		$twig = new \phpbb\template\twig\environment(
			$assets_bag,
			$config,
			$filesystem,
			$phpbb_path_helper,
			$cache_path,
			null,
			new \phpbb\template\twig\loader(''),
			$dispatcher,
			array(
				'cache'			=> false,
				'debug'			=> false,
				'auto_reload'	=> true,
				'autoescape'	=> false,
			)
		);
		$twig_extension = new \phpbb\template\twig\extension($context, $twig, $lang);
		$phpbb_container->set('template.twig.extensions.phpbb', $twig_extension);

		$twig_extensions_collection = new \phpbb\di\service_collection($phpbb_container);
		$twig_extensions_collection->add('template.twig.extensions.phpbb');
		$phpbb_container->set('template.twig.extensions.collection', $twig_extensions_collection);

		$twig->addExtension($twig_extension);
		$twig_lexer = new \phpbb\template\twig\lexer($twig);
		$phpbb_container->set('template.twig.lexer', $twig_lexer);
		$phpbb_container->set('dispatcher', $dispatcher);
		$phpbb_container->set('language', $lang);
		$phpbb_container->set('request', $request);

		$db = $this->getMockBuilder('\phpbb\db\driver\mysqli')
			->disableOriginalConstructor()
			->getMock();
		$auth = $this->createMock('\phpbb\auth\auth');
		$log = new \phpbb\log\log($db, $user, $auth, $dispatcher, $phpbb_root_path, 'adm/', $phpEx, LOG_TABLE);
		$phpbb_container->set('log', $log);
		$phpbb_container->setParameter('core.root_path', $phpbb_root_path);
		$phpbb_container->setParameter('core.php_ext', $phpEx);

		$core_cache_dir = $phpbb_root_path . 'cache/' . PHPBB_ENVIRONMENT . '/';
		$phpbb_container->setParameter('core.cache_dir', $core_cache_dir);

		$core_messenger_queue_file = $core_cache_dir . 'queue.' . $phpEx;
		$phpbb_container->setParameter('core.messenger_queue_file', $core_messenger_queue_file);

		$messenger_method_collection = new \phpbb\di\service_collection($phpbb_container);
		$messenger_method_collection->add('messenger.method.email');
		$phpbb_container->set('messenger.method_collection', $messenger_method_collection);

		$messenger_queue = new \phpbb\messenger\queue($config, $dispatcher, $messenger_method_collection, $core_messenger_queue_file);
		$phpbb_container->set('messenger.queue', $messenger_queue);

		$this->email = new \phpbb\messenger\method\email(
			$assets_bag,
			$config,
			$dispatcher,
			$lang,
			$messenger_queue,
			$phpbb_path_helper,
			$request,
			$twig_extensions_collection,
			$twig_lexer,
			$user,
			$phpbb_root_path,
			$cache_path,
			$extension_manager,
			$log
		);
		$phpbb_container->set('messenger.method.email', $this->email);

		$reflection = new ReflectionObject($this->email);
		$this->reflection_template_property = $reflection->getProperty('template');
	}

	public static function email_parsing_data()
	{
		return array(
			array('Author username', 'Any forum', 'The topic title', 'Dear user'),
			array('0', 'Any forum', 'The topic title', 'Dear user'),
		);
	}

	#[DataProvider('email_parsing_data')]
	public function test_email_parsing($author_name, $forum_name, $topic_title, $username)
	{
		global $config, $phpEx, $user;

		$this->email->set_addresses($user->data);

		$this->email->assign_vars(array(
			'EMAIL_SIG'	=> str_replace('<br />', "\n", "-- \n" . html_entity_decode($config['board_email_sig'], ENT_COMPAT)),
			'SITENAME'	=> html_entity_decode($config['sitename'], ENT_COMPAT),

			'AUTHOR_NAME'				=> $author_name,
			'FORUM_NAME'				=> $forum_name,
			'TOPIC_TITLE'				=> $topic_title,
			'USERNAME'					=> $username,

			'U_FORUM'					=> generate_board_url() . "/viewforum.{$phpEx}?f=1",
			'U_STOP_WATCHING_FORUM'		=> generate_board_url() . "/viewforum.{$phpEx}?uid=2&f=1&unwatch=forum",
		));
		$this->email->template('newtopic_notify', $user->data['user_lang'], '', '');

		$reflection_template = $this->reflection_template_property->getValue($this->email);
		$msg = trim($reflection_template->assign_display('body'));

		$this->assertStringContainsString($author_name, $msg);
		$this->assertStringContainsString($forum_name, $msg);
		$this->assertStringContainsString($topic_title, $msg);
		$this->assertStringContainsString($username, $msg);
		$this->assertStringContainsString(html_entity_decode($config['sitename'], ENT_COMPAT), $msg);
		$this->assertStringContainsString(str_replace('<br />', "\n", "-- \n" . html_entity_decode($config['board_email_sig'], ENT_COMPAT)), $msg);
		$this->assertStringNotContainsString('EMAIL_SIG', $msg);
		$this->assertStringNotContainsString('U_STOP_WATCHING_FORUM', $msg);
	}

	protected function get_additional_headers(): array
	{
		$reflection = new ReflectionProperty($this->email, 'additional_headers');

		return $reflection->getValue($this->email);
	}

	protected function get_message(): string
	{
		$reflection = new ReflectionProperty($this->email, 'msg');

		return $reflection->getValue($this->email);
	}

	public function test_list_unsubscribe_set_by_code(): void
	{
		$this->email->template('topic_notify', 'en');
		$this->email->set_list_unsubscribe('https://example.com/unsubscribe?u=2');
		$this->email->prepare_message();

		$headers = $this->get_additional_headers();
		$this->assertSame('<https://example.com/unsubscribe?u=2>', $headers['List-Unsubscribe']);
		$this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
	}

	public function test_list_unsubscribe_without_one_click_for_http(): void
	{
		$this->email->template('topic_notify', 'en');
		$this->email->set_list_unsubscribe('http://example.com/unsubscribe?u=2');
		$this->email->prepare_message();

		$headers = $this->get_additional_headers();
		$this->assertSame('<http://example.com/unsubscribe?u=2>', $headers['List-Unsubscribe']);
		$this->assertArrayNotHasKey('List-Unsubscribe-Post', $headers);
	}

	public function test_list_unsubscribe_http_url_replaces_https_url(): void
	{
		$this->email->template('topic_notify', 'en');
		$this->email->set_list_unsubscribe('https://example.com/unsubscribe?u=2');
		$this->email->set_list_unsubscribe('http://example.com/unsubscribe?u=2');
		$this->email->prepare_message();

		$headers = $this->get_additional_headers();
		$this->assertSame('<http://example.com/unsubscribe?u=2>', $headers['List-Unsubscribe']);
		$this->assertArrayNotHasKey('List-Unsubscribe-Post', $headers);
	}

	public function test_list_unsubscribe_from_template_line_without_code(): void
	{
		$this->email->template('legacy_unsubscribe', 'en', __DIR__ . '/fixtures');
		$this->email->prepare_message();

		$headers = $this->get_additional_headers();
		$this->assertSame('<https://example.com/legacy>', $headers['List-Unsubscribe']);
		$this->assertArrayNotHasKey('List-Unsubscribe-Post', $headers);
		$this->assertStringNotContainsString('List-Unsubscribe', $this->get_message());
	}

	public function test_list_unsubscribe_set_by_code_wins_over_template_line(): void
	{
		$this->email->template('legacy_unsubscribe', 'en', __DIR__ . '/fixtures');
		$this->email->set_list_unsubscribe('https://example.com/unsubscribe?u=2');
		$this->email->prepare_message();

		$headers = $this->get_additional_headers();
		$this->assertSame('<https://example.com/unsubscribe?u=2>', $headers['List-Unsubscribe']);
		$this->assertSame('List-Unsubscribe=One-Click', $headers['List-Unsubscribe-Post']);
		$this->assertStringNotContainsString('List-Unsubscribe', $this->get_message());
	}

	public static function unsubscribe_template_data(): array
	{
		return [
			['admin_activate'],
			['bookmark'],
			['group_request'],
			['mention'],
			['post_approved'],
			['post_disapproved'],
			['post_in_queue'],
			['privmsg_notify'],
			['quote'],
			['report_closed'],
			['report_pm'],
			['report_pm_closed'],
			['report_post'],
			['topic_approved'],
			['topic_disapproved'],
			['topic_in_queue'],
		];
	}

	#[DataProvider('unsubscribe_template_data')]
	public function test_templates_contain_unsubscribe_link(string $template): void
	{
		$url = 'https://example.com/unsubscribe?u=2&k=abc';

		$this->email->template($template, 'en');
		$this->email->assign_vars(['U_UNSUBSCRIBE' => $url]);
		$this->email->prepare_message();

		$this->assertStringContainsString("\n" . $url . "\n", $this->get_message());
		$this->assertStringNotContainsString('<!--', $this->get_message());
	}

	public static function watch_template_data(): array
	{
		return [
			['forum_notify', 'U_STOP_WATCHING_FORUM'],
			['newtopic_notify', 'U_STOP_WATCHING_FORUM'],
			['topic_notify', 'U_STOP_WATCHING_TOPIC'],
		];
	}

	#[DataProvider('watch_template_data')]
	public function test_watch_templates_contain_stop_watching_link(string $template, string $variable): void
	{
		$url = 'https://example.com/unsubscribe?u=2&k=abc';

		$this->email->template($template, 'en');
		$this->email->assign_vars([$variable => $url]);
		$this->email->prepare_message();

		$this->assertStringContainsString("\n" . $url . "\n", $this->get_message());
		$this->assertStringNotContainsString('<!--', $this->get_message());

		// The header is set by the notification method, templates must not add their own
		$this->assertStringNotContainsString('List-Unsubscribe', $this->get_message());
		$this->assertArrayNotHasKey('List-Unsubscribe', $this->get_additional_headers());
	}

	public static function settings_link_template_data(): array
	{
		return [
			['update_critical'],
			['update_maintenance'],
			['update_security'],
		];
	}

	#[DataProvider('settings_link_template_data')]
	public function test_templates_contain_settings_link_instead_of_unsubscribe_link(string $template): void
	{
		$settings_url = 'https://example.com/ucp.php?i=ucp_notifications&mode=notification_options';
		$unsubscribe_url = 'https://example.com/unsubscribe?u=2&k=abc';

		$this->email->template($template, 'en');
		$this->email->assign_vars([
			'U_NOTIFICATION_SETTINGS'	=> $settings_url,
			'U_UNSUBSCRIBE'				=> $unsubscribe_url,
		]);
		$this->email->prepare_message();

		$this->assertStringContainsString("\n" . $settings_url . "\n", $this->get_message());
		$this->assertStringNotContainsString($unsubscribe_url, $this->get_message());
	}
}
