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

/**
 * We need some help to properly display things
 */
function template_Recent_init()
{
	theme()->getTemplates()->load('GenericMessages');
}

/**
 * Recent posts page.
 */
function template_recent()
{
	global $context, $txt;

	template_pagesection();

	echo '
		<main id="recentposts">
			<header class="category_header hdicon i-post-text">', $txt['recent_posts'], '</header>';

	foreach ($context['posts'] as $post)
	{
		$post['class'] = 'content';
		$post['title'] = $post['board']['link'] . ' / ' . $post['link'];
		$post['date'] = $txt['last_post'] . ' ' . $txt['by'] . ' <strong>' . $post['poster']['link'] . ' </strong> - ' . $post['html_time'];

		template_simple_message($post);
	}

	echo '
		</main>';

	template_pagesection();

	if (!empty($context['using_relative_time']))
	{
		echo '
		<script type="module">
			const topics = document.querySelectorAll(".topic_latest");
			for (const topic of topics) {
				topic.classList.add("relative");
			}
		</script>';
	}
}

/**
 * Unread posts page.
 */
function template_unread()
{
	global $context, $txt, $scripturl, $modSettings;

	if (!empty($context['topics']))
	{
		template_pagesection('recent_buttons');

		if ($context['showCheckboxes'])
		{
			echo '
					<form id="quickModForm" action="', $scripturl, '?action=quickmod" method="post" accept-charset="UTF-8" name="quickModForm">';
		}

		echo '
						<h2 class="category_header">
							', $context['unread_header_title'], '
						</h2>';

		// Placeholder, this is not set anywhere ATM.
		if (!empty($context['showSort']))
		{
			echo '	
						<div id="unread_sort" class="flow_flex">
							<ul id="sort_by" class="topic_sorting topic_sorting_recent no_js">';

			$current_header = $context['topics_headers'][$context['sort_by']];
			echo '
								<li class="listlevel1 topic_sorting_row">', $txt['sort_by'], ': <a href="', $current_header['url'], '">', $txt[$context['sort_by']], '</a>
									<ul class="menulevel2" id="sortby">';

			foreach ($context['topics_headers'] as $key => $value)
			{
				echo '
										<li class="listlevel2 sort_by_item" id="sort_by_item_', $key, '">
											<a href="', $value['url'], '" class="linklevel2">', $txt[$key], ' ', $value['sort_dir_img'], '</a>
										</li>';
			}

			echo '
									</ul>
								</li>
								<li class="listlevel1 topic_sorting_row">
									<a class="sort topicicon i-sort', $context['sort_direction'], '" href="', $current_header['url'], '" title="', $context['sort_title'], '"></a>
								</li>';

			// Show a "select all" box for quick moderation?
			if ($context['showCheckboxes'])
			{
				echo '
								<li class="listlevel1 quickmod_select_all">
									<input type="checkbox" onclick="invertAll(this, document.getElementById(\'quickModForm\'), \'topics[]\');" />
								</li>';
			}

		echo '
							</ul>
						</div>';
		}

		echo '
						<ul class="topic_listing" id="unread">';

		foreach ($context['topics'] as $topic)
		{
			// Calculate the color class of the topic.
			if ($topic['is_sticky'] && $topic['is_locked'])
			{
				$color_class = 'locked_row sticky_row';
			}
			// Sticky topics should get a different color, too.
			elseif ($topic['is_sticky'])
			{
				$color_class = 'sticky_row';
			}
			// Locked topics get special treatment as well.
			elseif ($topic['is_locked'])
			{
				$color_class = 'locked_row';
			}
			// Last, but not least: regular topics.
			else
			{
				$color_class = 'basic_row';
			}

			// First up the message icon
			$topic_icon_class = '';
			$topic_icon_html = '';

			if ($topic['is_locked'])
			{
				$topic['is_posted_in'] = false;
				$topic_icon_html = '<i class="icon i-lock"></i>';
			}
			elseif ($topic['is_sticky'])
			{
				$topic['is_posted_in'] = false;
				$topic_icon_html = '<i class="icon i-pin"></i>';
			}
			elseif (empty($modSettings['messageIcons_enable']))
			{
				$topic_icon_class = ' topicicon i-' . $topic['first_post']['icon'];
			}
			else
			{
				$topic_icon_html = '
					<img src="' . $topic['first_post']['icon_url'] . '" alt="" />';
			}

			echo '
							<li class="', $color_class, '">
								<div class="topic_icons', $topic_icon_class, '">', $topic_icon_html;

			echo '
					', !empty($topic['is_posted_in']) ? '<span class="fred topicicon i-profile"></span>' : '', '
								</div>
								
								<div class="topic_info">
									<div class="topic_name">';

			// The new icons look better if they aren't all over the page.
			echo '
										<h4>
											<a class="new_posts" href="', $topic['new_href'], '" id="newicon', $topic['first_post']['id'], '">' . $txt['new'] . '</a>
											', $topic['is_sticky'] ? '<strong>' : '', '
											<span class="preview" title="', $topic['default_preview'], '">
												<span id="msg_' . $topic['first_post']['id'] . '"><a href="' . $topic['new_href'] . '">' . $topic['first_post']['subject'] . '</a>', '
												</span>
											</span>', !empty($topic['is_posted_in']) ? '<span class="fred topicicon i-profile fred_inline"></span>' : '', $topic['is_sticky'] ? '</strong>' : '', '
										</h4>
									</div>
									<div class="topic_starter">
										', sprintf($txt['topic_started_by_in'], $topic['first_post']['member']['link'], '<em>' . $topic['board']['link'] . '</em>'), empty($topic['pages']) ? '' : '
										<ul class="small_pagelinks" id="pages' . $topic['first_post']['id'] . '" role="navigation">' . $topic['pages'] . '</ul>', '
									</div>
								</div>
								
								<div class="topic_latest">';

			echo '
									<span class="topic_latest_info">
										', $topic['last_post']['html_time'], '<br />
										', $txt['by'], ' ', $topic['last_post']['member']['link'], '
									</span>
									<a class="topicicon i-last_post" href="', $topic['last_post']['href'], '" title="', $txt['last_post'], '"></a>
								</div>
								
								<div class="topic_stats">
									<span class="stat-item"><span class="stat_count">', $topic['replies'], '</span> ', $txt['replies'], '</span>
									<span class="stat-item"><span class="stat_count">', $topic['views'], '</span> ', $txt['views'], '</span>
								</div>';

			if ($context['showCheckboxes'])
			{
				echo '
								<p class="topic_moderation" >
									<input type="checkbox" name="topics[]" value="', $topic['id'], '" />
								</p>';
			}

			echo '
							</li>';
		}

		echo '
						</ul>';

		if ($context['showCheckboxes'])
		{
			echo '
						<input type="hidden" name="', $context['session_var'], '" value="', $context['session_id'], '" />
						<input type="hidden" name="qaction" value="markread" />
						<input type="hidden" name="redirect_url" value="', $context['querystring_board_limits'], '" />
					</form>';
		}
	}
	else
	{
		echo '
					<div class="forum_category">
						<h2 class="category_header">
							', $txt['topic_alert_none'], '
						</h2>
						<div class="board_row infobox centertext">
							', $context['showing_all_topics'] ? '<strong>' . $txt['all_caught_up'] . '</strong>' : $txt['unread_topics_visit_none'], '
						</div>
					</div>';
	}
}

/**
 * Renders the pagination, icon legend, and related inline scripts below the unread topic list.
 *
 * @return void
 */
function template_unread_below()
{
	global $context;

	if (!empty($context['topics']))
	{
		template_pagesection('recent_buttons');

		echo '
		<div id="topic_icons" class="description">';

		template_basicicons_legend();

		if (!empty($context['using_relative_time']))
		{
			theme()->addInlineJavascript('
				document.querySelectorAll(".topic_latest").forEach(element => element.classList.add("relative"));
			', true);
		}

		// Message preview when enabled
		if (!empty($context['message_index_preview']))
		{
			theme()->addInlineJavascript('
			if ((!is_mobile && !is_touch) || use_click_menu) {
				isFunctionLoaded("SiteTooltip").then((available) => {
					if (available) {
						let tooltip = new SiteTooltip();
						tooltip.create(".preview");
					}
				});
			};', true
			);
		}

		echo '
		</div>';
	}
}
