<?php

namespace ElkArte\Helper;

use PHPUnit\Framework\TestCase;

class UtilTest extends TestCase
{
	protected $string = '';
	protected $backupGlobalsExcludeList = ['user_info'];

	/**
	 * Prepare what is necessary to use in these tests.
	 *
	 * setUp() is run automatically by the testing framework before each test method.
	 */
	protected function setUp(): void
	{
		require_once(__DIR__ . '/../../../sources/Load.php');

		// Create a utf-8 string with 4 byte characters
		$this->string = html_entity_decode('Some 4 byte characters&#x2070e;&#x20731;&#x20779; for elkarte testing', ENT_COMPAT, 'UTF-8');
	}

	/**
	 * cleanup data we no longer need at the end of the tests in this class.
	 *
	 * tearDown() is run automatically by the testing framework after each test method.
	 */
	protected function tearDown(): void
	{
	}

	/**
	 * entity fix test, is this even used?
	 */
	public function test_entity_fix()
	{
		$string = '8237'; // 0x202D
		$this->assertEmpty(Util::entity_fix($string));
	}

	/**
	 * Entity check tests
	 */
	public function test_entity_check()
	{
		// Valid entity is preserved
		$this->assertEquals('&#9829;', Util::entity_check('&#9829;'));

		// Invalid entity is stripped
		$this->assertEquals('', Util::entity_check('&#8237;'));
	}

	/**
	 * various htmlspecialchars tests
	 */
	public function test_htmlspecialchars()
	{
		$string = 'Some string &amp;#8238; with "special" chars like & and &gt;';
		$double_false = 'Some string &amp;#8238; with &quot;special&quot; chars like &amp; and &gt;';
		$double_true  = 'Some string &amp;amp;#8238; with &quot;special&quot; chars like &amp; and &amp;gt;';

		// Default call should double-encode (& => &amp;)
		$this->assertEquals($double_true, Util::htmlspecialchars($string));

		// Explicitly passing $double = false should skip pre-existing entities
		$this->assertEquals($double_false, Util::htmlspecialchars($string, ENT_COMPAT, 'UTF-8', false));
	}

	/**
	 * Trim some chaff from the string
	 */
	public function test_htmltrim()
	{
		$string = ' &nbsp;	&#x202D;Some string with leading spaces';
		$actual1 = 'Some string with leading spaces';

		Util::htmltrim($string);
		$this->assertEquals(Util::htmltrim($string), $actual1);
	}

	/**
	 * strpos with some 4byte characters
	 */
	public function test_strpos()
	{
		// Should be 30, strpos would say 39
		$this->assertEquals(30, Util::strpos($this->string, 'elkarte'));
	}

	/**
	 * substr with some 4 byte characters
	 */
	public function test_substr()
	{
		// Should be 30, strpos would say 39
		$this->assertEquals('elkarte', Util::substr($this->string, 30, 7));
	}

	public function test_numeric_entities_are_single_characters()
	{
		$string = 'you&#039;re &amp; &#x1F600; welcome';

		$this->assertSame('you&#39;re &amp; &#128512; welcome', Util::substr($string, 0));
		$this->assertSame('you&#39;re', Util::substr($string, 0, 6));
		$this->assertSame(11, Util::strpos($string, 'welcome'));
		$this->assertSame(11, Util::strpos($string, 'welcome', 0, true));
		$this->assertSame(3, Util::strpos($string, '&#039;re'));
		$this->assertFalse(Util::strpos($string, 'missing'));
	}

	/**
	 * upper case it
	 */
	public function test_uppercase()
	{
		$string = 'Sôn bôn de magnà el véder, el me fa minga mal.';
		$actual = 'SÔN BÔN DE MAGNÀ EL VÉDER, EL ME FA MINGA MAL.';

		$this->assertEquals(Util::strtoupper($string), $actual);
	}

	/**
	 * lower case
	 */
	public function test_lowercase()
	{
		$string = 'Sôn bôn de magnà el véder, el me fa minga mal.';
		$actual = 'sôn bôn de magnà el véder, el me fa minga mal.';

		$this->assertEquals(Util::strtolower($string), $actual);
	}

	/**
	 * shorten a chunk of text, here with 4 byte characters
	 */
	public function test_shorten_text()
	{
		$actual = html_entity_decode('Some 4 byte characters&#x2070e;&#x20731;&#x20779;', ENT_COMPAT, 'UTF-8');

		$this->assertEquals(Util::shorten_text($this->string, 26, true, ''), $actual);
	}

	/**
	 * Cut the html text, this one understands that html code does not account for any space
	 */
	public function test_shorten_html()
	{
		$string = '<div><b><i><u>ElkArte Forum Software</u></i></b></div>';
		$actual = '<div><b><i><u>ElkArte...</u></i></b></div>';

		$this->assertEquals(Util::shorten_html($string, 12), $actual);
	}

	public function test_shortened_html_preserves_numeric_entities_in_preview()
	{
		$string = '<strong>you&#039;re welcome everyone</strong>';
		$preview = Util::shorten_html($string, 15);

		$this->assertSame($string, Util::shorten_html($string, 128));
		$this->assertSame('<strong>you&#39;re...</strong>', $preview);
		$this->assertSame('&lt;strong&gt;you&amp;#39;re...&lt;/strong&gt;', Util::htmlspecialchars($preview));
	}

	public function test_shortened_preview_keeps_escaped_markup_as_text()
	{
		$string = '<strong>you&#039;re &lt;script&gt; welcome everyone</strong>';
		$preview = Util::shorten_html($string, 29);
		$attribute = Util::htmlspecialchars($preview);

		$document = new \DOMDocument();
		$document->loadHTML('<span title="' . $attribute . '"></span>');
		$title = $document->getElementsByTagName('span')->item(0)->getAttribute('title');

		$tooltip = new \DOMDocument();
		$tooltip->loadHTML('<div>' . $title . '</div>');
		$this->assertSame("you're <script> welcome...", $tooltip->getElementsByTagName('div')->item(0)->textContent);
		$this->assertCount(0, $tooltip->getElementsByTagName('script'));
		$this->assertCount(1, $tooltip->getElementsByTagName('strong'));
	}

	/**
	 * strlen with some 4 byte characters which should only be 1 for length (display)
	 */
	public function test_strlen()
	{
		$this->assertEquals(45, Util::strlen($this->string));
	}

	/**
	 * test is_serialized with various valid and invalid data
	 */
	public function test_is_serialized()
	{
		$this->assertFalse(Util::is_serialized(''));
		$this->assertFalse(Util::is_serialized(null));
		$this->assertFalse(Util::is_serialized(123));
		$this->assertFalse(Util::is_serialized('just a plain string'));
		$this->assertFalse(Util::is_serialized('a:2:{invalid_serialized_data'));

		$this->assertTrue(Util::is_serialized(serialize(['key' => 'value'])));
		$this->assertTrue(Util::is_serialized(serialize('test string')));
		$this->assertTrue(Util::is_serialized(serialize(12345)));
		$this->assertTrue(Util::is_serialized(serialize(true)));
		$this->assertTrue(Util::is_serialized(serialize(false)));
		$this->assertTrue(Util::is_serialized(serialize(null)));
	}

	/**
	 * test unserialize with various inputs
	 */
	public function test_unserialize()
	{
		$this->assertSame('', Util::unserialize(''));
		$this->assertSame('', Util::unserialize(null));
		$this->assertSame('', Util::unserialize('not a serialized string'));
		$this->assertSame('', Util::unserialize('a:3:{broken:serialization'));

		$array = ['foo' => 'bar', 'nested' => [1, 2, 3]];
		$this->assertSame($array, Util::unserialize(serialize($array)));

		$this->assertSame('hello world', Util::unserialize(serialize('hello world')));
		$this->assertSame(42, Util::unserialize(serialize(42)));
		$this->assertSame(true, Util::unserialize(serialize(true)));
		$this->assertSame(false, Util::unserialize(serialize(false)));
		$this->assertNull(Util::unserialize(serialize(null)));
	}

	/**
	 * test serializeToJson with valid JSON, legacy serialized strings, empty strings, and malformed inputs
	 */
	public function test_serializeToJson()
	{
		// 1. Valid JSON array - should decode without calling save callback
		$validJsonArray = json_encode([123, 'hash123', 12345678, 1]);
		$callbackCalled = false;
		$result = serializeToJson($validJsonArray, static function ($data) use (&$callbackCalled) {
			$callbackCalled = true;
		});
		$this->assertFalse($callbackCalled);
		$this->assertSame([123, 'hash123', 12345678, 1], $result);

		// 2. Legacy serialized PHP array - should unserialize and invoke callback
		$legacyArray = [123, 'hash123', 12345678, 1];
		$legacySerialized = serialize($legacyArray);
		$callbackData = null;
		$result = serializeToJson($legacySerialized, static function ($data) use (&$callbackData) {
			$callbackData = $data;
		});
		$this->assertSame($legacyArray, $callbackData);
		$this->assertSame($legacyArray, $result);

		// 3. Empty string - should fallback to default array and pass array to callback
		$callbackData = null;
		$result = serializeToJson('', static function ($data) use (&$callbackData) {
			$callbackData = $data;
		});
		$this->assertSame([0, '', 0], $callbackData);
		$this->assertSame([0, '', 0], $result);

		// 4. Whitespace string
		$result = serializeToJson('   ');
		$this->assertSame([0, '', 0], $result);

		// 5. Malformed string / corrupted cookie data
		$callbackData = null;
		$result = serializeToJson('invalid_cookie_data_!@#', static function ($data) use (&$callbackData) {
			$callbackData = $data;
		});
		$this->assertSame([0, '', 0], $callbackData);
		$this->assertSame([0, '', 0], $result);

		// 6. Serialized scalar string
		$callbackData = null;
		$result = serializeToJson(serialize('scalar string'), static function ($data) use (&$callbackData) {
			$callbackData = $data;
		});
		$this->assertSame([0, '', 0], $callbackData);
		$this->assertSame([0, '', 0], $result);

		// 7. Serialized scalar integer
		$result = serializeToJson(serialize(42));
		$this->assertSame([0, '', 0], $result);

		// 8. JSON scalar values
		$callbackData = null;
		$result = serializeToJson('12345', static function ($data) use (&$callbackData) {
			$callbackData = $data;
		});
		$this->assertSame([0, '', 0], $callbackData);
		$this->assertSame([0, '', 0], $result);

		// 9. Null and boolean inputs
		$this->assertSame([0, '', 0], serializeToJson(null));
		$this->assertSame([0, '', 0], serializeToJson(false));

		// 10. Destructuring safely without notices or warnings
		[$id, $password, $span] = serializeToJson('');
		$this->assertSame(0, $id);
		$this->assertSame('', $password);
		$this->assertSame(0, $span);
	}

	public function testEscapesHtmlBreakoutCharactersForCssStrings(): void
	{
		$escaped = Util::escapeCssUrl('https://x/&lt;/style&gt;&lt;script&gt;a&quot;');

		$this->assertStringNotContainsString('<', $escaped);
		$this->assertStringNotContainsString('>', $escaped);
		$this->assertStringNotContainsString('"', $escaped);
	}

	public function testDecodesEntitiesInQueryStrings(): void
	{
		$this->assertSame('https://x/p.png?a=1&b=2', Util::escapeCssUrl('https://x/p.png?a=1&amp;b=2'));
	}

	public function testLeavesSafeAsciiUrlUnchanged(): void
	{
		$url = 'https://images.example.test/avatar.png?size=64&mode=crop';

		$this->assertSame($url, Util::escapeCssUrl($url));
	}

	public function testHexEscapesCssStringTerminatorsAndControls(): void
	{
		$this->assertSame(
			'\000022 \00005C \000028 \000029 \00003C \00003E \000020 \00000A ',
			Util::escapeCssUrl("\"\\()<> \n")
		);
	}
}
