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

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../test_framework/phpbb_search_test_case.php';

class phpbb_search_native_test extends phpbb_search_test_case
{
	protected $db;
	protected $db_tools;
	protected $search;

	public function getDataSet()
	{
		return $this->createXMLDataSet(__DIR__ . '/fixtures/posts.xml');
	}

	protected function setUp(): void
	{
		global $phpbb_root_path, $phpEx, $config, $cache;

		parent::setUp();

		// dbal uses cache
		$cache = $this->createMock('\phpbb\cache\service');
		$language = new \phpbb\language\language(new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx));
		$user = $this->createMock('\phpbb\user');

		$lang_loader = new \phpbb\language\language_file_loader($phpbb_root_path, $phpEx);
		$lang = new \phpbb\language\language($lang_loader);
		$user = new \phpbb\user($lang, '\phpbb\datetime');

		$this->db = $this->new_dbal();
		$tools_factory = new \phpbb\db\tools\factory();
		$this->db_tools = $tools_factory->get($this->new_doctrine_dbal());
		$phpbb_dispatcher = new phpbb_mock_event_dispatcher();
		$class = self::get_search_wrapper('\phpbb\search\backend\fulltext_native');
		$config = new \phpbb\config\config([
			'fulltext_native_min_chars' => 2,
			'fulltext_native_max_chars' => 14,
			'max_num_search_keywords' => 10,
		]);
		$this->search = new $class($config, $this->db, $this->db_tools, $phpbb_dispatcher, $language, $user, SEARCH_RESULTS_TABLE, SEARCH_WORDLIST_TABLE, SEARCH_WORDMATCH_TABLE, $phpbb_root_path, $phpEx);
	}

	public static function keywords()
	{
		return array(
			// keywords
			// terms
			// ok
			// must contain ids
			// must not contain ids
			// common words
			array(
				'foo',
				'all',
				true,
				array(1),
				array(),
				array(),
			),
			array(
				'baaz*',
				'all',
				true,
				array('\'baaz%\''),
				array(),
				array(),
			),
			array(
				'ba*az',
				'all',
				true,
				array(4),
				array(),
				array(),
			),
			array(
				'ba*z',
				'all',
				true,
				array(), // <= 3 chars after removing *
				array(),
				array(),
			),
			array(
				'baa* baaz*',
				'all',
				true,
				array('\'baa%\'', 4),
				array(),
				array(),
			),
			array(
				'ba*z baa*',
				'all',
				true,
				array('\'baa%\''), // baz is <= 3 chars, only baa* is left
				array(),
				array(),
			),
			array(
				'baaz* commonword',
				'all',
				true,
				array('\'baaz%\''),
				array(),
				array('commonword'),
			),
			array(
				'foo bar',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			// leading, trailing and multiple spaces
			array(
				'      foo    bar   ',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			// words too short
			array(
				'f',
				'all',
				false,
				null,
				null,
				// short words count as "common" words
				array('f'),
			),
			array(
				'f o o',
				'all',
				false,
				null,
				null,
				array('f', 'o', 'o'),
			),
			array(
				'f -o -o',
				'all',
				false,
				null,
				null,
				array('f', 'o', 'o'),
			),
			array(
				'foo -bar',
				'all',
				true,
				array(1),
				array(2),
				array(),
			),
			// all negative
			array(
				'-foo',
				'all',
				true,
				array(),
				array(1),
				array(),
			),
			array(
				'-foo -bar',
				'all',
				true,
				array(),
				array(1, 2),
				array(),
			),
			array(
				'foo -foo',
				'all',
				true,
				array(1),
				array(1),
				array(),
			),
			array(
				'-foo foo',
				'all',
				true,
				array(1),
				array(1),
				array(),
			),
			// some creative edge cases
			array(
				'foo foo-',
				'all',
				true,
				array(1, 1),
				array(),
				array(),
			),
			array(
				'foo- foo',
				'all',
				true,
				array(1, 1),
				array(),
				array(),
			),
			array(
				'foo-bar',
				'all',
				true,
				array(1, 2),
				array(),
				array(),
			),
			array(
				'foo-bar-foo',
				'all',
				true,
				array(1, 2, 1),
				array(),
				array(),
			),
			// all common
			array(
				'commonword',
				'all',
				false,
				null,
				null,
				array('commonword'),
			),
			// some common
			array(
				'commonword foo',
				'all',
				true,
				array(1),
				array(),
				array('commonword'),
			),
		);
	}

	#[DataProvider('keywords')]
	public function test_split_keywords($keywords, $terms, $ok, $must_contain, $must_not_contain, $common)
	{
		$rv = $this->search->split_keywords($keywords, $terms);
		$this->assertEquals($ok, $rv);
		if ($ok)
		{
			// only check criteria if the search is going to be performed
			$this->assert_array_content_equals($must_contain, $this->search->get_must_contain_ids());
			$this->assert_array_content_equals($must_not_contain, $this->search->get_must_not_contain_ids());
		}
		$this->assert_array_content_equals($common, $this->search->get_common_words());
	}

	public static function data_split_keywords_max(): array
	{
		return [
			'character count within limits separated by more spaces' => [
				'foo    bar    baz    boo    far   faz    roo     rar    raz    zoo',
				'all',
				false,
			],
			'character count within limits separated by spaces' => [
				'foo bar baz boo far faz roo rar raz zoo',
				'all',
				false,
			],
			'character count within limits separated by +, spaces after +' => [
				'foo+ bar+ baz+ boo+ far+ faz+ roo+ rar+ raz+ zoo',
				'all',
				false,
			],
			'character count within limits separated by +, no spaces' => [
				'foo+bar+baz+boo+far+faz+roo+rar+raz+zoo',
				'all',
				false,
			],
			'character count outside limits separated by +, no spaces' => [
				'foo+bar+baz+boo+far+faz+roo+rar+raz+zoo+zar',
				'all',
				true,
			],
			'character count outside limits separated by + and spaces' => [
				'foo +bar +baz +boo +far +faz +roo +rar +raz +zoo +zar',
				'all',
				true,
			],
			'character count outside limits separated by spaces' => [
				'foo bar baz boo far faz roo rar raz zoo zar',
				'all',
				true,
			],
			'character count outside limits separated by -, no spaces' => [
				'foo-bar-baz-boo-far-faz-roo-rar-raz-zoo-zar',
				'all',
				true,
			],
			'character count outside limits separated by - and spaces' => [
				'foo -bar -baz -boo -far -faz -roo -rar -raz -zoo -zar',
				'all',
				true,
			],
			'character count outside limits separated by |, no spaces' => [
				'foo|bar|baz|boo|far|faz|roo|rar|raz|zoo|zar',
				'all',
				true,
			],
			'character count outside limits separated by | and spaces' => [
				'foo |bar |baz |boo |far |faz |roo |rar |raz |zoo |zar',
				'all',
				true,
			],
		];
	}

	#[DataProvider('data_split_keywords_max')]
	public function test_split_max_keywords($keywords, $terms, $expect_error)
	{
		if ($expect_error)
		{
			$this->setExpectedTriggerError(E_USER_NOTICE, 'MAX_NUM_SEARCH_KEYWORDS_REFINE');
		}

		$this->assertTrue($this->search->split_keywords($keywords, $terms));
	}

	public static function data_cleanup(): array
	{
		return [
			'ascii lowercasing and punctuation removal' => [
				'Hello, World! 123 (foo-bar)',
				null,
				'utf-8',
				'hello  world  123  foo bar ',
			],
			'allowed search operator tokens' => [
				'+foo -bar |(baz*)',
				'+-|()* ',
				'utf-8',
				'+foo -bar |(baz*)',
			],
			'allowed hyphen and regex metacharacters' => [
				'foo-bar ^]\\/baz',
				'-^]\\/',
				'utf-8',
				'foo-bar ^]\\/baz',
			],
			'allowed non-ascii character' => [
				'price 10€ & £5',
				'€',
				'utf-8',
				'price 10€    5',
			],
			'german umlauts and sharp s' => [
				'Über größere Äpfel auf der Straße ẞ',
				null,
				'utf-8',
				'ueber groessere aepfel auf der strasse ss',
			],
			'latin ligatures and turkish dotted i' => [
				'Æther œuvre Ĳssel ﬁle ﬂow ﬀ ﬃ ﬄ ﬅ ﬆ İstanbul',
				null,
				'utf-8',
				'aether oeuvre ijssel file flow ff ffi ffl st st istanbul',
			],
			'nfd combining marks normalized to nfc' => [
				"u\u{0308}ber cafe\u{0301}",
				null,
				'utf-8',
				'ueber café',
			],
			'non-latin scripts' => [
				'Привет МИР Ελλάδα',
				null,
				'utf-8',
				'привет мир ελλάδα',
			],
			'cjk and hangul separated individually' => [
				'漢字 한글 𠀀',
				null,
				'utf-8',
				' 漢  字   한  글   𠀀 ',
			],
			'html entities and numeric character references' => [
				'&auml; &#228; &#xE4; &amp; &quot;test&quot;',
				null,
				'utf-8',
				'ae ae ae    test ',
			],
			'symbols and emojis stripped' => [
				'phpBB™ 😀 test',
				null,
				'utf-8',
				'phpbb    test',
			],
			'invalid utf-8 scrubbed to spaces even if question mark allowed' => [
				"hello\xC0\xC1world\xFF",
				'?',
				'utf-8',
				'hello  world ',
			],
			'non-utf8 encoding recoded' => [
				"\xDCber",
				null,
				'iso-8859-1',
				'ueber',
			],
		];
	}

	#[DataProvider('data_cleanup')]
	public function test_cleanup(string $input, ?string $allowed_chars, string $encoding, string $expected): void
	{
		$cleanup = new \ReflectionMethod($this->search, 'cleanup');
		$this->assertSame($expected, $cleanup->invoke($this->search, $input, $allowed_chars, $encoding));
	}
}
