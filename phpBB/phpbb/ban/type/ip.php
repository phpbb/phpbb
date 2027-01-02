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

namespace phpbb\ban\type;

use phpbb\ban\exception\no_valid_ips_exception;
use Symfony\Component\HttpFoundation\IpUtils;

class ip extends base
{
	private const USER_IP = 'user_ip';

	/**
	 * @inheritDoc
	 */
	public function get_type(): string
	{
		return 'ip';
	}

	/**
	 * @inheritDoc
	 */
	public function get_user_column(): string|null
	{
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function check(array $ban_rows, array $user_data)
	{
		if (empty($user_data[self::USER_IP]))
		{
			return false;
		}

		// IPs can be passed as a single IP or as a list, e.g. when checking X-Forwarded-For IPs
		$user_ips = is_array($user_data[self::USER_IP]) ? $user_data[self::USER_IP] : [$user_data[self::USER_IP]];
		$user_ips = array_filter(array_map('trim', array_filter($user_ips, 'is_string')));

		if (empty($user_ips))
		{
			return false;
		}

		foreach ($ban_rows as $ip_ban)
		{
			// Skip expired bans that have not been removed by tidy() yet
			if (!empty($ip_ban['end']) && $ip_ban['end'] < time())
			{
				continue;
			}

			foreach ($user_ips as $user_ip)
			{
				if (IpUtils::checkIp($user_ip, $ip_ban['item']))
				{
					return $ip_ban;
				}
			}
		}

		return false;
	}

	/**
	 * @inheritDoc
	 */
	public function prepare_for_storage(array $items): array
	{
		$ban_items = [];
		foreach ($items as $ip)
		{
			$ip = trim($ip);

			// Split IP ranges in CIDR notation into address and prefix length
			$address = $ip;
			$prefix_length = null;
			if (str_contains($ip, '/'))
			{
				[$address, $prefix_length] = explode('/', $ip, 2);
			}

			if (!filter_var($address, FILTER_VALIDATE_IP))
			{
				continue;
			}

			if ($prefix_length !== null)
			{
				$max_prefix_length = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;
				// A prefix length of 0 would ban all IPs
				if (!ctype_digit($prefix_length) || (int) $prefix_length < 1 || (int) $prefix_length > $max_prefix_length)
				{
					continue;
				}
			}

			try
			{
				// Misuse checkIp for checking validity of IP. Should return true if defined IP or range is valid.
				if (!IpUtils::checkIp($address, $ip))
				{
					continue;
				}

				$ban_items[] = $ip;
			}
			// @codeCoverageIgnoreStart
			catch (\RuntimeException $exception)
			{
				// IPv6 not supported, therefore IPv6 address will not be added
			}
			// @codeCoverageIgnoreEnd
		}

		if (empty($ban_items))
		{
			throw new no_valid_ips_exception('NO_VALID_IPS_DEFINED');
		}

		return array_unique($ban_items);
	}
}
