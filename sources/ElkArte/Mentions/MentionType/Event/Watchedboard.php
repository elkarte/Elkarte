<?php

/**
 * Handles mentions of Watched Boards
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Mentions\MentionType\Event;

use ElkArte\Mentions\MentionType\AbstractEventBoardAccess;

/**
 * Class WatchedBoard
 *
 * Handles viewing of watched topics/board mentions only, email is done separately
 */
class Watchedboard extends AbstractEventBoardAccess
{
	/** {@inheritDoc} */
	protected static $_type = 'watchedboard';

	/** {@inheritDoc} */
	protected function _replaceMsg($row): string
	{
		// Select the reply text while retaining the stored watched-board mention type.
		if (!empty($row['id_first_msg']) && (int) $row['id_target'] !== (int) $row['id_first_msg'])
		{
			$row['mention_type'] = 'watchedboard_reply';
		}

		return parent::_replaceMsg($row);
	}
}
