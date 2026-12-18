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
			<p class="infobox">', $txt['password_reminder_desc'], '</p>
			<div class="well">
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
			<div class="content">
				<dl class="settings">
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
