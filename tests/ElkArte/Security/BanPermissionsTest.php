<?php

namespace ElkArte\Security;

use ElkArte\User;
use ElkArte\UserInfo;
use PHPUnit\Framework\TestCase;

class BanPermissionsTest extends TestCase
{
	protected $backupGlobals = true;

	public static function setUpBeforeClass(): void
	{
		if (!defined('ELK'))
		{
			define('ELK', '1');
		}

		if (!defined('BOARDDIR'))
		{
			define('BOARDDIR', realpath(__DIR__ . '/../../..'));
			define('SOURCEDIR', BOARDDIR . '/sources');
			define('SUBSDIR', SOURCEDIR . '/subs');
			define('ADMINDIR', SOURCEDIR . '/ElkArte/AdminController');
			define('CONTROLLERDIR', SOURCEDIR . '/ElkArte/Controller');
			define('LANGUAGEDIR', SOURCEDIR . '/ElkArte/Languages');
			define('CACHEDIR', BOARDDIR . '/cache');
			define('EXTDIR', SOURCEDIR . '/ext');
			define('ADDONSDIR', BOARDDIR . '/Addons');
		}

		require_once(SOURCEDIR . '/Load.php');
		require_once(SOURCEDIR . '/Subs.php');
		require_once(SOURCEDIR . '/Security.php');
	}

	protected function setUp(): void
	{
		global $modSettings, $context;

		$_SESSION = [];
		$modSettings = [
			'settings_updated' => 0,
			'warning_mute' => 0,
			'warning_moderate' => 0,
		];
		$context = [];

		User::$settings = ['is_activated' => 1];
		User::$info = new UserInfo([
			'id' => 0,
			'is_guest' => true,
			'is_admin' => false,
			'is_mod' => false,
			'permissions' => [],
			'possibly_robot' => false,
			'groups' => [-1],
			'warning' => 0,
			'name' => 'Guest',
			'email' => '',
		]);
	}

	public function testGuestBanPermissionsDoesNotRebuildModCache(): void
	{
		global $context;

		banPermissions();

		$this->assertArrayNotHasKey('mc', $_SESSION);
		$this->assertNull(User::$info->mod_cache);
		$this->assertSame(0, $context['open_mod_reports']);
	}
}
