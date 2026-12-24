<?php

namespace ElkArte\Cache;

require_once dirname(__DIR__, 3) . '/sources/Subs.php';

use ElkArte\Cache\CacheMethod\Apc;
use ElkArte\Cache\CacheMethod\Filebased;
use ElkArte\Cache\CacheMethod\Memcached;
use ElkArte\Cache\CacheMethod\Redis;
use PHPUnit\Framework\TestCase;

class MockMemcached extends Memcached
{
	/**
	 * Server array for count.
	 *
	 * @return string[]
	 */
	public function getNumServers()
	{
		return $this->getServers();
	}

	protected function getServers(): array
	{
		return $this->_options['servers'] ?? [];
	}
}

class MockRedisPipeline
{
	private $client;
	private $operations = [];

	public function __construct($client)
	{
		$this->client = $client;
	}

	public function setex($key, $ttl, $value)
	{
		$this->operations[] = ['setex', $key, $ttl, $value];
		return $this;
	}

	public function set($key, $value)
	{
		$this->operations[] = ['set', $key, $value];
		return $this;
	}

	public function del($key)
	{
		$this->operations[] = ['del', $key];
		return $this;
	}

	public function exec()
	{
		foreach ($this->operations as $op)
		{
			if ($op[0] === 'setex' || $op[0] === 'set')
			{
				$this->client->data[$op[1]] = $op[3] ?? $op[2];
			}
			elseif ($op[0] === 'del')
			{
				unset($this->client->data[$op[1]]);
			}
		}
		$this->operations = [];
		return true;
	}
}

class MockRedisClient
{
	public $selectedDb = null;
	public $authPassword = null;
	public $options = [];
	public $data = [];

	public function auth($password)
	{
		$this->authPassword = $password;
		return true;
	}

	public function select(int $db)
	{
		$this->selectedDb = $db;
		return true;
	}

	public function setOption($option, $value)
	{
		$this->options[$option] = $value;
		return true;
	}

	public function ping()
	{
		return true;
	}

	public function get($key)
	{
		return $this->data[$key] ?? false;
	}

	public function mget(array $keys)
	{
		$results = [];
		foreach ($keys as $k)
		{
			$results[] = $this->data[$k] ?? false;
		}
		return $results;
	}

	public function pipeline()
	{
		return new MockRedisPipeline($this);
	}
}

class TestableRedisMethod extends Redis
{
	public function __construct($options, $mockObj = null)
	{
		$this->_options = $options;
		if ($mockObj !== null)
		{
			$this->obj = $mockObj;
			$this->isConnected = true;
			$this->setOptions();
		}
	}

	public function getIsConnected(): bool
	{
		return $this->isConnected;
	}

	public function getObj()
	{
		return $this->obj;
	}
}

/**
 * TestCase class for caching classes.
 */
class CacheTest extends TestCase
{
	private $_cache_obj;
	protected $backupGlobalsExcludeList = ['user_info'];

	/**
	 * Prepare some test data, to use in these tests.
	 *
	 * setUp() is run automatically by the testing framework before each test method.
	 */
	protected function setUp(): void
	{
		if (!defined('CACHEDIR'))
		{
			$cacheDir = sys_get_temp_dir() . '/elkarte_cache';
			if (!is_dir($cacheDir))
			{
				mkdir($cacheDir, 0777, true);
			}
			define('CACHEDIR', $cacheDir);
		}
	}

	/**
	 * Testing the filebased caching
	 */
	public function testFilebasedCache()
	{
		$this->_cache_obj = new Filebased(array());
		$this->doCacheTests();
	}

	/**
	 * Testing Apc
	 */
	public function testApc()
	{
		$this->_cache_obj = new Apc(array());

		// We may not build APCu for every matrix
		if (!$this->_cache_obj->isAvailable())
		{
			$this->markTestSkipped('APCu is not loaded; skipping this test method');
		}

		$this->doCacheTests();
	}

	/**
	 * Testing Memcached
	 */
	public function testMemcached()
	{
		$this->_cache_obj = new MockMemcached(array('servers' => array('localhost', 'localhost:11212', 'localhost:11213')));
		$this->assertCount(3, $this->_cache_obj->getNumServers());
	}

	/**
	 * Testing Redis cache with invalid non-numeric cache_uid
	 */
	public function testRedisInvalidCacheUid()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => 'xyz'], $mock);

		$this->assertFalse($redis->getIsConnected());
		$this->assertNull($mock->selectedDb);
	}

	/**
	 * Testing Redis cache with valid string numeric cache_uid
	 */
	public function testRedisNumericStringCacheUid()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => '3'], $mock);

		$this->assertTrue($redis->getIsConnected());
		$this->assertSame(3, $mock->selectedDb);
	}

	/**
	 * Testing Redis cache with integer cache_uid
	 */
	public function testRedisIntCacheUid()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => 2], $mock);

		$this->assertTrue($redis->getIsConnected());
		$this->assertSame(2, $mock->selectedDb);
	}

	/**
	 * Testing Redis cache with empty cache_uid
	 */
	public function testRedisEmptyCacheUid()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => ''], $mock);

		$this->assertTrue($redis->getIsConnected());
		$this->assertNull($mock->selectedDb);
	}

	/**
	 * Testing Redis cache with zero cache_uid
	 */
	public function testRedisZeroCacheUid()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => '0'], $mock);

		$this->assertTrue($redis->getIsConnected());
		$this->assertSame(0, $mock->selectedDb);
	}

	/**
	 * Testing the filebased caching
	 */
	public function testCacheClass()
	{
		global $cache_accelerator, $cache_enable;

		$cache_accelerator = '';
		$cache_enable = 1;

		$cache = Cache::instance();
		$file_cache = new Filebased(array());
		$object = new \ReflectionClass($cache);
		$property = $object->getProperty('_cache_obj');
		$property->setAccessible(true);

		$property->setValue($cache, $file_cache);

		$cache->setLevel(1);
		$cache->enable(true);
		$this->assertSame($cache_enable, $cache->getLevel());
		$this->assertTrue($cache->isEnabled());

		$test_array = array('anindex' => 'avalue', array());

		$cache->put('test', $test_array);
		$this->assertSame($test_array, $cache->get('test'));
		$var = array();
		$found = $cache->getVar($var, 'test');
		$this->assertTrue($found);
		$this->assertSame($test_array, $var);
		$var = array();
		$found = $cache->getVar($var, 'test_undef');
		$this->assertFalse($found);
		$this->assertSame(null, $var);

		$cache->setLevel(2);
		$this->assertSame(2, $cache->getLevel());
		$this->assertFalse($cache->levelHigherThan(3));
		$this->assertFalse($cache->levelHigherThan(2));
		$this->assertTrue($cache->levelHigherThan(1));
		$this->assertTrue($cache->levelLowerThan(3));
		$this->assertFalse($cache->levelLowerThan(2));
		$this->assertFalse($cache->levelLowerThan(1));
		$cache->enable(false);
		$this->assertFalse($cache->levelHigherThan(3));
		$this->assertFalse($cache->levelHigherThan(2));
		$this->assertFalse($cache->levelHigherThan(1));
		$this->assertTrue($cache->levelLowerThan(3));
		$this->assertTrue($cache->levelLowerThan(2));
		$this->assertTrue($cache->levelLowerThan(1));
		$cache->setLevel(1);
	}

	/**
	 * Performs the testing of the caching object
	 */
	private function doCacheTests()
	{
		$test_array = serialize(array('anindex' => 'avalue'));

		$this->_cache_obj->put('test', $test_array);
		$this->assertTrue($this->_cache_obj->exists('test'));
		$this->assertSame($test_array, $this->_cache_obj->get('test'));

		$this->_cache_obj->put('test', null);
		$this->assertFalse($this->_cache_obj->exists('test'));
		$this->assertNull($this->_cache_obj->get('test'));

		$this->_cache_obj->put('test', $test_array);
		$this->assertTrue($this->_cache_obj->exists('test'));
		$this->_cache_obj->remove('test');
		$this->assertFalse($this->_cache_obj->exists('test'));
		$this->assertNull($this->_cache_obj->get('test'));

		$this->_cache_obj->put('test', $test_array);
		$this->assertTrue($this->_cache_obj->exists('test'));
		$this->_cache_obj->put('test2', $test_array);
		$this->assertTrue($this->_cache_obj->exists('test2'));

		// Test getMulti and putMulti
		$multiItems = [
			'multi_a' => serialize('val_a'),
			'multi_b' => serialize('val_b'),
		];
		$this->_cache_obj->putMulti($multiItems, 120);
		$multiResults = $this->_cache_obj->getMulti(['multi_a', 'multi_b', 'multi_c'], 120);
		$this->assertCount(2, $multiResults);
		$this->assertSame(serialize('val_a'), $multiResults['multi_a']);
		$this->assertSame(serialize('val_b'), $multiResults['multi_b']);

		$this->_cache_obj->clean();
		$this->assertFalse($this->_cache_obj->exists('test'));
		$this->assertFalse($this->_cache_obj->exists('test2'));
		$this->assertFalse($this->_cache_obj->exists('multi_a'));
		$this->assertFalse($this->_cache_obj->exists('multi_b'));
	}

	/**
	 * Testing multi-key get and put on Cache class
	 */
	public function testCacheClassMulti()
	{
		global $cache_accelerator, $cache_enable;

		$cache_accelerator = '';
		$cache_enable = 1;

		$cache = Cache::instance();
		$file_cache = new Filebased([]);
		$object = new \ReflectionClass($cache);
		$property = $object->getProperty('_cache_obj');
		$property->setAccessible(true);
		$property->setValue($cache, $file_cache);

		$cache->setLevel(1);
		$cache->enable(true);

		$items = [
			'multi_key_1' => ['id' => 1, 'name' => 'Alice'],
			'multi_key_2' => ['id' => 2, 'name' => 'Bob'],
			'multi_key_3' => ['id' => 3, 'name' => 'Charlie'],
		];

		$cache->putMulti($items, 240);

		$results = $cache->getMulti(['multi_key_1', 'multi_key_2', 'multi_key_3', 'multi_key_missing'], 240);

		$this->assertCount(3, $results);
		$this->assertSame(['id' => 1, 'name' => 'Alice'], $results['multi_key_1']);
		$this->assertSame(['id' => 2, 'name' => 'Bob'], $results['multi_key_2']);
		$this->assertSame(['id' => 3, 'name' => 'Charlie'], $results['multi_key_3']);
		$this->assertArrayNotHasKey('multi_key_missing', $results);

		// Clean up
		$cache->put('multi_key_1', null);
		$cache->put('multi_key_2', null);
		$cache->put('multi_key_3', null);
	}

	/**
	 * Testing Redis getMulti and putMulti
	 */
	public function testRedisMultiOperations()
	{
		$mock = new MockRedisClient();
		$redis = new TestableRedisMethod(['cache_uid' => '1'], $mock);

		$items = [
			'k1' => serialize('v1'),
			'k2' => serialize('v2'),
			'k3' => serialize('v3'),
		];

		$redis->putMulti($items, 120);

		$results = $redis->getMulti(['k1', 'k2', 'k3', 'k4'], 120);

		$this->assertCount(3, $results);
		$this->assertSame(serialize('v1'), $results['k1']);
		$this->assertSame(serialize('v2'), $results['k2']);
		$this->assertSame(serialize('v3'), $results['k3']);
		$this->assertArrayNotHasKey('k4', $results);
	}

	/**
	 * Testing quick_get cache retrieval, miss, hit, and expiration
	 */
	public function testQuickGetBasic()
	{
		global $cache_accelerator, $cache_enable;

		$cache_accelerator = '';
		$cache_enable = 1;

		$cache = Cache::instance();
		$file_cache = new Filebased([]);
		$object = new \ReflectionClass($cache);
		$property = $object->getProperty('_cache_obj');
		$property->setAccessible(true);
		$property->setValue($cache, $file_cache);

		$cache->setLevel(1);
		$cache->enable(true);

		$callCount = 0;
		$fetchCallback = function () use (&$callCount) {
			$callCount++;
			return [
				'data' => ['hello' => 'world', 'count' => $callCount],
				'expires' => time() + 300,
			];
		};

		// 1. Initial call: Cache miss -> calls fetch callback and caches result
		$result1 = $cache->quick_get('quick_test_key', '', $fetchCallback, []);
		$this->assertSame(1, $callCount);
		$this->assertSame(['hello' => 'world', 'count' => 1], $result1);

		// 2. Second call: Cache hit -> returns cached data without calling fetch callback
		$result2 = $cache->quick_get('quick_test_key', '', $fetchCallback, []);
		$this->assertSame(1, $callCount);
		$this->assertSame(['hello' => 'world', 'count' => 1], $result2);

		// Clean up
		$cache->put('quick_test_key', null);
	}

	/**
	 * Testing quick_get refresh_callback and post_retri_callback
	 */
	public function testQuickGetCallbacks()
	{
		global $cache_accelerator, $cache_enable;

		$cache_accelerator = '';
		$cache_enable = 1;

		$cache = Cache::instance();
		$file_cache = new Filebased([]);
		$object = new \ReflectionClass($cache);
		$property = $object->getProperty('_cache_obj');
		$property->setAccessible(true);
		$property->setValue($cache, $file_cache);

		$cache->setLevel(1);
		$cache->enable(true);

		$shouldRefresh = false;
		$fetchCount = 0;

		$fetchCallback = function () use (&$fetchCount) {
			$fetchCount++;
			return [
				'data' => ['computed' => 10 * $fetchCount],
				'expires' => time() + 3600,
				'refresh_callback' => '\\ElkArte\\Cache\\testQuickGetRefreshHelper',
				'post_retri_callback' => '\\ElkArte\\Cache\\testQuickGetPostRetriHelper',
			];
		};

		$GLOBALS['test_quick_get_should_refresh'] = false;
		$GLOBALS['test_quick_get_post_retri_added'] = '_modified';

		// Initial fetch
		$result = $cache->quick_get('callback_test_key', '', $fetchCallback, []);
		$this->assertSame(1, $fetchCount);
		$this->assertSame(10, $result['computed']);
		$this->assertSame('_modified', $result['added']);

		// Cache hit without refresh
		$result2 = $cache->quick_get('callback_test_key', '', $fetchCallback, []);
		$this->assertSame(1, $fetchCount);
		$this->assertSame(10, $result2['computed']);
		$this->assertSame('_modified', $result2['added']);

		// Trigger refresh condition
		$GLOBALS['test_quick_get_should_refresh'] = true;
		$result3 = $cache->quick_get('callback_test_key', '', $fetchCallback, []);
		$this->assertSame(2, $fetchCount);
		$this->assertSame(20, $result3['computed']);
		$this->assertSame('_modified', $result3['added']);

		// Clean up
		unset($GLOBALS['test_quick_get_should_refresh'], $GLOBALS['test_quick_get_post_retri_added']);
		$cache->put('callback_test_key', null);
	}

	/**
	 * Testing filebased cache entries containing apostrophes remain valid PHP files
	 */
	public function testFilebasedCacheWithApostrophe()
	{
		$file = new Filebased([]);
		$value = serialize([":'(", "it's a smiley"]);
		$file->put('quote_test', $value);

		$path = CACHEDIR . '/' . $file->getFileName('quote_test');
		$raw = file_get_contents($path);
		$inner = substr($raw, 7, -2);

		$this->assertStringNotContainsString("'", $inner);
		$this->assertSame($value, $file->get('quote_test'));

		$file->put('quote_test', null);
		$this->assertFileDoesNotExist($path);
	}

	/**
	 * Testing cache clean still clears the selected engine when caching is disabled
	 */
	public function testCleanWhenDisabled()
	{
		global $boardurl;

		$boardurl ??= 'http://localhost';
		$cache = new Cache(0, 'filebased', []);
		$this->assertFalse($cache->isEnabled());

		$file = new Filebased([]);
		$file->put('clean_disabled_test', 'value');
		$this->assertTrue($file->exists('clean_disabled_test'));

		$cache->clean();
		$this->assertFalse($file->exists('clean_disabled_test'));
	}
}

function testQuickGetRefreshHelper($cache_block)
{
	return !empty($GLOBALS['test_quick_get_should_refresh']);
}

function testQuickGetPostRetriHelper(&$cache_block)
{
	$cache_block['data']['added'] = $GLOBALS['test_quick_get_post_retri_added'] ?? '';
}
