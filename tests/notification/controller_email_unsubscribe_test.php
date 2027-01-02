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
use phpbb\notification\controller\email_unsubscribe;
use phpbb\notification\manager;
use phpbb\notification\method\email;
use phpbb\notification\type\approve_post;
use phpbb\notification\type\post;
use phpbb\notification\type\update_maintenance;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;

class phpbb_notification_controller_email_unsubscribe_test extends phpbb_database_test_case
{
	protected const EMAIL = 'notification.method.email';

	/** @var \phpbb\db\driver\driver_interface */
	protected $db;

	/** @var email */
	protected $email_method;

	/** @var manager */
	protected $manager;

	/** @var array Template variables of the rendered page */
	protected $template_vars;

	/** @var array Language strings known to the controller, keys are returned for all others */
	protected $lang_strings = [];

	/** @var int[] Users with permission to read the forum */
	protected $readers = [2, 3, 4];

	/** @var \phpbb\user User sending the request */
	protected $user;

	/** @var array Log entries added by the controller */
	protected $log_entries = [];

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/unsubscribe.xml');
	}

	protected function setUp(): void
	{
		parent::setUp();

		$this->db = $this->new_dbal();
		$this->template_vars = [];

		$this->user = $this->createMock(\phpbb\user::class);
		$this->user->data = ['is_registered' => false];
		$this->user->page = ['page' => 'index.php/notifications/unsubscribe?user_id=2&hash=abc'];

		$this->email_method = new email(
			$this->createMock(\phpbb\user_loader::class),
			$this->createMock(\phpbb\user::class),
			new config(['email_unsubscribe_secret' => 'secret', 'email_unsubscribe_expire_days' => 365]),
			$this->createMock(\phpbb\db\driver\driver_interface::class),
			'',
			'php',
			'phpbb_notification_emails',
			$this->createMock(\phpbb\di\service_collection::class),
			$this->createMock(\phpbb\routing\router::class)
		);

		$this->manager = new class(
			// Service collections are array objects as well
			new \ArrayObject([
				'notification.type.post'				=> false,
				'notification.type.approve_post'		=> false,
				'notification.type.update_maintenance'	=> false,
			]),
			[],
			$this->createMock(\Symfony\Component\DependencyInjection\ContainerInterface::class),
			$this->createMock(\phpbb\user_loader::class),
			$this->createMock(\phpbb\event\dispatcher_interface::class),
			$this->db,
			$this->createMock(\phpbb\cache\service::class),
			$this->createMock(\phpbb\language\language::class),
			$this->createMock(\phpbb\user::class),
			'phpbb_notification_types',
			'phpbb_user_notifications'
		) extends manager
		{
			public function get_item_type_class($notification_type_name, $data = [])
			{
				$classes = [
					'notification.type.post'				=> post::class,
					'notification.type.approve_post'		=> approve_post::class,
					'notification.type.update_maintenance'	=> update_maintenance::class,
				];

				if (!isset($classes[$notification_type_name]))
				{
					throw new \RuntimeException('Service not found');
				}

				return (new \ReflectionClass($classes[$notification_type_name]))->newInstanceWithoutConstructor();
			}
		};
	}

	protected function handle(int $user_id, string $type = 'notification.type.post', string $mode = 'topic', int $item_id = 1, array $post = [], array $overrides = [], bool $resign = false): Response
	{
		$email = ['2' => 'two@example.com', '3' => 'three@example.com', '4' => 'four@example.com'][$user_id];
		$user_row = ['user_id' => $user_id, 'user_email' => $email];
		$params = $this->email_method->get_unsubscribe_params($user_row, $type, $mode, $item_id);

		// Sign overridden parameters, e.g. to create links of the past
		if ($resign)
		{
			$params = array_merge($params, $overrides);
			unset($params['hash']);
			$params['hash'] = (new \ReflectionMethod($this->email_method, 'sign_unsubscribe'))->invoke($this->email_method, $user_row, array_values($params));
			$overrides = [];
		}

		$helper = $this->createMock(\phpbb\controller\helper::class);
		$helper->method('route')->willReturn('action');
		$helper->method('render')->willReturnCallback(function () {
			return new Response('page');
		});
		$helper->method('message')->willReturnCallback(function ($message, $parameters, $title, $code) {
			return new Response($message, $code);
		});

		$language = $this->createMock(\phpbb\language\language::class);
		$language->method('is_set')->willReturnCallback(fn ($key) => isset($this->lang_strings[$key]));
		$language->method('lang')->willReturnCallback(fn ($key, ...$args) => $this->lang_strings[$key] ?? implode(': ', [$key, ...$args]));

		$log = $this->createMock(\phpbb\log\log_interface::class);
		$log->method('add')->willReturnCallback(function ($mode, $user_id, $ip, $operation, $time, $data) {
			$this->log_entries[] = [$operation, $data];

			return 1;
		});

		$template = $this->createMock(\phpbb\template\template::class);
		$template->method('assign_vars')->willReturnCallback(function (array $vars) use ($template) {
			$this->template_vars = $vars;

			return $template;
		});

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->method('acl_get_list')->willReturnCallback(function ($user_id, $option, $forum_id) {
			return in_array($user_id, $this->readers, true) ? [$forum_id => [$option => [$user_id]]] : [];
		});

		$controller = new email_unsubscribe(
			$auth,
			$this->db,
			$this->email_method,
			$helper,
			$language,
			$log,
			$this->manager,
			new phpbb_mock_request(array_merge($params, $overrides), $post),
			$template,
			$this->user,
			'phpbb_forums',
			'phpbb_forums_watch',
			'phpbb_topics',
			'phpbb_topics_watch',
			'phpbb_users',
			'php'
		);

		return $controller->handle();
	}

	protected function get_notify(int $user_id, string $item_type, string $method = self::EMAIL): int|false
	{
		$sql = 'SELECT notify
			FROM phpbb_user_notifications
			WHERE user_id = ' . $user_id . "
				AND item_type = '" . $this->db->sql_escape($item_type) . "'
				AND method = '" . $this->db->sql_escape($method) . "'";
		$result = $this->db->sql_query($sql);
		$notify = $this->db->sql_fetchfield('notify');
		$this->db->sql_freeresult($result);

		return $notify === false ? false : (int) $notify;
	}

	protected function get_massemail(int $user_id): int
	{
		$result = $this->db->sql_query('SELECT user_allow_massemail FROM phpbb_users WHERE user_id = ' . $user_id);
		$massemail = $this->db->sql_fetchfield('user_allow_massemail');
		$this->db->sql_freeresult($result);

		return (int) $massemail;
	}

	protected function get_watch_status(string $table, string $column, int $user_id): int|false
	{
		$result = $this->db->sql_query("SELECT notify_status FROM $table WHERE $column = 1 AND user_id = $user_id");
		$status = $this->db->sql_fetchfield('notify_status');
		$this->db->sql_freeresult($result);

		return $status === false ? false : (int) $status;
	}

	public function test_invalid_signature_changes_nothing(): void
	{
		$response = $this->handle(2, post: ['List-Unsubscribe' => 'One-Click'], overrides: ['hash' => str_repeat('0', 64)]);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
	}

	public function test_responses_keep_link_private(): void
	{
		$response = $this->handle(2, post: ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
		$this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
		$this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
	}

	public function test_signed_link_is_removed_from_current_page(): void
	{
		$this->handle(2, 'notification.type.post', '', 0);

		$this->assertSame('index.php/notifications/unsubscribe', $this->user->page['page']);
	}

	public function test_registered_user_without_signature_is_redirected_to_settings(): void
	{
		global $config, $user;

		$config = new config([
			'force_server_vars'	=> true,
			'server_protocol'	=> 'https://',
			'server_name'		=> 'example.com',
			'server_port'		=> 443,
			'script_path'		=> '/phpBB',
			'cookie_secure'		=> true,
		]);
		$user = $this->user;
		$this->user->data['is_registered'] = true;

		$response = $this->handle(2, overrides: ['hash' => '']);

		$this->assertSame(Response::HTTP_FOUND, $response->getStatusCode());
		$this->assertSame('https://example.com/phpBB/ucp.php?i=ucp_notifications&mode=notification_options', $response->headers->get('Location'));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
	}

	public function test_registered_user_with_invalid_signature_is_not_redirected(): void
	{
		$this->user->data['is_registered'] = true;

		$response = $this->handle(2, overrides: ['hash' => str_repeat('0', 64)]);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
	}

	public function test_guest_without_signature_gets_message(): void
	{
		$response = $this->handle(2, overrides: ['hash' => '']);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
		$this->assertSame('EMAIL_UNSUBSCRIBE_LINK_INVALID', $response->getContent());
	}

	public function test_expired_link_changes_nothing(): void
	{
		$response = $this->handle(2, post: ['List-Unsubscribe' => 'One-Click'], overrides: ['time' => time() - 400 * 86400], resign: true);

		$this->assertSame(Response::HTTP_GONE, $response->getStatusCode());
		$this->assertSame('', $response->getContent());
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
	}

	public function test_expired_link_shows_message(): void
	{
		$response = $this->handle(2, overrides: ['time' => time() - 400 * 86400], resign: true);

		$this->assertSame(Response::HTTP_GONE, $response->getStatusCode());
		$this->assertSame('EMAIL_UNSUBSCRIBE_LINK_EXPIRED', $response->getContent());
	}

	public function test_one_click_stops_watching_topic_only(): void
	{
		$response = $this->handle(2, post: ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertSame('', $response->getContent());
		$this->assertFalse($this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
		$this->assertSame(0, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 3));
		$this->assertSame(1, $this->get_watch_status('phpbb_forums_watch', 'forum_id', 2));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_massemail(2));
	}

	public function test_one_click_stops_watching_forum_only(): void
	{
		$this->handle(2, 'notification.type.forum', 'forum', 1, ['List-Unsubscribe' => 'One-Click']);

		$this->assertFalse($this->get_watch_status('phpbb_forums_watch', 'forum_id', 2));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
		$this->assertFalse($this->get_notify(2, 'notification.type.forum'));
	}

	public function test_one_click_for_item_no_longer_watched(): void
	{
		$response = $this->handle(4, post: ['List-Unsubscribe' => 'One-Click']);

		// Turning off the whole type instead would add a row with notify = 0
		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertFalse($this->get_notify(4, 'notification.type.post'));
	}

	public function test_one_click_for_merged_topic_fails(): void
	{
		// Merging moves the subscription to the target topic and deletes the old topic
		$this->db->sql_query('UPDATE phpbb_topics_watch SET topic_id = 20 WHERE topic_id = 1');
		$this->db->sql_query('DELETE FROM phpbb_topics WHERE topic_id = 1');

		$response = $this->handle(2, post: ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame([], $this->log_entries);
	}

	public function test_one_click_for_deleted_forum_fails(): void
	{
		// Deleting a forum deletes its subscriptions as well
		$this->db->sql_query('DELETE FROM phpbb_forums_watch WHERE forum_id = 1');
		$this->db->sql_query('DELETE FROM phpbb_forums WHERE forum_id = 1');

		$response = $this->handle(2, 'notification.type.forum', 'forum', 1, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
		$this->assertSame([], $this->log_entries);
	}

	public function test_one_click_for_forum_no_longer_watched(): void
	{
		$this->db->sql_query('DELETE FROM phpbb_forums_watch WHERE forum_id = 1');

		$response = $this->handle(2, 'notification.type.forum', 'forum', 1, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertSame([], $this->log_entries);
	}

	public function test_one_click_stops_type_only(): void
	{
		$response = $this->handle(2, 'notification.type.post', '', 0, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_notify(2, 'moderation_queue'));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post', 'notification.method.board'));
		$this->assertSame(1, $this->get_notify(3, 'notification.type.post'));
		$this->assertSame(1, $this->get_massemail(2));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
	}

	public function test_repeated_one_click_for_type_logs_once(): void
	{
		$this->handle(2, 'notification.type.post', '', 0, ['List-Unsubscribe' => 'One-Click']);
		$response = $this->handle(2, 'notification.type.post', '', 0, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_OK, $response->getStatusCode());
		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertCount(1, $this->log_entries);
		$this->assertSame('LOG_USER_EMAIL_UNSUBSCRIBE_TYPE', $this->log_entries[0][0]);
	}

	public function test_one_click_uses_shared_preference(): void
	{
		$this->handle(2, 'notification.type.approve_post', '', 0, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(0, $this->get_notify(2, 'moderation_queue'));
		$this->assertFalse($this->get_notify(2, 'notification.type.approve_post'));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
	}

	public function test_one_click_with_removed_type(): void
	{
		$response = $this->handle(2, 'notification.type.removed', '', 0, ['List-Unsubscribe' => 'One-Click']);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
	}

	public function test_page_without_chosen_scope_changes_nothing(): void
	{
		$response = $this->handle(2, 'notification.type.post', '', 0, ['unsubscribe' => 'Unsubscribe']);

		$this->assertSame('page', $response->getContent());
		$this->assertArrayNotHasKey('S_EMAIL_UNSUBSCRIBE_DONE', $this->template_vars);
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_massemail(2));
	}

	public function test_item_scope_needs_watched_item(): void
	{
		$this->handle(4, 'notification.type.post', '', 0, ['unsubscribe' => 'Unsubscribe', 'scope' => 'item']);

		$this->assertArrayNotHasKey('S_EMAIL_UNSUBSCRIBE_DONE', $this->template_vars);
		$this->assertFalse($this->template_vars['S_EMAIL_UNSUBSCRIBE_GONE']);
	}

	public function test_unsubscribe_topic(): void
	{
		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'item']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertFalse($this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
		$this->assertSame(0, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 3));
		$this->assertSame(1, $this->get_watch_status('phpbb_forums_watch', 'forum_id', 2));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
	}

	public function test_repeated_unsubscribe_from_item_logs_once(): void
	{
		$post = ['unsubscribe' => 'Unsubscribe', 'scope' => 'item'];

		$this->handle(2, post: $post);
		$this->template_vars = [];
		$this->handle(2, post: $post);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertFalse($this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
		$this->assertCount(1, $this->log_entries);
	}

	public function test_unsubscribe_from_merged_topic_shows_error(): void
	{
		// Merging moves the subscription to the target topic and deletes the old topic
		$this->db->sql_query('UPDATE phpbb_topics_watch SET topic_id = 20 WHERE topic_id = 1');
		$this->db->sql_query('DELETE FROM phpbb_topics WHERE topic_id = 1');

		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'item']);

		$this->assertArrayNotHasKey('S_EMAIL_UNSUBSCRIBE_DONE', $this->template_vars);
		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_GONE']);
		$this->assertSame('', $this->template_vars['EMAIL_UNSUBSCRIBE_ITEM']);
		$this->assertSame([], $this->log_entries);
	}

	public static function missing_item_data(): array
	{
		return [
			'watched topic'			=> ['notification.type.post', 'topic', [], false, false],
			'watched forum'			=> ['notification.type.forum', 'forum', [], false, false],
			'topic not watched'		=> ['notification.type.post', 'topic', ['DELETE FROM phpbb_topics_watch WHERE topic_id = 1'], false, true],
			'forum not watched'		=> ['notification.type.forum', 'forum', ['DELETE FROM phpbb_forums_watch WHERE forum_id = 1'], false, true],
			'merged topic'			=> ['notification.type.post', 'topic', ['UPDATE phpbb_topics_watch SET topic_id = 20 WHERE topic_id = 1', 'DELETE FROM phpbb_topics WHERE topic_id = 1'], true, false],
			'deleted forum'			=> ['notification.type.forum', 'forum', ['DELETE FROM phpbb_forums_watch WHERE forum_id = 1', 'DELETE FROM phpbb_forums WHERE forum_id = 1'], true, false],
		];
	}

	#[DataProvider('missing_item_data')]
	public function test_page_explains_missing_item(string $type, string $mode, array $setup_sql, bool $gone, bool $not_watching): void
	{
		foreach ($setup_sql as $sql)
		{
			$this->db->sql_query($sql);
		}

		// The generic label is enough here, titles would have to be censored
		$this->readers = [];

		$this->handle(2, $type, $mode);

		$this->assertSame($gone, $this->template_vars['S_EMAIL_UNSUBSCRIBE_GONE']);
		$this->assertSame($not_watching, $this->template_vars['S_EMAIL_UNSUBSCRIBE_NOT_WATCHING']);
		$this->assertSame($gone || $not_watching, $this->template_vars['EMAIL_UNSUBSCRIBE_ITEM'] === '');
		$this->assertSame([], $this->log_entries);
	}

	public function test_page_without_watch_item_shows_no_notice(): void
	{
		$this->handle(2, 'notification.type.post', '', 0);

		$this->assertFalse($this->template_vars['S_EMAIL_UNSUBSCRIBE_GONE']);
		$this->assertFalse($this->template_vars['S_EMAIL_UNSUBSCRIBE_NOT_WATCHING']);
	}

	public function test_unsubscribe_forum(): void
	{
		$this->handle(2, 'notification.type.forum', 'forum', 1, ['unsubscribe' => 'Unsubscribe', 'scope' => 'item']);

		$this->assertFalse($this->get_watch_status('phpbb_forums_watch', 'forum_id', 2));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
	}

	public function test_unsubscribe_type(): void
	{
		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'type']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_notify(2, 'moderation_queue'));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
	}

	public static function item_label_data(): array
	{
		return [
			'readable topic'	=> ['notification.type.post', 'topic', [2], ITEM_APPROVED, '', 'EMAIL_UNSUBSCRIBE_SCOPE_TOPIC: Topic title'],
			'unreadable topic'	=> ['notification.type.post', 'topic', [3], ITEM_APPROVED, '', 'EMAIL_UNSUBSCRIBE_SCOPE_TOPIC_GENERIC'],
			'deleted topic'		=> ['notification.type.post', 'topic', [2], ITEM_DELETED, '', 'EMAIL_UNSUBSCRIBE_SCOPE_TOPIC_GENERIC'],
			'password topic'	=> ['notification.type.post', 'topic', [2], ITEM_APPROVED, 'password', 'EMAIL_UNSUBSCRIBE_SCOPE_TOPIC_GENERIC'],
			'readable forum'	=> ['notification.type.forum', 'forum', [2], ITEM_APPROVED, '', 'EMAIL_UNSUBSCRIBE_SCOPE_FORUM: Forum title'],
			'unreadable forum'	=> ['notification.type.forum', 'forum', [3], ITEM_APPROVED, '', 'EMAIL_UNSUBSCRIBE_SCOPE_FORUM_GENERIC'],
			'password forum'	=> ['notification.type.forum', 'forum', [2], ITEM_APPROVED, 'password', 'EMAIL_UNSUBSCRIBE_SCOPE_FORUM: Forum title'],
		];
	}

	#[DataProvider('item_label_data')]
	public function test_item_title_needs_read_permission(string $type, string $mode, array $readers, int $visibility, string $forum_password, string $expected): void
	{
		global $cache, $user;

		// Needed to censor the title
		$cache = new phpbb_mock_cache();
		$user = new phpbb_mock_user();
		$user->optionset('viewcensors', true);

		$this->readers = $readers;
		$this->db->sql_query('UPDATE phpbb_topics SET topic_visibility = ' . $visibility . ' WHERE topic_id = 1');
		$this->db->sql_query("UPDATE phpbb_forums SET forum_password = '" . $this->db->sql_escape($forum_password) . "' WHERE forum_id = 1");

		$this->handle(2, $type, $mode);

		$this->assertSame($expected, $this->template_vars['EMAIL_UNSUBSCRIBE_ITEM']);
	}

	public static function item_log_data(): array
	{
		$one_click = ['List-Unsubscribe' => 'One-Click'];
		$page = ['unsubscribe' => 'Unsubscribe', 'scope' => 'item'];

		return [
			'readable topic, one-click'		=> ['notification.type.post', 'topic', [2], $one_click, 'LOG_USER_EMAIL_UNSUBSCRIBE_TOPIC'],
			'readable topic, page'			=> ['notification.type.post', 'topic', [2], $page, 'LOG_USER_EMAIL_UNSUBSCRIBE_TOPIC'],
			'unreadable topic, one-click'	=> ['notification.type.post', 'topic', [], $one_click, 'LOG_USER_EMAIL_UNSUBSCRIBE_TOPIC'],
			'unreadable topic, page'		=> ['notification.type.post', 'topic', [], $page, 'LOG_USER_EMAIL_UNSUBSCRIBE_TOPIC'],
			'readable forum, one-click'		=> ['notification.type.forum', 'forum', [2], $one_click, 'LOG_USER_EMAIL_UNSUBSCRIBE_FORUM'],
			'unreadable forum, page'		=> ['notification.type.forum', 'forum', [], $page, 'LOG_USER_EMAIL_UNSUBSCRIBE_FORUM'],
		];
	}

	#[DataProvider('item_log_data')]
	public function test_unsubscribe_item_logs_id(string $type, string $mode, array $readers, array $post, string $operation): void
	{
		$this->readers = $readers;

		$this->handle(2, $type, $mode, 1, $post);

		$this->assertFalse($this->get_watch_status('phpbb_' . $mode . 's_watch', $mode . '_id', 2));
		$this->assertSame([[$operation, ['reportee_id' => 2, 1]]], $this->log_entries);
	}

	public function test_unsubscribe_type_logs_id(): void
	{
		// The log must not depend on the language of the request
		$this->lang_strings = ['NOTIFICATION_TYPE_POST' => 'Replies to watched topics'];

		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'type']);

		$this->assertSame([['LOG_USER_EMAIL_UNSUBSCRIBE_TYPE', ['reportee_id' => 2, 'notification.type.post']]], $this->log_entries);
	}

	public function test_unsubscribe_disabled_type_stays_disabled(): void
	{
		$this->db->sql_query("UPDATE phpbb_user_notifications SET notify = 0 WHERE user_id = 2 AND item_type = 'notification.type.post'");

		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'type']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame([], $this->log_entries);
	}

	public function test_unsubscribe_type_without_stored_preference_changes_nothing(): void
	{
		$this->handle(4, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'type']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertFalse($this->get_notify(4, 'notification.type.post'));
		$this->assertSame([], $this->log_entries);
	}

	public function test_unsubscribe_all(): void
	{
		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'all']);

		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(0, $this->get_notify(2, 'moderation_queue'));
		$this->assertSame(0, $this->get_massemail(2));

		// Board notifications, watched items and other users are not affected
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post', 'notification.method.board'));
		$this->assertSame(1, $this->get_watch_status('phpbb_topics_watch', 'topic_id', 2));
		$this->assertSame(1, $this->get_watch_status('phpbb_forums_watch', 'forum_id', 2));
		$this->assertSame(1, $this->get_notify(3, 'notification.type.post'));
		$this->assertSame(1, $this->get_massemail(3));
	}

	public static function repeated_unsubscribe_all_data(): array
	{
		return [
			'notifications and mass emails'	=> [''],
			'mass emails only'				=> ['UPDATE phpbb_user_notifications SET notify = 0 WHERE user_id = 2'],
			'notifications only'			=> ['UPDATE phpbb_users SET user_allow_massemail = 0 WHERE user_id = 2'],
		];
	}

	#[DataProvider('repeated_unsubscribe_all_data')]
	public function test_repeated_unsubscribe_all_logs_once(string $setup_sql): void
	{
		if ($setup_sql !== '')
		{
			$this->db->sql_query($setup_sql);
		}

		$post = ['unsubscribe' => 'Unsubscribe', 'scope' => 'all'];

		$this->handle(2, post: $post);
		$this->template_vars = [];
		$this->handle(2, post: $post);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertSame([['LOG_USER_EMAIL_UNSUBSCRIBE_ALL', ['reportee_id' => 2]]], $this->log_entries);
	}

	public function test_unsubscribe_all_keeps_types_without_unsubscribe(): void
	{
		$this->handle(2, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'all']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.update_maintenance'));
	}

	public static function type_without_unsubscribe_data(): array
	{
		return [
			'one-click'	=> [['List-Unsubscribe' => 'One-Click'], ''],
			'type'		=> [['unsubscribe' => 'Unsubscribe', 'scope' => 'type'], 'EMAIL_UNSUBSCRIBE_LINK_INVALID'],
			'all'		=> [['unsubscribe' => 'Unsubscribe', 'scope' => 'all'], 'EMAIL_UNSUBSCRIBE_LINK_INVALID'],
		];
	}

	#[DataProvider('type_without_unsubscribe_data')]
	public function test_signed_link_for_type_without_unsubscribe_changes_nothing(array $post, string $content): void
	{
		$response = $this->handle(2, 'notification.type.update_maintenance', '', 0, $post);

		$this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
		$this->assertSame($content, $response->getContent());
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(1, $this->get_massemail(2));
		$this->assertSame([], $this->log_entries);
	}

	public function test_unsubscribe_all_without_anything_enabled(): void
	{
		$this->handle(4, post: ['unsubscribe' => 'Unsubscribe', 'scope' => 'all']);

		$this->assertTrue($this->template_vars['S_EMAIL_UNSUBSCRIBE_DONE']);
		$this->assertSame(0, $this->get_massemail(4));
		$this->assertSame([], $this->log_entries);
	}

	public function test_manager_ignores_other_methods_and_users(): void
	{
		$this->assertTrue($this->manager->disable_email_subscriptions(2));
		$this->assertFalse($this->manager->disable_email_subscriptions(2));

		$this->assertSame(0, $this->get_notify(2, 'notification.type.post'));
		$this->assertSame(0, $this->get_notify(2, 'moderation_queue'));
		$this->assertSame(1, $this->get_notify(2, 'notification.type.post', 'notification.method.board'));
		$this->assertSame(1, $this->get_notify(3, 'notification.type.post'));
	}

	public function test_manager_is_subscribed(): void
	{
		$this->assertTrue($this->manager->is_subscribed(2, 'notification.type.post', self::EMAIL));
		$this->assertTrue($this->manager->is_subscribed(2, 'notification.type.post', 'notification.method.board'));
		$this->assertFalse($this->manager->is_subscribed(4, 'notification.type.post', self::EMAIL));

		$this->manager->disable_email_subscriptions(2);

		$this->assertFalse($this->manager->is_subscribed(2, 'notification.type.post', self::EMAIL));
	}

	public function test_manager_subscription_option(): void
	{
		$this->assertSame('moderation_queue', $this->manager->get_subscription_option('notification.type.approve_post')['id']);
		$this->assertSame('notification.type.post', $this->manager->get_subscription_option('notification.type.post')['id']);
		$this->assertNull($this->manager->get_subscription_option('notification.type.removed'));
	}
}
