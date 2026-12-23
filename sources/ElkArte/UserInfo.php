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

namespace ElkArte;

use ElkArte\Helper\ValuesContainer;

/**
 * This class holds all the data belonging to a certain member.
 */
class UserInfo extends ValuesContainer
{
	/**
	 * Checks whether the member has not logged in yet.
	 *
	 * @return bool
	 */
	public function isFirstLogin(): bool
	{
		return $this->data['last_login'] === 0;
	}

	/**
	 * Validates that a user can moderate
	 *
	 * @param bool $postmodActive
	 * @return bool
	 */
	public function canMod($postmodActive): bool
	{
		return allowedTo('access_mod_center')
			|| ((isset($this->data['is_guest']) && $this->data['is_guest'] === false)
				&& !empty($this->data['mod_cache'])
				&& ($this->data['mod_cache']['gq'] !== '0=1'
					|| $this->data['mod_cache']['bq'] !== '0=1'
					|| ($postmodActive && !empty($this->data['mod_cache']['ap'])))
			);
	}
}
