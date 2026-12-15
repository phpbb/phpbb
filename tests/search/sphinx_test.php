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

class phpbb_search_sphinx_test extends phpbb_test_case
{
	public function test_config_event_can_extend_the_title_in_both_indexes()
	{
		global $phpbb_root_path, $phpEx, $phpbb_container;

		if (!class_exists('SphinxClient'))
		{
			require $phpbb_root_path . 'includes/sphinxapi.' . $phpEx;
		}

		$db = $this->createMock(\phpbb\db\driver\driver_interface::class);
		$db->method('get_sql_layer')->willReturn('mysqli');
		$phpbb_container = new phpbb_mock_container_builder();
		$phpbb_container->set('dbal.tools', $this->createMock(\phpbb\db\tools\tools_interface::class));
		$config = new \phpbb\config\config(array(
			'fulltext_sphinx_id' => 'test',
			'fulltext_sphinx_data_path' => '/index/',
			'fulltext_sphinx_host' => 'localhost',
			'fulltext_sphinx_port' => 9312,
			'fulltext_sphinx_indexer_mem_limit' => 64,
		));
		$dispatcher = new \phpbb\event\dispatcher();
		$title = "CASE WHEN p.post_id = t.topic_first_post_id THEN CONCAT(p.post_subject, ' ', t.topic_desc) ELSE p.post_subject END as title";
		$dispatcher->addListener('core.search_sphinx_modify_config_data', function ($event) use ($title)
		{
			$config_data = $event['config_data'];
			foreach (array('source source_phpbb_test_main', 'source source_phpbb_test_delta : source_phpbb_test_main') as $source)
			{
				foreach ($config_data[$source] as &$setting)
				{
					if ($setting[0] === 'sql_query')
					{
						$setting[1] = str_replace('p.post_subject as title', $title, $setting[1]);
					}
				}
				unset($setting);
			}
			$event['config_data'] = $config_data;
		});

		$error = null;
		$search = new class($error, __DIR__ . '/fixtures/sphinx/', $phpEx, null, $config, $db, new phpbb_mock_user(), $dispatcher) extends \phpbb\search\fulltext_sphinx
		{
			public function generate_config()
			{
				return $this->config_generate() ? $this->config_file_data : '';
			}
		};

		$sphinx_config = $search->generate_config();
		$this->assertSame(2, substr_count($sphinx_config, $title));
		$this->assertStringNotContainsString('p.post_subject as title,', $sphinx_config);
	}
}
