<?php

/**
 * This file contains just the functions that turn on and off notifications
 * to topics or boards.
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
use ElkArte\Languages\Txt;

/**
 * Functions that turn on and off various member notifications
 */
class Notify extends AbstractController
{
	/**
	 * Pre-dispatch, called before other methods, used to load common needs.
	 */
	public function pre_dispatch()
	{
		// Our topic functions are here
		require_once(SUBSDIR . '/Topic.subs.php');
		require_once(SUBSDIR . '/Boards.subs.php');
	}

	/**
	 * Dispatch to the right action.
	 *
	 * @see AbstractController::action_index
	 */
	public function action_index()
	{
		// The number of choices is mind-boggling; ok, there are just 4
		$subActions = [
			'notify' => [$this, 'action_notify'], // to note there is no sa=notify, it is the default
			'unsubscribe' => [$this, 'action_unsubscribe'],
			'notifyboard' => [$this, 'action_notifyboard'],
			'unmutetopic' => [$this, 'action_unmutetopic'],
			'mutetopic' => [$this, 'action_unmutetopic'],
		];

		// We like action, so let's get ready for some
		$action = new Action('notify');

		// Get the subAction or just go to action_notify
		$subAction = $action->initialize($subActions, 'notify');

		// forward to our respective method.
		$action->dispatch($subAction);
	}

	/**
	 * Turn off/on notification for a particular topic.
	 *
	 * What it does:
	 *
	 * - Must be called with a topic specified in the URL.
	 * - The sub-action can be 'on', 'off', or nothing for what to do.
	 * - Requires the mark_any_notify permission.
	 * - Upon successful completion will direct the user back to the topic.
	 * - Accessed via ?action=notify.
	 *
	 * @uses Notify.template, main sub-template
	 */
	public function action_notify(): bool
	{
		global $topic, $txt, $context;

		// Make sure they aren't a guest or something - guests can't really receive notifications!
		is_not_guest();
		isAllowedTo('mark_any_notify');

		// Api ajax call?
		if ($this->getApi() === 'xml')
		{
			$this->action_notify_api();
			return true;
		}

		// Make sure the topic has been specified.
		if (empty($topic))
		{
			throw new Exception('not_a_topic', false);
		}

		// What do we do?  Better ask if they didn't say.
		if (!$this->_req->hasQuery('sa'))
		{
			// Load the template, but only if it is needed.
			theme()->getTemplates()->load('Notify');

			// Find out if they have notification set for this topic already.
			$context['notification_set'] = hasTopicNotification($this->user->id, $topic);

			// Set the template variables...
			$start = $this->_req->getQuery('start', 'intval', 0);
			$context['topic_href'] = getUrl('action', ['topic' => $topic . '.' . $start]);
			$context['start'] = $start;
			$context['page_title'] = $txt['notifications'];
			$context['sub_template'] = 'notification_settings';

			return true;
		}

		checkSession('get');
		$this->_toggleTopicNotification();

		// Send them back to the topic.
		$start = $this->_req->getQuery('start', 'intval', 0);
		redirectexit(getUrl('topic', ['topic' => $topic, 'start' => $start]));
	}

	/**
	 * Toggle a topic notification on/off
	 */
	private function _toggleTopicNotification($memID = null, $enable = null): void
	{
		global $topic;

		// Attempt to turn notifications on/off.
		$isOn = $enable ?? ($this->_req->getQuery('sa', 'trim|strval', '') === 'on');
		setTopicNotification($memID ?? $this->user->id, $topic, $isOn);
	}

	/**
	 * Turn off/on notifications for a particular topic
	 *
	 * - Intended for use in XML or JSON calls
	 */
	public function action_notify_api(): void
	{
		global $topic, $txt, $context;

		theme()->getTemplates()->load('Xml');

		theme()->getLayers()->removeAll();
		$context['sub_template'] = 'generic_xml_buttons';

		// Even with Ajax, guests still can't do this
		if ($this->user->is_guest)
		{
			Txt::load('Errors');
			$context['xml_data'] = [
				'error' => 1,
				'text' => $txt['not_guests']
			];

			return;
		}

		// And members still need the right permissions
		if (!allowedTo('mark_any_notify') || empty($topic) || !$this->_req->hasQuery('sa'))
		{
			Txt::load('Errors');
			$context['xml_data'] = [
				'error' => 1,
				'text' => $txt['cannot_mark_any_notify']
			];

			return;
		}

		// And sessions still matter, so you better have a valid one
		if (checkSession('get', '', false))
		{
			Txt::load('Errors');
			$sa = $this->_req->getQuery('sa', 'trim|strval', '');
			$start = $this->_req->getQuery('start', 'intval', 0);
			$context['xml_data'] = [
				'error' => 1,
				'url' => getUrl('action', ['action' => 'notify', 'sa' => ($sa === 'on' ? 'on' : 'off'), 'topic' => $topic . '.' . $start, '{session_data}']),
			];

			return;
		}

		$this->_toggleTopicNotification();

		// Return the results so the UI can be updated properly
		$sa = $this->_req->getQuery('sa', 'trim|strval', '');
		$start = $this->_req->getQuery('start', 'intval', 0);
		$context['xml_data'] = [
			'text' => $sa === 'on' ? $txt['unnotify'] : $txt['notify'],
			'url' => getUrl('action', ['action' => 'notify', 'sa' => ($sa === 'on' ? 'off' : 'on'), 'topic' => $topic . '.' . $start, '{session_data}', 'api' => '1']),
			'confirm' => $sa === 'on' ? $txt['notification_disable_topic'] : $txt['notification_enable_topic'],
			'mute_text' => $txt['unwatch'],
			'mute_url' => getUrl('action', ['action' => 'notify', 'sa' => 'unmutetopic', 'toggle' => 'on', 'topic' => $topic . '.' . $start, '{session_data}', 'api' => '1'] + (isset($_REQUEST['json']) ? ['json'] : [])),
			'unwatch_text' => $txt['unwatch'],
			'unwatch_url' => getUrl('action', ['action' => 'notify', 'sa' => 'unmutetopic', 'toggle' => 'on', 'topic' => $topic . '.' . $start, '{session_data}', 'api' => '1'] + (isset($_REQUEST['json']) ? ['json'] : [])),
		];
	}

	/**
	 * Turn off/on notification for a particular board.
	 *
	 * What it does:
	 *
	 * - Must be called with a board specified in the URL.
	 * - Only uses the template if no sub action is used. (on/off)
	 * - Requires the mark_notify permission.
	 * - Redirects the user back to the board after it is done.
	 * - Accessed via ?action=notify;sa=notifyboard.
	 *
	 * @uses template_notify_board() sub-template in Notify.template
	 */
	public function action_notifyboard(): ?bool
	{
		global $txt, $board, $context;

		// Api ajax call?
		if ($this->getApi() === 'xml')
		{
			$this->action_notifyboard_api();
			return true;
		}

		// Permissions are an important part of anything ;).
		is_not_guest();
		isAllowedTo('mark_notify');

		// You have to specify a board to turn notifications on!
		if (empty($board))
		{
			throw new Exception('no_board', false);
		}

		// No subaction: find out what to do.
		if (!$this->_req->hasQuery('toggle'))
		{
			// We're gonna need the notify template...
			theme()->getTemplates()->load('Notify');

			// Find out if they have notification set for this board already.
			$context['notification_set'] = hasBoardNotification($this->user->id, $board);

			// Set the template variables...
			$start = $this->_req->getQuery('start', 'intval', 0);
			$context['board_href'] = getUrl('action', ['board' => $board . '.' . $start]);
			$context['start'] = $start;
			$context['page_title'] = $txt['notifications'];
			$context['sub_template'] = 'notify_board';

			return null;
		}

		checkSession('get');

		// Turn notification on/off for this board.
		$this->_toggleBoardNotification();

		// Back to the board!
		$start = $this->_req->getQuery('start', 'intval', 0);
		redirectexit(getUrl('board', ['board' => $board, 'start' => $start]));
	}

	/**
	 * Toggle a board notification on/off
	 */
	private function _toggleBoardNotification($memID = null, $enable = null): void
	{
		global $board;

		// Our board functions are here
		require_once(SUBSDIR . '/Boards.subs.php');

		// Turn notification on/off for this board.
		$isOn = $enable ?? ($this->_req->getQuery('toggle', 'trim|strval', '') === 'on');
		setBoardNotification($memID ?? $this->user->id, $board, $isOn);
	}

	/**
	 * Toggle announcement notification on/off for a member
	 *
	 * @param int $memID The member id
	 * @param bool $enable Whether to enable (true) or disable (false) announcements
	 */
	private function _toggleAnnouncementNewsletters($memID, $enable): void
	{
		require_once(SUBSDIR . '/Members.subs.php');

		// Update the member's notify_announcements setting
		updateMemberData($memID, ['notify_announcements' => (int) $enable]);
	}

	/**
	 * Turn off/on notification for a particular board.
	 *
	 * - Intended for use in XML or JSON calls
	 * - Performs the same actions as action_notifyboard but provides ajax responses
	 */
	public function action_notifyboard_api(): void
	{
		global $txt, $board, $context;

		theme()->getTemplates()->load('Xml');

		theme()->getLayers()->removeAll();
		$context['sub_template'] = 'generic_xml_buttons';

		// Permissions are an important part of anything ;).
		if ($this->user->is_guest)
		{
			Txt::load('Errors');
			$context['xml_data'] = [
				'error' => 1,
				'text' => $txt['not_guests']
			];

			return;
		}

		// Have to have provided the right information
		if (!allowedTo('mark_notify') || empty($board) || !$this->_req->hasQuery('toggle'))
		{
			Txt::load('Errors');
			$context['xml_data'] = [
				'error' => 1,
				'text' => $txt['cannot_mark_notify'],
			];

			return;
		}

		// Sessions are always verified
		if (checkSession('get', '', false))
		{
			Txt::load('Errors');
			$toggle = $this->_req->getQuery('toggle', 'trim|strval', '');
			$start = $this->_req->getQuery('start', 'intval', 0);
			$context['xml_data'] = [
				'error' => 1,
				'url' => getUrl('action', ['action' => 'notify', 'sa' => 'notifyboard', 'toggle' => ($toggle === 'on' ? 'on' : 'off'), 'board' => $board . '.' . $start, '{session_data}']),
			];

			return;
		}

		$this->_toggleBoardNotification();

		$toggle = $this->_req->getQuery('toggle', 'trim|strval', '');
		$start = $this->_req->getQuery('start', 'intval', 0);
		$context['xml_data'] = [
			'text' => $toggle === 'on' ? $txt['unnotify'] : $txt['notify'],
			'url' => getUrl('action', ['action' => 'notify', 'sa' => 'notifyboard', 'toggle' => ($toggle === 'on' ? 'off' : 'on'), 'board' => $board . '.' . $start, '{session_data}', 'api' => '1'] + (isset($_REQUEST['json']) ? ['json'] : [])),
			'confirm' => $toggle === 'on' ? $txt['notification_disable_board'] : $txt['notification_enable_board']
		];
	}

	/**
	 * Turn off/on topic mute state
	 *
	 * What it does:
	 *
	 * - Must be called with a topic specified in the URL.
	 * - The sub-action can be 'on', 'off', or nothing for what to do.
	 * - Upon successful completion of the action will direct the user back to the topic.
	 * - Accessed via ?action=notify;sa=unmutetopic or ?action=notify;sa=mutetopic.
	 */
	public function action_unmutetopic(): void
	{
		global $topic;

		is_not_guest();

		if ($this->getApi() === 'xml')
		{
			$this->action_unmutetopic_api();
			return;
		}

		checkSession('get');

		$this->_toggle_topic_mute();

		// Back to the topic.
		$start = $this->_req->getQuery('start', 'intval', 0);
		redirectexit(getUrl('topic', ['topic' => $topic, 'start' => $start]));
	}

	/**
	 * Toggle a mute topic on/off
	 */
	private function _toggle_topic_mute(): void
	{
		global $topic;

		$toggle = $this->_req->getQuery('toggle', 'trim|strval', '');
		setTopicMute($this->user->id, $topic, $toggle === 'on');
	}

	/**
	 * Turn off/on topic mute state
	 *
	 * - Intended for use in XML or JSON calls
	 */
	public function action_unmutetopic_api(): void
	{
		global $topic, $txt, $context;

		theme()->getTemplates()->load('Xml');

		theme()->getLayers()->removeAll();
		$context['sub_template'] = 'generic_xml_buttons';

		// Sorry, guests just can't do this
		if ($this->user->is_guest)
		{
			Txt::load('Errors');
			$context['xml_data'] = [
				'error' => 1,
				'text' => $txt['not_guests']
			];

			return;
		}

		// Sessions need to be validated
		if (checkSession('get', '', false))
		{
			Txt::load('Errors');
			$toggle = $this->_req->getQuery('toggle', 'trim|strval', '');
			$start = $this->_req->getQuery('start', 'intval', 0);
			$context['xml_data'] = [
				'error' => 1,
				'url' => getUrl('action', ['action' => 'notify', 'sa' => 'unmutetopic', 'toggle' => ($toggle === 'on' ? 'on' : 'off'), 'topic' => $topic . '.' . $start, '{session_data}'])
			];

			return;
		}

		$this->_toggle_topic_mute();

		$toggle = $this->_req->getQuery('toggle', 'trim|strval', '');
		$start = $this->_req->getQuery('start', 'intval', 0);
		$context['xml_data'] = [
			'text' => $toggle === 'on' ? $txt['unmute'] : $txt['mute'],
			'url' => getUrl('action', ['action' => 'notify', 'sa' => 'unmutetopic', 'toggle' => ($toggle === 'on' ? 'off' : 'on'), 'topic' => $topic . '.' . $start, '{session_data}', 'api' => '1'] + (isset($_REQUEST['json']) ? ['json'] : [])),
			'notify_text' => $txt['notify'],
			'notify_url' => getUrl('action', ['action' => 'notify', 'sa' => 'on', 'topic' => $topic . '.' . $start, '{session_data}', 'api' => '1']),
			'notify_confirm' => $txt['notification_enable_topic'],
		];
	}

	/**
	 * Accessed via the unsubscribe link provided in site emails. This will then
	 * unsubscribe the user from a board or a topic (depending on the link) without them
	 * having to log in.
	 */
	public function action_unsubscribe(): bool
	{
		// Looks like we need to unsubscribe someone
		if ($this->_validateUnsubscribeToken($member, $area, $extra))
		{
			$this->_unsubscribeToggle($member, $area, $extra);
			$this->_prepareTemplateMessage($area, $extra, $member['email_address']);

			return true;
		}

		// A default msg that we did something and maybe take a chill?
		$this->_prepareTemplateMessage('default', '', '');

		// Not the proper message it should not happen either
		spamProtection('remind');

		return true;
	}

	/**
	 * Does the actual area unsubscribe toggle
	 *
	 * @param array $member Member info from getBasicMemberData
	 * @param string $area area they want to be removed from
	 * @param string $extra parameters needed for some areas
	 */
	private function _unsubscribeToggle($member, $area, $extra): bool
	{
		global $board, $topic;

		$baseAreas = ['topic', 'board', 'newsletters', 'buddy', 'likemsg', 'mentionmem', 'quotedmem', 'rlikemsg'];

		// Not a base method, so an addon will need to process this
		if (!in_array($area, $baseAreas))
		{
			return $this->_unsubscribeModuleToggle($member, $area, $extra);
		}

		// Force-disable without mutating the request object
		$forceDisable = false;

		switch ($area)
		{
			case 'topic':
				$topic = $extra;
				$this->_toggleTopicNotification($member['id_member'], $forceDisable);
				break;
			case 'board':
				$board = $extra;
				$this->_toggleBoardNotification($member['id_member'], $forceDisable);
				break;
			case 'newsletters':
				$this->_toggleAnnouncementNewsletters($member['id_member'], $forceDisable);
				break;
			case 'buddy':
			case 'likemsg':
			case 'mentionmem':
			case 'quotedmem':
			case 'rlikemsg':
				$this->_setUserEmailNotificationOff($member['id_member'], $area);
				break;
		}

		return true;
	}

	/**
	 * Pass unsubscribe information to the appropriate "addon" mention class/method
	 *
	 * @param array $member Member info from getBasicMemberData
	 * @param string $area area they want to be removed from
	 * @param string $extra parameters needed for some
	 *
	 * @return bool if the $unsubscribe method was called
	 */
	private function _unsubscribeModuleToggle($member, $area, $extra): bool
	{
		$class_name = '\\ElkArte\\Mentions\\MentionType\\Event\\' . ucwords($area);

		if (method_exists($class_name, 'unsubscribe'))
		{
			return (new $class_name)->unsubscribe($member, $area, $extra);
		}

		return false;
	}

	/**
	 * Validates a supplied token and extracts the necessary bits
	 *
	 * What it does:
	 *  - Checks token conforms to a known pattern
	 *  - Checks token is for a known notification type
	 *  - Checks the age of the token
	 *  - Finds the member claimed in the token
	 *  - Runs crypt on member data to validate it matches the supplied hash
	 *
	 * @param array $member Member info from getBasicMemberData
	 * @param string $area area they want to be removed from
	 * @param string $extra parameters needed for some areas
	 * @return bool
	 */
	private function _validateUnsubscribeToken(&$member, &$area, &$extra): bool
	{
		// Token was passed and matches our expected pattern
		$token = $this->_req->getQuery('token', 'trim', '');
		$token = urldecode($token);
		if (empty($token) || preg_match('~^(\d+_[a-zA-Z0-9./]{32,44}_[^)]*)~m', $token, $match) !== 1)
		{
			return false;
		}

		// Load all notification types in the system e.g.buddy, likemsg, etc
		require_once(SUBSDIR . '/ManageFeatures.subs.php');
		$potentialAreas = [];
		$notification_classes = getAvailableNotifications();
		foreach ($notification_classes as $class)
		{
			if ($class::canUse() === false)
			{
				continue;
			}

			$potentialAreas[] = strtolower($class::getType());
		}

		$potentialAreas = array_merge($potentialAreas, ['topic', 'board', 'newsletters']);

		// Expand the token
		[$id_member, $hash, $area, $extra, $time] = explode('_', $match[1]);

		// The area is a known one
		if (!in_array($area, $potentialAreas, true))
		{
			return false;
		}

		// Not so old, 2 weeks is plenty
		if (time() - $time > (60 * 60 * 24 * 14))
		{
			return false;
		}

		// Find the claimed member
		require_once(SUBSDIR . '/Members.subs.php');
		$member = getBasicMemberData((int) $id_member, ['authentication' => true]);
		if (empty($member))
		{
			return false;
		}

		// Validate the token belongs to this member
		require_once(SUBSDIR . '/Notification.subs.php');
		return validateNotifierToken(
			$member['email_address'],
			$member['password_salt'],
			$area . $extra . $time,
			$hash
		);
	}

	/**
	 * Used to disable email notification of a specific mention area
	 *
	 * @param int $memID
	 * @param string $area buddy, likemsg, mentionmem, quotedmem, rlikemsg
	 */
	private function _setUserEmailNotificationOff($memID, $area): void
	{
		require_once(SUBSDIR . '/Profile.subs.php');
		Txt::load('Profile');

		$_POST['notify_submit'] = true;

		foreach (getMemberNotificationsProfile($memID) as $mention => $data)
		{
			foreach ($data['data'] as $type => $method)
			{
				// No email notifications for you
				if ($mention === $area && in_array($type, ['email', 'emaildaily', 'emailweekly']))
				{
					continue;
				}

				// All the rest as it was
				if ($method['enabled'])
				{
					$_POST['notify'][$mention]['status'][] = $method['name'];
				}
			}
		}

		makeNotificationChanges($memID);
	}

	/**
	 * Sets an unsubscribed string for template use
	 *
	 * @param string $area
	 * @param string $extra
	 */
	private function _prepareTemplateMessage($area, $extra, $email): void
	{
		global $txt, $context;

		switch ($area)
		{
			case 'topic':
				require_once(SUBSDIR . '/Topic.subs.php');
				try
				{
					$subject = getSubject((int) $extra);
					$subject = $subject ?? $txt['notify_unsubscribed_generic'];
					$context['unsubscribe_message'] = sprintf($txt['notify_topic_unsubscribed'], $subject, $email);
				}
				catch (Exception)
				{
					$context['unsubscribe_message'] = $txt['notify_default_unsubscribed'];
				}

				break;
			case 'board':
				require_once(SUBSDIR . '/Boards.subs.php');
				$name = boardInfo((int) $extra);
				$name = $name === null ? $txt['notify_unsubscribed_generic'] : $name['name'];
				$context['unsubscribe_message'] = sprintf($txt['notify_board_unsubscribed'], $name, $email);
				break;
			case 'newsletters':
				$context['unsubscribe_message'] = sprintf($txt['notify_announcements_unsubscribed'], $txt['news'], $email);
				break;
			case 'buddy':
			case 'likemsg':
			case 'mentionmem':
			case 'quotedmem':
			case 'rlikemsg':
				Txt::load('Mentions');
				$context['unsubscribe_message'] = sprintf($txt['notify_mention_unsubscribed'], $txt['mentions_type_' . $area], $email);
				break;
			default:
				$context['unsubscribe_message'] = $txt['notify_default_unsubscribed'];
				break;
		}

		theme()->getTemplates()->load('Notify');
		$context['page_title'] = $txt['notifications'];
		$context['sub_template'] = 'notify_unsubscribe';
	}
}
