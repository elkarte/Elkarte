<?php

/**
 * Class that centralize the "notification" process.
 * ... or at least tries to.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Notifiers;

use ElkArte\Database\QueryInterface;
use ElkArte\Mentions\MentionType\NotificationInterface;
use ElkArte\Notifications\NotificationsTask;
use ElkArte\UserInfo;

/**
 * Class Notifications
 *
 * Core area for notifications, defines the abstract model
 */
abstract class AbstractNotifier implements NotifierInterface
{
	/** @var string[] Hash defining what is needed to build the message */
	public $lang_data;

	/** @var QueryInterface The database object */
	protected $db;

	/** @var UserInfo The current user data */
	protected $user;

	/**
	 * Creates a new notifier using the supplied database connection and user data.
	 *
	 * @param QueryInterface $db The database connection used by the notifier.
	 * @param UserInfo $user The user data used by the notifier.
	 */
	public function __construct(QueryInterface $db, UserInfo $user)
	{
		$this->db = $db;
		$this->user = $user;
	}

	/**
	 * {@inheritDoc}
	 */
	abstract public function send(NotificationInterface $obj, NotificationsTask $task, $bodies);
}
