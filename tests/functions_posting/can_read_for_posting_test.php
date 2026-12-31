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

require_once __DIR__ . '/../../phpBB/includes/functions_posting.php';

class phpbb_can_read_for_posting_test extends phpbb_test_case
{
	public function read_permission_cases(): array
	{
		return [
			'allowed by forum permission' => [true, null, true],
			'denied by forum permission' => [false, null, false],
			'explicit override' => [false, true, true],
			'disabled override' => [false, false, false],
			'non-boolean override' => [false, 1, false],
		];
	}

	/**
	 * @dataProvider read_permission_cases
	 */
	public function test_read_permission(bool $can_read, $override, bool $expected): void
	{
		global $auth, $phpbb_dispatcher;

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->expects($override === true ? $this->never() : $this->once())
			->method('acl_get')
			->with('f_read', 7)
			->willReturn($can_read);
		$phpbb_dispatcher = new \phpbb\event\dispatcher(new phpbb_mock_container_builder());

		if ($override !== null)
		{
			$phpbb_dispatcher->addListener('core.posting_before_f_read_check', static function (\phpbb\event\data $event) use ($override) {
				$event['overrides_f_read_check'] = $override;
			});
		}

		$this->assertSame($expected, phpbb_can_read_for_posting(7, 18, 'reply', 23));
	}

	public function test_listener_receives_context_without_changing_the_acl_forum(): void
	{
		global $auth, $phpbb_dispatcher;

		$auth = $this->createMock(\phpbb\auth\auth::class);
		$auth->expects($this->once())->method('acl_get')->with('f_read', 7)->willReturn(false);
		$phpbb_dispatcher = new \phpbb\event\dispatcher(new phpbb_mock_container_builder());
		$context = null;
		$phpbb_dispatcher->addListener('core.posting_before_f_read_check', static function (\phpbb\event\data $event) use (&$context) {
			$context = $event['posting_context'];
			$event['posting_context'] = ['forum_id' => 99];
		});

		$this->assertFalse(phpbb_can_read_for_posting(7, 18, 'reply', 23));
		$this->assertSame([
			'forum_id' => 7,
			'topic_id' => 18,
			'mode' => 'reply',
			'topic_poster' => 23,
		], $context);
	}
}
