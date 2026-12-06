<?php

/**
 * Send out emails of all subscribed topics, to members.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * This file contains code covered by:
 * copyright: 2011 Simple Machines (http://www.simplemachines.org)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\ScheduledTasks\Tasks;

use ElkArte\Helper\Util;
use ElkArte\Languages\Loader;
use ElkArte\Notifications\PostNotifications;
use ElkArte\Themes\ThemeLoader;

/**
 * Class DailyDigest - Send out a daily email of all subscribed topics, to members.
 *
 * - It sends notifications about replies or new topics, and moderation actions.
 *
 * @package ScheduledTasks
 */
class DailyDigest implements ScheduledTaskInterface
{
	/**
	 * Sends out the daily digest for all the DD subscribers
	 *
	 * @return bool
	 */
	public function run()
	{
		return $this->runDigest();
	}

	/**
	 * Send out an email of all subscribed topics, to members.
	 *
	 * What it does:
	 *
	 * - Builds email body's of topics and messages per user as defined by their notification settings
	 * - If weekly builds the weekly abridged digest
	 *
	 * @param bool|int $is_weekly
	 *
	 * @return bool
	 */
	public function runDigest($is_weekly = false): bool
	{
		global $mbname, $modSettings, $boardurl;

		$db = database();

		// We'll want this...
		require_once(SUBSDIR . '/Mail.subs.php');
		ThemeLoader::loadEssentialThemeData();

		// If the maillist function is on then so is the enhanced digest
		$maillist = !empty($modSettings['maillist_enabled']) && !empty($modSettings['maillist_digest_enabled']);
		if ($maillist)
		{
			require_once(SUBSDIR . '/Maillist.subs.php');
			require_once(SUBSDIR . '/MaillistPost.subs.php');
		}

		$allow_moderation = empty($modSettings['maillist_enabled']) || empty($modSettings['pbe_no_mod_notices']);
		$is_weekly = empty($is_weekly) ? 0 : 1;

		// Right - get all the notification data FIRST.
		$request = $db->fetchQuery('
			SELECT 
				ln.id_topic, b.id_board, b.member_groups, b.deny_member_groups, mods.id_member AS board_moderator,
				mem.email_address, mem.member_name, mem.real_name, mem.notify_types, mem.lngfile, mem.id_member,
				mem.id_group, mem.id_post_group, mem.additional_groups
			FROM {db_prefix}log_notify AS ln
				INNER JOIN {db_prefix}members AS mem ON (mem.id_member = ln.id_member)
				LEFT JOIN {db_prefix}topics AS t ON (ln.id_topic != {int:empty_topic} AND t.id_topic = ln.id_topic)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = COALESCE(t.id_board, ln.id_board))
				LEFT JOIN {db_prefix}moderators AS mods ON (mods.id_board = b.id_board AND mods.id_member = mem.id_member)
			WHERE mem.notify_regularity = {int:notify_regularity}
				AND mem.is_activated = {int:is_activated}',
			[
				'empty_topic' => 0,
				'notify_regularity' => $is_weekly !== 0 ? '3' : '2',
				'is_activated' => 1,
			]
		);
		$members = [];
		$langs = [];
		$notify = [];
		$boards = [];
		while (($row = $request->fetch_assoc()))
		{
			// Use the recipient's current board access, including explicit denials and moderator access.
			$groups = array_merge(
				[(string) $row['id_group'], (string) $row['id_post_group']],
				explode(',', $row['additional_groups'])
			);
			$groups = array_diff($groups, ['']);
			$allowed = array_intersect($groups, explode(',', $row['member_groups']));
			$denied = !empty($modSettings['deny_boards_access'])
				&& !empty(array_intersect($groups, explode(',', $row['deny_member_groups'])));
			if (!in_array('1', $groups, true) && empty($row['board_moderator']) && (empty($allowed) || $denied))
			{
				continue;
			}

			if (!isset($members[$row['id_member']]))
			{
				$members[$row['id_member']] = [
					'email' => $row['email_address'],
					'name' => ($row['real_name'] === '') ? $row['member_name'] : un_htmlspecialchars($row['real_name']),
					'id' => $row['id_member'],
					'notify_type' => (int) $row['notify_types'],
					'lang' => $row['lngfile'],
				];
				$langs[$row['lngfile']] = $row['lngfile'];
			}

			// Store this useful data!
			$boards[$row['id_board']] = $row['id_board'];
			if ($row['id_topic'])
			{
				$notify['topics'][$row['id_board']][$row['id_topic']][] = $row['id_member'];
			}
			else
			{
				$notify['boards'][$row['id_board']][] = $row['id_member'];
			}
		}

		$request->free_result();

		if (empty($boards))
		{
			return true;
		}

		// Get the actual topics...
		$request = $db->fetchQuery('
			SELECT 
				ld.note_type, ld.id_msg AS last_reply,
				t.id_topic, t.id_board, t.id_member_started, 
				m.id_msg, m.subject, m.body, 
				b.name AS board_name, 
				ml.body as last_body
			FROM {db_prefix}log_digest AS ld
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = ld.id_topic
					AND t.id_board IN ({array_int:board_list}))
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
				INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = ld.id_msg)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			WHERE ' . ($is_weekly !== 0 ? 'ld.daily != {int:daily_value}' : 'ld.daily IN (0, 2)'),
			[
				'board_list' => array_keys($boards),
				'daily_value' => 2,
			]
		);
		$types = [];
		while (($row = $request->fetch_assoc()))
		{
			if (!isset($types[$row['note_type']][$row['id_board']]))
			{
				$types[$row['note_type']][$row['id_board']] = [
					'lines' => [],
					'name' => un_htmlspecialchars($row['board_name']),
					'id' => $row['id_board'],
				];
			}

			// A reply has been made
			if ($row['note_type'] === 'reply')
			{
				// More than one reply to this topic?
				if (isset($types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]))
				{
					$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]['count']++;

					// keep track of the highest numbered reply and body text for this topic ...
					if ($types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]['body_id'] < $row['last_reply'])
					{
						$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]['body_id'] = $row['last_reply'];
						$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]['body_text'] = $row['last_body'];
					}
				}
				else
				{
					// First time we have seen a reply to this topic, so load our array
					$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']] = [
						'id' => $row['id_topic'],
						'subject' => un_htmlspecialchars($row['subject']),
						'link' => getUrl('action', ['topic' => $row['id_topic'] . '.new', 'topicseen', 'hash' => '#new']),
						'count' => 1,
						'body_id' => $row['last_reply'],
						'body_text' => $row['last_body'],
					];
				}
			}
			// New topics are good too
			elseif ($row['note_type'] === 'topic')
			{
				if ($maillist)
				{
					// Convert to Markdown markup e.g. text ;)
					pbe_prepare_text($row['body']);
					$row['body'] = Util::shorten_text($row['body'], empty($modSettings['digest_preview_length']) ? 375 : $modSettings['digest_preview_length'], true);
					$row['body'] = preg_replace("~\n~", "\n  ", $row['body']);
				}

				// Topics are simple since we are only concerned with the first post
				if (!isset($types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]))
				{
					$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']] = [
						'id' => $row['id_topic'],
						'link' => getUrl('action', ['topic' => $row['id_topic'] . '.new', 'topicseen', 'hash' => '#new']),
						'subject' => un_htmlspecialchars($row['subject']),
						'body' => $row['body'],
					];
				}
			}
			else
			{
				if (!isset($types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]))
				{
					$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']] = [
						'id' => $row['id_topic'],
						'subject' => un_htmlspecialchars($row['subject']),
						'starter' => $row['id_member_started'],
					];
				}
			}

			// Match the topic watch to the board used for the access check.
			$types[$row['note_type']][$row['id_board']]['lines'][$row['id_topic']]['members'] = array_merge(
				$notify['topics'][$row['id_board']][$row['id_topic']] ?? [],
				$notify['boards'][$row['id_board']] ?? []
			);
		}

		$request->free_result();

		if (empty($types))
		{
			return true;
		}

		// Exclude unwatched topics for members
		$all_topic_ids = [];
		foreach ($types as $type_data)
		{
			foreach ($type_data as $board_data)
			{
				$all_topic_ids = array_merge($all_topic_ids, array_keys($board_data['lines']));
			}
		}
		$all_topic_ids = array_unique(array_filter($all_topic_ids));

		if (!empty($all_topic_ids))
		{
			$unwatched_by_topic = [];
			$db->fetchQuery('
				SELECT id_topic, id_member
				FROM {db_prefix}log_topics
				WHERE id_topic IN ({array_int:topics})
					AND unwatched = {int:is_unwatched}',
				[
					'topics' => $all_topic_ids,
					'is_unwatched' => 1,
				]
			)->fetch_callback(
				static function ($row) use (&$unwatched_by_topic) {
					$unwatched_by_topic[$row['id_topic']][$row['id_member']] = true;
				}
			);

			if (!empty($unwatched_by_topic))
			{
				foreach ($types as $note_type => &$type_boards)
				{
					foreach ($type_boards as $b_id => &$b_data)
					{
						foreach ($b_data['lines'] as $t_id => &$line_data)
						{
							if (!empty($unwatched_by_topic[$t_id]))
							{
								$line_data['members'] = array_values(array_filter(
									$line_data['members'],
									static fn($m_id) => empty($unwatched_by_topic[$t_id][$m_id])
								));
							}
						}
					}
				}
				unset($type_boards, $b_data, $line_data);
			}
		}

		// Fix the last reply message so it's suitable for previewing
		if ($maillist && !empty($types['reply']))
		{
			foreach ($types['reply'] as $id => $board)
			{
				foreach ($board['lines'] as $topic)
				{
					// Replace the body array with the appropriate preview message
					$body = $types['reply'][$id]['lines'][$topic['id']]['body_text'];
					pbe_prepare_text($body);
					$body = Util::shorten_text($body, empty($modSettings['digest_preview_length']) ? 375 : $modSettings['digest_preview_length'], true);
					$body = preg_replace("~\n~", "\n  ", $body);
					$types['reply'][$id]['lines'][$topic['id']]['body'] = $body;

					unset($types['reply'][$id]['lines'][$topic['id']]['body_text'], $body);
				}
			}
		}

		// Let's load all the languages into a cache thingy.
		$langtxt = [];
		foreach ($langs as $lang)
		{
			$mtxt = [];
			$lang_loader = new Loader($lang, $mtxt, database());
			$lang_loader->load('index+Post+Maillist+EmailTemplates');

			$langtxt[$lang] = [
				'subject' => $mtxt['digest_subject_' . ($is_weekly !== 0 ? 'weekly' : 'daily')],
				'char_set' => 'UTF-8',
				'intro' => sprintf($mtxt['digest_intro_' . ($is_weekly !== 0 ? 'weekly' : 'daily')], $mbname),
				'new_topics' => $mtxt['digest_new_topics'],
				'topic_lines' => $mtxt['digest_new_topics_line'],
				'new_replies' => $mtxt['digest_new_replies'],
				'mod_actions' => $mtxt['digest_mod_actions'],
				'replies_one' => $mtxt['digest_new_replies_one'],
				'replies_many' => $mtxt['digest_new_replies_many'],
				'sticky' => $mtxt['digest_mod_act_sticky'],
				'lock' => $mtxt['digest_mod_act_lock'],
				'unlock' => $mtxt['digest_mod_act_unlock'],
				'remove' => $mtxt['digest_mod_act_remove'],
				'move' => $mtxt['digest_mod_act_move'],
				'merge' => $mtxt['digest_mod_act_merge'],
				'split' => $mtxt['digest_mod_act_split'],
				'bye' => (empty($modSettings['maillist_sitename_regards']) ? '' : $modSettings['maillist_sitename_regards']) . "\n" . $boardurl,
				'preview' => $mtxt['digest_preview'],
				'see_full' => $mtxt['digest_see_full'],
				'reply_preview' => $mtxt['digest_reply_preview'],
				'unread_reply_link' => $mtxt['digest_unread_reply_link'],
			];
		}

		// Build the digest for each member with a matching notification preference.
		$notified = [];
		foreach ($members as $mid => $member)
		{
			if ($member['notify_type'] >= PostNotifications::NOTIFY_TYPE_NOTHING_AT_ALL)
			{
				continue;
			}

			$email = [
				'subject' => $mbname . ' - ' . $langtxt[$lang]['subject'],
				'body' => '',
				'email' => $member['email'],
			];

			// All the new topics
			if (isset($types['topic']))
			{
				$titled = false;

				// Each type contains a board ID and then a topic number
				foreach ($types['topic'] as $board)
				{
					foreach ($board['lines'] as $topic)
					{
						// They have requested notification for new topics in this board
						if (in_array($mid, $topic['members']))
						{
							// Start of the new topics with a heading bar
							if (!$titled)
							{
								$email['body'] .= "\n" . $langtxt[$lang]['new_topics'] . ':' . "\n" . str_repeat('-', 78);
								$titled = true;
							}

							$email['body'] .= "\n" . sprintf($langtxt[$lang]['topic_lines'], $topic['subject'], $board['name']);
							if ($maillist)
							{
								$email['body'] .= $langtxt[$lang]['preview'] . $topic['body'] . $langtxt[$lang]['see_full'] . $topic['link'] . "\n";
							}
						}
					}
				}

				if ($titled)
				{
					$email['body'] .= "\n";
				}
			}

			// What about replies?
			if (isset($types['reply']))
			{
				$titled = false;

				// Each reply will have a board id and then a topic ID
				foreach ($types['reply'] as $board)
				{
					foreach ($board['lines'] as $topic)
					{
						// This member wants notices on reply's to this topic
						if (in_array($mid, $topic['members']))
						{
							// First one in the section gets a nice heading
							if (!$titled)
							{
								$email['body'] .= "\n" . $langtxt[$lang]['new_replies'] . ':' . "\n" . str_repeat('-', 78);
								$titled = true;
							}

							$email['body'] .= "\n" . ($topic['count'] === 1 ? sprintf($langtxt[$lang]['replies_one'], $topic['subject']) : sprintf($langtxt[$lang]['replies_many'], $topic['count'], $topic['subject']));
							if ($maillist)
							{
								$email['body'] .= $langtxt[$lang]['reply_preview'] . $topic['body'] . $langtxt[$lang]['unread_reply_link'] . $topic['link'] . "\n";
							}
						}
					}
				}

				if ($titled)
				{
					$email['body'] .= "\n";
				}
			}

			// Moderation notices follow the member's event preference in either digest format.
			$include_moderation = $allow_moderation && $member['notify_type'] < PostNotifications::NOTIFY_TYPE_ONLY_REPLIES;
			$titled = false;
			foreach ($include_moderation ? $types : [] as $note_type => $type)
			{
				if ($note_type === 'topic' || $note_type === 'reply' || !isset($langtxt[$lang][$note_type]))
				{
					continue;
				}

				foreach ($type as $board)
				{
					foreach ($board['lines'] as $topic)
					{
						if (in_array($mid, $topic['members'])
							&& ($member['notify_type'] !== PostNotifications::NOTIFY_TYPE_MODERATION_ONLY_IF_STARTED
								|| (int) $topic['starter'] === (int) $mid))
						{
							if (!$titled)
							{
								$email['body'] .= "\n" . $langtxt[$lang]['mod_actions'] . ':' . "\n" . str_repeat('-', 47);
								$titled = true;
							}

							$email['body'] .= "\n" . sprintf($langtxt[$lang][$note_type], $topic['subject']);
						}
					}
				}
			}

			if ($titled)
			{
				$email['body'] .= "\n";
			}

			if ($email['body'] === '')
			{
				continue;
			}

			$profile_url = getUrl('profile', ['action' => 'profile', 'area' => 'notification', 'u' => $member['id'], 'name' => $member['name']]);
			$email['body'] = $member['name'] . ',' . "\n\n" . $langtxt[$lang]['intro'] . "\n" . $profile_url . "\n"
				. $email['body'] . "\n\n" . $langtxt[$lang]['bye'];

			// Send it - low priority!
			if (sendmail($email['email'], $email['subject'], $email['body'], null, null, false, 4))
			{
				$notified[] = $mid;
			}
		}

		// Using the queue, do a final flush before we say that's all folks
		if (!empty($modSettings['mail_queue']))
		{
			AddMailQueue(true);
		}

		// Clean up...
		if ($is_weekly !== 0)
		{
			$db->query('', '
				DELETE FROM {db_prefix}log_digest
				WHERE daily != {int:not_daily}',
				[
					'not_daily' => 0,
				]
			);
			$db->query('', '
				UPDATE {db_prefix}log_digest
				SET daily = {int:daily_value}
				WHERE daily = {int:not_daily}',
				[
					'daily_value' => 2,
					'not_daily' => 0,
				]
			);
		}
		else
		{
			// Clear any only weekly ones, and stop us from sending daily again.
			$db->query('', '
				DELETE FROM {db_prefix}log_digest
				WHERE daily = {int:daily_value}',
				[
					'daily_value' => 2,
				]
			);
			$db->query('', '
				UPDATE {db_prefix}log_digest
				SET daily = {int:both_value}
				WHERE daily = {int:no_value}',
				[
					'both_value' => 1,
					'no_value' => 0,
				]
			);
		}

		// Just in case the member changes their settings, mark the delivered digests as sent.
		if (!empty($notified))
		{
			$db->query('', '
				UPDATE {db_prefix}log_notify
				SET sent = {int:is_sent}
				WHERE id_member IN ({array_int:member_list})',
				[
					'member_list' => $notified,
					'is_sent' => 1,
				]
			);
		}

		// Log we've done it...
		return true;
	}
}
