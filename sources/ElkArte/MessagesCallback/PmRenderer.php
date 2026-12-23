<?php

/**
 * Part of the files dealing with preparing the content for display posts
 * via callbacks (Display, PM, Search).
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

namespace ElkArte\MessagesCallback;

use ElkArte\Helper\ValuesContainer;
use ElkArte\Member;
use ElkArte\MembersList;
use ElkArte\MessagesCallback\BodyParser\BodyParserInterface;

/**
 * PmRenderer
 *
 * Used by the \ElkArte\PersonalMessage\PersonalMessage to prepare both the subjects (for
 * the list of messages in the index) and the bodies of the PMs.
 */
class PmRenderer extends Renderer
{
	/** @var string The hook name for the before prepare PM context hook. */
	public const BEFORE_PREPARE_HOOK = 'integrate_before_prepare_pm_context';

	/** @var string The hook name for the after prepare PM context hook. */
	public const CONTEXT_HOOK = 'integrate_prepare_pm_context';

	/**
	 * Array of selected personal messages
	 *
	 * @var int[]
	 */
	protected $_temp_pm_selected;

	/**
	 * {@inheritDoc}
	 */
	public function __construct($request, $user, BodyParserInterface $bodyParser, ?ValuesContainer $opt = null)
	{
		parent::__construct($request, $user, $bodyParser, $opt);
		$this->_idx_mapper = new ValuesContainer([
			'id_msg' => 'id_pm',
			'id_member' => 'id_member_from',
			'name' => 'from_name',
			'time' => 'msgtime',
		]);

		$this->_temp_pm_selected = $_SESSION['pm_selected'] ?? [];
		$_SESSION['pm_selected'] = [];
	}

	/**
	 * {@inheritDoc}
	 */
	protected function _setupPermissions()
	{
	}

	/**
	 * {@inheritDoc}
	 */
	protected function _adjustGuestContext($member_context)
	{
		global $context;

		MembersList::loadGuest();
		parent::_adjustGuestContext($member_context);

		// Sometimes the forum sends messages itself (Warnings are an example)
		// in this case don't label it from a guest.
		if ($this->_this_message['from_name'] === $context['forum_name'])
		{
			$member_context['group'] = '';
		}

		$member_context['email'] = '';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function _adjustAllMembers($member_context)
	{
		global $context;

		$member_context['show_profile_buttons'] = (!empty($member_context['can_view_profile'])
			|| (!empty($member_context['website']['url']) && !isset($context['disabled_fields']['website']))
			|| $member_context['show_email']
			|| $context['can_send_pm']);
	}

	/**
	 * {@inheritDoc}
	 */
	protected function _buildOutputArray()
	{
		global $context, $modSettings, $scripturl, $txt;

		$id_pm = $this->_this_message['id_pm'];

		$output = parent::_buildOutputArray();

		// A sender without a member row (the forum itself sending a warning, a deleted
		// member, etc.) has to be built from the name stored with the PM.  Otherwise the
		// generic "guest" member loaded by _adjustGuestContext() is used and the stored
		// name is lost, so warnings appear to come from "Guest".
		if ((int) $this->_this_message[$this->_idx_mapper->id_member] === 0)
		{
			$from_name = isset($this->_this_message['from_name']) && $this->_this_message['from_name'] !== ''
				? $this->_this_message['from_name']
				: $txt['guest_title'];

			$output['member'] = [
				'id' => 0,
				'name' => $from_name,
				'link' => $from_name,
				// Sometimes the forum sends messages itself (warnings are an example),
				// in this case don't label it as coming from a guest.
				'group' => $from_name === $context['forum_name'] ? '' : $txt['guest_title'],
				'email' => '',
				'show_email' => false,
				'is_guest' => true,
				'show_profile_buttons' => false,
			];
		}
		// Not a Member ValuesContainer.  Check if this was a subject listing and the data in that request
		elseif (!$output['member'] instanceof Member && isset($this->_this_message['not_guest']))
		{
			$output['member'] = [
				'id' => $this->_this_message['id_member_from'],
				'name' => $this->_this_message['from_name'],
				'link' => $this->_this_message['not_guest'] ? '<a href="' . $scripturl . '?action=profile;u=' . $this->_this_message['id_member_from'] . '">' . $this->_this_message['from_name'] . '</a>' : $this->_this_message['from_name'],
				'is_guest' => (int) $this->_this_message['not_guest'] === 0,
			];
		}

		$output += [
			'recipients' => $this->_options->recipients[$id_pm],
			'number_recipients' => count($this->_options->recipients[$id_pm]['to']),
			'labels' => &$context['message_labels'][$id_pm],
			'fully_labeled' => count($context['message_labels'][$id_pm]) === count($context['labels']),
			'is_replied_to' => &$context['message_replied'][$id_pm],
			'is_unread' => &$context['message_unread'][$id_pm],
			'is_selected' => !empty($this->_temp_pm_selected) && in_array($id_pm, $this->_temp_pm_selected),
			'is_message_author' => (int) $this->_this_message['id_member_from'] === (int) $this->user->id,
			'can_report' => !empty($modSettings['enableReportPM']),
		];

		// Or give / take karma for a PM
		if (!empty($output['member']['karma']['allow']))
		{
			$output['member']['karma'] += [
				'applaud_url' => getUrl('action', ['action' => 'karma', 'sa' => 'applaud', 'uid' => $output['member']['id'], 'f' => $context['folder'], 'start' => $context['start'], 'pm' => $output['id'], '{session_data}'] + ($context['current_label_id'] != -1 ? ['l' => $context['current_label_id']] : [])),
				'smite_url' => getUrl('action', ['action' => 'karma', 'sa' => 'smite', 'uid' => $output['member']['id'], 'f' => $context['folder'], 'start' => $context['start'], 'pm' => $output['id'], '{session_data}'] + ($context['current_label_id'] != -1 ? ['l' => $context['current_label_id']] : [])),
			];
		}

		// Build the PM buttons, like reply, report, etc.
		$output += $this->_buildPmButtons($output);

		return $output;
	}

	/**
	 * Generates a PM button array suitable for consumption by template_button_strip
	 *
	 * @param $output
	 * @return array
	 */
	protected function _buildPmButtons($output): array
	{
		global $context, $txt;

		$pmButtons = [
			// Show reply buttons if you have the permission to send PMs.
			// Is there than more than one recipient you can reply to?
			'reply_all_button' => [
				'text' => 'reply_to_all',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'send', 'f' => $context['folder'], 'pmsg' => $output['id'], 'quote' => '', 'u' => 'all']) . ($context['current_label_id'] != -1 ? ';l=' . $context['current_label_id'] : ''),
				'class' => 'reply_all_button',
				'icon' => 'comments',
				'enabled' => !$output['member']['is_guest'] && $output['number_recipients'] > 1 && $context['can_send_pm'],
			],
			// Reply, Quote
			'reply_button' => [
				'text' => 'reply',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'send', 'f' => $context['folder'], 'pmsg' => $output['id'], 'u' => $output['member']['id']]) . ($context['current_label_id'] != -1 ? ';l=' . $context['current_label_id'] : ''),
				'class' => 'reply_button',
				'icon' => 'modify',
				'enabled' => !$output['member']['is_guest'] && $context['can_send_pm'],
			],
			'quote_button' => [
				'text' => 'quote',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'send', 'f' => $context['folder'], 'pmsg' => $output['id'], 'quote' => '']) . ($context['current_label_id'] != -1 ? ';l=' . $context['current_label_id'] : '') . ($context['folder'] === 'sent' ? '' : ';u=' . $output['member']['id']),
				'class' => 'quote_button',
				'icon' => 'quote',
				'enabled' => !$output['member']['is_guest'] && $context['can_send_pm'],
			],
			// This is for "forwarding" - even if the member is gone.
			'reply_quote_button' => [
				'text' => 'reply_quote',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'send', 'f' => $context['folder'], 'pmsg' => $output['id'], 'quote' => '']) . ($context['current_label_id'] != -1 ? ';l=' . $context['current_label_id'] : ''),
				'class' => 'reply_button',
				'icon' => 'modify',
				'enabled' => $output['member']['is_guest'] && $context['can_send_pm'],
			],
			// Remove is always an option
			'remove_button' => [
				'text' => 'delete',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'pmactions', 'pm_actions[' . $output['id'] . ']' => 'delete', 'f' => $context['folder'], 'start' => $context['start'], '{session_data}']) . ($context['current_label_id'] != -1 ? ';l=' . $context['current_label_id'] : ''),
				'icon' => 'delete',
				'custom' => 'onclick="return confirm(\'' . addslashes($txt['remove_message']) . '?\');"',
			],
			// Maybe there is something...more :P (this is the more button)
			// *** Submenu => true
			//
			// Or mark it as unread
			'restore_button' => [
				'text' => 'pm_mark_unread',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'markunread', 'l' => $context['current_label_id'], 'pmsg' => $output['id'], '{session_data}']),
				'icon' => 'recycle',
				'enabled' => empty($output['is_unread']) && $context['folder'] !== 'sent' && $output['member']['id'] != $this->user->id,
				'submenu' => true,
			],
			// Can they report this message?
			'warn_button' => [
				'text' => 'pm_report_to_admin',
				'url' => getUrl('action', ['action' => 'pm', 'sa' => 'report', 'l' => $context['current_label_id'], 'pmsg' => $output['id'], '{session_data}']),
				'icon' => 'warn',
				'enabled' => !empty($output['can_report']) && $context['folder'] !== 'sent' && $output['member']['id'] != $this->user->id,
				'submenu' => true,
			],
			// Showing all then give a remove item checkbox
			'inline_mod_check' => [
				'id' => 'deletedisplay' . $output['id'],
				'class' => 'inline_mod_check',
				'enabled' => empty($context['display_mode']),
				'custom' => 'onclick="document.getElementById(\'deletelisting', $output['id'], '\').checked = this.checked;"',
				'checkbox' => 'always',
				'name' => 'pms',
				'value' => $output['id'],
			]
		];

		// Drop any non-enabled ones
		$pmButtons = array_filter($pmButtons, static fn($button) => !isset($button['enabled']) || $button['enabled']);

		return ['pmbuttons' => $pmButtons];
	}
}
