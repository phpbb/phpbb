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

namespace phpbb\ucp\controller;

use phpbb\cache\driver\driver_interface as cache_interface;
use phpbb\config\config;
use phpbb\controller\helper as controller_helper;
use phpbb\db\driver\driver_interface;
use phpbb\event\dispatcher_interface;
use phpbb\exception\http_exception;
use phpbb\form\form_helper;
use phpbb\json\sanitizer as json_sanitizer;
use phpbb\language\language;
use phpbb\notification\manager;
use phpbb\path_helper;
use phpbb\request\request_interface;
use phpbb\symfony_request;
use phpbb\user;
use phpbb\user_loader;
use phpbb\webpush\subscription\validator as subscription_validator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Twig\Error\LoaderError;
use Twig\Error\RuntimeError;
use Twig\Error\SyntaxError;

class webpush
{
	/** @var string UCP form token name */
	public const FORM_TOKEN_UCP = 'ucp_webpush';

	/** @var int Maximum number of stored subscriptions per user */
	public const MAX_SUBSCRIPTIONS_PER_USER = 20;

	/** @var int Maximum number of surplus subscriptions removed per query */
	private const SUBSCRIPTION_PRUNE_BATCH_SIZE = 100;

	/** @var int Seconds a user has to wait between two test notifications */
	public const TEST_INTERVAL = 15;

	/** @var config */
	protected $config;

	/** @var controller_helper */
	protected $controller_helper;

	/** @var driver_interface */
	protected $db;

	/** @var dispatcher_interface */
	protected $dispatcher;

	/** @var form_helper */
	protected $form_helper;

	/** @var language */
	protected $language;

	/** @var manager */
	protected $notification_manager;

	/** @var path_helper */
	protected $path_helper;

	/** @var request_interface */
	protected $request;

	/** @var user_loader */
	protected $user_loader;

	/** @var user */
	protected $user;

	/** @var Environment */
	protected $template;

	/** @var string */
	protected $notification_webpush_table;

	/** @var string */
	protected $push_subscriptions_table;

	/** @var cache_interface|null */
	protected $cache;

	/**
	 * Constructor for webpush controller
	 *
	 * @param config $config
	 * @param controller_helper $controller_helper
	 * @param driver_interface $db
	 * @param dispatcher_interface $dispatcher
	 * @param form_helper $form_helper
	 * @param language $language
	 * @param manager $notification_manager
	 * @param path_helper $path_helper
	 * @param request_interface $request
	 * @param user_loader $user_loader
	 * @param user $user
	 * @param Environment $template
	 * @param string $notification_webpush_table
	 * @param string $push_subscriptions_table
	 * @param cache_interface|null $cache Used to rate-limit test notifications
	 */
	public function __construct(config $config, controller_helper $controller_helper, driver_interface $db, dispatcher_interface $dispatcher, form_helper $form_helper, language $language, manager $notification_manager,
								path_helper $path_helper, request_interface $request, user_loader $user_loader, user $user, Environment $template, string $notification_webpush_table, string $push_subscriptions_table,
								cache_interface|null $cache = null)
	{
		$this->config = $config;
		$this->controller_helper = $controller_helper;
		$this->db = $db;
		$this->dispatcher = $dispatcher;
		$this->form_helper = $form_helper;
		$this->language = $language;
		$this->notification_manager = $notification_manager;
		$this->path_helper = $path_helper;
		$this->request = $request;
		$this->user_loader = $user_loader;
		$this->user = $user;
		$this->template = $template;
		$this->notification_webpush_table = $notification_webpush_table;
		$this->push_subscriptions_table = $push_subscriptions_table;
		$this->cache = $cache;
	}

	/**
	 * Handle request to retrieve notification data
	 *
	 * @return JsonResponse
	 */
	public function notification(): JsonResponse
	{
		if (!$this->request->is_ajax() || $this->user->data['is_bot'] || $this->user->data['user_type'] == USER_INACTIVE)
		{
			throw new http_exception(Response::HTTP_FORBIDDEN, 'NO_AUTH_OPERATION');
		}

		return new JsonResponse($this->get_user_notifications(), 200, [], true);
	}

	/**
	 * Get notification data for logged in user
	 *
	 * @return string Notification data
	 */
	private function get_user_notifications(): string
	{
		if ($this->user->id() === ANONYMOUS)
		{
			return $this->get_anonymous_notifications();
		}

		// Subscribe should only be available for logged-in "normal" users
		if ($this->user->data['user_type'] == USER_IGNORE)
		{
			throw new http_exception(Response::HTTP_FORBIDDEN, 'NO_AUTH_OPERATION');
		}

		$item_id = $this->request->variable('item_id', 0);
		$type_id = $this->request->variable('type_id', 0);

		$sql = 'SELECT push_data
			FROM ' . $this->notification_webpush_table . '
			WHERE user_id = ' . (int) $this->user->id() . '
				AND notification_type_id = ' . (int) $type_id . '
				AND item_id = ' . (int) $item_id;
		$result = $this->db->sql_query($sql);
		$notification_data = $this->db->sql_fetchfield('push_data');
		$this->db->sql_freeresult($result);

		if (!$notification_data)
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'AJAX_ERROR_TEXT');
		}

		return $this->get_notification_data($notification_data) ?: '';
	}

	/**
	 * Get notification data for not logged in user via token
	 *
	 * @return string
	 */
	private function get_anonymous_notifications(): string
	{
		$token = $this->request->variable('token', '');

		if ($token)
		{
			$item_id = $this->request->variable('item_id', 0);
			$type_id = $this->request->variable('type_id', 0);
			$user_id = $this->request->variable('user_id', 0);

			$sql = 'SELECT push_data, push_token
				FROM ' . $this->notification_webpush_table . '
				WHERE user_id = ' . (int) $user_id . '
					AND notification_type_id = ' . (int) $type_id . '
					AND item_id = ' . (int) $item_id;
			$result = $this->db->sql_query($sql);
			$notification_row = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);

			if (!$notification_row || !isset($notification_row['push_data']) || !isset($notification_row['push_token']))
			{
				throw new http_exception(Response::HTTP_BAD_REQUEST, 'AJAX_ERROR_TEXT');
			}

			$notification_data = $notification_row['push_data'];
			$push_token = $notification_row['push_token'];

			// Check if passed push token is valid
			$sql = 'SELECT user_form_salt, user_lang
				FROM ' . USERS_TABLE . '
				WHERE user_id = ' . (int) $user_id;
			$result = $this->db->sql_query($sql);
			$row = $this->db->sql_fetchrow($result);
			$this->db->sql_freeresult($result);

			$user_form_token = $row['user_form_salt'];
			$user_lang = $row['user_lang'];

			$expected_push_token = hash('sha256', $user_form_token . $push_token);
			if (hash_equals($expected_push_token, $token))
			{
				if ($user_lang !== $this->language->get_used_language())
				{
					$this->language->set_user_language($user_lang, true);
				}
				return $this->get_notification_data($notification_data) ?: '';
			}
		}

		throw new http_exception(Response::HTTP_FORBIDDEN, 'NO_AUTH_OPERATION');
	}

	/**
	 * Get notification data for output from json encoded data stored in database
	 *
	 * @param string $notification_data Encoded data stored in database
	 *
	 * @return false|string Data for notification output with javascript
	 */
	private function get_notification_data(string $notification_data): false|string
	{
		$row_data = json_decode($notification_data, true);

		// Old notification data is pre-parsed, but its URL may be relative to the board root.
		if (isset($row_data['heading']))
		{
			if (is_string($row_data['url'] ?? null))
			{
				$row_data['url'] = $this->normalize_notification_url($row_data['url']);
			}

			return json_encode($row_data);
		}

		// Get notification from row_data
		$notification = $this->notification_manager->get_item_type_class($row_data['notification_type_name'], $row_data);

		// Load users for notification
		$this->user_loader->load_users($notification->users_to_query());

		return json_encode([
			'heading'	=> html_entity_decode($this->config['sitename'], ENT_QUOTES, 'UTF-8'),
			'title'		=> html_entity_decode(strip_tags($notification->get_title()), ENT_QUOTES, 'UTF-8'),
			'text'		=> html_entity_decode(strip_tags($notification->get_reference()), ENT_QUOTES, 'UTF-8'),
			'url'		=> $this->normalize_notification_url(htmlspecialchars_decode($notification->get_url())),
			'avatar'	=> $notification->get_avatar(),
		]);
	}

	/**
	 * Convert a relative notification URL to an absolute URL
	 *
	 * @param string $url Notification URL
	 * @return string
	 */
	protected function normalize_notification_url(string $url): string
	{
		if (parse_url($url, PHP_URL_SCHEME) !== null)
		{
			return $url;
		}

		$board_url = generate_board_url();

		if (strpos($url, '//') === 0)
		{
			$scheme = parse_url($board_url, PHP_URL_SCHEME);
			return (is_string($scheme) ? $scheme . ':' : '') . $url;
		}

		if (strpos($url, '/') === 0)
		{
			return generate_board_url(true) . $url;
		}

		return $board_url . '/' . preg_replace('#^(?:(?:\.\.?)/)+#', '', $url);
	}

	/**
	 * Handle request to push worker javascript
	 *
	 * @return Response
	 * @throws LoaderError
	 * @throws RuntimeError
	 * @throws SyntaxError
	 */
	public function worker(): Response
	{
		$content = $this->template->render('push_worker.js.twig', [
			'U_WEBPUSH_GET_NOTIFICATION'	=> $this->controller_helper->route('phpbb_ucp_push_get_notification_controller'),
			'ASSETS_VERSION'				=> $this->config['assets_version'],
		]);

		$response = new Response($content);
		$response->headers->set('Content-Type', 'application/javascript; charset=UTF-8');
		$response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate');
		$response->headers->set('X-Robots-Tag', 'noindex, nofollow');

		if (!empty($this->user->data['is_bot']))
		{
			// Let reverse proxies know we detected a bot.
			$response->headers->set('X-PHPBB-IS-BOT', 'yes');
		}

		return $response;
	}

	/**
	 * Check (un)subscribe form for valid link hash
	 *
	 * @throws http_exception If form is invalid or user should not request (un)subscription
	 * @return void
	 */
	protected function check_subscribe_requests(): void
	{
		if (!$this->form_helper->check_form_tokens(self::FORM_TOKEN_UCP))
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'FORM_INVALID');
		}

		// Subscribe should only be available for logged-in "normal" users
		if (!$this->request->is_ajax() || $this->user->id() === ANONYMOUS || $this->user->data['is_bot']
			|| $this->user->data['user_type'] == USER_IGNORE || $this->user->data['user_type'] == USER_INACTIVE)
		{
			throw new http_exception(Response::HTTP_FORBIDDEN, 'NO_AUTH_OPERATION');
		}
	}

	/**
	 * Handle subscribe requests
	 *
	 * @param symfony_request $symfony_request
	 * @return JsonResponse
	 */
	public function subscribe(symfony_request $symfony_request): JsonResponse
	{
		$this->check_subscribe_requests();

		$data = json_sanitizer::decode($symfony_request->request->get('data', ''));
		$endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';
		if ($endpoint === '')
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');
		}
		$previous_endpoint = is_string($data['previous_endpoint'] ?? null) ? $data['previous_endpoint'] : '';

		if (!$this->verify_endpoint($endpoint))
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');
		}

		$subscription_data = $this->get_subscription_write_data($data);
		$subscription_data['user_id'] = $this->user->id();
		$subscription_data['endpoint'] = $endpoint;

		$sql = 'UPDATE ' . $this->push_subscriptions_table . '
			SET ' . $this->db->sql_build_array('UPDATE', [
				'expiration_time'	=> $subscription_data['expiration_time'],
				'p256dh'			=> $subscription_data['p256dh'],
				'auth'				=> $subscription_data['auth'],
			]) . "
			WHERE user_id = " . (int) $this->user->id() . "
				AND endpoint = '" . $this->db->sql_escape($endpoint) . "'";
		$this->db->sql_query($sql);

		if (!$this->db->sql_affectedrows())
		{
			$sql = 'INSERT INTO ' . $this->push_subscriptions_table . ' ' . $this->db->sql_build_array('INSERT', $subscription_data);
			$this->db->sql_query($sql);
		}

		if ($previous_endpoint && $previous_endpoint !== $endpoint)
		{
			$sql = 'DELETE FROM ' . $this->push_subscriptions_table . '
				WHERE user_id = ' . (int) $this->user->id() . "
					AND endpoint = '" . $this->db->sql_escape($previous_endpoint) . "'";
			$this->db->sql_query($sql);
		}

		$this->prune_user_subscriptions($this->user->id());

		return new JsonResponse([
			'success'		=> true,
			'form_tokens'	=> $this->form_helper->get_form_tokens(self::FORM_TOKEN_UCP),
		]);
	}

	/**
	 * Keep only the newest subscriptions for a user
	 *
	 * @param int $user_id User id
	 * @return void
	 */
	protected function prune_user_subscriptions(int $user_id): void
	{
		do
		{
			$sql = 'SELECT subscription_id
				FROM ' . $this->push_subscriptions_table . '
				WHERE user_id = ' . $user_id . '
				ORDER BY subscription_id DESC';
			$result = $this->db->sql_query_limit($sql, self::SUBSCRIPTION_PRUNE_BATCH_SIZE, self::MAX_SUBSCRIPTIONS_PER_USER);
			$surplus = array_map('intval', array_column($this->db->sql_fetchrowset($result), 'subscription_id'));
			$this->db->sql_freeresult($result);

			if (!empty($surplus))
			{
				$sql = 'DELETE FROM ' . $this->push_subscriptions_table . '
					WHERE user_id = ' . $user_id . '
						AND ' . $this->db->sql_in_set('subscription_id', $surplus);
				$this->db->sql_query($sql);
			}
		}
		while (count($surplus) === self::SUBSCRIPTION_PRUNE_BATCH_SIZE);
	}

	/**
	 * Verify that the endpoint is valid and belongs to a known push service
	 *
	 * @param string $endpoint Endpoint URL to verify
	 * @return bool True if endpoint is valid URL and belongs to a known push service, false otherwise
	 */
	protected function verify_endpoint(string $endpoint): bool
	{
		if (!subscription_validator::is_valid_endpoint_url($endpoint))
		{
			return false;
		}

		$parts = parse_url($endpoint);

		// Only allow endpoints for known push services (e.g. Mozilla, Google)
		// See https://github.com/pushpad/known-push-services for list of known services
		$allowed_services = [
			'android.googleapis.com',
			'fcm.googleapis.com',
			'jmt17.google.com',
			'updates.push.services.mozilla.com',
			'updates-autopush.stage.mozaws.net',
			'updates-autopush.dev.mozaws.net',
			'.notify.windows.com',
			'.push.apple.com',
		];

		/**
		 * Event to modify allowed services for web push notifications
		 *
		 * @event core.ucp_webpush_controller_verify_endpoint
		 * @var array allowed_services Allowed exact hosts or leading-dot wildcard suffixes
		 * @since 4.0.0-a2
		 */
		$vars = [
			'allowed_services',
		];
		extract($this->dispatcher->trigger_event('core.ucp_webpush_controller_verify_endpoint', compact($vars)));

		foreach ($allowed_services as $allowed_host)
		{
			$host = strtolower($parts['host']);
			$allowed_host = strtolower($allowed_host);
			if ($allowed_host === '')
			{
				continue;
			}
			if (($allowed_host[0] === '.' && str_ends_with($host, $allowed_host))
				|| ($allowed_host[0] !== '.' && $host === $allowed_host))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Validate and normalize subscription data for database writes
	 *
	 * @param array $data
	 * @return array
	 */
	protected function get_subscription_write_data(array $data): array
	{
		$keys = $data['keys'] ?? [];
		if (!is_array($keys))
		{
			$keys = [];
		}
		$p256dh = is_string($keys['p256dh'] ?? null) ? $keys['p256dh'] : '';
		$auth = is_string($keys['auth'] ?? null) ? $keys['auth'] : '';

		if (!subscription_validator::is_valid($p256dh, $auth))
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'AJAX_ERROR_TEXT');
		}

		return [
			'expiration_time'	=> $this->normalize_subscription_expiration_time($data),
			'p256dh'			=> $p256dh,
			'auth'				=> $auth,
		];
	}

	/**
	 * Normalize PushSubscription expiration timestamps to seconds for storage
	 *
	 * @param array $data
	 * @return int
	 */
	protected function normalize_subscription_expiration_time(array $data): int
	{
		if (isset($data['expiration_time']))
		{
			return max(0, (int) $data['expiration_time']);
		}

		$expiration_time = $data['expirationTime'] ?? 0;
		if (empty($expiration_time))
		{
			return 0;
		}

		return max(0, (int) floor(((int) $expiration_time) / 1000));
	}

	/**
	 * Handle unsubscribe requests
	 *
	 * @param symfony_request $symfony_request
	 * @return JsonResponse
	 */
	public function unsubscribe(symfony_request $symfony_request): JsonResponse
	{
		$this->check_subscribe_requests();

		$data = json_sanitizer::decode($symfony_request->request->get('data', ''));
		$endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';
		if ($endpoint === '')
		{
			throw new http_exception(Response::HTTP_BAD_REQUEST, 'NOTIFY_WEB_PUSH_UNSUPPORTED_SERVICE');
		}

		$sql = 'DELETE FROM ' . $this->push_subscriptions_table . '
			WHERE user_id = ' . (int) $this->user->id() . "
				AND endpoint = '" . $this->db->sql_escape($endpoint) . "'";
		$this->db->sql_query($sql);

		return new JsonResponse([
			'success'		=> true,
			'form_tokens'	=> $this->form_helper->get_form_tokens(self::FORM_TOKEN_UCP),
		]);
	}

	/**
	 * Handle test notification requests
	 *
	 * Sends one test push message to the subscription of the browser making the request.
	 * The response's status is "sent", "expired" (the subscription was removed and the
	 * browser has to subscribe again), "failed" or "wait" (rate limited). retry_after is
	 * the number of seconds until the next test can be sent.
	 *
	 * @param symfony_request $symfony_request
	 * @return JsonResponse
	 */
	public function test(symfony_request $symfony_request): JsonResponse
	{
		$this->check_subscribe_requests();

		$data = json_sanitizer::decode($symfony_request->request->get('data', ''));
		$endpoint = is_string($data['endpoint'] ?? null) ? $data['endpoint'] : '';

		/** @var \phpbb\notification\method\webpush $webpush_method */
		$webpush_method = $this->notification_manager->get_method_class('notification.method.webpush');
		if (!$webpush_method->is_available())
		{
			throw new http_exception(Response::HTTP_FORBIDDEN, 'NO_AUTH_OPERATION');
		}

		$cache_key = '_webpush_test_' . (int) $this->user->id();
		$last_test = $this->cache ? (int) $this->cache->get($cache_key) : 0;
		if ($last_test)
		{
			$retry_after = max(1, self::TEST_INTERVAL - (time() - $last_test));
			$response = $this->get_test_response('wait', '', $retry_after, Response::HTTP_TOO_MANY_REQUESTS);
			$response->headers->set('Retry-After', (string) $retry_after);

			return $response;
		}

		$sql = 'SELECT subscription_id, user_id, endpoint, p256dh, auth
			FROM ' . $this->push_subscriptions_table . '
			WHERE user_id = ' . (int) $this->user->id() . "
				AND endpoint = '" . $this->db->sql_escape($endpoint) . "'";
		$result = $this->db->sql_query_limit($sql, 1);
		$subscription = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if ($endpoint === '' || !$subscription)
		{
			return $this->get_test_response('expired', 'NOTIFY_WEB_PUSH_TEST_EXPIRED');
		}

		$this->cache?->put($cache_key, time(), self::TEST_INTERVAL);

		$payload = json_encode([
			'test'		=> true,
			'heading'	=> html_entity_decode($this->config['sitename'], ENT_QUOTES, 'UTF-8'),
			'title'		=> $this->language->lang('NOTIFY_WEB_PUSH_TEST_TITLE'),
			'text'		=> $this->language->lang('NOTIFY_WEB_PUSH_TEST_TEXT'),
			'url'		=> generate_board_url() . '/ucp.' . $this->path_helper->get_php_ext() . '?i=ucp_notifications&mode=notification_options',
		]);

		$status = $webpush_method->send_test($subscription, $payload);

		$retry_after = $this->cache ? self::TEST_INTERVAL : 0;

		if ($status === 'sent')
		{
			return $this->get_test_response('sent', '', $retry_after);
		}

		if ($status === 'expired')
		{
			return $this->get_test_response('expired', 'NOTIFY_WEB_PUSH_TEST_EXPIRED', $retry_after);
		}

		return $this->get_test_response('failed', 'NOTIFY_WEB_PUSH_TEST_FAILED', $retry_after);
	}

	/**
	 * Build the JSON response for a test notification request
	 *
	 * @param string $status sent, expired, failed or wait
	 * @param string $message Language key of the message shown to the user
	 * @param int $retry_after Seconds until the next test can be sent
	 * @param int $http_status HTTP status code
	 * @return JsonResponse
	 */
	protected function get_test_response(string $status, string $message = '', int $retry_after = 0, int $http_status = Response::HTTP_OK): JsonResponse
	{
		return new JsonResponse([
			'success'		=> $status === 'sent',
			'status'		=> $status,
			'message'		=> $message ? $this->language->lang($message) : '',
			'retry_after'	=> $retry_after,
			'form_tokens'	=> $this->form_helper->get_form_tokens(self::FORM_TOKEN_UCP),
		], $http_status);
	}
}
