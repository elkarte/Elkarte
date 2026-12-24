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

use ElkArte\Helper\HttpReq;

// @todo add attribute for TEST_PARAM_STRING and TEST_CONTENT so people can test the content
// @todo change ATTR_TEST to be able to test the entire message with the current offset

/**
 * Class Codes
 *
 * @package BBC
 */
class Codes
{
	/** the tag's name - must be lowercase */
	public const ATTR_TAG = 1;

	/** One of self::TYPE_* */
	public const ATTR_TYPE = 2;

	/** An optional array of parameters, for the form
	    [tag abc=123]content[/tag].  The array is an associative array
	    where the keys are the parameter names, and the values are an
	    array which *may* contain any of self::PARAM_ATTR_*  */
	public const ATTR_PARAM = 3;

	/** A regular expression to test immediately after the tag's
	    '=', ' ' or ']'.  Typically, should have a \] at the end.
	    Optional. */
	public const ATTR_TEST = 4;

	/** Only available for unparsed_content, closed, unparsed_commas_content, and unparsed_equals_content.
	    $1 is replaced with the content of the tag.
	    Parameters are replaced in the form {param}.
	    For unparsed_commas_content, $2, $3, ..., $n are replaced. */
	public const ATTR_CONTENT = 5;

	/** Only when content is not used, to go before any content.
	    For unparsed_equals, $1 is replaced with the value.
	    For unparsed_commas, $1, $2, ..., $n are replaced. */
	public const ATTR_BEFORE = 6;

	/** Similar to before in every way, except that it is used when the tag is closed. */
	public const ATTR_AFTER = 7;

	/** Used in place of content when the tag is disabled.
	    For closed, default is '', otherwise it is '$1' if block_level is false, '<div>$1</div>' elsewise. */
	public const ATTR_DISABLED_CONTENT = 8;

	/** Used in place of before when disabled. Defaults to '<div>' if block_level, '' if not. */
	public const ATTR_DISABLED_BEFORE = 9;

	/** Used in place of after when disabled. Defaults to '</div>' if block_level, '' if not. */
	public const ATTR_DISABLED_AFTER = 10;

	/** Set to true, the tag is a "block level" tag, similar to HTML.
	    Block level tags cannot be nested inside tags that are not block level and will not be implicitly closed as easily.
	    One break following a block level tag may also be removed. */
	public const ATTR_BLOCK_LEVEL = 11;

	/** Trim the whitespace after the opening tag or the closing tag or both.
	    One of self::TRIM_*
	    Optional */
	public const ATTR_TRIM = 12;

	/** Except when type is missing or 'closed', a callback to validate the data as $data.
	    Depending on the tag's type, $data may be a string or an array of strings (corresponding to the replacement.) */
	public const ATTR_VALIDATE = 13;

	/** When type is unparsed_equals or parsed_equals only, may be not set,
	    'optional', or 'required' corresponding to if the content may be quoted.
	    This allows the parser to read [tag="abc]def[esdf]"] properly. */
	public const ATTR_QUOTED = 14;

	/** An array of tag names, or not set.
	    If set, the enclosing tag *must* be one of the listed tags, or parsing won't occur. */
	public const ATTR_REQUIRE_PARENTS = 15;

	/** similar to require_parents, if set children aren't parsed if they are not in the list. */
	public const ATTR_REQUIRE_CHILDREN = 16;

	/** Similar to, but very different from, require_parents.
	    If it is set, the listed tags will not be parsed inside the tag. */
	public const ATTR_DISALLOW_PARENTS = 17;

	/** Similar to, but very different from, require_children.
	   If it is set, the listed tags will not be parsed inside the tag. */
	public const ATTR_DISALLOW_CHILDREN = 18;

	/** When ATTR_DISALLOW_PARENTS is used, this gets put before the tag. */
	public const ATTR_DISALLOW_BEFORE = 19;

	/** When ATTR_DISALLOW_PARENTS is used, this gets put after the tag. */
	public const ATTR_DISALLOW_AFTER = 20;

	/** an array restricting what BBC can be in the parsed_equals parameter, if desired. */
	public const ATTR_PARSED_TAGS_ALLOWED = 21;

	/** (bool) Turn uris like https://www.google.com in to links */
	public const ATTR_AUTOLINK = 22;

	/** The length of the tag */
	public const ATTR_LENGTH = 23;

	/** Whether the tag is disabled */
	public const ATTR_DISABLED = 24;

	/** If the message contains a code with this, the message should not be cached */
	public const ATTR_NO_CACHE = 25;

	/** If to reset ATTR_CONTENT to a new value, useful when build content tag in addons */
	public const ATTR_RESET = 26;

	/** [tag]parsed content[/tag] */
	public const TYPE_PARSED_CONTENT = 0;

	/** [tag=xyz]parsed content[/tag] */
	public const TYPE_UNPARSED_EQUALS = 1;

	/** [tag=parsed data]parsed content[/tag] */
	public const TYPE_PARSED_EQUALS = 2;

	/** [tag]unparsed content[/tag] */
	public const TYPE_UNPARSED_CONTENT = 3;

	/** [tag], [tag/], [tag /] */
	public const TYPE_CLOSED = 4;

	/** [tag=1,2,3]parsed content[/tag] */
	public const TYPE_UNPARSED_COMMAS = 5;

	/** [tag=1,2,3]unparsed content[/tag] */
	public const TYPE_UNPARSED_COMMAS_CONTENT = 6;

	/** [tag=...]unparsed content[/tag] */
	public const TYPE_UNPARSED_EQUALS_CONTENT = 7;

	/** [*] */
	public const TYPE_ITEMCODE = 8;

	/** a regular expression to validate and match the value. */
	public const PARAM_ATTR_MATCH = 0;

	/** @var int Constant that represents if the value should be quoted. */
	public const PARAM_ATTR_QUOTED = 1;

	/** callback to evaluate on the data, which is $data. */
	public const PARAM_ATTR_VALIDATE = 2;

	/** a string in which to replace $1 with the data. Either it or validate may be used, not both. */
	public const PARAM_ATTR_VALUE = 3;

	/** true if the parameter is optional. */
	public const PARAM_ATTR_OPTIONAL = 4;

	/** @var int Constant that represents no trimming. */
	public const TRIM_NONE = 0;

	/** @var int Constant that represents trimming inside a tag. */
	public const TRIM_INSIDE = 1;

	/** @var int Constant that represents trimming outside a tag. */
	public const TRIM_OUTSIDE = 2;

	/** @var int Constant that represents trimming both the left and right sides of a string. */
	public const TRIM_BOTH = 3;

	/* @const These are mainly for *ATTR_QUOTED since there are 3 options */
	public const OPTIONAL = -1;
	public const NONE = 0;
	public const REQUIRED = 1;

	/** @var string can be used to build tags in a ATTR_VALIDATE function and consumed in ATTR_CONTEXT */
	public static $contentTag;

	/** An array of self::*
	    ATTR_TAG and ATTR_TYPE are required for every tag.
	    The rest of the attributes depend on the type and other options. */
	protected $bbc = [];

	/** @var array|null Cached item code map */
	protected $item_codes;

	/** @var string[] Disabled BBC tags, keyed by tag name. */
	protected $disabled = [];

	/** @var array|null Cached BBC codes grouped by their first character */
	protected $parsing_codes;

	/**
	 * Codes constructor.
	 *
	 * @param array $additional_bbc
	 * @param array $disabled
	 */
	public function __construct(array $additional_bbc = [], array $disabled = [])
	{
		foreach ($disabled as $tag)
		{
			$this->disable($tag);
		}

		foreach ($additional_bbc as $tag)
		{
			$this->add($tag);
		}

		$this->bbc = $this->getDefault();
	}

	/**
	 * Invalidate the cached parsing codes after the code definitions change.
	 */
	protected function invalidateParsingCodes(): void
	{
		$this->parsing_codes = null;
	}

	/**
	 * Add a code
	 *
	 * @param array $code
	 */
	public function add(array $code): void
	{

		// $first_char = $code[self::ATTR_TAG][0];

		// if (!isset($this->bbc[$first_char]))
		// {
		//		$this->bbc[$first_char] = array();
		// }

		$this->bbc[] = $code;

		$this->invalidateParsingCodes();
	}

	/**
	 * Remove a BBC code from the render stack
	 *
	 * @param $tag
	 */
	public function remove($tag): void
	{
		foreach ($this->bbc as $k => $v)
		{
			if ($tag === $v[self::ATTR_TAG])
			{
				unset($this->bbc[$k]);
			}
		}

		$this->invalidateParsingCodes();
	}

	/**
	 * Load all the default BBC codes
	 *
	 * @return array
	 */
	public function getDefault()
	{
		global $modSettings, $txt, $scripturl;

		// This array can be arranged in any order.
		return array_merge($this->bbc, [
			[
				self::ATTR_TAG => 'abbr',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '([A-Za-z][A-Za-z0-9_\-\s&;]*)',
				self::ATTR_BEFORE => '<abbr title="$1">',
				self::ATTR_AFTER => '</abbr>',
				self::ATTR_QUOTED => self::OPTIONAL,
				self::ATTR_DISABLED_AFTER => ' ($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'anchor',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '[#]?([A-Za-z][A-Za-z0-9_\-]*)',
				self::ATTR_BEFORE => '<span id="post_$1">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 6,
			],
			[
				self::ATTR_TAG => 'b',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<strong class="bbc_strong">',
				self::ATTR_AFTER => '</strong>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 1,
			],
			[
				self::ATTR_TAG => 'br',
				self::ATTR_TYPE => self::TYPE_CLOSED,
				self::ATTR_CONTENT => '<br class="clear" />',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'center',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<div class="centertext">',
				self::ATTR_AFTER => '</div>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 6,
			],
			[
				self::ATTR_TAG => 'code',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '<div class="codeheader">' . $txt['code'] . ': <a href="javascript:void(0);" onclick="return elkCopyText(this);" class="codeoperation" data-copy="' . $txt['code_copy'] . '" data-copied="' . $txt['code_copied'] . '" data-select="' . $txt['code_select'] . '">' . $txt['code_copy'] . '</a></div><pre class="bbc_code prettyprint">$1</pre>',
				self::ATTR_VALIDATE => $this->isDisabled('code') ? null : static function (&$data) {
					$data = tabToHtmlTab(strtr($data, ['[' => '&#91;', ']' => '&#93;']));
				},
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'code',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS_CONTENT,
				self::ATTR_CONTENT => '<div class="codeheader">' . $txt['code'] . ': ($2) <a href="javascript:void(0);" onclick="return elkCopyText(this);" class="codeoperation" data-copy="' . $txt['code_copy'] . '" data-copied="' . $txt['code_copied'] . '" data-select="' . $txt['code_select'] . '">' . $txt['code_copy'] . '</a></div><pre class="bbc_code prettyprint">$1</pre>',
				self::ATTR_VALIDATE => $this->isDisabled('code') ? null : static function (&$data) {
					$data[0] = tabToHtmlTab(strtr($data[0], ['[' => '&#91;', ']' => '&#93;']));
				},
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'color',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '(#[\da-fA-F]{3}|#[\da-fA-F]{6}|[A-Za-z]{1,20}|rgb\((?:(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\s?,\s?){2}(?:25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\))',
				self::ATTR_BEFORE => '<span style="color: $1;" class="bbc_color">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'email',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '<a href="mailto:$1" class="bbc_email">$1</a>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'email',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_BEFORE => '<a href="mailto:$1" class="bbc_email">',
				self::ATTR_AFTER => '</a>',
				self::ATTR_DISALLOW_CHILDREN => [
					'email' => 1,
					'url' => 1,
					'iurl' => 1,
				],
				self::ATTR_DISABLED_AFTER => ' ($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'footnote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<sup class="bbc_footnotes">%fn%',
				self::ATTR_AFTER => '%fn%</sup>',
				self::ATTR_TRIM => self::TRIM_NONE,
				self::ATTR_DISALLOW_PARENTS => [
					'footnote' => 1,
					'code' => 1,
					'anchor' => 1,
					'url' => 1,
					'iurl' => 1,
				],
				self::ATTR_DISALLOW_BEFORE => '',
				self::ATTR_DISALLOW_AFTER => '',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 8,
			],
			[
				self::ATTR_TAG => 'font',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '[A-Za-z0-9_,\-\s]+?',
				self::ATTR_BEFORE => '<span style="font-family: $1;" class="bbc_font">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'hr',
				self::ATTR_TYPE => self::TYPE_CLOSED,
				self::ATTR_CONTENT => '<hr />',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'i',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<em>',
				self::ATTR_AFTER => '</em>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 1,
			],
			[
				self::ATTR_TAG => 'icode',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '<span class="bbc_code_inline">$1</span>',
				self::ATTR_VALIDATE => $this->isDisabled('icode') ? null : static function (&$data) {
					$data = strtr($data, ['[' => '&#91;', ']' => '&#93;']);
				},
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'img',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_PARAM => [
					'width' => [
						self::PARAM_ATTR_VALUE => 'width:100%;max-width:$1px;',
						self::PARAM_ATTR_MATCH => '(\d+)',
						self::PARAM_ATTR_OPTIONAL => true,
					],
					'height' => [
						self::PARAM_ATTR_VALUE => 'max-height:$1px;',
						self::PARAM_ATTR_MATCH => '(\d+)',
						self::PARAM_ATTR_OPTIONAL => true,
					],
					'title' => [
						self::PARAM_ATTR_MATCH => '(.+?)',
						self::PARAM_ATTR_OPTIONAL => true,
					],
					'alt' => [
						self::PARAM_ATTR_MATCH => '(.+?)',
						self::PARAM_ATTR_OPTIONAL => true,
					],
				],
				self::ATTR_CONTENT => '<img src="$1" title="{title}" alt="{alt}" style="{width}{height}" class="bbc_img resized" data-bbcexpandimage="1" />',
				self::ATTR_VALIDATE => static function (&$data) {
					$data = addProtocol($data);
				},
				self::ATTR_DISABLED_CONTENT => '($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'img',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '<img src="$1" alt="" class="bbc_img" />',
				self::ATTR_VALIDATE => static function (&$data) {
					$data = addProtocol($data);
				},
				self::ATTR_DISABLED_CONTENT => '($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'iurl',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '<a href="$1" class="bbc_link">$1</a>',
				self::ATTR_VALIDATE => static function (&$data) {
					//$data = removeBr($data);
					$data = addProtocol($data);
				},
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'iurl',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_BEFORE => '<a href="$1" class="bbc_link">',
				self::ATTR_AFTER => '</a>',
				self::ATTR_VALIDATE => static function (&$data) {
					$data = $data[0] === '#' ? '#post_' . substr($data, 1) : addProtocol($data);
				},
				self::ATTR_DISALLOW_CHILDREN => [
					'email' => 1,
					'url' => 1,
					'iurl' => 1,
				],
				self::ATTR_DISABLED_AFTER => ' ($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'left',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<div style="text-align: left;">',
				self::ATTR_AFTER => '</div>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'li',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<li>',
				self::ATTR_AFTER => '</li>',
				self::ATTR_TRIM => self::TRIM_OUTSIDE,
				self::ATTR_REQUIRE_PARENTS => [
					'list' => 1,
				],
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_DISABLED_BEFORE => '',
				self::ATTR_DISABLED_AFTER => '<br />',
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'list',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<ul class="bbc_list">',
				self::ATTR_AFTER => '</ul>',
				self::ATTR_TRIM => self::TRIM_INSIDE,
				self::ATTR_REQUIRE_CHILDREN => [
					'li' => 1,
					'list' => 1,
				],
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'list',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_PARAM => [
					'type' => [
						self::PARAM_ATTR_MATCH => '(none|disc|circle|square|decimal|decimal-leading-zero|lower-roman|upper-roman|lower-alpha|upper-alpha|lower-greek|lower-latin|upper-latin|hebrew|armenian|georgian|cjk-ideographic|hiragana|katakana|hiragana-iroha|katakana-iroha)',
					],
				],
				self::ATTR_BEFORE => '<ul class="bbc_list" style="list-style-type: {type};">',
				self::ATTR_AFTER => '</ul>',
				self::ATTR_TRIM => self::TRIM_INSIDE,
				self::ATTR_REQUIRE_CHILDREN => [
					'li' => 1,
				],
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'me',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_BEFORE => '<div class="meaction">&nbsp;$1 ',
				self::ATTR_AFTER => '</div>',
				self::ATTR_QUOTED => self::OPTIONAL,
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_DISABLED_BEFORE => '/me ',
				self::ATTR_DISABLED_AFTER => '<br />',
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'member',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '\d*',
				self::ATTR_BEFORE => '<span class="bbc_mention"><a href="' . $scripturl . '?action=profile;u=$1">@',
				self::ATTR_AFTER => '</a></span>',
				self::ATTR_DISABLED_BEFORE => '@',
				self::ATTR_DISABLED_AFTER => '',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 6,
			],
			[
				self::ATTR_TAG => 'nobbc',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => '$1',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'pre',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<pre class="bbc_pre">',
				self::ATTR_AFTER => '</pre>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<blockquote class="bbc_quote"><cite>' . $txt['quote'] . '</cite>',
				self::ATTR_AFTER => '</blockquote>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_PARAM => [
					'author' => [
						self::PARAM_ATTR_MATCH => '([^<>]{1,192}?)',
						self::PARAM_ATTR_QUOTED => self::OPTIONAL,
					],
				],
				self::ATTR_BEFORE => '<blockquote class="bbc_quote"><cite>' . $txt['quote_from'] . ': {author}</cite>',
				self::ATTR_AFTER => '</blockquote>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_EQUALS,
				self::ATTR_BEFORE => '<blockquote class="bbc_quote"><cite>' . $txt['quote_from'] . ': $1</cite>',
				self::ATTR_AFTER => '</blockquote>',
				self::ATTR_QUOTED => self::OPTIONAL,
				self::ATTR_PARSED_TAGS_ALLOWED => [
					'url',
					'iurl',
				],
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_PARAM => [
					'author' => [
						self::PARAM_ATTR_MATCH => '([^<>]{1,192}?)',
					],
					'link' => [
						self::PARAM_ATTR_MATCH => '(?:board=\d+;)?((?:topic|threadid)=[\dmsg#\./]{1,40}(?:;start=[\dmsg#\./]{1,40})?|msg=\d{1,40}|action=profile;u=\d+)',
					],
					'date' => [
						self::PARAM_ATTR_MATCH => '(\d+)',
						self::PARAM_ATTR_VALIDATE => 'htmlTime',
					],
				],
				self::ATTR_BEFORE => '<blockquote class="bbc_quote"><cite><a href="' . $scripturl . '?{link}">' . $txt['quote_from'] . ': {author} &ndash;' . ($modSettings['todayMod'] == 3 ? '' : ' ' . $txt['search_on']) . ' {date}</a></cite>',
				self::ATTR_AFTER => '</blockquote>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_PARAM => [
					'author' => [
						self::PARAM_ATTR_MATCH => '([^<>]{1,192}?)',
					],
				],
				self::ATTR_BEFORE => '<blockquote class="bbc_quote"><cite>' . $txt['quote_from'] . ': {author}</cite>',
				self::ATTR_AFTER => '</blockquote>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'quote',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_PARAM => [
					'box' => [
						self::PARAM_ATTR_MATCH => '(note|tip|important|warning|caution)',
						self::PARAM_ATTR_VALIDATE => static function ($data) {
							global $txt;

							$label = \ElkArte\Helper\Util::htmlspecialchars($txt['callout_' . $data] ?? ucfirst($data), ENT_QUOTES);
							return '<div class="bbc_callout bbc_callout_' . $data . '" role="note"><p class="bbc_callout_title">' . $label . '</p>';
						},
					],
				],
				self::ATTR_BEFORE => '{box}',
				self::ATTR_AFTER => '</div>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'right',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<div style="text-align: right;">',
				self::ATTR_AFTER => '</div>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 's',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<del>',
				self::ATTR_AFTER => '</del>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 1,
			],
			[
				self::ATTR_TAG => 'size',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '[1-7]{1}',
				self::ATTR_BEFORE => '<span style="font-size: $1;" class="bbc_size">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_VALIDATE => static function (&$data) {
					$sizes = [1 => 1, 2 => 1.1, 3 => 1.15, 4 => 1.2, 5 => 1.3, 6 => 1.4, 7 => 1.5];
					$data = $sizes[(int) $data] . 'em';
				},
				self::ATTR_DISALLOW_PARENTS => [
					'size' => 1,
				],
				self::ATTR_DISALLOW_BEFORE => '<span>',
				self::ATTR_DISALLOW_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'size',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_TEST => '([1-9][\d]?p[xt]|small(?:er)?|large[r]?|x[x]?-(?:small|large)|medium|(0\.[1-9]|[1-9](\.[\d][\d]?)?)?em)',
				self::ATTR_BEFORE => '<span style="font-size: $1;" class="bbc_size">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_DISALLOW_PARENTS => ['size' => 1],
				self::ATTR_DISALLOW_BEFORE => '<span>',
				self::ATTR_DISALLOW_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 4,
			],
			[
				self::ATTR_TAG => 'spoiler',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<span class="spoilerheader">' . $txt['spoiler'] . '</span><div class="spoiler"><div class="bbc_spoiler" style="display: none;">',
				self::ATTR_AFTER => '</div></div>',
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 7,
			],
			[
				self::ATTR_TAG => 'sub',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<sub>',
				self::ATTR_AFTER => '</sub>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'sup',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<sup>',
				self::ATTR_AFTER => '</sup>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'table',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<div class="bbc_table_container"><table class="bbc_table">',
				self::ATTR_AFTER => '</table></div>',
				self::ATTR_TRIM => self::TRIM_BOTH,
				self::ATTR_REQUIRE_CHILDREN => [
					'tr' => 1,
				],
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 5,
			],
			[
				self::ATTR_TAG => 'td',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<td>',
				self::ATTR_AFTER => '</td>',
				self::ATTR_REQUIRE_PARENTS => [
					'tr' => 1,
				],
				self::ATTR_TRIM => self::TRIM_OUTSIDE,
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_DISABLED_BEFORE => '',
				self::ATTR_DISABLED_AFTER => '',
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'th',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<th>',
				self::ATTR_AFTER => '</th>',
				self::ATTR_REQUIRE_PARENTS => [
					'tr' => 1,
				],
				self::ATTR_TRIM => self::TRIM_OUTSIDE,
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_DISABLED_BEFORE => '',
				self::ATTR_DISABLED_AFTER => '',
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'tr',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<tr>',
				self::ATTR_AFTER => '</tr>',
				self::ATTR_REQUIRE_PARENTS => [
					'table' => 1,
				],
				self::ATTR_REQUIRE_CHILDREN => [
					'td' => 1,
					'th' => 1,
				],
				self::ATTR_TRIM => self::TRIM_BOTH,
				self::ATTR_BLOCK_LEVEL => true,
				self::ATTR_DISABLED_BEFORE => '',
				self::ATTR_DISABLED_AFTER => '',
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'tt',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<span class="bbc_tt">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 2,
			],
			[
				self::ATTR_TAG => 'u',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<span class="bbc_u">',
				self::ATTR_AFTER => '</span>',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => true,
				self::ATTR_LENGTH => 1,
			],
			[
				self::ATTR_TAG => 'url',
				self::ATTR_TYPE => self::TYPE_UNPARSED_CONTENT,
				self::ATTR_CONTENT => &self::$contentTag,
				self::ATTR_VALIDATE => static function (&$data) {
					$data = addProtocol($data);

					self::$contentTag = '<a href="$1" class="bbc_link" target="_blank"';
					self::$contentTag .= validateURLAllowList($data) ? ' rel="noopener ugc">' : ' rel="noopener noreferrer nofollow ugc">';
					self::$contentTag .= '$1</a>';
				},
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'url',
				self::ATTR_TYPE => self::TYPE_UNPARSED_EQUALS,
				self::ATTR_BEFORE => &self::$contentTag,
				self::ATTR_AFTER => '</a>',
				self::ATTR_VALIDATE => static function (&$data) {
					$data = addProtocol($data);

					self::$contentTag = '<a href="$1" class="bbc_link" target="_blank"';
					self::$contentTag .= validateURLAllowList($data) ? ' rel="noopener ugc">' : ' rel="noopener noreferrer nofollow ugc">';
				},
				self::ATTR_DISALLOW_CHILDREN => [
					'email' => 1,
					'url' => 1,
					'iurl' => 1,
				],
				self::ATTR_DISABLED_AFTER => ' ($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 3,
			],
			[
				self::ATTR_TAG => 'url',
				self::ATTR_TYPE => self::TYPE_PARSED_CONTENT,
				self::ATTR_BEFORE => '<a href="{url}" class="bbc_link" target="_blank" rel="{follow}">',
				self::ATTR_AFTER => '</a>',
				self::ATTR_PARAM => [
					'url' => [
						self::PARAM_ATTR_MATCH => '([^\s\]]+\]?)',
						// preparse will check the domain allowList
						self::PARAM_ATTR_VALIDATE => static function($param) {
							return addProtocol($param);
						}
					],
					'follow' => [
						self::PARAM_ATTR_MATCH => '([^\s\]]+\]?)',
						self::PARAM_ATTR_VALIDATE => static function($param) {
							// preparse will validate permissions
							$on = in_array($param, ['follow', 'true', 'on', 'yes'], true);
							return ($on) ? 'noopener ugc' : 'noopener noreferrer nofollow ugc';
						}
					],
				],
				self::ATTR_DISALLOW_CHILDREN => [
					'email' => 1,
					'url' => 1,
					'iurl' => 1,
				],
				self::ATTR_DISABLED_AFTER => ' ($1)',
				self::ATTR_BLOCK_LEVEL => false,
				self::ATTR_AUTOLINK => false,
				self::ATTR_LENGTH => 3
			],
		]);
	}

	/**
	 * Returns the item codes array, used for simple lists, e.g. [*]
	 *
	 * @return array
	 */
	public function getItemCodes(): array
	{
		if ($this->item_codes !== null)
		{
			return $this->item_codes;
		}

		$item_codes = [
			'*' => 'disc',
			'@' => 'disc',
			'+' => 'square',
			'x' => 'square',
			'#' => 'decimal',
			'0' => 'decimal',
			'o' => 'circle',
			'O' => 'circle',
		];

		// Want to add some more?
		call_integration_hook('integrate_item_codes', [&$item_codes]);

		$this->item_codes = $item_codes;

		return $item_codes;
	}

	/**
	 * Return the current Default BBC codes and those added by modifications
	 *
	 * @return array|mixed
	 */
	public function getCodes()
	{
		return $this->bbc;
	}

	/**
	 * Returns an array of installed bbc codes grouped by attr type e.g., quote[0], quote[1]
	 *
	 * @return array
	 */
	public function getCodesGroupedByTag(): array
	{
		$bbc = [];
		foreach ($this->bbc as $code)
		{
			if (!isset($bbc[$code[self::ATTR_TAG]]))
			{
				$bbc[$code[self::ATTR_TAG]] = [];
			}

			$bbc[$code[self::ATTR_TAG]][] = $code;
		}

		return $bbc;
	}

	/**
	 * Return the list of BBC tags, like b, i, spoiler
	 *
	 * @return array
	 */
	public function getTags(): array
	{
		$tags = [];
		foreach ($this->bbc as $tag)
		{
			$tags[$tag[self::ATTR_TAG]] = $tag[self::ATTR_TAG];
		}

		return $tags;
	}

	/**
	 * @return array
	 * @todo besides the itemcodes (just add a arg $with_itemcodes), this way should be standard and saved like that.
	 * Even, remove the itemcodes when needed
	 *
	 */
	public function getForParsing(): array
	{
		if ($this->parsing_codes !== null)
		{
			return $this->parsing_codes;
		}

		$bbc = $this->bbc;
		$item_codes = $this->getItemCodes();
		call_integration_hook('bbc_codes_parsing', [&$bbc, &$item_codes]);

		if (!$this->isDisabled('li') && !$this->isDisabled('list'))
		{
			foreach (array_keys($item_codes) as $c)
			{
				// Skip anything "bad"
				if (!is_string($c) || trim($c) === '')
				{
					continue;
				}

				$bbc[$c] = $this->getItemCodeTag($c);
			}
		}

		$return = [];

		// Find the first letter of the tag faster
		foreach ($bbc as $code)
		{
			self::prepareParameterCache($code);

			$return[$code[self::ATTR_TAG][0]][] = $code;
		}

		$this->parsing_codes = $return;

		return $return;
	}

	/**
	 * Pre-computes the fragments used to match a code's parameters.
	 *
	 * These only depend on the code definition, so they can be shared by every
	 * occurrence of the tag instead of being rebuilt for each one.
	 *
	 * @param array $code
	 */
	public static function prepareParameterCache(array &$code): void
	{
		if (empty($code[self::ATTR_PARAM]) || isset($code['regex_cache']))
		{
			return;
		}

		$code['regex_cache'] = [];
		$code['param_check'] = [];
		$code['optionals'] = [];

		foreach ($code[self::ATTR_PARAM] as $param => $info)
		{
			$quote = empty($info[self::PARAM_ATTR_QUOTED]) ? '' : '&quot;';
			$code['optionals'][] = !empty($info[self::PARAM_ATTR_OPTIONAL]);
			$code['param_check'][] = ' ' . $param . '=' . $quote;
			$code['regex_cache'][] = '(\s+' . $param . '=' . $quote . ($info[self::PARAM_ATTR_MATCH] ?? '(.+?)') . $quote . ')';
		}

		$code['regex_size'] = count($code[self::ATTR_PARAM]) - 1;
	}

	/**
	 * Returns the first letter of all valid bbc codes for the parser
	 *
	 * @return $this
	 * @todo not used
	 *
	 */
	public function setParsingCodes(): self
	{
		$this->getForParsing();

		return $this;
	}

	/**
	 * Return if the found code [X is possibly valid by checking
	 * if we have a code that begins with X
	 *
	 * @param $char
	 *
	 * @return bool
	 * @todo not used
	 *
	 */
	public function hasChar($char): bool
	{
		return isset($this->parsing_codes[$char]);
	}

	/**
	 * Get BCC codes by character start
	 *
	 * @param $char
	 *
	 * @return mixed
	 * @todo not used
	 *
	 */
	public function getCodesByChar($char)
	{
		return $this->parsing_codes[$char];
	}

	/**
	 * Generates item code tags
	 *
	 * @param $code
	 *
	 * @return array
	 */
	protected function getItemCodeTag($code): array
	{
		return [
			self::ATTR_TAG => $code,
			self::ATTR_TYPE => self::TYPE_ITEMCODE,
			self::ATTR_BLOCK_LEVEL => true,
			self::ATTR_LENGTH => 1,
		];
	}

	/**
	 * Disables certain tags when we are going to print
	 *
	 * @param bool|null $includeImages whether img tags should remain enabled (null checks the legacy images query flag)
	 * @param bool|null $includeAttachments whether attach tags should remain enabled (null follows $includeImages)
	 *
	 * @return $this
	 */
	public function setForPrinting(?bool $includeImages = null, ?bool $includeAttachments = null): self
	{
		// Colors can't well be displayed... supposed to be black and white.
		$this->disable('color');
		$this->disable('me');

		// Links are useless on paper... just show the link.
		$this->disable('url');
		$this->disable('iurl');
		$this->disable('email');

		$includeImages ??= HttpReq::instance()->hasQuery('images');
		$includeAttachments ??= $includeImages;

		if (!$includeImages)
		{
			$this->disable('img');
		}

		if (!$includeAttachments)
		{
			$this->disable('attach');
		}

		call_integration_hook('integrate_bbc_set_printing', [$this]);

		return $this;
	}

	/**
	 * Return if a tag is disabled
	 *
	 * @param string $tag
	 *
	 * @return bool
	 */
	public function isDisabled($tag): bool
	{
		return isset($this->disabled[$tag]);
	}

	/**
	 * If BBC Parsing is enabled
	 *
	 * @return array
	 */
	public function getDisabled(): array
	{
		return $this->disabled;
	}

	/**
	 * Disable a tag from parsing
	 *
	 * @param $tag
	 *
	 * @return bool
	 */
	public function disable($tag): bool
	{
		$this->disabled[$tag] = $tag;

		$this->invalidateParsingCodes();

		return isset($this->disabled[$tag]);
	}

	/**
	 * Restore a disabled tag
	 *
	 * @param $tag
	 *
	 * @return bool
	 */
	public function restore($tag): bool
	{
		if (isset($this->disabled[$tag]))
		{
			unset($this->disabled[$tag]);
		}

		$this->invalidateParsingCodes();

		return !isset($this->disabled[$tag]);
	}

	/**
	 * Set the tags that will be parsed
	 *
	 * @param $parse_tags
	 */
	public function setParsedTags($parse_tags): void
	{
		foreach ($this->bbc as $k => $code)
		{
			if (!in_array($code[self::ATTR_TAG], $parse_tags))
			{
				//$this->remove($code);
				unset($this->bbc[$k]);

				$this->disabled[$code[self::ATTR_TAG]] = $code[self::ATTR_TAG];
			}
		}

		$this->invalidateParsingCodes();
	}
}
