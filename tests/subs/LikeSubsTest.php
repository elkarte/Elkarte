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

use ElkArte\Languages\Loader;
use PHPUnit\Framework\TestCase;

/**
 * TestCase class for like subs.
 *
 * WARNING. These tests work directly with the local database. Don't run
 * them if you need to keep your data untouched!
 */
class LikeSubsTest extends TestCase
{
	protected $backupGlobalsExcludeList = ['user_info'];
	public $id_topic;

	/**
	 * Prepare some test data, to use in these tests.
	 *
	 * setUp() is run automatically by the testing framework before each test method.
	 */
	protected function setUp(): void
	{
		global $txt;
		// Lets make sure a topic exists by creating one
		require_once(SUBSDIR . '/Likes.subs.php');
		require_once(SUBSDIR . '/Post.subs.php');

		// post variables
		$msgOptions = [
			'id' => 0,
			'subject' => 'A New Topic',
			'smileys_enabled' => true,
			'body' => 'Something for us to like, like bacon on a burger',
			'attachments' => [],
			'approved' => 1
		];

		$topicOptions = [
			'id' => 0,
			'board' => 1,
			'mark_as_read' => false
		];

		$posterOptions = [
			'id' => 1,
			'name' => 'test',
			'email' => 'noemail@test.tes',
			'update_post_count' => false,
			'ip' => long2ip(rand(0, 2147483647))
		];

		// Attempt to make the new topic.
		createPost($msgOptions, $topicOptions, $posterOptions);

		// Keep id of the new topic.
		$this->id_topic = $topicOptions['id'];
		// Hey now, force a reload, we still rely on globals!
		$lang = new Loader('english', $txt, database());
		$lang->load('Errors');
	}

	/**
	 * Cleanup data we no longer need at the end of the tests in this class.
	 *
	 * tearDown() is run automatically by the testing framework after each test method.
	 */
	protected function tearDown(): void
	{
		// remove temporary test data
		require_once(SUBSDIR . '/Topic.subs.php');
		removeTopics($this->id_topic); // it should remove the likes too
	}

	/**
	 * Like the topic
	 */
	public function testLikeTopic()
	{
		global $modSettings;

		$liked_message = basicMessageInfo($this->id_topic, true, true);

		// Lets like the topic
		$modSettings['likeAllowSelf'] = 1;
		likePost(1, $liked_message, '+');

		// Get the number of likes, better be one
		$likescount = messageLikeCount($this->id_topic);
		$this->assertEquals(1, $likescount);

		// Load it in, should be able to find this as well
		$likes = loadLikes($this->id_topic, false);
		$this->assertEquals(1, $likes[$this->id_topic]['count']);
	}

	/**
	 * Remove the like that was given
	 */
	public function testRemoveLikeTopic()
	{
		$liked_message = basicMessageInfo($this->id_topic, true, true);

		// Lets remove the like from the topic
		likePost(1, $liked_message, '-');

		// get the number of likes, better be none now
		$likescount = messageLikeCount($this->id_topic);
		$this->assertEquals(0, $likescount);
	}

	/**
	 * Liking the same message twice (double click / concurrent request) must
	 * add a single like and only increase the counters once
	 */
	public function testDoubleLikeTopic()
	{
		global $modSettings;

		$modSettings['likeAllowSelf'] = 1;
		$liked_message = basicMessageInfo($this->id_topic, true, true);
		$likes_given = $this->likesGiven(1);

		$changed = null;
		$this->assertTrue(likePost(1, $liked_message, '+', $changed));
		$this->assertTrue($changed);

		// Second call is a no-op, the unique key already holds the like
		$changed = null;
		$this->assertTrue(likePost(1, $liked_message, '+', $changed));
		$this->assertFalse($changed);

		$this->assertEquals(1, messageLikeCount($this->id_topic));
		$this->assertEquals($likes_given + 1, $this->likesGiven(1));
	}

	/**
	 * Unliking the same message twice must only decrease the counters once
	 */
	public function testDoubleRemoveLikeTopic()
	{
		global $modSettings;

		$modSettings['likeAllowSelf'] = 1;
		$liked_message = basicMessageInfo($this->id_topic, true, true);
		likePost(1, $liked_message, '+');
		$likes_given = $this->likesGiven(1);

		$changed = null;
		likePost(1, $liked_message, '-', $changed);
		$this->assertTrue($changed);

		// Second call is a no-op, the like is already gone
		$changed = null;
		likePost(1, $liked_message, '-', $changed);
		$this->assertFalse($changed);

		$this->assertEquals(0, messageLikeCount($this->id_topic));
		$this->assertEquals($likes_given - 1, $this->likesGiven(1));
	}

	/**
	 * Reads the likes_given counter straight from the database
	 *
	 * @param int $memberID
	 *
	 * @return int
	 */
	private function likesGiven($memberID)
	{
		$db = database();
		$request = $db->query('', '
			SELECT likes_given
			FROM {db_prefix}members
			WHERE id_member = {int:id_member}',
			[
				'id_member' => $memberID,
			]
		);
		list ($likes_given) = $request->fetch_row();
		$request->free_result();

		return (int) $likes_given;
	}
}
