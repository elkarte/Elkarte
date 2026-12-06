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
 * Memberlist search form
 */
function template_mlsearch_above()
{
	global $context, $txt;

	$extra = '
	<form id="mlsearch" action="' . getUrl('action', ['action' => 'memberlist', 'sa' => 'search']) . '" method="post" accept-charset="UTF-8">
		<ul>
			<li>
				<input id="mlsearch_input" class="input_text" onfocus="toggle_mlsearch_opt();" type="text" name="search" autocomplete="off" value="' . $context['old_search_value'] . '" placeholder="' . $txt['mlist_search'] . '" />
				<button type="submit" name="search2" class="with_select"><i class="icon i-search"></i></button>
				<ul id="mlsearch_options" class="nojs">';

	foreach ($context['search_fields'] as $id => $title)
	{
		$extra .= '
					<li class="mlsearch_option">
						<label for="fields-' . $id . '">
							<input type="checkbox" name="fields[]" id="fields-' . $id . '" value="' . $id . '" ' . (in_array($id, $context['search_defaults']) ? 'checked="checked"' : '') . ' />' . $title . '
						</label>
					</li>';
	}

	$extra .= '
				</ul>
			</li>
		</ul>
	</form>';

	template_pagesection('memberlist_buttons', 'right', ['extra' => $extra]);

	echo '
	<script type="module">
		// Removes the nojs class to properly style the dropdown according to js availability
		document.getElementById("mlsearch_options").classList.remove("nojs");
	</script>';
}

/**
 * Displays a sortable listing of all members registered on the forum.
 */
function template_memberlist()
{
	global $context, $txt;

	echo '
	<div id="memberlist">
		<h2 class="category_header">
			<span class="floatleft">', $txt['members_list'], '</span>';

	if (!empty($context['letter_links']))
	{
		echo '
				<span class="floatright letter_links">', $context['letter_links'], '</span>';
	}

	echo '
		</h2>
		<div class="mlist_container">
			<ul class="mlist">
				<li class="mlist_header">';

	// Display each of the column headers of the table.
	foreach ($context['columns'] as $key => $column)
	{
		$sorticon = match ($key)
		{
			'posts', 'date_registered' => 'numeric',
			default => 'alpha',
		};

		// This is a selected column, so underline it or some such.
		if ($column['selected'])
		{
			echo '
					<div class="' . $column['class'] . '">
						<a href="' . $column['href'] . '">' . $column['label'] . '<i class="icon icon-small i-sort-' . $sorticon . '-' . $context['sort_direction'] . '"></i></a>
					</div>';
		}
		// This is just some column... show the link and be done with it.
		else
		{
			echo '
					<div class="' . $column['class'] . '">
						', $column['link'], '
					</div>';
		}
	}

	echo '
				</li>';

	// Assuming there are members loop through each one displaying their data.
	$alternate = true;
	if (!empty($context['members']))
	{
		foreach ($context['members'] as $member)
		{
			if (!empty($member['sort_letter']))
			{
				$letter_anchor = $member['sort_letter'] === '#' ? 'letter_other' : 'letter' . $member['sort_letter'];
				$letter_label = $member['sort_letter'] === '#' ? '⌗' : $member['sort_letter'];
				echo '
			<li class="letter_row" id="', $letter_anchor, '">
				<h3>', $letter_label, '</h3>
			</li>';
			}

			echo '
				<li class="', $alternate ? 'alternate_' : 'standard_', 'row">';

			foreach ($context['columns'] as $column => $values)
			{
				if (isset($member[$column]))
				{
					echo '
					<div class="' . $values['class'] . '">';

					if ($column === 'online')
					{
						echo template_member_online($member);
					}
					elseif ($column === 'email_address')
					{
						echo template_member_email($member);
					}
					else
					{
						echo '
					', $member[$column];
					}

					echo '
					</div>';
				}
				// Any custom fields on display?
				elseif (!empty($context['custom_profile_fields']['columns']) && isset($context['custom_profile_fields']['columns'][$column]))
				{
					echo '
					<div class="' . $values['class'] . '">', $member['options'][substr($column, 5)], '</div>';
				}
			}

			echo '
				</li>';

			$alternate = !$alternate;
		}

		echo '
			</ul>
		</div>';
	}
	// No members?
	else
	{
		echo '
			</ul>
		</div>
		<div class="infobox">
			', $txt['find_no_results'], '
		</div>';
	}
}

/**
 * Shows the pagination
 */
function template_mlsearch_below()
{
	// Show the page numbers again. (makes 'em easier to find!)
	template_pagesection();

	echo '
	</div>';
}
