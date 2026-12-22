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

namespace phpbb\messenger\job;

use phpbb\config\config;

/**
 * Metadata of a job type, read from the `messenger.job_handler` service tag.
 *
 * Supported tag attributes:
 * - type:		Job type, e.g. "email.notification" (required).
 * - method:	Messenger method the jobs are sent with, e.g. "email" (required).
 * - priority:	Job priority, lower values are processed first.
 *				Defaults to handler_interface::PRIORITY_NORMAL.
 * - enabled_key:	Name of the configuration option the job type depends on.
 *					The job type is enabled when the option is not empty.
 * - package_size:	Maximum number of messages sent in one cron run. Either a
 *					number or the name of a configuration option.
 * - chunk_size:	Maximum number of recipients per message. Either a number or
 *					the name of a configuration option.
 */
class handler_metadata
{
	/** @var config */
	protected $config;

	/** @var string */
	protected $service_id;

	/** @var array */
	protected $attributes;

	/**
	 * Constructor.
	 *
	 * @param config $config
	 * @param string $service_id Service id of the job handler
	 * @param array $attributes Tag attributes
	 */
	public function __construct(config $config, string $service_id, array $attributes)
	{
		$this->config = $config;
		$this->service_id = $service_id;
		$this->attributes = $attributes;
	}

	/**
	 * Get the service id of the job handler.
	 *
	 * @return string
	 */
	public function get_service_id(): string
	{
		return $this->service_id;
	}

	/**
	 * Get the job type.
	 *
	 * @return string
	 */
	public function get_type(): string
	{
		return (string) ($this->attributes['type'] ?? '');
	}

	/**
	 * Get the messenger method.
	 *
	 * @return string
	 */
	public function get_method(): string
	{
		return (string) ($this->attributes['method'] ?? '');
	}

	/**
	 * Get the job priority.
	 *
	 * @return int
	 */
	public function get_priority(): int
	{
		return isset($this->attributes['priority']) ? (int) $this->attributes['priority'] : handler_interface::PRIORITY_NORMAL;
	}

	/**
	 * Whether the job type is currently enabled.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool
	{
		if (!isset($this->attributes['enabled_key']))
		{
			return true;
		}

		return !empty($this->config[$this->attributes['enabled_key']]);
	}

	/**
	 * Get the maximum number of messages sent in one cron run.
	 *
	 * @return int
	 */
	public function get_package_size(): int
	{
		return $this->resolve_size($this->attributes['package_size'] ?? 0);
	}

	/**
	 * Get the maximum number of recipients per message.
	 *
	 * @return int
	 */
	public function get_chunk_size(): int
	{
		return max(1, $this->resolve_size($this->attributes['chunk_size'] ?? 1));
	}

	/**
	 * Resolve a size attribute.
	 *
	 * The attribute is either a number or the name of a configuration option.
	 *
	 * @param int|string $value Attribute value
	 * @return int
	 */
	protected function resolve_size($value): int
	{
		if (is_int($value))
		{
			return $value;
		}

		$value = (string) $value;

		return is_numeric($value) ? (int) $value : (int) $this->config[$value];
	}
}
