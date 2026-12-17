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

/**
 * Show the main page with the reminder form.
 */
function template_reminder()
{
	global $context, $txt, $scripturl;

	echo '
	<form action="', $scripturl, '?action=reminder;sa=picktype" method="post" accept-charset="UTF-8">
		<div class="login">
			<h2 class="category_header">', $txt['authentication_reminder'], '</h2>
			<div class="well">
				<p class="description">', $txt['password_reminder_desc'], '</p>
				<div class="form_field">
					<input type="text" id="user" name="user" size="30" class="input_text" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="', $txt['user_email'], '"/>
					<label for="user">', $txt['user_email'], '</label>
				</div>
				<div class="submitbutton">
					<input type="submit" value="', $txt['reminder_continue'], '" />
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '" />
					<input type="hidden" name="', $context['remind_token_var'], '" value="', $context['remind_token'], '" />
				</div>
			</div>
		</div>
	</form>';
}

/**
 * Page to allow to pick a reminder.
 */
function template_reminder_pick()
{
	global $context, $txt, $scripturl;

	echo '
	<form action="', $scripturl, '?action=reminder;sa=picktype" method="post" accept-charset="UTF-8">
		<div class="login">
			<h2 class="category_header">', $txt['authentication_reminder'], '</h2>
			<div class="well">
				<p><strong>', $txt['authentication_options'], ':</strong></p>
				<p>
					<input type="radio" name="reminder_type" id="reminder_type_email" value="email" checked="checked" />
					<label for="reminder_type_email">', $txt['authentication_' . $context['account_type'] . '_email'], '</label>
				</p>
				<p>
					<input type="radio" name="reminder_type" id="reminder_type_secret" value="secret" />
					<label for="reminder_type_secret">', $txt['authentication_' . $context['account_type'] . '_secret'], '</label>
				</p>
				<div class="submitbutton">
					<input type="submit" value="', $txt['reminder_continue'], '" />
					<input type="hidden" name="uid" value="', $context['current_member']['id'], '" />
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '" />
					<input type="hidden" name="', $context['remind_token_var'], '" value="', $context['remind_token'], '" />
				</div>
			</div>
		</div>
	</form>';
}

/**
 * Inform the user that reminder has been sent.
 */
function template_sent()
{
	global $context;

	echo '
		<div class="login" id="reminder_sent">
			<h2 class="category_header">' . $context['page_title'] . '</h2>
			<p class="information">' . $context['description'] . '</p>
		</div>';
}

/**
 * Allow to set a password.
 */
function template_set_password()
{
	global $context, $txt, $scripturl, $modSettings;

	echo '
	<form id="reminder_form" action="', $scripturl, '?action=reminder;sa=setpassword2" name="reminder_form" method="post" accept-charset="UTF-8">
		<div class="login">
			<h2 class="category_header">', $context['page_title'], '</h2>
			<div class="well">
				<dl>
					<dt>
						<label for="elk_autov_pwmain">', $txt['choose_pass'], ':</label>
 					</dt>
					<dd>
						<input id="elk_autov_pwmain" type="password" name="passwrd1" size="22" class="input_password" autocomplete="new-password" />
						<span id="elk_autov_pwmain_div" class="hide">
							<i id="elk_autov_pwmain_img" class="icon i-warn" alt="*"></i>
						</span>
					</dd>
					<dt>
						<label for="elk_autov_pwverify">', $txt['verify_pass'], ':</label>
					</dt>
					<dd>
						<input id="elk_autov_pwverify" type="password" name="passwrd2"  size="22" class="input_password" autocomplete="new-password" />
						<span id="elk_autov_pwverify_div" class="hide">
							<i id="elk_autov_pwverify_img" class="icon i-warn" alt="*"></i>
						</span>
					</dd>';

	if (!empty($modSettings['enableOTP']))
	{
		echo '
					<dt>
						<label for="otp">', $txt['disable_otp'], ':</label>
					</dt>
					<dd>
						<input id="otp" type="checkbox"  name="otp" />
					</dd>';
	}

	echo '
				</dl>
				<div class="centertext">
					<input type="submit" value="', $txt['save'], '" />
				</div>
			</div>
		</div>
		<input type="hidden" name="code" value="', $context['code'], '" />
		<input type="hidden" name="u" value="', $context['memID'], '" />
		<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '" />
		<input type="hidden" name="', $context['remind-sp_token_var'], '" value="', $context['remind-sp_token'], '" />
	</form>
	<script>
		var regTextStrings = {
			"password_short": "', $txt['registration_password_short'], '",
			"password_long": "', $txt['registration_password_long'], '",
			"password_reserved": "', $txt['registration_password_reserved'], '",
			"password_numbercase": "', $txt['registration_password_numbercase'], '",
			"password_no_match": "', $txt['registration_password_no_match'], '",
			"password_valid": "', $txt['registration_password_valid'], '"
		};

		var verificationHandle = new elkRegister("reminder_form", ', empty($modSettings['password_strength']) ? 0 : $modSettings['password_strength'], ', regTextStrings);
	</script>';
}

/**
 * Show a page to allow a new password to be entered.
 */
function template_ask()
{
	global $context, $txt, $scripturl, $modSettings;

	echo '
	<form id="creator" action="', $scripturl, '?action=reminder;sa=secret2" method="post" accept-charset="UTF-8" name="creator">
		<div class="login">
			<h2 class="category_header">', $txt['authentication_reminder'], '</h2>
			<div class="well">
				<p class="smalltext">', $txt['enter_new_password'], '</p>
				<dl>
					<p class="description">
						<strong>', $txt['secret_question'], ':</strong> ', $context['secret_question'], '
					</p>
					<div class="form_field">
						<input type="text" name="secret_answer" size="22" class="input_text" placeholder="', $txt['secret_answer'], '"/>
						<label for="secret_answer">', $txt['secret_answer'], '</label>
					</div>';

	if ($context['account_type'] === 'password')
	{
		echo '
					<div class="form_field w_icon">
						<input type="password" name="passwrd1" id="elk_autov_pwmain" size="22" class="input_password" placeholder="', $txt['choose_pass'], '" autocomplete="new-password" />
						<label for="elk_autov_pwmain">', $txt['choose_pass'], '</label>
						<span id="elk_autov_pwmain_div" class="hide">
							<i id="elk_autov_pwmain_img" class="icon i-warn" alt="*"></i>
						</span>
					</div>
					<div class="form_field w_icon">
						<input type="password" name="passwrd2" id="elk_autov_pwverify" size="22" class="input_password" placeholder="', $txt['verify_pass'], '" autocomplete="new-password" />
						<label for="elk_autov_pwverify">', $txt['verify_pass'], '</label>
						<span id="elk_autov_pwverify_div" class="hide">
							<i id="elk_autov_pwverify_img" class="icon i-check" alt="*"></i>
						</span>
					</div>';
	}

	echo '

				<div class="submitbutton">
					<input type="submit" value="', $txt['save'], '" />
					<input type="hidden" name="uid" value="', $context['remind_user'], '" />
					<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '" />
					<input type="hidden" name="', $context['remind-sai_token_var'], '" value="', $context['remind-sai_token'], '" />
				</div>
			</div>
		</div>
	</form>';

	if ($context['account_type'] === 'password')
	{
		echo '
<script>
	var regTextStrings = {
		"password_short": "', $txt['registration_password_short'], '",
		"password_long": "', $txt['registration_password_long'], '",
		"password_reserved": "', $txt['registration_password_reserved'], '",
		"password_numbercase": "', $txt['registration_password_numbercase'], '",
		"password_no_match": "', $txt['registration_password_no_match'], '",
		"password_valid": "', $txt['registration_password_valid'], '"
	};

	var verificationHandle = new elkRegister("creator", ', empty($modSettings['password_strength']) ? 0 : $modSettings['password_strength'], ', regTextStrings);
</script>';
	}
}
