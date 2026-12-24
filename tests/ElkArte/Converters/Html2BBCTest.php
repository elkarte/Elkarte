<?php

namespace ElkArte\Converters;

use PHPUnit\Framework\TestCase;

class Html2BBCTest extends TestCase
{
	protected $backupGlobalsExcludeList = ['user_info'];
	public $bbcTestCases;

	/**
	 * Prepare what is necessary to use in these tests.
	 *
	 * setUp() is run automatically by the testing framework before each test method.
	 */
	protected function setUp(): void
	{
		$this->bbcTestCases = [
			[
				'Test bold',
				'<strong class="bbc_strong">bold</strong>',
				'[b]bold[/b]',
			],
			[
				'Named links',
				'<a href="http://www.elkarte.net/" class="bbc_link" target="_blank">ElkArte</a>',
				'[url=http://www.elkarte.net/]ElkArte[/url]',
			],
			[
				'URL link',
				'<a href="http://www.elkarte.net/" class="bbc_link" target="_blank">http://www.elkarte.net/</a>',
				'[url=http://www.elkarte.net/]http://www.elkarte.net/[/url]',
			],
			[
				'Lists',
				'<ul class="bbc_list"><li>item</li><li><ul class="bbc_list"><li>sub item</li></ul></li><li>item</li></ul>',
				'[list][li]item[/li][li][list][li]sub item[/li][/list][/li][li]item[/li][/list]'
			],
			[
				'Tables',
				'<table class="bbc_table"><tr><td><table class="bbc_table"><tr><td>test</td></tr></table></td></tr></table>',
				'[table][tr][td][table][tr][td]test[/td][/tr][/table][/td][/tr][/table]',
			],
			[
				'Ignore document head content in body',
				'<div><title>Email Title</title><meta name="viewport" content="width=device-width"><style>p{color:red}</style><p>Hello</p></div>',
				'Hello',
			],
			[
				'Collapse source whitespace',
				"<p>Hello\n      world</p>",
				'Hello world',
			],
			[
				'Drop unknown wrapper tags but keep content',
				'<p>Hello <customtag>world</customtag></p>',
				'Hello world',
			],
			[
				'Unwrap Outlook SafeLinks',
				'<a href="https://na01.safelinks.protection.outlook.com/?url=https%3A%2F%2Fexample.com%2Fpath&amp;data=abc">https://example.com/path</a>',
				'[url=https://example.com/path]https://example.com/path[/url]',
			],
		];
	}

	/**
	 * testHTML2BBcode, parse html to BBC and checks that the results are what we expect
	 */
	public function testHTML2BBcode()
	{
		foreach ($this->bbcTestCases as $testcase)
		{
			$name = $testcase[0];
			$test = $testcase[1];
			$expected = $testcase[2];

			$parser = new Html2BBC($test);

			// Convert the html to bbc
			$result = $parser->get_bbc();

			// Remove pretty print newlines
			$result = str_replace("\n", '', $result);

			$this->assertEquals($expected, $result, $name);
		}
	}
}
