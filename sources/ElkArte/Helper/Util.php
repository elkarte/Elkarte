<?php

/**
 * Utility functions, such as to handle multibyte strings
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\Helper;

/**
 * Utility functions, such as to handle multibyte strings
 */
class Util
{
	/** @var string Regular expression matching HTML character entities for utility operations. */
	protected static $_entity_check_reg = '~(&#(\d{1,7}|x[0-9a-fA-F]{1,6});)~';

	/** @var string Regular expression matching named and numeric HTML character entities. */
	protected static $_entity_list = '&(?:#\d{1,7}|quot|amp|lt|gt|nbsp);';

	/** @var array<string, string|array{class-string, string}> Mapping of strftime() directives to date() format characters or callback functions. */
	private const DIRECTIVES = [
		// Day
		'%a' => 'D', '%A' => 'l', '%d' => 'd', '%e' => 'j', '%j' => 'z',
		'%u' => 'N', '%w' => 'w',
		// Week — the three are different; %V is the only date() letter
		'%U' => [self::class, 'weekU'],
		'%V' => 'W',
		'%W' => [self::class, 'weekW'],
		// Month
		'%b' => 'M', '%B' => 'F', '%h' => 'M', '%m' => 'm',
		// Year
		'%C' => [self::class, 'century'],
		'%g' => [self::class, 'weekYear2'],
		'%G' => 'o',
		'%y' => 'y', '%Y' => 'Y',
		// Time
		'%H' => 'H', '%k' => 'G', '%I' => 'h', '%l' => 'g', '%M' => 'i',
		'%p' => 'A', '%P' => 'a', '%r' => 'h:i:s A', '%R' => 'H:i',
		'%S' => 's', '%T' => 'H:i:s', '%X' => 'h:i:s',
		'%z' => 'O', '%Z' => 'T',
		// Time and date stamps
		'%c' => 'c', '%D' => 'm/d/y', '%F' => 'Y-m-d', '%s' => 'U',
		// %x intentionally omitted — see below
		// Misc
		'%n' => "\n", '%t' => "\t", '%%' => '%',
	];

	/**
	 * Converts invalid / disallowed / out of range entities to nulls
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function entity_fix($string): string
	{
		$num = $string[0] === 'x' ? hexdec(substr($string, 1)) : (int) $string;

		// We don't allow control characters, characters out of range, byte markers, etc.
		if ($num < 0x20 || $num > 0x10FFFF || ($num >= 0xD800 && $num <= 0xDFFF) || $num === 0x202D || $num === 0x202E)
		{
			return '';
		}

		return '&#' . $num . ';';
	}

	/**
	 * Sanitizes numeric character entities if entity checking is enabled.
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function entity_check($string): string
	{
		if (empty($string))
		{
			return (string) $string;
		}

		return preg_replace_callback(self::$_entity_check_reg, [self::class, 'entity_fix_callback'], $string) ?? (string) $string;
	}

	/**
	 * Callback for numeric entity validation.
	 *
	 * @param array $matches
	 *
	 * @return string
	 */
	public static function entity_fix_callback(array $matches): string
	{
		return isset($matches[2]) ? self::entity_fix($matches[2]) : '';
	}

	/**
	 * Performs a htmlspecialchars on a string, using UTF-8 character set
	 * Optionally performs an entity_fix to null any invalid character entities from the string
	 *
	 * @param string $string
	 * @param int $quote_style integer or constant representation of one
	 * @param string $charset only UTF-8 allowed
	 * @param bool $double true will allow double encoding, false will not encode existing HTML entities,
	 *
	 * @return string|null
	 */
	public static function htmlspecialchars($string, $quote_style = ENT_COMPAT, $charset = 'UTF-8', $double = true): ?string
	{
		if (empty($string))
		{
			return $string;
		}

		return htmlspecialchars($string, $quote_style, $charset, $double);
	}

	/**
	 * Escapes a (possibly HTML-entity-encoded) URL for use inside a CSS url("...") string
	 * emitted in an inline style block. Decodes entities first, then hex-escapes bytes outside
	 * a conservative URL character allow-list.
	 *
	 * @param string $url
	 * @return string
	 */
	public static function escapeCssUrl(string $url): string
	{
		$raw = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return preg_replace_callback(
			'~[^A-Za-z0-9\-_.\~:/?#\[\]@!$&*+,;=%]~',
			static fn(array $m): string => sprintf('\\%06X ', ord($m[0])),
			$raw
		) ?? '';
	}

	/**
	 * Adds HTML entities to the array/variable.  Uses two underscores to guard against overloading.
	 *
	 * What it does:
	 *
	 * - Adds entities (&quot;, &lt;, &gt;) to the array or string var.
	 * - Importantly, does not affect keys, only values.
	 * - Calls itself recursively if necessary.
	 * - Does not go deeper than 25 to prevent loop exhaustion
	 *
	 * @param array|string $var The string or array of strings to add entities
	 * @param int $level = 0 The current level we're at within the array (if called recursively)
	 *
	 * @return array|string The string or array of strings with entities added
	 */
	public static function htmlspecialchars__recursive($var, $level = 0)
	{
		if (!is_array($var))
		{
			return Util::htmlspecialchars($var, ENT_QUOTES);
		}

		// Apply htmlspecialchars to every element.
		foreach ($var as $k => $v)
		{
			$var[$k] = $level > 25 ? null : Util::htmlspecialchars__recursive($v, $level + 1);
		}

		return $var;
	}

	/**
	 * Trims tabs, newlines, carriage returns, spaces, vertical tabs and null bytes
	 * and any number of space characters from the start and end of a string
	 *
	 * - Optionally performs an entity_fix to null any invalid character entities from the string
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function htmltrim($string): string
	{
		if ($string === '' || $string === null)
		{
			return '';
		}

		// Preg_replace for any kind of whitespace or invisible separator
		// and invisible control characters and unused code points
		$space_chars = '\p{Z}\p{C}';
		$string = self::entity_check($string);

		return preg_replace('~^(?:[' . $space_chars . ']|&nbsp;)+|(?:[' . $space_chars . ']|&nbsp;)+$~u', '', $string);
	}

	/**
	 * Trim a string including the HTML space, character 160.  Uses two underscores to guard against overloading.
	 *
	 * What it does:
	 *
	 * - Trims a string or an array using HTML characters as well.
	 * - Remove spaces (32), tabs (9), returns (13, 10, and 11), nulls (0), and hard spaces. (160)
	 * - Does not affect keys, only values.
	 * - May call itself recursively if needed.
	 * - Does not go deeper than 25 to prevent loop exhaustion
	 *
	 * @param array|string $var The string or array of strings to trim
	 * @param int $level = 0 How deep we're at within the array (if called recursively)
	 *
	 * @return array|string The trimmed string or array of trimmed strings
	 */
	public static function htmltrim__recursive($var, $level = 0)
	{
		// Remove spaces (32), tabs (9), returns (13, 10, and 11), nulls (0), and hard spaces. (160)
		if (!is_array($var))
		{
			return self::htmltrim($var);
		}

		// Go through all the elements and remove the whitespace.
		foreach ($var as $k => $v)
		{
			$var[$k] = $level > 25 ? null : self::htmltrim__recursive($v, $level + 1);
		}

		return $var;
	}

	/**
	 * Perform a strpos search on a multibyte string
	 *
	 * - Optionally performs an entity_fix to null any invalid character entities from the string before the search
	 *
	 * @param string $haystack what to search in
	 * @param string $needle what is being searched for
	 * @param int $offset where to start, assumed 0
	 * @param bool $right set to true to mimic strrpos functions
	 *
	 * @return bool|int
	 */
	public static function strpos($haystack, $needle, $offset = 0, $right = false)
	{
		$haystack_check = self::entity_check($haystack);
		$haystack_arr = preg_split('~(' . self::$_entity_list . '|.)~u', $haystack_check, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		$count = 0;

		// From the right side, like mb_strrpos instead
		if ($right)
		{
			$haystack_arr = array_reverse($haystack_arr);
			$count = count($haystack_arr) - 1;
		}

		// Single character search, let's go
		if (strlen($needle) === 1)
		{
			$result = array_search($needle, array_slice($haystack_arr, $offset), true);

			return is_int($result) ? ($right ? $count - ($result + $offset) : $result + $offset) : false;
		}

		$needle_check = self::entity_check($needle);
		$needle_arr = preg_split('~(' . self::$_entity_list . '|.)~u', $needle_check, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		$needle_arr = $right ? array_reverse($needle_arr) : $needle_arr;

		$needle_size = count($needle_arr);
		$result = array_search($needle_arr[0], array_slice($haystack_arr, $offset), true);
		while ((int) $result === $result)
		{
			$offset += $result;
			if (array_slice($haystack_arr, $offset, $needle_size) === $needle_arr)
			{
				return $right ? ($count - $offset - $needle_size + 1) : $offset;
			}

			$result = array_search($needle_arr[0], array_slice($haystack_arr, ++$offset), true);
		}

		return false;
	}

	/**
	 * Converts a multibyte string to lowercase
	 *
	 * - Prefers to use mb_ functions if available, otherwise will use charset substitution tables
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function strtolower($string): string
	{
		if (function_exists('mb_strtolower'))
		{
			return mb_strtolower($string, 'UTF-8');
		}

		require_once(SUBSDIR . '/Charset.subs.php');

		return utf8_strtolower($string);
	}

	/**
	 * Cuts off a multibyte string at a certain length
	 *
	 * - Optionally performs an entity_fix to null any invalid character entities from the string prior to the length check
	 * - Use this when the number of actual characters (&nbsp; = 6 not 1) must be <= length not the displayable,
	 * for example, db field compliance to avoid overflow
	 *
	 * @param string $string
	 * @param int $length
	 *
	 * @return string
	 */
	public static function truncate($string, $length): string
	{
		$string = self::entity_check($string);

		preg_match('~^(' . self::$_entity_list . '|.){' . self::strlen(substr($string, 0, $length)) . '}~u', $string, $matches);
		$string = $matches[0];
		while (strlen($string) > $length)
		{
			$string = preg_replace('~(?:' . self::$_entity_list . '|.)$~u', '', $string);
		}

		return $string;
	}

	/**
	 * Returns the length of multibyte string
	 *
	 * @param string $string
	 *
	 * @return int
	 */
	public static function strlen($string): int
	{
		if (empty($string))
		{
			return 0;
		}

		$string = self::entity_check($string);

		$check = preg_replace('~' . self::$_entity_list . '|.~u', '_', $string);

		return $check === null ? 0 : strlen($check);
	}

	/**
	 * Shorten a string of text
	 *
	 * What it does:
	 *
	 * - Shortens a text string to a given visual length
	 * - Considers certain HTML entities as 1 in length, &amp; &nbsp; etc.
	 * - Optionally adds ending ellipsis that honor length or are appended
	 * - Optionally attempts to break the string on a word boundary approximately at the allowed length
	 * - If using cutword and the resulting length is < len minus buffer then it is truncated to length plus an
	 * ellipsis.
	 * - Respects internationalization characters, HTML spacing, and entities as one character.
	 * - Returns the shortened string.
	 * - Does not account for HTML tags, i.e. <b>test</b> is 11 characters not 4
	 *
	 * @param string $string The string to shorten
	 * @param int $length The length to cut the string to
	 * @param bool $cutword try to cut at a word boundary
	 * @param string $ellipsis characters to add at the end of a cut string
	 * @param bool $exact set true to include ellipsis in the allowed length, false will append instead
	 * @param int $buffer maximum length underflow to allow when cutting on a word boundary
	 *
	 * @return string|null
	 */
	public static function shorten_text($string, $length = 384, $cutword = false, $ellipsis = '...', $exact = true, $buffer = 12): ?string
	{
		// Does len include the ellipsis or is the ellipsis appended?
		$ending = !empty($ellipsis) && $exact ? self::strlen($ellipsis) : 0;

		// If its to long, cut it down to size
		if (self::strlen($string) > $length)
		{
			// Try to cut on a word boundary
			if ($cutword)
			{
				$string = self::substr($string, 0, $length - $ending);
				$space_pos = self::strpos($string, ' ', 0, true);

				// Always one clown in the audience who likes long words or not using the spacebar
				if (!empty($space_pos) && ($length - $space_pos <= $buffer))
				{
					$string = self::substr($string, 0, $space_pos);
				}

				$string = rtrim($string) . $ellipsis;
			}
			else
			{
				$string = self::substr($string, 0, $length - $ending) . $ellipsis;
			}
		}

		return $string;
	}

	/**
	 * Perform a substr operation on multibyte strings
	 *
	 * - Optionally performs an entity_fix to null any invalid character entities from the string before the operation
	 *
	 * @param string $string
	 * @param string $start
	 * @param int|null $length
	 *
	 * @return string
	 */
	public static function substr($string, $start, $length = null): string
	{
		$string = self::entity_check($string);
		$ent_arr = preg_split('~(' . self::$_entity_list . '|.)~u', $string, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

		return $length === null ? implode('', array_slice($ent_arr, $start)) : implode('', array_slice($ent_arr, $start, $length));
	}

	/**
	 * Truncate a string up to a number of characters while preserving whole words and HTML tags
	 *
	 * This function is an adaption of the cake php function truncate in utility string.php (MIT)
	 *
	 * @param string $string text to truncate.
	 * @param int $length length of returned string
	 * @param string $ellipsis characters to add at the end of cut string, like ...
	 * @param bool $exact If to account for the $ellipsis length in returned string length
	 *
	 * @return string Trimmed string.
	 */
	public static function shorten_html($string, $length = 384, $ellipsis = '...', $exact = true): string
	{
		// If it's shorter than the maximum length, while accounting for HTML tags, simply return
		if (self::strlen(preg_replace('~<.*?>~', '', $string)) <= $length)
		{
			return $string;
		}

		// Start off empty
		$total_length = $exact ? self::strlen($ellipsis) : 0;
		$open_tags = [];
		$truncate = '';

		// Group all HTML open and closing tags, [1] full tag with <> [2] basic tag name [3] tag content
		preg_match_all('~(<\/?([\w+]+)[^>]*>)?([^<>]*)~', $string, $tags, PREG_SET_ORDER);

		// Walk down the stack of tags
		foreach ($tags as $tag)
		{
			// If this tag has content
			if (!preg_match('/img|br|input|hr|area|base|basefont|col|frame|isindex|link|meta|param/', $tag[2]))
			{
				// Opening tag add the closing tag to the top of the stack
				if (preg_match('~<[\w]+[^>]*>~', $tag[0]))
				{
					array_unshift($open_tags, $tag[2]);
				}
				// Closing tag
				elseif (preg_match('~<\/([\w]+)[^>]*>~', $tag[0], $close_tag))
				{
					// Remove its starting tag
					$pos = array_search($close_tag[1], $open_tags, true);
					if ($pos !== false)
					{
						array_splice($open_tags, $pos, 1);
					}
				}
			}

			// Add this (opening or closing) tag to $truncate
			$truncate .= $tag[1];

			// Calculate the length of the actual tag content, accounts for html entities as a single character
			$content_length = self::strlen($tag[3]);

			// Have we exceeded the allowed length limit, only add in what we are allowed
			if ($content_length + $total_length > $length)
			{
				// The number of characters which we can still return
				$remaining = $length - $total_length;
				$truncate .= self::substr($tag[3], 0, $remaining);
				break;
			}

			// Still room to go, so add the tag content and continue
			$truncate .= $tag[3];
			$total_length += $content_length;

			// Are we there yet?
			if ($total_length >= $length)
			{
				break;
			}
		}

		// Our truncated string up to the last space
		$space_pos = self::strpos($truncate, ' ', 0, true);
		$space_pos = empty($space_pos) ? $length : $space_pos;

		$truncate_check = self::substr($truncate, 0, $space_pos);

		// Make sure this would not cause a cut in the middle of a tag
		$lastOpenTag = (int) self::strpos($truncate_check, '<', 0, true);
		$lastCloseTag = (int) self::strpos($truncate_check, '>', 0, true);
		if ($lastOpenTag > $lastCloseTag)
		{
			// Find the last full open tag in our truncated string, It's what was being cut
			preg_match_all('~<[\w]+[^>]*>~', $truncate, $lastTagMatches);
			$last_tag = array_pop($lastTagMatches[0]);

			// Set the space to just after the last tag
			$space_pos = self::strpos($truncate, $last_tag, 0, true) + strlen($last_tag);
			$space_pos = empty($space_pos) ? $length : $space_pos;
		}

		// Look at what we are going to cut off the end of our truncated string
		$bits = self::substr($truncate, $space_pos);

		// Does it cut a tag off, if so we need to know so it can be added back at the cut point
		preg_match_all('~<\/([a-z]+)>~', $bits, $dropped_tags, PREG_SET_ORDER);
		if (!empty($dropped_tags))
		{
			if (!empty($open_tags))
			{
				foreach ($dropped_tags as $closing_tag)
				{
					if (!in_array($closing_tag[1], $open_tags))
					{
						array_unshift($open_tags, $closing_tag[1]);
					}
				}
			}
			else
			{
				foreach ($dropped_tags as $closing_tag)
				{
					$open_tags[] = $closing_tag[1];
				}
			}
		}

		// Cut it
		$truncate = self::substr($truncate, 0, $space_pos);

		// Dot dot dot
		$truncate .= $ellipsis;

		// Finally, close any HTML tags that were left open
		foreach ($open_tags as $tag)
		{
			$truncate .= '</' . $tag . '>';
		}

		return $truncate;
	}

	/**
	 * Converts the first character of each work in a multibyte string to uppercase
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function ucwords($string): string
	{
		$words = preg_split('~([\s\r\n\t]+)~', $string, -1, PREG_SPLIT_DELIM_CAPTURE);
		for ($i = 0, $n = count($words); $i < $n; $i += 2)
		{
			$words[$i] = self::ucfirst($words[$i]);
		}

		return implode('', $words);
	}

	/**
	 * Converts the first character of a multibyte string to uppercase
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function ucfirst($string): string
	{
		return self::strtoupper(self::substr($string, 0, 1)) . self::substr($string, 1);
	}

	/**
	 * Converts a multibyte string to uppercase
	 *
	 * Prefers to use mb_ functions if available, otherwise will use charset substitution tables
	 *
	 * @param string $string
	 *
	 * @return string
	 */
	public static function strtoupper($string): string
	{
		if (function_exists('mb_strtoupper'))
		{
			return mb_strtoupper($string, 'UTF-8');
		}

		require_once(SUBSDIR . '/Charset.subs.php');

		return utf8_strtoupper($string);
	}

	/**
	 * Wrappers for unserialize
	 *
	 * What it does:
	 *
	 * @param string $string The string to unserialize
	 * @param string[] $options Optional.  Additionally, it doesn't allow using the option:
	 *                          allowed_classes => true, that is reverted to false.
	 * @return mixed|false
	 */
	public static function unserialize($string, $options = [])
	{
		if (!is_string($string) || $string === '')
		{
			return '';
		}

		if ($string === 'b:0;')
		{
			return false;
		}

		try
		{
			$options['allowed_classes'] = false;
			$result = @unserialize($string, $options);
			if ($result !== false)
			{
				return $result;
			}
		}
		catch (\Throwable)
		{
			return '';
		}

		return '';
	}

	/**
	 * Determine if a string is serialized
	 *
	 * - Avoids the notice/warning it could raise
	 *
	 * @param string $string
	 * @return bool
	 */
	public static function is_serialized($string): bool
	{
		// Easy cases
		if (!is_string($string) || $string === '')
		{
			return false;
		}

		if ($string === 'b:0;')
		{
			return true;
		}

		try
		{
			return @unserialize($string, ['allowed_classes' => false]) !== false;
		}
		catch (\Throwable)
		{
			return false;
		}
	}

	/**
	 * Provide a PHP 8.1+ version of strftime
	 *
	 * @param string $format of the date/time to return
	 * @param int|null $timestamp to convert
	 * @return string|false
	 */
	public static function strftime(string $format, ?int $timestamp = null): string|false
	{
		if (PHP_VERSION_ID < 80100 && function_exists('strftime'))
		{
			return \strftime($format, $timestamp);
		}

		$timestamp ??= time();

		// Only the directives this format string actually uses, not all 30+
		$map = [];
		$offset = 0;
		while (($p = strpos($format, '%', $offset)) !== false)
		{
			$token = $format[$p + 1] ?? '';
			if ($token !== '' && !isset($map['%' . $token]) && isset(self::DIRECTIVES['%' . $token]))
			{
				$spec = self::DIRECTIVES['%' . $token];
				$map['%' . $token] = is_string($spec) ? date($spec, $timestamp) : $spec($timestamp);
			}
			$offset = $p + 2;
		}

		return strtr($format, $map);
	}

	/**
	 * %U Sunday-based, week 00 before first Sunday
	 *
	 * @param int $ts
	 * @return string
	 */
	private static function weekU(int $ts): string
	{
		$yday = (int) date('z', $ts);
		$wday = (int) date('w', $ts);
		$jan1 = $yday - $wday;

		return sprintf('%02d', intdiv($jan1 + 7, 7));
	}

	/**
	 * %W Monday-based, week 00 before first Monday
	 *
	 * @param int $ts
	 * @return string
	 */
	private static function weekW(int $ts): string
	{
		$yday = (int) date('z', $ts);
		$wday = ((int) date('w', $ts) + 6) % 7;
		$jan1 = $yday - $wday;

		return sprintf('%02d', intdiv($jan1 + 7, 7));
	}

	/**
	 * %C century number (the year divided by 100 and truncated to an integer, range 00 to 99)
	 *
	 * @param int $ts
	 * @return string
	 */
	private static function century(int $ts): string
	{
		return sprintf('%02d', intdiv((int) date('Y', $ts), 100));
	}

	/**
	 * %g 2-digit year corresponding to the ISO week number
	 *
	 * @param int $ts
	 * @return string
	 */
	private static function weekYear2(int $ts): string
	{
		return substr(date('o', $ts), -2);
	}

	/**
	 * Provide a PHP 8.1 version of gmstrftime
	 *
	 * @param string $format of the date/time to return
	 * @param int|null $timestamp to convert
	 * @return string|false
	 */
	public static function gmstrftime(string $format, ?int $timestamp = null)
	{
		if (function_exists('gmstrftime') && (PHP_VERSION_ID < 80100))
		{
			return \gmstrftime($format, $timestamp);
		}

		return self::strftime($format, $timestamp);
	}

	/**
	 * Checks if the string contains any 4-byte chars (emoji) and if so,
	 * converts them into &#x...; HTML entities.
	 *
	 * @param string $string
	 * @return string
	 */
	public static function clean_4byte_chars($string): string
	{
		global $modSettings;

		if (!empty($modSettings['using_utf8mb4']))
		{
			return $string;
		}

		$result = $string;

		//  If we are in the 4-byte range
		if (preg_match('~[\x{10000}-\x{10FFFF}]~u', $string))
		{
			$ord = array_map('ord', str_split($string));

			// Byte length
			$length = strlen($string);
			$result = '';

			// Look for a 4-byte marker
			for ($i = 0; $i < $length; $i++)
			{
				// The first byte of a 4-byte character encoding starts with the bytes 0xF0-0xF4 (240 <-> 244)
				// but look all the way to 247 for safe measure
				$ord1 = $ord[$i];
				if ($ord1 >= 240 && $ord1 <= 247)
				{
					// Replace it with the corresponding HTML entity
					$entity = self::getUnicodeOrdinal(chr($ord[$i]) . chr($ord[$i + 1]) . chr($ord[$i + 2]) . chr($ord[$i + 3]));

					if ($entity === false)
					{
						$result .= "\xEF\xBF\xBD";
					}
					else
					{
						$result .= '&#x' . dechex($entity) . ';';
					}

					$i += 3;
				}
				else
				{
					$result .= $string[$i];
				}
			}
		}

		return $result;
	}

	/**
	 * Converts a 4-byte char into the corresponding HTML entity code.
	 *
	 * This function is derived from:
	 * http://www.greywyvern.com/code/php/utf8_html
	 *
	 * @param string $character
	 * @return int|false
	 */
	public static function getUnicodeOrdinal($character)
	{
		if (ord($character[0]) <= 127)
		{
			return ord($character[0]);
		}

		if (ord($character[0]) >= 192 && ord($character[0]) <= 223)
		{
			return (ord($character[0]) - 192) * 64 + (ord($character[1]) - 128);
		}

		if (ord($character[0]) >= 224 && ord($character[0]) <= 239)
		{
			return (ord($character[0]) - 224) * 4096 + (ord($character[1]) - 128) * 64 + (ord($character[2]) - 128);
		}

		if (ord($character[0]) >= 240 && ord($character[0]) <= 247)
		{
			return (ord($character[0]) - 240) * 262144 + (ord($character[1]) - 128) * 4096 + (ord($character[2]) - 128) * 64 + (ord($character[3]) - 128);
		}

		if (ord($character[0]) >= 248 && ord($character[0]) <= 251)
		{
			return (ord($character[0]) - 248) * 16777216 + (ord($character[1]) - 128) * 262144 + (ord($character[2]) - 128) * 4096 + (ord($character[3]) - 128) * 64 + (ord($character[4]) - 128);
		}

		if (ord($character[0]) >= 252 && ord($character[0]) <= 253)
		{
			return (ord($character[0]) - 252) * 1073741824 + (ord($character[1]) - 128) * 16777216 + (ord($character[2]) - 128) * 262144 + (ord($character[3]) - 128) * 4096 + (ord($character[4]) - 128) * 64 + (ord($character[5]) - 128);
		}

		if (ord($character[0]) >= 254 && ord($character[0]) <= 255)
		{
			return false;
		}

		return 0;
	}
}
