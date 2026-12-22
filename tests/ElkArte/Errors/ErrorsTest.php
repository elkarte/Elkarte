<?php

/**
 * TestCase class for the error logger.
 *
 * Logging an error must never fail, whatever the arguments on the stack are:
 * resources (a SMTP socket), invalid UTF-8, recursive arrays or objects that
 * cannot be json encoded are all possible.
 */

namespace ElkArte\Errors;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use stdClass;

class ErrorsTest extends TestCase
{
	/** @var Errors */
	private $errors;

	protected function setUp(): void
	{
		// No database is needed by getBacktrace(), so skip the constructor
		$this->errors = (new ReflectionClass(Errors::class))->newInstanceWithoutConstructor();
	}

	protected function tearDown(): void
	{
		unset($GLOBALS['db_show_debug']);
	}

	public function testBacktraceHasNoArgumentsWhenDebugIsOff()
	{
		$GLOBALS['db_show_debug'] = false;

		$handle = fopen('php://memory', 'r');
		$backtrace = $this->twoLevelsDeep($this->errors, $handle);
		fclose($handle);

		$this->assertIsArray(json_decode($backtrace, true));

		$frames = json_decode($backtrace, true);
		$frame = array_values(array_filter($frames, static fn($frame) => ($frame['function'] ?? '') === 'twoLevelsDeep'))[0];
		$this->assertArrayNotHasKey('args', $frame);
	}

	public function testBacktraceWithResourceArgument()
	{
		$GLOBALS['db_show_debug'] = true;

		$handle = fopen('php://memory', 'r');
		$backtrace = $this->twoLevelsDeep($this->errors, $handle);
		fclose($handle);

		$this->assertIsArray(json_decode($backtrace, true));
		$this->assertStringContainsString('[resource stream]', $backtrace);
	}

	public function testBacktraceWithInvalidUtf8Argument()
	{
		$GLOBALS['db_show_debug'] = true;

		$backtrace = $this->twoLevelsDeep($this->errors, ["\xC3\x28" => "\xC3"]);

		$this->assertIsArray(json_decode($backtrace, true));
		$this->assertStringContainsString('\ufffd', $backtrace);
	}

	public function testBacktraceWithObjectArgument()
	{
		$GLOBALS['db_show_debug'] = true;

		$backtrace = $this->twoLevelsDeep($this->errors, new stdClass());

		$this->assertIsArray(json_decode($backtrace, true));
		$this->assertStringContainsString(stdClass::class, $backtrace);
	}

	public function testBacktraceWithRecursiveArrayArgument()
	{
		$GLOBALS['db_show_debug'] = true;

		$recursive = [];
		$recursive['self'] = &$recursive;

		$backtrace = $this->twoLevelsDeep($this->errors, $recursive);

		$this->assertIsArray(json_decode($backtrace, true));
	}

	public function testBacktraceUsesSuppliedTrace()
	{
		$GLOBALS['db_show_debug'] = false;

		$trace = [
			['file' => '/var/www/caller.php', 'line' => 42, 'function' => 'caller', 'class' => 'SomeClass', 'type' => '->'],
		];
		$frames = json_decode($this->errors->getBacktrace($trace), true);

		$this->assertCount(1, $frames);
		$this->assertSame('caller', $frames[0]['function']);
		$this->assertSame('/var/www/caller.php', $frames[0]['file']);
		$this->assertSame(42, $frames[0]['line']);
	}

	public function testBacktraceStripsHandlerFramesFromSuppliedTrace()
	{
		$GLOBALS['db_show_debug'] = false;

		$trace = [
			['file' => __FILE__, 'line' => 1, 'function' => 'error_handler', 'class' => ErrorHandler::class, 'type' => '->'],
			['file' => __FILE__, 'line' => 2, 'function' => '{closure}', 'class' => ErrorHandler::class, 'type' => '->'],
			['file' => '/var/www/caller.php', 'line' => 10, 'function' => 'inner'],
			['file' => '/var/www/index.php', 'line' => 5, 'function' => 'caller'],
		];
		$frames = json_decode($this->errors->getBacktrace($trace), true);

		$this->assertCount(2, $frames);
		$this->assertSame('inner', $frames[0]['function']);
		$this->assertSame('caller', $frames[1]['function']);
	}

	/**
	 * getBacktrace() drops the two innermost frames (itself and log_error()),
	 * so go a couple of levels deep to leave something to encode.
	 */
	private function twoLevelsDeep($errors, $argument): string
	{
		return $this->callGetBacktrace($errors, $argument);
	}

	private function callGetBacktrace($errors, $argument): string
	{
		return $errors->getBacktrace();
	}
}
