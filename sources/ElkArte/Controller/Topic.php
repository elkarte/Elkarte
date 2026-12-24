<?php

/**
 * This file takes care of actions on topics including
 * - lock/unlock a topic,
 * - sticky (pin) / unsticky (unpin) it
 * - printing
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

namespace ElkArte\Controller;

use ElkArte\AbstractController;
use ElkArte\Action;
use ElkArte\Exceptions\Exception;
use ElkArte\Helper\Util;
use ElkArte\Languages\Txt;

/**
 * Handles various topic actions, lock/unlock, sticky (pin) /unsticky (unpin), printing
 */
class Topic extends AbstractController
{
	/**
	 * Maximum number of messages rendered by the print page by default.
	 */
	private const PRINT_PAGE_MAX_MESSAGES = 500;

	/**
	 * Entry point for this class (by default).
	 *
	 * @see AbstractController::action_index
	 */
	public function action_index()
	{
		global $topic, $context;

		// Call the right method
		$subActions = [
			'lock' => [$this, 'action_lock'],
			'sticky' => [$this, 'action_sticky'],
			'printpage' => [$this, 'action_printpage'],
		];

		// Without anything it throws an error, so redirect somewhere
		if (empty($topic))
		{
			redirectexit();
		}

		$action = new Action('topicattributes');
		$subAction = $action->initialize($subActions, 'none');
		$context['sub_action'] = $subAction;
		$action->dispatch($subAction);
	}

	/**
	 * Locks a topic... either by way of a moderator or the topic starter.
	 *
	 * What this does:
	 *  - Locks a topic, toggles between locked/unlocked/admin locked.
	 *  - Only admins can unlock topics locked by other admins.
	 *  - Requires the lock_own or lock_any permission.
	 *  - Logs the action to the moderator log.
	 *  - Returns to the topic after it is done.
	 *  - It is accessed via ?action=topic;sa=lock.
	 */
	public function action_lock(): void
	{
		global $topic;

		// Just quit if there's no topic to lock.
		if (empty($topic))
		{
			throw new Exception('not_a_topic', false);
		}

		checkSession('get');

		// Load up the helpers
		require_once(SUBSDIR . '/Notification.subs.php');
		require_once(SUBSDIR . '/Topic.subs.php');

		// Find out the topic's board, who started the topic and its current lock status
		$topic_info = topicAttribute($topic, ['id_board', 'id_member_started', 'locked']);
		if (empty($topic_info['id_board']))
		{
			throw new Exception('not_a_topic', false);
		}
		$starter = (int) $topic_info['id_member_started'];
		$locked = (int) $topic_info['locked'];
		$topic_board = (int) $topic_info['id_board'];

		// Can you lock topics here, mister?
		$user_lock = !allowedTo('lock_any', $topic_board);

		if ($user_lock && $starter === permissionMemberId())
		{
			isAllowedTo('lock_own', $topic_board);
		}
		else
		{
			isAllowedTo('lock_any', $topic_board);
		}

		// Locking with high privileges.
		if ($locked === 0 && !$user_lock)
		{
			$locked = 1;
		}
		// Locking with low privileges.
		elseif ($locked === 0)
		{
			$locked = 2;
		}
		// Unlocking - make sure you don't unlock what you can't.
		elseif ($locked === 2 || ($locked === 1 && !$user_lock))
		{
			$locked = 0;
		}
		// You cannot unlock this!
		else
		{
			throw new Exception('locked_by_admin', 'user');
		}

		// Lock the topic!
		setTopicAttribute($topic, ['locked' => $locked]);

		// If they are allowed a "moderator" permission, log it in the moderator log.
		if (!$user_lock)
		{
			logAction($locked !== 0 ? 'lock' : 'unlock', ['topic' => $topic, 'board' => $topic_board]);
		}

		// Notify people that this topic has been locked?
		sendNotifications($topic, empty($locked) ? 'unlock' : 'lock');

		// Back to the topic!
		redirectexit(getUrl('topic', ['topic' => $topic, 'start' => $this->_req->post->start]));
	}

	/**
	 * Sticky topic.
	 *
	 * Can't be done by topic starters - that would be annoying!
	 *
	 * What this does:
	 *  - Stickies a topic - toggles between sticky and normal.
	 *  - Requires the make_sticky permission.
	 *  - Adds an entry to the moderator log.
	 *  - When done, sends the user back to the topic.
	 *  - Accessed via ?action=topic;sa=sticky.
	 */
	public function action_sticky(): void
	{
		global $topic;

		// You can't sticky a board or something!
		if (empty($topic))
		{
			throw new Exception('not_a_topic', false);
		}

		checkSession('get');

		// We need this for the sendNotifications() function.
		require_once(SUBSDIR . '/Notification.subs.php');

		// And Topic subs for topic attributes.
		require_once(SUBSDIR . '/Topic.subs.php');

		// Is this topic already stickied, or no?
		$sticky = topicAttribute($topic, ['id_board', 'is_sticky']);
		if (empty($sticky['id_board']))
		{
			throw new Exception('not_a_topic', false);
		}
		$topic_board = (int) $sticky['id_board'];
		$is_sticky = $sticky['is_sticky'];

		// Make sure the user can sticky it on this topic's board.
		isAllowedTo('make_sticky', $topic_board);

		// Toggle the sticky value.
		setTopicAttribute($topic, ['is_sticky' => (empty($is_sticky) ? 1 : 0)]);

		// Log this sticky action - always a moderator thing.
		logAction(empty($is_sticky) ? 'sticky' : 'unsticky', ['topic' => $topic, 'board' => $topic_board]);

		// Notify people that this topic has been stickied?
		if (empty($is_sticky))
		{
			sendNotifications($topic, 'sticky');
		}

		// Take them back to the now stickied topic.
		redirectexit(getUrl('topic', ['topic' => $topic, 'start' => $this->_req->post->start]));
	}

	/**
	 * Format a topic to be printer-friendly.
	 *
	 * What it does:
	 *  - Must be called with a topic specified.
	 *  - Accessed via ?action=topic;sa=printpage.
	 *  - It is enabled with the disable_print_topic setting.
	 *  - Guests cannot access this, as bot scrapers love print pages.
	 *
	 * @uses template_print_page() in Printpage.template,
	 * @uses template_print_above() later without the main layer.
	 * @uses template_print_below() without the main layer
	 */
	public function action_printpage(): void
	{
		global $topic, $context, $board_info, $modSettings, $db_show_debug;

		// It isn't enabled, give them the boot
		if (!empty($modSettings['disable_print_topic']) || $this->user->is_guest)
		{
			$this->_req->clearValue('action', 'query');
			$context['theme_loaded'] = false;
			throw new Exception('feature_disabled', false);
		}

		// Don't let users print topics they are not allowed to view.
		if (empty($board_info['cur_topic_approved'])
			&& (permissionMemberId() !== (int) $board_info['cur_topic_starter'] || $this->user->is_guest)
			&& !allowedTo('approve_posts'))
		{
			throw new Exception('not_a_topic', false);
		}

		// Clean out the template layers
		$template_layers = theme()->getLayers();
		$template_layers->removeAll();
		$db_show_debug = false;

		// Get the topic starter information.
		require_once(SUBSDIR . '/Topic.subs.php');
		$topicinfo = getTopicInfo($topic, 'starter');

		// Redirect to the boardindex if no valid topic id is provided.
		if (empty($topicinfo))
		{
			redirectexit();
		}

		$context['user']['started'] = permissionMemberId() === $topicinfo['id_member'] && $this->user->is_guest === false;

		// Whatever happens, don't index this.
		$context['robot_no_index'] = true;

		if ($topicinfo['id_poll'] > 0 && !empty($modSettings['pollMode']) && allowedTo('poll_view'))
		{
			Txt::load('Post');
			require_once(SUBSDIR . '/Poll.subs.php');

			loadPollContext($topicinfo['id_poll']);
			$template_layers->addAfter('print_poll', 'print');
		}

		// Lets "output" all that info.
		theme()->getTemplates()->load('Printpage');
		$template_layers->add('print');
		$context['sub_template'] = 'print_page';
		$context['board_name'] = Util::htmlspecialchars($board_info['name'], ENT_COMPAT, 'UTF-8', false);
		$context['category_name'] = Util::htmlspecialchars($board_info['cat']['name'], ENT_COMPAT, 'UTF-8', false);
		$context['poster_name'] = Util::htmlspecialchars($topicinfo['poster_name'], ENT_COMPAT, 'UTF-8', false);
		$context['post_time'] = Util::htmlspecialchars(standardTime($topicinfo['poster_time'], false), ENT_COMPAT, 'UTF-8', false);
		
		$context['parent_boards'] = [];
		foreach ($board_info['parent_boards'] as $parent)
		{
			$context['parent_boards'][] = Util::htmlspecialchars($parent['name'], ENT_COMPAT, 'UTF-8', false);
		}

		// Images are shown on request; attachments also require permission and to be enabled.
		$includeImages = $this->_req->hasQuery('images');
		$includeAttachments = $includeImages && !empty($modSettings['attachmentEnable']) && allowedTo('view_attachments');
		$context['viewing_attach'] = $includeImages;

		// Bound the amount of work done for very large topics. 0 disables the limit.
		$maxMessages = isset($modSettings['print_page_max_messages']) ? (int) $modSettings['print_page_max_messages'] : self::PRINT_PAGE_MAX_MESSAGES;
		$limit = $maxMessages > 0 ? $maxMessages + 1 : 0;

		// Split the topics up so we can print them.
		$context['posts'] = topicMessages($topic, 'print', $includeImages, $includeAttachments, $limit);
		if (empty($context['posts']))
		{
			throw new Exception('not_a_topic', false);
		}

		if ($limit > 0 && count($context['posts']) > $maxMessages)
		{
			array_pop($context['posts']);
			$context['print_page_truncated'] = true;
			$context['print_page_max_messages'] = $maxMessages;
		}

		$firstPost = reset($context['posts']);
		if (!isset($context['topic_subject']))
		{
			$context['topic_subject'] = Util::htmlspecialchars($firstPost['subject'], ENT_COMPAT, 'UTF-8', false);
		}

		// Fetch attachments so we can print them if asked, enabled and allowed
		if ($includeAttachments)
		{
			$context['printattach'] = messagesAttachments(array_keys($context['posts']));
		}

		// Set a canonical URL for this page.
		$topic_id = (int) $topic;
		$context['canonical_url'] = getUrl('topic', ['topic' => $topic_id, 'start' => 0, 'subject' => $context['topic_subject']]);
		$context['view_attach_mode'] = [
			'text' => getUrl('action', ['action' => 'topic', 'sa' => 'printpage', 'topic' => $topic_id . '.0']),
			'images' => getUrl('action', ['action' => 'topic', 'sa' => 'printpage', 'topic' => $topic_id . '.0', 'images']),
		];
	}
}
