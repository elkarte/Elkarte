<?php

/**
 * Handles the moving of topics from board to board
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
use ElkArte\Languages\Loader;

/**
 * Move Topic Controller
 */
class Movetopic extends AbstractController
{
	/** @var int The id of the topic being manipulated */
	private $_topic;

	/** @var array Information about the topic being moved  */
	private $_topic_info;

	/** @var array Information about the board where the topic resides */
	private $_board_info;

	/** @var int Board that will receive the topic */
	private $_toboard;

	/**
	 * Pre-dispatch, called before other methods.
	 */
	public function pre_dispatch()
	{
		global $topic;

		// Set the topic from the global, yes yes
		$this->_topic = $topic;
	}

	/**
	 * Forwards to the action method to handle the action.
	 *
	 * @see AbstractController::action_index
	 */
	public function action_index()
	{
		global $topic, $context;

		// Call the right method, move a topic, what else?!
		$subActions = [
			'movetopic' => [$this, 'action_movetopic'],
			'movetopic2' => [$this, 'action_movetopic2'],
			'none' => [$this, 'action_none'],
		];

		// Without anything it throws an error, so redirect somewhere
		if (empty($topic))
		{
			redirectexit();
		}

		$action = new Action('movetopic');
		$subAction = $action->initialize($subActions, 'none');
		$context['sub_action'] = $subAction;
		$action->dispatch($subAction);
	}

	/**
	 * Default action, redirects to the board index
	 */
	public function action_none(): void
	{
		redirectexit();
	}

	/**
	 * This function allows moving a topic
	 *
	 * What it does:
	 *
	 * - It must be called with a topic specified. (that is, global $topic must be set)
	 * - Validates access
	 * - Accessed via ?action=movetopic.
	 *
	 * @uses template_move_topic() sub-template in MoveTopic.template.php
	 */
	public function action_movetopic(): void
	{
		global $context;

		// Let's make sure they can access the topic being moved and have permissions to move it
		$this->_check_access();

		// Get a list of boards this moderator can move to.
		require_once(SUBSDIR . '/Boards.subs.php');
		$context += getBoardList(['not_redirection' => true]);

		// No boards?
		if (empty($context['categories']) || $context['num_boards'] == 1)
		{
			throw new Exception('moveto_noboards', false);
		}

		// Already used the function, let's set the selected board back to the last
		$last_moved_to = isset($_SESSION['move_to_topic']['move_to']) && $_SESSION['move_to_topic']['move_to'] != $context['current_board'] ? (int) $_SESSION['move_to_topic']['move_to'] : 0;
		if (!empty($last_moved_to))
		{
			foreach ($context['categories'] as $id => $values)
			{
				if (isset($values['boards'][$last_moved_to]))
				{
					$context['categories'][$id]['boards'][$last_moved_to]['selected'] = true;
					break;
				}
			}
		}

		// Set up for the template
		theme()->getTemplates()->load('MoveTopic');
		$this->_prep_template();
	}

	/**
	 * Validates that the member can access the topic
	 *
	 * What it does:
	 *
	 * - Checks that a topic is supplied
	 * - Validates the topic information can be loaded
	 * - If the topic is not approved yet, must have 'approve' permissions to move it
	 * - If the member is the topic starter requires the move_own permission, otherwise the move_any permission.
	 */
	private function _check_access(): void
	{
		global $modSettings;

		if (empty($this->_topic))
		{
			throw new Exception('no_access', false);
		}

		// Retrieve the basic topic information for what's being moved
		require_once(SUBSDIR . '/Topic.subs.php');
		$this->_topic_info = getTopicInfo($this->_topic, 'message');

		if (empty($this->_topic_info) || empty($this->_topic_info['id_board']))
		{
			throw new Exception('topic_gone', false);
		}

		$source_board = $this->_topic_info['id_board'];

		// Can they see it - if not approved?
		if ($modSettings['postmod_active'] && !$this->_topic_info['approved'])
		{
			isAllowedTo('approve_posts', $source_board);
		}

		// Are they allowed to actually move any topics or even their own?
		if (allowedTo('move_any', $source_board))
		{
			return;
		}

		if (!($this->_topic_info['id_member_started'] === permissionMemberId() && !allowedTo('move_own', $source_board)))
		{
			return;
		}

		throw new Exception('cannot_move_any', false);
	}

	/**
	 * Prepares the content for use in the move topic template
	 */
	private function _prep_template(): void
	{
		global $context, $txt, $language, $board;

		$context['is_approved'] = $this->_topic_info['approved'];
		$context['subject'] = $this->_topic_info['subject'];
		$context['redirect_topic'] = isset($_SESSION['move_to_topic']['redirect_topic']) ? (int) $_SESSION['move_to_topic']['redirect_topic'] : 0;
		$context['redirect_expires'] = isset($_SESSION['move_to_topic']['redirect_expires']) ? (int) $_SESSION['move_to_topic']['redirect_expires'] : 0;
		$context['page_title'] = $txt['move_topic'];
		$context['sub_template'] = 'move_topic';

		// Breadcrumbs
		$context['breadcrumbs'][] = [
			'url' => getUrl('topic', ['topic' => $this->_topic, 'start' => 0, 'subject' => $context['subject']]),
			'name' => $context['subject'],
		];
		$context['breadcrumbs'][] = [
			'url' => '#',
			'name' => $txt['move_topic'],
		];

		$context['back_to_topic'] = $this->_req->hasPost('goback');

		// Ugly !
		if ($this->user->language !== $language)
		{
			$mtxt = [];
			$lang = new Loader($language, $mtxt, database());
			$lang->load('index');
			$txt['movetopic_default'] = $mtxt['movetopic_default'];
		}

		// We will need this
		if ($this->_req->hasQuery('current_board'))
		{
			$current_board = $this->_req->getQuery('current_board', 'intval', 0);
			moveTopicConcurrence($current_board, $board, $this->_topic);
		}

		// Register this form and get a sequence number in $context.
		checkSubmitOnce('register');
	}

	/**
	 * Executes the actual move of a topic.
	 *
	 * What it does:
	 *
	 * - It is called on the submitting of action_movetopic.
	 * - This function logs that topics have been moved in the moderation log.
	 * - Upon successful completion redirects to message index.
	 * - Accessed via ?action=movetopic;sa=movetopic2.
	 *
	 * @uses subs/Post.subs.php.
	 */
	public function action_movetopic2(): void
	{
		global $board;

		$this->_check_access_2();

		checkSession();
		require_once(SUBSDIR . '/Post.subs.php');
		require_once(SUBSDIR . '/Boards.subs.php');

		// The destination board must be numeric.
		$this->_toboard = $this->_req->getPost('toboard', 'intval', 0);

		// Make sure they can see the board they are trying to move to (and get whether posts count in the target board).
		$this->_board_info = boardInfo($this->_toboard, $this->_topic);
		if (empty($this->_board_info))
		{
			throw new Exception('no_board');
		}

		// Remember this for later.
		$_SESSION['move_to_topic'] = [
			'move_to' => $this->_toboard
		];

		// Rename the topic if needed
		$this->_rename_topic();

		// Create a link to this in the old board.
		$this->_post_redirect();

		// Account for boards that count posts and those that don't
		$this->_count_update();

		// Do the move (includes statistics update needed for the redirect topic).
		moveTopics($this->_topic, $this->_toboard);

		$source_board = !empty($this->_topic_info['id_board']) ? (int) $this->_topic_info['id_board'] : $board;

		// Log that they moved this topic.
		if (!allowedTo('move_own', $source_board) || $this->_topic_info['id_member_started'] !== permissionMemberId())
		{
			logAction('move', ['topic' => $this->_topic, 'board_from' => $source_board, 'board_to' => $this->_toboard]);
		}

		// Notify people that this topic has been moved?
		require_once(SUBSDIR . '/Notification.subs.php');
		sendNotifications($this->_topic, 'move');

		// Why not go back to the original board in case they want to keep moving?
		if (!$this->_req->hasPost('goback'))
		{
			redirectexit(getUrl('board', ['board' => $source_board]));
		}
		else
		{
			redirectexit(getUrl('topic', ['topic' => $this->_topic]));
		}
	}

	/**
	 * Checks access and input validation before committing the move
	 *
	 * What it does:
	 *
	 * - Checks that a topic is supplied
	 * - Validates the move location
	 * - Checks redirection details if it's a redirection is to be posted
	 * - If the member is the topic starter requires the move_own permission, otherwise the move_any permission.
	 *
	 * @return bool
	 * @throws Exception no_access
	 */
	private function _check_access_2(): bool
	{
		global $board;

		if (empty($this->_topic))
		{
			throw new Exception('no_access', false);
		}

		// You can't choose to have a redirection topic and not provide a reason.
		if ($this->_req->hasPost('postRedirect') && $this->_req->getPost('reason', 'trim', '') === '')
		{
			throw new Exception('movetopic_no_reason', false);
		}

		// You have to tell us where you are moving to
		if (!$this->_req->hasPost('toboard'))
		{
			throw new Exception('movetopic_no_board', false);
		}

		// We will need this
		require_once(SUBSDIR . '/Topic.subs.php');
		if ($this->_req->hasQuery('current_board'))
		{
			$current_board = $this->_req->getQuery('current_board', 'intval', 0);
			moveTopicConcurrence($current_board, $board, $this->_topic);
		}

		// Make sure this form hasn't been submitted before.
		checkSubmitOnce('check');

		// Get the basic details on this topic (again)
		$this->_topic_info = getTopicInfo($this->_topic);
		if (empty($this->_topic_info) || empty($this->_topic_info['id_board']))
		{
			throw new Exception('topic_gone', false);
		}

		$source_board = $this->_topic_info['id_board'];
		$this->_toboard = $this->_req->getPost('toboard', 'intval', 0);

		// Not approved, then you need approval permissions to move it as well
		if (!$this->_topic_info['approved'])
		{
			isAllowedTo('approve_posts', $source_board);
		}

		// Can they move topics on this board?
		if (!allowedTo('move_any', $source_board))
		{
			if ($this->_topic_info['id_member_started'] === permissionMemberId())
			{
				isAllowedTo('move_own', $source_board);
			}
			else
			{
				isAllowedTo('move_any', $source_board);
			}
		}

		// Verify destination board permission
		if (!empty($this->_toboard))
		{
			if (!allowedTo(['move_any', 'post_new'], $this->_toboard))
			{
				isAllowedTo('move_any', $this->_toboard);
			}
		}

		return true;
	}

	/**
	 * Renames the topic during the move if requested
	 *
	 * What it does:
	 *
	 * - Renames the moved topic with a new topic subject
	 * - If enforce_subject is set, renames all posts withing the moved topic posts with a new subject
	 */
	private function _rename_topic(): void
	{
		global $context;

		// Rename the topic...
		$custom_subject = $this->_req->getPost('custom_subject', 'trim|strval', '');
		if ($this->_req->hasPost('reset_subject') && $custom_subject !== '')
		{
			$custom_subject = strtr(Util::htmltrim(Util::htmlspecialchars($custom_subject)), ["\r" => '', "\n" => '', "\t" => '']);

			// Keep checking the length.
			if (Util::strlen($custom_subject) > 100)
			{
				$custom_subject = Util::substr($custom_subject, 0, 100);
			}

			// If it's still valid, move onwards and upwards.
			if ($custom_subject !== '')
			{
				$this->_board_info['subject_new'] = $custom_subject;
				$all_messages = $this->_req->hasPost('enforce_subject');
				if ($all_messages)
				{
					// Get a response prefix, but in the forum's default language.
					$context['response_prefix'] = response_prefix();

					topicSubject($this->_topic_info, $custom_subject, $context['response_prefix'], $all_messages);
				}
				else
				{
					topicSubject($this->_topic_info, $custom_subject);
				}

				// Fix the subject cache.
				require_once(SUBSDIR . '/Messages.subs.php');
				updateSubjectStats($this->_topic, $custom_subject);
			}
		}
	}

	/**
	 * Posts a redirection topic in the original location of the moved topic
	 *
	 * What it does:
	 *
	 * - If leaving a moved "where did it go" topic, validates the inputs
	 * - Posts a new topic in the originating board of the topic to be moved.
	 */
	private function _post_redirect(): void
	{
		global $board, $language, $txt;

		if (isset($this->_req->post->postRedirect))
		{
			$mtxt = $txt;

			// Should be in the board-wide language.
			if ($this->user->language !== $language)
			{
				$mtxt = [];
				$lang = new Loader($language, $mtxt, database());
				$lang->load('index');
			}

			$reason = Util::htmlspecialchars($this->_req->post->reason, ENT_QUOTES);
			preparsecode($reason);

			// Add a URL onto the message.
			$reason = strtr($reason, [
				$mtxt['movetopic_auto_board'] => '[url=' . getUrl('board', ['board' => $this->_toboard, 'start' => 0, 'name' => $this->_board_info['name']]) . ']' . $this->_board_info['name'] . '[/url]',
				$mtxt['movetopic_auto_topic'] => '[iurl=' . getUrl('topic', ['topic' => $this->_topic, 'start' => 0, 'subject' => $this->_board_info['subject_new'] ?? $this->_board_info['subject']]) . ']' . ($this->_board_info['subject_new'] ?? $this->_board_info['subject']) . '[/iurl]'
			]);

			// Auto remove this MOVED redirection topic in the future?
			$redirect_expires = empty($this->_req->post->redirect_expires) ? 0 : (int) $this->_req->post->redirect_expires;

			// Redirect to the MOVED topic from a topic list?
			$redirect_topic = isset($this->_req->post->redirect_topic) ? $this->_topic : 0;

			// And remember the last expiry period too.
			$_SESSION['move_to_topic']['redirect_topic'] = $redirect_topic;
			$_SESSION['move_to_topic']['redirect_expires'] = $redirect_expires;

			$msgOptions = [
				'subject' => $mtxt['moved'] . ': ' . $this->_board_info['subject'],
				'body' => $reason,
				'icon' => 'moved',
				'smileys_enabled' => 1,
			];

			$topicOptions = [
				'board' => $board,
				'lock_mode' => 1,
				'mark_as_read' => true,
				'redirect_expires' => empty($redirect_expires) ? 0 : ($redirect_expires * 60) + time(),
				'redirect_topic' => $redirect_topic,
			];

			$posterOptions = [
				'id' => $this->user->id,
				'update_post_count' => empty($this->_board_info['count_posts']),
			];
			createPost($msgOptions, $topicOptions, $posterOptions);
		}
	}

	/**
	 * Accounts for board / user post counts when a topic is moved.
	 *
	 * What it does:
	 *
	 * - Checks if a topic is being moved to/from a board that does/doesn't count posts.
	 */
	private function _count_update(): void
	{
		global $board;

		$board_from = boardInfo($board);
		if ($board_from['count_posts'] != $this->_board_info['count_posts'])
		{
			require_once(SUBSDIR . '/Members.subs.php');
			$posters = postersCount($this->_topic);

			foreach ($posters as $id_member => $posts)
			{
				// The board we're moving from counted posts, but not to.
				if (empty($board_from['count_posts']))
				{
					updateMemberData($id_member, ['posts' => 'posts - ' . $posts]);
				}
				// The reverse: from didn't, to do.
				else
				{
					updateMemberData($id_member, ['posts' => 'posts + ' . $posts]);
				}
			}
		}
	}
}
