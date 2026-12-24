<?php

/**
 * All the vital helper functions for use in email posting, formatting, and conversion,
 * and boy are there a bunch!
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

use BBC\PreparseCode;
use ElkArte\Attachments\AttachmentsDirectory;
use ElkArte\Attachments\TemporaryAttachment;
use ElkArte\Attachments\TemporaryAttachmentsList;
use ElkArte\Cache\Cache;
use ElkArte\Converters\Html2BBC;
use ElkArte\Converters\Html2Md;
use ElkArte\Helper\Util;
use ElkArte\Languages\Txt;
use ElkArte\Mail\PreparseMail;
use ElkArte\Maillist\EmailFormat;
use ElkArte\Maillist\EmailParse;
use ElkArte\MembersList;
use ElkArte\Notifications\Notifications;
use ElkArte\Notifications\NotificationsTask;
use ElkArte\Notifications\PostNotificationQueue;
use ElkArte\User;
use ElkArte\UserInfo;
use Michelf\MarkdownExtra;

/**
 * Converts text / HTML to BBC
 *
 * What it does:
 *
 * - Protects certain tags from conversion
 * - Strips original message from the reply if possible
 * - If the email is HTML-based, then this will convert basic HTML tags to BBC tags
 * - If the email is plain text, it will convert it to HTML based on Markdown text
 *  conventions, and then that will be converted to BBC.
 *
 * @param string $text plain or HTML text
 * @param bool $html
 *
 * @return string
 * @uses Html2BBC.class.php for the HTML to BBC conversion
 * @uses Markdown.php for text to HTML conversions
 * @package Maillist
 */
function pbe_email_to_bbc($text, $html)
{
	// Define some things that need to be converted/modified, outside normal HTML or Markdown
	$tags = [
		'~\*\*\s?(.*?)\*\*~is' => '**$1**', // set as markup bold
		'~<\*>~' => '&lt;*&gt;', // <*> as set in default Mailist Templates
		'~^-{3,}~' => '<hr>', // 3+ --- to hr
		'~#([0-9a-fA-F]{4,6}\b)~' => '&#35;$1', // HTML entities
	];

	// We are starting with HTML, our goal is to convert the best parts of it to BBC,
	$text = pbe_run_parsers($text);

	if ($html)
	{
		// upfront pre-process $tags, mostly for the email template strings
		$text = preg_replace(array_keys($tags), array_values($tags), $text);
	}
	// Starting with plain text, possibly even Markdown style ;)
	else
	{
		// Set a gmail flag for special quote processing since its quotes are strange
		$gmail = (bool) preg_match('~<div class="gmail_quote">~i', $text);

		// Attempt to fix textual ('>') quotes, so we also fix wrapping issues first!
		$text = pbe_fix_email_quotes($text, $gmail);
		$text = str_replace(['[quote]', '[/quote]'], ['&gt;blockquote>', '&gt;/blockquote>'], $text);

		// Convert this (Markdown) text to HTML
		$text = preg_replace(array_keys($tags), array_values($tags), $text);
		$parser = new MarkdownExtra;
		$parser->hashtag_protection = true;
		$text = $parser->transform($text);
		$text = str_replace(['&gt;blockquote>', '&gt;/blockquote>'], ['<blockquote>', '</blockquote>'], $text);
	}

	// Convert the resulting HTML to BBC
	$bbc_converter = new Html2BBC($text, $html);
	$bbc_converter->skip_tags(['font', 'span']);
	$bbc_converter->skip_styles(['font-family', 'font-size', 'color']);

	$text = $bbc_converter->get_bbc();

	// Some tags often end up as just empty tags - remove those.
	$emptytags = [
		'~\[[bisu]\]\s*\[/[bisu]\]~' => '',
		'~\[quote\]\s*\[/quote\]~' => '',
		'~\[center\]\s*\[/center\]~' => '',
		'~(\n){3,}~si' => "\n\n",
	];

	return preg_replace(array_keys($emptytags), array_values($emptytags), $text);
}

/**
 * Runs the ACP email parsers
 *   - Returns cut email or original if the cut results in a blank message
 *
 * @param string $text
 * @return string
 */
function pbe_run_parsers($text)
{
	if (empty($text))
	{
		return '';
	}

	// Run our parsers, as defined in the ACP, to remove the original "replied to" message
	$text_save = $text;
	$result = pbe_parse_email_message($text);

	// If we have no message left after running the parser, then they may have replied
	// below and/or inside the original message. People like this should not be allowed
	// to use the net or be forced to read their own messed up emails
	if (empty($result) || (trim(strip_tags(pbe_filter_email_message($text))) === ''))
	{
		return $text_save;
	}

	return $text;
}

/**
 * Prepares the email body so that it looks like a forum post
 *
 * What it does:
 *
 * - Removes extra content as defined in the ACP filters
 * - Fixes quotes and quote levels
 * - Re-flows (unfolds) an email using the EmailFormat.class
 * - Attempts to remove any exposed email address
 *
 * @param string $body
 * @param string $real_name
 * @param string $charset character set of the text
 *
 * @return null|string
 * @package Maillist
 *
 * @uses EmailFormat.class.php
 */
function pbe_fix_email_body($body, $real_name = '', $charset = 'UTF-8')
{
	global $txt;

	// Remove the \r's now so its done
	$body = trim(str_replace("\r", '', $body));

	// Remove any control characters
	$body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $body);

	// Remove the riff-raff as defined by the ACP filters
	$body = pbe_filter_email_message($body);

	// Any old school email john smith wrote: etc. style quotes that we need to update
	$body = pbe_fix_client_quotes($body);

	// Remove any exposed email addresses that are in the reply
	$body = preg_replace('~>' . $txt['to'] . '(.*)@(.*?)(?:\n|\[br])~i', '', $body);
	$body = preg_replace('~\b\s?[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,4}\b.?' . $txt['email_wrote'] . ':\s?~i', '', $body);
	$body = preg_replace('~<(.*?)>(.*@.*?)(?:\n|\[br])~', '$1' . "\n", $body);
	$body = preg_replace('~' . $txt['email_quoting'] . ' (.*) (?:<|&lt;|\[email]).*?@.*?(?:>|&gt;|\[/email]):~i', '', $body);

	// Remove multiple sequential blank lines, again
	$body = preg_replace('~(\n\s?){3,}~i', "\n\n", $body);

	// Check and remove any blank quotes
	$body = preg_replace('~\[quote(?:\s[^\]]*)?\]\s*(?:\[br\]\s*)*\[/quote]~i', '', $body);

	// Reflow and Cleanup this message to something that looks normal-er
	return (new EmailFormat())->reflow($body, $real_name, $charset);
}

/**
 * Replaces a messages >'s with BBC [quote] [/quote] blocks
 *
 * - Uses quote depth function
 * - Works with nested quotes of many forms >, > >, >>, >asd
 * - Bypassed for gmail as it only block quotes the outer layer and then plain
 * text > quotes the inner, which is confusing to all
 *
 * @param string $body
 * @param bool $html
 *
 * @return string
 * @package Maillist
 */
function pbe_fix_email_quotes($body, $html)
{
	// Coming from HTML, then remove lines that start with > and are inside [quote] ... [/quote] blocks
	if ($html)
	{
		$quotes = [];
		if (preg_match_all('~\[quote](.*)\[/quote]~sU', $body, $quotes, PREG_SET_ORDER))
		{
			foreach ($quotes as $quote)
			{
				$quotenew = preg_replace('~^\s?> (.*)$~m', '$1', $quote[1] . "\n");
				$body = str_replace($quote[0], '[quote]' . $quotenew . '[/quote]', $body);
			}
		}
	}

	// Create a line-by-line array broken on the newlines
	$body_array = explode("\n", $body);
	$original = $body_array;

	// Init
	$current_quote = 0;
	$quote_done = '';

	// Go line by line and add the quote blocks where needed, fixing where needed
	for ($i = 0, $num = count($body_array); $i < $num; $i++)
	{
		$body_array[$i] = trim($body_array[$i]);

		// Get the quote "depth" level for this line
		$level = pbe_email_quote_depth($body_array[$i]);

		// No quote marker on this line, but we are in a quote
		if ($level === 0 && $current_quote > 0)
		{
			// Make sure we don't have an email wrap issue
			$level_prev = pbe_email_quote_depth($original[$i - 1], false);
			$level_next = pbe_email_quote_depth($original[$i + 1], false);

			// A line between two = quote or descending quote levels,
			// probably an email break, so join (wrap) it back up and continue
			if (($level_prev !== 0) && ($level_prev >= $level_next && $level_next !== 0))
			{
				$body_array[$i - 1] .= ' ' . $body_array[$i];
				unset($body_array[$i]);
				continue;
			}
		}

		// No quote or in the same quote just continue
		if ($level === $current_quote)
		{
			continue;
		}

		// Deeper than we were, so add a quote
		if ($level > $current_quote)
		{
			$qin_temp = '';
			while ($level > $current_quote)
			{
				$qin_temp .= '[quote]' . "\n";
				$current_quote++;
			}

			$body_array[$i] = $qin_temp . $body_array[$i];
		}

		// Less deep so back out
		if ($level < $current_quote)
		{
			$qout_temp = '';
			while ($level < $current_quote)
			{
				$qout_temp .= '[/quote]' . "\n";
				$current_quote--;
			}

			$body_array[$i] = $qout_temp . $body_array[$i];
		}

		// That's all I have to say about that
		if ($level === 0 && $current_quote !== 0)
		{
			$quote_done = '';
			while ($current_quote)
			{
				$quote_done .= '[/quote]' . "\n";
				$current_quote--;
			}

			$body_array[$i] = $quote_done . $body_array[$i];
		}
	}

	// No more lines, let's just make sure we did not leave ourselves any open quotes
	if (!empty($current_quote))
	{
		$quote_done = '';
		while (!empty($current_quote))
		{
			$quote_done .= '[/quote]' . "\n";
			$current_quote--;
		}

		$body_array[$i] = $quote_done;
	}

	// Join the array back together while dropping null index's
	return implode("\n", array_values($body_array));
}

/**
 * Looks for text quotes in the form of > and returns the current level for the line
 *
 * - If update is true (default), will strip the >'s and return the numeric level found
 * - Called by pbe_fix_email_quotes
 *
 * @param string $string
 * @param bool $update
 *
 * @return int
 * @package Maillist
 *
 */
function pbe_email_quote_depth(&$string, $update = true)
{
	// Get the quote "depth" level for this line
	$level = 0;
	$check = true;
	$string_save = $string;

	while ($check)
	{
		// We have a quote marker, increase our depth and strip the line of that quote marker
		if ($string === null)
		{
			$check = false;
		}
		elseif ($string === '>' || str_starts_with($string, '> '))
		{
			$level++;
			$string = substr($string, 2);
		}
		// Maybe a poorly nested quote, with no spaces between the >'s or the > and the data with no space
		elseif ((str_starts_with($string, '>>')) || (preg_match('~^>[a-z0-9<-]+~Ui', $string) === 1))
		{
			$level++;
			$string = substr($string, 1);
		}
		// All done getting the depth
		else
		{
			$check = false;
		}
	}

	if (!$update)
	{
		$string = $string_save;
	}

	return $level;
}

/**
 * Loads the ACP email filters / parsers, cached for the duration of the request
 *
 * @param string $style 'filter' or 'parser'
 * @param bool $reset if true, drops the cached rows (call after the filters are edited)
 *
 * @return array
 * @package Maillist
 */
function pbe_load_filters($style, $reset = false)
{
	static $cache = [];

	if ($reset)
	{
		$cache = [];
	}

	if (isset($cache[$style]))
	{
		return $cache[$style];
	}

	$rows = [];
	database()->fetchQuery('
		SELECT
			filter_from, filter_to, filter_type
		FROM {db_prefix}postby_emails_filters
		WHERE filter_style = {string:filter_style}
		ORDER BY ' . ($style === 'parser' ? '' : 'filter_type ASC, ') . 'filter_order ASC',
		[
			'filter_style' => $style
		]
	)->fetch_callback(
		static function ($row) use (&$rows, $style) {
			if ($style === 'parser')
			{
				$rows[] = [
					'type' => $row['filter_type'] === 'regex' ? 'regex' : 'string',
					'parser' => $row['filter_from']
				];
			}
			else
			{
				$rows[] = $row;
			}
		}
	);

	return $cache[$style] = $rows;
}

/**
 * Adds a modifier to a delimited PCRE pattern if it is not already present
 *
 * @param string $pattern
 * @param string $modifier
 *
 * @return string
 * @package Maillist
 */
function pbe_regex_add_modifier($pattern, $modifier)
{
	if (!is_string($pattern) || $pattern === '' || strlen($pattern) < 2)
	{
		return $pattern;
	}

	// Delimiter characters that have paired closing forms
	$delimiter = $pattern[0];
	$closers = ['(' => ')', '[' => ']', '{' => '}', '<' => '>'];
	$closer = $closers[$delimiter] ?? $delimiter;

	// Find the closing delimiter from the end, keeping any modifiers
	$end = strrpos($pattern, $closer);
	if ($end === false || $end === 0)
	{
		return $pattern;
	}

	$modifiers = substr($pattern, $end + 1);
	if (!preg_match('~^[a-zA-Z]*$~', $modifiers) || str_contains($modifiers, $modifier))
	{
		return $pattern;
	}

	return substr($pattern, 0, $end + 1) . $modifiers . $modifier;
}

/**
 * Finds the span of the quoted original message that starts at a parser match
 *
 * - Keeps reply text above and below the quoted block
 * - Handles HTML blockquote wrappers (including nested quotes) and plain text > quotes
 *
 * @param string $body
 * @param int $start offset where the quote header was matched
 * @param int $matchLength length of the matched quote header
 *
 * @return int[]|null [start, end) offsets of the quoted block, null if the end can not be found
 * @package Maillist
 */
function pbe_quote_removal_span($body, $start, $matchLength)
{
	$looks_html = preg_match('~<[a-z][^>]*>~i', $body) === 1;

	// Include the quote attribution wrapper div in the removal when present
	if ($looks_html
		&& preg_match('~<div\b[^>]*\bclass\s*=\s*(["\'])[^"\']*\b(?:moz-cite-prefix|gmail_attr|OutlookMessageHeader)\b[^"\']*\1[^>]*>\s*$~i', substr($body, 0, $start), $wrapper, PREG_OFFSET_CAPTURE))
	{
		$start = $wrapper[0][1];
	}

	$tail = substr($body, $start);

	if ($looks_html)
	{
		// Find the first blockquote at or after the match, then its matching close
		if (preg_match('~<blockquote\b~i', $tail, $block, PREG_OFFSET_CAPTURE)
			&& preg_match_all('~</?blockquote\b[^>]*>~i', $tail, $tags, PREG_OFFSET_CAPTURE))
		{
			$block_start = $block[0][1];
			$depth = 0;
			foreach ($tags[0] as $tag)
			{
				if ($tag[1] < $block_start)
				{
					continue;
				}

				$depth += str_starts_with(strtolower($tag[0]), '</') ? -1 : 1;
				if ($depth === 0)
				{
					return [$start, $start + $tag[1] + strlen($tag[0])];
				}
			}
		}

		return null;
	}

	// Plain text: remove the attribution line and the following quoted '>' lines,
	// but leave any non-quoted response text that follows the quote
	$length = strlen($body);
	$after_header = $start + $matchLength;
	if ($after_header >= $length)
	{
		return null;
	}

	$line_end = strpos($body, "\n", $after_header);
	$remaining_line = substr($body, $after_header, $line_end === false ? $length - $after_header : $line_end - $after_header);
	$pos = str_starts_with(ltrim($remaining_line), '>')
		? $after_header
		: ($line_end === false ? $length : $line_end + 1);

	$quote_end = $pos;
	$found_quoted = false;

	while ($pos < $length)
	{
		$next_line = strpos($body, "\n", $pos);
		$line_end_pos = $next_line === false ? $length : $next_line;
		$line = substr($body, $pos, $line_end_pos - $pos);

		if (str_starts_with(ltrim($line), '>'))
		{
			$found_quoted = true;
			$quote_end = $next_line === false ? $length : $next_line + 1;
			$pos = $quote_end;
			continue;
		}

		// Blank lines belong to the quote only when another quoted line follows
		if (trim($line) === '')
		{
			$look = $next_line === false ? $length : $next_line + 1;
			$look_pos = $look;
			$next_line_text = '';
			while ($look_pos < $length)
			{
				$look_end = strpos($body, "\n", $look_pos);
				$look_end_pos = $look_end === false ? $length : $look_end;
				$candidate = substr($body, $look_pos, $look_end_pos - $look_pos);
				if (trim($candidate) !== '')
				{
					$next_line_text = $candidate;
					break;
				}
				$look_pos = $look_end === false ? $length : $look_end + 1;
			}

			if ($next_line_text !== '' && str_starts_with(ltrim($next_line_text), '>'))
			{
				$quote_end = $look;
				$pos = $look;
				continue;
			}
		}

		break;
	}

	if ($found_quoted)
	{
		return [$start, $quote_end];
	}

	return null;
}

/**
 * Cuts a matched quoted message from the body while keeping responses above/below it
 *
 * @param string $body
 * @param int $start
 * @param int $matchLength
 * @package Maillist
 */
function pbe_cut_quoted_message(&$body, $start, $matchLength)
{
	$span = pbe_quote_removal_span($body, $start, $matchLength);

	if ($span === null)
	{
		// No identifiable quote block end, fall back to keeping only the text above the quote
		$body = substr($body, 0, $start);
		return;
	}

	$before = substr($body, 0, $span[0]);
	$after = substr($body, $span[1]);
	$body = $before . $after;
}

/**
 * Splits a message at a given string, returning the reply text around the quoted portion
 *
 * - Intended to split off the 'replied to' portion that often follows the reply
 * - Uses parsers as defined in the ACP to do its searching
 * - Stops after the first successful hit occurs
 * - Goes in the order defined in the table
 * - Keeps reply text both above and below a quoted original message
 *
 * @param string $body
 * @return bool on find
 * @package Maillist
 */
function pbe_parse_email_message(&$body)
{
	$expressions = pbe_load_filters('parser');

	// Look for the markers, **stop** after the first successful one, good hunting!
	foreach ($expressions as $expression)
	{
		$start = false;
		$match_length = 0;

		if ($expression['type'] === 'regex')
		{
			$match = [];
			$pattern = $expression['parser'];
			$matched = @preg_match($pattern, $body, $match, PREG_OFFSET_CAPTURE);

			// HTML replies often split quote headers across lines/tags, retry with DOTALL
			if ($matched !== 1)
			{
				$dotall = pbe_regex_add_modifier($pattern, 's');
				if ($dotall !== $pattern)
				{
					$matched = @preg_match($dotall, $body, $match, PREG_OFFSET_CAPTURE);
				}
			}

			if ($matched === 1 && $match[0][0] !== '')
			{
				$start = $match[0][1];
				$match_length = strlen($match[0][0]);
			}
		}
		else
		{
			$pos = strpos($body, $expression['parser']);
			if ($pos !== false && $expression['parser'] !== '')
			{
				$start = $pos;
				$match_length = strlen($expression['parser']);
			}
		}

		if ($start !== false)
		{
			pbe_cut_quoted_message($body, $start, $match_length);
			return true;
		}
	}

	// Last resort, catch common reply attribution formats even if an ACP parser is missing
	$fallbacks = [
		'~<div[^>]*class=["\'][^"\']*\b(?:moz-cite-prefix|gmail_attr|gmail_quote)\b[^"\']*["\'][^>]*>\s*On\s+.{1,300}?\bwrote:\s*(?:<br\s*/?>|</div>)?~is',
		'~On\s+(?:[A-Z][a-z]{2,9},\s+)?(?:[A-Z][a-z]{2,9}\s+\d{1,2},\s+\d{4}|\d{1,2}[/\-]\d{1,2}[/\-]\d{2,4})(?:,?\s+(?:at\s+)?\d{1,2}:\d{2}(?::\d{2})?(?:\s*[AP]\.?M\.?)?)?,?\s+.{1,300}?\bwrote:\s*~is',
		'~(?:-{2,}\s*(?:Original|Reply)\s+Message\s*-{2,}|<blockquote[^>]*\btype=["\']?cite\b)~i',
	];

	foreach ($fallbacks as $pattern)
	{
		$match = [];
		if (@preg_match($pattern, $body, $match, PREG_OFFSET_CAPTURE) === 1 && $match[0][0] !== '')
		{
			pbe_cut_quoted_message($body, $match[0][1], strlen($match[0][0]));
			return true;
		}
	}

	return false;
}

/**
 * Searches for extraneous text and removes/replaces it
 *
 * - Uses filters as defined in the ACP to do the search / replace
 * - Will apply regex filters first, then string match filters
 * - Apply all filters to a message
 *
 * @param string $text
 *
 * @return string
 * @package Maillist
 *
 */
function pbe_filter_email_message($text)
{
	if (empty($text))
	{
		return '';
	}

	// The text filters (cached per request), regex first and ordered by the filter order ...
	foreach (pbe_load_filters('filter') as $row)
	{
		if ($row['filter_type'] === 'regex')
		{
			// Newline madness
			if (!empty($row['filter_to']))
			{
				$row['filter_to'] = str_replace('\n', "\n", $row['filter_to']);
			}

			// Test the regex and if good use, else skip, don't want a bad regex to empty the message!
			$temp = @preg_replace($row['filter_from'], $row['filter_to'], $text);
			if ($temp !== null)
			{
				$text = $temp;
			}
		}
		else
		{
			$text = str_replace($row['filter_from'], $row['filter_to'], $text);
		}
	}

	return $text;
}

/**
 * Finds Re: Subject: FW: FWD or [$sitename] in the subject and strips it
 *
 * - Recursively calls itself till no more tags are found
 *
 * @param string $text
 * @param bool $check if true will return whether tags were found
 *
 * @return bool|string
 * @package Maillist
 *
 */
function pbe_clean_email_subject($text, $check = false)
{
	global $txt, $modSettings, $mbname;

	$sitename = empty($modSettings['maillist_sitename']) ? $mbname : $modSettings['maillist_sitename'];

	// Find Re: Subject: FW: FWD or [$sitename] in the subject and strip it
	$re = stripos($text, $txt['RE:']);
	if ($re !== false)
	{
		$text = substr($text, 0, $re) . substr($text, $re + strlen($txt['RE:']), strlen($text));
	}

	$su = stripos($text, $txt['SUBJECT:']);
	if ($su !== false)
	{
		$text = substr($text, 0, $su) . substr($text, $su + strlen($txt['SUBJECT:']), strlen($text));
	}

	$fw = stripos($text, $txt['FW:']);
	if ($fw !== false)
	{
		$text = substr($text, 0, $fw) . substr($text, $fw + strlen($txt['FW:']), strlen($text));
	}

	$gr = strpos($text, '[' . $sitename . ']');
	if ($gr !== false)
	{
		$text = substr($text, 0, $gr) . substr($text, $gr + strlen($sitename) + 2, strlen($text));
	}

	$fwd = stripos($text, $txt['FWD:']);
	if ($fwd !== false)
	{
		$text = substr($text, 0, $fwd) . substr($text, $fwd + strlen($txt['FWD:']), strlen($text));
	}

	// if not done, then call ourselves again; we like the sound of our name
	if (stripos($text, (string) $txt['RE:']) || stripos($text, $txt['FW:']) || stripos($text, $txt['FWD:']) || strpos($text, '[' . $sitename . ']'))
	{
		$text = pbe_clean_email_subject($text);
	}

	// clean or not?
	if ($check)
	{
		return ($re === false && $su === false && $gr === false && $fw === false && $fwd === false);
	}

	return trim($text);
}

/**
 * Used if the original email could not be removed from the message (top of post)
 *
 * - Tries to quote the original message instead of using a loose original message search
 * - Looks for email client original message tags and converts them to bbc quotes
 *
 * @param string $body
 *
 * @return null|string
 * @package Maillist
 *
 */
function pbe_fix_client_quotes($body)
{
	global $txt;

	// Define some common quote markers (from the original messages)
	// @todo ACP for this? ... not sure
	$regex = [];

	// On sun, jan 12, 2020 at 10:10 AM, John Smith wrote: [quote]
	$regex[] = '~(?:' . $txt['email_on'] . ')?\w{3}, \w{3} \d{1,2},\s?\d{4} ' . $txt['email_at'] . ' \d{1,2}:\d{1,2} [AP]M,(.*)?' . $txt['email_wrote'] . ':\s?\s{1,4}\[quote\]~i';
	// [quote] on: mon jan 12, 2004 John Smith wrote:
	$regex[] = '~\[quote\]\s?' . $txt['email_on'] . ': \w{3} \w{3} \d{1,2}, \d{4} (.*)?' . $txt['email_wrote'] . ':\s~i';
	// on jan 12, 2020 at 10:10 PM, John Smith wrote:   [quote]
	$regex[] = '~' . $txt['email_on'] . ' \w{3} \d{1,2}, \d{4}, ' . $txt['email_at'] . ' \d{1,2}:\d{1,2} [AP]M,(.*)?' . $txt['email_wrote'] . ':\s{1,4}\[quote\]~i';
	// on jan 12, 2020 at 10:10, John Smith wrote   [quote]
	$regex[] = '~' . $txt['email_on'] . ' \w{3} \d{1,2}, \d{4}, ' . $txt['email_at'] . ' \d{1,2}:\d{1,2}, (.*)?' . $txt['email_wrote'] . ':\s{1,4}\[quote\]~i';
	// quoting: John Smith on stuffz at 10:10:23 AM
	$regex[] = '~' . $txt['email_quotefrom'] . ': (.*) ' . $txt['email_on'] . ' .* ' . $txt['email_at'] . ' \d{1,2}:\d{1,2}:\d{1,2} [AP]M~';
	// quoting John Smith <johnsmith@tardis.com>
	$regex[] = '~' . $txt['email_quoting'] . ' (.*) (?:<|&lt;|\[email\]).*?@.*?(?:>|&gt;|\[\/email\]):~i';
	// --- in some group name "John Smith" <johnsmith@tardis.com> wrote:
	$regex[] = '~---\s.*?"(.*)"\s+' . $txt['email_wrote'] . ':\s(\[quote\])?~i';
	// --- in some@group.name John Smith wrote
	$regex[] = '~---\s.*?\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,6}\b,\s(.*?)\s' . $txt['email_wrote'] . ':?~iu';
	// --- In some@g..., "someone"  wrote:
	$regex[] = '~---\s.*?\b[A-Z0-9._%+-]+@[A-Z0-9][.]{3}, [A-Z0-9._%+\-"]+\b(.*?)\s' . $txt['email_wrote'] . ':?~iu';
	// --- In [email]something[/email] "someone" wrote:
	$regex[] = '~---\s.*?\[email=.*?/email\],?\s"?(.*?)"?\s' . $txt['email_wrote'] . ':?~iu';
	// On 12/19/2026 10:41 AM, John Smith wrote: [quote]
	$regex[] = '~' . $txt['email_on'] . ' \d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4},?\s+(?:' . $txt['email_at'] . '\s+)?\d{1,2}:\d{1,2}(?::\d{1,2})?\s?(?:[AP]\.?M\.?)?,?\s*(.{1,300}?)\s*' . $txt['email_wrote'] . ':\s*(?:\[br\]\s*)*(?=\[quote\])~is';

	// For each one see if we can do nice [quote author=john smith]
	foreach ($regex as $reg)
	{
		if (preg_match_all($reg, $body, $matches, PREG_SET_ORDER))
		{
			foreach ($matches as $quote)
			{
				$quote[1] = preg_replace('~\[email].*\[/email]~', '', $quote[1]);
				$author = trim($quote[1]);
				$pos = strpos($body, $quote[0]);
				if ($pos === false)
				{
					continue;
				}

				// If the header already consumed a [quote] tag, keep just the authored opening tag
				if (preg_match('~\[quote(?:\s[^\]]*)?\]\s*$~i', $quote[0]))
				{
					$body = substr_replace($body, "\n[quote author=" . $author . "]\n", $pos, strlen($quote[0]));
					continue;
				}

				// Otherwise merge the author into the quote tag that follows to avoid nested duplicate quotes
				$after = substr($body, $pos + strlen($quote[0]));
				if (preg_match('~^[ \t\r\n]*(?:\[br\]\s*)*\[quote(?:\s[^\]]*)?\]~i', $after, $next_quote))
				{
					$body = substr_replace($body, "\n[quote author=" . $author . "]", $pos, strlen($quote[0]) + strlen($next_quote[0]));
				}
				else
				{
					$body = substr_replace($body, "\n[quote author=" . $author . "]\n", $pos, strlen($quote[0]));
				}
			}
		}
	}

	return $body;
}

/**
 * Does a single replacement of the first found string in the haystack
 *
 * @param string $needle
 * @param string $replace
 * @param string $haystack
 * @return string
 * @package Maillist
 */
function pbe_str_replace_once($needle, $replace, $haystack)
{
	// Looks for the first occurrence of $needle in $haystack and replaces it with $replace
	$pos = strpos($haystack, $needle);
	if ($pos === false)
	{
		return $haystack;
	}

	return substr_replace($haystack, $replace, $pos, strlen($needle));
}

/**
 * Creates a failed email entry in the postby_emails_error table
 *
 * - Attempts autocorrect for common errors so the admin / moderator
 * - Can choose to approve the email with the corrections
 *
 * @param string $error
 * @param EmailParse $email_message
 *
 * @return bool
 * @package Maillist
 *
 */
function pbe_emailError($error, $email_message)
{
	global $txt;

	$db = database();

	Txt::load('EmailTemplates');

	// Some extra items we will need to remove from the message subject
	$pm_subject_leader = str_replace('{SUBJECT}', '', $txt['new_pm_subject']);

	// Clean the subject like we don't know where it has been
	$subject = trim(str_replace($pm_subject_leader, '', $email_message->subject));
	$subject = pbe_clean_email_subject($subject);
	$subject = ($subject === '' ? $txt['no_subject'] : $subject);

	// Normalize nullable parser values so db placeholder replacement always has concrete keys/values.
	$message_key = $email_message->message_key ?? '';
	$message_type = $email_message->message_type ?? '';
	$message_id = $email_message->message_id ?? 0;
	$email_from = $email_message->email['from'] ?? '';
	$raw_message = $email_message->raw_message ?? '';
	$board_id = -1;

	// First up is the old, wrong email address, let's see who this should have come from if
	// it is not a new topic request
	if ($error === 'error_not_find_member' && $email_message->message_type !== 'x')
	{
		$key_owner = query_key_owner($email_message);
		if (!empty($key_owner))
		{
			// Valid key so show who should have sent this key in? email aggravaters :P often messes this up
			$email_from .= ' => ' . $key_owner;
		}
	}

	// A valid key but it was not sent to this user ... but we did get the email from a valid site user
	if ($error === 'error_key_sender_match')
	{
		$key_owner = query_key_owner($email_message);
		if (!empty($key_owner))
		{
			// Valid key so show who should have sent this key in
			$email_from = $key_owner . ' => ' . $email_from;
		}
	}

	// No key? We should at a minimum have who it's from and a subject, so use that
	if ($email_message->message_type !== 'x' && (empty($message_key) || $error === 'error_pm_not_found'))
	{
		// We don't have the message type (since we don't have a key)
		// Attempt to see if it might be a PM, so we handle it correctly
		if (empty($message_type) && (str_contains($email_message->subject, (string) $pm_subject_leader)))
		{
			$message_type = 'p';
		}

		// Find all keys sent to this user, sorted by date
		$user_keys = query_user_keys($email_from);

		// While we have keys to look at, see if we can match up this lost message on subjects
		foreach ($user_keys as $user_key)
		{
			$key = $user_key['message_key'];
			$type = $user_key['message_type'];
			$message = $user_key['message_id'];

			// If we know/suspect it's an "m,t or p", then use that to avoid a match on a wrong type; that would be bad ;)
			// Look up this message/topic/pm and see if the subjects match ... if they do, then tada!
			if (((!empty($message_type) && $message_type === $type) || (empty($message_type) && $type !== 'p'))
				&& query_load_subject($message, $type, $email_from) === $subject)
			{
				// This email has a subject that matches the subject of a message that was sent to them
				$message_key = $key;
				$message_id = $message;
				$message_type = $type;
				break;
			}
		}
	}

	// Maybe we have enough to find the board id where this was going
	if (!empty($message_id) && $message_type !== 'p')
	{
		$board_id = query_load_board($message_id);
	}

	// Log the error so the moderators can take a look, helps keep them sharp
	$id = isset($_REQUEST['item']) ? (int) $_REQUEST['item'] : 0;
	$db->insert(empty($id) ? 'ignore' : 'replace',
		'{db_prefix}postby_emails_error',
		[
			'id_email' => 'int', 'error' => 'string', 'message_key' => 'string',
			'subject' => 'string', 'message_id' => 'int', 'id_board' => 'int',
			'email_from' => 'string', 'message_type' => 'string', 'message' => 'string'],
		[
			$id, $error, $message_key,
			$subject, $message_id, $board_id,
			$email_from, $message_type, $raw_message],
		['id_email']
	);

	// Flush the moderator error number cache, if we are here, it likely just changed.
	Cache::instance()->remove('num_menu_errors');

	// If not running from the cli, then go back to the form
	if (isset($_POST['item']))
	{
		// Back to the form we go
		$_SESSION['email_error'] = $txt[$error];
		redirectexit('action=admin;area=maillist');
	}

	return false;
}

/**
 * Writes email attachments as temp names in the proper attachment directory
 *
 * What it does:
 *
 * - Populates TemporaryAttachmentsList with the email attachments
 * - Does all the checks to validate them
 * - Skips ones flagged with errors
 * - Adds valid ones to attachmentOptions
 * - Calls createAttachment to store them
 *
 * @param array $pbe
 * @param EmailParse $email_message
 *
 * @return array
 * @package Maillist
 *
 */
function pbe_email_attachments($pbe, $email_message)
{
	// Trying to attach a file with this post...
	global $modSettings, $context, $txt;

	// Init
	$attachIDs = [];
	$tmp_attachments = new TemporaryAttachmentsList();

	// Make sure we know where to upload
	$attachmentDirectory = new AttachmentsDirectory($modSettings, database());
	try
	{
		$attachmentDirectory->automanageCheckDirectory(isset($_REQUEST['action']) && $_REQUEST['action'] === 'admin');

		$attach_current_dir = $attachmentDirectory->getCurrent();

		if (!is_dir($attach_current_dir))
		{
			$tmp_attachments->setSystemError('attach_folder_warning');
			\ElkArte\Errors\Errors::instance()->log_error(sprintf($txt['attach_folder_admin_warning'], $attach_current_dir), 'critical');
		}
	}
	catch (\Exception $exception)
	{
		// If the attachment folder is not there: error.
		$tmp_attachments->setSystemError($exception->getMessage());
	}

	// For attachmentChecks function
	require_once(SUBSDIR . '/Attachments.subs.php');
	$context['attachments'] = ['quantity' => 0, 'total_size' => 0];

	// Create the file(s) with a temp name, so we can validate its contents/type
	foreach ($email_message->attachments as $name => $attachment)
	{
		if ($tmp_attachments->hasSystemError())
		{
			continue;
		}

		$attachID = $tmp_attachments->getTplName($pbe['profile']['id_member'], bin2hex(random_bytes(16)));

		// Write the contents to an actual file
		$destName = $attach_current_dir . '/' . $attachID;
		if (file_put_contents($destName, $attachment) !== false)
		{
			@chmod($destName, 0644);

			$temp_file = new TemporaryAttachment([
				'name' => basename($name),
				'tmp_name' => $destName,
				'attachid' => $attachID,
				'user_id' => $pbe['profile']['id_member'],
				'size' => strlen($attachment),
				'type' => null,
				'id_folder' => $attachmentDirectory->currentDirectoryId(),
			]);

			// Make sure it's valid
			$temp_file->doElkarteUploadChecks($attachmentDirectory);
			$tmp_attachments->addAttachment($temp_file);
		}
	}

	$prefix = $tmp_attachments->getTplName($pbe['profile']['id_member']);

	// Space for improvement: move the removeAll to the end before ->unset
	if ($tmp_attachments->hasSystemError())
	{
		$tmp_attachments->removeAll();
	}
	else
	{
		// Get the results from attachmentChecks and see if it is suitable for posting
		foreach ($tmp_attachments as $attachID => $attachment)
		{
			// If there were any errors, we just skip that file
			if (!str_contains($attachID, (string) $prefix) || $attachment->hasErrors())
			{
				$attachment->remove(false);
				continue;
			}

			// Load the attachmentOptions array with the data needed to create an attachment
			$attachmentOptions = [
				'post' => 0,
				'poster' => $pbe['profile']['id_member'],
				'name' => $attachment['name'],
				'tmp_name' => $attachment['tmp_name'],
				'size' => (int) $attachment['size'],
				'mime_type' => (string) $attachment['type'],
				'id_folder' => (int) $attachment['id_folder'],
				'approved' => !$modSettings['postmod_active'] || in_array('post_unapproved_attachments', $pbe['user_info']['permissions']),
				'errors' => [],
			];

			// Make it available to the forum/post
			if (createAttachment($attachmentOptions))
			{
				$attachIDs[] = $attachmentOptions['id'];
				if (!empty($attachmentOptions['thumb']))
				{
					$attachIDs[] = $attachmentOptions['thumb'];
				}
			}
			// We had a problem, so simply remove it
			else
			{
				$tmp_attachments->removeById($attachID, false);
			}
		}
	}

	$tmp_attachments->unset();

	return $attachIDs;
}

/**
 * Converts a post/pm to text (Markdown) for sending in an email
 *
 * - Censors everything it will send
 * - Pre-converts select bbc tags to HTML, so they can be Markdown properly
 * - Uses parse-bbc to convert remaining BBC to HTML
 * - Uses html2markdown to convert HTML into Markdown text suitable for email
 * - If someone wants to write a direct BBC->Markdown conversion tool, I'm listening!
 *
 * @param string $message
 * @param string $subject
 * @param string $signature
 * @package Maillist
 */
function pbe_prepare_text(&$message, &$subject = '', &$signature = '')
{
	$mailPreparse = new PreparseMail();
	$message = $mailPreparse->preparseHtml($message);
	$subject = $mailPreparse->preparseSubject($subject);
	$signature = $mailPreparse->preparseSignature($signature);

	// Convert this to text (Markdown)
	$mark_down = new Html2Md($message);
	$message = $mark_down->get_markdown();
}

/**
 * When a DSN (bounce) is received and the feature is enabled, update the settings
 * For the user in question to disable Board and Post notifications. Do not clear
 * Notification subscriptions.
 *
 * When finished, fire off a site notification informing the user of the action and reason
 *
 * @param EmailParse $email_message
 * @package Maillist
 */
function pbe_disable_user_notify($email_message)
{
	global $modSettings;
	$db = database();

	$email = $email_message->get_failed_dest();

	$request = $db->query('', '
		SELECT
			id_member
		FROM {db_prefix}members
		WHERE email_address = {string:email}
		LIMIT 1',
		[
			'email' => $email
		]
	);

	if ($request->num_rows() !== 0)
	{
		[$id_member] = $request->fetch_row();
		$request->free_result();

		// Once we have the member's ID, we can turn off board/topic notifications, announcements, and PM email notifications. This is done
		// by setting notify_regularity->99 ("Never") and notify_announcements->0 ("No") and pm_email_notify->0 ("No").
		$db->query('', '
			UPDATE {db_prefix}members
			SET
				notify_regularity = 99,
				notify_announcements = 0,
				pm_email_notify = 0
			WHERE id_member = {int:id_member}',
			[
				'id_member' => $id_member
			]
		);

		// Now that other notifications have been added, we need to turn off email for those, too.
		$db->query('', '
			DELETE FROM {db_prefix}notifications_pref
			WHERE id_member = {int:id_member}
				AND notification_type = {string:email}',
			[
				'id_member' => $id_member,
				'email' => 'email'
			]
		);

		// Add a "mention" of email notification being disabled
		if (!empty($modSettings['mentions_enabled']))
		{
			$notifier = Notifications::instance();
			$notifier->add(new NotificationsTask(
				'mailfail',
				0,
				$id_member,
				['id_members' => [$id_member]]
			));
			$notifier->send();
		}
	}
}

/**
 * Replace full BBC quote tags with HTML blockquote version where the cite line
 * is used as the first line of the quote.
 *
 * - Callback for pbe_prepare_text
 * - Only changes the leading [quote], the closing /quote is not changed but
 * handled back in the main function
 *
 * @param string[] $matches array of matches from the regex in the preg_replace
 *
 * @return string
 */
function quote_callback($matches)
{
	global $txt;

	$date = '';
	$author = '';

	if (preg_match('~date=(\d{8,10})~ui', $matches[0], $match) === 1)
	{
		$date = $txt['email_on'] . ': ' . date('D M j, Y', $match[1]);
	}

	if (preg_match('~author=([^<>\n]+?)(?=(?:link=|date=|]))~ui', $matches[0], $match) === 1)
	{
		$author = $match[1] . $txt['email_wrote'] . ': ';
	}

	return "\n" . '<blockquote>' . $date . ' ' . $author;
}

/**
 * Loads up the vital user information given an email address
 *
 * - Similar to \ElkArte\MembersList::load, loadPermissions, loadUserSettings, but only loads a
 * subset of that data, enough to validate that a user can make a post to a given board.
 * - Done this way to avoid overwriting user_info etc. for those who are running
 * this function (on behalf of the email owner, similar to profile views etc.)
 *
 * Sets:
 * - pbe['profile']
 * - pbe['profile']['options']
 * - pbe['user_info']
 * - pbe['user_info']['permissions']
 * - pbe['user_info']['groups']
 *
 * @param string $email
 *
 * @return array|bool
 * @package Maillist
 *
 */
function query_load_user_info($email)
{
	global $modSettings, $language;

	$db = database();

	if (empty($email))
	{
		return false;
	}

	// Find the user who owns this email address
	$request = $db->query('', '
		SELECT
			id_member
		FROM {db_prefix}members
		WHERE email_address = {string:email}
		AND is_activated = {int:act}
		LIMIT 1',
		[
			'email' => $email,
			'act' => 1,
		]
	);
	[$id_member] = $request->fetch_row();
	$request->free_result();

	// No user found ... back we go
	if (empty($id_member))
	{
		return false;
	}

	// Load the users profile information
	$pbe = [];
	if (MembersList::load($id_member, false, 'profile'))
	{
		$pbe['profile'] = MembersList::get($id_member);

		// Load in *some* user_info data just like loadUserSettings would do
		if (empty($pbe['profile']['additional_groups']))
		{
			$pbe['user_info']['groups'] = [
				$pbe['profile']['id_group'], $pbe['profile']['id_post_group']];
		}
		else
		{
			$pbe['user_info']['groups'] = array_merge(
				[$pbe['profile']['id_group'], $pbe['profile']['id_post_group']],
				explode(',', $pbe['profile']['additional_groups'])
			);
		}

		// Clean up the groups
		$pbe['user_info']['groups'] = array_map(static function ($v) {
			return (int) $v;
		}, $pbe['user_info']['groups']);

		$pbe['user_info']['groups'] = array_unique($pbe['user_info']['groups']);

		// Load the user's general permissions....
		query_load_permissions('general', $pbe);

		// Set the moderation warning level
		$pbe['user_info']['warning'] = $pbe['profile']['warning'] ?? 0;

		// Work out our query_see_board string for security
		if (in_array(1, $pbe['user_info']['groups'], true))
		{
			$pbe['user_info']['query_see_board'] = '1=1';
		}
		else
		{
			$pbe['user_info']['query_see_board'] = '((FIND_IN_SET(' . implode(', b.member_groups) != 0 OR FIND_IN_SET(', $pbe['user_info']['groups']) . ', b.member_groups) != 0)' . (empty($modSettings['deny_boards_access']) ? '' : ' AND (FIND_IN_SET(' . implode(', b.deny_member_groups) = 0 AND FIND_IN_SET(', $pbe['user_info']['groups']) . ', b.deny_member_groups) = 0)') . ')';
		}

		// Set some convenience items
		$pbe['user_info']['is_admin'] = in_array(1, $pbe['user_info']['groups'], true) ? 1 : 0;
		$pbe['user_info']['id'] = $id_member;
		$pbe['user_info']['username'] = $pbe['profile']['member_name'] ?? '';
		$pbe['user_info']['name'] = $pbe['profile']['real_name'] ?? '';
		$pbe['user_info']['email'] = $pbe['profile']['email_address'] ?? '';
		$pbe['user_info']['language'] = empty($pbe['profile']['lngfile']) || empty($modSettings['userLanguage']) ? $language : $pbe['profile']['lngfile'];
	}

	return empty($pbe) ? false : $pbe;
}

/**
 * Load the user's permissions either general or board-specific
 *
 * - Similar to the functions in loadPermissions()
 *
 * @param string $type board to load board permissions, otherwise general permissions
 * @param array $pbe
 * @param array $topic_info
 * @package Maillist
 */
function query_load_permissions($type, &$pbe, $topic_info = [])
{
	global $modSettings;

	$db = database();

	$where_query = ($type === 'board' ? '({array_int:member_groups}) AND id_profile = {int:id_profile}' : '({array_int:member_groups})');

	// Load up the users board or general site permissions.
	$removals = [];
	$pbe['user_info']['permissions'] = [];
	$db->fetchQuery('
		SELECT
			permission, add_deny
		FROM {db_prefix}' . ($type === 'board' ? 'board_permissions' : 'permissions') . '
		WHERE id_group IN ' . $where_query,
		[
			'member_groups' => $pbe['user_info']['groups'],
			'id_profile' => ($type === 'board') ? $topic_info['id_profile'] : '',
		]
	)->fetch_callback(
		static function ($row) use (&$removals, &$pbe) {
			if (empty($row['add_deny']))
			{
				$removals[] = $row['permission'];
			}
			else
			{
				$pbe['user_info']['permissions'][] = $row['permission'];
			}
		}
	);

	// Remove all the permissions they shouldn't have ;)
	if (!empty($modSettings['permission_enable_deny']))
	{
		$pbe['user_info']['permissions'] = array_diff($pbe['user_info']['permissions'], $removals);
	}
}

/**
 * Reads all the keys that have been sent to a given email id
 *
 * - Returns all keys sent to a user in date order
 *
 * @param string $email email address to lookup
 *
 * @return array
 * @package Maillist
 *
 */
function query_user_keys($email)
{
	$db = database();

	// Find all keys sent to this email, sorted by date
	return $db->fetchQuery('
		SELECT
			message_key, message_type, message_id
		FROM {db_prefix}postby_emails
		WHERE email_to = {string:email}
		ORDER BY time_sent DESC',
		[
			'email' => $email,
		]
	)->fetch_all();
}

/**
 * Return the email that a given key was sent to
 *
 * @param EmailParse $email_message
 * @return string email address the key was sent to
 * @package Maillist
 */
function query_key_owner($email_message)
{
	$db = database();

	if ($email_message->message_key === null && $email_message->message_type === null && $email_message->message_id === null)
	{
		return false;
	}

	// Check that this is a reply to an "actual" message by finding the key in the sent email table
	$request = $db->query('', '
		SELECT
			email_to
		FROM {db_prefix}postby_emails
		WHERE message_key = {string:key}
			AND message_type = {string:type}
			AND message_id = {string:message}
		LIMIT 1',
		[
			'key' => $email_message->message_key,
			'type' => $email_message->message_type,
			'message' => $email_message->message_id,
		]
	);
	[$email_to] = $request->fetch_row();
	$request->free_result();

	return $email_to;
}

/**
 * For a given type, t m or p, query the appropriate table for a given message id
 *
 * - If found, returns the message subject
 *
 * @param int $message_id
 * @param string $message_type
 * @param string $email
 *
 * @return bool|string
 * @package Maillist
 *
 */
function query_load_subject($message_id, $message_type, $email)
{
	$db = database();

	$subject = '';

	// Load up the core topic details,
	if ($message_type === 't')
	{
		$request = $db->query('', '
			SELECT
				t.id_topic, m.subject
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_topic = {int:id_topic}',
			[
				'id_topic' => $message_id
			]
		);
	}
	elseif ($message_type === 'm')
	{
		$request = $db->query('', '
			SELECT
				m.id_topic, m.subject
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			WHERE m.id_msg = {int:message_id}',
			[
				'message_id' => $message_id
			]
		);
	}
	elseif ($message_type === 'p')
	{
		// With PM's ... first get the member id based on the email
		$request = $db->query('', '
			SELECT
				id_member
			FROM {db_prefix}members
			WHERE email_address = {string:email}
				AND is_activated = {int:act}
			LIMIT 1',
			[
				'email' => $email,
				'act' => 1,
			]
		);

		// Found them, now we find the PM to them with this ID
		if ($request->num_rows() !== 0)
		{
			[$id_member] = $request->fetch_row();
			$request->free_result();

			// Now find this PM ID and make sure it was sent to this member
			$request = $db->query('', '
				SELECT
					p.subject
				FROM {db_prefix}pm_recipients AS pmr, {db_prefix}personal_messages AS p
				WHERE pmr.id_pm = {int:id_pm}
					AND pmr.id_member = {int:id_member}
					AND p.id_pm = pmr.id_pm',
				[
					'id_member' => $id_member,
					'id_pm' => $message_id,
				]
			);
		}
	}
	else
	{
		return $subject;
	}

	// If we found the message, topic or PM, return the subject
	if ($request->num_rows() !== 0)
	{
		[$subject] = $request->fetch_row();
		$subject = pbe_clean_email_subject($subject);
	}

	$request->free_result();

	return $subject;
}

/**
 * Loads the important information for a given topic or pm ID
 *
 * - Returns array with the topic or PM details
 *
 * @param string $message_type
 * @param int $message_id
 * @param array $pbe
 *
 * @return array|bool
 * @package Maillist
 *
 */
function query_load_message($message_type, $message_id, $pbe)
{
	$db = database();

	// Load up the topic details
	if ($message_type === 't')
	{
		$request = $db->query('', '
			SELECT
				t.id_topic, t.id_board, t.locked, t.id_member_started, t.id_last_msg,
				m.subject,
				b.count_posts, b.id_profile, b.member_groups, b.id_theme, b.override_theme
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE {raw:query_see_board}
				AND t.id_topic = {int:message_id}',
			[
				'message_id' => $message_id,
				'query_see_board' => $pbe['user_info']['query_see_board'],
			]
		);
	}
	elseif ($message_type === 'm')
	{
		$request = $db->query('', '
			SELECT
				m.id_topic, m.id_board, m.subject,
				t.locked, t.id_member_started, t.approved, t.id_last_msg,
				b.count_posts, b.id_profile, b.member_groups, b.id_theme, b.override_theme
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			WHERE  {raw:query_see_board}
				AND m.id_msg = {int:message_id}',
			[
				'message_id' => $message_id,
				'query_see_board' => $pbe['user_info']['query_see_board'],
			]
		);
	}
	elseif ($message_type === 'p')
	{
		// Load up the personal message...
		$request = $db->query('', '
			SELECT
				p.id_pm, p.subject, p.id_member_from, p.id_pm_head
			FROM {db_prefix}pm_recipients AS pm, {db_prefix}personal_messages AS p, {db_prefix}members AS mem
			WHERE pm.id_pm = {int:mess_id}
				AND pm.id_member = {int:id_mem}
				AND p.id_pm = pm.id_pm
				AND mem.id_member = p.id_member_from',
			[
				'id_mem' => $pbe['profile']['id_member'],
				'mess_id' => $message_id
			]
		);
	}

	$topic_info = [];
	if (isset($request))
	{
		// Found the information, load the topic_info array with the data for this topic and board
		if ($request->num_rows() !== 0)
		{
			$topic_info = $request->fetch_assoc();
		}

		$request->free_result();
	}

	// Return the results or false
	return empty($topic_info) ? false : $topic_info;
}

/**
 * Loads the board_id for where a given message resides
 *
 * @param int $message_id
 *
 * @return int
 * @package Maillist
 *
 */
function query_load_board($message_id)
{
	$db = database();

	$request = $db->query('', '
		SELECT
			id_board
		FROM {db_prefix}messages
		WHERE id_msg = {int:message_id}',
		[
			'message_id' => $message_id,
		]
	);
	[$board_id] = $request->fetch_row();
	$request->free_result();

	return empty($board_id) ? 0 : $board_id;
}

/**
 * Loads the basic board information for a given board id
 *
 * @param int $board_id
 * @param array $pbe
 * @return array
 * @package Maillist
 */
function query_load_board_details($board_id, $pbe)
{
	$db = database();

	// To post a NEW Topic, we need certain board details
	$request = $db->query('', '
		SELECT
			b.count_posts, b.id_profile, b.member_groups, b.id_theme, b.id_board
		FROM {db_prefix}boards AS b
		WHERE {raw:query_see_board} AND id_board = {int:id_board}',
		[
			'id_board' => $board_id,
			'query_see_board' => $pbe['user_info']['query_see_board'],
		]
	);
	$board_info = $request->fetch_assoc();
	$request->free_result();

	return $board_info;
}

/**
 * Loads the theme settings for the theme this user is using
 *
 * - Mainly used to determine a users notify setting
 *
 * @param int $id_member
 * @param int $id_theme
 * @param array $board_info
 *
 * @return array
 * @package Maillist
 *
 */
function query_get_theme($id_member, $id_theme, $board_info)
{
	global $modSettings;

	$db = database();

	$id_theme = (int) $id_theme;

	// Verify the id_theme...
	// Allow the board-specific theme if they are overriding.
	if (!empty($board_info['id_theme']) && $board_info['override_theme'])
	{
		$id_theme = (int) $board_info['id_theme'];
	}
	elseif (!empty($modSettings['knownThemes']))
	{
		$themes = array_map('intval', explode(',', $modSettings['knownThemes']));

		$id_theme = in_array($id_theme, $themes, true) ? $id_theme : (int) $modSettings['theme_guests'];
	}

	// With the theme and member, load the auto_notify variables
	$theme_settings = [];
	$db->fetchQuery('
		SELECT
			variable, value
		FROM {db_prefix}themes
		WHERE id_member = {int:id_member}
			AND id_theme = {int:id_theme}',
		[
			'id_theme' => $id_theme,
			'id_member' => $id_member,
		]
	)->fetch_callback(
		static function ($row) use (&$theme_settings) {
			// Put everything about this member/theme into a theme setting array
			$theme_settings[$row['variable']] = $row['value'];
		}
	);

	return $theme_settings;
}

/**
 * Turn notifications on or off if the user has set auto notify 'when I reply'
 *
 * @param int $id_member
 * @param int $id_board
 * @param int $id_topic
 * @param bool $auto_notify
 * @param array $permissions
 * @package Maillist
 */
function query_notifications($id_member, $id_board, $id_topic, $auto_notify, $permissions)
{
	$db = database();

	// First, see if they have a board notification on for this board,
	// so we don't set both board and individual topic notifications
	$board_notify = false;
	$request = $db->query('', '
		SELECT
			id_member
		FROM {db_prefix}log_notify
		WHERE id_board = {int:board_list}
			AND id_member = {int:current_member}',
		[
			'current_member' => $id_member,
			'board_list' => $id_board,
		]
	);
	if ($request->fetch_row())
	{
		$board_notify = true;
	}

	$request->free_result();

	// If they have topic notification on and not board notification, then
	// add this post to the notification log
	if (!empty($auto_notify) && (in_array('mark_any_notify', $permissions)) && !$board_notify)
	{
		$db->insert('ignore',
			'{db_prefix}log_notify',
			['id_member' => 'int', 'id_topic' => 'int', 'id_board' => 'int'],
			[$id_member, $id_topic, 0],
			['id_member', 'id_topic', 'id_board']
		);
	}
	else
	{
		// Make sure they don't get notified
		$db->query('', '
			DELETE FROM {db_prefix}log_notify
			WHERE id_member = {int:current_member}
				AND id_topic = {int:current_topic}',
			[
				'current_member' => $id_member,
				'current_topic' => $id_topic,
			]
		);
	}
}

/**
 * Called when a pm reply has been made
 *
 * - Marks the PM replied to as read
 * - Marks the PM replied to as replied to
 * - Updates the number of unread to reflect this
 *
 * @param EmailParse $email_message
 * @param array $pbe
 * @package Maillist
 */
function query_mark_pms($email_message, $pbe)
{
	$db = database();

	$request = $db->query('', '
		UPDATE {db_prefix}pm_recipients
		SET 
			is_read = is_read | 1
		WHERE id_member = {int:id_member}
			AND NOT ((is_read & 1) >= 1)
			AND id_pm = {int:personal_messages}',
		[
			'personal_messages' => $email_message->message_id,
			'id_member' => $pbe['profile']['id_member'],
		]
	);

	// If something was marked as read, get the number of unread messages remaining.
	if ($request->affected_rows() > 0)
	{
		$total_unread = 0;
		$db->fetchQuery('
			SELECT
				labels, COUNT(*) AS num
			FROM {db_prefix}pm_recipients
			WHERE id_member = {int:id_member}
				AND NOT ((is_read & 1) >= 1)
				AND deleted = {int:is_not_deleted}
			GROUP BY labels',
			[
				'id_member' => $pbe['profile']['id_member'],
				'is_not_deleted' => 0,
			]
		)->fetch_callback(
			static function ($row) use (&$total_unread) {
				$total_unread += $row['num'];
			}
		);

		// Update things for when they do come to the site
		require_once(SUBSDIR . '/Members.subs.php');
		updateMemberData($pbe['profile']['id_member'], ['unread_messages' => $total_unread]);
	}

	// Now mark the message as "replied to" since they just did
	$db->query('', '
		UPDATE {db_prefix}pm_recipients
		SET 
			is_read = is_read | 2
		WHERE id_pm = {int:replied_to}
			AND id_member = {int:current_member}',
		[
			'current_member' => $pbe['profile']['id_member'],
			'replied_to' => $email_message->message_id,
		]
	);
}

/**
 * Claims (consumes) the key of an email before it is posted, so a duplicate delivery
 * of the same email cannot create a second post
 *
 * - PM keys are reusable, so nothing is claimed for them
 * - The loser of a race gets false, the winner gets the removed row so it can be restored on failure
 *
 * @param EmailParse $email_message
 *
 * @return bool|array true if nothing needs claiming, the claimed row, or false if already claimed
 * @package Maillist
 */
function query_key_claim($email_message)
{
	if ($email_message->message_type === 'p')
	{
		return true;
	}

	$db = database();

	$request = $db->query('', '
		SELECT
			time_sent, email_to
		FROM {db_prefix}postby_emails
		WHERE message_key = {string:key}
			AND message_type = {string:type}
			AND message_id = {string:message_id}
		LIMIT 1',
		[
			'key' => $email_message->message_key,
			'type' => $email_message->message_type,
			'message_id' => $email_message->message_id,
		]
	);
	$row = $request->fetch_assoc();
	$request->free_result();

	if (empty($row))
	{
		return false;
	}

	// Only one process can delete the row
	$result = $db->query('', '
		DELETE FROM {db_prefix}postby_emails
		WHERE message_key = {string:key}
			AND message_type = {string:type}
			AND message_id = {string:message_id}',
		[
			'key' => $email_message->message_key,
			'type' => $email_message->message_type,
			'message_id' => $email_message->message_id,
		]
	);
	if ($result->affected_rows() < 1)
	{
		return false;
	}

	return [
		'message_key' => $email_message->message_key,
		'message_type' => $email_message->message_type,
		'message_id' => $email_message->message_id,
		'time_sent' => (int) $row['time_sent'],
		'email_to' => $row['email_to'],
	];
}

/**
 * Puts back a key claimed by query_key_claim when the post did not happen
 *
 * @param array $claimed the row returned by query_key_claim
 * @package Maillist
 */
function query_key_restore($claimed)
{
	if (!is_array($claimed))
	{
		return;
	}

	require_once(SUBSDIR . '/Maillist.subs.php');
	log_email([$claimed['message_key'], $claimed['message_type'], $claimed['message_id'], $claimed['time_sent'], $claimed['email_to']]);
}

/**
 * Once a key has been used, it is removed and cannot be used again
 *
 * - Also removes any old keys to minimize security issues
 *
 * @param EmailParse $email_message
 * @package Maillist
 */
function query_key_maintenance($email_message)
{
	global $modSettings;

	$db = database();

	// Old keys simply expire
	$days = (empty($modSettings['maillist_key_active'])) ? 21 : $modSettings['maillist_key_active'];
	$delete_old = time() - ($days * 24 * 60 * 60);

	// Consume the database key that was just used ... one reply per key,
	// but we let PM's slide, they often seem to be re re re replied to
	if ($email_message->message_type !== 'p')
	{
		$db->query('', '
			DELETE FROM {db_prefix}postby_emails
			WHERE message_key = {string:key}
				AND message_type = {string:type}
				AND message_id = {string:message_id}',
			[
				'key' => $email_message->message_key,
				'type' => $email_message->message_type,
				'message_id' => $email_message->message_id,
			]
		);
	}

	// Since we are here, let's delete any items older than delete_old days
	// if they have not responded in that time tuff
	$db->query('', '
		DELETE FROM {db_prefix}postby_emails
		WHERE time_sent < {int:delete_old}',
		[
			'delete_old' => $delete_old
		]
	);
}

/**
 * After an email post has been made, this updates the user information just like
 * they are on the site to perform the given action.
 *
 * - Updates time online
 * - Updates last active
 * - Updates the who's online list with the member and action
 *
 * @param array $pbe
 * @param EmailParse $email_message
 * @param array $topic_info
 * @package Maillist
 */
function query_update_member_stats($pbe, $email_message, $topic_info = [])
{
	$db = database();

	$last_login = time();
	$do_delete = false;
	$total_time_logged_in = empty($pbe['profile']['total_time_logged_in']) ? 0 : $pbe['profile']['total_time_logged_in'];

	// If they were active in the last 15 min, we don't want to run up their time
	if (!empty($pbe['profile']['last_login']) && $pbe['profile']['last_login'] < (time() - (60 * 15)))
	{
		// Not recently active, so add some time to their login.
		$do_delete = true;
		$total_time_logged_in += 60 * 10;
	}

	// Update the members' total time logged-in data
	require_once(SUBSDIR . '/Members.subs.php');
	updateMemberData($pbe['profile']['id_member'], ['total_time_logged_in' => $total_time_logged_in, 'last_login' => $last_login]);

	// Show they are active in the who's online list and what they have done
	if ($email_message->message_type === 'm' || $email_message->message_type === 't')
	{
		$get_temp = [
			'action' => 'postbyemail',
			'topic' => $topic_info['id_topic'],
			'last_msg' => $topic_info['id_last_msg'],
			'board' => $topic_info['id_board']
		];
	}
	elseif ($email_message->message_type === 'x')
	{
		$get_temp = [
			'action' => 'topicbyemail',
			'topic' => $topic_info['id'],
			'board' => $topic_info['board'],
		];
	}
	else
	{
		$get_temp = [
			'action' => 'pm',
			'sa' => 'byemail'
		];
	}

	// Place the entry in to the online log so who's online can use it
	$serialized = serialize($get_temp);
	$session_id = 'ip' . $pbe['profile']['member_ip'];
	$member_ip = empty($pbe['profile']['member_ip']) ? 0 : $pbe['profile']['member_ip'];
	$db->insert($do_delete ? 'ignore' : 'replace',
		'{db_prefix}log_online',
		['session' => 'string', 'id_member' => 'int', 'id_spider' => 'int', 'log_time' => 'int', 'ip' => 'string', 'url' => 'string'],
		[$session_id, $pbe['profile']['id_member'], 0, $last_login, $member_ip, $serialized],
		['session']
	);
}

/**
 * Calls the necessary functions to extract and format the message for posting
 *
 * What it does:
 *
 * - Converts an email response (text or HTML) to a BBC equivalent via pbe_Email_to_bbc
 * - Formats the email response such that it looks structured and not chopped up (via pbe_fix_email_body)
 *
 * @param EmailParse $email_message
 * @param array $pbe
 *
 * @return string
 * @package Maillist
 */
function pbe_load_text($email_message, $pbe)
{
	$html = $email_message->html_found;

	$text = $html ? pbe_load_html($email_message, $html) : $email_message->getPlainBody();

	// Convert to BBC and format it, so it looks like a post
	$text = pbe_email_to_bbc($text, $html);

	$pbe_real_name = $pbe['profile']['real_name'] ?? '';
	$text = pbe_fix_email_body($text, $pbe_real_name, (empty($email_message->_converted_utf8) ? $email_message->headers['x-parameters']['content-type']['charset'] : 'UTF-8'));

	// Do we even have a message left to post?
	$text = Util::htmltrim($text);
	if (empty($text))
	{
		return '';
	}

	// PM's are handled by sendpm
	if ($email_message->message_type !== 'p')
	{
		// Prepare it for the database
		$text = Util::htmlspecialchars($text, ENT_QUOTES);
		require_once(SUBSDIR . '/Post.subs.php');
		preparsecode($text);
	}

	return $text;
}

/**
 * Checks and removes role=presentation tables.  If too many tables remain, returns the plain text
 * version of the email as converting too many HTML tables to BBC simply will not look good
 *
 * @param EmailParse $email_message
 * @param bool $html
 * @return string
 */
function pbe_load_html($email_message, &$html)
{
	// un_htmlspecialchars areas outside code blocks
	$preparse = PreparseCode::instance('');
	$preparse->code_blocks = [];
	$text = $preparse->tokenizeCodeBlocks($email_message->body, true);
	$text = un_htmlspecialchars($text);
	$text = $preparse->restoreCodeBlocks($text);
	$preparse->code_blocks = [];

	// If we are dealing with tables ....
	if (preg_match('~<table.*?>~i', $text))
	{
		// Try and strip out purely presentational ones, for example, how we send HTML emails
		$text = preg_replace_callback('~(<table[^>].*?role="presentation".*?>.*?</table>)~s',
			static function ($matches) {
				$result = preg_replace('~<table[^>].*?role="presentation".*?>~', '', $matches[0]);
				$result = str_replace('</table>', '', $result);
				return preg_replace('~<tr.*?>|</tr>|<td.*?>|</td>|<tbody.*?>|</tbody>~', '', $result);
			},
			$text);

		// Another check is in order, still to many tables?
		if (preg_match_all('~<table.*?>~i', $text) > 2)
		{
			$text = $email_message->getPlainBody();
			$html = false;
		}
	}

	return $text;
}

/**
 * Determines if a member may reply to a topic, and if the reply needs approval
 *
 * - The single place for the reply permission matrix (mirrors the Post controller)
 * - Own topic uses post_reply_own, any other topic uses post_reply_any
 * - With post moderation active, post_unapproved_replies_any (without post_reply_any)
 * allows the reply but it will need approval
 *
 * @param array $pbe array of all pbe user_info values
 * @param array $topic_info needs id_member_started
 * @param bool $postmod_active
 *
 * @return array ['allowed' => bool, 'approved' => bool]
 * @package Maillist
 */
function pbe_reply_permission($pbe, $topic_info, $postmod_active)
{
	if (!empty($pbe['user_info']['is_admin']))
	{
		return ['allowed' => true, 'approved' => true];
	}

	$permissions = $pbe['user_info']['permissions'] ?? [];
	$is_own = (int) ($topic_info['id_member_started'] ?? 0) === (int) $pbe['profile']['id_member'];

	// Replies that will need approval, only when allowed by post moderation and not otherwise entitled
	if ($postmod_active
		&& in_array('post_unapproved_replies_any', $permissions, true)
		&& !in_array('post_reply_any', $permissions, true))
	{
		return ['allowed' => true, 'approved' => false];
	}

	$needed = $is_own ? 'post_reply_own' : 'post_reply_any';

	return ['allowed' => in_array($needed, $permissions, true), 'approved' => true];
}

/**
 * Is this member banned from posting (or accessing) the forum
 *
 * - Checks active bans by member id and by email address (wildcards allowed)
 * - Admins are never considered banned
 *
 * @param array $pbe array of all pbe user_info values
 *
 * @return bool
 * @package Maillist
 */
function pbe_is_banned($pbe)
{
	if (!empty($pbe['user_info']['is_admin']))
	{
		return false;
	}

	$request = database()->query('', '
		SELECT
			bi.id_ban
		FROM {db_prefix}ban_items AS bi
			INNER JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group = bi.id_ban_group)
		WHERE (bg.cannot_post = {int:one} OR bg.cannot_access = {int:one})
			AND (bg.expire_time IS NULL OR bg.expire_time > {int:now})
			AND (bi.id_member = {int:id_member} OR (bi.email_address != {string:blank} AND {string:email} LIKE bi.email_address))
		LIMIT 1',
		[
			'one' => 1,
			'now' => time(),
			'blank' => '',
			'id_member' => (int) $pbe['profile']['id_member'],
			'email' => $pbe['profile']['email_address'] ?? '',
		]
	);
	$banned = $request->num_rows() > 0;
	$request->free_result();

	return $banned;
}

/**
 * Is this member posting faster than the forum's spamWaitTime allows
 *
 * - Admins and moderators are exempt, as they are with the regular posting flood control
 *
 * @param array $pbe array of all pbe user_info values
 *
 * @return bool
 * @package Maillist
 */
function pbe_is_flooding($pbe)
{
	global $modSettings;

	$wait = (int) ($modSettings['spamWaitTime'] ?? 0);
	if ($wait <= 0
		|| !empty($pbe['user_info']['is_admin'])
		|| in_array('moderate_board', $pbe['user_info']['permissions'] ?? [], true))
	{
		return false;
	}

	$request = database()->query('', '
		SELECT
			MAX(poster_time)
		FROM {db_prefix}messages
		WHERE id_member = {int:id_member}',
		[
			'id_member' => (int) $pbe['profile']['id_member'],
		]
	);
	[$last_post] = $request->fetch_row();
	$request->free_result();

	return !empty($last_post) && (time() - (int) $last_post) < $wait;
}

/**
 * Attempts to create a reply post on the forum
 *
 * What it does:
 *
 * - Checks if the user has permissions to post/reply/postby email
 * - Calls pbe_load_text to prepare text for the post
 * - returns true if successful or false for any number of failures
 *
 * @param array $pbe array of all pbe user_info values
 * @param EmailParse $email_message
 * @param array $topic_info
 *
 * @return bool
 * @package Maillist
 *
 */
function pbe_create_post($pbe, $email_message, $topic_info)
{
	global $modSettings, $txt;

	// Banned members, or members posting too quickly, are not welcome here either
	if (pbe_is_banned($pbe))
	{
		return pbe_emailError('error_banned', $email_message);
	}

	if (pbe_is_flooding($pbe))
	{
		return pbe_emailError('error_flood', $email_message);
	}

	// Validate they have permission to reply
	if (!$pbe['user_info']['is_admin'] && !in_array('postby_email', $pbe['user_info']['permissions'], true))
	{
		return pbe_emailError('error_permission', $email_message);
	}

	if ($topic_info['locked'] && !$pbe['user_info']['is_admin'] && !in_array('moderate_forum', $pbe['user_info']['permissions'], true))
	{
		return pbe_emailError('error_locked', $email_message);
	}

	$reply = pbe_reply_permission($pbe, $topic_info, !empty($modSettings['postmod_active']));
	if (!$reply['allowed'])
	{
		return pbe_emailError('error_cant_reply', $email_message);
	}

	$becomesApproved = $reply['approved'];

	// Convert to BBC and Format the message
	$text = pbe_load_text($email_message, $pbe);
	if (empty($text))
	{
		return pbe_emailError('error_no_message', $email_message);
	}

	// Seriously? Attachments?
	if (!empty($email_message->attachments) && !empty($modSettings['maillist_allow_attachments']) && !empty($modSettings['attachmentEnable']) && $modSettings['attachmentEnable'] == 1)
	{
		if (($modSettings['postmod_active'] && in_array('post_unapproved_attachments', $pbe['user_info']['permissions'])) || in_array('post_attachment', $pbe['user_info']['permissions']))
		{
			$attachIDs = pbe_email_attachments($pbe, $email_message);
		}
		else
		{
			$text .= "\n\n" . $txt['error_no_attach'] . "\n";
		}
	}

	// Set up the post-variables.
	$msgOptions = [
		'id' => 0,
		'subject' => str_starts_with($topic_info['subject'], trim($pbe['response_prefix'])) ? $topic_info['subject'] : $pbe['response_prefix'] . $topic_info['subject'],
		'smileys_enabled' => true,
		'body' => $text,
		'attachments' => empty($attachIDs) ? [] : $attachIDs,
		'approved' => $becomesApproved
	];

	$topicOptions = [
		'id' => $topic_info['id_topic'],
		'board' => $topic_info['id_board'],
		'mark_as_read' => true,
		'is_approved' => !$modSettings['postmod_active'] || empty($topic_info['id_topic']) || !empty($topic_info['approved'])
	];

	$posterOptions = [
		'id' => $pbe['profile']['id_member'],
		'name' => $pbe['profile']['real_name'],
		'email' => $pbe['profile']['email_address'],
		'update_post_count' => empty($topic_info['count_posts']),
		'ip' => $email_message->load_ip() ? $email_message->ip : $pbe['profile']['member_ip']
	];

	// Make the post.
	createPost($msgOptions, $topicOptions, $posterOptions);

	// Bind any attachments that may be included in this new message
	if (!empty($attachIDs) && !empty($msgOptions['id']))
	{
		bindMessageAttachments($msgOptions['id'], $attachIDs);
	}

	// We need the auto_notify setting, it may be theme-based so pass the theme in use
	$theme_settings = query_get_theme($pbe['profile']['id_member'], $pbe['profile']['id_theme'], $topic_info);
	$auto_notify = $theme_settings['auto_notify'] ?? 0;

	// Turn notifications on or off
	query_notifications($pbe['profile']['id_member'], $topic_info['id_board'], $topic_info['id_topic'], $auto_notify, $pbe['user_info']['permissions']);

	// Notify members who have notification turned on for this,
	// but only if it's going to be approved
	if ($becomesApproved)
	{
		require_once(SUBSDIR . '/Notification.subs.php');
		sendNotifications($topic_info['id_topic'], 'reply', [], [], $pbe);
	}

	return true;
}

/**
 * Attempts to create a PM (reply) on the forum
 *
 * What it does
 * - Checks if the user has permissions
 * - Calls pbe_load_text to prepare text for the pm
 * - Calls query_mark_pms to mark things as read
 * - Returns true if successful or false for any number of failures
 *
 * @param array $pbe array of pbe 'user_info' values
 * @param EmailParse $email_message
 * @param array $pm_info
 *
 * @return bool
 * @package Maillist
 *
 * @uses sendpm to do the actual "sending"
 */
function pbe_create_pm($pbe, $email_message, $pm_info)
{
	global $modSettings, $txt;

	// Banned members are not welcome here either
	if (pbe_is_banned($pbe))
	{
		return pbe_emailError('error_banned', $email_message);
	}

	// Can they send?
	if (!$pbe['user_info']['is_admin'] && !in_array('pm_send', $pbe['user_info']['permissions'], true))
	{
		return pbe_emailError('error_pm_not_allowed', $email_message);
	}

	// And are they allowed to use post by email at all
	if (!$pbe['user_info']['is_admin'] && !in_array('postby_email', $pbe['user_info']['permissions'], true))
	{
		return pbe_emailError('error_permission', $email_message);
	}

	// Convert the PM to BBC and Format the message
	$text = pbe_load_text($email_message, $pbe);
	if (empty($text))
	{
		return pbe_emailError('error_no_message', $email_message);
	}

	// If they tried to attach a file, just say, sorry
	if (!empty($email_message->attachments) && !empty($modSettings['maillist_allow_attachments']) && !empty($modSettings['attachmentEnable']) && $modSettings['attachmentEnable'] == 1)
	{
		$text .= "\n\n" . $txt['error_no_pm_attach'] . "\n";
	}

	// For sending the message...
	$from = [
		'id' => $pbe['profile']['id_member'],
		'name' => $pbe['profile']['real_name'],
		'username' => $pbe['profile']['member_name']
	];

	$pm_info['subject'] = str_starts_with($pm_info['subject'], trim($pbe['response_prefix'])) ? $pm_info['subject'] : $pbe['response_prefix'] . $pm_info['subject'];

	// send/save the actual PM.
	require_once(SUBSDIR . '/PersonalMessage.subs.php');
	$pm_result = sendpm(['to' => [$pm_info['id_member_from']], 'bcc' => []], $pm_info['subject'], $text, true, $from, $pm_info['id_pm_head']);

	// Assuming all went well, mark this as read, replied to and update the unread counter
	if (!empty($pm_result))
	{
		query_mark_pms($email_message, $pbe);
	}

	return !empty($pm_result);
}

/**
 * Create a new topic by email
 *
 * What it does:
 *
 * - Called by pbe_topic to create a new topic or by pbe_main to create a new topic via a subject change.
 * - checks posting permissions, but requires all email validation checks are complete.
 * - Calls pbe_load_text to prepare text for the post.
 * - Calls sendNotifications to announce the new post.
 * - Calls query_update_member_stats to show they did something.
 * - Requires the pbe, email_message, and board_info arrays to be populated.
 *
 * @param array $pbe array of pbe 'user_info' values
 * @param EmailParse $email_message
 * @param array $board_info
 *
 * @return bool
 * @package Maillist
 *
 * @uses createPost to do the actual "posting"
 */
function pbe_create_topic($pbe, $email_message, $board_info)
{
	global $txt, $modSettings, $language;

	// It does not work like that
	if (empty($pbe) || empty($email_message))
	{
		return false;
	}

	// Banned members, or members posting too quickly, are not welcome here either
	if (pbe_is_banned($pbe))
	{
		return pbe_emailError('error_banned', $email_message);
	}

	if (pbe_is_flooding($pbe))
	{
		return pbe_emailError('error_flood', $email_message);
	}

	// We have the board info and their permissions - do they have a right to start a new topic?
	$becomesApproved = true;
	if (!$pbe['user_info']['is_admin'])
	{
		if (!in_array('postby_email', $pbe['user_info']['permissions'], true))
		{
			return pbe_emailError('error_permission', $email_message);
		}

		if ($modSettings['postmod_active'] && in_array('post_unapproved_topics', $pbe['user_info']['permissions']) && (!in_array('post_new', $pbe['user_info']['permissions'])))
		{
			$becomesApproved = false;
		}
		elseif (!in_array('post_new', $pbe['user_info']['permissions'], true))
		{
			return pbe_emailError('error_cant_start', $email_message);
		}
	}

	// Approving all new topics by email anyway, smart admin this one is ;)
	if (!empty($modSettings['maillist_newtopic_needsapproval']))
	{
		$becomesApproved = false;
	}

	// First on the agenda the subject
	$subject = pbe_clean_email_subject($email_message->subject);
	$subject = strtr(Util::htmlspecialchars($subject), ["\r" => '', "\n" => '', "\t" => '']);

	// Not too long, not too short
	if (Util::strlen($subject) > 100)
	{
		$subject = Util::substr($subject, 0, 100);
	}

	if ($subject === '')
	{
		return pbe_emailError('error_no_subject', $email_message);
	}

	// The message itself will need a bit of work
	$text = pbe_load_text($email_message, $pbe);
	if (empty($text))
	{
		return pbe_emailError('error_no_message', $email_message);
	}

	// Build the attachment array if needed
	if (!empty($email_message->attachments) && !empty($modSettings['maillist_allow_attachments']) && !empty($modSettings['attachmentEnable']) && $modSettings['attachmentEnable'] == 1)
	{
		if (($modSettings['postmod_active'] && in_array('post_unapproved_attachments', $pbe['user_info']['permissions'])) || in_array('post_attachment', $pbe['user_info']['permissions']))
		{
			$attachIDs = pbe_email_attachments($pbe, $email_message);
		}
		else
		{
			$text .= "\n\n" . $txt['error_no_attach'] . "\n";
		}
	}

	// If we get to this point ... then it's time to play, let's start a topic!
	require_once(SUBSDIR . '/Post.subs.php');

	// Set up the topic variables.
	$msgOptions = [
		'id' => 0,
		'subject' => $subject,
		'smileys_enabled' => true,
		'body' => $text,
		'attachments' => empty($attachIDs) ? [] : $attachIDs,
		'approved' => $becomesApproved
	];

	$topicOptions = [
		'id' => 0,
		'board' => $board_info['id_board'],
		'mark_as_read' => false
	];

	$posterOptions = [
		'id' => $pbe['profile']['id_member'],
		'name' => $pbe['profile']['real_name'],
		'email' => $pbe['profile']['email_address'],
		'update_post_count' => empty($board_info['count_posts']),
		'ip' => $email_message->ip ?? $pbe['profile']['member_ip']
	];

	if (!createPost($msgOptions, $topicOptions, $posterOptions))
	{
		return false;
	}

	// Bind any attachments that may be included to this new topic
	if (!empty($attachIDs) && !empty($msgOptions['id']))
	{
		bindMessageAttachments($msgOptions['id'], $attachIDs);
	}

	// The auto_notify setting
	$theme_settings = query_get_theme($pbe['profile']['id_member'], $pbe['profile']['id_theme'], $board_info);
	$auto_notify = $theme_settings['auto_notify'] ?? 0;

	// Notifications on or off
	query_notifications($pbe['profile']['id_member'], $board_info['id_board'], $topicOptions['id'], $auto_notify, $pbe['user_info']['permissions']);

	// Notify members who have notification turned on for this (if it's approved)
	if ($becomesApproved)
	{
		require_once(SUBSDIR . '/Notification.subs.php');
		$poster = new UserInfo([
			'id' => (int) $posterOptions['id'],
			'name' => $posterOptions['name'],
			'language' => $pbe['user_info']['language'] ?? $language,
			'is_guest' => false,
		]);
		$notify_data = [
			'body' => $msgOptions['body'],
			'subject' => $msgOptions['subject'],
			'name' => $poster->name,
			'poster' => $poster->id,
			'msg' => (int) $msgOptions['id'],
			'board' => (int) $topicOptions['board'],
			'topic' => (int) $topicOptions['id'],
			'signature' => $pbe['profile']['signature'] ?? '',
		];

		if (!queuePostNotification(PostNotificationQueue::TYPE_TOPIC, $notify_data['topic'], $notify_data['msg'], $poster, ['topic_data' => $notify_data]))
		{
			// The email pipe can run as a guest and exits without the web notification flush.
			$previous_user = User::$info;
			User::$info = $poster;
			try
			{
				sendBoardNotifications($notify_data);
				Notifications::instance()->send();
				if (!empty($modSettings['mail_queue']))
				{
					AddMailQueue(true);
				}
			}
			finally
			{
				User::$info = $previous_user;
			}
		}
	}

	// Update this users info so the log shows them as active
	query_update_member_stats($pbe, $email_message, [
		'id' => $topicOptions['id'],
		'id_topic' => $topicOptions['id'],
		'id_last_msg' => $msgOptions['id'],
		'board' => $topicOptions['board'],
		'id_board' => $topicOptions['board'],
	]);

	return true;
}
