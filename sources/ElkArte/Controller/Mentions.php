<?php

/**
 * Handles all the mentions actions so members are notified of mentionable actions
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Controller;

use ElkArte\AbstractController;
use ElkArte\Action;
use ElkArte\EventManager;
use ElkArte\Exceptions\Exception;
use ElkArte\Helper\DataValidator;
use ElkArte\Http\Headers;
use ElkArte\Languages\Txt;
use ElkArte\Mentions\Mentioning;
use ElkArte\User;

/**
 * as liking a post, adding a buddy, @ calling a member in a post
 *
 * @package Mentions
 */
class Mentions extends AbstractController
{
	/** @var array Will hold all available mention types */
	protected $_known_mentions = [];

	/** @var string The type of the mention we are looking at (if empty means all of them) */
	protected $_type = '';

	/** @var string The url of the display mentions button (all, unread, etc.) */
	protected $_url_param = '';

	/** @var int Used for pagination, keeps track of the current start point */
	protected $_page = 0;

	/** @var int Number of items per page */
	protected $_items_per_page = 20;

	/** @var string Default sorting column */
	protected $_default_sort = 'log_time';

	/** @var string User chosen sorting column */
	protected $_sort = '';

	/** @var string[] The sorting methods we know */
	protected $_known_sorting = [];

	/** @var bool Determine if we are looking only at unread mentions or any kind of */
	protected $_all = false;

	/**
	 * Good old constructor
	 *
	 * @param EventManager $eventManager
	 */
	public function __construct($eventManager)
	{
		$this->_known_sorting = ['id_member_from', 'type', 'log_time'];

		parent::__construct($eventManager);
	}

	/**
	 * Set up the data for the mention based on what was requested
	 * This function is called before the flow is redirected to action_index().
	 */
	public function pre_dispatch()
	{
		global $modSettings;

		// I'm not sure if this is needed, though better have it. :P
		if (empty($modSettings['mentions_enabled']))
		{
			throw new Exception('no_access', false);
		}

		require_once(SUBSDIR . '/Mentions.subs.php');

		$this->_known_mentions = getMentionTypes(User::$info->id, 'system');
	}

	/**
	 * The default action is to show the list of mentions
	 * This allows ?action=mention to be forwarded to action_list()
	 */
	public function action_index()
	{
		global $context;

		$subActions = [
			'fetch' => [$this, 'action_fetch'],
			'list' => [$this, 'action_list'],
			'results' => [$this, 'action_results'],
			'markread' => [$this, 'action_markread'],
			'updatestatus' => [$this, 'action_updatestatus'],
		];

		// Set up the action control
		$action = new Action('mentions');

		$subAction = $action->initialize($subActions, 'list');
		$context['sub_action'] = $subAction;

		// Call the right method.
		$action->dispatch($subAction);
	}

	/**
	 * Fetches number of notifications and number of recently added ones for use
	 * in favicon and desktop notifications.  Triggered by URL request from
	 * ElkNotifications
	 *
	 * @todo probably should be placed somewhere else.
	 */
	public function action_fetch(): void
	{
		global $context, $txt, $modSettings;

		if (empty($modSettings['usernotif_favicon_enable']) && empty($modSettings['usernotif_desktop_enable']))
		{
			die();
		}

		setJsonTemplate();

		require_once(SUBSDIR . '/Mentions.subs.php');
		require_once(SUBSDIR . '/PersonalMessage.subs.php');

		$lastsentmention = $this->_req->getQuery('lastsentmention', 'intval', 0);
		$lastsentpm = $this->_req->getQuery('lastsentpm', 'intval', 0);

		if (empty($lastsentmention) && !empty($_SESSION['notifications_lastsentmention']))
		{
			$lastsentmention = (int) $_SESSION['notifications_lastsentmention'];
		}
		if (empty($lastsentpm) && !empty($_SESSION['notifications_lastsentpm']))
		{
			$lastsentpm = (int) $_SESSION['notifications_lastsentpm'];
		}

		// We only know AJAX for this particular action
		$context['json_data'] = [
			'lasttimemention' => getTimeLastMention($this->user->id),
			'lasttimepm' => getLastPMSentTime($this->user->id)
		];

		// Data to be supplied to JSON template, consumed by favicon-notify.js
		if (!empty($modSettings['usernotif_favicon_enable']))
		{
			$context['json_data']['mentions'] = (int) $this->user->mentions;
			$context['json_data']['pm_unread'] = (int) $this->user->unread_messages;
		}

		// Data to be supplied to Push via desktop-notify.js, used to trigger desktop notifications
		// on new mentions (like/quote/etc) and PMs.
		if (!empty($modSettings['usernotif_desktop_enable']))
		{
			$new_mentions = getNewMentions($this->user->id, $lastsentmention);
			$new_pms = getNewPMs($this->user->id, $lastsentpm);

			$context['json_data']['desktop_notifications'] = [
				'new_from_last' => $new_mentions + $new_pms,
				'title' => sprintf($txt['forum_notification'], strip_tags(un_htmlspecialchars($context['forum_name']))),
				'link' => '/index.php?action=mentions',
			];
			$context['json_data']['desktop_notifications']['message'] = sprintf(
				$txt[$new_mentions + $new_pms === 0 ? 'unread_notifications' : 'new_from_last_notifications'],
				$context['json_data']['desktop_notifications']['new_from_last']);
		}

		$_SESSION['notifications_lastsentmention'] = $context['json_data']['lasttimemention'];
		$_SESSION['notifications_lastsentpm'] = $context['json_data']['lasttimepm'];
		session_write_close();
	}

	/**
	 * Display a list of mentions for the current user.
	 *
	 *  - Allows them to mark them read or unread
	 *  - Can sort the various forms of mentions, such as likes, buddies, quoted, etc.
	 */
	public function action_list(): void
	{
		global $context, $txt, $scripturl;

		// Only registered members can be mentioned
		is_not_guest();

		// The notification list reflects the user's read state, so make sure it is not restored from the browser's back-forward cache.
		Headers::instance()->header('Cache-Control', 'no-store, no-cache, must-revalidate');

		require_once(SUBSDIR . '/Mentions.subs.php');
		Txt::load('Mentions');

		$this->_buildUrl();

		$list_options = [
			'id' => 'list_mentions',
			'title' => empty($this->_all) ? $txt['my_unread_mentions'] : $txt['my_mentions'],
			'items_per_page' => $this->_items_per_page,
			'base_href' => $scripturl . '?action=mentions;sa=list' . $this->_url_param,
			'default_sort_col' => $this->_default_sort,
			'default_sort_dir' => 'default',
			'no_items_label' => $this->_all ? $txt['no_mentions_yet'] : $txt['no_new_mentions'],
			'get_items' => [
				'function' => fn(int $start, int $limit, string $sort, bool $all, string $type): array => $this->list_loadMentions($start, $limit, $sort, $all, $type),
				'params' => [
					$this->_all,
					$this->_type,
				],
			],
			'get_count' => [
				'function' => fn(bool $all, string $type) => $this->list_getMentionCount($all, $type),
				'params' => [
					$this->_all,
					$this->_type,
				],
			],
			'columns' => [
				'id_member_from' => [
					'header' => [
						'value' => $txt['mentions_from'],
					],
					'data' => [
						'function' => static function ($row) {
							global $settings;

							if (isset($settings['mentions']['mentioner_template']))
							{
								return str_replace(
									[
										'{avatar_img}',
										'{mem_url}',
										'{mem_name}',
									],
									[
										$row['avatar']['image'],
										empty($row['id_member_from']) ? '#' : getUrl('action', ['action' => 'profile', 'u' => $row['id_member_from']]),
										$row['mentioner'],
									],
									$settings['mentions']['mentioner_template']);
							}

							return '';
						},
					],
					'sort' => [
						'default' => 'mtn.id_member_from',
						'reverse' => 'mtn.id_member_from DESC',
					],
				],
				'type' => [
					'header' => [
						'value' => $txt['mentions_what'],
					],
					'data' => [
						'db' => 'message',
					],
					'sort' => [
						'default' => 'mtn.mention_type',
						'reverse' => 'mtn.mention_type DESC',
					],
				],
				'log_time' => [
					'header' => [
						'value' => $txt['mentions_when'],
						'class' => 'mention_log_time',
					],
					'data' => [
						'db' => 'log_time',
						'timeformat' => 'html_time',
						'class' => 'mention_log_time',
					],
					'sort' => [
						'default' => 'mtn.log_time DESC',
						'reverse' => 'mtn.log_time',
					],
				],
				'action' => [
					'header' => [
						'value' => $txt['mentions_action'],
						'class' => 'listaction grid8',
					],
					'data' => [
						'function' => static function ($row) {
							global $txt;

							$mark = empty($row['status']) ? 'read' : 'unread';
							$opts = '<a href="' . getUrl('action', ['action' => 'mentions', 'sa' => 'updatestatus', 'mark' => $mark, 'item' => $row['id_mention'], '{session_data}']) . '"><i class="icon i-mark_' . $mark . '" title="' . $txt['mentions_mark' . $mark] . '" /><s>' . $txt['mentions_mark' . $mark] . '</s></i></a>&nbsp;';

							return $opts . '<a href="' . getUrl('action', ['action' => 'mentions', 'sa' => 'updatestatus', 'mark' => 'delete', 'item' => $row['id_mention'], '{session_data}']) . '"><i class="icon i-remove" title="' . $txt['delete'] . '"><s>' . $txt['delete'] . '</s></i></a>';
						},
						'class' => 'listaction grid8',
					],
				],
			],
			'list_menu' => [
				'show_on' => 'top',
				'links' => [
					[
						'href' => getUrl('action', ['action' => 'mentions'] + (empty($this->_all) ? [] : ['all'])),
						'is_selected' => empty($this->_type),
						'label' => $txt['mentions_type_all']
					],
				],
			],
			'additional_rows' => [
				[
					'position' => 'above_column_headers',
					'class' => 'flow_flex_right',
					'value' => '<a class="linkbutton" href="' . $scripturl . '?action=mentions' . (empty($this->_all) ? ';all' : '') . str_replace(';all', '', $this->_url_param) . '">' . (empty($this->_all) ? $txt['mentions_all'] : $txt['mentions_unread']) . '</a>',
				],
				[
					'class' => 'submitbutton',
					'position' => 'below_table_data',
					'value' => '<a class="linkbutton" href="' . $scripturl . '?action=mentions;sa=updatestatus;mark=readall' . str_replace(';all', '', $this->_url_param) . ';' . $context['session_var'] . '=' . $context['session_id'] . '">' . $txt['mentions_mark_all_read'] . '</a>',
				],
			],
		];

		// Build the available mention tabs
		$this->_known_mentions = $this->_all === true ? getMentionTypes(User::$info->id, 'system') : getMentionTypes(User::$info->id);
		foreach ($this->_known_mentions as $mention)
		{
			$list_options['list_menu']['links'][] = [
				'href' => getUrl('action', ['action' => 'mentions', 'type' => $mention] + (empty($this->_all) ? [] : ['all'])),
				'is_selected' => $this->_type === $mention,
				'label' => $txt['mentions_type_' . $mention]
			];
		}

		createList($list_options);

		$context['page_title'] = $txt['my_mentions'] . (empty($this->_page) ? '' : ' - ' . sprintf($txt['my_mentions_pages'], $this->_page));
		$context['breadcrumbs'][] = [
			'url' => getUrl('action', ['action' => 'mentions']),
			'name' => $txt['my_mentions'],
		];

		if (!empty($this->_type))
		{
			$context['breadcrumbs'][] = [
				'url' => getUrl('action', ['action' => 'mentions', 'type' => $this->_type]),
				'name' => $txt['mentions_type_' . $this->_type],
			];
		}
	}

	/**
	 * Builds the link back, so you return to the right list of mentions
	 */
	protected function _buildUrl(): void
	{
		$this->_all = $this->_req->getQuery('all') !== null;
		$this->_sort = in_array($this->_req->getQuery('sort', 'trim'), $this->_known_sorting, true) ? $this->_req->getQuery('sort', 'trim') : $this->_default_sort;
		$this->_type = in_array($this->_req->getQuery('type', 'trim'), $this->_known_mentions, true) ? $this->_req->getQuery('type', 'trim') : '';
		$this->_page = $this->_req->getQuery('start', 'trim', '');

		$this->_url_param = ($this->_all ? ';all' : '') . (empty($this->_type) ? '' : ';type=' . $this->_type) . ($this->_req->getQuery('start') !== null ? ';start=' . $this->_req->getQuery('start') : '');
	}

	/**
	 * Callback for createList(),
	 * Returns the number of mentions of $type that a member has
	 *
	 * @param bool $all : if true, counts all the mentions, otherwise only the unread
	 * @param string $type : the type of mention
	 *
	 * @return array|int
	 */
	public function list_getMentionCount($all, $type)
	{
		return countUserMentions($all, $type);
	}

	/**
	 * Did you read the mention? Then let's move it to the graveyard.
	 * Used by Events registered to the prepare_context event of the Display controller
	 */
	public function action_markread(): void
	{
		global $modSettings;

		checkSession('request');

		$this->_buildUrl();

		$id_mention = $this->_req->getQuery('item', 'intval', 0);
		$mentioning = new Mentioning(database(), $this->user, new DataValidator(), $modSettings['enabled_mentions']);
		$mentioning->updateStatus($id_mention, 'read');
	}

	/**
	 * Updating the status from the listing?
	 */
	public function action_updatestatus(): void
	{
		global $modSettings;

		checkSession('request');

		$mentioning = new Mentioning(database(), $this->user, new DataValidator(), $modSettings['enabled_mentions']);

		$id_mention = $this->_req->getQuery('item', 'intval', 0);
		$mark = $this->_req->getQuery('mark');

		$this->_buildUrl();

		switch ($mark)
		{
			case 'read':
			case 'unread':
			case 'delete':
				$mentioning->updateStatus($id_mention, $mark);
				break;
			case 'readall':
				Txt::load('Mentions');
				$mentions = $this->list_loadMentions((int) $this->_page, $this->_items_per_page, $this->_sort, $this->_all, $this->_type);
				$mentioning->markread(array_column($mentions, 'id_mention'));
				break;
		}

		redirectexit('action=mentions;sa=list' . $this->_url_param);
	}

	/**
	 * Callback for createList(),
	 * Returns the mentions of a give type (like/buddy/etc.) & (unread or all)
	 *
	 * @param int $start Start list number
	 * @param int $limit How many to show on a page
	 * @param string $sort The direction are we listing
	 * @param bool $all : If true, load all the mentions or type, otherwise only the unread
	 * @param string $type : The type of mention
	 *
	 * @event view_mentions
	 * @return array
	 */
	public function list_loadMentions($start, $limit, $sort, $all, $type): array
	{
		$totalMentions = countUserMentions($all, $type);
		$mentions = [];
		$round = 0;
		Txt::load('Mentions');

		// Register the view_mentions event
		$this->_registerEvents($type);

		while ($round < 2)
		{
			$possible_mentions = getUserMentions($start, $limit, $sort, $all, $type);
			$count_possible = count($possible_mentions);

			$this->_events->trigger('view_mentions', [$type, &$possible_mentions]);

			foreach ($possible_mentions as $mention)
			{
				if (count($mentions) < $limit)
				{
					$mentions[] = $mention;
				}
				else
				{
					break;
				}
			}

			$round++;

			// If nothing has been removed OR, there is not enough
			if (($totalMentions - $start < $limit) || count($mentions) !== $count_possible || count($mentions) === $limit)
			{
				break;
			}

			// Let's start a bit further into the list
			$start += $limit;
		}

		// Trigger an unread count update when needed
		if ($all !== false)
		{
			countUserMentions(false, '', null, true);
		}

		return $mentions;
	}

	/**
	 * Register the listeners for a mention type or for all the mentions.
	 *
	 * @param string|null $type Specific mention type
	 */
	protected function _registerEvents($type): void
	{
		if (!empty($type))
		{
			$to_register = ['\\ElkArte\\Mentions\\MentionType\\Event\\' . ucfirst($type)];
		}
		else
		{
			$to_register = array_map(static fn($name) => '\\ElkArte\\Mentions\\MentionType\\Event\\' . ucfirst($name), $this->_known_mentions);
		}

		$this->_registerEvent('view_mentions', 'view', $to_register);
	}
}
