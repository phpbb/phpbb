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

use phpbb\auth\provider\oauth\oauth as oauth_provider;
use PHPUnit\Framework\Attributes\DataProvider;

class phpbb_auth_provider_oauth_link_account_test extends phpbb_test_case
{
	/**
	 * @param array $user_data
	 * @return oauth_provider|\PHPUnit\Framework\MockObject\MockObject
	 */
	protected function get_provider(array $user_data)
	{
		$provider = $this->getMockBuilder(oauth_provider::class)
			->disableOriginalConstructor()
			->onlyMethods(['get_service', 'link_account_perform_link'])
			->getMock();

		$user = $this->createMock(\phpbb\user::class);
		$user->data = $user_data;

		$service_providers = new \ArrayObject([
			'auth.provider.oauth.service.google' => $this->createMock(\phpbb\auth\provider\oauth\service\service_interface::class),
		]);

		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);

		\Closure::bind(function () use ($user, $service_providers, $db) {
			$this->user = $user;
			$this->service_providers = $service_providers;
			$this->db = $db;
			$this->oauth_token_table = 'phpbb_oauth_tokens';
			$this->oauth_state_table = 'phpbb_oauth_states';
		}, $provider, oauth_provider::class)();

		return $provider;
	}

	public static function guest_data(): array
	{
		return [
			[['user_id' => ANONYMOUS, 'is_registered' => false]],
			[['user_id' => ANONYMOUS, 'is_registered' => true]],
			[['user_id' => 2, 'is_registered' => false]],
		];
	}

	#[DataProvider('guest_data')]
	public function test_auth_link_rejected_for_guests(array $user_data)
	{
		$provider = $this->get_provider($user_data);
		$provider->expects($this->never())->method('get_service');
		$provider->expects($this->never())->method('link_account_perform_link');

		$this->assertSame('LOGIN_LINK_MISSING_DATA', $provider->link_account([
			'link_method'	=> 'auth_link',
			'oauth_service'	=> 'google',
		]));
	}

	public function test_auth_link_allowed_for_registered_users()
	{
		$provider = $this->get_provider(['user_id' => 2, 'is_registered' => true]);

		// Reaching the service creation means the registered user check passed
		$provider->expects($this->once())
			->method('get_service')
			->willThrowException(new \Exception('SERVICE_REACHED'));
		$provider->expects($this->never())->method('link_account_perform_link');

		$this->assertSame('SERVICE_REACHED', $provider->link_account([
			'link_method'	=> 'auth_link',
			'oauth_service'	=> 'google',
		]));
	}
}
