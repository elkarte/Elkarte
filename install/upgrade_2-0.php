<?php

/**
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

use ElkArte\DraftsIntegrate;
use ElkArte\EmojiIntegrate;
use ElkArte\Hooks;
use ElkArte\IlaIntegrate;

/**
 * This class is the core of the upgrade system.
 *
 * ○ Methods starting with "__" (double underscore) are not executed.
 * ○ Each method that contains one or more actions is paired with a method with the same name plus "_title":
 *   - my_new_action
 *   - my_new_action_title
 * ○ Methods whose name ends with "_title" are supposed to return a single string representing the title of the step.
 * ○ Methods containing the actions are supposed to return a multidimensional array with the following structure:
 * array(
 *     array(
 *         'debug_title' => 'A string representing a title shown when debugging',
 *         'function' => function() { // Code },
 *     ),
 *     [...],
 * );
 */
class UpgradeInstructions_upgrade_2_0
{
	protected $db;

	protected $table;

	protected $beSocialId;

	public function __construct($db, $table)
	{
		$this->db = $db;
		$this->table = $table;
	}

	public function migrate_notifications_to_types_title()
	{
		return 'Adapting notifications to 2.0...';
	}

	public function migrate_notifications_to_types()
	{
		return array(
			array(
				'debug_title' => 'Changing notifications levels to notification types...',
				'function' => function () {
					// Can only do this once
					if ($this->table->column_exists('{db_prefix}notifications_pref', 'notification_level') === true)
					{
						$this->table->add_column('{db_prefix}notifications_pref',
							array('name' => 'notification_type', 'type' => 'text')
						);
						foreach ([
							'none' => 0,
							'notification' => 1,
							'email' => 2,
							'emaildaily' => 3,
							'emailweekly' => 4
						] as $type => $level)
						{
							$this->db->fetchQuery('
							UPDATE {db_prefix}notifications_pref
							SET notification_type = {string:type}
							WHERE notification_level = {int:level}',
								[
									'type' => json_encode([$type]),
									'level' => $level,
								]
							);
						}

						$this->table->remove_column('{db_prefix}notifications_pref', 'notification_level');

						// Add the default notification preferences introduced in 2.0.
						foreach (array('watchedboard', 'watchedtopic') as $type)
						{
							$this->db->insert('ignore',
								'{db_prefix}notifications_pref',
								array(
									'id_member' => 'int',
									'mention_type' => 'string-12',
									'notification_type' => 'string',
								),
								array(array(0, $type, json_encode(array('notification')))),
								array('id_member', 'mention_type')
							);
						}
					}

					// 2.0 uses 2 as "use the site default".  1.1 used 1.
					updateSettings(array(
						'notification_methods' => serialize([
							'buddy' => [
								'notification' => '2',
								'email' => '1',
								'emaildaily' => '0',
								'emailweekly' => '0'
							],
							'likemsg' => [
								'notification' => '2'
							],
							"mentionmem" => [
								"notification" => '2',
								"email" => '1',
								"emaildaily" => '1',
								"emailweekly" => '0',
							],
							"quotedmem" => [
								"notification" => '2',
								"email" => '1',
								"emaildaily" => '1',
								"emailweekly" => '0'
							],
							'watchedboard' => [
								'notification' => '2'
							],
							'watchedtopic' => [
								'notification' => '2'
							]
						])));
				}
			)
		);
	}

	public function widen_pending_notification_types_title()
	{
		return 'Widening pending notification types...';
	}

	public function widen_pending_notification_types()
	{
		return array(
			array(
				'debug_title' => 'Changing pending_notifications.notification_type to varchar(20)...',
				'function' => function () {
					$this->table->change_column('{db_prefix}pending_notifications',
						'notification_type',
						array(
							'type' => 'varchar',
							'size' => 20,
						)
					);
				}
			)
		);
	}

	public function prepare_member_passwd_title()
	{
		return 'Aligning member password storage with 2.0...';
	}

	public function prepare_member_passwd()
	{
		return array(
			array(
				'debug_title' => 'Changing members.passwd to varchar(64)...',
				'function' => function () {
					$this->table->change_column('{db_prefix}members',
						'passwd',
						array(
							'type' => 'varchar',
							'size' => 64,
							'default' => '',
						)
					);
				}
			)
		);
	}

	public function widen_otp_secret_title()
	{
		return 'Widening two-factor authentication secret storage...';
	}

	public function widen_otp_secret()
	{
		return array(
			array(
				'debug_title' => 'Changing members.otp_secret to varchar(32)...',
				'function' => function () {
					if ($this->table->column_exists('{db_prefix}members', 'otp_secret') !== false)
					{
						$this->table->change_column('{db_prefix}members',
							'otp_secret',
							array(
								'type' => 'varchar',
								'size' => 32,
								'default' => '',
							)
						);
					}
				}
			)
		);
	}

	public function tweak_modules_support_title()
	{
		return 'Update autoloaded modules...';
	}

	public function tweak_modules_support()
	{
		return array(
			array(
				'debug_title' => 'Converting settings to modules, adding new modules...',
				'function' => static function () {
					global $modSettings;

					// Display attachments are handled by a module in 2.0.  
					$display_modules = empty($modSettings['modules_display']) ? array() : explode(',', $modSettings['modules_display']);
					$display_modules[] = 'attachments';
					$display_modules = array_filter(array_unique($display_modules));
					updateSettings(array('modules_display' => implode(',', $display_modules)));

					// 2.0 notification types for watched boards and topics.
					$enabled_mentions = empty($modSettings['enabled_mentions']) ? array() : explode(',', $modSettings['enabled_mentions']);
					$enabled_mentions = array_filter(array_unique(array_merge($enabled_mentions, array('watchedboard', 'watchedtopic'))));
					updateSettings(array('enabled_mentions' => implode(',', $enabled_mentions)));

					if (!empty($modSettings['drafts_enabled']))
					{
						require_once(SUBSDIR . '/Admin.subs.php');
						enableModules('drafts', array('admin', 'post', 'display', 'profile', 'personalmessage', 'messageindex'));
						Hooks::instance()->enableIntegration('\\ElkArte\\DraftsIntegrate');

						$draft_settings = array();
						if (!isset($modSettings['drafts_autosave_enabled']))
						{
							$draft_settings['drafts_autosave_enabled'] = '2';
						}
						if (!isset($modSettings['drafts_autosave_frequency']))
						{
							$draft_settings['drafts_autosave_frequency'] = '30';
						}
						if (!isset($modSettings['drafts_keep_days']))
						{
							$draft_settings['drafts_keep_days'] = '90';
						}
						if (!empty($draft_settings))
						{
							updateSettings($draft_settings);
						}
					}
					Hooks::instance()->enableIntegration('\\ElkArte\\UserNotificationIntegrate');
					Hooks::instance()->enableIntegration('\\ElkArte\\IlaIntegrate');
					Hooks::instance()->enableIntegration('\\ElkArte\\EmojiIntegrate');
					Hooks::instance()->enableIntegration('\\ElkArte\\MetadataIntegrate');
					Hooks::instance()->enableIntegration('\\ElkArte\\VerificationControls\\VerificationControlsIntegrate');

					// Remove the 1.1 integration class names, they no longer exist.
					Hooks::instance()->disableIntegration(array('User_Notification_Integrate', 'Ila_Integrate'));
				}
			)
		);
	}

	public function preparing_languages_title()
	{
		return 'Add support for language editing in the database...';
	}

	public function preparing_languages()
	{
		return array(
			array(
				'debug_title' => 'Adding Language edit table...',
				'function' => function () {
					$this->table->create_table('{db_prefix}languages',
						array(
							array('name' => 'language', 'type' => 'varchar', 'size' => 40, 'default' => ''),
							array('name' => 'file', 'type' => 'varchar', 'size' => 40, 'default' => ''),
							array('name' => 'language_key', 'type' => 'varchar', 'size' => 255, 'default' => ''),
							array('name' => 'value', 'type' => 'text'),
						),
						array(
							array('name' => 'id_lang', 'columns' => array('language', 'file'), 'type' => 'primary'),
						),
						array(),
						'ignore'
					);
				}
			),
			array(
				'debug_title' => 'Move privacy policy and agreement...',
				'function' => static function () {
					if (file_exists(BOARDDIR . '/agreement.txt'))
					{
						// Don't want to bother for the time being with errors, especially during upgrade.
						@rename(BOARDDIR . '/agreement.txt', SOURCEDIR . '/ElkArte/Languages/Agreement/English.txt');
					}

					$agreements = glob(BOARDDIR . '/agreement.*.txt');
					foreach ($agreements as $agreement)
					{
						$matches = [];
						$file = basename($agreement);
						preg_match('~agreement\.(.+)\.txt~', $file, $matches);
						if (isset($matches[1]))
						{
							@rename(BOARDDIR . '/' . $file, SOURCEDIR . '/ElkArte/Languages/Agreement/' . ucfirst($matches[1]) . '.txt');
						}
					}
					if (file_exists(BOARDDIR . '/privacypolicy.txt'))
					{
						// Don't want to bother for the time being with errors, especially during upgrade.
						@rename(BOARDDIR . '/privacypolicy.txt', SOURCEDIR . '/ElkArte/Languages/PrivacyPolicy/English.txt');
					}

					$policies = glob(BOARDDIR . '/privacypolicy.*.txt');
					foreach ($policies as $policy)
					{
						$matches = [];
						$file = basename($policy);
						preg_match('~privacypolicy\.(.+)\.txt~', $file, $matches);
						if (isset($matches[1]))
						{
							@rename(BOARDDIR . '/' . $file, SOURCEDIR . '/ElkArte/Languages/PrivacyPolicy/' . ucfirst($matches[1]) . '.txt');
						}
					}
				}
			),
		);
	}

	public function preparing_openid_title()
	{
		return 'Removing support for openid ...';
	}

	public function preparing_openid()
	{
		return array(
			array(
				'debug_title' => 'Dropping column openid...',
				'function' => function () {
					if ($this->table->column_exists('{db_prefix}members', 'openid_uri') !== false)
					{
						$this->table->remove_column('{db_prefix}members', 'openid_uri');
					}

					// Drop openid assoc table
					$this->table->drop_table('{db_prefix}openid_assoc');

					// Remove Settings
					$this->db->query('',
						'DELETE FROM {db_prefix}settings
						WHERE variable IN ({array_string:variables})',
						array(
							'variables' => array('enableOpenID', 'dh_keys'),
						)
					);
				}
			)
		);
	}

	public function preparing_custom_search_title()
	{
		return 'Dropping old custom search index ...';
	}

	public function preparing_custom_search()
	{
		return array(
			array(
				'debug_title' => 'Removing old hash custom search index...',
				'function' => function () {
					global $modSettings;

					// Drop the custom index if it exists.  The way the id_word value in text2words is
					// calculated changed in 2.0, there is no conversion, the index must be rebuilt and
					// doing that as part of the upgrade could take a long time.
					$this->table->drop_table('{db_prefix}log_search_words');

					updateSettings(array(
						'search_custom_index_config' => '',
						'search_custom_index_resume' => '',
					));

					// Go back to the default search method if they were using custom
					if (empty($modSettings['search_index']))
					{
						return;
					}

					if ($modSettings['search_index'] !== 'custom')
					{
						return;
					}

					updateSettings(array(
						'search_index' => '',
					));
				}
			)
		);
	}

	public function preparing_avatars_title()
	{
		return 'Moving attachment style avatars to custom avatars directory (avatars_user)...';
	}

	public function preparing_avatars()
	{
		return array(
			array(
				'debug_title' => 'Moving attachment avatars to custom avatars location...',
				'function' => function () {
					global $modSettings, $boardurl;

					// Get/Set the custom avatar location, the upgrade script checks for existence and access
					$custom_avatar_dir = empty($modSettings['custom_avatar_dir']) ? BOARDDIR . '/avatars_user' : $modSettings['custom_avatar_dir'];
					if (!empty($modSettings['custom_avatar_url']))
					{
						$custom_avatar_url = $modSettings['custom_avatar_url'];
					}
					else
					{
						$custom_avatar_url = $custom_avatar_dir === BOARDDIR . '/avatars_user'
							? $boardurl . '/avatars_user'
							: $boardurl . '/' . basename($custom_avatar_dir);
					}

					// Persist the 2.0 custom avatar settings.  Without these, avatars
					// that are moved below are rendered with an empty URL.
					updateSettings(array(
						'custom_avatar_dir' => $custom_avatar_dir,
						'custom_avatar_url' => $custom_avatar_url,
					));

					// Perhaps we have a smart admin, and they were using a custom dir
					if ($custom_avatar_dir !== BOARDDIR . '/avatars_user')
					{
						if (!file_exists($custom_avatar_dir . '/index.php'))
						{
							@rename(BOARDDIR . '/avatars_user/index.php', $custom_avatar_dir . '/index.php');
						}
						else
						{
							@unlink(BOARDDIR . '/avatars_user/index.php');
						}

						// Attempt to delete the default directory to avoid confusion
						@rmdir(BOARDDIR . '/avatars_user');
					}

					// Find and move
					// @todo should this be done in a loop? Of course, but how?
					$request = $this->db->query('', '
						SELECT 
							id_attach, id_folder, id_member, filename, file_hash
						FROM {db_prefix}attachments
						WHERE attachment_type = {int:attachment_type}
							AND id_member > {int:guest_id_member}',
						array(
							'attachment_type' => 0,
							'guest_id_member' => 0,
						)
					);
					require_once(SUBSDIR . '/Attachments.subs.php');
					$updatedAvatars = [];
					while ($row = $this->db->fetch_assoc($request))
					{
						$filename = getAttachmentFilename($row['filename'], $row['id_attach'], $row['id_folder'], false, $row['file_hash']);

						if (@rename($filename, $custom_avatar_dir . '/' . $row['filename']))
						{
							$updatedAvatars[] = $row['id_attach'];
						}
					}

					$this->db->free_result($request);
					if (!empty($updatedAvatars))
					{
						$this->db->query('', '
							UPDATE {db_prefix}attachments
							SET 
								attachment_type = {int:attachment_type},
								file_hash = {string:empty_hash}
							WHERE id_attach IN ({array_int:updated_avatars})',
							array(
								'updated_avatars' => $updatedAvatars,
								'attachment_type' => 1,
								'empty_hash' => '',
							)
						);
					}
				}
			)
		);
	}

	public function migrate_theme_settings_title()
	{
		return 'Moving theme settings that are now site settings...';
	}

	public function migrate_theme_settings()
	{
		return array(
			array(
				'debug_title' => 'Move settings that are now site vs theme dependant...',
				'function' => function () {
					$moved = array('show_modify', 'show_user_images', 'hide_post_group');

					$request = $this->db->query('', '
						SELECT 
							variable, value
						FROM {db_prefix}themes
						WHERE variable IN({array_string:moved})
							AND id_member = 0
							AND id_theme = 1',
						array(
							'moved' => $moved,
						)
					);
					$inserts = array();
					while ($row = $this->db->fetch_assoc($request))
					{
						$inserts[] = array($row['variable'], $row['value']);
					}

					$this->db->free_result($request);
					$this->db->insert('replace',
						'{db_prefix}settings',
						array('variable' => 'string', 'value' => 'string'),
						$inserts,
						array('variable')
					);
				}
			)
		);
	}

	public function migrate_session_settings_title()
	{
		return 'Updating session data to provide more room...';
	}

	public function migrate_session_settings()
	{
		return array(
			array(
				'debug_title' => 'Increase DB space for session data ...',
				'function' => function () {
					$this->table->change_column('{db_prefix}log_online',
						'session',
						array(
							'type' => 'varchar',
							'size' => 128,
							'default' => ''
						)
					);
					$this->table->change_column('{db_prefix}log_errors',
						'session',
						array(
							'type' => 'varchar',
							'size' => 128,
							'default' => '                                                                ',
						)
					);
					$this->table->change_column('{db_prefix}sessions',
						'session_id',
						array(
							'type' => 'varchar',
							'size' => 128,
							'default' => ''
						)
					);
				}
			)
		);
	}

	public function migrate_badbehavior_settings_title()
	{
		return 'Removing old bad behavior settings ...';
	}

	public function migrate_badbehavior_settings()
	{
		return array(
			array(
				'debug_title' => 'Drop Table log_badbehavior ...',
				'function' => function () {
					$this->table->drop_table('{db_prefix}log_badbehavior');
				}
			),
			array(
				'debug_title' => 'Remove of badbehavior settings ...',
				'function' => static function () {
					global $modSettings;

					removeSettings(
						array('badbehavior_enabled', 'badbehavior_logging', 'badbehavior_ip_wl',
							'badbehavior_ip_wl_desc', 'badbehavior_url_wl', 'badbehavior_url_wl_desc')
					);

					// New bad behavior settings introduced in 2.0.
					$new_settings = array(
						'badbehavior_accept_header' => '1',
						'badbehavior_httpbl_threat' => '25',
						'badbehavior_httpbl_maxage' => '30',
					);
					$to_add = array();
					foreach ($new_settings as $setting => $value)
					{
						if (!isset($modSettings[$setting]))
						{
							$to_add[$setting] = $value;
						}
					}

					if (!empty($to_add))
					{
						updateSettings($to_add);
					}
				}
			)
		);
	}

	public function preparing_board_oldposts_title()
	{
		return 'Adding old post warning to a per board functionality...';
	}

	public function preparing_board_oldposts()
	{
		return array(
			array(
				'debug_title' => 'Adding new old_column to board table...',
				'function' => function () {
					$this->table->add_column('{db_prefix}boards',
						array(
							'name' => 'old_posts',
							'type' => 'tinyint',
							'size' => 4,
							'default' => 0
						),
						array(),
						'ignore'
					);
				}
			)
		);
	}

	public function preparing_smiley_title()
	{
		return 'Update smiley support to include emoji...';
	}

	public function preparing_smiley()
	{
		return array(
			array(
				'debug_title' => 'Remove extension from existing smiley filenames ...',
				'function' => function () {
					$request = $this->db->query('', '
						SELECT 
							filename
						FROM {db_prefix}smileys',
						array()
					);
					$inserts = array();
					while ($row = $this->db->fetch_assoc($request))
					{
						$inserts[] = array(
							'newname' => pathinfo($row['filename'], PATHINFO_FILENAME),
							'oldname' => $row['filename']
						);
					}

					$this->db->free_result($request);
					foreach ($inserts as $insert)
					{
						$this->db->query('', '
							UPDATE {db_prefix}smileys
							SET filename = {string:newname}
							WHERE filename = {string:oldname}',
							array(
								'newname' => $insert['newname'],
								'oldname' => $insert['oldname'],
							)
						);
					}
				}
			),
			array(
				'debug_title' => 'Add new smiley extension values...',
				'function' => static function () {
					global $modSettings;
					// Not defined
					if (empty($modSettings['smiley_sets_known']))
					{
						$smiley_sets_known = 'default';
						$smiley_sets_names = 'Default';
						$smiley_sets_extensions = 'svg';
					}
					else
					{
						// Set up the extensions modSettings based on existing sets
						require_once(SUBSDIR . '/Smileys.subs.php');
						$smiley_sets_extensions = setSmileyExtensionArray();

						$sets = explode(',', $modSettings['smiley_sets_known']);
						$key = array_search('default', $sets, true);

						// default does not exist, add it as the first
						if ($key === false)
						{
							$smiley_sets_known = 'default,' . $modSettings['smiley_sets_known'];
							$smiley_sets_names = 'Default' . "\n" . $modSettings['smiley_sets_names'];
							$smiley_sets_extensions = 'svg,' . $smiley_sets_extensions;
						}
						// Otherwise, force the extension to svg for the default set
						else
						{
							$smiley_sets_known = $modSettings['smiley_sets_known'];
							$smiley_sets_names = $modSettings['smiley_sets_names'];
							$smiley_sets_extensions = explode(',', $smiley_sets_extensions);
							$smiley_sets_extensions[$key] = 'svg';
							$smiley_sets_extensions = implode(',', $smiley_sets_extensions);
						}
					}
					updateSettings(array(
						'smiley_sets_known' => $smiley_sets_known,
						'smiley_sets_names' => $smiley_sets_names,
						'smiley_sets_extensions' => $smiley_sets_extensions,
					));
				}
			),
			array(
				'debug_title' => 'Add new/missing smiley codes ...',
				'function' => function () {
					global $txt;

					// Definitions of all emoji smiles we use in the editor, followed by
					// the legacy text codes.  The last two values are smiley_order and
					// hidden (0 = editor, 1 = available, 2 = popup).
					$emojiSmile = array(
						array(':smiley:', 'smiley', $txt['default_smiley_smiley'], 0, 0),
						array(':wink:', 'wink', $txt['default_wink_smiley'], 1, 0),
						array(':cheesy:', 'cheesy', $txt['default_cheesy_smiley'], 2, 0),
						array(':grin:', 'grin', $txt['default_grin_smiley'], 3, 0),
						array(':angry:', 'angry', $txt['default_angry_smiley'], 4, 0),
						array(':sad:', 'sad', $txt['default_sad_smiley'], 5, 0),
						array(':shocked:', 'shocked', $txt['default_shocked_smiley'], 6, 0),
						array(':cool:', 'cool', $txt['default_cool_smiley'], 7, 0),
						array(':huh:', 'huh', $txt['default_huh_smiley'], 8, 0),
						array(':rolleyes:', 'rolleyes', $txt['default_roll_eyes_smiley'], 9, 0),
						array(':tongue:', 'tongue', $txt['default_tongue_smiley'], 10, 0),
						array(':embarrassed:', 'embarrassed', $txt['default_embarrassed_smiley'], 11, 0),
						array(':zipper_mouth:', 'lipsrsealed', $txt['default_lips_sealed_smiley'], 12, 0),
						array(':undecided:', 'undecided', $txt['default_undecided_smiley'], 13, 0),
						array(':kiss:', 'kiss', $txt['default_kiss_smiley'], 14, 0),
						array(':cry:', 'cry', $txt['default_cry_smiley'], 15, 0),
						array(':evil:', 'evil', $txt['default_evil_smiley'], 16, 2),
						array(':laugh:', 'laugh', $txt['default_laugh_smiley'], 17, 2),
						array(':rotating_light:', 'police', $txt['default_police_smiley'], 18, 2),
						array(':innocent:', 'angel', $txt['default_angel_smiley'], 19, 2),
						array(':thumbsup:', 'thumbsup', $txt['default_thumbup_smiley'], 20, 2),
						array(':thumbsdown:', 'thumbsdown', $txt['default_thumbdown_smiley'], 21, 2),
						array(':skull:', 'skull', $txt['default_skull_smiley'], 22, 2),
						array(':poop:', 'poop', $txt['default_poop_smiley'], 23, 2),
						array(':sweat:', 'sweat', $txt['default_sweat_smiley'], 24, 2),
						array(':heart_eyes:', 'heart', $txt['default_heart_smiley'], 25, 2),
						array(':grimacing:', 'grimacing', $txt['default_grimace_smiley'], 26, 2),
						array(':nerd:', 'nerd', $txt['default_nerd_smiley'], 27, 2),
						array(':head_bandage:', 'clumsy', $txt['default_clumsy_smiley'], 28, 2),
						array(':clown:', 'clown', $txt['default_clown_smiley'], 29, 2),
						array(':partying_face', 'party', $txt['default_party_smiley'], 30, 2),
						array(':zany_face:', 'zany', $txt['default_wild_smiley'], 31, 2),
						array(':shushing_face:', 'shh', $txt['default_shh_smiley'], 32, 2),
						array(':face_vomiting:', 'vomit', $txt['default_vomit_smiley'], 33, 2),
						array(':)', 'smiley', $txt['default_smiley_smiley'], 34, 1),
						array(';)', 'wink', $txt['default_wink_smiley'], 35, 1),
						array(':D', 'cheesy', $txt['default_cheesy_smiley'], 36, 1),
						array(';D', 'grin', $txt['default_grin_smiley'], 37, 1),
						array('>:(', 'angry', $txt['default_angry_smiley'], 38, 1),
						array(':(', 'sad', $txt['default_sad_smiley'], 39, 1),
						array(':o', 'shocked', $txt['default_shocked_smiley'], 40, 1),
						array('8)', 'cool', $txt['default_cool_smiley'], 41, 1),
						array('???', 'huh', $txt['default_huh_smiley'], 42, 1),
						array('::)', 'rolleyes', $txt['default_roll_eyes_smiley'], 43, 1),
						array(':P', 'tongue', $txt['default_tongue_smiley'], 44, 1),
						array(':-[', 'embarrassed', $txt['default_embarrassed_smiley'], 45, 1),
						array(':-X', 'lipsrsealed', $txt['default_lips_sealed_smiley'], 46, 1),
						array(':-\\', 'undecided', $txt['default_undecided_smiley'], 47, 1),
						array(':-*', 'kiss', $txt['default_kiss_smiley'], 48, 1),
						array(":'(", 'cry', $txt['default_cry_smiley'], 49, 1),
						array('>:D', 'evil', $txt['default_evil_smiley'], 50, 1),
						array(':))', 'laugh', $txt['default_laugh_smiley'], 51, 1),
						array('C:-)', 'police', $txt['default_police_smiley'], 52, 1),
						array('O:)', 'angel', $txt['default_angel_smiley'], 53, 1),
						array(':troll:', 'troll', $txt['default_troll_smiley'], 54, 1),
						array(':elk:', 'elk', $txt['default_elk_smiley'], 55, 1)
					);
					$codes = array();
					$inserts = array();
					// Grab all existing codes
					$request = $this->db->query('', '
						SELECT 
							code
						FROM {db_prefix}smileys',
						array()
					);
					while ($row = $this->db->fetch_assoc($request))
					{
						$codes[$row['code']] = $row['code'];
					}
					$this->db->free_result($request);

					// Normalise the 2.0 ordering/hidden values on existing rows and add
					// any that are missing.
					foreach ($emojiSmile as $entry)
					{
						if (isset($codes[$entry[0]]))
						{
							$this->db->query('', '
								UPDATE {db_prefix}smileys
								SET smiley_order = {int:smiley_order}, hidden = {int:hidden}
								WHERE code = {string:code}',
								array(
									'smiley_order' => $entry[3],
									'hidden' => $entry[4],
									'code' => $entry[0],
								)
							);
							continue;
						}

						$inserts[] = $entry;
					}

					if (!empty($inserts))
					{
						$this->db->insert('ignore',
							'{db_prefix}smileys',
							array('code' => 'string', 'filename' => 'string', 'description' => 'string', 'smiley_order' => 'int', 'hidden' => 'int'),
							$inserts,
							array('id_smiley')
						);
					}
				}
			),
			array(
				'debug_title' => 'Drop user smiley set column ...',
				'function' => function () {
					if ($this->table->column_exists('{db_prefix}members', 'smiley_set') !== false)
					{
						$this->table->remove_column('{db_prefix}members', 'smiley_set');
					}
				}
			)
		);
	}

	public function migrate_themes_to_20_title()
	{
		return 'Migrating themes to 2.0...';
	}

	public function migrate_themes_to_20()
	{
		return array(
			array(
				'debug_title' => 'Updating default theme (id 1) paths for 2.0 directory structure...',
				'function' => function () {
					global $boardurl;

					// Ensure the default theme has the correct paths for 2.0
					$defaultThemeSettings = array(
						array('theme_url', $boardurl . '/themes/default'),
						array('images_url', $boardurl . '/themes/default/images'),
						array('theme_dir', BOARDDIR . '/themes/default'),
					);

					foreach ($defaultThemeSettings as $setting)
					{
						$this->db->insert('replace',
							'{db_prefix}themes',
							array('id_theme' => 'int', 'id_member' => 'int', 'variable' => 'string', 'value' => 'string'),
							array(1, 0, $setting[0], $setting[1]),
							array('id_theme', 'id_member', 'variable')
						);
					}
				}
			),
			array(
				'debug_title' => 'Adding new 2.0 default theme settings...',
				'function' => function () {
					$this->db->insert('ignore',
						'{db_prefix}themes',
						array('id_theme' => 'int', 'id_member' => 'int', 'variable' => 'string', 'value' => 'string'),
						array(
							array(1, 0, 'show_keyinfo_above', '1'),
							array(1, -1, 'display_quick_topic', '2'),
						),
						array('id_theme', 'id_member', 'variable')
					);
				}
			),
			array(
				// Install beSocial at the lowest available slot >= 2, update knownThemes.
				'debug_title' => 'Installing beSocial theme entry for 2.0...',
				'function' => function () {
					global $boardurl;

					require_once(SUBSDIR . '/Themes.subs.php');
					$installedThemes = installedThemes();

					// Check if beSocial is already installed (script re-run).
					$this->beSocialId = null;
					foreach ($installedThemes as $theme)
					{
						if (isset($theme['name']) && strtolower($theme['name']) === 'besocial')
						{
							$this->beSocialId = (int) $theme['id'];
							break;
						}
					}

					// Not yet installed, find the lowest unused id_theme slot >= 2
					// e.g. installed keys [1, 2, 5, 42] → candidate = 3
					if ($this->beSocialId === null)
					{
						$usedIds = array_map('intval', array_keys($installedThemes));
						sort($usedIds, SORT_NUMERIC);
						$this->beSocialId = 2;
						foreach ($usedIds as $id)
						{
							if ($id === $this->beSocialId)
							{
								$this->beSocialId++;
							}
							elseif ($id > $this->beSocialId)
							{
								break;
							}
						}

						$this->db->insert('ignore',
							'{db_prefix}themes',
							array('id_theme' => 'int', 'id_member' => 'int', 'variable' => 'string', 'value' => 'string'),
							array(
								array($this->beSocialId, 0, 'name', 'beSocial'),
								array($this->beSocialId, 0, 'theme_url', $boardurl . '/themes/besocial'),
								array($this->beSocialId, 0, 'images_url', $boardurl . '/themes/besocial/images'),
								array($this->beSocialId, 0, 'theme_dir', BOARDDIR . '/themes/besocial'),
							),
							array('id_theme', 'id_member', 'variable')
						);
					}

					// knownThemes = default + beSocial only; enforce system-wide theme defaults
					updateSettings(array(
						'knownThemes' => '1,' . $this->beSocialId,
						'theme_guests' => '1',
					));
				}
			),
			array(
				// Migrate members who had chosen the beSocial variant (id_theme 0 or 1)
				// to the new standalone beSocial theme id.
				'debug_title' => 'Migrating beSocial variant members to the new beSocial theme...',
				'function' => function () {
					// Resolve beSocial id fresh from the DB
					if (empty($this->beSocialId))
					{
						return;
					}

					// Find members on id_theme 0 or 1 who have a theme_variant=besocial row in
					// elk_themes that matches their chosen id_theme value (0 or 1).
					$request = $this->db->query('', '
						SELECT DISTINCT
							m.id_member
						FROM {db_prefix}members AS m
							INNER JOIN {db_prefix}themes AS t ON t.id_member = m.id_member
								AND t.id_theme = m.id_theme
						WHERE m.id_theme IN ({array_int:default_themes})
							AND t.variable = {string:theme_variant}
							AND t.value = {string:besocial_variant}',
						array(
							'default_themes' => array(0, 1),
							'theme_variant' => 'theme_variant',
							'besocial_variant' => 'besocial',
						)
					);

					$membersForBeSocial = array();
					while ($row = $this->db->fetch_assoc($request))
					{
						$membersForBeSocial[] = (int) $row['id_member'];
					}

					$this->db->free_result($request);

					if (empty($membersForBeSocial))
					{
						return;
					}

					// Move matched members to the new beSocial theme id
					$this->db->query('', '
						UPDATE {db_prefix}members
						SET id_theme = {int:besocial_theme}
						WHERE id_member IN ({array_int:member_ids})',
						array(
							'besocial_theme' => $this->beSocialId,
							'member_ids' => $membersForBeSocial,
						)
					);

					// Remove the stale theme_variant=besocial rows for these members
					// beSocial is a standalone theme in 2.0 and variant flags are not used.
					$this->db->query('', '
						DELETE FROM {db_prefix}themes
						WHERE id_member IN ({array_int:member_ids})
							AND variable = {string:theme_variant}
							AND value = {string:besocial_variant}',
						array(
							'member_ids' => $membersForBeSocial,
							'theme_variant' => 'theme_variant',
							'besocial_variant' => 'besocial',
						)
					);
				}
			),
			array(
				// Reset any member not on id_theme 0 (system default), 1 (default), or
				// beSocial back to 1.
				'debug_title' => 'Resetting remaining member theme assignments to the default...',
				'function' => function () {
					// Keep: 0 (system default), 1 (explicit default), beSocial id (if found)
					$keepIds = array(0, 1);
					if (!empty($this->beSocialId))
					{
						$keepIds[] = $this->beSocialId;
					}

					// Members on any other theme id get reset to the default theme (1)
					$this->db->query('', '
						UPDATE {db_prefix}members
						SET id_theme = {int:default_theme}
						WHERE id_theme NOT IN ({array_int:keep_ids})',
						array(
							'default_theme' => 1,
							'keep_ids' => $keepIds,
						)
					);

					// Boards: id_theme=0 (use system default) is left alone; everything else → 1
					$this->db->query('', '
						UPDATE {db_prefix}boards
						SET id_theme = {int:default_theme}
						WHERE id_theme NOT IN ({array_int:keep_ids})',
						array(
							'default_theme' => 1,
							'keep_ids' => array(0, 1),
						)
					);
				}
			),
			array(
				// Clean up theme_variant=besocial rows stored under id_theme 0 or 1
				'debug_title' => 'Removing stale beSocial variant rows from the themes table...',
				'function' => function () {
					$this->db->query('', '
						DELETE FROM {db_prefix}themes
						WHERE id_theme IN ({array_int:default_themes})
							AND variable = {string:theme_variant}
							AND value = {string:besocial_variant}',
						array(
							'default_themes' => array(0, 1),
							'theme_variant' => 'theme_variant',
							'besocial_variant' => 'besocial',
						)
					);
				}
			),
		);
	}

	public function migrate_misc_settings_title()
	{
		return 'Updating misc data ...';
	}

	public function migrate_misc_settings()
	{
		return array(
			array(
				'debug_title' => 'Removing / Changing misc modSetting data ...',
				'function' => static function () {
					global $modSettings, $boardurl;

					// custom_avatar_enabled controlled storage, not whether uploads were
					// allowed.  2.0 uses avatar_upload_enabled for that; keep 1.1's value.
					if (!isset($modSettings['avatar_upload_enabled']))
					{
						updateSettings(array('avatar_upload_enabled' => '1'));
					}
					
					// Settings that no longer exist in 2.0.
					removeSettings(array(
						'detailed-version.js',
						'enableVBStyleLogin',
						'cal_maxyear',
						'theme_default',
						'attachment_thumb_png',
						'enable_unwatch',
						'custom_avatar_enabled', 
						'visual_verification_type',
						'visual_verification_num_chars',
					));

					updateSettings(array(
						'pwa_small_icon' => $boardurl . '/themes/default/images/logos/icon_pwa_small.png',
						'pwa_large_icon' => $boardurl . '/themes/default/images/logos/icon_pwa_large.png',
						'apple_touch_icon' => $boardurl . '/themes/default/images/logos/apple-touch-icon.png',
						'url_format' => 'standard',
						'emoji_selection' => 'no-emoji',
						'smtp_ssl_verify' => '0',
					));
				}
			)
		);
	}

	public function add_new_settings_title()
	{
		return 'Adding new 2.0 settings...';
	}

	public function add_new_settings()
	{
		return array(
			array(
				'debug_title' => 'Seeding settings that did not exist in 1.1...',
				'function' => static function () {
					global $modSettings, $boardurl;

					$new_settings = array(
						'likeWaitTime' => '1',
						'likeWaitCount' => '10',
						'modules_boardindex' => '',
						'modules_profile' => '',
						'modules_admin' => '',
						'modules_messageindex' => '',
						'automanage_attachments' => '2',
						'attachment_webp_enable' => '1',
						'attachment_image_resize_enabled' => '1',
						'attachment_image_resize_width' => '2048',
						'attachment_image_resize_height' => '2048',
						'attachment_autorotate' => '1',
						'attachment_inline_enabled' => '1',
						'removeNestedQuotes' => '1',
						'heightBeforeShowMore' => '155',
						'enablePostMarkdown' => '1',
						'enableCodePrettify' => '1',
						'enableVideoEmbeding' => '1',
						'video_embed_limit' => '5',
						'signature_max_lines' => '6',
						'signature_max_font_size' => '16',
						'signature_repetition_guests' => '2',
						'show_DisplayNameOnRegistration' => '1',
						'displayMemberNames' => '1',
						'show_user_images' => '1',
						'metadata_enabled' => '1',
						'pm_posts_verification' => '1',
						'max_pm_recipients' => '10',
						'pm_posts_per_hour' => '6',
						'pwa_desktop_screenshot' => $boardurl . '/themes/default/images/logos/screenshot_desktop.png',
						'pwa_mobile_screenshot' => $boardurl . '/themes/default/images/logos/screenshot_mobile.png',
						'favicon_icon' => $boardurl . '/favicon.ico',
						'usernotif_favicon_enable' => '1',
						'loginHistoryDays' => '30',
						'maillist_key_active' => '21',
						'maillist_leftover_remove' => 'To: |Re: |Sent: |Subject: |Date: |From:',
						'maillist_newtopic_needsapproval' => '1',
						'maillist_short_line' => '33',
						'maillist_sig_keys' => 'best|regard|thank',
						'pbe_no_mod_notices' => '1',
						'show_spider_online' => '0',
						'drafts_autosave_frequency' => '30',
						'drafts_keep_days' => '90',
					);

					// Only seed settings that are missing, never overwrite a customized value.
					$to_add = array();
					foreach ($new_settings as $setting => $value)
					{
						if (!isset($modSettings[$setting]))
						{
							$to_add[$setting] = $value;
						}
					}

					if (!empty($to_add))
					{
						updateSettings($to_add);
					}

					// Likes became a core feature toggle in 2.0.
					if (!empty($modSettings['likes_enabled']))
					{
						$admin_features = empty($modSettings['admin_features']) ? array() : explode(',', $modSettings['admin_features']);
						$admin_features = array_filter(array_unique(array_merge($admin_features, array('l'))));
						updateSettings(array('admin_features' => implode(',', $admin_features)));
					}
				}
			)
		);
	}

	public function migrate_packageserver_settings_title()
	{
		return 'Removing package servers table...';
	}

	public function migrate_packageserver_settings()
	{
		return array(
			array(
				'debug_title' => 'Drop Table package_servers ...',
				'function' => function () {
					$this->table->drop_table('{db_prefix}package_servers');
				}
			),
			array(
				'debug_title' => 'Add of package servers settings ...',
				'function' => static function () {
					updateSettings(array(
						'elkarte_addon_server' => 'https://elkarte.github.io/addons/package.json',
					));
				}
			)
		);
	}

	public function message_mimimize_title()
	{
		return 'v1.1.10 :: Changing behavior of JS/CSS Minimizer...';
	}

	public function message_mimimize()
	{
		return array(
			array(
				'debug_title' => 'Changing combine and minimize to minimize only...',
				'function' => static function () {
					global $modSettings;

					// If they are using the option, change it to use minimize only
					if (!empty($modSettings['combine_css_js']))
					{
						updateSettings(array(
							'combine_css_js' => '0',
							'minify_css_js' => '1',
						));
					}

					removeSettings(
						array('combine_css_js')
					);
				}
			)
		);
	}

	public function remove_sendtopic_title()
	{
		return 'v2.0 :: Remove Send Topic...';
	}

	public function remove_sendtopic()
	{
		return array(
			array(
				'debug_title' => 'Removing Send Topic Permission',
				'function' => function () {
					$this->db->query('',
						'DELETE FROM {db_prefix}board_permissions
						WHERE permission = {string:permission}',
						array(
							'permission' => 'send_topic',
						)
					);
				}
			)
		);
	}

	public function add_global_moderator_permissions_title()
	{
		return 'Adding 2.0 permissions for global moderators...';
	}

	public function add_global_moderator_permissions()
	{
		return array(
			array(
				'debug_title' => 'Adding profile_set_avatar for global moderators...',
				'function' => function () {
					$this->db->insert('ignore',
						'{db_prefix}permissions',
						array('id_group' => 'int', 'permission' => 'string'),
						array(array(2, 'profile_set_avatar')),
						array('id_group', 'permission')
					);
				}
			)
		);
	}

	public function preparing_hideemail_title()
	{
		return 'Removing hide email option (always on now)...';
	}

	public function preparing_hideemail()
	{
		return array(
			array(
				'debug_title' => 'Dropping column hide_email...',
				'function' => function () {
					if ($this->table->column_exists('{db_prefix}members', 'hide_email') !== false)
					{
						$this->table->remove_column('{db_prefix}members', 'hide_email');
					}
				}
			)
		);
	}

	public function attachment_folder_column_title()
	{
		return 'Changing the attachment folder column to smallint.';
	}

	public function attachment_folder_column()
	{
		return array(
			array(
				'debug_title' => 'Changing the attachment folder column to smallint.',
				'function' => function () {
					$this->table->change_column('{db_prefix}attachments',
						'id_folder',
						array(
							'type' => 'smallint',
							'size' => 5,
							'default' => 1
						)
					);
				}
			)
		);
	}

	public function repair_attachment_directories_title()
	{
		return 'Checking attachment directory settings...';
	}

	public function repair_attachment_directories()
	{
		return array(
			array(
				'debug_title' => 'Normalizing attachment directory settings...',
				'function' => function () {
					$request = $this->db->query('', '
						SELECT 
							variable, value
						FROM {db_prefix}settings
						WHERE variable IN ({array_string:variables})',
						array(
							'variables' => array('attachmentUploadDir', 'currentAttachmentUploadDir'),
						)
					);

					$values = array();
					while ($row = $this->db->fetch_assoc($request))
					{
						$values[$row['variable']] = $row['value'];
					}

					$this->db->free_result($request);

					if (!isset($values['attachmentUploadDir']))
					{
						return;
					}

					$original = $values['attachmentUploadDir'];
					$value = $original;
					$depth = 0;
					while ($depth++ < 64)
					{
						if (is_string($value))
						{
							if ($value === '')
							{
								$value = array();
								break;
							}

							$unserialized = @unserialize($value);
							if ($unserialized === false && $value !== 'b:0;')
							{
								$value = array(1 => $value);
								break;
							}

							$value = $unserialized;
							continue;
						}

						if (is_array($value) && count($value) === 1 && array_key_exists(1, $value)
							&& (is_string($value[1]) || is_array($value[1])))
						{
							$value = $value[1];
							continue;
						}

						break;
					}

					$dirs = array();
					if (is_array($value))
					{
						foreach ($value as $id => $dir)
						{
							if (is_string($dir) && $dir !== '')
							{
								$dirs[(int) $id] = $dir;
							}
						}
					}

					if (empty($dirs))
					{
						return;
					}

					$update = array();
					$serialized = serialize($dirs);
					if ($serialized !== $original)
					{
						$update['attachmentUploadDir'] = $serialized;
					}

					$current = (int) ($values['currentAttachmentUploadDir'] ?? 0);
					if ($current <= 0 || !isset($dirs[$current]))
					{
						$update['currentAttachmentUploadDir'] = max(array_keys($dirs));
					}

					if (!empty($update))
					{
						updateSettings($update);
					}
				}
			)
		);
	}

	public function preparing_member_notify_from_title()
	{
		return 'Adding notify from to members table...';
	}

	public function preparing_member_notify_from()
	{
		return array(
			array(
				'debug_title' => 'Adding new notify_from to members table...',
				'function' => function () {
					$this->table->add_column('{db_prefix}members',
						array(
							'name' => 'notify_from',
							'type' => 'tinyint',
							'size' => 4,
							'default' => 0
						),
						array(),
						'ignore'
					);
				}
			)
		);
	}

	public function preparing_errorlog_backtrace_title()
	{
		return 'Adding backtrace column to the log_errors table...';
	}

	public function preparing_errorlog_backtrace()
	{
		return array(
			array(
				'debug_title' => 'Adding new backtrace to log_errors table...',
				'function' => function () {
					$this->table->add_column('{db_prefix}log_errors',
						array(
							'name' => 'backtrace',
							'type' => 'varchar',
							'size' => 10000,
							'default' => ''
						),
						array(),
						'ignore'
					);
				}
			)
		);
	}

	public function custom_field_title()
	{
		return 'More space for custom field col_name...';
	}

	public function custom_field()
	{
		return array(
			array(
				'debug_title' => 'Altering col_name column to varchar(18)...',
				'function' => function () {
					$this->table->change_column('{db_prefix}custom_fields',
						'col_name',
						array(
							'type' => 'varchar',
							'size' => 18,
							'default' => ''
						)
					);
				}
			)
		);
	}

	public function recalculate_topic_likes_title()
	{
		return 'Recalculating topic like totals...';
	}

	public function recalculate_topic_likes()
	{
		return array(
			array(
				'debug_title' => 'Updating topics.num_likes to reflect cumulative likes on all topic messages...',
				'function' => function () {
					// Reset all topic num_likes first
					$this->db->query('', '
						UPDATE {db_prefix}topics
						SET num_likes = 0'
					);

					// Recalculate num_likes for all topics from message_likes
					$this->db->fetchQuery('
						SELECT m.id_topic, COUNT(ml.id_msg) AS total_likes
						FROM {db_prefix}message_likes AS ml
							INNER JOIN {db_prefix}messages AS m ON (m.id_msg = ml.id_msg)
						GROUP BY m.id_topic',
						[]
					)->fetch_callback(
						function ($row) {
							$this->db->query('', '
								UPDATE {db_prefix}topics
								SET num_likes = {int:total_likes}
								WHERE id_topic = {int:id_topic}',
								[
									'total_likes' => (int) $row['total_likes'],
									'id_topic' => (int) $row['id_topic'],
								]
							);
						}
					);

					// Add index on num_likes and id_board
					$this->table->add_index('{db_prefix}topics',
						array(
							'name' => 'num_likes',
							'columns' => array('num_likes', 'id_board'),
							'type' => 'key',
						)
					);
				}
			)
		);
	}

	public function post_notification_queue_title()
	{
		return 'Deferred post notifications...';
	}

	public function post_notification_queue()
	{
		return array(
			array(
				'debug_title' => 'Adding post notification queue table...',
				'function' => function () {
					$this->table->create_table('{db_prefix}post_notification_queue',
						array(
							array('name' => 'id_job', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
							array('name' => 'task_type', 'type' => 'varchar', 'size' => 20, 'default' => ''),
							array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
							array('name' => 'id_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
							array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
							array('name' => 'payload', 'type' => 'text'),
							array('name' => 'attempts', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
							array('name' => 'created', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
							array('name' => 'locked_until', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
						),
						array(
							array('name' => 'id_job', 'columns' => array('id_job'), 'type' => 'primary'),
							array('name' => 'locked_until', 'columns' => array('locked_until'), 'type' => 'key'),
						),
						array(),
						'ignore'
					);
				}
			),
			array(
				'debug_title' => 'Registering the post notifications task...',
				'function' => function () {
					$this->db->insert('ignore',
						'{db_prefix}scheduled_tasks',
						array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string'),
						array(
							array(0, 0, 5, 'm', 0, 'post_notifications'),
						),
						array('id_task')
					);

					updateSettings(array(
						'deferred_post_notifications' => '1',
					));
				}
			)
		);
	}

	public function add_sessions_last_update_index_title()
	{
		return 'Adding session cleanup index...';
	}

	public function add_sessions_last_update_index()
	{
		return array(
			array(
				'debug_title' => 'Adding last_update index to the sessions table...',
				'function' => function () {
					$this->table->add_index('{db_prefix}sessions',
						array(
							'name' => 'last_update',
							'columns' => array('last_update'),
							'type' => 'key',
						),
						array(),
						'exists'
					);
				}
			)
		);
	}

	public function add_ban_items_id_member_index_title()
	{
		return 'Adding member index to ban items...';
	}

	public function add_ban_items_id_member_index()
	{
		return array(
			array(
				'debug_title' => 'Adding id_member index to the ban_items table...',
				'function' => function () {
					$this->table->add_index('{db_prefix}ban_items',
						array(
							'name' => 'id_member',
							'columns' => array('id_member'),
							'type' => 'key',
						),
						array(),
						'exists'
					);
				}
			)
		);
	}

	public function refresh_calendar_holidays_title()
	{
		return 'Refreshing calendar holidays...';
	}

	public function refresh_calendar_holidays()
	{
		return array(
			array(
				'debug_title' => 'Removing pre-2024 year-specific holiday rows...',
				'function' => function () {
					$this->db->query('', '
						DELETE FROM {db_prefix}calendar_holidays
						WHERE title IN ({array_string:year_specific_holidays})
							AND event_date < {date:min_event_date}',
						array(
							'year_specific_holidays' => array(
								'MLK Jr. Day',
								"Presidents' Day",
								'Columbus Day',
								"Mother's Day",
								"Father's Day",
								'Summer Solstice',
								'Vernal Equinox',
								'Winter Solstice',
								'Autumnal Equinox',
								'Thanksgiving',
								'Memorial Day',
								'Labor Day',
							),
							'min_event_date' => '2024-01-01',
						)
					);
				}
			),
			array(
				'debug_title' => 'Refreshing default holiday rows...',
				'function' => function () {
					$default_holidays = array(
						array("New Year's", '0004-01-01'),
						array('Christmas', '0004-12-25'),
						array("Valentine's Day", '0004-02-14'),
						array("St. Patrick's Day", '0004-03-17'),
						array("St. Andrew's Day", '0004-11-30'),
						array('April Fools', '0004-04-01'),
						array('Earth Day', '0004-04-22'),
						array('United Nations Day', '0004-10-24'),
						array('Halloween', '0004-10-31'),
						array('Cinco de Mayo', '0004-05-05'),
						array('Flag Day', '0004-06-14'),
						array('Veterans Day', '0004-11-11'),
						array('Groundhog Day', '0004-02-02'),
						array('D-Day', '0004-06-06'),
						array('American Independence Day', '0004-07-04'),
						array('Canada Day', '0004-07-01'),
						array('Juneteenth', '0004-06-19'),
						array('Boxing Day', '0004-12-26'),
						array('MLK Jr. Day', '2024-01-15'),
						array('MLK Jr. Day', '2025-01-20'),
						array('MLK Jr. Day', '2026-01-19'),
						array('MLK Jr. Day', '2027-01-18'),
						array('MLK Jr. Day', '2028-01-17'),
						array('MLK Jr. Day', '2029-01-15'),
						array('MLK Jr. Day', '2030-01-21'),
						array('MLK Jr. Day', '2031-01-20'),
						array('MLK Jr. Day', '2032-01-19'),
						array("Presidents' Day", '2024-02-19'),
						array("Presidents' Day", '2025-02-17'),
						array("Presidents' Day", '2026-02-16'),
						array("Presidents' Day", '2027-02-15'),
						array("Presidents' Day", '2028-02-21'),
						array("Presidents' Day", '2029-02-19'),
						array("Presidents' Day", '2030-02-18'),
						array("Presidents' Day", '2031-02-17'),
						array("Presidents' Day", '2032-02-16'),
						array('Columbus Day', '2024-10-14'),
						array('Columbus Day', '2025-10-13'),
						array('Columbus Day', '2026-10-12'),
						array('Columbus Day', '2027-10-11'),
						array('Columbus Day', '2028-10-09'),
						array('Columbus Day', '2029-10-08'),
						array('Columbus Day', '2030-10-14'),
						array('Columbus Day', '2031-10-13'),
						array('Columbus Day', '2032-10-11'),
						array("Mother's Day", '2024-05-12'),
						array("Mother's Day", '2025-05-11'),
						array("Mother's Day", '2026-05-10'),
						array("Mother's Day", '2027-05-09'),
						array("Mother's Day", '2028-05-14'),
						array("Mother's Day", '2029-05-13'),
						array("Mother's Day", '2030-05-12'),
						array("Mother's Day", '2031-05-11'),
						array("Mother's Day", '2032-05-09'),
						array("Father's Day", '2024-06-16'),
						array("Father's Day", '2025-06-15'),
						array("Father's Day", '2026-06-21'),
						array("Father's Day", '2027-06-20'),
						array("Father's Day", '2028-06-18'),
						array("Father's Day", '2029-06-17'),
						array("Father's Day", '2030-06-16'),
						array("Father's Day", '2031-06-15'),
						array("Father's Day", '2032-06-20'),
						array('Summer Solstice', '2024-06-20'),
						array('Summer Solstice', '2025-06-21'),
						array('Summer Solstice', '2026-06-21'),
						array('Summer Solstice', '2027-06-21'),
						array('Summer Solstice', '2028-06-20'),
						array('Summer Solstice', '2029-06-21'),
						array('Summer Solstice', '2030-06-21'),
						array('Summer Solstice', '2031-06-21'),
						array('Summer Solstice', '2032-06-20'),
						array('Vernal Equinox', '2024-03-20'),
						array('Vernal Equinox', '2025-03-20'),
						array('Vernal Equinox', '2026-03-20'),
						array('Vernal Equinox', '2027-03-20'),
						array('Vernal Equinox', '2028-03-20'),
						array('Vernal Equinox', '2029-03-20'),
						array('Vernal Equinox', '2030-03-20'),
						array('Vernal Equinox', '2031-03-20'),
						array('Vernal Equinox', '2032-03-20'),
						array('Winter Solstice', '2024-12-21'),
						array('Winter Solstice', '2025-12-21'),
						array('Winter Solstice', '2026-12-21'),
						array('Winter Solstice', '2027-12-22'),
						array('Winter Solstice', '2028-12-21'),
						array('Winter Solstice', '2029-12-21'),
						array('Winter Solstice', '2030-12-21'),
						array('Winter Solstice', '2031-12-22'),
						array('Winter Solstice', '2032-12-21'),
						array('Autumnal Equinox', '2024-09-22'),
						array('Autumnal Equinox', '2025-09-22'),
						array('Autumnal Equinox', '2026-09-23'),
						array('Autumnal Equinox', '2027-09-23'),
						array('Autumnal Equinox', '2028-09-22'),
						array('Autumnal Equinox', '2029-09-22'),
						array('Autumnal Equinox', '2030-09-22'),
						array('Autumnal Equinox', '2031-09-23'),
						array('Autumnal Equinox', '2032-09-22'),
						array('Thanksgiving', '2024-11-28'),
						array('Thanksgiving', '2025-11-27'),
						array('Thanksgiving', '2026-11-26'),
						array('Thanksgiving', '2027-11-25'),
						array('Thanksgiving', '2028-11-23'),
						array('Thanksgiving', '2029-11-22'),
						array('Thanksgiving', '2030-11-28'),
						array('Thanksgiving', '2031-11-27'),
						array('Thanksgiving', '2032-11-25'),
						array('Memorial Day', '2024-05-27'),
						array('Memorial Day', '2025-05-26'),
						array('Memorial Day', '2026-05-25'),
						array('Memorial Day', '2027-05-31'),
						array('Memorial Day', '2028-05-29'),
						array('Memorial Day', '2029-05-28'),
						array('Memorial Day', '2030-05-27'),
						array('Memorial Day', '2031-05-26'),
						array('Memorial Day', '2032-05-31'),
						array('Labor Day', '2024-09-02'),
						array('Labor Day', '2025-09-01'),
						array('Labor Day', '2026-09-07'),
						array('Labor Day', '2027-09-06'),
						array('Labor Day', '2028-09-04'),
						array('Labor Day', '2029-09-03'),
						array('Labor Day', '2030-09-02'),
						array('Labor Day', '2031-09-01'),
						array('Labor Day', '2032-09-06'),
					);

					$all_titles = array();
					foreach ($default_holidays as $holiday)
					{
						$all_titles[$holiday[0]] = $holiday[0];
					}

					$existing_holidays = array();
					$request = $this->db->query('', '
						SELECT
							title, event_date
						FROM {db_prefix}calendar_holidays
						WHERE title IN ({array_string:all_titles})',
						array(
							'all_titles' => array_values($all_titles),
						)
					);
					while ($row = $this->db->fetch_assoc($request))
					{
						$existing_holidays[$row['title'] . '|' . $row['event_date']] = true;
					}
					$this->db->free_result($request);

					$inserts = array();
					foreach ($default_holidays as $holiday)
					{
						$key = $holiday[0] . '|' . $holiday[1];
						if (!isset($existing_holidays[$key]))
						{
							$inserts[] = $holiday;
						}
					}

					if (!empty($inserts))
					{
						$this->db->insert('ignore',
							'{db_prefix}calendar_holidays',
							array('title' => 'string', 'event_date' => 'date'),
							$inserts,
							array('id_holiday')
						);
					}
				}
			)
		);
	}

	public function refresh_spiders_title()
	{
		return 'Refreshing spider/user-agent list...';
	}

	public function refresh_spiders()
	{
		return array(
			array(
				'debug_title' => 'Adding and updating 2.0 spider user agents...',
				'function' => function () {
					$spiders = array(
						array('Amazon', 'Amazonbot'),
						array('Anthropic-AI', 'anthropic-ai'),
						array('Anthropic-AI (Bot)', 'ClaudeBot'),
						array('Anthropic-AI (Claude)', 'claude-Web'),
						array('Apple', 'Applebot'),
						array('Baidu', 'Baiduspider'),
						array('Bing', 'bingbot'),
						array('Bing (Preview)', 'BingPreview'),
						array('CCBot', 'CCBot'),
						array('Diffbot', 'Diffbot'),
						array('DoCoMo', 'DoCoMo'),
						array('DuckDuckGo', 'duckduckgo'),
						array('DuckDuckGo (Assist)', 'DuckAssistBot'),
						array('Ecosia', 'Ecosia'),
						array('Exabot', 'Exabot'),
						array('Google', 'Googlebot'),
						array('Google (AdSense)', 'Mediapartners-Google'),
						array('Google (Adwords)', 'AdsBot-Google'),
						array('Google (Bard)', 'Google-Extended'),
						array('Google (Image)', 'Googlebot-Image'),
						array('Google (ImageProxy)', 'GoogleImageProxy'),
						array('Google (Mobile)', 'Googlebot-Mobile'),
						array('Google (News)', 'Googlebot-News'),
						array('Google (Video)', 'Googlebot-Video'),
						array('Gravityscan', 'Gravityscan'),
						array('InternetArchive', 'ia_archiver'),
						array('Jakarta', 'Jakarta Commons'),
						array('Kraken', 'Kraken'),
						array('LinkedIn', 'LinkedInBot'),
						array('MegaIndex', 'MegaIndex.ru'),
						array('Meta/Facebook', 'FacebookBot'),
						array('Meta/Facebook', 'meta-externalagent'),
						array('Meta/Facebook (Hit)', 'facebookexternalhit'),
						array('MSN', 'msnbot'),
						array('MSN (Mobile)', 'MSNBOT_Mobile'),
						array('Omgili', 'Omgili'),
						array('Open-AI (Bot)', 'GPTBot'),
						array('Open-AI (SearchBot)', 'OAI-SearchBot'),
						array('Open-AI (User)', 'ChatGPT-User'),
						array('Perplexity (User)', 'Perplexity-User'),
						array('PerplexityBot (Bot)', 'PerplexityBot'),
						array('Slack', 'Slackbot'),
						array('Sogou', 'Sogou'),
						array('Teoma', 'teoma'),
						array('Tik-Tok', 'Bytespider'),
						array('Timpi', 'TimpiBot'),
						array('Twitter', 'TwitterBot'),
						array('Yahoo!', 'slurp'),
						array('Yahoo! (Blogs)', 'Yahoo-Blogs'),
						array('Yahoo! (Feeds)', 'YahooFeedSeeker'),
						array('Yahoo! (Image)', 'Yahoo-MMCrawler'),
						array('Yahoo! (Mobile)', 'YahooSeeker/M1A1-R2D2'),
						array('Yandex', 'YandexBot'),
						array('Yandex (Blogs)', 'YandexBlogs'),
						array('Yandex (Images)', 'YandexImages'),
						array('Yandex (Media)', 'YandexMedia'),
						array('Yandex (Video)', 'YandexVideo'),
					);

					$existing = array();
					$request = $this->db->query('', '
						SELECT
							id_spider, spider_name, user_agent
						FROM {db_prefix}spiders',
						array()
					);
					while ($row = $this->db->fetch_assoc($request))
					{
						$existing[strtolower($row['user_agent'])] = $row;
					}
					$this->db->free_result($request);

					$inserts = array();
					foreach ($spiders as $spider)
					{
						$key = strtolower($spider[1]);
						if (isset($existing[$key]))
						{
							if ($existing[$key]['spider_name'] !== $spider[0])
							{
								$this->db->query('', '
									UPDATE {db_prefix}spiders
									SET spider_name = {string:spider_name}
									WHERE id_spider = {int:id_spider}',
									array(
										'spider_name' => $spider[0],
										'id_spider' => $existing[$key]['id_spider'],
									)
								);
							}
						}
						else
						{
							$inserts[] = array($spider[0], $spider[1], '');
						}
					}

					if (!empty($inserts))
					{
						$this->db->insert('ignore',
							'{db_prefix}spiders',
							array('spider_name' => 'string', 'user_agent' => 'string', 'ip_info' => 'string'),
							$inserts,
							array('id_spider')
						);
					}
				}
			)
		);
	}

	public function drop_secret_question_columns_title()
	{
		return 'Removing obsolete secret question columns...';
	}

	public function drop_secret_question_columns()
	{
		return array(
			array(
				'debug_title' => 'Dropping members.secret_question and members.secret_answer...',
				'function' => function () {
					if ($this->table->column_exists('{db_prefix}members', 'secret_question') !== false)
					{
						$this->table->remove_column('{db_prefix}members', 'secret_question');
					}

					if ($this->table->column_exists('{db_prefix}members', 'secret_answer') !== false)
					{
						$this->table->remove_column('{db_prefix}members', 'secret_answer');
					}
				}
			)
		);
	}
}
