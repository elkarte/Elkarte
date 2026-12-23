<?php

/**
 * This defines the methods required by a class that establishes the connection
 * to a database.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Database;

/**
 * Contract for database connection implementations.
 *
 * Connection classes establish a connection to the configured database and
 * return the query object used to run statements against it.
 *
 * @package ElkArte\Database
 */
interface ConnectionInterface
{
	/**
	 * Initializes a database connection.
	 * It returns the connection, if successful.
	 *
	 * @param string $db_server
	 * @param string $db_name
	 * @param string $db_user
	 * @param string $db_passwd
	 * @param string $db_prefix
	 * @param array $db_options
	 *
	 * @return QueryInterface|null
	 */
	public static function initiate($db_server, $db_name, $db_user, $db_passwd, $db_prefix, $db_options = []);
}
