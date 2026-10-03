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

namespace phpbb\notification\method;

use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use phpbb\config\config;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\form\form_helper;
use phpbb\json\sanitizer;
use phpbb\log\log_interface;
use phpbb\notification\type\type_interface;
use phpbb\user;
use phpbb\user_loader;
use phpbb\webpush\logger;
use phpbb\webpush\subscription\validator as subscription_validator;

/**
* Web Push notification method class
* This class handles sending push messages for notifications
*/
class webpush extends base implements extended_method_interface
{
	/** @var config */
	protected $config;

	/** @var driver_interface */
	protected $db;

	/** @var log_interface */
	protected $log;

	/** @var user_loader */
	protected $user_loader;

	/** @var user */
	protected $user;

	/** @var string */
	protected $phpbb_root_path;

	/** @var string */
	protected $php_ext;

	/** @var string Notification Web Push table */
	protected $notification_webpush_table;

	/** @var string Notification push subscriptions table */
	protected $push_subscriptions_table;

	/** @var int Fallback size for padding if endpoint is mozilla, see https://github.com/web-push-libs/web-push-php/issues/108#issuecomment-2133477054 */
	public const MOZILLA_FALLBACK_PADDING = 2820;

	/** @var array Map for storing push token between db insertion and sending of notifications */
	private array $push_token_map = [];

	/**
	 * Notification Method Web Push constructor
	 *
	 * @param config $config
	 * @param driver_interface $db
	 * @param log_interface $log
	 * @param user_loader $user_loader
	 * @param user $user
	 * @param string $phpbb_root_path
	 * @param string $php_ext
	 * @param string $notification_webpush_table
	 * @param string $push_subscriptions_table
	 */
	public function __construct(config $config, driver_interface $db, log_interface $log, user_loader $user_loader, user $user, string $phpbb_root_path,
								string $php_ext, string $notification_webpush_table, string $push_subscriptions_table)
	{
		$this->config = $config;
		$this->db = $db;
		$this->log = $log;
		$this->user_loader = $user_loader;
		$this->user = $user;
		$this->phpbb_root_path = $phpbb_root_path;
		$this->php_ext = $php_ext;
		$this->notification_webpush_table = $notification_webpush_table;
		$this->push_subscriptions_table = $push_subscriptions_table;
	}

	/**
	* {@inheritDoc}
	*/
	public function get_type(): string
	{
		return 'notification.method.webpush';
	}

	/**
	* {@inheritDoc}
	*/
	public function is_available(type_interface|null $notification_type = null): bool
	{
		return $this->config['webpush_enable']
			&& $this->config['webpush_vapid_public']
			&& $this->config['webpush_vapid_private'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_enabled_by_default()
	{
		return (bool) $this->config['webpush_method_default_enable'];
	}

	/**
	* {@inheritdoc}
	*/
	public function get_notified_users($notification_type_id, array $options): array
	{
		$notified_users = [];

		$sql = 'SELECT user_id
			FROM ' . $this->notification_webpush_table . '
			WHERE notification_type_id = ' . (int) $notification_type_id .
			(isset($options['item_id']) ? ' AND item_id = ' . (int) $options['item_id'] : '') .
			(isset($options['item_parent_id']) ? ' AND item_parent_id = ' . (int) $options['item_parent_id'] : '') .
			(isset($options['user_id']) ? ' AND user_id = ' . (int) $options['user_id'] : '');
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$notified_users[$row['user_id']] = $row;
		}
		$this->db->sql_freeresult($result);

		return $notified_users;
	}

	/**
	* Parse the queue and notify the users
	*/
	public function notify()
	{
		$insert_buffer = new \phpbb\db\sql_insert_buffer($this->db, $this->notification_webpush_table);

		/** @var type_interface $notification */
		foreach ($this->queue as $notification)
		{
			$data = $notification->get_insert_array();
			$data += [
				'push_data'				=> json_encode(array_merge(
					$data,
					['notification_type_name' => $notification->get_type()],
				)),
				'notification_time'		=> time(),
				'push_token'			=> hash('sha256', random_bytes(32))
			];
			$data = self::clean_data($data);
			$insert_buffer->insert($data);
			$this->push_token_map[$notification->notification_type_id][$notification->item_id][$notification->user_id] = $data['push_token'];
		}

		$insert_buffer->flush();

		$this->notify_using_webpush();

		return false;
	}

	/**
	 * Notify using Web Push
	 *
	 * @return void
	 */
	protected function notify_using_webpush(): void
	{
		if (empty($this->queue))
		{
			return;
		}

		// Load all users we want to notify
		$user_ids = [];
		foreach ($this->queue as $notification)
		{
			$user_ids[] = $notification->user_id;
		}

		// Do not send push notifications to banned users
		if (!function_exists('phpbb_get_banned_user_ids'))
		{
			include($this->phpbb_root_path . 'includes/functions_user.' . $this->php_ext);
		}
		$banned_users = phpbb_get_banned_user_ids($user_ids);

		// Load all the users we need
		$notify_users = array_diff($user_ids, $banned_users);

		// Empty the queue and exit if there are no users (e.g. all recipients are banned).
		if (empty($notify_users))
		{
			$this->empty_queue();
			return;
		}

		$this->user_loader->load_users($notify_users, [USER_IGNORE]);

		// Get subscriptions for users
		$user_subscription_map = $this->get_user_subscription_map($notify_users);
		$invalid_subscriptions = [];

		// Validate each stored subscription once so malformed data cannot interrupt the delivery batch.
		foreach ($user_subscription_map as $user_id => $subscriptions)
		{
			$valid_subscriptions = [];
			$user = $this->user_loader->get_user($user_id);
			foreach ($subscriptions as $subscription)
			{
				if (!is_string($subscription['endpoint'] ?? null)
					|| !is_string($subscription['p256dh'] ?? null)
					|| !is_string($subscription['auth'] ?? null)
					|| !$this->is_valid_endpoint_url($subscription['endpoint'])
					|| !subscription_validator::is_valid($subscription['p256dh'], $subscription['auth']))
				{
					$invalid_subscriptions[$subscription['subscription_id']] = $user;
					continue;
				}

				$valid_subscriptions[] = $subscription;
			}
			$user_subscription_map[$user_id] = $valid_subscriptions;
		}

		try
		{
			$web_push = $this->get_web_push();
		}
		catch (\Throwable $exception)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$exception->getMessage()]);
			$this->empty_queue();
			$this->remove_invalid_subscriptions($invalid_subscriptions);
			return;
		}

		$number_of_notifications = 0;

		// Time to go through the queue and send notifications
		/** @var type_interface $notification */
		foreach ($this->queue as $notification)
		{
			$user = $this->user_loader->get_user($notification->user_id);

			$user_subscriptions = $user_subscription_map[$notification->user_id] ?? [];

			if (($user['user_type'] == USER_INACTIVE && $user['user_inactive_reason'] == INACTIVE_MANUAL)
				|| empty($user_subscriptions))
			{
				continue;
			}

			// Add actual Web Push data
			$data = [
				'item_id'	=> $notification->item_id,
				'type_id'	=> $notification->notification_type_id,
				'user_id'	=> $notification->user_id,
				'version'	=> $this->config['assets_version'],
				'token'		=> hash('sha256', $user['user_form_salt'] . $this->push_token_map[$notification->notification_type_id][$notification->item_id][$notification->user_id]),
			];
			$json_data = json_encode($data);

			foreach ($user_subscriptions as $subscription)
			{
				try
				{
					$this->set_endpoint_padding($web_push, $subscription['endpoint']);
					$push_subscription = Subscription::create([
						'endpoint'			=> $subscription['endpoint'],
						'keys'				=> [
							'p256dh'	=> $subscription['p256dh'],
							'auth'		=> $subscription['auth'],
						],
					]);
					$web_push->queueNotification($push_subscription, $json_data);
					$number_of_notifications++;
				}
				catch (\ErrorException $exception)
				{
					$this->log->add('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$exception->getMessage()]);
					break;
				}
			}
		}

		// List to fill with expired subscriptions based on return
		$expired_endpoints = [];
		$delivery_failures = [];

		try
		{
			foreach ($web_push->flush($number_of_notifications) as $report)
			{
				if (!$report->isSuccess())
				{
					// Fill array of endpoints to remove if subscription has expired or is permanently gone.
					// Library checks for 404/410; we also check endpoints
					// using the .invalid TLD (e.g. permanently-removed.invalid), which per RFC 6761 are
					// guaranteed to never resolve and are used as a sentinel for dead subscriptions.
					if ($this->should_remove_subscription($report))
					{
						$expired_endpoints[] = $report->getEndpoint();
					}
					else
					{
						$this->add_delivery_failure($delivery_failures, $report);
					}
				}
			}
		}
		catch (\Throwable $exception)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$exception->getMessage()]);
		}

		$this->log_delivery_failures($delivery_failures);

		// We're done, empty the queue
		$this->empty_queue();

		// Perform subscription cleanup only after valid notifications have been delivered.
		$this->remove_invalid_subscriptions($invalid_subscriptions);
		$this->clean_expired_subscriptions($user_subscription_map, $expired_endpoints);
	}

	/**
	 * Create the Web Push sender with the board's VAPID keys
	 *
	 * @return \Minishlink\WebPush\WebPush
	 * @throws \ErrorException
	 */
	protected function get_web_push(): \Minishlink\WebPush\WebPush
	{
		return new \Minishlink\WebPush\WebPush([
			'VAPID' => [
				'subject' => generate_board_url(false),
				'publicKey' => $this->config['webpush_vapid_public'],
				'privateKey' => $this->config['webpush_vapid_private'],
			],
		], [], new \GuzzleHttp\Client(['timeout' => 30]), logger: new logger($this->log));
	}

	/**
	 * Send a test push message to a single subscription
	 *
	 * A subscription the push service reports as gone is removed, like during normal sending.
	 *
	 * @param array $subscription Subscription row with subscription_id, endpoint, p256dh and auth
	 * @param string $payload JSON payload handed to the service worker
	 *
	 * @return string "sent", "expired" (subscription removed) or "failed"
	 */
	public function send_test(array $subscription, string $payload): string
	{
		try
		{
			$web_push = $this->get_web_push();
			$this->set_endpoint_padding($web_push, $subscription['endpoint']);
			$report = $web_push->sendOneNotification(Subscription::create([
				'endpoint'	=> $subscription['endpoint'],
				'keys'		=> [
					'p256dh'	=> $subscription['p256dh'],
					'auth'		=> $subscription['auth'],
				],
			]), $payload);
		}
		catch (\ErrorException $exception)
		{
			// Subscription data is invalid and can never be used
			$this->remove_subscriptions([(int) $subscription['subscription_id']]);
			return 'expired';
		}
		catch (\Exception $exception)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$exception->getMessage()]);
			return 'failed';
		}

		if ($report->isSuccess())
		{
			return 'sent';
		}

		if ($this->should_remove_subscription($report))
		{
			$this->remove_subscriptions([(int) $subscription['subscription_id']]);
			return 'expired';
		}

		$report_data = sanitizer::sanitize($report->jsonSerialize());
		$this->log->add('admin', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$report_data['reason'] ?? '']);

		return 'failed';
	}

	/**
	* {@inheritdoc}
	*/
	public function mark_notifications($notification_type_id, $item_id, $user_id, $time = false, $mark_read = true)
	{
		$sql = 'DELETE FROM ' . $this->notification_webpush_table . '
			WHERE ' . ($notification_type_id !== false ? $this->db->sql_in_set('notification_type_id', is_array($notification_type_id) ? $notification_type_id : [$notification_type_id]) : '1=1') .
			($user_id !== false ? ' AND ' . $this->db->sql_in_set('user_id', $user_id) : '') .
			($item_id !== false ? ' AND ' . $this->db->sql_in_set('item_id', $item_id) : '');
		$this->db->sql_query($sql);
	}

	/**
	* {@inheritdoc}
	*/
	public function mark_notifications_by_parent($notification_type_id, $item_parent_id, $user_id, $time = false, $mark_read = true)
	{
		$sql = 'DELETE FROM ' . $this->notification_webpush_table . '
			WHERE ' . ($notification_type_id !== false ? $this->db->sql_in_set('notification_type_id', is_array($notification_type_id) ? $notification_type_id : [$notification_type_id]) : '1=1') .
			($user_id !== false ? ' AND ' . $this->db->sql_in_set('user_id', $user_id) : '') .
			($item_parent_id !== false ? ' AND ' . $this->db->sql_in_set('item_parent_id', $item_parent_id, false, true) : '');
		$this->db->sql_query($sql);
	}

	/**
	 * {@inheritDoc}
	 */
	public function prune_notifications($timestamp, $only_read = true): void
	{
		$sql = 'DELETE FROM ' . $this->notification_webpush_table . '
			WHERE notification_time < ' . (int) $timestamp;
		$this->db->sql_query($sql);

		$this->config->set('read_notification_last_gc', (string) time(), false);
	}

	/**
	 * Clean data to contain only what we need for webpush notifications table
	 *
	 * @param array $data Notification data
	 * @return array Cleaned notification data
	 */
	public static function clean_data(array $data): array
	{
		$row = [
			'notification_type_id'	=> null,
			'item_id'				=> null,
			'item_parent_id'		=> null,
			'user_id'				=> null,
			'push_data'				=> null,
			'push_token'			=> null,
			'notification_time'		=> null,
		];

		return array_intersect_key($data, $row);
	}

	/**
	 * Get template data for the UCP
	 *
	 * @param helper $controller_helper
	 * @param form_helper $form_helper
	 *
	 * @return array
	 */
	public function get_ucp_template_data(helper $controller_helper, form_helper $form_helper): array
	{
		$subscription_map = $this->get_user_subscription_map([$this->user->id()]);
		$subscriptions = [];

		if (isset($subscription_map[$this->user->id()]))
		{
			foreach ($subscription_map[$this->user->id()] as $subscription)
			{
				$subscriptions[] = [
					'endpoint'			=> $subscription['endpoint'],
					'expirationTime'	=> max(0, (int) $subscription['expiration_time']) * 1000,
				];
			}
		}

		return [
			'NOTIFICATIONS_WEBPUSH_ENABLE'	=> true,
			'S_WEBPUSH_DROPDOWN_SUBSCRIBE'	=> $this->config['load_notifications'] && $this->config['allow_board_notifications'] && $this->config['webpush_dropdown_subscribe'],
			'U_WEBPUSH_SUBSCRIBE'			=> $controller_helper->route('phpbb_ucp_push_subscribe_controller'),
			'U_WEBPUSH_UNSUBSCRIBE'			=> $controller_helper->route('phpbb_ucp_push_unsubscribe_controller'),
			'U_WEBPUSH_TEST'				=> $controller_helper->route('phpbb_ucp_push_test_controller'),
			'VAPID_PUBLIC_KEY'				=> $this->config['webpush_vapid_public'],
			'U_WEBPUSH_WORKER_URL'			=> $controller_helper->route('phpbb_ucp_push_worker_controller'),
			'SUBSCRIPTIONS'					=> $subscriptions,
			'WEBPUSH_FORM_TOKENS'			=> $form_helper->get_form_tokens(\phpbb\ucp\controller\webpush::FORM_TOKEN_UCP),
		];
	}

	/**
	 * Get subscriptions for notify users
	 *
	 * @param array $notify_users Users to notify
	 *
	 * @return array Subscription map
	 */
	protected function get_user_subscription_map(array $notify_users): array
	{
		// Get subscriptions for users
		$user_subscription_map = [];

		$sql = 'SELECT subscription_id, user_id, endpoint, p256dh, auth, expiration_time
			FROM ' . $this->push_subscriptions_table . '
			WHERE ' . $this->db->sql_in_set('user_id', $notify_users);
		$result = $this->db->sql_query($sql);
		while ($row = $this->db->sql_fetchrow($result))
		{
			$user_subscription_map[$row['user_id']][] = $row;
		}
		$this->db->sql_freeresult($result);

		return $user_subscription_map;
	}

	/**
	 * Check whether a stored subscription endpoint is valid for delivery
	 * Wrapper used here exists only as test seam
	 *
	 * @param string $endpoint Push subscription endpoint URL
	 * @return bool
	 */
	protected function is_valid_endpoint_url(string $endpoint): bool
	{
		return subscription_validator::is_valid_endpoint_url($endpoint);
	}

	/**
	 * Remove subscriptions
	 *
	 * @param array $subscription_ids Subscription ids to remove
	 * @return void
	 */
	public function remove_subscriptions(array $subscription_ids): void
	{
		if (count($subscription_ids))
		{
			$sql = 'DELETE FROM ' . $this->push_subscriptions_table . '
					WHERE ' . $this->db->sql_in_set('subscription_id', $subscription_ids);
			$this->db->sql_query($sql);
		}
	}

	/**
	 * Remove invalid subscriptions and record their removal
	 *
	 * @param array $invalid_subscriptions User data keyed by subscription id
	 * @return void
	 */
	protected function remove_invalid_subscriptions(array $invalid_subscriptions): void
	{
		$this->remove_subscriptions(array_keys($invalid_subscriptions));

		foreach ($invalid_subscriptions as $user)
		{
			$this->log->add('user', ANONYMOUS, '', 'LOG_WEBPUSH_SUBSCRIPTION_REMOVED', false, [
				'reportee_id' => $user['user_id'],
				$user['username'],
			]);
		}
	}

	/**
	 * Clean expired subscriptions from the database
	 *
	 * @param array $user_subscription_map User subscription map
	 * @param array $expired_endpoints Expired endpoints
	 * @return void
	 */
	protected function clean_expired_subscriptions(array $user_subscription_map, array $expired_endpoints): void
	{
		if (!count($expired_endpoints))
		{
			return;
		}

		$remove_subscriptions = [];
		foreach ($expired_endpoints as $endpoint)
		{
			foreach ($user_subscription_map as $subscriptions)
			{
				foreach ($subscriptions as $subscription)
				{
					if (isset($subscription['endpoint']) && $subscription['endpoint'] == $endpoint)
					{
						$remove_subscriptions[] = $subscription['subscription_id'];
					}
				}
			}
		}

		$this->remove_subscriptions($remove_subscriptions);
	}

	/**
	 * Set web push padding for endpoint
	 *
	 * @param \Minishlink\WebPush\WebPush $web_push
	 * @param string $endpoint
	 *
	 * @return void
	 */
	protected function set_endpoint_padding(\Minishlink\WebPush\WebPush $web_push, string $endpoint): void
	{
		if (str_contains($endpoint, 'mozilla.com') || str_contains($endpoint, 'mozaws.net'))
		{
			try
			{
				$web_push->setAutomaticPadding(self::MOZILLA_FALLBACK_PADDING);
			}
			catch (\Exception)
			{
				// This shouldn't happen since we won't pass padding length outside limits
			}
		}
	}

	/**
	 * Check if a failed subscription should be removed
	 *
	 * Authentication failures are not proof that a subscription expired. In
	 * particular, a VAPID key rotation returns 401/403 until the browser can
	 * recreate its subscription, so those rows must remain as ownership records.
	 *
	 * @param MessageSentReport $report
	 *
	 * @return bool True if the subscription is expired or permanently gone
	 */
	protected function should_remove_subscription(MessageSentReport $report): bool
	{
		return $report->isSubscriptionExpired() || $this->is_endpoint_permanently_removed($report->getEndpoint());
	}

	/**
	 * Check if a push endpoint uses the .invalid TLD, meaning it can never resolve.
	 *
	 * Per RFC 6761, the .invalid TLD is reserved and guaranteed to never resolve in DNS.
	 * It is commonly used as a sentinel value for dead/permanently-removed push subscriptions
	 * (e.g. permanently-removed.invalid) where the push service has indicated the endpoint
	 * is gone but no HTTP response was returned (e.g. cURL error 6: could not resolve host).
	 *
	 * @param string $endpoint
	 *
	 * @return bool True if the endpoint host ends with .invalid
	 */
	protected function is_endpoint_permanently_removed(string $endpoint): bool
	{
		$host = parse_url($endpoint, PHP_URL_HOST);
		return is_string($host) && str_ends_with($host, '.invalid');
	}

	/**
	 * Group a delivery failure by response category
	 *
	 * @param array $failures Grouped delivery failures
	 * @param MessageSentReport $report Failed delivery report
	 * @return void
	 */
	protected function add_delivery_failure(array &$failures, MessageSentReport $report): void
	{
		$response = $report->getResponse();
		$status_code = $response?->getStatusCode();
		$category = $status_code === null ? 'network' : 'http:' . $status_code;

		if (!isset($failures[$category]))
		{
			$report_data = sanitizer::sanitize(['reason' => $report->getReason()]);
			$reason = (string) ($report_data['reason'] ?? '');
			$failures[$category] = [
				'count' => 0,
				'reason' => $status_code === null ? $reason : $status_code . ' ' . $reason,
			];
		}

		$failures[$category]['count']++;
	}

	/**
	 * Log delivery failures once per response category
	 *
	 * @param array $failures Grouped delivery failures
	 * @return void
	 */
	protected function log_delivery_failures(array $failures): void
	{
		foreach ($failures as $failure)
		{
			$reason = $failure['count'] > 1
				? $failure['count'] . ' × ' . $failure['reason']
				: $failure['reason'];
			$this->log->add('admin', ANONYMOUS, '', 'LOG_WEBPUSH_MESSAGE_FAIL', false, [$reason]);
		}
	}
}
