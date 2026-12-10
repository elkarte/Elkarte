<?php

/**
 * Utility class for search functionality.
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

namespace ElkArte\Search;

use ElkArte\Database\QueryInterface;
use ElkArte\Exceptions\Exception;
use ElkArte\Helper\DataValidator;
use ElkArte\Helper\HttpReq;
use ElkArte\Helper\Util;
use ElkArte\Helper\ValuesContainer;
use ElkArte\User;

/**
 * Actually do the searches
 */
class SearchParams extends ValuesContainer
{
	/** @var string the db query for members */
	public $_userQuery = '';

	/** @var string The db query for brd's */
	public $_boardQuery = '';

	/** @var int Needed to calculate relevance */
	public $_minMsg = 0;

	/** @var int The minimum message id we will search, needed to calculate relevance */
	public $_minMsgID = 0;

	/** @var int The maximum message ID we will search, needed to calculate relevance */
	public $_maxMsgID = 0;

	/** @var int Message "age" via ID, given bounds, needed to calculate relevance */
	public $_recentMsg = 0;

	/** @var int[] */
	public $_memberlist = [];

	/** @var QueryInterface|null */
	protected $_db;

	/** @var HttpReq HttpReq instance */
	protected $_req;

	/**
	 * $_search_params will carry all settings that differ from the default search parameters.
	 * That way, the URLs involved in a search page will be kept as short as possible.
	 *
	 * @var mixed
	 */
	protected $_search_params = [];

	/**
	 * Constructor
	 *
	 * @param string $_search_string The string containing encoded search params
	 * @package Search
	 */
	public function __construct(protected $_search_string)
	{
		$this->_db = database();
		$this->prepare();
		$this->data = &$this->_search_params;
		$this->_req = HttpReq::instance();
	}

	/**
	 * Extract search params from a string
	 */
	protected function prepare(): void
	{
		// Due to IE's 2083-character limit, we have to compress long search strings
		$temp_params = base64_decode(str_replace(['-', '_', '.'], ['+', '/', '='], $this->_search_string));

		// Test for gzuncompress failing, our ErrorException will die on any E_WARNING with no
		// Exception, so turn it off/on for this check.
		set_error_handler(static function () { /* ignore errors */ });
		try
		{
			$check = gzuncompress($temp_params);
		}
		catch (\Exception)
		{
			$check = $temp_params;
		}
		finally
		{
			restore_error_handler();
		}

		$decoded = json_decode($check, true);
		$this->_search_params = is_array($decoded) ? $this->sanitizeDecodedParams($decoded) : [];
	}

	/**
	 * Whitelist and sanitize parameters decoded from a search blob.
	 *
	 * @param array $params
	 * @return array
	 */
	protected function sanitizeDecodedParams(array $params): array
	{
		$validator = new DataValidator();
		$validator->sanitation_rules([
			'search' => 'trim',
			'topic' => 'intval',
			'minage' => 'intval',
			'maxage' => 'intval',
			'advanced' => 'intval',
			'searchtype' => 'intval',
			'userspec' => 'trim',
			'show_complete' => 'boolval',
			'subject_only' => 'boolval',
			'sort' => 'trim',
			'sort_dir' => 'trim',
			'search_selection' => 'trim',
			'sd_topic' => 'intval',
			'brd' => 'intval',
			'sd_brd' => 'intval',
		]);
		$validator->input_processing([
			'brd' => 'array',
			'sd_brd' => 'array',
		]);
		$validator->validate($params);
		$data = $validator->validation_data();

		$clean = [];

		if (!empty($params['search']) && is_string($params['search']))
		{
			$clean['search'] = $data['search'];
		}

		if (!empty($params['topic']) && !empty($data['topic']) && $data['topic'] > 0)
		{
			$clean['topic'] = $data['topic'];
		}

		if (isset($params['minage']) && is_numeric($params['minage']))
		{
			$clean['minage'] = $data['minage'];
		}

		if (isset($params['maxage']) && is_numeric($params['maxage']))
		{
			$clean['maxage'] = $data['maxage'];
		}

		if (isset($params['advanced']))
		{
			$clean['advanced'] = empty($data['advanced']) ? 0 : 1;
		}

		if (isset($params['searchtype']))
		{
			$clean['searchtype'] = $data['searchtype'] === 2 ? 2 : 1;
		}

		if (!empty($params['userspec']) && is_string($params['userspec']) && $data['userspec'] !== '')
		{
			$clean['userspec'] = $data['userspec'];
		}

		if (!empty($data['show_complete']))
		{
			$clean['show_complete'] = true;
		}

		if (!empty($data['subject_only']))
		{
			$clean['subject_only'] = true;
		}

		if (!empty($params['sort']) && is_string($params['sort']) && $data['sort'] !== '')
		{
			$clean['sort'] = $data['sort'];
		}

		if (!empty($params['sort_dir']) && is_string($params['sort_dir']))
		{
			$clean['sort_dir'] = strtolower($data['sort_dir']) === 'asc' ? 'asc' : 'desc';
		}

		if (!empty($params['brd']) && is_array($params['brd']) && is_array($data['brd'] ?? null))
		{
			$clean['brd'] = array_values(array_filter($data['brd']));
		}

		if (!empty($params['search_selection']) && is_string($params['search_selection']) && $data['search_selection'] !== '')
		{
			$clean['search_selection'] = $data['search_selection'];
		}

		if (!empty($params['sd_topic']) && !empty($data['sd_topic']) && $data['sd_topic'] > 0)
		{
			$clean['sd_topic'] = $data['sd_topic'];
		}

		if (!empty($params['sd_brd']) && is_array($params['sd_brd']) && is_array($data['sd_brd'] ?? null))
		{
			$clean['sd_brd'] = array_values(array_filter($data['sd_brd']));
		}

		return $clean;
	}

	/**
	 * Encodes search params ($this->_search_params) in a URL-compatible way
	 *
	 * @param array $search build param index with specific search term (did you mean?)
	 *
	 * @return string - the encoded string to be appended to the URL
	 */
	public function compileURL($search = []): string
	{
		$temp_params = $this->_search_params;

		if (!empty($search))
		{
			$temp_params['search'] = implode(' ', $search);
		}

		// *** Encode all search params
		// All search params have been checked, let's compile them to a single string.
		$encoded = json_encode($temp_params);

		// Due to some potential browser/server limitations, attempt to compress
		// old IE's 2083-character limit; we have to compress long search
		set_error_handler(static function () { /* ignore errors */ });
		try
		{
			$compressed = gzcompress($encoded);
		}
		catch (\Exception)
		{
			$compressed = $encoded;
		}
		finally
		{
			restore_error_handler();
		}

		return str_replace(['+', '/', '='], ['-', '_', '.'], base64_encode($compressed));
	}

	/**
	 * Merge search params extracted with SearchParams::prepare
	 * with those present in the $param array (usually $_REQUEST['params'])
	 *
	 * @param array $params - An array of search parameters
	 * @param int $recentPercentage - A coefficient to calculate the lowest message id to start search from
	 * @param int $maxMembersToSearch - The maximum number of members to consider when multiple is found
	 */
	public function merge($params, $recentPercentage, $maxMembersToSearch): void
	{
		global $modSettings;

		// Determine the search settings from the form or get params
		$this->cleanParams($params);
		$this->setAdvanced($params);
		$this->setSearchType($params);
		$this->setMinMaxAge($params);
		$this->setTopic($params);
		$this->setUser($params);

		// If there's no specific user, then don't mention it in the main query.
		if (empty($this->_search_params['userspec']))
		{
			$this->_userQuery = '';
		}
		else
		{
			$this->buildUserQuery($maxMembersToSearch);
		}

		// Ensure that boards are an array of integers (or nothing).
		$query_boards = $this->setBoards($params);

		// What boards are we searching in, all, selected, limited due to a topic?
		$this->_search_params['brd'] = $this->setTopicBoardLimit($query_boards);
		$this->_boardQuery = $this->setBoardQuery();

		$this->_search_params['show_complete'] = !empty($this->_search_params['show_complete']) || !empty($params['show_complete']);
		$this->_search_params['subject_only'] = !empty($this->_search_params['subject_only']) || !empty($params['subject_only']);

		// Get the sorting parameters right. Default to sort by relevance descending.
		$this->setSortAndDirection($params);

		// Determine some values needed to calculate the relevance.
		$this->_minMsg = (int) ceil((1 - $recentPercentage) * $modSettings['maxMsgID']);
		$this->_recentMsg = $modSettings['maxMsgID'] - $this->_minMsg;

		// *** Parse the search query
		call_integration_hook('integrate_search_params', [&$this->_search_params]);

		// What are we searching for?
		$this->_search_params['search'] = $this->setSearchTerm();
	}

	/**
	 * Cast the passed params to what we demand they be
	 *
	 * @param mixed $params
	 */
	public function cleanParams(&$params): void
	{
		checkSession('get');

		$validator = new DataValidator();

		// Convert dates to days between now and ...
		// Date pickers submit "YYYY-MM-DD" strings. The form labels are "Date between [minage] and [maxage]"
		// (from/to), but internally minage = minimum age (youngest allowed) and maxage = maximum age (oldest allowed).
		// That means a "from" date is the oldest allowed (max age) and a "to" date is the youngest allowed (min age).
		$minIsDate = isset($params['minage']) && $params['minage'] !== '' && !is_numeric($params['minage']);
		$maxIsDate = isset($params['maxage']) && $params['maxage'] !== '' && !is_numeric($params['maxage']);

		$minage = $this->daysBetween($params['minage'] ?? null, 0);
		$maxage = $this->daysBetween($params['maxage'] ?? null, 9999);

		if ($minIsDate || $maxIsDate)
		{
			$params['minage'] = $maxIsDate ? $maxage : 0;
			$params['maxage'] = $minIsDate ? $minage : 9999;
		}
		else
		{
			$params['minage'] = $minage;
			$params['maxage'] = $maxage;
		}

		$validator->sanitation_rules([
			'advanced' => 'intval',
			'searchtype' => 'intval',
			'minage' => 'intval',
			'maxage' => 'intval',
			'search_selection' => 'trim',
			'topic' => 'intval',
			'sd_topic' => 'intval',
			'userspec' => 'trim',
			'brd' => 'intval',
			'sort' => 'trim',
			'show_complete' => 'boolval',
			'sd_brd' => 'intval'
		]);
		$validator->input_processing([
			'brd' => 'array',
			'sd_brd' => 'array'
		]);
		$validator->validate($params);

		$params = array_replace((array) $params, $validator->validation_data());
	}

	/**
	 * Sets if using the advanced search mode
	 *
	 * @param mixed $params
	 */
	public function setAdvanced($params): void
	{
		// Store whether simple search was used (needed if the user wants to do another query).
		if (!isset($this->_search_params['advanced']))
		{
			$this->_search_params['advanced'] = empty($params['advanced']) ? 0 : 1;
		}
	}

	/**
	 * Set the search type to all or any
	 *
	 * @param mixed $params
	 */
	public function setSearchType($params): void
	{
		// 1 => 'allwords' (default, don't set as param) / 2 => 'anywords'.
		if (!empty($this->_search_params['searchtype']) || (!empty($params['searchtype']) && $params['searchtype'] === 2))
		{
			$this->_search_params['searchtype'] = 2;
		}
	}

	/**
	 * Sets the timeline to search in, if any, for messages
	 *
	 * @param mixed $params
	 */
	public function setMinMaxAge($params): void
	{
		// Minimum age of messages. Default to zero (don't set param in that case).
		if (!empty($this->_search_params['minage']) || (!empty($params['minage']) && $params['minage'] > 0))
		{
			$this->_search_params['minage'] = empty($this->_search_params['minage']) ? $params['minage'] : $this->_search_params['minage'];
		}

		// Maximum age of messages. Default to infinite (9999 days: param not set).
		if (!empty($this->_search_params['maxage']) || (!empty($params['maxage']) && $params['maxage'] < 9999))
		{
			$this->_search_params['maxage'] = empty($this->_search_params['maxage']) ? $params['maxage'] : $this->_search_params['maxage'];
		}

		if (!empty($this->_search_params['minage']) || !empty($this->_search_params['maxage']))
		{
			$this->getMinMaxLimits();
		}
	}

	/**
	 * Determines and sets the min and max message ID based on timelines of min/max
	 */
	private function getMinMaxLimits(): void
	{
		global $modSettings, $context;

		$request = $this->_db->query('', '
			SELECT ' .
			(empty($this->_search_params['maxage']) ? '0, ' : 'COALESCE(MIN(id_msg), -1), ') . (empty($this->_search_params['minage']) ? '0' : 'COALESCE(MAX(id_msg), -1)') . '
			FROM {db_prefix}messages
			WHERE 1=1' . ($modSettings['postmod_active'] ? '
				AND approved = {int:is_approved_true}' : '') . (empty($this->_search_params['minage']) ? '' : '
				AND poster_time <= {int:timestamp_minimum_age}') . (empty($this->_search_params['maxage']) ? '' : '
				AND poster_time >= {int:timestamp_maximum_age}'),
			[
				'timestamp_minimum_age' => empty($this->_search_params['minage']) ? 0 : time() - 86400 * $this->_search_params['minage'],
				'timestamp_maximum_age' => empty($this->_search_params['maxage']) ? 0 : time() - 86400 * $this->_search_params['maxage'],
				'is_approved_true' => 1,
			]
		);
		[$this->_minMsgID, $this->_maxMsgID] = $request->fetch_row();
		$this->_minMsgID = (int) $this->_minMsgID;
		$this->_maxMsgID = (int) $this->_maxMsgID;
		if ($this->_minMsgID < 0 || $this->_maxMsgID < 0)
		{
			$context['search_errors']['no_messages_in_time_frame'] = true;
		}
	}

	/**
	 * Set the topic to search in, if any
	 *
	 * @param mixed $params
	 */
	public function setTopic($params): void
	{
		// Searching for a specific topic?
		if (!empty($params['topic']) || (!empty($params['search_selection']) && $params['search_selection'] === 'topic'))
		{
			$this->_search_params['topic'] = (empty($params['search_selection']) || $params['search_selection'] !== 'topic') ? (int) ($params['topic'] ?? 0) : (int) ($params['sd_topic'] ?? 0);
			$this->_search_params['show_complete'] = true;
		}
		elseif (!empty($this->_search_params['topic']))
		{
			$this->_search_params['topic'] = (int) $this->_search_params['topic'];
		}
	}

	/**
	 * Set the search by user value, if any
	 *
	 * @param mixed $params
	 */
	public function setUser($params): void
	{
		// Default the username to a wildcard matching every user (*).
		if (!empty($this->_search_params['userspec']) || (!empty($params['userspec']) && $params['userspec'] !== '*'))
		{
			$this->_search_params['userspec'] = $this->_search_params['userspec'] ?? $params['userspec'];
		}
	}

	/**
	 * So you want to search for items based on a specific user, or group of users or wildcard users?
	 *
	 * Will use real_name first, and if nothing is found, back up to member_name
	 *
	 * @param int $maxMembersToSearch
	 */
	public function buildUserQuery($maxMembersToSearch): void
	{
		$userString = strtr(Util::htmlspecialchars($this->_search_params['userspec'], ENT_QUOTES), ['&quot;' => '"']);
		$userString = strtr($userString, ['%' => '\%', '_' => '\_', '*' => '%', '?' => '_']);

		preg_match_all('~"([^"]+)"~', $userString, $matches);
		$possible_users = array_merge($matches[1], explode(',', preg_replace('~"[^"]+"~', '', $userString)));
		$possible_users = array_map('trim', $possible_users);
		$possible_users = array_filter($possible_users);

		// Create a list of database-escaped search names.
		$realNameMatches = [];
		foreach ($possible_users as $possible_user)
		{
			$realNameMatches[] = $this->_db->quote(
				'{string:possible_user}',
				[
					'possible_user' => $possible_user
				]
			);
		}

		// Retrieve a list of possible members.
		$request = $this->_db->query('', '
			SELECT
				id_member
			FROM {db_prefix}members
			WHERE {raw:match_possible_users}',
			[
				'match_possible_users' => 'real_name LIKE ' . implode(' OR real_name LIKE ', $realNameMatches),
			]
		);

		// Simply do nothing if there are too many members matching the criteria.
		if ($request->num_rows() > $maxMembersToSearch)
		{
			$this->_userQuery = '';
		}
		// Nothing? let's try the poster name instead since that is what they go by
		elseif ($request->num_rows() === 0)
		{
			$this->_userQuery = $this->_db->quote(
				'm.id_member = {int:id_member_guest} AND ({raw:match_possible_guest_names})',
				[
					'id_member_guest' => 0,
					'match_possible_guest_names' => 'm.poster_name LIKE ' . implode(' OR m.poster_name LIKE ', $realNameMatches),
				]
			);
		}
		// We have some users!
		else
		{
			while (($row = $request->fetch_assoc()))
			{
				$this->_memberlist[] = $row['id_member'];
			}

			$this->_userQuery = $this->_db->quote(
				'(m.id_member IN ({array_int:matched_members}) OR (m.id_member = {int:id_member_guest} AND ({raw:match_possible_guest_names})))',
				[
					'matched_members' => $this->_memberlist,
					'id_member_guest' => 0,
					'match_possible_guest_names' => 'm.poster_name LIKE ' . implode(' OR m.poster_name LIKE ', $realNameMatches),
				]
			);
		}

		$request->free_result();
	}

	/**
	 * Figures what boards we have been requested to search in.  Does not check
	 * permissions at this point.
	 *
	 * @param $params
	 * @return int[]
	 */
	public function setBoards($params): array
	{
		if (!empty($this->_search_params['brd']) && is_array($this->_search_params['brd']))
		{
			return $this->_search_params['brd'];
		}

		if (!empty($params['brd']) && is_array($params['brd']))
		{
			return $params['brd'];
		}

		if (!empty($params['search_selection']) && $params['search_selection'] === 'board' && !empty($params['sd_brd']) && is_array($params['sd_brd']))
		{
			return $params['sd_brd'];
		}

		return [];
	}

	/**
	 * Determines what boards you can or should be searching
	 *
	 * @param $query_boards
	 * @return int[] array of boards to search in
	 * @throws Exception topic_gone
	 */
	public function setTopicBoardLimit($query_boards): array
	{
		global $modSettings, $context;

		// Searching by topic means the board is set as well.
		if (!empty($this->_search_params['topic']))
		{
			$topic_id = (int) $this->_search_params['topic'];

			$request = $this->_db->query('', '
				SELECT
					b.id_board
				FROM {db_prefix}topics AS t
					INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
				WHERE t.id_topic = {int:search_topic_id}
					AND {query_see_board}' . ($modSettings['postmod_active'] ? '
					AND t.approved = {int:is_approved_true}' : '') . '
				LIMIT 1',
				[
					'search_topic_id' => $topic_id,
					'is_approved_true' => 1,
				]
			);
			if ($request->num_rows() === 0)
			{
				throw new Exception('topic_gone', false);
			}

			$this->_search_params['brd'] = [];
			$brd = (int) $request->fetch_row()[0];

			$request->free_result();

			return [$brd];
		}

		// Select all boards you've selected AND are allowed to see.
		if (User::$info->is_admin && (!empty($this->_search_params['advanced']) || !empty($query_boards)))
		{
			return $query_boards;
		}

		require_once(SUBSDIR . '/Boards.subs.php');
		$brd = array_keys(fetchBoardsInfo([
			'boards' => $query_boards], [
				'include_recycle' => false,
				'include_redirects' => false,
				'wanna_see_board' => empty($this->_search_params['advanced'])
			]
		));

		// This error should probably only happen for hackers.
		if (empty($brd))
		{
			$context['search_errors']['no_boards_selected'] = true;
			$brd = [];
		}

		return $brd;
	}

	/**
	 * Builds the query for the boards we are searching in.
	 *
	 * @return string
	 */
	public function setBoardQuery(): string
	{
		if (count($this->_search_params['brd']) !== 0)
		{
			$this->_search_params['brd'] = array_map('intval', $this->_search_params['brd']);

			// If we've selected all boards, this parameter can be left empty.
			require_once(SUBSDIR . '/Boards.subs.php');
			$num_boards = countBoards();

			if (count($this->_search_params['brd']) === $num_boards)
			{
				return $this->_boardQuery = '';
			}

			if (count($this->_search_params['brd']) === $num_boards - 1
				&& !empty($modSettings['recycle_board'])
				&& !in_array((int) $modSettings['recycle_board'], $this->_search_params['brd'], true))
			{
				return $this->_boardQuery = '!= ' . $modSettings['recycle_board'];
			}

			return $this->_boardQuery = 'IN (' . implode(', ', $this->_search_params['brd']) . ')';
		}

		return '';
	}

	/**
	 * Sets the sort column and direction
	 *
	 * @event integrate_search_sort_columns
	 * @param mixed $params
	 */
	public function setSortAndDirection($params): void
	{
		$sort_columns = ['relevance', 'num_replies', 'id_msg',];

		// Allow integration to add additional sort columns
		call_integration_hook('integrate_search_sort_columns', [&$sort_columns]);

		if (empty($this->_search_params['sort']) && !empty($params['sort']))
		{
			[$this->_search_params['sort'], $this->_search_params['sort_dir']] = array_pad(explode('|', $params['sort']), 2, '');
		}

		$this->_search_params['sort'] = !empty($this->_search_params['sort']) && in_array($this->_search_params['sort'], $sort_columns, true) ? $this->_search_params['sort'] : 'relevance';

		if (!empty($this->_search_params['topic']) && $this->_search_params['sort'] === 'num_replies')
		{
			$this->_search_params['sort'] = 'id_msg';
		}

		// Sorting direction: descending unless stated otherwise.
		$this->_search_params['sort_dir'] = !empty($this->_search_params['sort_dir']) && $this->_search_params['sort_dir'] === 'asc' ? 'asc' : 'desc';
	}

	/**
	 * Set the search term from wherever we can find it!
	 *
	 * @return string
	 */
	public function setSearchTerm(): string
	{
		if (!empty($this->_search_params['search']))
		{
			return $this->_search_params['search'];
		}

		$search = $this->_req->getRequest('search', 'un_htmlspecialchars', '');

		return is_scalar($search) ? $search : '';
	}

	/**
	 * Return the current set of search details
	 *
	 * @return string[]
	 */
	public function get(): array
	{
		return $this->_search_params;
	}

	/**
	 * Number of days between today/now and some date.
	 *
	 * @param string $date
	 * @param int $default
	 * @return int
	 */
	private function daysBetween($date, $default)
	{
		// Already a number, validate
		if (is_numeric($date))
		{
			return min(max((int) $date, 0), 9999);
		}

		// Nothing, then full range
		if (empty($date))
		{
			return $default;
		}

		$startTimeStamp = time();
		$endTimeStamp = strtotime($date);
		$timeDiff = $startTimeStamp - ($endTimeStamp !== false ? $endTimeStamp : $startTimeStamp);

		// Can't search into the future
		if ($timeDiff < 1)
		{
			$timeDiff = 0;
		}

		return $timeDiff / 86400;
	}
}
