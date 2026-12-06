<?php

/**
 * TestCase class for on-site board watch notifications of replies.
 *
 * WARNING. These tests work directly with the local database. Don't run
 * them if you need to keep your data untouched!
 */

namespace ElkArte\Notifications;

use ElkArte\User;
use ElkArte\UserInfo;
use PHPUnit\Framework\TestCase;

class BoardReplyNotificationsTest extends TestCase
{
	protected $backupGlobalsExcludeList = ['user_info'];
	protected static $watcher = 0;
	protected $id_topic = 0;
	protected $id_msg = 0;

	public static function setUpBeforeClass(): void
	{
		require_once(SUBSDIR . '/Members.subs.php');

		registerMember([
			'interface' => 'admin',
			'username' => 'Board Watcher',
			'email' => 'boardwatcher@email1.tld',
			'password' => 'password',
			'password_check' => 'password',
			'check_reserved_name' => false,
			'check_password_strength' => false,
			'check_email_ban' => false,
			'send_welcome_email' => false,
			'require' => 'nothing',
			'memberGroup' => 1,
			'ip' => long2ip(rand(0, 2147483647)),
			'ip2' => long2ip(rand(0, 2147483647)),
			'auth_method' => 'password',
		]);

		$db = database();
		$request = $db->query('', '
			SELECT id_member
			FROM {db_prefix}members
			WHERE member_name = {string:name}',
			['name' => 'Board Watcher']
		);
		[self::$watcher] = $request->fetch_row();
		$request->free_result();
	}

	protected function setUp(): void
	{
		User::$info = new UserInfo([
			'id' => 1,
			'ip' => long2ip(rand(0, 2147483647)),
			'language' => 'english',
			'is_admin' => true,
			'is_guest' => false,
			'username' => 'testing',
			'name' => 'itsme',
		]);

		require_once(SUBSDIR . '/Post.subs.php');

		$msgOptions = ['id' => 0, 'subject' => 'Board Reply Topic', 'smileys_enabled' => true, 'body' => 'A reply to watch for', 'attachments' => [], 'approved' => 1];
		$topicOptions = ['id' => 0, 'board' => 1, 'mark_as_read' => false];
		$posterOptions = ['id' => 1, 'name' => 'test-user', 'email' => 'noemail@test.tes', 'update_post_count' => false, 'ip' => long2ip(rand(0, 2147483647))];
		createPost($msgOptions, $topicOptions, $posterOptions);

		$this->id_msg = $msgOptions['id'];
		$this->id_topic = $topicOptions['id'];

		$db = database();
		$db->query('', '
			UPDATE {db_prefix}members
			SET notify_regularity = 4, notify_types = 1
			WHERE id_member = {int:id}',
			['id' => self::$watcher]
		);
		$db->query('', 'DELETE FROM {db_prefix}log_notify WHERE id_member = {int:id}', ['id' => self::$watcher]);
		$db->query('', 'DELETE FROM {db_prefix}log_topics WHERE id_member = {int:id} AND id_topic = {int:topic}', ['id' => self::$watcher, 'topic' => $this->id_topic]);
		$db->insert('ignore', '{db_prefix}log_notify', ['id_member' => 'int', 'id_board' => 'int', 'sent' => 'int'], [self::$watcher, 1, 0], ['id_member', 'id_board']);

		$this->resetQueue();
	}

	protected function tearDown(): void
	{
		$db = database();
		$db->query('', 'DELETE FROM {db_prefix}log_notify WHERE id_member = {int:id}', ['id' => self::$watcher]);
		$db->query('', 'DELETE FROM {db_prefix}log_topics WHERE id_member = {int:id}', ['id' => self::$watcher]);
		$this->resetQueue();
		User::$info = null;
	}

	private function resetQueue(): void
	{
		$prop = new \ReflectionProperty(Notifications::class, '_to_send');
		$prop->setAccessible(true);
		$prop->setValue(Notifications::instance(), []);
	}

	private function queuedCount(): int
	{
		$prop = new \ReflectionProperty(Notifications::class, '_to_send');
		$prop->setAccessible(true);

		return count($prop->getValue(Notifications::instance()));
	}

	private function topicData(): array
	{
		require_once(SUBSDIR . '/Notification.subs.php');

		return getTopicInfos([$this->id_topic], 'reply', $this->id_msg);
	}

	private function notifyBoard(int $poster = 1): void
	{
		[$boards, $topicData] = $this->topicData();
		(new PostNotifications())->sendSiteBoardReplyNotifications($poster, $topicData, $boards, 'reply', []);
	}

	public function testBoardWatcherGetsOneReplyNotification(): void
	{
		$this->notifyBoard();
		$this->assertSame(1, $this->queuedCount());
	}

	public function testPosterIsNotNotified(): void
	{
		$this->notifyBoard(self::$watcher);
		$this->assertSame(0, $this->queuedCount());
	}

	public function testSecondReplyWithoutReadingIsSkipped(): void
	{
		$this->notifyBoard();
		$this->resetQueue();
		$this->notifyBoard();
		$this->assertSame(0, $this->queuedCount());
	}

	public function testNotifiedAgainAfterBoardRead(): void
	{
		$this->notifyBoard();
		$this->resetQueue();

		$db = database();
		$db->query('', 'UPDATE {db_prefix}log_notify SET sent = 0 WHERE id_member = {int:id}', ['id' => self::$watcher]);

		$this->notifyBoard();
		$this->assertSame(1, $this->queuedCount());
	}

	public function testUnwatchedTopicIsSkipped(): void
	{
		$db = database();
		$db->insert('replace', '{db_prefix}log_topics', ['id_member' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'unwatched' => 'int'], [self::$watcher, $this->id_topic, 0, 1], ['id_member', 'id_topic']);

		$this->notifyBoard();
		$this->assertSame(0, $this->queuedCount());
	}

	public function testTopicWatcherIsNotNotifiedTwice(): void
	{
		$db = database();
		$db->insert('ignore', '{db_prefix}log_notify', ['id_member' => 'int', 'id_topic' => 'int', 'sent' => 'int'], [self::$watcher, $this->id_topic, 0], ['id_member', 'id_topic']);

		[$boards, $topicData] = $this->topicData();
		$notifications = new PostNotifications();
		$notifications->sendSiteNotifications(1, $topicData, 'reply', []);
		$notifications->sendSiteBoardReplyNotifications(1, $topicData, $boards, 'reply', []);

		$this->assertSame(1, $this->queuedCount());
	}
}
