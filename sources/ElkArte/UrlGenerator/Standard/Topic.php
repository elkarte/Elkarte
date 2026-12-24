<?php

/**
 * Standard representation of topic URLs
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\UrlGenerator\Standard;

/**
 * Builds standard topic URLs from the topic ID and optional pagination start,
 * then appends remaining query parameters.
 *
 * @package ElkArte\UrlGenerator\Standard
 */
class Topic extends Standard
{
	/** {@inheritDoc} */
	protected $_types = ['topic'];

	/**
	 * {@inheritDoc}
	 */
	public function generate($params)
	{
		$params['topic'] .= (empty($params['start']) ? '' : '.' . $params['start']);
		unset($params['start'], $params['subject']);

		return $this->generateQuery($params);
	}
}
