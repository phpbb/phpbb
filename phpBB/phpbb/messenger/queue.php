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

namespace phpbb\messenger;

use phpbb\log\log_interface;
use phpbb\messenger\job\handler\email_legacy;
use phpbb\messenger\job\queue as job_queue;
use Symfony\Component\Mime\Email as symfony_email;

/**
 * Legacy messenger queue adapter.
 *
 * Messages are buffered in memory and stored as messenger jobs when save()
 * is called. Only prepared messages of the built-in email method are
 * supported. The old file based queue is not used anymore.
 *
 * @deprecated 4.0.0-a1 Use phpbb\messenger\job\queue instead.
 */
class queue
{
	/** @var job_queue|null */
	protected $job_queue;

	/** @var log_interface|null */
	protected $log;

	/** @var array */
	protected $data = [];

	/**
	 * Messenger queue constructor.
	 *
	 * @param job_queue|null $job_queue
	 * @param log_interface|null $log
	 */
	public function __construct(job_queue|null $job_queue = null, log_interface|null $log = null)
	{
		$this->job_queue = $job_queue;
		$this->log = $log;
	}

	/**
	 * Init a queue object
	 *
	 * @param string $object 	Queue object type: email/etc
	 * @param int $package_size Size of the messenger package to send
	 * @return void
	 */
	public function init(string $object, int $package_size): void
	{
		$this->data[$object] = [];
		$this->data[$object]['package_size'] = $package_size;
		$this->data[$object]['data'] = [];
	}

	/**
	 * Put message into the messenger queue buffer
	 *
	 * @param string $object 		Queue object type: email/etc
	 * @param array $message_data	Message data to send
	 * @return void
	 */
	public function put(string $object, array $message_data): void
	{
		$this->data[$object]['data'][] = $message_data;
	}

	/**
	 * Process the messenger job queue
	 *
	 * @return void
	 */
	public function process(): void
	{
		$this->get_job_queue()->process();
	}

	/**
	 * Save message data to the messenger job queue
	 *
	 * Only prepared messages of the built-in email method are supported.
	 * Unsupported objects or messages cause an explicit error so queued data
	 * is never silently discarded.
	 *
	 * @return void
	 * @throws \RuntimeException If the job queue is unavailable or the buffered
	 *                           data is not a supported legacy email message
	 */
	public function save(): void
	{
		if (!count($this->data))
		{
			return;
		}

		foreach ($this->data as $object => $queue_data)
		{
			if ($object !== 'email' && count($queue_data['data'] ?? []))
			{
				$this->fail('Legacy messenger queue does not support queued messages for "' . $object . '".');
			}
		}

		$email_data = $this->data['email']['data'] ?? [];
		if (!count($email_data))
		{
			$this->data = [];
			return;
		}

		$recipients = [];
		foreach ($email_data as $message_data)
		{
			if (!is_array($message_data) || !isset($message_data['email']) || !($message_data['email'] instanceof symfony_email))
			{
				$this->fail('Legacy messenger queue only supports prepared email messages.');
			}

			/** @var symfony_email $email */
			$email = $message_data['email'];
			$to = $email->getTo();
			$recipients[] = [
				'user_id'	=> 0,
				'address'	=> count($to) ? $to[0]->getAddress() : '',
				'name'		=> count($to) ? $to[0]->getName() : '',
				'lang'		=> '',
				'data'		=> [
					'email'	=> email_legacy::encode_email($email),
				],
			];
		}

		$job_id = $this->get_job_queue()->enqueue(email_legacy::TYPE, [], $recipients);
		if ($job_id === 0)
		{
			$this->fail('Failed to queue legacy email messages.');
		}

		$this->data = [];
	}

	/**
	 * Get the messenger job queue.
	 *
	 * @return job_queue
	 * @throws \RuntimeException If the job queue is not available
	 */
	protected function get_job_queue(): job_queue
	{
		if ($this->job_queue === null)
		{
			$this->fail('Messenger job queue is not available.');
		}

		return $this->job_queue;
	}

	/**
	 * Log an error and throw an exception.
	 *
	 * @param string $message Error message
	 * @return never
	 * @throws \RuntimeException
	 */
	protected function fail(string $message): never
	{
		if ($this->log !== null)
		{
			$this->log->add('critical', ANONYMOUS, '', 'LOG_ERROR_EMAIL', false, [$message]);
		}

		throw new \RuntimeException($message);
	}
}
