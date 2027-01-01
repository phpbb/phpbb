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

namespace phpbb\storage;

use phpbb\config\config;
use phpbb\di\service_collection;
use phpbb\storage\exception\storage_exception;

class adapter_factory
{
	/**
	 * @var config
	 */
	protected $config;

	/**
	 * @var service_collection
	 */
	protected $adapters;

	/**
	 * @var service_collection
	 */
	protected $providers;

	/**
	 * Constructor
	 *
	 * @param config				$config
	 * @param service_collection	$adapters
	 * @param service_collection	$providers
	 */
	public function __construct(config $config, service_collection $adapters, service_collection $providers)
	{
		$this->config = $config;
		$this->adapters = $adapters;
		$this->providers = $providers;
	}

	/**
	 * Obtains a configured adapters for a given storage
	 *
	 * @param string	$storage_name
	 *
	 * @return mixed
	 */
	public function get(string $storage_name): mixed
	{
		$provider_class = $this->config['storage\\' . $storage_name . '\\provider'];
		$provider = $this->providers->get_by_class($provider_class);

		$options = [];
		foreach ($provider->get_options() as $definition => $definition_value)
		{
			$config_key = 'storage\\' . $storage_name . '\\config\\' . $definition;
			/** @psalm-suppress InvalidArrayOffset */
			$options[$definition] = $this->config->offsetExists($config_key)
				? $this->config[$config_key]
				: (string) ($definition_value['default'] ?? '');
		}

		return $this->get_with_options($storage_name, $provider_class, $options);
	}

	/**
	 * Obtains a configured adapters with custom options
	 *
	 * @param string	$storage_name
	 * @param string	$provider_class
	 * @param array		$options
	 *
	 * @return mixed
	 */
	public function get_with_options(string $storage_name, string $provider_class, array $options): mixed
	{
		$provider = $this->providers->get_by_class($provider_class);

		if (!$provider->is_available())
		{
			throw new storage_exception('STORAGE_ADAPTER_NOT_AVAILABLE');
		}

		$adapter = $this->adapters->get_by_class($provider->get_adapter_class());
		$options['storage'] = $storage_name; // Inject storage name into options so it can be used by extensions
		$adapter->configure($options);

		return $adapter;
	}
}
