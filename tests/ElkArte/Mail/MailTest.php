<?php

/**
 * TestCase class for the PreparseMail and BuildMail Controllers
 *
 * WARNING. These tests work directly with the local database. Don't run
 * them local if you need to keep your data untouched!
 */

namespace ElkArte\Mail;

use ElkArte;
use ElkArte\Languages\Loader;
use tests\ElkArteCommonSetupTest;

class MailTest extends ElkArteCommonSetupTest
{
	protected $backupGlobalsExcludeList = ['user_info'];
	protected $data = '';
	protected $replacements;

	/**
	 * Initialize or add whatever necessary for these tests
	 */
	protected function setUp(): void
	{
		global $modSettings, $txt;

		// Load in the common items so the system thinks we have an active login
		parent::setUp();

		$this->replacements = [
			'TOPICSUBJECT' => 'Psycho Rant',
			'POSTERNAME' => 'Internet Warrior',
			'SIGNATURE' => 'The internet has made me <strong>mental</strong> :)',
			'BOARDNAME' => 'Some Board',
			'SUBSCRIPTION' => '1234',
			'BODY' => 'We need [b]some[/b] cruft :smile: here so we can [icode]test [b]not bold[/b][/icode] test',
		];

		new ElkArte\Themes\ThemeLoader();
		$lang = new Loader('english', $txt, database());
		$lang->load('EmailTemplates+MaillistTemplates');

		$modSettings['maillist_enabled'] = true;

		// Clean up any existing queued items for test isolation
		$db = database();
		$db->query('', '
			DELETE FROM {db_prefix}mail_queue',
			[]
		);
	}

	protected function tearDown(): void
	{
		$db = database();
		$db->query('', '
			DELETE FROM {db_prefix}mail_queue',
			[]
		);

		parent::tearDown();
	}

	public function testPreParse()
	{
		$mailPreparse = new PreparseMail();

		$subject = $mailPreparse->preparseSubject($this->replacements['TOPICSUBJECT']);
		$body = $mailPreparse->preparseHtml($this->replacements['BODY']);
		$signature = $mailPreparse->preparseSignature($this->replacements['SIGNATURE']);

		$this->assertEquals('Psycho Rant', $subject);

		// render emoji to entities, protect code block, icode
		$this->assertEquals('We need <strong class="bbc_strong">some</strong> cruft&#x1f604;here so we can <span class="bbc_code_inline">test [b]not bold[/b]</span> test', $body);

		// Don't render html in sig, not bold, no smiles
		$this->assertEquals('<hr />The internet has made me mental :)', $signature);
	}

	/**
	 * Test trying looking at a pbe message
	 */
	public function testBuildMail()
	{
		global $modSettings;

		// Use the queue so we can see what is created
		$modSettings['mail_queue'] = 1;

		$mailPreparse = new PreparseMail();

		$this->replacements['TOPICSUBJECT'] = $mailPreparse->preparseSubject($this->replacements['TOPICSUBJECT']);
		$this->replacements['BODY'] = $mailPreparse->preparseHtml($this->replacements['BODY']);
		$this->replacements['SIGNATURE'] = $mailPreparse->preparseSignature($this->replacements['SIGNATURE']);

		// This should build and add it to the queue
		$sendMail = new BuildMail();
		$sendMail->setEmailReplacements($this->replacements);
		$sendMail->buildEmail(
			'a@a.com',
			$this->replacements['TOPICSUBJECT'],
			$this->replacements['BODY'],
			null,
			'm123',
			true);

		// Flush it to the db
		AddMailQueue(true);

		// And now grab it to see what we have
		list($id, $email) = emailsInfo(1);

		$email = $email[0];

		// Sniff the Headers
		$this->assertStringContainsString('X-Mailer: ELK', $email['headers']);
		$this->assertStringContainsString('Mime-Version: 1.0', $email['headers']);
		$this->assertStringContainsString('Content-Type: multipart/alternative;', $email['headers']);
		$this->assertMatchesRegularExpression('~Date: [A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} \+0000~', $email['headers']);

		// Sniff for Plain section (quoted printable UTF-8)
		$this->assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $email['body']);
		$this->assertStringContainsString('Content-Transfer-Encoding: Quoted-Printable', $email['body']);

		// Sniff HTML Quoted Printable Section
		$this->assertStringContainsString('Content-Type: text/html; charset=UTF-8', $email['body']);
		$decoded = quoted_printable_decode($email['body']);
		$this->assertStringContainsString('s="bbc_strong">some</strong> cruft&#x1f604;here so we can <span class="', $decoded);

		// Cleanup queue item
		deleteMailQueueItems($id);
	}

	/**
	 * Test building plain text only email (no multipart container)
	 */
	public function testBuildMailPlainText()
	{
		global $modSettings;

		$modSettings['mail_queue'] = 1;

		$sendMail = new BuildMail();
		$sendMail->buildEmail(
			'a@a.com',
			'Plain Subject',
			'This is a plain text message.',
			null,
			'm124',
			false);

		AddMailQueue(true);

		list($id, $email) = emailsInfo(1);
		$email = $email[0];

		// Headers for single part plain text
		$this->assertStringContainsString('Content-Type: text/plain; charset=UTF-8', $email['headers']);
		$this->assertStringContainsString('Content-Transfer-Encoding: Quoted-Printable', $email['headers']);
		$this->assertStringNotContainsString('multipart/alternative', $email['headers']);

		// Body contains only plain text quoted-printable
		$this->assertStringContainsString('This is a plain text message.', $email['body']);
		$this->assertStringNotContainsString('Content-Type: text/html', $email['body']);

		// Cleanup queue item
		deleteMailQueueItems($id);
	}

	/**
	 * Test CSS caching in BuildMail
	 */
	public function testEmailCssCaching()
	{
		BuildMail::resetEmailCss();
		$sendMail = new BuildMail();
		$css1 = $sendMail->getEmailCss();
		$css2 = $sendMail->getEmailCss();

		$this->assertSame($css1, $css2);
	}

	/**
	 * Test MIME special characters encoding
	 */
	public function testMimeSpecialChars()
	{
		$sendMail = new BuildMail();

		// ASCII string should remain 7bit
		list($asciiResult, $encoding) = $sendMail->mimeSpecialChars('Simple Subject');
		$this->assertEquals('Simple Subject', $asciiResult);
		$this->assertEquals('7bit', $encoding);

		// UTF-8 string with multibyte characters should be base64 encoded
		list($utf8Result, $encodingUtf8) = $sendMail->mimeSpecialChars('Sujet avec accent éè');
		$this->assertStringStartsWith('=?UTF-8?B?', $utf8Result);
		$this->assertStringEndsWith('?=', $utf8Result);
		$this->assertEquals('base64', $encodingUtf8);
	}

	/**
	 * Test conversion of HTML to plain text in BuildMail
	 */
	public function testGetPlainFromHTML()
	{
		$sendMail = new BuildMail();

		$html = '<p>Hello <strong>World</strong>!</p><br /><*> First item<br /><*> Second item';
		$plain = $sendMail->getPlainFromHTML($html);

		$this->assertStringContainsString('Hello', $plain);
		$this->assertStringContainsString('World', $plain);
		$this->assertStringContainsString('[*] First item', $plain);
		$this->assertStringNotContainsString('<strong>', $plain);
	}

	/**
	 * Test setting From and Reply-To headers
	 */
	public function testSetFromHeaders()
	{
		global $webmaster_email, $modSettings;

		$webmaster_email = 'webmaster@example.com';
		unset($modSettings['maillist_mail_from']);

		$sendMail = new BuildMail();
		$sendMail->headers = [];
		$sendMail->setFromHeaders('user@example.com', 'Test User');

		$this->assertContains('From: Test User <' . $webmaster_email . '>', $sendMail->headers);
		$this->assertContains('Reply-To: <user@example.com>', $sendMail->headers);
	}

	/**
	 * Test email address resolution hierarchy across setting permutations
	 */
	public function testEmailAddressResolutionHierarchy()
	{
		global $webmaster_email, $modSettings;

		// Scenario 1: Only webmaster_email configured
		$webmaster_email = 'webmaster@testforum.com';
		unset($modSettings['maillist_mail_from'], $modSettings['maillist_sitename_address'], $modSettings['maillist_sitename_help']);

		$this->assertSame('webmaster@testforum.com', BaseMail::getFromAddress());
		$this->assertSame('webmaster@testforum.com', BaseMail::getReplyToAddress());
		$this->assertSame('webmaster@testforum.com', BaseMail::getListHelpAddress());
		$this->assertSame('webmaster@testforum.com', BaseMail::getReturnPath());

		// Scenario 2: maillist_mail_from configured (overrides webmaster_email)
		$modSettings['maillist_mail_from'] = 'noreply@testforum.com';

		$this->assertSame('noreply@testforum.com', BaseMail::getFromAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getReplyToAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getListHelpAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getReturnPath());

		// Scenario 3: maillist_sitename_address configured
		$modSettings['maillist_sitename_address'] = 'reply@testforum.com';

		$this->assertSame('noreply@testforum.com', BaseMail::getFromAddress());
		$this->assertSame('reply@testforum.com', BaseMail::getReplyToAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getListHelpAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getReturnPath());

		// Scenario 4: All settings populated
		$modSettings['maillist_sitename_help'] = 'help@testforum.com';

		$this->assertSame('noreply@testforum.com', BaseMail::getFromAddress());
		$this->assertSame('reply@testforum.com', BaseMail::getReplyToAddress());
		$this->assertSame('help@testforum.com', BaseMail::getListHelpAddress());
		$this->assertSame('noreply@testforum.com', BaseMail::getReturnPath());
	}

	/**
	 * Test header generation for both standard and maillist post notifications
	 */
	public function testFromAndReplyToHeadersPermutations()
	{
		global $webmaster_email, $modSettings, $context;

		$webmaster_email = 'webmaster@testforum.com';
		$modSettings['maillist_mail_from'] = 'noreply@testforum.com';
		$modSettings['maillist_sitename_address'] = 'postreply@testforum.com';
		$modSettings['maillist_sitename'] = 'Test Community';
		$context['forum_name'] = 'Fallback Forum';

		$sendMail = new BuildMail();

		// Standard email with user reply
		$sendMail->headers = [];
		$sendMail->setFromHeaders('author@userdomain.com', 'Author Name');
		$this->assertContains('From: Author Name <noreply@testforum.com>', $sendMail->headers);
		$this->assertContains('Reply-To: <author@userdomain.com>', $sendMail->headers);

		// Maillist post notification with wrapper and reference
		$sendMail->headers = [];
		$from_wrapper = BaseMail::getFromAddress();
		$sendMail->setFromHeaders('author@userdomain.com', 'Author Name', $from_wrapper, 'msg1234');
		$this->assertContains('From: Author Name <noreply@testforum.com>', $sendMail->headers);
		$this->assertContains('Reply-To: "Test Community" <postreply@testforum.com>', $sendMail->headers);
		$this->assertContains('References: <msg1234@testforum.com>', $sendMail->headers);
	}

	/**
	 * Test RFC 2369 digest headers generation under configured and fallback settings
	 */
	public function testDigestHeadersResolution()
	{
		global $webmaster_email, $modSettings, $boardurl, $mbname;

		$boardurl = 'https://forum.example.com';
		$mbname = 'Example Community';
		$webmaster_email = 'webmaster@example.com';
		unset($modSettings['maillist_mail_from'], $modSettings['maillist_sitename_address'], $modSettings['maillist_sitename_help'], $modSettings['maillist_sitename']);

		$sendMail = new BuildMail();

		// Fallback scenario
		$sendMail->headers = [];
		$sendMail->setDigestHeaders(4);
		$this->assertContains('List-Id: Notifications <notifications.forum.example.com>', $sendMail->headers);
		$this->assertContains('List-Unsubscribe: <https://forum.example.com/index.php?action=profile;area=notification>, <mailto:webmaster@example.com?subject=unsubscribe>', $sendMail->headers);
		$this->assertContains('List-Owner: <mailto:webmaster@example.com> (Example Community)', $sendMail->headers);

		// Configured scenario
		$modSettings['maillist_mail_from'] = 'noreply@example.com';
		$modSettings['maillist_sitename_address'] = 'list@example.com';
		$modSettings['maillist_sitename_help'] = 'support@example.com';
		$modSettings['maillist_sitename'] = 'Custom List Name';

		$sendMail->headers = [];
		$sendMail->setDigestHeaders(4);
		$this->assertContains('List-Id: Notifications <customlistname.forum.example.com>', $sendMail->headers);
		$this->assertContains('List-Unsubscribe: <https://forum.example.com/index.php?action=profile;area=notification>, <mailto:support@example.com?subject=unsubscribe>', $sendMail->headers);
		$this->assertContains('List-Owner: <mailto:support@example.com> (Custom List Name)', $sendMail->headers);

		// Third-party reply-to address scenario (e.g. Gmail for post-by-email)
		$boardurl = 'https://www.elkarte.net';
		$modSettings['maillist_mail_from'] = 'noreply@elkarte.net';
		$modSettings['maillist_sitename_address'] = 'elkarte@gmail.com';
		$modSettings['maillist_sitename_help'] = 'help@elkarte.net';
		$modSettings['maillist_sitename'] = 'ElkArte Forum';

		$sendMail->headers = [];
		$sendMail->setDigestHeaders(4);
		// List-Id MUST use the forum domain namespace (RFC 2919), not third-party gmail.com
		$this->assertContains('List-Id: Notifications <elkarteforum.www.elkarte.net>', $sendMail->headers);
		$this->assertContains('List-Unsubscribe: <https://www.elkarte.net/index.php?action=profile;area=notification>, <mailto:help@elkarte.net?subject=unsubscribe>', $sendMail->headers);
		$this->assertContains('List-Owner: <mailto:help@elkarte.net> (ElkArte Forum)', $sendMail->headers);

		// Fallback when boardurl is empty
		$boardurl = '';
		$modSettings['maillist_sitename'] = '';
		$sendMail->headers = [];
		$sendMail->setDigestHeaders(4);
		$this->assertContains('List-Id: Notifications <notifications.elkarte.net>', $sendMail->headers);
	}

	/**
	 * Test Mail keep-alive settings and connection lifecycle methods
	 */
	public function testMailKeepAlive()
	{
		$mail = new Mail();

		$this->assertFalse($mail->isKeepAlive());
		$this->assertFalse($mail->isConnected());

		$mail->setKeepAlive(true);
		$this->assertTrue($mail->isKeepAlive());

		$mail->closeSMTP();
		$this->assertFalse($mail->isConnected());

		$mail->setKeepAlive(false);
		$this->assertFalse($mail->isKeepAlive());
	}

	/**
	 * Test QueueMail queue processing with keep-alive
	 */
	public function testQueueMailProcessing()
	{
		global $modSettings;

		$modSettings['mail_queue'] = 1;

		$sendMail = new BuildMail();
		$sendMail->buildEmail(
			'test1@example.com',
			'Queued Subject 1',
			'Message body 1',
			null,
			'm125',
			false);
		$sendMail->buildEmail(
			'test2@example.com',
			'Queued Subject 2',
			'Message body 2',
			null,
			'm126',
			false);

		AddMailQueue(true);

		$queueMail = new QueueMail();
		// Force send bypassing schedule ts checks
		$result = $queueMail->reduceMailQueue(10, true, true);

		// With default PHP mail or mock, queue reduction executes
		$this->assertTrue($result);
	}

	public function testDisabledMailTypeSuppressesBuildAndQueue()
	{
		global $modSettings;

		$originalMailType = $modSettings['mail_type'] ?? null;
		$modSettings['mail_type'] = BaseMail::MAIL_TYPE_NONE;
		$modSettings['mail_queue'] = 1;

		try
		{
			$sendMail = new BuildMail();
			$result = $sendMail->buildEmail(
				'disabled@example.com',
				'Should not be queued',
				'This message must not be built or queued.',
				null,
				'm900',
				false
			);

			AddMailQueue(true);

			$this->assertTrue($result);
			$this->assertSame(0, (int) list_getMailQueueSize());
		}
		finally
		{
			$this->restoreMailType($originalMailType);
		}
	}

	public function testDisabledMailTypeLeavesQueuedMailUntouched()
	{
		global $modSettings;

		$originalMailType = $modSettings['mail_type'] ?? null;

		try
		{
			$modSettings['mail_type'] = '0';
			$modSettings['mail_queue'] = 1;

			$sendMail = new BuildMail();
			$sendMail->buildEmail(
				'queued@example.com',
				'Queued before disabling',
				'This message should wait in the queue.',
				null,
				'm901',
				false
			);
			AddMailQueue(true);

			$this->assertSame(1, (int) list_getMailQueueSize());

			$modSettings['mail_type'] = BaseMail::MAIL_TYPE_NONE;

			$queueMail = new QueueMail();
			$result = $queueMail->reduceMailQueue(10, true, true);

			$this->assertFalse($result);
			$this->assertSame(1, (int) list_getMailQueueSize());
		}
		finally
		{
			$this->restoreMailType($originalMailType);
		}
	}

	public function testMailSendIsSuppressedWhenDisabled()
	{
		global $modSettings;

		$originalMailType = $modSettings['mail_type'] ?? null;
		$modSettings['mail_type'] = BaseMail::MAIL_TYPE_NONE;

		try
		{
			$mail = new Mail();

			$this->assertTrue($mail->sendMail('disabled@example.com', 'Suppressed', '', 'Nothing should be delivered.'));
		}
		finally
		{
			$this->restoreMailType($originalMailType);
		}
	}

	private function restoreMailType($value): void
	{
		global $modSettings;

		if ($value === null)
		{
			unset($modSettings['mail_type']);
		}
		else
		{
			$modSettings['mail_type'] = $value;
		}
	}
}
