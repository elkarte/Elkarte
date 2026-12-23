<?php

/**
 * This file is meant for controlling the settings actions related to personal messages.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\PersonalMessage;

use ElkArte\AbstractController;
use ElkArte\Cache\Cache;
use ElkArte\EventManager;
use ElkArte\Helper\Util;
use ElkArte\Languages\Txt;
use ElkArte\MembersList;
use ElkArte\Profile\ProfileFields;
use ElkArte\Profile\ProfileOptions;
use ElkArte\User;

/**
 * Class Settings
 * It allows managing personal message settings
 *
 * @package ElkArte\PersonalMessage
 */
class Settings extends AbstractController
{
	/**
	 * Default action for the class
	 */
	public function action_index()
	{
		$this->action_settings();
	}

	/**
	 * Allows editing Personal Message Settings.
	 *
	 * @uses ProfileOptions controller. (@todo refactor this.)
	 * @uses Profile template.
	 * @uses Profile language file.
	 */
	public function action_settings(): void
	{
		global $txt, $context, $profile_vars, $cur_profile;

		require_once(SUBSDIR . '/Profile.subs.php');

		// Load the member data for editing
		MembersList::load($this->user->id, false, 'profile');
		$cur_profile = MembersList::get($this->user->id);

		// Load up the profile template, It's where PM settings are located
		Txt::load('Profile');
		theme()->getTemplates()->load('Profile');

		// We want them to submit back to here.
		$context['profile_custom_submit_url'] = getUrl('action', ['action' => 'pm', 'sa' => 'settings', 'save']);

		$context['page_title'] = $txt['pm_settings'];
		$context['user']['is_owner'] = true;
		$context['id_member'] = $this->user->id;
		$context['require_password'] = false;
		$context['menu_item_selected'] = 'settings';
		$context['submit_button_text'] = $txt['pm_settings'];

		// Add our position to the breadcrumbs.
		$context['breadcrumbs'][] = [
			'url' => getUrl('action', ['action' => 'pm', 'sa' => 'settings']),
			'name' => $txt['pm_settings']
		];

		// Are they saving?
		if ($this->_req->hasPost('save'))
		{
			checkSession();

			// Mimic what Profile.php does.
			$post = Util::htmltrim__recursive((array) $this->_req->post);
			$post = Util::htmlspecialchars__recursive($post);
			$this->_req->post = new \ArrayObject($post, \ArrayObject::ARRAY_AS_PROPS);

			// Save the fields.
			$profileFields = new ProfileFields();
			$fields = ProfileOptions::getFields('contactprefs');
			$profileFields->saveProfileFields($fields['fields'], $fields['hook']);

			if (!empty($profile_vars))
			{
				require_once(SUBSDIR . '/Members.subs.php');
				updateMemberData($this->user->id, $profile_vars);
			}

			// Invalidate any cached data and reload so we show the saved values
			Cache::instance()->remove('member_data-profile-' . $this->user->id);
			MembersList::load($this->user->id, false, 'profile');
			$cur_profile = MembersList::get($this->user->id);
		}

		// Load up the fields.
		$controller = new ProfileOptions(new EventManager());
		$controller->setUser(User::$info);
		$controller->pre_dispatch();
		$controller->action_pmprefs();
	}
}
