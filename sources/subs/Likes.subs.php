<?php

/**
 * This file contains the database work for likes.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

use BBC\ParserWrapper;
use ElkArte\Cache\Cache;
use ElkArte\Helper\Util;
use ElkArte\MembersList;
use ElkArte\User;

/**
 * Updates the like value for a post/member combo if there are no problems with
 * the request, such as being a narcissist
 *
 * @param int $id_liker - user_id of the liker/disliker
 * @param mixed $liked_message - message array that is being worked on
 * @param string $direction - + for like - for unlike a previous liked one
 * @param bool $changed Set to true when the like was really added or removed,
 *                      false when another request already did it or nothing had to change
 *
 * @return bool|string
 * @package Likes
 *
 */
function likePost($id_liker, $liked_message, $direction, &$changed = null)
{
	global $txt, $modSettings;

	$changed = false;

	// If we have a message, then we have passed all checks ...
	if (!empty($liked_message))
	{
		// You can't like your own stuff, no matter how brilliant you think you are
		if ($liked_message['id_member'] == $id_liker && empty($modSettings['likeAllowSelf']))
		{
			return $txt['cant_like_yourself'];
		}

		$changed = updateLike($id_liker, $liked_message, $direction);

		return true;
	}
	
	return false;
}

/**
 * Loads the likes for a group of messages
 * Returns an array of message_id to members who liked that post
 * If prepare is true, will also prep the array for template use
 *
 * @param int[]|int $messages
 * @param bool $prepare
 *
 * @return array|int[]
 * @package Likes
 *
 */
function loadLikes($messages, $prepare = true)
{
	$db = database();
	$likes = [];

	if (empty($messages))
	{
		return $likes;
	}

	if (!is_array($messages))
	{
		$messages = [(int) $messages];
	}

	// Load up them likes from the db
	$db->fetchQuery('
		SELECT
			l.id_member, l.id_msg,
			m.real_name
		FROM {db_prefix}message_likes AS l
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = l.id_member)
		WHERE id_msg IN ({array_int:id_messages})',
		[
			'id_messages' => $messages,
		]
	)->fetch_callback(
		function ($row) use (&$likes) {
			$likes[$row['id_msg']]['member'][$row['id_member']] = $row['real_name'];
		}
	);

	// Total likes for this group
	foreach ($likes as $msg_id => $like)
	{
		$likes[$msg_id]['count'] = count($like['member']);
	}

	if ($prepare)
	{
		$likes = prepareLikes($likes);
	}

	return $likes;
}

/**
 * Prepares the like array for use in the template
 *
 * What it does:
 *
 * - Replaces the current member id with 'You' if they like a post and makes it first
 * - Truncates the like list at a given number and adds in +x others
 *
 * @param array $likes array of like ids to process
 *
 * @return int[]
 * @package Likes
 */
function prepareLikes($likes)
{
	global $modSettings, $txt;

	$member_id = permissionMemberId();

	// Prepare this like page context for the user
	foreach ($likes as $msg_id => $like)
	{
		// Did they like this message?
		$you_liked = isset($like['member'][$member_id]);
		if ($you_liked)
		{
			unset($likes[$msg_id]['member'][$member_id]);
		}

		// Any limits on how many to display
		$limit = $modSettings['likeDisplayLimit'] ?? 0;

		// If there are a lot of likes for this message, we cull the herd
		if ($limit > 0 && $like['count'] > $limit)
		{
			// Mix up the line, so we don't show the same ones every time
			shuffle($likes[$msg_id]['member']);
			$likes[$msg_id]['member'] = array_slice($likes[$msg_id]['member'], 0, $you_liked ? $limit - 1 : $limit);

			// Trick, member id's below $limit will cause a wrong +x other due to the slice above
			if ($member_id <= $limit)
			{
				$like['count'] += 1;
			}

			// How many others liked this?
			$likes[$msg_id]['member'][] = sprintf('%+d %s', ($like['count'] - $limit), $txt['liked_more']);
		}

		// Top billing just for you, the big lights, the grand stage, plus we need that key returned
		if ($you_liked)
		{
			$likes[$msg_id]['member'] = [$member_id => $txt['liked_you']] + $likes[$msg_id]['member'];
		}
	}

	return $likes;
}

/**
 * Clear the likes log of older actions ... used to prevent a like love fest
 *
 * @param int $likeWaitTime
 * @package Likes
 */
function clearLikes($likeWaitTime)
{
	$db = database();

	// Delete all older items from the log
	$db->query('', '
		DELETE FROM {db_prefix}log_likes
		WHERE {int:current_time} - log_time > {int:wait_time}',
		[
			'wait_time' => $likeWaitTime * 60,
			'current_time' => time(),
		]
	);
}

/**
 * Checks if the member has exceeded the number of like actions they are
 * allowed in a given time period.
 *
 * - The log is maintained to the time period by the clearLikes function, so
 * the count is always current.
 * - Returns true if they can like again, or false if they have to wait a bit
 *
 * @param int $id_liker
 *
 * @return bool
 * @package Likes
 *
 */
function lastLikeOn($id_liker)
{
	global $modSettings;

	if (empty($modSettings['likeWaitCount']))
	{
		return true;
	}

	// Find out if, and how many, this user has done recently...
	$db = database();
	$request = $db->query('', '
		SELECT 
			action
		FROM {db_prefix}log_likes
		WHERE id_member = {int:current_member}',
		[
			'current_member' => $id_liker,
		]
	);
	$actions = $request->num_rows();
	$request->free_result();

	return $actions < $modSettings['likeWaitCount'];
}

/**
 * Perform a like action, either + or -
 *
 * @param int $id_liker
 * @param int[] $liked_message
 * @param string $direction - options: - or +
 *
 * @return bool true when the like was actually added or removed
 * @package Likes
 */
function updateLike($id_liker, $liked_message, $direction)
{
	$db = database();
	$changed = false;

	// Adding a like
	if ($direction === '+')
	{
		// The unique key (id_msg, id_member) decides if the like is really added,
		// so two requests arriving at the same time can not both add it
		$result = $db->insert('ignore',
			'{db_prefix}message_likes',
			['id_member' => 'int', 'id_msg' => 'int', 'id_poster' => 'int', 'like_timestamp' => 'int',],
			[$id_liker, $liked_message['id_msg'], $liked_message['id_member'], time()],
			['id_msg', 'id_member']
		);

		// Already liked, another request won the race, so there is nothing left to do
		if ($result->affected_rows() === 0)
		{
			return false;
		}

		// Liking any message in a topic increases the topic's like count
		increaseTopicLikes($liked_message['id_topic'], $direction);

		// And update the stats
		require_once(SUBSDIR . '/Members.subs.php');
		updateMemberData($id_liker, ['likes_given' => '+']);
		updateMemberData($liked_message['id_member'], ['likes_received' => '+']);

		$changed = true;
	}
	// Or you are just being fickle?
	elseif ($direction === '-')
	{
		$result = $db->query('', '
			DELETE FROM {db_prefix}message_likes
			WHERE id_member = {int:id_member}
				AND id_msg = {int:id_msg}',
			[
				'id_member' => $id_liker,
				'id_msg' => $liked_message['id_msg'],
			]
		);

		// Nothing was removed, another request already removed the like, so the
		// counts were decreased by it and must not be touched again
		if ($result->affected_rows() === 0)
		{
			return false;
		}

		// Unliking any message in a topic decreases the topic's like count
		increaseTopicLikes($liked_message['id_topic'], $direction);

		// And update the stats
		require_once(SUBSDIR . '/Members.subs.php');
		updateMemberData($id_liker, ['likes_given' => '-']);
		updateMemberData($liked_message['id_member'], ['likes_received' => '-']);

		$changed = true;
	}

	// Put it in the log so we can prevent flooding the system with likes
	$db->replace(
		'{db_prefix}log_likes',
		['action' => 'string', 'id_target' => 'int', 'id_member' => 'int', 'log_time' => 'int'],
		[$direction, $liked_message['id_msg'], $id_liker, time()],
		['id_target', 'id_member']
	);

	return $changed;
}

/**
 * Increase the number of likes for this topic.
 *
 * @param int $id_topic - the topic
 * @param string $direction +/- liking or unliking
 * @package Likes
 */
function increaseTopicLikes($id_topic, $direction)
{
	$db = database();

	$db->query('', '
		UPDATE {db_prefix}topics
		SET 
			num_likes = ' . ($direction === '+' ? 'num_likes + 1' : 'CASE WHEN num_likes > 0 THEN num_likes - 1 ELSE 0 END') . '
		WHERE id_topic = {int:current_topic}',
		[
			'current_topic' => $id_topic,
		]
	);
}

/**
 * Return how many likes a user has given or the count of their posts that
 * have received a like (not the total likes received)
 *
 * @param int $memberID
 * @param bool $given
 *
 * @return int
 * @package Likes
 *
 */
function likesCount($memberID, $given = true)
{
	$db = database();

	// Give is a given, received takes a query so it's only the unique messages
	if ($given)
	{
		$likes = MembersList::get($memberID)->likes_given;
	}
	else
	{
		$request = $db->query('', '
			SELECT 
				COUNT(*)
			FROM {db_prefix}message_likes
			WHERE id_poster = {int:id_member}',
			[
				'id_member' => $memberID,
			]
		);
		$likes = $request->num_rows();
		$request->free_result();
	}

	return $likes;
}

/**
 * Return an array of details based on posts a user has liked
 *
 * Used for action=profile;area=showlikes;sa=given
 *
 * @param int $start The item to start with (for pagination purposes)
 * @param int $items_per_page The number of items to show per page
 * @param string $sort A string indicating how to sort the results
 * @param int $memberID
 *
 * @return array
 * @package Likes
 *
 */
function likesPostsGiven($start, $items_per_page, $sort, $memberID)
{
	global $scripturl, $context, $modSettings;

	$db = database();

	// Load up what the user likes from the db
	return $db->fetchQuery('
		SELECT
			l.id_member, l.id_msg,
			m.subject, m.poster_name, m.id_board, m.id_topic,
			b.name
		FROM {db_prefix}message_likes AS l
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = l.id_msg)
			LEFT JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE l.id_member = {int:id_member}' . (!empty($modSettings['recycle_enable']) ? ('
			AND b.id_board != ' . $modSettings['recycle_board']) : '') . '
		ORDER BY {raw:sort}
		LIMIT {int:per_page} OFFSET {int:start}',
		[
			'id_member' => $memberID,
			'sort' => $sort,
			'start' => $start,
			'per_page' => $items_per_page,
		]
	)->fetch_callback(
		function ($row) use ($scripturl, $context) {
			return [
				'subject' => '<a href="' . $scripturl . '?topic=' . $row['id_topic'] . '.msg' . $row['id_msg'] . '#msg' . $row['id_msg'] . '">' . $row['subject'] . '</a>',
				'poster_name' => $row['poster_name'],
				'name' => $row['name'],
				'delete' => $scripturl . '?action=likes;sa=unlikepost;profile;msg=' . $row['id_msg'] . ';' . $context['session_var'] . '=' . $context['session_id'],
			];
		}
	);
}

/**
 * Returns an array of details based on posts that others have liked of this user
 * Creates links to show the users who liked a post
 *
 * Used by action=profile;area=showlikes;sa=received
 *
 * @param int $start The item to start with (for pagination purposes)
 * @param int $items_per_page The number of items to show per page
 * @param string $sort A string indicating how to sort the results
 * @param int $memberID
 *
 * @return array
 * @package Likes
 *
 */
function likesPostsReceived($start, $items_per_page, $sort, $memberID)
{
	global $scripturl, $modSettings;

	$db = database();

	// Load up what the user likes from the db
	return $db->fetchQuery('
		SELECT
			m.subject, m.id_topic,
			b.name, m.id_msg, COUNT(l.id_msg) AS likes
		FROM {db_prefix}message_likes AS l
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = l.id_msg)
			LEFT JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE l.id_poster = {int:id_member}' . (!empty($modSettings['recycle_enable']) ? ('
			AND b.id_board != ' . $modSettings['recycle_board']) : '') . '
		GROUP BY m.subject, m.id_topic, b.name, m.id_msg
		ORDER BY {raw:sort}
		LIMIT {int:per_page} OFFSET {int:start}',
		[
			'id_member' => $memberID,
			'sort' => $sort,
			'start' => $start,
			'per_page' => $items_per_page,
		]
	)->fetch_callback(
		function ($row) use ($scripturl) {
			return [
				'subject' => '<a href="' . $scripturl . '?topic=' . $row['id_topic'] . '.msg' . $row['id_msg'] . '#msg' . $row['id_msg'] . '">' . $row['subject'] . '</a>',
				'name' => $row['name'],
				'who' => $scripturl . '?action=likes;sa=showWhoLiked;msg=' . $row['id_msg'],
				'likes' => $row['likes']
			];
		}
	);
}

/**
 * Function to load all likers of a message
 *
 * @param int $start The item to start with (for pagination purposes)
 * @param int $items_per_page The number of items to show per page
 * @param string $sort A string indicating how to sort the results
 * @param int|array $messageID
 * @param bool $simple
 *
 * @return array
 * @package Likes
 *
 */
function postLikers($start, $items_per_page, $sort, $messageID, $simple = true)
{
	global $scripturl;

	$db = database();
	$likes = [];

	if (empty($messageID))
	{
		return $likes;
	}

	$is_array = is_array($messageID);
	$messages = (array) $messageID;

	// Load up the likes for this message (or messages)
	$db->fetchQuery('
		SELECT
			l.id_member, l.id_msg,
			m.real_name' . ($simple ? '' : ',
			COALESCE(a.id_attach, 0) AS id_attach,
			a.filename, a.attachment_type, m.avatar, m.email_address') . '
		FROM {db_prefix}message_likes AS l
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = l.id_member)' . ($simple ? '' : '
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member)') . '
		WHERE l.id_msg IN ({array_int:id_messages})
		ORDER BY {raw:sort}' . ($is_array ? '' : '
		LIMIT {int:per_page} OFFSET {int:start}'),
		[
			'id_messages' => $messages,
			'sort' => $sort,
			'start' => $start,
			'per_page' => $items_per_page,
		]
	)->fetch_callback(
		function ($row) use ($scripturl, $simple, &$likes, $is_array, $items_per_page) {
			$like = [
				'real_name' => $row['real_name'],
				'id_member' => $row['id_member'],
				'link' => '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '">' . $row['real_name'] . '</a>',
			];
			if (!$simple)
			{
				$avatar = determineAvatar($row);
				$like['href'] = !empty($row['id_member']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '';
				$like['avatar'] = $avatar['href'];
			}

			if ($is_array)
			{
				if (!isset($likes[$row['id_msg']]) || count($likes[$row['id_msg']]) < $items_per_page)
				{
					$likes[$row['id_msg']][] = $like;
				}
			}
			else
			{
				$likes[] = $like;
			}
		}
	);

	return $likes;
}

/**
 * Function to get the number of likes for a message
 *
 * @param int $message
 *
 * @return int
 * @package Likes
 *
 */
function messageLikeCount($message)
{
	$db = database();
	$total = 0;

	if (empty($message))
	{
		return $total;
	}

	// Count up the likes for this message
	$request = $db->query('', '
		SELECT COUNT(*)
		FROM {db_prefix}message_likes
		WHERE id_msg = {int:id_message}',
		[
			'id_message' => $message,
		]
	);
	list ($total) = $request->fetch_row();
	$request->free_result();

	return (int) $total;
}

/**
 * Function to get most liked messages
 *
 * @param int $limit the number of top-liked messages to fetch
 * @param bool $with_avatar whether to process avatar information
 * @param bool $summary return only the fields needed by the board index
 *
 * @return array
 * @package Likes
 */
function dbMostLikedMessage($limit = 10, $with_avatar = true, $summary = false)
{
	global $txt;

	$db = database();

	// The board index only needs a handful of fields, so skip all of the
	// avatar, BBC, preview and like processing done for the full stats page.
	if ($summary)
	{
		$items = [];
		$db->fetchQuery('
			SELECT
				lp.id_msg, lp.like_count,
				m.id_topic, m.subject
			FROM (
				SELECT
					COUNT(lp.id_msg) AS like_count, lp.id_msg
				FROM {db_prefix}message_likes AS lp
				GROUP BY lp.id_msg
				ORDER BY like_count DESC
				LIMIT {int:limit}
			) AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
			WHERE {query_wanna_see_board}
			ORDER BY lp.like_count DESC
			LIMIT {int:limit}',
			['limit' => $limit]
		)->fetch_callback(
			function ($row) use (&$items) {
				$subject = censor($row['subject']);
				$items[] = [
					'id_msg' => (int) $row['id_msg'],
					'id_topic' => (int) $row['id_topic'],
					'subject' => $subject,
					'like_count' => (int) $row['like_count'],
					'href' => getUrl('topic', [
						'topic' => $row['id_topic'],
						'subject' => $subject,
						'start' => 'msg' . $row['id_msg'],
					]) . '#msg' . $row['id_msg'],
				];
			}
		);

		return $items;
	}

	// Full Most liked Message stats for the likes stats page
	$mostLikedMessages = [];
	$bbc_parser = ParserWrapper::instance();
	$db->fetchQuery('
		SELECT
			COALESCE(mem.real_name, m.poster_name) AS member_received_name,
			lp.id_msg, lp.like_count AS like_count,
			m.id_topic, m.id_board, m.id_member, m.subject, m.body, m.poster_time, m.smileys_enabled,
			mem.posts' . ($with_avatar ? ',
			COALESCE(a.id_attach, 0) AS id_attach, a.filename, a.attachment_type,
			mem.avatar, mem.email_address' : '') . '
		FROM (
				SELECT
					COUNT(lp.id_msg) AS like_count, lp.id_msg
				FROM {db_prefix}message_likes AS lp
				GROUP BY lp.id_msg
				ORDER BY like_count DESC
				LIMIT {int:limit}
			) AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)' . ($with_avatar ? '
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member)' : '') . '
		WHERE {query_wanna_see_board}
		ORDER BY like_count DESC
		LIMIT {int:limit}',
		[
			'limit' => $limit,
		]
	)->fetch_callback(
		function ($row) use (&$mostLikedMessages, $bbc_parser, $with_avatar) {
			global $scripturl;

			// Censor it!
			$row['subject'] = censor($row['subject']);
			$row['body'] = censor($row['body']);
			$row['body'] = $bbc_parser->parseMessage($row['body'], $row['smileys_enabled']);

			// Something short and sweet
			$msgString = Util::shorten_html($row['body'], 255);
			$preview = Util::htmlspecialchars(strtr($msgString, ['<br />' => "\n", '&nbsp;' => ' ']));

			// Love those avatars
			$avatar = $with_avatar ? determineAvatar($row) : [];

			// Build it out
			$mostLikedMessages[] = [
				'id_msg' => $row['id_msg'],
				'id_topic' => $row['id_topic'],
				'id_board' => $row['id_board'],
				'like_count' => $row['like_count'],
				'subject' => $row['subject'],
				'preview' => $preview,
				'body' => $msgString,
				'time' => standardTime($row['poster_time']),
				'html_time' => htmlTime($row['poster_time']),
				'timestamp' => forum_time(true, $row['poster_time']),
				'member_received' => [
					'id_member' => $row['id_member'],
					'name' => $row['member_received_name'],
					'total_posts' => $row['posts'],
					'href' => !empty($row['id_member']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
					'avatar' => $avatar['href'] ?? '',
				],
				'member_liked_data' => [],
			];
		}
	);

	// No likes in the system?
	if (empty($mostLikedMessages))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	// Batch load likers for all retrieved messages in a single query
	$msg_ids = array_column($mostLikedMessages, 'id_msg');
	$batchLikers = postLikers(0, 50, 'l.id_member DESC', $msg_ids, !$with_avatar);

	foreach ($mostLikedMessages as $key => $msg)
	{
		$mostLikedMessages[$key]['member_liked_data'] = $batchLikers[$msg['id_msg']] ?? [];
	}

	return $mostLikedMessages;
}

/**
 * Function to get most liked messages in a topic (or multiple topics)
 *
 * What it does:
 *
 * - For supplied topic(s) gets the default 5 posts that have been liked
 * - Returns the messages in descending order of likes
 *
 * @param int|int[] $topic the topic_id or array of topic_ids we are going to look for liked posts within
 * @param int $limit the maximum number of liked posts to return per topic
 * @param bool $with_avatar whether to process avatar information
 *
 * @return array
 * @package Likes
 */
function dbMostLikedMessagesByTopic($topic, $limit = 5, $with_avatar = true)
{
	global $scripturl;

	$db = database();
	$bbc_parser = ParserWrapper::instance();
	$is_array = is_array($topic);
	$topics = (array) $topic;

	if (empty($topics))
	{
		return [];
	}

	// Most liked messages in given topic(s)
	$messagesByTopic = [];
	$db->fetchQuery('
		SELECT
			COALESCE(mem.real_name, m.poster_name) AS member_received_name, lp.id_msg,
			m.id_topic, m.id_board, m.id_member, m.subject, m.body, m.poster_time,
			lp.like_count AS like_count,
			COALESCE(a.id_attach, 0) AS id_attach, a.filename, a.attachment_type,
			mem.posts, m.smileys_enabled, mem.email_address, mem.avatar
		FROM (
				SELECT
					COUNT(lp.id_msg) AS like_count, lp.id_msg
				FROM {db_prefix}message_likes AS lp
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
				WHERE m.id_topic IN ({array_int:id_topic})
				GROUP BY lp.id_msg
				ORDER BY like_count DESC
			) AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member)
		ORDER BY lp.like_count DESC',
		[
			'id_topic' => $topics,
		]
	)->fetch_callback(
		function ($row) use ($scripturl, $bbc_parser, &$messagesByTopic, $limit, $with_avatar) {
			if (isset($messagesByTopic[$row['id_topic']]) && count($messagesByTopic[$row['id_topic']]) >= $limit)
			{
				return;
			}

			// Censor those naughty words
			$row['body'] = censor($row['body']);
			$row['subject'] = censor($row['subject']);

			$row['body'] = $bbc_parser->parseMessage($row['body'], $row['smileys_enabled']);

			// Something short to show is all that's needed
			$msgString = Util::shorten_html($row['body'], 255);
			$preview = Util::htmlspecialchars(strtr($msgString, ['<br />' => "\n", '&nbsp;' => ' ']));

			$avatar = $with_avatar ? determineAvatar($row) : [];

			$messagesByTopic[$row['id_topic']][] = [
				'id_msg' => $row['id_msg'],
				'id_topic' => $row['id_topic'],
				'id_board' => $row['id_board'],
				'like_count' => $row['like_count'],
				'subject' => $row['subject'],
				'body' => $msgString,
				'preview' => $preview,
				'time' => standardTime($row['poster_time']),
				'html_time' => htmlTime($row['poster_time']),
				'timestamp' => forum_time(true, $row['poster_time']),
				'member' => [
					'id_member' => $row['id_member'],
					'name' => $row['member_received_name'],
					'total_posts' => $row['posts'],
					'href' => !empty($row['id_member']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
					'avatar' => $avatar['href'] ?? '',
				],
			];
		}
	);

	if (!$is_array)
	{
		$singleTopic = reset($topics);
		return $messagesByTopic[$singleTopic] ?? [];
	}

	return $messagesByTopic;
}

/**
 * Function to get most liked topics.
 *
 *  - Rewards threads that generate distinct likers in fewer posts.  So if a thread generated 20 unique
 * likes in 3 posts vs. 20 in 20 posts, it would get more weight.
 * - The more unique members that like a thread, the more popular it will be.
 * - Adds weight to threads which have posts with many likes vs. threads with many posts with many single likes
 * - Can still be gamed but what can you do
 *
 * @param null|int $board - An optional board id to find most liked topics in.
 *  If omitted, {query_wanna_see_board} is used to return the most liked topics in the boards
 * they can see
 * @param int $limit - Optional, number of topics to return (default 10).
 * @param bool $with_avatar - Optional, whether to process avatar information (default true).
 * @param bool $summary return only the fields needed by the board index
 *
 * @return array
 * @package Likes
 *
 */
function dbMostLikedTopic($board = null, $limit = 10, $with_avatar = true, $summary = false)
{
	global $txt;

	$db = database();

	// First, find all candidate topics by num_likes
	$candidate_topics = [];
	$db->fetchQuery('
		SELECT 
		    	t.id_topic
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (t.id_board = b.id_board)
		WHERE ' . ($board === null ? '{query_wanna_see_board}' : 'b.id_board = {int:id_board}') . '
			AND t.num_likes > 0
			AND t.num_replies >= 1
		ORDER BY t.num_likes DESC
		LIMIT {int:candidate_limit}',
		[
			'id_board' => $board,
			'candidate_limit' => max($limit * 10, 20),
		]
	)->fetch_callback(
		function ($row) use (&$candidate_topics) {
			$candidate_topics[] = (int) $row['id_topic'];
		}
	);

	if (empty($candidate_topics))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	// Calculate distinct likers and like counts only for the candidate topics
	$mostLikedTopics = [];
	$db->fetchQuery('
		SELECT
			t.id_topic, t.num_replies, t.id_board, t.id_first_msg,
			COUNT(lp.id_msg) AS like_count,
			COUNT(DISTINCT lp.id_member) AS distinct_likers,
			COUNT(DISTINCT m.id_msg) AS num_messages_liked
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_topic = t.id_topic)
			INNER JOIN {db_prefix}message_likes AS lp ON (lp.id_msg = m.id_msg)
		WHERE t.id_topic IN ({array_int:candidate_topics})
		GROUP BY t.id_topic, t.num_replies, t.id_board, t.id_first_msg
		ORDER BY distinct_likers DESC',
		[
			'candidate_topics' => $candidate_topics,
		]
	)->fetch_callback(
		function ($row) use (&$mostLikedTopics) {
			$row['num_replies'] = (int) $row['num_replies'];
			$row['like_count'] = (int) $row['like_count'];
			$row['distinct_likers'] = (int) $row['distinct_likers'];
			$row['num_messages_liked'] = (int) $row['num_messages_liked'];
			$mostLikedTopics[$row['id_topic']] = $row;

			$num_messages_liked = max(1, $row['num_messages_liked']);
			$total_posts = max(1, $row['num_replies'] + 1);

			// 1. More unique members that like a thread increases popularity (distinct_likers)
			// 2. Rewards threads that generate distinct likers in fewer posts (likers_per_liked_msg)
			// 3. Adds weight to threads with posts with many likes vs many posts with single likes (likes_per_liked_msg + density)
			$likers_per_liked_msg = $row['distinct_likers'] / $num_messages_liked;
			$likes_per_liked_msg = $row['like_count'] / $num_messages_liked;
			$like_density = log(1 + ($row['like_count'] / $total_posts));

			$mostLikedTopics[$row['id_topic']]['relevance'] = $row['distinct_likers']
				+ $likers_per_liked_msg
				+ $likes_per_liked_msg
				+ $like_density;
		}
	);

	// Sort the results from the net we cast, then cut it down to the top X limit
	uasort($mostLikedTopics, 'sort_by_relevance');
	$mostLikedTopics = array_slice($mostLikedTopics, 0, $limit);

	// Fetch some sample posts for each of the top X topics in a single query
	if (!empty($mostLikedTopics))
	{
		if ($summary)
		{
			// The board index only shows the topic title, so there is no need to
			// walk every like in the topic just to parse a message preview that is not used.
			$subjects = [];
			$db->fetchQuery('
				SELECT 
					id_msg, subject
				FROM {db_prefix}messages
				WHERE id_msg IN ({array_int:messages})',
				['messages' => array_column($mostLikedTopics, 'id_first_msg')]
			)->fetch_callback(
				function ($row) use (&$subjects) {
					$subjects[(int) $row['id_msg']] = censor($row['subject']);
				}
			);

			foreach ($mostLikedTopics as $key => $topic)
			{
				$subject = $subjects[$topic['id_first_msg']] ?? '';
				$mostLikedTopics[$key] = [
					'id_topic' => (int) $topic['id_topic'],
					'subject' => $subject,
					'like_count' => (int) $topic['like_count'],
					'href' => getUrl('topic', ['topic' => $topic['id_topic'], 'subject' => $subject]),
				];
			}
		}
		else
		{
			$topic_ids = array_column($mostLikedTopics, 'id_topic');
			$batchMessages = dbMostLikedMessagesByTopic($topic_ids, 5, $with_avatar);

			foreach ($mostLikedTopics as $key => $topic)
			{
				$mostLikedTopics[$key]['msg_data'] = $batchMessages[$topic['id_topic']] ?? [];
			}
		}
	}

	// Looks like there is nothing liked
	if (empty($mostLikedTopics))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	return $mostLikedTopics;
}

/**
 * Helper function to sort by topic like relevance
 *
 * @param array $a
 * @param array $b
 *
 * @return mixed
 */
function sort_by_relevance($a, $b)
{
	return $b['relevance'] <=> $a['relevance'];
}

/**
 * Function to get most liked board
 *
 * @param int $limit the number of top-liked boards to fetch
 * @param bool $with_avatar whether to process avatar information
 * @param bool $summary return only the fields needed by the board index
 *
 * @return array
 * @package Likes
 */
function dbMostLikedBoard($limit = 3, $with_avatar = true, $summary = false)
{
	global $txt;

	$db = database();

	// The board index shows only the board name and its like count.
	if ($summary)
	{
		$boards = [];
		$db->fetchQuery('
			SELECT
				b.id_board, b.name, tc.like_count
			FROM {db_prefix}boards AS b
			INNER JOIN (
				SELECT
					m.id_board,
					COUNT(m.id_board) AS like_count
				FROM {db_prefix}message_likes AS lp
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
					INNER JOIN {db_prefix}boards AS b ON (m.id_board = b.id_board)
				WHERE {query_wanna_see_board}
				GROUP BY m.id_board
				ORDER BY like_count DESC
				LIMIT {int:limit}
			) AS tc ON (tc.id_board = b.id_board)
			ORDER BY tc.like_count DESC
			LIMIT {int:limit}',
			['limit' => $limit]
		)->fetch_callback(
			function ($row) use (&$boards) {
				$name = censor($row['name']);
				$boards[] = [
					'id_board' => (int) $row['id_board'],
					'name' => $name,
					'like_count' => (int) $row['like_count'],
					'href' => getUrl('board', ['board' => $row['id_board'], 'name' => $name]),
				];
			}
		);

		return $boards;
	}

	// Most liked board.  The full stats page pulls a sample topic for each board (expensive
	$mostLikedBoards = [];
	$db->fetchQuery('
		SELECT
		 	b.id_board, b.name, b.num_topics, b.num_posts,
			tc.topics_liked, tc.msgs_liked, tc.like_count
		FROM {db_prefix}boards AS b
			INNER JOIN (
				SELECT
					m.id_board,
					COUNT(DISTINCT(m.id_topic)) AS topics_liked,
					COUNT(DISTINCT(lp.id_msg)) AS msgs_liked,
					COUNT(m.id_board) AS like_count
				FROM {db_prefix}message_likes AS lp
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
					INNER JOIN {db_prefix}boards AS b ON (m.id_board = b.id_board)
				WHERE {query_wanna_see_board}
				GROUP BY m.id_board
				ORDER BY like_count DESC
				LIMIT {int:limit}
			) AS tc ON (tc.id_board = b.id_board)
		ORDER BY tc.like_count DESC
		LIMIT {int:limit}',
		[
			'limit' => $limit
		]
	)->fetch_callback(
		function ($row) use (&$mostLikedBoards, $with_avatar) {
			$mostLikedTopic = dbMostLikedTopic($row['id_board'], 1, $with_avatar);
			$row['topic_data'] = $mostLikedTopic[0]['msg_data'] ?? [];

			$mostLikedBoards[] = $row;
		}
	);

	if (empty($mostLikedBoards))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	return $mostLikedBoards;
}

/**
 * Loads the compact like statistics used by the board index.
 *
 * A single cache entry holds all three lists.  The entry has a soft expiry
 * (refresh_after) and a longer hard expiry.  Callers always get back the last
 * good payload, while an ajax request regenerates it when it has gone stale.
 * A short-lived lock keeps concurrent requests from all rebuilding the same data.
 *
 * @param string $user_key hash of the user's board visibility query
 * @param bool $regenerate true when called from the background ajax refresh
 *
 * @return array {data: array, deferred: bool, refresh: bool}
 * @package Likes
 */
function cache_getBoardIndexLikeStats($user_key, $regenerate = false)
{
	$cache = Cache::instance();
	$key = 'ic_likestats:' . $user_key;
	$lock_key = $key . '_lock';
	$soft_ttl = 1800;
	$hard_ttl = 86400;
	$lock_ttl = 60;

	$payload = $cache->get($key, $hard_ttl);
	$stale = empty($payload['refresh_after']) || $payload['refresh_after'] <= time();

	if (!$regenerate)
	{
		if (empty($payload['data']))
		{
			return ['data' => [], 'deferred' => true, 'refresh' => false];
		}

		return ['data' => $payload['data'], 'deferred' => false, 'refresh' => $stale];
	}

	// Another request got here first and already refreshed the data.
	if (!empty($payload['data']) && !$stale)
	{
		return ['data' => $payload['data'], 'deferred' => false, 'refresh' => false];
	}

	// Only one refresh per permission group at a time.  Everyone else keeps
	// showing whatever is already cached (or the loading placeholder).
	if ($cache->get($lock_key, $lock_ttl) !== null)
	{
		return [
			'data' => $payload['data'] ?? [],
			'deferred' => empty($payload['data']),
			'refresh' => false,
		];
	}

	$token = md5(uniqid('', true));
	$cache->put($lock_key, $token, $lock_ttl);

	try
	{
		$data = [
			'topics' => dbMostLikedTopic(null, 8, false, true),
			'boards' => dbMostLikedBoard(3, false, true),
			'messages' => dbMostLikedMessage(15, false, true),
		];
		$payload = [
			'generated' => time(),
			'refresh_after' => time() + $soft_ttl,
			'data' => $data,
		];
		$cache->put($key, $payload, $hard_ttl);
	}
	finally
	{
		// Do not clear a lock that another request may have taken over.
		if ($cache->get($lock_key, $lock_ttl) === $token)
		{
			$cache->remove($lock_key);
		}
	}

	return ['data' => $payload['data'], 'deferred' => false, 'refresh' => false];
}

/**
 * Function to get most liked members
 *
 * @param int $limit the number of most liked members to return
 * @param bool $with_avatar whether to process avatar information
 *
 * @return array
 * @package Likes
 *
 */
function dbMostLikesReceivedUser($limit = 10, $with_avatar = true)
{
	global $txt;

	$db = database();

	$mostLikedMembers = [];
	$db->fetchQuery('
		SELECT
			lp.id_poster, lp.like_count,
			COALESCE(a.id_attach, 0) AS id_attach, a.filename, a.attachment_type,
			COALESCE(mem.real_name, m.poster_name) AS real_name,
			mem.avatar, mem.date_registered, mem.posts, mem.email_address
		FROM (
			SELECT
				id_poster,
				COUNT(id_msg) AS like_count,
				MAX(id_msg) AS id_msg
			FROM {db_prefix}message_likes
			WHERE id_poster != 0
			GROUP BY id_poster
			ORDER BY like_count DESC
			LIMIT {int:limit}
		) AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = m.id_member)
		ORDER BY like_count DESC	
		LIMIT {int:limit}',
		[
			'limit' => $limit
		]
	)->fetch_callback(
		function ($row) use (&$mostLikedMembers, $with_avatar) {
			global $scripturl;

			$avatar = $with_avatar ? determineAvatar($row) : [];
			$mostLikedMembers[] = [
				'member_received' => [
					'id_member' => $row['id_poster'],
					'name' => $row['real_name'],
					'total_posts' => $row['posts'],
					'date_registered' => $row['date_registered'],
					'href' => !empty($row['id_poster']) ? $scripturl . '?action=profile;u=' . $row['id_poster'] : '',
					'avatar' => $avatar['href'] ?? '',
				],
				'like_count' => $row['like_count'],
				'post_data' => [],
			];
		}
	);

	if (empty($mostLikedMembers))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	// Batch fetch post data for all top members in a single query
	$member_ids = array_column(array_column($mostLikedMembers, 'member_received'), 'id_member');
	$all_post_data = dbMostLikedPostsByUser($member_ids);

	foreach ($mostLikedMembers as $key => $member)
	{
		$id = $member['member_received']['id_member'];
		$mostLikedMembers[$key]['post_data'] = $all_post_data[$id] ?? [];
	}

	return $mostLikedMembers;
}

/**
 * Returns the most liked posts of a given user
 *
 * @param int|int[] $id_member find top posts for this member id or ids
 * @param int $limit then number of top posts to return
 *
 * @return array
 */
function dbMostLikedPostsByUser($id_member, $limit = 10)
{
	$db = database();
	$bbc_parser = ParserWrapper::instance();
	$is_array = is_array($id_member);
	$members = (array) $id_member;

	if (empty($members))
	{
		return [];
	}

	$postsByUser = [];

	// Let's fetch highest liked posts by this user (or users)
	$db->fetchQuery('
		SELECT
			lp.id_msg, COUNT(lp.id_msg) AS like_count,
			m.body, m.poster_time, m.smileys_enabled, m.id_topic, m.subject, lp.id_poster
		FROM {db_prefix}message_likes AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE {query_wanna_see_board}
			AND lp.id_poster IN ({array_int:id_member})
		GROUP BY lp.id_msg, m.id_topic, m.subject, m.body, m.poster_time, m.smileys_enabled, lp.id_poster
		ORDER BY like_count DESC',
		[
			'id_member' => $members
		]
	)->fetch_callback(
		function ($row) use ($bbc_parser, &$postsByUser, $limit) {
			if (isset($postsByUser[$row['id_poster']]) && count($postsByUser[$row['id_poster']]) >= $limit)
			{
				return;
			}

			// Censor those naughty words
			$row['body'] = censor($row['body']);
			$row['subject'] = censor($row['subject']);

			$row['body'] = $bbc_parser->parseMessage($row['body'], $row['smileys_enabled']);

			// Something short to show is all that's needed
			$msgString = Util::shorten_html($row['body'], 255);
			$preview = Util::htmlspecialchars(strtr($msgString, ['<br />' => "\n", '&nbsp;' => ' ']));

			$postsByUser[$row['id_poster']][] = [
				'id_topic' => $row['id_topic'],
				'id_msg' => $row['id_msg'],
				'like_count' => $row['like_count'],
				'subject' => $row['subject'],
				'body' => $msgString,
				'preview' => $preview,
				'time' => standardTime($row['poster_time']),
				'html_time' => htmlTime($row['poster_time']),
				'timestamp' => forum_time(true, $row['poster_time']),
			];
		}
	);

	if (!$is_array)
	{
		$singleMember = reset($members);
		return $postsByUser[$singleMember] ?? [];
	}

	return $postsByUser;
}

/**
 * Function to get most likes giving user
 *
 * @param int $limit the number of members to return
 * @param bool $with_avatar whether to process avatar information
 *
 * @return array
 * @package Likes
 *
 */
function dbMostLikesGivenUser($limit = 10, $with_avatar = true)
{
	global $txt;

	$db = database();

	$mostLikeGivingMembers = [];
	$db->fetchQuery('
		SELECT
			lp.id_member, lp.like_count,
			COALESCE(a.id_attach, 0) AS id_attach, a.filename, a.attachment_type,
			COALESCE(mem.real_name, m.poster_name) AS real_name,
			mem.avatar, mem.date_registered, mem.posts, mem.email_address
		FROM (
			SELECT
				COUNT(id_msg) AS like_count, id_member, MAX(id_msg) AS id_msg
			FROM {db_prefix}message_likes
			GROUP BY id_member
			ORDER BY like_count DESC
			LIMIT {int:limit}
		) AS lp
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = lp.id_msg)
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = lp.id_member)
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = lp.id_member)
		ORDER BY like_count DESC',
		[
			'limit' => $limit
		]
	)->fetch_callback(
		function ($row) use (&$mostLikeGivingMembers, $with_avatar) {
			global $scripturl;

			$avatar = $with_avatar ? determineAvatar($row) : [];

			$mostLikeGivingMembers[] = [
				'member_given' => [
					'id_member' => $row['id_member'],
					'name' => $row['real_name'],
					'total_posts' => $row['posts'],
					'date_registered' => $row['date_registered'],
					'href' => !empty($row['id_member']) ? $scripturl . '?action=profile;u=' . $row['id_member'] : '',
					'avatar' => $avatar['href'] ?? '',
				],
				'like_count' => $row['like_count'],
				'post_data' => [],
			];
		}
	);

	if (empty($mostLikeGivingMembers))
	{
		return [
			'noDataMessage' => $txt['like_post_error_no_data']
		];
	}

	// Batch fetch post data
	$member_ids = array_column(array_column($mostLikeGivingMembers, 'member_given'), 'id_member');
	$all_post_data = dbRecentlyLikedPostsGivenUser($member_ids);

	foreach ($mostLikeGivingMembers as $key => $member)
	{
		$id = $member['member_given']['id_member'];
		$mostLikeGivingMembers[$key]['post_data'] = $all_post_data[$id] ?? [];
	}

	return $mostLikeGivingMembers;
}

/**
 * Returns posts recently liked by a given user
 *
 * @param int|int[] $id_liker the userid or ids to find recently liked posts
 * @param int $limit number of recently liked posts to fetch
 * @return array
 */
function dbRecentlyLikedPostsGivenUser($id_liker, $limit = 5)
{
	$db = database();
	$bbc_parser = ParserWrapper::instance();
	$is_array = is_array($id_liker);
	$likers = (array) $id_liker;

	if (empty($likers))
	{
		return [];
	}

	$postsByLiker = [];

	// Let's fetch the latest liked posts by this user (or users)
	$db->fetchQuery('
		SELECT
			m.id_msg, m.id_topic, m.subject, m.body, m.poster_time, m.smileys_enabled, ml.id_member
		FROM {db_prefix}message_likes AS ml
			INNER JOIN {db_prefix}messages AS m ON (ml.id_msg = m.id_msg)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE {query_wanna_see_board}
			AND ml.id_member IN ({array_int:id_member})
		ORDER BY m.id_msg DESC',
		[
			'id_member' => $likers,
		]
	)->fetch_callback(
		function ($row) use ($bbc_parser, &$postsByLiker, $limit) {
			if (isset($postsByLiker[$row['id_member']]) && count($postsByLiker[$row['id_member']]) >= $limit)
			{
				return;
			}

			// Censor those $%#^&% words
			$row['body'] = censor($row['body']);
			$row['subject'] = censor($row['subject']);

			$row['body'] = $bbc_parser->parseMessage($row['body'], $row['smileys_enabled']);

			// Something short to show is all that's required
			$msgString = Util::shorten_html($row['body'], 255);
			$preview = Util::htmlspecialchars(strtr($msgString, ['<br />' => "\n", '&nbsp;' => ' ']));

			$postsByLiker[$row['id_member']][] = [
				'id_msg' => $row['id_msg'],
				'id_topic' => $row['id_topic'],
				'subject' => $row['subject'],
				'body' => $msgString,
				'preview' => $preview,
				'time' => standardTime($row['poster_time']),
				'html_time' => htmlTime($row['poster_time']),
				'timestamp' => forum_time(true, $row['poster_time']),
			];
		}
	);

	if (!$is_array)
	{
		$singleLiker = reset($likers);
		return $postsByLiker[$singleLiker] ?? [];
	}

	return $postsByLiker;
}

/**
 * Utility function to decrease member and topic like counts when a message is removed
 *
 * When a message is removed, we need to update the like counts for those who liked the message
 * as well as those who posted the message and the topic containing the message.
 *  - Members who liked the message have likes given decreased.
 *  - The member who posted has the likes received decreased by the number of likers
 * for that message.
 *  - The topic containing the message has its num_likes decreased.
 *
 * @param int[]|int $messages
 */
function decreaseLikeCounts($messages)
{
	$db = database();

	// Start off with no changes
	$update_given = [];
	$update_received = [];

	// Only a single message
	if (is_numeric($messages))
	{
		$messages = [$messages];
	}

	// Load the members who liked and who posted for this group of messages
	$posters = [];
	$likers = [];
	$db->fetchQuery('
		SELECT
			id_member, id_poster
		FROM {db_prefix}message_likes
		WHERE id_msg IN ({array_int:messages})',
		[
			'messages' => $messages,
		]
	)->fetch_callback(
		function ($row) use (&$posters, &$likers) {
			// Track how many likes each member gave and how many were received
			$posters[$row['id_poster']] = isset($posters[$row['id_poster']]) ? ++$posters[$row['id_poster']] : 1;
			$likers[$row['id_member']] = isset($likers[$row['id_member']]) ? ++$likers[$row['id_member']] : 1;
		}
	);

	// No one?
	if (empty($posters) && empty($likers))
	{
		return;
	}

	// Update topic num_likes for the topics containing these messages
	$topic_likes = [];
	$db->fetchQuery('
		SELECT
			m.id_topic, COUNT(ml.id_msg) AS num_likes
		FROM {db_prefix}message_likes AS ml
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = ml.id_msg)
		WHERE ml.id_msg IN ({array_int:messages})
		GROUP BY m.id_topic',
		[
			'messages' => $messages,
		]
	)->fetch_callback(
		function ($row) use (&$topic_likes) {
			$topic_likes[$row['id_topic']] = (int) $row['num_likes'];
		}
	);

	foreach ($topic_likes as $id_topic => $count)
	{
		$db->query('', '
			UPDATE {db_prefix}topics
			SET num_likes = CASE WHEN num_likes >= {int:count} THEN num_likes - {int:count} ELSE 0 END
			WHERE id_topic = {int:id_topic}',
			[
				'count' => $count,
				'id_topic' => $id_topic,
			]
		);
	}

	// Re-count the "likes given" totals for the likers
	if (!empty($likers))
	{
		$db->fetchQuery('
			SELECT
				COUNT(id_msg) AS likes, id_member
			FROM {db_prefix}message_likes
			WHERE id_member IN ({array_int:members})
			GROUP BY id_member',
			[
				'members' => array_keys($likers),
			]
		)->fetch_callback(
			function ($row) use (&$update_given, $likers) {
				// All who liked these messages have their "likes given" reduced
				$update_given[$row['id_member']] = $row['likes'] - $likers[$row['id_member']];
			}
		);
	}

	// Count the "likes received" totals for the message posters
	if (!empty($posters))
	{
		$db->fetchQuery('
			SELECT
				COUNT(id_msg) AS likes, id_poster
			FROM {db_prefix}message_likes
			WHERE id_poster IN ({array_int:members})
			GROUP BY id_poster',
			[
				'members' => array_keys($posters),
			]
		)->fetch_callback(
			function ($row) use (&$update_received, $posters) {
				// The message posters have their "likes received" reduced
				$update_received[$row['id_poster']] = $row['likes'] - $posters[$row['id_poster']];
			}
		);
	}

	// Update the totals for these members
	require_once(SUBSDIR . '/Members.subs.php');

	foreach ($update_given as $id_member => $total)
	{
		updateMemberData($id_member, ['likes_given' => (int) $total]);
	}

	foreach ($update_received as $id_member => $total)
	{
		updateMemberData($id_member, ['likes_received' => (int) $total]);
	}
}
