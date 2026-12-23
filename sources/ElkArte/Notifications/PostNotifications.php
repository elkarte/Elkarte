<?php

/**
 * This deals with sending email notifications to members who have elected to receive them
 * when things happen to a topic, or board, which they have subscribed.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Notifications;

use ElkArte\AbstractModel;
use ElkArte\Languages\Loader;
use ElkArte\Mail\BaseMail;
use ElkArte\Mail\BuildMail;
use ElkArte\Mail\PreparseMail;
use ElkArte\User;
use ElkArte\UserInfo;

/**
 * Sends reply and moderation notifications to subscribed members through email
 * or on-site notifications, including digest batching and board/topic handling.
 *
 * @package ElkArte\Notifications
 */
class PostNotifications extends AbstractModel
{
	/** Notification levels, what the user has selected in profile, **for reference** */
	private const NOTIFY_TYPE_ALL_MESSAGES = 1;
	public const NOTIFY_TYPE_MODERATION_ONLY_IF_STARTED = 2;
	public const NOTIFY_TYPE_ONLY_REPLIES = 3;
	public const NOTIFY_TYPE_NOTHING_AT_ALL = 4;

	/** Notification, **for reference** */
	private const NOTIFY_REPLY = 'reply';
	private const NOTIFY_STICKY = 'sticky';
	private const NOTIFY_LOCK = 'lock';
	private const NOTIFY_UNLOCK = 'unlock';
	private const NOTIFY_REMOVE = 'remove';
	private const NOTIFY_MOVE = 'move';
	private const NOTIFY_MERGE = 'merge';
	private const NOTIFY_SPLIT = 'split';

	/** Notification Regularity, **for reference** */
	private const REGULARITY_NOTHING = 99;
	private const REGULARITY_EMAIL_INSTANTLY = 0;
	public const REGULARITY_EMAIL_FIRST_UNREAD_MSG = 1;
	private const REGULARITY_DAILY_DIGEST = 2;
	private const REGULARITY_WEEKLY_DIGEST = 3;
	private const REGULARITY_ONSITE_FIRST_UNREAD_MSG = 4;

	/** @var int how many emails were sent? */
	protected $sent = 0;

	/** @var array Topic notices handled by a board watch, including suppressed first-unread replies */
	protected $boards = [];

	/** @var string Humm, could it be the current language? */
	protected $current_language = '';

	/**
	 * PostNotifications constructor.
	 */
	public function __construct()
	{
		parent::__construct();

		// Load in dependencies
		require_once(SUBSDIR . '/Maillist.subs.php');
		require_once(SUBSDIR . '/Notification.subs.php');
		require_once(SUBSDIR . '/Mail.subs.php');
	}

	/**
	 * The function automatically finds the subject and its board and then
	 * checks permissions for each member "signed up" for notifications.
	 *
	 * It will not send 'reply' notifications more than once in a row.  It will send new replies to topics on
	 * subscribed boards and/or subscribed (watched) topics.
	 *
	 * @param int[]|int $topics - represents the topics the action is happening to.
	 * @param string $type - can be any of reply, sticky, lock, unlock, remove, move, merge, and split.
	 * An appropriate message will be sent for each.
	 * @param int[]|int $members_only = array() - restrict to only send the notification to this list, otherwise all
	 * @param array $pbe = array() - PBE user_info if this is being run as a result of an email posting
	 * @param int $id_msg = 0 - notify about this message of the topic instead of the latest one, used when
	 * the notifications are sent after the post was made and other posts may have followed it
	 */
	public function sendNotifications($topics, $type, $members_only = [], $pbe = [], $id_msg = 0): void
	{
		global $txt;

		// Can't do it if there are no topics.
		if (empty($topics))
		{
			return;
		}

		// It must be an array - it must!
		if (!is_array($topics))
		{
			$topics = [$topics];
		}

		// I hope we are not sending one of those silly moderation notices
		if ($type !== self::NOTIFY_REPLY && !empty($this->_modSettings['pbe_no_mod_notices']) && $this->isUsingMailList())
		{
			return;
		}

		// Who are we?
		$user_id = $this->_getUserID($pbe);
		$user_language = $this->_getUserLanguage($pbe);

		// Get the subject, body and basic poster details, number of attachments if any
		[$boards_index, $topicData] = getTopicInfos($topics, $type, $id_msg);

		// Nada?
		if (empty($topicData))
		{
			trigger_error('sendNotifications(): topics not found');
		}

		// Just in case they've gone walkies, or were trying to get to something they no longer can
		$topics = array_keys($topicData);
		if (empty($topics))
		{
			return;
		}

		// Insert all of these items into the digest log for those who want notifications later.
		$digest_insert = [];
		foreach ($topicData as $data)
		{
			$digest_insert[] = [$data['topic'], $data['last_id'], $type, (int) $data['exclude']];
		}

		insertLogDigestQueue($digest_insert);

		// Find the members with onsite watch notifications for this topic.
		$this->sendSiteNotifications($user_id, $topicData, $type, $members_only);

		// And the members with onsite watch notifications for the board these replies are on
		if ($type === self::NOTIFY_REPLY)
		{
			$this->sendSiteBoardReplyNotifications($user_id, $topicData, $boards_index, $type, $members_only);
		}

		// Process posts to subscribed boards for those who want them by email, topic watches skip any sent here
		$this->sendBoardTopicNotifications($topicData, $user_id, $boards_index, $type, $members_only);

		// Find the members with watch notifications set for this topic; it will skip any sent via board notifications
		$this->sendTopicNotifications($user_id, $topicData, $type, $members_only);

		if (!empty($this->current_language) && $this->current_language !== $user_language)
		{
			$lang_loader = new Loader(null, $txt, database());
			$lang_loader->load('Post', false);
		}

		// Sent!
		if ($type !== self::NOTIFY_REPLY)
		{
			return;
		}

		if (empty($this->sent))
		{
			return;
		}

		updateLogNotify($user_id, $topics);
	}

	/**
	 * If we are using the mail list functionality
	 *
	 * @return bool
	 */
	public function isUsingMailList(): bool
	{
		return !empty($this->_modSettings['maillist_enabled']) && !empty($this->_modSettings['pbe_post_enabled']);
	}

	/**
	 * The current user, which might be the one posting via email
	 *
	 * @param array $pbe
	 * @return int
	 */
	private function _getUserID($pbe): int
	{
		return (!empty($pbe['user_info']['id']) && !empty($this->_modSettings['maillist_enabled']))
			? (int) $pbe['user_info']['id'] : User::$info->id;
	}

	/**
	 * The language of the poster
	 *
	 * @param array $pbe
	 * @return string
	 */
	private function _getUserLanguage($pbe): string
	{
		return (!empty($pbe['user_info']['language']) && !empty($this->_modSettings['maillist_enabled']))
			? $pbe['user_info']['language'] : User::$info->language;
	}

	/**
	 * Sends a new topic notification to members subscribed to a board
	 *
	 * @param array $topicData the topic in question
	 * @param int $user_id the poster
	 * @param int[] $boards_index the boards the topic(s) are on
	 * @param string $type see Notify Types
	 * @param int|int[] $members_only if only sending to a select list of members
	 */
	public function sendBoardTopicNotifications($topicData, $user_id, $boards_index, $type, $members_only): void
	{
		global $language;

		$maillist = $this->isUsingMailList();

		// Fetch the members with *board* notifications on.
		$boardNotifyData = fetchBoardNotifications($user_id, $boards_index, $type, $members_only);

		// Check each board notification entry against the topic
		foreach ($boardNotifyData as $notifyDatum)
		{
			// For this member/board, loop through the topics and see if we should send it
			foreach ($topicData as $id_topic => $topicDatum)
			{
				// Don't if it is not from the right board
				if ($topicDatum['board'] !== $notifyDatum['id_board'])
				{
					continue;
				}

				// Don't when they want moderation notifications for their topics, and it is not theirs.
				if ($type !== self::NOTIFY_REPLY && $topicDatum['id_member_started'] !== $notifyDatum['id_member']
					&& $notifyDatum['notify_types'] === self::NOTIFY_TYPE_MODERATION_ONLY_IF_STARTED)
				{
					continue;
				}

				// Don't if they have unwatched this topic
				if ($this->_isTopicUnwatched($notifyDatum['id_member'], $id_topic))
				{
					continue;
				}

				// Don't if they don't have notification or board permissions
				$email_perm = true;
				if (!validateNotificationAccess($notifyDatum, $maillist, $email_perm))
				{
					continue;
				}

				$first_unread = $type === self::NOTIFY_REPLY
					&& $notifyDatum['notify_regularity'] === self::REGULARITY_EMAIL_FIRST_UNREAD_MSG;
				if ($first_unread)
				{
					// A topic watch must respect the same unread window as its board watch.
					$this->boards[$notifyDatum['id_member']][$id_topic] = 1;
					if (!empty($notifyDatum['sent']))
					{
						continue;
					}

					$notifyDatum['sent'] = 1;
					if (!$this->claimFirstUnreadBoardNotification($notifyDatum['id_member'], $notifyDatum['id_board']))
					{
						continue;
					}
				}

				$needed_language = empty($notifyDatum['lngfile']) || empty($this->_modSettings['userLanguage']) ? $language : $notifyDatum['lngfile'];
				$this->_checkLanguage($needed_language);

				// Set the mail template
				$message_type = $this->setMessageTemplate($type, $notifyDatum);

				// Set the replacement values for the template
				$replacements = $this->setTemplateReplacements($topicDatum, $notifyDatum, $id_topic, $type, 'board');

				// Give them a way to add in their own replacements
				call_integration_hook('integrate_notification_replacements', [&$replacements, $notifyDatum, $type, $this->current_language]);

				// Send moderation notices, immediate emails, and claimed first-unread emails.
				if ($type !== self::NOTIFY_REPLY || empty($notifyDatum['notify_regularity']) || $first_unread || empty($notifyDatum['sent']))
				{
					// If they have PBE access, and it is on ... use those templates.
					$template = ($maillist && $email_perm && $type === self::NOTIFY_REPLY && $this->canSendPostBody($notifyDatum) ? 'pbe_' : '') . $message_type;
					$emaildata = loadEmailTemplate($template, $replacements, $needed_language, true);

					$sendMail = new BuildMail();
					$sendMail->setLanguage($needed_language);
					$sendMail->setEmailReplacements($replacements);

					// If using the maillist functions, we adjust who this is coming from
					if ($maillist && $email_perm && $type === self::NOTIFY_REPLY && $this->canSendPostBody($notifyDatum))
					{
						$email_from = $this->_getEmailFrom($topicDatum);
						$from_wrapper = $this->_getFromWrapper();

						$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], $email_from, 'm' . $topicDatum['last_id'], true, 3, false, $from_wrapper, $id_topic);
					}
					else
					{
						$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], null, 'm' . $topicDatum['last_id'], true);
					}

					// Make a note that this member was sent this topic
					$this->sent++;
					$this->boards[$notifyDatum['id_member']][$id_topic] = 1;
				}
			}
		}
	}

	/**
	 * Claim the board's first-unread notification before another reply can send it.
	 */
	private function claimFirstUnreadBoardNotification(int $member, int $board): bool
	{
		$result = database()->query('', '
			UPDATE {db_prefix}log_notify
			SET sent = 1
			WHERE id_member = {int:member}
				AND id_board = {int:board}
				AND sent = 0',
			['member' => $member, 'board' => $board]
		);

		return $result->affected_rows() > 0;
	}

	/**
	 * Checks if the language in use is what the user needs and if not, loads the right one
	 *
	 * @param string $needed_language
	 * @uses Post language file
	 */
	private function _checkLanguage($needed_language): void
	{
		global $txt;

		if (empty($this->current_language) || $this->current_language !== $needed_language)
		{
			$lang_loader = new Loader($needed_language, $txt, database());
			$lang_loader->load('Post', false);
			$this->current_language = $needed_language;
		}
	}

	/**
	 * Returns the string of the email template to use, like notification_reply_body
	 * pbe variants are appended back in the main flow
	 *
	 * @param string $type
	 * @param array $notifyDatum
	 * @return string
	 */
	private function setMessageTemplate($type, $notifyDatum): string
	{
		$message_type = 'notification_' . $type;

		if ($type === self::NOTIFY_REPLY)
		{
			if (!empty($notifyDatum['notify_send_body']) && $this->canSendPostBody($notifyDatum))
			{
				$message_type .= '_body';
			}

			if (!empty($notifyDatum['notify_regularity']))
			{
				$message_type .= '_once';
			}
		}

		return $message_type;
	}

	/**
	 * Creates the replacement strings for use in email templates
	 * Will run this parsebbc if HTML is set
	 *
	 * @param array $topicDatum
	 * @param array $notifyDatum
	 * @param int $id id of the topic/message
	 * @param string $type one of the TYPE constants
	 * @param string $area topic or board, defines the unsubscribe link
	 * @return array
	 */
	private function setTemplateReplacements($topicDatum, $notifyDatum, $id, $type = 'reply', $area = 'topic'): array
	{
		global $scripturl, $txt, $modSettings;

		$mailPreparse = new PreparseMail();

		// Set the replacement values for the template
		$replacements = [
			'TOPICSUBJECT' => $mailPreparse->preparseSubject($topicDatum['subject']),
			'POSTERNAME' => un_htmlspecialchars($topicDatum['name']),
			'SIGNATURE' => $mailPreparse->preparseSignature($topicDatum['signature']),
			'BOARDNAME' => $notifyDatum['board_name'],
			'SUBSCRIPTION' => $txt['topic'],
		];

		// Notification due to a board or topic subscription, we provide a proper no más correo no deseado link
		if ($area === 'board')
		{
			$replacements['SUBSCRIPTION'] = $txt['board'];
			$replacements['UNSUBSCRIBELINK'] = replaceBasicActionUrl('{script_url}?action=notify;sa=unsubscribe;token=' .
				getNotifierToken($notifyDatum['id_member'], $notifyDatum['email_address'], $notifyDatum['password_salt'], 'board', $topicDatum['board']));
		}
		else
		{
			$replacements['UNSUBSCRIBELINK'] = replaceBasicActionUrl('{script_url}?action=notify;sa=unsubscribe;token=' .
				getNotifierToken($notifyDatum['id_member'], $notifyDatum['email_address'], $notifyDatum['password_salt'], 'topic', $notifyDatum['id_topic']));
		}

		// New topic or a reply
		if (!empty($topicDatum['last_id']))
		{
			$replacements['TOPICLINK'] = $scripturl . '?topic=' . $id . '.msg' . $topicDatum['last_id'] . '#msg' . $topicDatum['last_id'];
			$replacements['TOPICLINKNEW'] = $scripturl . '?topic=' . $id . '.new;topicseen#new';
		}
		else
		{
			$replacements['TOPICLINK'] = $scripturl . '?topic=' . $id . '.new#new';
			$replacements['TOPICLINKNEW'] = $scripturl . '?topic=' . $id . '.new#new';
		}

		// If removed, no sense in sending links that point to nothing
		if ($type === 'remove')
		{
			unset($replacements['TOPICLINK'], $replacements['UNSUBSCRIBELINK']);
		}

		// Do they want the body of the message sent too?
		if ($type === self::NOTIFY_REPLY && $this->canSendPostBody($notifyDatum))
		{
			$body = $topicDatum['body'];

			// Any attachments? if so, let's make a big deal about them!
			if (!empty($topicDatum['attachments']) && !empty($modSettings['attachmentShowImages']) && !empty($modSettings['attachmentThumbnails']))
			{
				$id_thumbs = explode(',', $topicDatum['thumbs']);
				$filtered = array_values(array_filter($id_thumbs));
				$body .= "\n\n";

				// Add a thumbnail image url (not linked) for each image attachment
				foreach ($filtered as $id_thumb)
				{
					$body .= '<img src="' . $scripturl . '?action=dlattach;topic=' . $topicDatum['topic'] . ';attach=' . $id_thumb . ';image" alt="' . $txt['ila_opt_size_thumb'] . '" /> ';
				}

				$body .= "\n\n" . sprintf($txt['message_attachments'], $topicDatum['attachments'], $replacements['TOPICLINK']);
			}

			$replacements['MESSAGE'] = $mailPreparse->preparseHtml($body);
		}

		return $replacements;
	}

	/**
	 * Returns if we are to send the post-text/body in the email
	 *
	 * @param array $data
	 * @return bool
	 */
	private function canSendPostBody($data): bool
	{
		if (empty($data['notify_send_body']))
		{
			return false;
		}

		if ($this->isUsingMailList())
		{
			return true;
		}

		return empty($this->_modSettings['disallow_sendBody']);
	}

	/**
	 * Who the email envelope is from which depends on the mode set
	 *
	 * @param array $topicDatum
	 * @return string
	 */
	private function _getEmailFrom($topicDatum): string
	{
		global $mbname;

		// In group mode the mail is from the poster
		if (!empty($this->_modSettings['maillist_group_mode']))
		{
			return un_htmlspecialchars($topicDatum['name'] ?? 'N/A');
		}

		// Otherwise in maillist mode, it is from the site
		if (!empty($this->_modSettings['maillist_sitename']))
		{
			return un_htmlspecialchars($this->_modSettings['maillist_sitename']);
		}

		// Fallback to the forum name
		return $mbname;
	}

	/**
	 * The actual sender of the email needs to be correct, or it will bounce
	 *
	 * @return string
	 */
	private function _getFromWrapper(): string
	{
		return BaseMail::getFromAddress();
	}

	/**
	 * Sends onsite notifications for watched topics with activity
	 *
	 * @param int $user_id the poster
	 * @param array $topicData new replies topic data
	 * @param string $type see Notify Types
	 * @param int[] $members_only if only sending to a select list of members
	 */
	public function sendSiteNotifications($user_id, $topicData, $type, $members_only): void
	{
		// Find the members with watch notifications set for these topics.
		$topics = array_keys($topicData);
		$topicNotifications = fetchTopicNotifications($user_id, $topics, $type, $members_only, 'onsite');
		$notifier = Notifications::instance();
		foreach ($topicNotifications as $notifyDatum)
		{
			// Don't do the ones that are interested in only their own topic moderation events when it is not their topic
			if ($type !== self::NOTIFY_REPLY && $notifyDatum['id_member'] !== $notifyDatum['id_member_started']
				&& $notifyDatum['notify_types'] === self::NOTIFY_TYPE_MODERATION_ONLY_IF_STARTED)
			{
				continue;
			}

			// Notify just once
			if (empty($notifyDatum['sent']))
			{
				// The topic notice also consumes the first unread reply for a watched board.
				if ($type === self::NOTIFY_REPLY && $notifyDatum['board_watch']
					&& ($this->_isTopicUnwatched($notifyDatum['id_member'], $notifyDatum['id_topic'])
						|| !$this->claimFirstUnreadBoardNotification($notifyDatum['id_member'], $notifyDatum['id_board'])))
				{
					continue;
				}

				$status = 'new';
				$topicDetails = $topicData[$notifyDatum['id_topic']];

				$notifier->add(new NotificationsTask(
					'watchedtopic',
					$topicDetails['last_id'],
					$user_id,
					['id_members' => $notifyDatum['id_member'], 'notifier_data' => $notifyDatum, 'status' => $status, 'subject' => $topicDetails['subject']]
				));

				$this->sent++;
			}
		}
	}

	/**
	 * Sends onsite notifications to members watching a board when a reply is made to one of its topics
	 *
	 * @param int $user_id the poster
	 * @param array $topicData new replies topic data
	 * @param int[] $boards_index the boards the topics are on
	 * @param string $type see Notify Types
	 * @param int[] $members_only if only sending to a select list of members
	 */
	public function sendSiteBoardReplyNotifications($user_id, $topicData, $boards_index, $type, $members_only): void
	{
		$boardNotifyData = fetchBoardNotifications($user_id, $boards_index, $type, $members_only, 'onsite');
		$notifier = Notifications::instance();

		foreach ($boardNotifyData as $notifyDatum)
		{
			// First unread only, they have not read the board since the last notice
			if (!empty($notifyDatum['sent']))
			{
				continue;
			}

			foreach ($topicData as $id_topic => $topicDetails)
			{
				if ($topicDetails['board'] !== $notifyDatum['id_board'])
				{
					continue;
				}

				if ($this->_isTopicUnwatched($notifyDatum['id_member'], $id_topic))
				{
					continue;
				}

				if (!$this->claimFirstUnreadBoardNotification($notifyDatum['id_member'], $notifyDatum['id_board']))
				{
					break;
				}

				$notifier->add(new NotificationsTask(
					'watchedboard',
					$topicDetails['last_id'],
					$user_id,
					['id_members' => $notifyDatum['id_member'], 'notifier_data' => $notifyDatum, 'status' => 'new', 'subject' => $topicDetails['subject']]
				));

				break;
			}
		}
	}

	/**
	 * Sends reply notifications to topics with new replies on watched topics
	 *
	 * @param int $user_id the poster
	 * @param array $topicData new replies topic data
	 * @param string $type see Notify Types
	 * @param int[] $members_only if only sending to a select list of members
	 */
	public function sendTopicNotifications($user_id, $topicData, $type, $members_only): void
	{
		global $language;

		$maillist = $this->isUsingMailList();

		// Find the members with watch notifications set for these topics.
		$topics = array_keys($topicData);
		$topicNotifications = fetchTopicNotifications($user_id, $topics, $type, $members_only);
		foreach ($topicNotifications as $notifyDatum)
		{
			// Skip topics already handled by a board watch.
			if (isset($this->boards[$notifyDatum['id_member']][$notifyDatum['id_topic']]))
			{
				continue;
			}

			// Don't do the ones that are interested in only their own topic moderation events when it is not their topic
			if ($type !== self::NOTIFY_REPLY && $notifyDatum['id_member'] !== $notifyDatum['id_member_started']
				&& $notifyDatum['notify_types'] === self::NOTIFY_TYPE_MODERATION_ONLY_IF_STARTED)
			{
				continue;
			}

			// Don't if they don't have notification permissions
			$email_perm = true;
			if (!validateNotificationAccess($notifyDatum, $maillist, $email_perm))
			{
				continue;
			}

			$needed_language = empty($notifyDatum['lngfile']) || empty($this->_modSettings['userLanguage']) ? $language : $notifyDatum['lngfile'];
			$this->_checkLanguage($needed_language);

			$message_type = $this->setMessageTemplate($type, $notifyDatum);
			$topicDatum = $topicData[$notifyDatum['id_topic']];
			$replacements = $this->setTemplateReplacements($topicDatum, $notifyDatum, $notifyDatum['id_topic'], $type);

			// Send it if a moderation notice, or they want everything, or it has not been sent (first new message)
			if ($type !== self::NOTIFY_REPLY || empty($notifyDatum['notify_regularity']) || empty($notifyDatum['sent']))
			{
				// Use the pbe template when appropriate
				$template = ($maillist && $email_perm && $type === self::NOTIFY_REPLY && $this->canSendPostBody($notifyDatum) ? 'pbe_' : '') . $message_type;
				$emaildata = loadEmailTemplate($template, $replacements, $needed_language, true);

				$sendMail = new BuildMail();
				$sendMail->setLanguage($needed_language);
				$sendMail->setEmailReplacements($replacements);

				// Using the maillist functions? Then adjust the wrapper
				if ($maillist && $email_perm && $type === self::NOTIFY_REPLY && !empty($notifyDatum['notify_send_body']))
				{
					// Set from name based on group or maillist mode
					$email_from = $this->_getEmailFrom($topicDatum);
					$from_wrapper = $this->_getFromWrapper();

					$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], $email_from, 'm' . $topicDatum['last_id'], true, 3, false, $from_wrapper, $notifyDatum['id_topic']);
				}
				else
				{
					$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], null, 'm' . $topicDatum['last_id'], true);
				}

				$this->sent++;
			}
		}
	}

	/**
	 * Notifies members who have requested notification for new topics posted on a board of said posts.
	 *
	 * What it does:
	 * - Receives data on the topics to send out notifications to the passed in array.
	 * - Only sends notifications to those who can *currently* see the topic.  It doesn't matter if they
	 * could when they requested notification.
	 *  Loads the Post language file multiple times for each language if the userLanguage setting is set.
	 *
	 * @param array $topicData
	 */
	public function sendBoardNotifications(&$topicData): void
	{
		global $txt;

		// Do we have one or lots of topics?
		if (isset($topicData['body']))
		{
			$topicData = [$topicData];
		}

		// Find out what boards we have... and clear out any rubbish!
		$boards = [];
		foreach ($topicData as $key => $topic)
		{
			if (!empty($topic['board']))
			{
				$boards[$topic['board']][] = $key;
			}
			else
			{
				unset($topic[$key]);
			}
		}

		// Just the board numbers.
		$board_index = array_unique(array_keys($boards));
		if (empty($board_index))
		{
			return;
		}

		// Yea, we need to add this to the digest queue.
		$digest_insert = [];
		foreach ($topicData as $data)
		{
			$digest_insert[] = [$data['topic'], $data['msg'], 'topic', User::$info->id];
		}
		insertLogDigestQueue($digest_insert);

		// Find the members with onsite watch notifications for this topic.
		$this->sendSiteBoardNotifications($topicData, $board_index, $boards);

		// Now the ones who want it via Email
		$this->sendEmailBoardNotifications($topicData, $board_index, $boards);

		$lang_loader = new Loader(null, $txt, database());
		$lang_loader->load('index', false);

		// Sent!
		updateLogNotify(User::$info->id, $board_index, true);
	}

	/**
	 * @param $topicData
	 * @param $board_index
	 * @param $boards
	 * @return void
	 */
	public function sendSiteBoardNotifications($topicData, $board_index, $boards): void
	{
		// Find the members with onsite notifications set for these boards.
		$boardNotifyData = fetchBoardNotifications(User::$info->id, $board_index, 'reply', [], 'onsite');
		$notifier = Notifications::instance();

		foreach ($boardNotifyData as $notifyDatum)
		{
			$email_perm = true;

			// Not allowed to see that board?
			if (!validateNotificationAccess($notifyDatum, false, $email_perm))
			{
				continue;
			}

			// Something to do?
			if (empty($boards[$notifyDatum['id_board']]))
			{
				continue;
			}

			// For each message we need to send (from this board to this member)
			foreach ($boards[$notifyDatum['id_board']] as $key)
			{
				// Don't notify the guy who started the topic!
				if ($topicData[$key]['poster'] === $notifyDatum['id_member'])
				{
					continue;
				}

				// Don't notify if the member unwatched this topic
				$id_topic = $topicData[$key]['topic'] ?? $topicData[$key]['id_topic'] ?? 0;
				if (!empty($id_topic) && $this->_isTopicUnwatched($notifyDatum['id_member'], $id_topic))
				{
					continue;
				}

				$status = 'new';
				$notifier->add(new NotificationsTask(
					'watchedboard',
					$topicData[$key]['msg'],
					$topicData[$key]['poster'],
					['id_members' => $notifyDatum['id_member'], 'notifier_data' => $notifyDatum, 'status' => $status, 'subject' => $topicData[$key]['subject']]
				));
			}
		}
	}

	/**
	 * Sends email notifications to users subscribed to specified boards when new topics or replies are made.
	 *
	 * @param array $topicData An associative array containing information about the topics or posts being notified about.
	 * @param array $board_index An indexed array containing the list of board IDs that are being checked for notifications.
	 * @param array $boards A multidimensional array mapping board IDs to lists of topics or posts that require notifications.
	 * @return void
	 */
	public function sendEmailBoardNotifications($topicData, $board_index, $boards): void
	{
		global $language, $txt;

		$maillist = $this->isUsingMailList();

		// Find the members with email notification on for these boards.
		$boardNotifyData = fetchBoardNotifications(User::$info->id, $board_index, 'reply', []);
		foreach ($boardNotifyData as $notifyDatum)
		{
			// No access, no notification, easy
			$email_perm = true;
			if (!validateNotificationAccess($notifyDatum, $maillist, $email_perm))
			{
				continue;
			}

			$langloaded = empty($notifyDatum['lngfile']) || empty($this->_modSettings['userLanguage']) ? $language : $notifyDatum['lngfile'];
			$lang_loader = new Loader($langloaded, $txt, database());
			$lang_loader->load('index', false);

			// Now loop through all the notifications to send for this board.
			if (empty($boards[$notifyDatum['id_board']]))
			{
				continue;
			}

			$sentOnceAlready = false;

			// For each message we need to send (from this board to this member)
			foreach ($boards[$notifyDatum['id_board']] as $key)
			{
				// Don't notify the guy who started the topic!
				// @todo In this case actually send them a "it's approved hooray" email :P
				if ($topicData[$key]['poster'] === $notifyDatum['id_member'])
				{
					continue;
				}

				// Don't notify if the member unwatched this topic
				$id_topic = $topicData[$key]['topic'] ?? $topicData[$key]['id_topic'] ?? 0;
				if (!empty($id_topic) && $this->_isTopicUnwatched($notifyDatum['id_member'], $id_topic))
				{
					continue;
				}

				// Set the string for adding the body to the message if a user wants it.
				$replacements = $this->setTemplateReplacements($topicData[$key], $notifyDatum, $topicData[$key]['topic'], 'reply', 'board');

				// Figure out which email to send
				$email_type = $this->setBoardTemplate($notifyDatum, $sentOnceAlready);
				if (!empty($email_type))
				{
					$use_pbe = $maillist && $email_perm && $this->canSendPostBody($notifyDatum);
					$template = ($use_pbe ? 'pbe_' : '') . $email_type;
					$emaildata = loadEmailTemplate($template, $replacements, $langloaded, true);

					$sendMail = new BuildMail();
					$sendMail->setLanguage($langloaded);
					$sendMail->setEmailReplacements($replacements);

					if ($use_pbe)
					{
						// Add in the from wrapper and trigger sendmail to add in a security key
						$email_from = $this->_getEmailFrom($topicData[$key]);
						$from_wrapper = $this->_getFromWrapper();

						$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], $email_from, 't' . $topicData[$key]['topic'], true, 3, false, $from_wrapper, $topicData[$key]['topic']);
					}
					else
					{
						$sendMail->buildEmail($notifyDatum['email_address'], $emaildata['subject'], $emaildata['body'], null, null, true);
					}
				}

				$sentOnceAlready = true;
			}
		}
	}

	/**
	 * Returns the string of the email template to use, similar to setMessageTemplate but for
	 * new topics on boards
	 *
	 * PBE variants are appended back in the main flow
	 *
	 * @param array $data
	 * @param bool $sentOnceAlready
	 * @return string
	 */
	public function setBoardTemplate($data, $sentOnceAlready): string
	{
		$email_type = '';

		if (!empty($data['notify_regularity']) && !$sentOnceAlready && empty($data['sent']))
		{
			$email_type = 'notify_boards_once';
		}
		elseif (empty($data['notify_regularity']))
		{
			$email_type = 'notify_boards';
		}

		if (!empty($email_type))
		{
			$email_type .= $this->canSendPostBody($data) ? '_body' : '';
		}

		return $email_type;
	}

	/**
	 * Dispatch notifications for newly approved replies using the original poster.
	 *
	 * @param array $topicData Replies grouped by topic, each containing its message ID.
	 */
	public function sendApprovalNotifications($topicData): void
	{
		global $language, $txt;

		if (!is_array($topicData) || empty($topicData))
		{
			return;
		}

		$messages = [];
		foreach ($topicData as $replies)
		{
			foreach ($replies as $reply)
			{
				$messages[] = (int) $reply['id'];
			}
		}

		if (empty($messages))
		{
			return;
		}

		$request = database()->fetchQuery('
			SELECT m.id_msg, m.id_topic, m.id_member, COALESCE(mem.real_name, m.poster_name) AS poster_name, mem.lngfile
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic AND t.approved = 1)
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			WHERE m.id_msg IN ({array_int:messages})
				AND m.approved = 1
				AND m.id_msg != t.id_first_msg
			ORDER BY m.id_msg',
			['messages' => $messages]
		);
		$replies = $request->fetch_all();
		$request->free_result();

		$previous_user = User::$info;
		$previous_txt = $txt;
		try
		{
			foreach ($replies as $reply)
			{
				$topic = (int) $reply['id_topic'];
				$message = (int) $reply['id_msg'];
				$poster = new UserInfo([
					'id' => (int) $reply['id_member'],
					'name' => $reply['poster_name'],
					'language' => empty($this->_modSettings['userLanguage']) || empty($reply['lngfile']) ? $language : $reply['lngfile'],
					'is_guest' => empty($reply['id_member']),
				]);

				if (!queuePostNotification(PostNotificationQueue::TYPE_REPLY, $topic, $message, $poster))
				{
					User::$info = $poster;
					(new self())->sendNotifications($topic, self::NOTIFY_REPLY, [], [], $message);
				}
			}
		}
		finally
		{
			User::$info = $previous_user;
			$txt = $previous_txt;
		}
	}

	/**
	 * Check if a member has unwatched a specific topic.
	 *
	 * @param int $id_member
	 * @param int $id_topic
	 * @return bool
	 */
	protected function _isTopicUnwatched($id_member, $id_topic): bool
	{
		static $unwatched_cache = [];

		if (!isset($unwatched_cache[$id_member][$id_topic]))
		{
			$db = database();
			$request = $db->fetchQuery('
				SELECT
					unwatched
				FROM {db_prefix}log_topics
				WHERE id_member = {int:id_member}
					AND id_topic = {int:id_topic}
				LIMIT 1',
				[
					'id_member' => (int) $id_member,
					'id_topic' => (int) $id_topic,
				]
			);

			$unwatched = false;
			if ($request->hasResults())
			{
				$row = $request->fetch_assoc();
				if (is_array($row) && isset($row['unwatched']))
				{
					$unwatched = (int) $row['unwatched'] === 1;
				}
			}
			$request->free_result();

			$unwatched_cache[$id_member][$id_topic] = $unwatched;
		}

		return $unwatched_cache[$id_member][$id_topic];
	}
}
