<?php

/**
 * Handles all announce topic functionality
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
use ElkArte\Mail\PreparseMail;

/**
 * Used to handle announce topic functionality.
 */
class Announce extends AbstractController
{
	/**
	 * Set up the context for the announcement topic function (action=announce).
	 * This function is called before the flow is redirected to action_selectgroup() or action_send().
	 *
	 * What it does:
	 *
	 * - Checks the topic announcement permissions and loads the announcement template.
	 * - Requires the announce_topic permission.
	 *
	 * @uses the Announce template and Post language file.
	 */
	public function pre_dispatch()
	{
		global $context, $txt, $topic;

		// Permissions and session check
		isAllowedTo('announce_topic');
		validateSession();

		// You need to announce something
		if (empty($topic))
		{
			throw new Exception('topic_gone', false);
		}

		// Language files
		Txt::load('Post');
		theme()->getTemplates()->load('Announce');

		$context['page_title'] = $txt['announce_topic'];
	}

	/**
	 * Default (sub)action for ?action=announce
	 *
	 * @see AbstractController::action_index()
	 */
	public function action_index()
	{
		// Add the sub-action array to dispatch accordingly
		$subActions = [
			'send' => [$this, 'action_send', 'permission' => 'announce_topic'],
			'selectgroup' => [$this, 'action_selectgroup', 'permission' => 'announce_topic'],
		];

		// Set up the action handler
		$action = new Action('announce');
		$subAction = $action->initialize($subActions, 'selectgroup');

		// Call the action
		$action->dispatch($subAction);
	}

	/**
	 * Allow a user to choose the membergroups to send the announcement to.
	 *
	 * What it does:
	 *
	 * - Lets the user select the membergroups that will receive the topic announcement.
	 * - Accessed by action=announce;sa=selectgroup
	 *
	 * @uses Announce template announce sub template
	 */
	public function action_selectgroup(): void
	{
		global $context, $topic, $board_info;

		require_once(SUBSDIR . '/Membergroups.subs.php');
		require_once(SUBSDIR . '/Topic.subs.php');

		// Build a list of groups that can see this board
		$groups = array_merge($board_info['groups'], [1]);
		foreach ($groups as $id => $group)
		{
			$groups[$id] = (int) $group;
		}

		// Prepare for a group selection list in the template
		$context['groups'] = getGroups($groups);

		// Get the subject of the topic we're about to announce.
		$topic_info = getTopicInfo($topic, 'message');
		$context['topic_subject'] = $topic_info['subject'];
		$context['topic_subject'] = censor($context['topic_subject']);

		// Prepare for the template
		$context['move'] = $this->_req->hasQuery('move', true) ? 1 : 0;
		$context['go_back'] = $this->_req->hasQuery('goback', true) ? 1 : 0;
		$context['sub_template'] = 'announce';
	}

	/**
	 * Send the announcement in chunks.
	 *
	 * What it does:
	 *
	 * - Splits the members to be sent a topic announcement into chunks.
	 * - Composes notification messages in all languages needed.
	 * - Does the actual sending of the topic announcements in chunks.
	 * - Calculates an estimate of the percentage items sent.
	 * - Accessed by action=announce;sa=send
	 *
	 * @uses announcement template announcement_send sub template
	 */
	public function action_send(): void
	{
		global $topic, $board, $board_info, $context, $modSettings;

		checkSession();

		$context['start'] = $this->_req->getPost('start', 'intval', 0);
		$groups = array_merge($board_info['groups'], [1]);
		$who = [];

		$_who = $this->_req->hasPost('membergroups')
			? explode(',', (string) $this->_req->getPost('membergroups', 'trim|strval', ''))
			: (array) $this->_req->getPost('who', null, []);

		// Check that at least one membergroup was selected (set from announcement sub template)
		if (empty($_who))
		{
			throw new Exception('no_membergroup_selected');
		}

		// Make sure all membergroups are integers and can access the board of the announcement.
		foreach ($_who as $id => $mg)
		{
			$mg = (int) $mg;
			$who[$id] = in_array($mg, $groups) ? $mg : 0;
		}

		// Get the topic details that we are going to send
		require_once(SUBSDIR . '/Topic.subs.php');
		$topic_info = getTopicInfo($topic, 'message');

		// Prepare an HTML body for email use, does the censoring as well
		$mailPreparse = new PreparseMail();
		$topic_info['body'] = $mailPreparse->preparseHtml($topic_info['body']);
		$topic_info['subject'] = $mailPreparse->preparseSubject($topic_info['subject']);

		// We need this to be able to send emails.
		require_once(SUBSDIR . '/Mail.subs.php');
		require_once(SUBSDIR . '/Members.subs.php');

		// Select the email addresses for this batch.
		$conditions = [
			'activated_status' => 1,
			'member_greater' => $context['start'],
			'group_list' => $who,
			'order_by' => 'id_member',
			'limit' => empty($modSettings['mail_queue']) ? 25 : 100,
		];

		// Have we allowed members to opt out of announcements?
		if (!empty($modSettings['allow_disableAnnounce']))
		{
			$conditions['notify_announcements'] = 1;
		}

		$data = retrieveMemberData($conditions);

		// All members have received mail. Go to the next screen.
		if (empty($data) || $data['member_count'] === 0)
		{
			logAction('announce_topic', ['topic' => $topic], 'user');

			if ($this->_req->hasPost('move', true) && allowedTo('move_any'))
			{
				redirectexit('action=movetopic;topic=' . $topic . '.0' . ($this->_req->hasPost('goback') ? ';goback' : ''));
			}
			elseif ($this->_req->hasPost('goback', true))
			{
				redirectexit(getUrl('topic', ['topic' => $topic, 'start' => 'new', 0 => 'boardseen']) . '#new');
			}
			else
			{
				redirectexit(getUrl('board', ['board' => $board]));
			}
		}

		$this->_send_announcement($data['member_info'], $topic_info);

		// Provide an overall indication of progress, this is not strictly correct
		if ($data['member_count'] < $conditions['limit'])
		{
			$context['percentage_done'] = 100;
		}
		else
		{
			$context['percentage_done'] = round(100 * $context['start'] / $modSettings['latestMember'], 1);
		}

		// Prepare for the template
		$context['move'] = $this->_req->hasPost('move', true) ? 1 : 0;
		$context['go_back'] = $this->_req->hasPost('goback', true) ? 1 : 0;
		$context['membergroups'] = implode(',', $who);
		$context['topic_subject'] = $topic_info['subject'];
		$context['sub_template'] = 'announcement_send';

		// Go back to the correct language for the user ;)
		if (!empty($modSettings['userLanguage']))
		{
			Txt::load('Post');
		}
	}

	/**
	 * Handles the sending of an announcement.
	 *
	 * @param array $member_info - An array of members' data, in particular:
	 *                 - language
	 *                 - id
	 *                 - email
	 * @param array $topic_info - Some basic information about the topic.
	 *                 It must contain:
	 *                  - subject: the subject of the topic
	 *                  - body: the body of the topic
	 * @throws Exception
	 */
	private function _send_announcement($member_info, $topic_info): void
	{
		global $modSettings, $language, $context;

		// Loop through all members that'll receive an announcement in this batch.
		$announcements = [];
		foreach ($member_info as $row)
		{
			$cur_language = empty($row['language']) || empty($modSettings['userLanguage']) ? $language : $row['language'];

			// If the language wasn't defined yet, load it and compose a notification message.
			if (!isset($announcements[$cur_language]))
			{
				$replacements = [
					'TOPICSUBJECT' => $topic_info['subject'],
					'MESSAGE' => $topic_info['body'],
					'TOPICLINK' => getUrl('topic', ['topic' => $topic_info['id_topic'], 'start' => '0', 'subject' => $topic_info['subject']]),
				];

				$emaildata = loadEmailTemplate('new_announcement', $replacements, $cur_language, true);

				$announcements[$cur_language] = [
					'subject' => $emaildata['subject'],
					'body' => $emaildata['body'],
					'recipients' => [],
				];
			}

			$announcements[$cur_language]['recipients'][$row['id']] = $row['email'];
			$context['start'] = $row['id'];
		}

		// For each language send a different mail - low priority...
		foreach ($announcements as $mail)
		{
			sendmail($mail['recipients'], $mail['subject'], $mail['body'], null, null, true, 5);
		}
	}
}
