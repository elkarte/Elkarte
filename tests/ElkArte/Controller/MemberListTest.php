<?php

/**
 * TestCase class for the MemberList Controller
 *
 * WARNING. These tests work directly with the local database. Don't run
 * them local if you need to keep your data untouched!
 */

namespace ElkArte\Controller;

use ElkArte;
use ElkArte\EventManager;
use ElkArte\Helper\HttpReq;
use ElkArte\User;
use tests\ElkArteCommonSetupTest;

class MemberListTest extends ElkArteCommonSetupTest
{
	protected $backupGlobalsExcludeList = ['user_info'];

	/**
	 * Initialize or add whatever necessary for these tests
	 */
	protected function setUp(): void
	{
		// Load in the common items so the system thinks we have an active login
		parent::setUp();
		parent::setSession();

		new ElkArte\Themes\ThemeLoader();
	}

	/**
	 * Show the memberlist
	 */
	public function testActionIndexMembers()
	{
		global $context;

		// Get the controller, call index
		$controller = new Memberlist(new EventManager());
		$controller->setUser(User::$info);
		$controller->pre_dispatch();

		// With no options this will call the mlall action as well
		$controller->action_index();

		$this->assertCount(8, $context['columns'], count($context['columns']));
		$this->assertEquals(1, $context['num_members'], $context['num_members']);
		$this->assertEquals('t', $context['members'][1]['sort_letter'], $context['members'][1]['sort_letter']);
	}

	public function testActionMlSearch()
	{
		global $context;

		// Get the controller, call index
		$controller = new Memberlist(new EventManager());
		$controller->setUser(User::$info);
		$controller->pre_dispatch();

		$req = HttpReq::instance();
		$req->query->search = 'admin';
		$req->query->fields = 'name, email';

		// Lets do some searching
		$req->query->sa = 'search';
		$controller->action_index();
		$this->assertStringContainsString('test_admin', $context['members'][1]['real_name'], $context['members'][1]['real_name']);
		$req->query->sa = null;
	}

	public function testNonAlphabeticMembersAreGroupedAfterLetters(): void
	{
		global $context, $modSettings;

		$db = database();
		$db->transaction('begin');
		$old_max_members = $modSettings['defaultMaxMembers'];
		$modSettings['defaultMaxMembers'] = 100000;
		$tag = bin2hex(random_bytes(6));
		$names = [
			'Alpha' . $tag,
			'alpha' . $tag,
			'Zulu' . $tag,
			'1' . $tag,
			'%' . $tag,
			'"' . $tag,
			'É' . $tag,
		];

		try
		{
			foreach ($names as $index => $name)
			{
				$db->insert('insert', '{db_prefix}members', [
					'member_name' => 'string',
					'real_name' => 'string',
					'email_address' => 'string',
					'is_activated' => 'int',
					'posts' => 'int',
				], [
					'mltest' . $tag . $index,
					$name,
					'mltest' . $tag . $index . '@example.invalid',
					1,
					[100, 90, 80, 1, 2, 3, 4][$index],
				], []);
			}

			$req = HttpReq::instance();
			$req->query->start = null;
			$req->query->sort = null;
			$req->query->desc = null;
			$this->showMemberList();

			$this->assertStringContainsString('start=other#letter_other">⌗</a>', $context['letter_links']);
			$member_names = array_map(static fn($member) => $member['name'], array_values($context['members']));
			$zulu_position = array_search($names[2], $member_names, true);
			foreach (array_slice($names, 3) as $non_alphabetic_name)
			{
				$this->assertGreaterThan($zulu_position, array_search($non_alphabetic_name, $member_names, true));
			}

			$hash_headings = array_filter($context['members'], static fn($member) => ($member['sort_letter'] ?? '') === '#');
			$this->assertCount(1, $hash_headings);
			ob_start();
			template_memberlist();
			$html = ob_get_clean();
			$this->assertStringContainsString('<li class="letter_row" id="letter_other">
				<h3>⌗</h3>', $html);

			$request = $db->query('', '
				SELECT real_name
				FROM {db_prefix}members
				WHERE is_activated = {int:active}',
				['active' => 1]
			);
			$alphabetic_members = 0;
			while ($row = $request->fetch_row())
			{
				if (preg_match('~^[A-Za-z]~', $row[0]) === 1)
				{
					$alphabetic_members++;
				}
			}
			$request->free_result();

			$modSettings['defaultMaxMembers'] = $alphabetic_members;
			$req->query->start = 'other';
			$this->showMemberList();
			$this->assertSame($alphabetic_members + 1, $context['start']);
			$this->assertNotEmpty(array_filter($context['members'], static fn($member) => ($member['sort_letter'] ?? '') === '#'));

			$modSettings['defaultMaxMembers'] = $alphabetic_members + 1;
			$this->showMemberList();
			$this->assertSame($alphabetic_members + 1, $context['start']);
			$this->assertNotEmpty(array_filter($context['members'], static fn($member) => ($member['sort_letter'] ?? '') === '#'));

			$modSettings['defaultMaxMembers'] = 100000;
			$req->query->start = '0';
			$req->query->sort = 'real_name';
			$req->query->desc = '1';
			$this->showMemberList();
			$member_names = array_map(static fn($member) => $member['name'], array_values($context['members']));
			$this->assertLessThan(array_search($names[3], $member_names, true), array_search($names[2], $member_names, true));

			$req->query->sort = 'posts';
			$req->query->desc = null;
			$this->showMemberList();
			$member_names = array_map(static fn($member) => $member['name'], array_values($context['members']));
			$this->assertLessThan(array_search($names[2], $member_names, true), array_search($names[3], $member_names, true));
		}
		finally
		{
			$modSettings['defaultMaxMembers'] = $old_max_members;
			$db->transaction('rollback');
		}
	}

	private function showMemberList(): void
	{
		$controller = new Memberlist(new EventManager());
		$controller->setUser(User::$info);
		$controller->pre_dispatch();
		$controller->action_index();
	}
}
