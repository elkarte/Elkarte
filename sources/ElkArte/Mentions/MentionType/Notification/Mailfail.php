<?php

/**
 * Handles notifying users who have had email notifications disabled for failure to deliver
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Mentions\MentionType\Notification;

use ElkArte\Mentions\MentionType\AbstractNotificationMessage;

/**
 * Class Mailfail
 *
 * Handles notifying users who have had email notifications disabled for failure to deliver
 */
class Mailfail extends AbstractNotificationMessage
{
	/** {@inheritDoc} */
	protected static $_type = 'mailfail';

	/**
	 * {@inheritDoc}
	 * No need to send emails, because we have just disabled email notifications for this user.
	 */
	public function getNotificationBody($lang_data, $members)
	{
		return $this->_getNotificationStrings('', [
			'subject' => static::$_type,
			'body' => static::$_type],
			$members, $this->_task);
	}

	/**
	 * Determines whether the given notification method is disallowed for mail failure notices.
	 *
	 * Email delivery methods are disallowed because the member's email notifications
	 * have already been disabled after delivery failures.
	 *
	 * @param string $method The notification method being checked.
	 *
	 * @return bool True for email delivery methods, false otherwise.
	 */
	public static function isNotAllowed($method)
	{
		// Don't let mailfail be allowed to send email.
		return $method === 'email' || $method === 'emaildaily' || $method === 'emailweekly';
	}
}
