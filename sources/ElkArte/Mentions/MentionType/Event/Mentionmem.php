<?php

/**
 * Handles the mentioning of members (@member stuff)
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Mentions\MentionType\Event;

use ElkArte\Helper\DataValidator;
use ElkArte\Mentions\Mentioning;
use ElkArte\Mentions\MentionType\AbstractEventBoardAccess;
use ElkArte\Notifications\Notifications;
use ElkArte\Notifications\NotificationsTask;

/**
 * Class Mentionmem
 *
 * Handles the mentioning of members (@ member actions)
 */
class Mentionmem extends AbstractEventBoardAccess
{
	/** {@inheritDoc} */
	protected static $_type = 'mentionmem';

	/** @var int[] List of members mentioned */
	protected $_actually_mentioned = [];

	/**
	 * {@inheritDoc}
	 */
	public static function getEvents($controller)
	{
		$methods = [
			'post' => [
				'prepare_context' => [],
				'before_save_post' => [],
				'after_save_post' => ['msgOptions', 'becomesApproved', 'posterOptions']
			],
			'display' => ['prepare_context' => ['virtual_msg']],
		];

		return $methods[$controller] ?? [];
	}

	/**
	 * {@inheritDoc}
	 */
	public static function getModules($modules)
	{
		$modules['mentions'] = ['post', 'display'];

		return $modules;
	}

	/**
	 * Listener attached to the prepare_context event of the Display controller
	 * used to mark a mention as read.
	 *
	 * @param int $virtual_msg
	 */
	public function display_prepare_context($virtual_msg): void
	{
		global $modSettings, $context;

		// Mark the mention as read if requested
		$mention_id = (int) $this->_request->getRequest('item', 'intval', 0);
		if (isset($_REQUEST['mentionread']) && $mention_id > 0 && !empty($virtual_msg))
		{
			$mentions = new Mentioning(database(), $this->user, new DataValidator(), $modSettings['enabled_mentions']);
			$mentions->markread($mention_id);
		}

		$context['mentions_enabled'] = true;

		$this->_setup_editor();
	}

	/**
	 * Takes care of setting up the editor JavaScript.
	 */
	protected function _setup_editor(): void
	{
		loadCSSFile('jquery.atwho.css');
		loadJavascriptFile(['editor/atwho.min.js', 'editor/mentioning.js'], ['defer' => true]);

		theme()->addInlineJavascript('
			document.addEventListener("DOMContentLoaded", function () {
				all_elk_mentions.forEach(elk_mention => {
					elk_mention.oMention = new elk_mentions(elk_mention.oOptions);
				});
			});
		');
	}

	/**
	 * Listener attached to the prepare_context event of the Post controller.
	 *
	 * @global $_REQUEST
	 */
	public function post_prepare_context(): void
	{
		global $context;

		if (!empty($_REQUEST['uid']))
		{
			$context['member_ids'] = array_unique(array_map('intval', $_REQUEST['uid']));
		}

		$context['mentions_enabled'] = true;
		$this->_setup_editor();
	}

	/**
	 * Listener attached to the before_save_post event of the Post controller.
	 *
	 * @global $_REQUEST
	 * @global $_POST
	 */
	public function post_before_save_post(): void
	{
		if (!empty($_REQUEST['uid']))
		{
			$query_params = [
				'member_ids' => array_unique(array_map('intval', $_REQUEST['uid']))
			];

			require_once(SUBSDIR . '/Members.subs.php');
			$mentioned_members = membersBy('member_ids', $query_params, true);
			$replacements = 0;
			$this->_actually_mentioned = [];
			$message = $this->_request->post->message ?? $_POST['message'];

			foreach ($mentioned_members as $member)
			{
				$message = str_replace('@' . $member['real_name'], '[member=' . $member['id_member'] . ']' . $member['real_name'] . '[/member]', $message, $replacements);

				if ($replacements > 0)
				{
					$this->_actually_mentioned[] = $member['id_member'];
				}
			}

			$this->_request->post->message = $_POST['message'] = $message;
		}
	}

	/**
	 * Listener attached to the after_save_post event of the Post controller.
	 *
	 * @param array $msgOptions
	 * @param bool $becomesApproved
	 * @param array $posterOptions
	 */
	public function post_after_save_post($msgOptions, $becomesApproved, $posterOptions): void
	{
		if (!empty($this->_actually_mentioned))
		{
			$notifier = Notifications::instance();
			$notifier->add(new NotificationsTask(
				'mentionmem',
				$msgOptions['id'],
				$posterOptions['id'],
				['id_members' => $this->_actually_mentioned, 'notifier_data' => $posterOptions, 'subject' => $msgOptions['subject'], 'status' => $becomesApproved
					? 'new'
					: 'unapproved']
			));
		}
	}
}
