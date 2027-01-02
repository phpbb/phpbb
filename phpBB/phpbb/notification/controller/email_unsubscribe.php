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

namespace phpbb\notification\controller;

use phpbb\auth\auth;
use phpbb\controller\helper;
use phpbb\db\driver\driver_interface;
use phpbb\language\language;
use phpbb\log\log_interface;
use phpbb\notification\manager;
use phpbb\notification\method\email;
use phpbb\request\request_interface;
use phpbb\template\template;
use phpbb\user;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets recipients of notification emails unsubscribe without logging in
 *
 * Requests act on the user the signed link was created for, not on the current
 * session. Mail clients send one-click requests (RFC 8058) without cookies, so
 * the link signature takes the place of a form key. Nothing changes on GET
 * requests, as mail scanners and link previews fetch URLs on their own.
 */
class email_unsubscribe
{
	/** @var auth */
	protected $auth;

	/** @var driver_interface */
	protected $db;

	/** @var email */
	protected $email_method;

	/** @var helper */
	protected $helper;

	/** @var language */
	protected $language;

	/** @var log_interface */
	protected $log;

	/** @var manager */
	protected $manager;

	/** @var request_interface */
	protected $request;

	/** @var template */
	protected $template;

	/** @var user */
	protected $user;

	/** @var string */
	protected $forums_table;

	/** @var string */
	protected $forums_watch_table;

	/** @var string */
	protected $topics_table;

	/** @var string */
	protected $topics_watch_table;

	/** @var string */
	protected $users_table;

	/** @var string */
	protected $php_ext;

	/**
	 * Constructor
	 *
	 * @param auth $auth
	 * @param driver_interface $db
	 * @param email $email_method
	 * @param helper $helper
	 * @param language $language
	 * @param log_interface $log
	 * @param manager $manager
	 * @param request_interface $request
	 * @param template $template
	 * @param user $user
	 * @param string $forums_table
	 * @param string $forums_watch_table
	 * @param string $topics_table
	 * @param string $topics_watch_table
	 * @param string $users_table
	 * @param string $php_ext
	 */
	public function __construct(auth $auth, driver_interface $db, email $email_method, helper $helper, language $language, log_interface $log,
								manager $manager, request_interface $request, template $template, user $user, string $forums_table,
								string $forums_watch_table, string $topics_table, string $topics_watch_table, string $users_table, string $php_ext)
	{
		$this->auth = $auth;
		$this->db = $db;
		$this->email_method = $email_method;
		$this->helper = $helper;
		$this->language = $language;
		$this->log = $log;
		$this->manager = $manager;
		$this->request = $request;
		$this->template = $template;
		$this->user = $user;
		$this->forums_table = $forums_table;
		$this->forums_watch_table = $forums_watch_table;
		$this->topics_table = $topics_table;
		$this->topics_watch_table = $topics_watch_table;
		$this->users_table = $users_table;
		$this->php_ext = $php_ext;
	}

	/**
	 * Handle a request to the unsubscribe link
	 *
	 * @return Response
	 */
	public function handle(): Response
	{
		$this->language->add_lang('ucp');

		$params = [
			'user_id'		=> $this->request->variable('user_id', 0),
			'type'			=> $this->request->variable('type', ''),
			'watch_mode'	=> $this->request->variable('watch_mode', ''),
			'watch_id'		=> $this->request->variable('watch_id', 0),
			'time'			=> $this->request->variable('time', 0),
			'hash'			=> $this->request->variable('hash', ''),
		];

		// Keep the signed link out of the login link and the session page
		$this->user->page['page'] = explode('?', $this->user->page['page'], 2)[0];

		// Redirect logged-in users to UCP if hash is empty
		if ($params['hash'] === '' && $this->user->data['is_registered'])
		{
			return $this->secure(new RedirectResponse(generate_board_url() . "/ucp.{$this->php_ext}?i=ucp_notifications&mode=notification_options"));
		}

		$user_row = $this->get_user_row($params['user_id']);

		if ($user_row === null || !$this->email_method->check_unsubscribe_params($user_row, $params))
		{
			return $this->message('EMAIL_UNSUBSCRIBE_LINK_INVALID', Response::HTTP_NOT_FOUND);
		}

		if ($this->email_method->is_unsubscribe_link_expired($params))
		{
			return $this->message('EMAIL_UNSUBSCRIBE_LINK_EXPIRED', Response::HTTP_GONE);
		}

		$type_option = $this->manager->get_subscription_option($params['type']);

		// No links are created for these types, a validly signed one must not work either
		if ($type_option !== null && !$type_option['type']->allows_email_unsubscribe())
		{
			return $this->message('EMAIL_UNSUBSCRIBE_LINK_INVALID', Response::HTTP_NOT_FOUND);
		}

		$item_title = null;
		if ($this->has_watch_item($params))
		{
			$item_title = $this->get_watched_item_title($params['user_id'], $params['watch_mode'], $params['watch_id']);
		}

		if ($this->is_one_click())
		{
			return $this->handle_one_click($params, $type_option, $item_title);
		}

		if ($this->request->is_set_post('unsubscribe'))
		{
			$scope = $this->request->variable('scope', '', false, request_interface::POST);

			if ($this->apply_scope($scope, $params, $type_option, $item_title))
			{
				$this->template->assign_vars(['S_EMAIL_UNSUBSCRIBE_DONE' => true]);

				return $this->render_page();
			}
		}

		// Explain why the option to stop watching the item is missing
		$item_missing = $this->has_watch_item($params) && $item_title === null;
		$item_gone = $item_missing && !$this->item_exists($params['watch_mode'], $params['watch_id']);

		$type_label = $type_option !== null ? $this->get_type_label($type_option) : '';

		$this->template->assign_vars([
			'EMAIL_UNSUBSCRIBE_ITEM'	=> $item_title !== null ? $this->get_item_label($params['watch_mode'], $item_title) : '',
			'EMAIL_UNSUBSCRIBE_TYPE'	=> $type_option !== null ? ($type_label !== '' ? $this->language->lang('EMAIL_UNSUBSCRIBE_SCOPE_TYPE', $type_label) : $this->language->lang('EMAIL_UNSUBSCRIBE_SCOPE_TYPE_GENERIC')) : '',
			'S_EMAIL_UNSUBSCRIBE_GONE'	=> $item_gone,
			'S_EMAIL_UNSUBSCRIBE_NOT_WATCHING'	=> $item_missing && !$item_gone,
			'U_EMAIL_UNSUBSCRIBE'		=> $this->helper->route('phpbb_notifications_unsubscribe', $params),
		]);

		return $this->render_page();
	}

	/**
	 * Handle a one-click request sent by a mail client
	 *
	 * Emails caused by watching a topic or forum only stop watching that item,
	 * like the stop watching link in the email does. All other emails turn off
	 * their notification type.
	 *
	 * @param array $params
	 * @param array|null $type_option
	 * @param string|null $item_title
	 *
	 * @return Response
	 */
	protected function handle_one_click(array $params, array|null $type_option, string|null $item_title): Response
	{
		if ($this->has_watch_item($params))
		{
			if (!$this->stop_watching($params, $item_title))
			{
				return $this->message('EMAIL_UNSUBSCRIBE_LINK_INVALID', Response::HTTP_NOT_FOUND);
			}

			return $this->message('EMAIL_UNSUBSCRIBE_DONE');
		}

		if ($type_option === null)
		{
			return $this->message('EMAIL_UNSUBSCRIBE_LINK_INVALID', Response::HTTP_NOT_FOUND);
		}

		$this->unsubscribe_type($params['user_id'], $type_option);

		return $this->message('EMAIL_UNSUBSCRIBE_DONE');
	}

	/**
	 * Apply the scope chosen on the unsubscribe page
	 *
	 * @param string $scope
	 * @param array $params
	 * @param array|null $type_option
	 * @param string|null $item_title
	 *
	 * @return bool False if the scope is not available for this link or its item is gone
	 */
	protected function apply_scope(string $scope, array $params, array|null $type_option, string|null $item_title): bool
	{
		if ($scope === 'item' && $this->has_watch_item($params))
		{
			return $this->stop_watching($params, $item_title);
		}

		if ($scope === 'type' && $type_option !== null)
		{
			$this->unsubscribe_type($params['user_id'], $type_option);

			return true;
		}

		if ($scope === 'all')
		{
			$this->unsubscribe_all($params['user_id']);

			return true;
		}

		return false;
	}

	/**
	 * Stop watching the item the link was created for
	 *
	 * Requests may be repeated, an item that is no longer watched is neither
	 * changed nor logged again.
	 *
	 * @param array $params
	 * @param string|null $item_title	Title of the item, null if the user is not watching it
	 *
	 * @return bool False if the item is gone
	 */
	protected function stop_watching(array $params, string|null $item_title): bool
	{
		if ($item_title === null)
		{
			// The subscription of a merged topic moved to one the link can't stop
			return $this->item_exists($params['watch_mode'], $params['watch_id']);
		}

		$this->unsubscribe_item($params['user_id'], $params['watch_mode'], $params['watch_id']);
		$this->log_action($params['user_id'], 'LOG_USER_EMAIL_UNSUBSCRIBE_' . strtoupper($params['watch_mode']), [$params['watch_id']]);

		return true;
	}

	/**
	 * Delete the subscription of a topic or forum
	 *
	 * @param int $user_id
	 * @param string $mode	'topic' or 'forum'
	 * @param int $item_id
	 *
	 * @return void
	 */
	protected function unsubscribe_item(int $user_id, string $mode, int $item_id): void
	{
		[$table, $column] = $this->get_watch_table($mode);

		$sql = 'DELETE FROM ' . $table . '
			WHERE ' . $this->db->sql_build_array('DELETE', [
				$column		=> $item_id,
				'user_id'	=> $user_id,
			]);
		$this->db->sql_query($sql);
	}

	/**
	 * Turn off emails for one notification preference
	 *
	 * Requests may be repeated, a preference that is already turned off is neither
	 * changed nor logged again.
	 *
	 * @param int $user_id
	 * @param array $type_option	Preference as returned by manager::get_subscription_option()
	 *
	 * @return void
	 */
	protected function unsubscribe_type(int $user_id, array $type_option): void
	{
		$method = $this->email_method->get_type();

		if (!$this->manager->is_subscribed($user_id, $type_option['id'], $method))
		{
			return;
		}

		$this->manager->delete_subscription($type_option['id'], 0, $method, $user_id);
		$this->log_action($user_id, 'LOG_USER_EMAIL_UNSUBSCRIBE_TYPE', [$type_option['id']]);
	}

	/**
	 * Turn off all notification emails and mass emails
	 *
	 * Email is not a default notification method. No rows mean no emails, so rows
	 * with notify = 0 stay effective for notification types that are added later.
	 * Topic and forum subscriptions are kept for users returning to the board.
	 *
	 * Requests may be repeated, they are only logged if they changed anything.
	 *
	 * @param int $user_id
	 *
	 * @return void
	 */
	protected function unsubscribe_all(int $user_id): void
	{
		$changed = $this->manager->disable_email_subscriptions($user_id);

		$sql = 'UPDATE ' . $this->users_table . '
			SET ' . $this->db->sql_build_array('UPDATE', ['user_allow_massemail' => 0]) . '
			WHERE user_id = ' . $user_id . '
				AND user_allow_massemail = 1';
		$this->db->sql_query($sql);

		if ($this->db->sql_affectedrows() > 0 || $changed)
		{
			$this->log_action($user_id, 'LOG_USER_EMAIL_UNSUBSCRIBE_ALL');
		}
	}

	/**
	 * Get the title of an item if the user is watching it
	 *
	 * @param int $user_id
	 * @param string $mode	'topic' or 'forum'
	 * @param int $item_id
	 *
	 * @return string|null Title of the item, empty if the user can't read it, null if the user is not watching it
	 */
	protected function get_watched_item_title(int $user_id, string $mode, int $item_id): string|null
	{
		if (!$this->is_watching($user_id, $mode, $item_id))
		{
			return null;
		}

		if ($mode === 'topic')
		{
			$sql = 'SELECT t.topic_title AS title, t.forum_id, t.topic_visibility, f.forum_password
				FROM ' . $this->topics_table . ' t
				LEFT JOIN ' . $this->forums_table . ' f
					ON (f.forum_id = t.forum_id)
				WHERE t.topic_id = ' . $item_id;
		}
		else
		{
			$sql = 'SELECT forum_name AS title, forum_id
				FROM ' . $this->forums_table . '
				WHERE forum_id = ' . $item_id;
		}

		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		if (!$row)
		{
			return null;
		}

		$forum_id = (int) $row['forum_id'];
		// Forum passwords protect topics, the names of these forums are visible on the index
		$is_visible = $mode === 'forum' || ((int) $row['topic_visibility'] === ITEM_APPROVED && empty($row['forum_password']));
		$can_read = !empty($this->auth->acl_get_list($user_id, 'f_read', $forum_id)[$forum_id]['f_read']);

		return $is_visible && $can_read ? $row['title'] : '';
	}

	/**
	 * Get the label of the option to stop watching an item
	 *
	 * @param string $mode	'topic' or 'forum'
	 * @param string $title	Title of the item, empty if the user can't read it
	 *
	 * @return string
	 */
	protected function get_item_label(string $mode, string $title): string
	{
		$lang_key = 'EMAIL_UNSUBSCRIBE_SCOPE_' . strtoupper($mode);

		return $title !== '' ? $this->language->lang($lang_key, censor_text($title)) : $this->language->lang($lang_key . '_GENERIC');
	}

	/**
	 * Check if a user is watching an item
	 *
	 * @param int $user_id
	 * @param string $mode	'topic' or 'forum'
	 * @param int $item_id
	 *
	 * @return bool
	 */
	protected function is_watching(int $user_id, string $mode, int $item_id): bool
	{
		[$table, $column] = $this->get_watch_table($mode);

		$sql = 'SELECT user_id
			FROM ' . $table . '
			WHERE ' . $this->db->sql_build_array('SELECT', [
				$column		=> $item_id,
				'user_id'	=> $user_id,
			]);
		$result = $this->db->sql_query($sql);
		$watching = $this->db->sql_fetchfield('user_id') !== false;
		$this->db->sql_freeresult($result);

		return $watching;
	}

	/**
	 * Check if a topic or forum still exists
	 *
	 * @param string $mode	'topic' or 'forum'
	 * @param int $item_id
	 *
	 * @return bool
	 */
	protected function item_exists(string $mode, int $item_id): bool
	{
		[$table, $column] = $mode === 'topic' ? [$this->topics_table, 'topic_id'] : [$this->forums_table, 'forum_id'];

		$sql = 'SELECT ' . $column . '
			FROM ' . $table . '
			WHERE ' . $column . ' = ' . $item_id;
		$result = $this->db->sql_query($sql);
		$exists = $this->db->sql_fetchfield($column) !== false;
		$this->db->sql_freeresult($result);

		return $exists;
	}

	/**
	 * Get the readable name of a notification preference
	 *
	 * Extensions may not have loaded the language strings of their types here.
	 *
	 * @param array $type_option	Preference as returned by manager::get_subscription_option()
	 *
	 * @return string Name of the preference, empty if there is none
	 */
	protected function get_type_label(array $type_option): string
	{
		return $this->language->is_set($type_option['lang']) ? $this->language->lang($type_option['lang']) : '';
	}

	/**
	 * Check if the link was created for an email caused by watching a topic or forum
	 *
	 * @param array $params
	 *
	 * @return bool
	 */
	protected function has_watch_item(array $params): bool
	{
		return $params['watch_mode'] === 'topic' || $params['watch_mode'] === 'forum';
	}

	/**
	 * Get the table and item column for a watch mode
	 *
	 * @param string $mode 'topic' or 'forum'
	 *
	 * @return array Table name and column name
	 */
	protected function get_watch_table(string $mode): array
	{
		return $mode === 'topic' ? [$this->topics_watch_table, 'topic_id'] : [$this->forums_watch_table, 'forum_id'];
	}

	/**
	 * Render the unsubscribe page
	 *
	 * @return Response
	 */
	protected function render_page(): Response
	{
		return $this->secure($this->helper->render('notification_email_unsubscribe.html', $this->language->lang('EMAIL_UNSUBSCRIBE')));
	}

	/**
	 * Get the user row an unsubscribe link was created for
	 *
	 * @param int $user_id
	 *
	 * @return array|null User row, null if the user can't have received notifications
	 */
	protected function get_user_row(int $user_id): array|null
	{
		$sql = 'SELECT user_id, user_email, user_type
			FROM ' . $this->users_table . '
			WHERE user_id = ' . $user_id . '
				AND user_id <> ' . ANONYMOUS . '
				AND user_type <> ' . USER_IGNORE;
		$result = $this->db->sql_query($sql);
		$row = $this->db->sql_fetchrow($result);
		$this->db->sql_freeresult($result);

		return $row ?: null;
	}

	/**
	 * Add a log entry for the user the link was created for
	 *
	 * @param int $user_id
	 * @param string $operation
	 * @param array $data
	 *
	 * @return void
	 */
	protected function log_action(int $user_id, string $operation, array $data = []): void
	{
		$data = array_merge(['reportee_id' => $user_id], $data);
		$this->log->add('user', $user_id, $this->user->ip, $operation, false, $data);
	}

	/**
	 * Check if the request is a one-click request sent by a mail client (RFC 8058)
	 *
	 * @return bool
	 */
	protected function is_one_click(): bool
	{
		return $this->request->variable('List-Unsubscribe', '', false, request_interface::POST) === 'One-Click';
	}

	/**
	 * Create a message response, empty for one-click requests
	 *
	 * @param string $message
	 * @param int $code
	 *
	 * @return Response
	 */
	protected function message(string $message, int $code = Response::HTTP_OK): Response
	{
		// Mail clients only see the status code of one-click requests
		if ($this->is_one_click())
		{
			return $this->secure(new Response('', $code));
		}

		return $this->secure($this->helper->message($message, [], 'INFORMATION', $code));
	}

	/**
	 * Keep the signed link out of caches, search engines and referrers
	 *
	 * @param Response $response
	 *
	 * @return Response
	 */
	protected function secure(Response $response): Response
	{
		$response->headers->set('Cache-Control', 'no-store, private');
		$response->headers->set('Referrer-Policy', 'no-referrer');
		$response->headers->set('X-Robots-Tag', 'noindex');

		return $response;
	}
}
