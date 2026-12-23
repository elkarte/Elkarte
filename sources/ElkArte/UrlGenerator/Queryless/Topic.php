<?php

/**
 * Semantic representation of topic URLs
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\UrlGenerator\Queryless;

/**
 * Builds queryless topic URLs in the form topic,<id>.<start>.html and appends
 * any remaining query parameters.
 *
 * @package ElkArte\UrlGenerator\Queryless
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
		$url = 'topic,' . $params['topic'] . (empty($params['start']) ? '.0' : '.' . $params['start']) . '.html';
		unset($params['subject'], $params['topic'], $params['start']);

		return $url . $this->generateQuery($params);
	}
}
