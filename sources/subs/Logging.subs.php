<?php

/**
 * This file contains some useful functions for logging.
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

use ElkArte\User;

/**
 * Delete expired/outdated session from log_online
 *
 * @param string $session_id
 */
function deleteLogOnlineInterval($session_id)
{
	global $modSettings;

	$db = database();

	$db->fetchQuery('
		DELETE FROM {db_prefix}log_online
		WHERE log_time < {int:log_time}
			AND session != {string:session}',
		[
			'log_time' => time() - $modSettings['lastActive'] * 60,
			'session' => $session_id,
		]
	);
}

/**
 * Update a users entry in the online log
 *
 * @param string $session_id
 * @param string $serialized
 */
function updateLogOnline($session_id, $serialized)
{
	$db = database();

	$request = $db->query('', '
		UPDATE {db_prefix}log_online
		SET
			log_time = {int:log_time},
			ip = {string:ip},
			url = {string:url}
		WHERE session = {string:session}',
		[
			'log_time' => time(),
			'ip' => User::$info->ip,
			'url' => $serialized,
			'session' => $session_id,
		]
	);

	// Guess it got deleted.
	if ($request->affected_rows() == 0)
	{
		$_SESSION['log_time'] = 0;
	}
}

/**
 * Insert or update a user's entry in the online log.
 *
 * @param string $session_id
 * @param string $serialized
 * @param bool $do_delete
 */
function insertdeleteLogOnline($session_id, $serialized, $do_delete = false)
{
	$db = database();

	// If a global interval cleanup is requested, run it via the dedicated function
	if ($do_delete)
	{
		deleteLogOnlineInterval($session_id);
	}

	// If this is a logged-in member, clear any older/other sessions they may have had
	if (!empty(User::$info->id))
	{
		$db->query('', '
			DELETE FROM {db_prefix}log_online
			WHERE id_member = {int:current_member}
				AND session != {string:session}',
			[
				'current_member' => User::$info->id,
				'session' => $session_id,
			]
		);
	}

	// Replace the row with fresh data or insert a new one if it doesn't exist
	$db->replace(
		'{db_prefix}log_online',
		['session' => 'string',	'id_member' => 'int', 'id_spider' => 'int', 'log_time' => 'int', 'ip' => 'string', 'url' => 'string'],
		[$session_id, User::$info->id, empty($_SESSION['id_robot']) ? 0 : $_SESSION['id_robot'], time(), User::$info->ip, $serialized],
		['session']
	);
}

/**
 * Update the system tracking statistics
 *
 * - Used by trackStats
 *
 * @param array $update_parameters
 * @param string $setStringUpdate
 * @param array $insert_keys
 * @param array $cache_stats
 * @param string $date
 */
function updateLogActivity($update_parameters, $setStringUpdate, $insert_keys, $cache_stats, $date)
{
	$db = database();

	$request = $db->query('', '
		UPDATE {db_prefix}log_activity
		SET ' . $setStringUpdate . '
		WHERE date = {date:current_date}',
		$update_parameters
	);

	if ($request->affected_rows() === 0)
	{
		$db->insert('ignore',
			'{db_prefix}log_activity',
			array_merge($insert_keys, ['date' => 'date']),
			array_merge($cache_stats, [$date]),
			['date']
		);
	}
}

/**
 * Actualize login history, for the passed member and IPs.
 *
 * - It will log it as entry for the current time.
 *
 * @param int $id_member
 * @param string $ip
 * @param string $ip2
 */
function logLoginHistory($id_member, $ip, $ip2)
{
	$db = database();

	$db->insert('insert',
		'{db_prefix}member_logins',
		[
			'id_member' => 'int', 'time' => 'int', 'ip' => 'string', 'ip2' => 'string',
		],
		[
			$id_member, time(), $ip, $ip2
		],
		[
			'id_member', 'time'
		]
	);
}

/**
 * Checks if a messages or topic has been reported
 *
 * @param string $msg_id
 * @param string $topic_id
 * @param string $type
 *
 * @return bool
 */
function loadLogReported($msg_id, $topic_id, $type = 'msg')
{
	$db = database();

	$request = $db->query('', '
		SELECT 
			id_report
		FROM {db_prefix}log_reported
		WHERE {raw:column_name} = {int:reported}
			AND type = {string:type}
		LIMIT 1',
		[
			'column_name' => !empty($msg_id) ? 'id_msg' : 'id_topic',
			'reported' => !empty($msg_id) ? $msg_id : $topic_id,
			'type' => $type,
		]
	);
	$num = $request->num_rows();
	$request->free_result();

	return ($num > 0);
}

/**
 * Log a change to the forum, such as moderation events or administrative changes.
 *
 * @param array $inserts
 */
function insertLogActions($inserts)
{
	$db = database();

	$db->insert('',
		'{db_prefix}log_actions',
		[
			'log_time' => 'int', 'id_log' => 'int', 'id_member' => 'int', 'ip' => 'string-16', 'action' => 'string',
			'id_board' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'extra' => 'string-65534',
		],
		$inserts,
		['id_action']
	);

	return $db->insert_id('{db_prefix}log_actions');
}

/**
 * Removes the current user's online log entry.
 *
 * @return void
 */
function deleteMemberLogOnline()
{
	$db = database();

	$db->query('', '
		DELETE FROM {db_prefix}log_online
		WHERE id_member = {int:current_member}',
		[
			'current_member' => User::$info->id,
		]
	);
}

/**
 * Delete expired/outdated session from log_online
 *
 * @param string $session
 * @package Authorization
 */
function deleteOnline($session)
{
	$db = database();

	$db->query('', '
		DELETE FROM {db_prefix}log_online
		WHERE session = {string:session}',
		[
			'session' => $session,
		]
	);
}

/**
 * Set the passed users online or not, in the online log table
 *
 * @param int[]|int $ids ids of the member(s) to log
 * @param bool $on = false if true, add the user(s) to online log, if false, remove 'em
 * @package Authorization
 */
function logOnline($ids, $on = false)
{
	$db = database();

	if (!is_array($ids))
	{
		$ids = [$ids];
	}

	if (empty($on))
	{
		// set the user(s) out of log_online
		$db->query('', '
			DELETE FROM {db_prefix}log_online
			WHERE id_member IN ({array_int:members})',
			[
				'members' => $ids,
			]
		);
	}
}
