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
use phpbb\di\service_collection;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Collection of messenger job handlers.
 *
 * The collection also holds the metadata of every job type, which is read
 * from the `messenger.job_handler` service tag. The queue uses this metadata
 * to create jobs and to list messenger methods without instantiating any
 * handler, so handlers are only created for the job types being processed.
 */
class handler_collection extends service_collection
{
	/** @var config */
	protected $config;

	/** @var handler_metadata[] Job type => metadata */
	protected $metadata = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Container object
	 * @param config $config
	 */
	public function __construct(ContainerInterface $container, config $config)
	{
		parent::__construct($container);

		$this->config = $config;
	}

	/**
	 * Add a service to the collection.
	 *
	 * @param string $service_id Service id of the job handler
	 * @param array $attributes Tag attributes
	 * @return void
	 */
	public function add($service_id, array $attributes = []): void
	{
		$metadata = new handler_metadata($this->config, $service_id, $attributes);

		if ($metadata->get_type() === '' || $metadata->get_method() === '')
		{
			throw new \InvalidArgumentException(
				'The messenger.job_handler tag requires "type" and "method" attributes for service ' . $service_id . '.'
			);
		}

		parent::add($service_id);

		$this->metadata[$metadata->get_type()] = $metadata;
	}

	/**
	 * Get the metadata of a job type.
	 *
	 * @param string $job_type Job type
	 * @return handler_metadata|null
	 */
	public function get_metadata(string $job_type): handler_metadata|null
	{
		return $this->metadata[$job_type] ?? null;
	}

	/**
	 * Get the messenger methods used by the registered job types.
	 *
	 * @return string[]
	 */
	public function get_methods(): array
	{
		$methods = [];

		foreach ($this->metadata as $metadata)
		{
			$methods[$metadata->get_method()] = true;
		}

		return array_keys($methods);
	}

	/**
	 * Get the handler of a job type.
	 *
	 * The handler service is only created when it is requested.
	 *
	 * @param string $job_type Job type
	 * @return handler_interface|null
	 */
	public function get_handler(string $job_type): handler_interface|null
	{
		$metadata = $this->get_metadata($job_type);

		if ($metadata === null)
		{
			return null;
		}

		$handler = $this->offsetGet($metadata->get_service_id());

		return $handler instanceof handler_interface ? $handler : null;
	}
}
