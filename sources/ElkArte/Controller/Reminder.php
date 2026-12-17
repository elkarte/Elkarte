<?php

/**
 * Handles sending out of password reminders, as well as the answer / question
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
 * Handles sending out password reminders.
 */
class Reminder extends AbstractController
{
	/**
	 * This is the pre-dispatch function
	 *
	 * @uses Profile language files and Reminder template
	 */
	public function pre_dispatch()
	{
		global $txt, $context;

		Txt::load('Profile');
		theme()->getTemplates()->load('Reminder');

		$context['page_title'] = $txt['authentication_reminder'];
		$context['robot_no_index'] = true;
	}

	/**
	 * Default action for reminder.
	 *
	 * @uses template_reminder() sub template
	 */
	public function action_index()
	{
		// Add the sub-action array to dispatch accordingly
		$subActions = [
			'reminder' => [$this, 'action_reminder'],
			'picktype' => [$this, 'action_picktype'],
			'setpassword' => [$this, 'action_setpassword'],
			'setpassword2' => [$this, 'action_setpassword2'],
			'secret2' => [$this, 'action_secret2'],
		];

		// Set up the action handler
		$action = new Action('reminder');
		$subAction = $action->initialize($subActions, 'reminder');

		// Call the action
		$action->dispatch($subAction);
	}

	/**
	 * Show the password reminder form.
	 *
	 * @uses template_reminder() sub template
	 */
	public function action_reminder(): void
	{
		global $context;

		$context['sub_template'] = 'reminder';

		// Nothing to do, the template will ask for an action to pick
		createToken('remind');
	}

	/**
	 * Send a password or activation reminder.
	 *
	 * Accessed by sa=picktype
	 */
	public function action_picktype()
	{
		global $context, $txt, $language, $modSettings;

		// Security
		checkSession();
		validateToken('remind');
		require_once(SUBSDIR . '/Auth.subs.php');

		// You must enter a username/email address.
		$lookup = $this->_req->getPost('user', 'trim', '');
		if ($lookup === '')
		{
			throw new Exception('reminder_username_required', false);
		}

		// Make sure we are not being slammed
		spamProtection('remind');

		// Find this member.  Do not reveal whether the lookup matched an account.
		$member = findUser(
			'member_name = {string:member_name} OR email_address = {string:email_address}',
			[
				'member_name' => $lookup,
				'email_address' => $lookup,
			],
			false
		);

		// Always show the same response, whether or not an account was found.
		$context['description'] = $txt['reminder_sent'];
		$context['sub_template'] = 'sent';

		if (empty($member))
		{
			return null;
		}

		// You can't get emailed if you have no email address.
		$member['email_address'] = trim((string) $member['email_address']);
		if ($member['email_address'] === '')
		{
			return null;
		}

		$language_to_use = empty($member['lngfile']) || empty($modSettings['userLanguage']) ? $language : $member['lngfile'];

		require_once(SUBSDIR . '/Members.subs.php');
		require_once(SUBSDIR . '/Mail.subs.php');

		// Inactive accounts get an activation reminder instead of a password reset.
		if ((int) $member['is_activated'] !== 1)
		{
			if (in_array((int) $member['is_activated'], [0, 2], true) && trim((string) $member['validation_code']) !== '')
			{
				$validation_code = generateValidationCode(14);
				updateMemberData($member['id_member'], [
					'validation_code' => substr(hash('sha256', $validation_code), 0, 10),
				]);

				$replacements = [
					'REALNAME' => $member['real_name'],
					'USERNAME' => $member['member_name'],
					'ACTIVATIONLINK' => getUrl('action', ['action' => 'register', 'sa' => 'activate', 'u' => $member['id_member'], 'code' => $validation_code]),
					'ACTIVATIONLINKWITHOUTCODE' => getUrl('action', ['action' => 'register', 'sa' => 'activate', 'u' => $member['id_member']]),
					'ACTIVATIONCODE' => $validation_code,
					'FORGOTPASSWORDLINK' => getUrl('action', ['action' => 'reminder']),
				];

				$emaildata = loadEmailTemplate('resend_activate_message', $replacements, $language_to_use);
				sendmail($member['email_address'], $emaildata['subject'], $emaildata['body'], null, null, false, 0);
			}

			return null;
		}

		// Randomly generate a new password, with only alphanumeric characters that is a max length of 14 chars.
		$password = generateValidationCode(14);

		// Store the reset token hash before sending the link so it can be verified.
		updateMemberData($member['id_member'], [
			'validation_code' => substr(hash('sha256', $password), 0, 10),
		]);

		$replacements = [
			'REALNAME' => $member['real_name'],
			'REMINDLINK' => getUrl('action', ['action' => 'reminder', 'sa' => 'setpassword', 'u' => $member['id_member'], 'code' => $password]),
			'IP' => $this->user->ip,
			'MEMBERNAME' => $member['member_name'],
		];

		// Email them their new password
		$emaildata = loadEmailTemplate('forgot_password', $replacements, $language_to_use);
		sendmail($member['email_address'], $emaildata['subject'], $emaildata['body'], null, null, false, 1);

		return null;
	}

	/**
	 * Set your new password after you asked for a reset link
	 *
	 * sa=setpassword
	 */
	public function action_setpassword(): void
	{
		global $txt, $context;

		Txt::load('Login');

		// You need a code!
		if (!$this->_req->hasQuery('code'))
		{
			throw new Exception('no_access', false);
		}

		// Fill the context array.
		$context += [
			'page_title' => $txt['reminder_set_password'],
			'sub_template' => 'set_password',
			'code' => $this->_req->getQuery('code', 'htmlspecialchars', ''),
			'memID' => $this->_req->getQuery('u', 'intval', -1)
		];

		// Some extra JavaScript is needed
		loadJavascriptFile('register.js');

		// Tokens!
		createToken('remind-sp');
	}

	/**
	 * Handle the password change.
	 *
	 * sa=setpassword2
	 */
	public function action_setpassword2(): void
	{
		global $context, $txt;

		checkSession();
		validateToken('remind-sp');

		if (empty($this->_req->post->u) || !isset($this->_req->post->passwrd1, $this->_req->post->passwrd2))
		{
			throw new Exception('no_access', false);
		}

		if ($this->_req->post->passwrd1 !== $this->_req->post->passwrd2)
		{
			throw new Exception('passwords_dont_match', false);
		}

		if ($this->_req->post->passwrd1 === '')
		{
			throw new Exception('no_password', false);
		}

		$member_id = $this->_req->getPost('u', 'intval', -1);
		$code = $this->_req->getPost('code', 'trim', '');

		Txt::load('Login');

		// Get the code as it should be from the database.
		require_once(SUBSDIR . '/Members.subs.php');
		$member = getBasicMemberData($member_id, ['authentication' => true]);

		// Does this user exist at all? Is he activated? Does he have a validation code?
		if (empty($member) || $member['is_activated'] != 1 || $member['validation_code'] === '')
		{
			throw new Exception('invalid_reset_request', false);
		}

		// Quit if this code is not right.
		if (empty($code) || !str_starts_with(hash('sha256', $code), $member['validation_code']))
		{
			// Stop brute force attacks like this.
			validatePasswordFlood($member_id, $member['passwd_flood']);

			throw new Exception('invalid_reset_request', false);
		}

		// Is the password actually valid to the forums rules?
		require_once(SUBSDIR . '/Auth.subs.php');
		$passwordError = validatePassword($this->_req->post->passwrd1, $member['member_name'], [$member['email_address']]);

		// What - it's not?
		if ($passwordError !== null)
		{
			throw new Exception('profile_error_password_' . $passwordError, false);
		}

		// Just in case, flood control.
		validatePasswordFlood($member_id, $member['passwd_flood'], true);

		// User validated.  Update the database!
		require_once(SUBSDIR . '/Auth.subs.php');
		$sha_passwd = $this->_req->post->passwrd1;
		require_once(SUBSDIR . '/Members.subs.php');
		if (isset($this->_req->post->otp))
		{
			updateMemberData($member_id, ['validation_code' => '', 'passwd' => validateLoginPassword($sha_passwd, '', $member['member_name'], true), 'enable_otp' => 0]);
		}
		else
		{
			updateMemberData($member_id, ['validation_code' => '', 'passwd' => validateLoginPassword($sha_passwd, '', $member['member_name'], true)]);
		}

		call_integration_hook('integrate_reset_pass', [$member['member_name'], $member['member_name'], $this->_req->post->passwrd1]);

		theme()->getTemplates()->load('Login');
		$context += [
			'page_title' => $txt['reminder_password_set'],
			'sub_template' => 'login',
			'default_username' => $member['member_name'],
			'default_password' => $this->_req->post->passwrd1,
			'never_expire' => false,
			'description' => $txt['reminder_password_set']
		];
		createToken('login');
	}

	/**
	 * Verify the answer to the secret question.
	 * Accessed with sa=secret2
	 */
	public function action_secret2(): void
	{
		// Secret-question resets are disabled until they are gated behind an email link.
		throw new Exception('invalid_reset_request', false);
	}
}
