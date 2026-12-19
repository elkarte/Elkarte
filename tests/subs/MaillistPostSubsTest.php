<?php

/**
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

use tests\ElkArteCommonSetupTest;

class MaillistPostSubsTest extends ElkArteCommonSetupTest
{
	protected $backupGlobalsExcludeList = ['user_info'];
	public $bbcTestCases;
	private $created_filter_ids = [];

	/**
	 * Prepare what is necessary to use in these tests.
	 *
	 * setUp() is run automatically by the testing framework before each test method.
	 */
	protected function setUp(): void
	{
		global $txt, $mbname, $modSettings;

		parent::setUp();

		require_once(SUBSDIR . '/Maillist.subs.php');
		require_once(SUBSDIR . '/MaillistPost.subs.php');

		$this->bbcTestCases = [
			[
				'Test bold',
				'**bold**',
				'[b]bold[/b]',
			],
			[
				'Named links',
				'[ElkArte](http://www.elkarte.net/)',
				'[url=http://www.elkarte.net/]ElkArte[/url]',
			],
			[
				'URL link',
				'[http://www.elkarte.net/](http://www.elkarte.net/)',
				'[url=http://www.elkarte.net/]http://www.elkarte.net/[/url]',
			],
			// This test is here only to remind that the Markdown library doesn't support nested lists
			[
				'Lists',
				'* item
    * sub item
*item',
				'[list][li]item[/li][li]sub item *item[/li][/list]',
			],
		];

		// Minimal globals used by pbe_clean_email_subject
		$txt['RE:'] = 'Re:';
		$txt['SUBJECT:'] = 'Subject:';
		$txt['FW:'] = 'Fw:';
		$txt['FWD:'] = 'Fwd:';
		$mbname = 'MySite';
		$modSettings['maillist_sitename'] = '';

		// Seed some parser/filter rows for tests that depend on DB-driven filters
		$db = database();

		// Parser: simple string marker
		$db->insert('insert', '{db_prefix}postby_emails_filters',
			[
				'filter_style' => 'string',
				'filter_from' => 'string',
				'filter_to' => 'string',
				'filter_type' => 'string',
				'filter_order' => 'int',
				'filter_name' => 'string',
			],
			[
				'parser',
				'--- Original Message ---',
				'',
				'string',
				1,
				'split_marker',
			],
			['id_filter']
		);

		// Parser: regex that matches typical "On ... wrote:" line
		$db->insert('insert', '{db_prefix}postby_emails_filters',
			[
				'filter_style' => 'string',
				'filter_from' => 'string',
				'filter_to' => 'string',
				'filter_type' => 'string',
				'filter_order' => 'int',
				'filter_name' => 'string',
			],
			[
				'parser',
				'~^On .* wrote:$~m',
				'',
				'regex',
				2,
				'split_regex',
			],
			['id_filter']
		);

		// Record created parser ids
		$request = $db->query('', '
			SELECT id_filter FROM {db_prefix}postby_emails_filters 
			WHERE filter_name IN ({array_string:n}) 
			ORDER BY id_filter ASC', [
			'n' => ['split_marker', 'split_regex']
		]);
		while ($row = $request->fetch_assoc())
		{
			$this->created_filter_ids[] = (int) $row['id_filter'];
		}
		$request->free_result();

		// Filters: regex and string replacements
		$db->insert('insert', '{db_prefix}postby_emails_filters',
			[
				'filter_style' => 'string',
				'filter_from' => 'string',
				'filter_to' => 'string',
				'filter_type' => 'string',
				'filter_order' => 'int',
				'filter_name' => 'string',
			],
			[
				'filter',
				'~--\\s*Sent from .*$~m',
				'',
				'regex',
				1,
				'sig_regex',
			],
			['id_filter']
		);

		$db->insert('insert', '{db_prefix}postby_emails_filters',
			[
				'filter_style' => 'string',
				'filter_from' => 'string',
				'filter_to' => 'string',
				'filter_type' => 'string',
				'filter_order' => 'int',
				'filter_name' => 'string',
			],
			[
				'filter',
				'foo',
				'bar',
				'string',
				2,
				'swap_foo_bar',
			],
			['id_filter']
		);

		$request = $db->query('', '
			SELECT id_filter 
			FROM {db_prefix}postby_emails_filters 
			WHERE filter_name IN ({array_string:n}) 
			ORDER BY id_filter ASC', [
			'n' => ['sig_regex', 'swap_foo_bar']
		]);
		while ($row = $request->fetch_assoc())
		{
			$this->created_filter_ids[] = (int) $row['id_filter'];
		}
		$request->free_result();

		// Reset only now: pbe_load_filters() reloads after a reset, so resetting before the inserts cached empty results
		pbe_load_filters('filter', true);
		pbe_load_filters('parser', true);
	}

	protected function tearDown(): void
	{
		// The filters are cached per request, drop them so the next test sees its own rows
		pbe_load_filters('filter', true);
		pbe_load_filters('parser', true);
		// Cleanup created filters
		if (!empty($this->created_filter_ids))
		{
			$db = database();
			$db->query('', '
			DELETE FROM {db_prefix}postby_emails_filters 
			WHERE id_filter IN ({array_int:ids})', [
				'ids' => $this->created_filter_ids,
			]);
		}

		parent::tearDown();
	}

	/**
	 * testHTML2BBcode, parse html to BBC and checks that the results are what we expect
	 */
	public function testpbe_email_to_bbc()
	{
		foreach ($this->bbcTestCases as $testcase)
		{
			$name = $testcase[0];
			$test = $testcase[1];
			$expected = $testcase[2];

			// Convert the html to bbc
			$result = pbe_email_to_bbc($test, false);

			// Remove pretty print newlines
			$result = str_replace("\n", '', $result);

			$this->assertEquals($expected, $result);
		}
	}

	public function testRunParsersCutsOnFirstMatch()
	{
		// Should cut at string marker
		$body = "Reply line\n--- Original Message ---\nold stuff";
		$result = pbe_run_parsers($body);
		$this->assertSame("Reply line\n", $result);

		// Should cut at regex marker
		$body2 = "Top\nOn Tue Dec 1, 2020 wrote:\nquoted";
		$result2 = pbe_run_parsers($body2);
		$this->assertSame("Top\n", $result2);

		// No markers -> returns original
		$body3 = "Just a message";
		$result3 = pbe_run_parsers($body3);
		$this->assertSame($body3, $result3);
	}

	public function testRunParsersRetriesRegexWithDotall()
	{
		$db = database();
		$db->insert('insert', '{db_prefix}postby_emails_filters',
			[
				'filter_style' => 'string',
				'filter_from' => 'string',
				'filter_to' => 'string',
				'filter_type' => 'string',
				'filter_order' => 'int',
				'filter_name' => 'string',
			],
			[
				'parser',
				'/StartQuote \d{4}.*?EndQuote:/',
				'',
				'regex',
				999,
				'multiline_parser',
			],
			['id_filter']
		);
		$request = $db->query('', 'SELECT id_filter FROM {db_prefix}postby_emails_filters WHERE filter_name = {string:n}', ['n' => 'multiline_parser']);
		[$id] = $request->fetch_row();
		$request->free_result();
		$this->created_filter_ids[] = (int) $id;

		pbe_load_filters('parser', true);

		$body = "Reply\nStartQuote 2026\n    line EndQuote:\nquoted";
		$this->assertSame("Reply\n", pbe_run_parsers($body));
	}

	public function testFallbackQuoteHeaderParser()
	{
		$html = '<div class="moz-cite-prefix">Reply text</div>'
			. '<div class="moz-cite-prefix">On someday someone wrote:<br></div>'
			. '<blockquote type="cite">quoted text</blockquote>';

		$result = pbe_run_parsers($html);

		$this->assertStringContainsString('Reply text', $result);
		$this->assertStringNotContainsString('quoted text', $result);
	}

	public function testRegexAddModifier()
	{
		$this->assertSame('~foo.*bar~is', pbe_regex_add_modifier('~foo.*bar~i', 's'));
		$this->assertSame('~foo.*bar~si', pbe_regex_add_modifier('~foo.*bar~si', 's'));
		$this->assertSame('/foo.*bar/s', pbe_regex_add_modifier('/foo.*bar/', 's'));
		$this->assertSame('not a regex', pbe_regex_add_modifier('not a regex', 's'));
	}

	public function testHtmlReplyQuoteHeaderAndWhitespace()
	{
		$html = '<html><body>'
			. '<div class="moz-cite-prefix">Well it says I can reply ... test see' . "\n"
			. '      it this works!</div>'
			. '<div class="moz-cite-prefix">On 12/19/2026 10:41 AM, steve via' . "\n"
			. '      ForeForums wrote:<br></div>'
			. '<blockquote type="cite"><meta name="viewport" content="width=device-width">'
			. '<title>[ForeForums] Email Testing</title><p>Quoted original message</p></blockquote>'
			. '</body></html>';

		$result = pbe_email_to_bbc($html, true);

		$this->assertSame('Well it says I can reply ... test see it this works!', trim($result));
		$this->assertStringNotContainsString('Quoted original message', $result);
	}

	public function testHtmlBottomPostKeepsResponseOutsideQuote()
	{
		$html = '<html><body>'
			. '<div class="moz-cite-prefix">On 12/19/2026 2:15 PM, steve via' . "\n"
			. '      ForeForums wrote:<br></div>'
			. '<blockquote type="cite"><meta name="viewport" content="width=device-width">'
			. '<title>Re: [ForeForums] Email Testing</title><p>Quoted original message</p></blockquote>'
			. '<p>The Below the quote response for a test</p>'
			. '<p>Smile!</p>'
			. '</body></html>';

		$result = pbe_email_to_bbc($html, true);

		$this->assertSame('The Below the quote response for a test' . "\n\n" . 'Smile!', trim($result));
		$this->assertStringNotContainsString('Quoted original message', $result);
		$this->assertStringNotContainsString('[quote', $result);
	}

	public function testHtmlReplyAboveAndBelowQuoteKeepsBoth()
	{
		$html = '<html><body>'
			. '<p>Above the quote response</p>'
			. '<div class="moz-cite-prefix">On 12/19/2026 2:15 PM, steve via ForeForums wrote:<br></div>'
			. '<blockquote type="cite"><p>Quoted original message</p></blockquote>'
			. '<p>Below the quote response</p>'
			. '</body></html>';

		$result = pbe_email_to_bbc($html, true);

		$this->assertStringContainsString('Above the quote response', $result);
		$this->assertStringContainsString('Below the quote response', $result);
		$this->assertStringNotContainsString('Quoted original message', $result);
		$this->assertStringNotContainsString('[quote', $result);
	}

	public function testPlainBottomPostKeepsResponseOutsideQuote()
	{
		$plain = "On 12/19/2026 2:15 PM, steve via ForeForums wrote:\n"
			. "> quoted line 1\n>\n> quoted line 2\n\n"
			. "The Below the quote response for a test\n\nSmile!\n";

		$result = pbe_email_to_bbc($plain, false);

		$this->assertStringContainsString('The Below the quote response for a test', $result);
		$this->assertStringContainsString('Smile!', $result);
		$this->assertStringNotContainsString('quoted line 1', $result);
		$this->assertStringNotContainsString('[quote', $result);
	}

	public function testEmailFormatClosesUnclosedQuote()
	{
		global $modSettings;

		$oldShort = $modSettings['maillist_short_line'] ?? null;
		$oldLeftover = $modSettings['maillist_leftover_remove'] ?? null;
		$oldSig = $modSettings['maillist_sig_keys'] ?? null;

		$modSettings['maillist_short_line'] = 33;
		$modSettings['maillist_leftover_remove'] = '';
		$modSettings['maillist_sig_keys'] = '';

		try
		{
			$out = (new \ElkArte\Maillist\EmailFormat())->reflow("[quote]\nHello\nWorld");
			$this->assertSame(substr_count($out, '[quote]'), substr_count($out, '[/quote]'));
			$this->assertStringContainsString('[/quote]', $out);
		}
		finally
		{
			if ($oldShort === null) { unset($modSettings['maillist_short_line']); } else { $modSettings['maillist_short_line'] = $oldShort; }
			if ($oldLeftover === null) { unset($modSettings['maillist_leftover_remove']); } else { $modSettings['maillist_leftover_remove'] = $oldLeftover; }
			if ($oldSig === null) { unset($modSettings['maillist_sig_keys']); } else { $modSettings['maillist_sig_keys'] = $oldSig; }
		}
	}

	public function testFixClientQuotesConvertsSlashDateHeader()
	{
		global $txt;

		$oldOn = $txt['email_on'] ?? null;
		$oldWrote = $txt['email_wrote'] ?? null;
		$oldAt = $txt['email_at'] ?? null;
		$oldQuoting = $txt['email_quoting'] ?? null;
		$oldQuoteFrom = $txt['email_quotefrom'] ?? null;
		$txt['email_on'] = 'On';
		$txt['email_wrote'] = 'Wrote';
		$txt['email_at'] = 'at';
		$txt['email_quoting'] = 'Quoting';
		$txt['email_quotefrom'] = 'Quote from';

		try
		{
			$body = "On 12/19/2026 10:41 AM, steve via ForeForums wrote:\n\n[quote]quoted[/quote]";
			$result = pbe_fix_client_quotes($body);

			$this->assertStringContainsString('[quote author=steve via ForeForums]', $result);
			$this->assertStringContainsString('quoted', $result);
			$this->assertSame(1, substr_count($result, '[quote'));
			$this->assertSame(1, substr_count($result, '[/quote]'));
		}
		finally
		{
			$values = [
				'email_on' => $oldOn,
				'email_wrote' => $oldWrote,
				'email_at' => $oldAt,
				'email_quoting' => $oldQuoting,
				'email_quotefrom' => $oldQuoteFrom,
			];
			foreach ($values as $key => $value)
			{
				if ($value === null)
				{
					unset($txt[$key]);
				}
				else
				{
					$txt[$key] = $value;
				}
			}
		}
	}

	public function testFilterEmailMessageAppliesRegexAndString()
	{
		$text = "Hello foo\n-- Sent from MyPhone";
		$filtered = pbe_filter_email_message($text);
		$this->assertStringNotContainsString('Sent from', $filtered);
		$this->assertStringContainsString('bar', $filtered, 'foo should be replaced with bar');
		$this->assertStringNotContainsString('foo', $filtered);
	}

	public function testEmailQuoteDepthLevelsAndUpdate()
	{
		$line = '> hello';
		$depth = pbe_email_quote_depth($line); // default update = true
		$this->assertSame(1, $depth);
		$this->assertSame('hello', $line);

		$line2 = '>>there';
		$copy = $line2;
		$depth2 = pbe_email_quote_depth($line2, false); // do not update
		$this->assertSame(2, $depth2);
		$this->assertSame($copy, $line2, 'Line should be unchanged when update=false');
	}

	public function testFixEmailQuotesBuildsBBC()
	{
		$body = "> a\n>> b\nplain";
		$out = pbe_fix_email_quotes($body, false);

		// Contains nested quotes and closes properly
		$this->assertStringContainsString('[quote]', $out);
		$this->assertStringContainsString('[/quote]', $out);
		$this->assertSame(substr_count($out, '[quote]'), substr_count($out, '[/quote]'));
		$this->assertStringContainsString('a', $out);
		$this->assertStringContainsString('b', $out);

		// Ensure trailing plain text remains
		$this->assertStringContainsString("\nplain", $out);
	}

	public function testCleanEmailSubjectStripsPrefixes()
	{
		global $txt, $mbname;

		$mbname = 'MySite';
		$subj = $txt['RE:'] . ' [' . $mbname . '] ' . $txt['FWD:'] . ' ' . $txt['SUBJECT:'] . ' Hello there';
		$clean = pbe_clean_email_subject($subj);
		$this->assertSame('Hello there', $clean);

		$this->assertTrue(pbe_clean_email_subject('Just fine', true));
	}

	public function testStrReplaceOnce()
	{
		$hay = 'xx foo yy foo';
		$res = pbe_str_replace_once('foo', 'bar', $hay);
		$this->assertSame('xx bar yy foo', $res);
	}

	public function testFiltersAreCachedPerRequest()
	{
		$first = pbe_load_filters('filter');
		$this->assertNotEmpty($first);

		// Rows added after the first load are not seen until the cache is reset
		$db = database();
		$db->insert('insert', '{db_prefix}postby_emails_filters',
			['filter_style' => 'string', 'filter_from' => 'string', 'filter_to' => 'string', 'filter_type' => 'string', 'filter_order' => 'int', 'filter_name' => 'string'],
			['filter', 'zzz', 'yyy', 'string', 99, 'cache_probe'],
			['id_filter']
		);
		$request = $db->query('', 'SELECT id_filter FROM {db_prefix}postby_emails_filters WHERE filter_name = {string:n}', ['n' => 'cache_probe']);
		while ($row = $request->fetch_assoc())
		{
			$this->created_filter_ids[] = (int) $row['id_filter'];
		}
		$request->free_result();

		$this->assertSame($first, pbe_load_filters('filter'));
		$this->assertCount(count($first) + 1, pbe_load_filters('filter', true));
	}

	public function testReplyPermissionMatrix()
	{
		$pbe = static fn(array $perms, int $id = 5, bool $admin = false) => [
			'profile' => ['id_member' => $id],
			'user_info' => ['is_admin' => $admin, 'permissions' => $perms],
		];

		// Admin always allowed
		$this->assertSame(['allowed' => true, 'approved' => true], pbe_reply_permission($pbe([], 5, true), ['id_member_started' => 9], true));

		// Other people's topic needs post_reply_any
		$this->assertTrue(pbe_reply_permission($pbe(['post_reply_any']), ['id_member_started' => 9], false)['allowed']);
		$this->assertFalse(pbe_reply_permission($pbe(['post_reply_own']), ['id_member_started' => 9], false)['allowed']);

		// Own topic needs post_reply_own, even when ids differ in type (string from the db vs int)
		$this->assertTrue(pbe_reply_permission($pbe(['post_reply_own']), ['id_member_started' => '5'], false)['allowed']);
		$this->assertFalse(pbe_reply_permission($pbe(['post_reply_any']), ['id_member_started' => '5'], false)['allowed']);

		// Post moderation, unapproved replies only
		$result = pbe_reply_permission($pbe(['post_unapproved_replies_any']), ['id_member_started' => 9], true);
		$this->assertSame(['allowed' => true, 'approved' => false], $result);

		// Post moderation off, the unapproved permission alone is not enough
		$this->assertFalse(pbe_reply_permission($pbe(['post_unapproved_replies_any']), ['id_member_started' => 9], false)['allowed']);

		// Having post_reply_any wins over the unapproved permission
		$result = pbe_reply_permission($pbe(['post_reply_any', 'post_unapproved_replies_any']), ['id_member_started' => 9], true);
		$this->assertSame(['allowed' => true, 'approved' => true], $result);
	}

	public function testBanCheck()
	{
		$db = database();
		$pbe = ['profile' => ['id_member' => 987654, 'email_address' => 'banned.user@example.invalid'], 'user_info' => ['is_admin' => false, 'permissions' => []]];
		$this->assertFalse(pbe_is_banned($pbe));

		$db->insert('insert', '{db_prefix}ban_groups',
			['name' => 'string', 'ban_time' => 'int', 'expire_time' => 'raw', 'cannot_access' => 'int', 'cannot_register' => 'int', 'cannot_post' => 'int', 'cannot_login' => 'int', 'reason' => 'string', 'notes' => 'string'],
			['pbe_test_ban', time(), 'NULL', 0, 0, 1, 0, '', ''],
			['id_ban_group']
		);
		$request = $db->query('', 'SELECT id_ban_group FROM {db_prefix}ban_groups WHERE name = {string:n}', ['n' => 'pbe_test_ban']);
		[$group] = $request->fetch_row();
		$request->free_result();

		try
		{
			$db->insert('insert', '{db_prefix}ban_items',
				['id_ban_group' => 'int', 'email_address' => 'string'],
				[(int) $group, '%@example.invalid'],
				['id_ban']
			);

			$this->assertTrue(pbe_is_banned($pbe));

			// Admins are never banned
			$pbe['user_info']['is_admin'] = true;
			$this->assertFalse(pbe_is_banned($pbe));
		}
		finally
		{
			$db->query('', 'DELETE FROM {db_prefix}ban_items WHERE id_ban_group = {int:g}', ['g' => (int) $group]);
			$db->query('', 'DELETE FROM {db_prefix}ban_groups WHERE id_ban_group = {int:g}', ['g' => (int) $group]);
		}
	}

	public function testFloodCheckSkippedWhenDisabledOrExempt()
	{
		global $modSettings;

		$old = $modSettings['spamWaitTime'] ?? null;
		$pbe = ['profile' => ['id_member' => 987654], 'user_info' => ['is_admin' => false, 'permissions' => []]];

		$modSettings['spamWaitTime'] = 0;
		$this->assertFalse(pbe_is_flooding($pbe));

		// No posts at all for this member, so never flooding
		$modSettings['spamWaitTime'] = 5;
		$this->assertFalse(pbe_is_flooding($pbe));

		$modSettings['spamWaitTime'] = $old;
	}

	public function testPrepareTextConvertsToMarkdown()
	{
		$msg = '[b]bold[/b] and a link: [url=https://example.com]Ex[/url]';
		$subj = 'Hello';
		$sig = "\n--\nSig here";
		pbe_prepare_text($msg, $subj, $sig);
		$this->assertStringContainsString('**bold**', $msg);
		$this->assertNotEmpty($subj);
	}
}
