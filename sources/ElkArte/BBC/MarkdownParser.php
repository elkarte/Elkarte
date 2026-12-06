<?php

/**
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

namespace BBC;

/**
 * Class MarkdownParser.  Converts Markdown syntax to BBC codes.
 *
 * @package BBC
 */
class MarkdownParser
{
	/**
	 * MarkdownParser constructor.
	 */
	public function __construct()
	{
		// Maybe needed
	}

	/**
	 * Calls the functions to parse the handful of allowable Markdown tags
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	public function parse($data): string
	{
		$data = $this->headingTags($data);
		$data = $this->boldTags($data);
		$data = $this->italicTags($data);
		$data = $this->strikeTags($data);
		$data = $this->ruleTags($data);

		return $this->quoteTags($data);
	}

	/**
	 * Convert GitHub-style callout/alert blocks to [quote box=TYPE] BBC tags.
	 *
	 * > [!NOTE]
	 * > content
	 * > lines
	 *
	 * This MUST be called on the full message before the BBC parse_loop runs.
	 * supports [!TIP], [!IMPORTANT], [!WARNING], and [!CAUTION] as well.
	 *
	 *
	 * @param string $data Message with <br /> as line separators
	 *
	 * @return string
	 */
	public function calloutTags(string $data): string
	{
		if (!str_contains($data, '[!'))
		{
			return $data;
		}

		// Work with real newlines for line-based matching
		$data = (string) str_replace('<br />', "\n", $data);

		/** @var string|null $replaced */
		$replaced = preg_replace_callback(
			'~(^|\n)(?:&gt;|>) *\[!(note|tip|important|warning|caution)][^\n]*\n((?:(?:&gt;|>)[^\n]*\n?)*)~iu',
			static function ($m) {
				$type = strtolower($m[2]);
				// Strip the leading "> " from each content line
				$body = (string) preg_replace('~^(?:&gt;|>) ?~m', '', trim($m[3]));

				return $m[1] . '[quote box=' . $type . ']' . $body . '[/quote]';
			},
			$data
		);
		$data = $replaced ?? $data;

		return str_replace("\n", '<br />', $data);
	}

	/**
	 * Convert > Text to [quote]Text[/quote] tags
	 * Callout blocks > [!TYPE] ... are handled by calloutTags() via BBCParser
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function quoteTags($data): string
	{
		if (str_contains($data, '>'))
		{
			// Much simpler to deal with newlines than breaks
			$data = str_replace('<br />', "\n", $data);

			$data = preg_replace('~(?:\n)(&gt;|>)(.*)~u', '&#8203;[quote]$2[/quote]', $data);
			$data = preg_replace('~' . preg_quote('[/quote]&#8203;[quote]', '~') . '~', "\n", $data);

			return str_replace(["\n", '&#8203;'], ['<br />', ''], $data);
		}

		return $data;
	}

	/**
	 * Convert **Text** or __Text__ tags to [b]Text[/b] tag.
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function boldTags($data): string
	{
		if (str_contains($data, '**'))
		{
			$data = $this->doubleTagConvert('*', 'b', $data);
		}

		if (str_contains($data, '__'))
		{
			return $this->doubleTagConvert('_', 'b', $data);
		}

		return $data;
	}

	/**
	 * Convert *Text* or _Text_ to [i]Text[/i] tag.
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function italicTags($data): string
	{
		if (str_contains($data, '*'))
		{
			$data = $this->tagConvert('*', 'i', $data);
		}

		if (str_contains($data, '_'))
		{
			return $this->tagConvert('_', 'i', $data);
		}

		return $data;
	}

	/**
	 * Convert ~~Text~~ to [s]Text[/s] tag.
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function strikeTags($data): string
	{
		if (str_contains($data, '~~'))
		{
			return $this->doubleTagConvert('~', 's', $data);
		}

		return $data;
	}

	/**
	 * Convert --- ___ *** to [hr] tag
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function ruleTags($data): string
	{
		if (str_contains($data, '---'))
		{
			return preg_replace('~(^|\n|<br \/>)---+?(^|\n|<br \/>)~', '$1[hr]', $data);
		}

		if (str_contains($data, '___'))
		{
			return preg_replace('~(^|\n|<br \/>)___+?(^|\n|<br \/>)~', '$1[hr]', $data);
		}

		if (str_contains($data, '***'))
		{
			return preg_replace('~(^|\n|<br \/>)\*\*\*+?(^|\n|<br \/>)~', '$1[hr]', $data);
		}

		return $data;
	}

	/**
	 * Convert ATX headings to [size=x]Text[/size].
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	protected function headingTags($data): string
	{
		if (!str_contains($data, '#'))
		{
			return $data;
		}

		return preg_replace_callback('~(^|<br \/>|\n)(#{1,})(?:[ \t]+(.*?))?(?=<br \/>|\n|$)~u', function ($match) {
			$headingText = trim($match[3] ?? '');

			if ($headingText === '')
			{
				return $match[0];
			}

			$level = strlen($match[2]);
			$size = max(1, 8 - $level);
			$headingText = $this->boldTags($headingText);
			$headingText = $this->italicTags($headingText);
			$headingText = $this->strikeTags($headingText);

			return $match[1] . '[size=' . $size . ']' . $headingText . '[/size]';
		}, $data);
	}

	/**
	 * Given a Markdown tag, such as *, will search for exactly 2 '*'s, followed by text followed
	 * by exactly 2 '*'s *text* will not match **text** will match ***text*** will not match
	 *
	 * @param string $md Markdown tag to search for, like *
	 * @param string $bbc bbc tag to replace with
	 * @param string $data the string to search / replace
	 *
	 * @return string
	 */
	private function doubleTagConvert($md, $bbc, $data): string
	{
		$md = preg_quote($md, '~');

		// A delimiter must not be adjacent to a word character or to itself.  This allows
		// punctuation (such as a trailing comma) while preventing intraword matches and
		// triple markers like ***text***.
		$boundary = '[^\p{L}\p{N}_' . $md . ']';

		// (^|$boundary) Group 1 matches the start of the line or a valid boundary character
		// ([*]) Group 2 matches a single * character
		// \2 Find results of Group 2 again
		// (?!\2) NegativeLookahead do not find Group 2 results again e.g. *** is not valid
		// (.+?) Group 3 any character, one or more times (ungreedy)
		// \2\2 Find Group 2 results twice
		// (?!\2) NegativeLookahead do not find Group 2 results, e.g. no ***
		// (?=$|$boundary) zero-width valid trailing boundary, so punctuation is preserved
		$regex = '~(^|' . $boundary . ')([' . $md . '])\2(?!\2)(.+?)\2\2(?!\2)(?=$|' . $boundary . ')~smu';

		return preg_replace($regex, '$1[' . $bbc . ']$3[/' . $bbc . ']', $data);
	}

	/**
	 * Same as doubleTagConvert but only allows for a single markdown character
	 *
	 * @param string $md Markdown tag to search for, like *
	 * @param string $bbc bbc tag to replace with
	 * @param string $data the string to search / replace
	 *
	 * @return string
	 */
	private function tagConvert($md, $bbc, $data): string
	{
		$md = preg_quote($md, '~');
		$boundary = '[^\p{L}\p{N}_' . $md . ']';
		$regex = '~(^|' . $boundary . ')([' . $md . '])(?!\2)(.+?)\2(?!\2)(?=$|' . $boundary . ')~smu';

		return preg_replace($regex, '$1[' . $bbc . ']$3[/' . $bbc . ']', $data);
	}

	/**
	 * Convert `Text` to [icode]Text[/icode] and ```Text``` to [code]Text[/code]
	 *
	 * Should be called at beginning of bbc processing to prevent conversion of BBC tags inside `'s
	 *
	 * @param string $data
	 *
	 * @return string
	 */
	public function inlineCodeTags($data): string
	{
		// code block
		if (str_contains($data, '```'))
		{
			$data = preg_replace_callback('~(?:^|(?<=<br />))```[a-z]*[^\S\r\n]*(?:<br />)([\s\S]+?)<br />```~u',
				static fn($match) => '[code]' . strtr($match[1], ['[' => '&#91;', ']' => '&#93;']) . '[/code]', $data);
		}

		// icode line
		if (str_contains($data, '`'))
		{
			return preg_replace_callback('~(?<![`\w])`([^`<]+)`(?![`\w])~u', static function ($match) {
				if (str_contains($match[1], '<br />'))
				{
					return $match[0];
				}

				return '[icode]' . strtr($match[1], ['[' => '&#91;', ']' => '&#93;']) . '[/icode]';
			}, $data);
		}

		return $data;
	}
}
