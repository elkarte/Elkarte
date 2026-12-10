<?php

/**
 * Reads the route from a saved URL without changing the current request. Both return URL filters
 * now match exact routes across standard, queryless, and semantic URLs.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte\UrlGenerator;

use ElkArte\UrlGenerator\Queryless\ParseQuery as QuerylessParser;
use ElkArte\UrlGenerator\Semantic\ParseQuery as SemanticParser;

/**
 * Reads the route from a saved URL without changing the current request.
 */
final class ReturnUrl
{
	/** Rules that are not considered to be a page request. */
	public const NON_PAGE_RULES = [
		'action=dlattach',
		'action=jsoption',
		'action=jslocale',
		'sa=ical',
		'sa=keepalive',
		';api=xml',
		';api=json',
		';api=html',
	];
	
	/** @var array The parsed parameters from the URL. */
	private array $parameters;

	/**
	 * Constructor
	 *
	 * @param string $url The URL to parse
	 * @param string $scriptUrl The script URL to use for parsing
	 */
	public function __construct(string $url, string $scriptUrl)
	{
		$parts = parse_url($url);
		$query = $parts['query'] ?? '';
		$path = $parts['path'] ?? '';
		$scriptPath = parse_url($scriptUrl, PHP_URL_PATH) ?: '/index.php';
		$forumPath = substr($scriptPath, 0, strrpos($scriptPath, '/') + 1);

		// The request parser also accepts path parameters after the script name.
		if (str_starts_with($path, $scriptPath . '/'))
		{
			$path = substr($path, strlen($scriptPath) + 1);
			$path = preg_replace('~\.html?$~', '', $path);
			$path = preg_replace('~(^|/)([^/,]+),~', '$1$2=', $path);
			$path = str_replace('/', '&', $path);
		}
		elseif (str_starts_with($path, $forumPath))
		{
			$path = substr($path, strlen($forumPath));
			$path = preg_match('~^[btp]/~', $path) ? (new SemanticParser())->parse($path) : '';
		}
		else
		{
			$path = '';
		}

		// The URL generators can also put the semantic or queryless route in the query.
		if (preg_match('~^[btp]/~', $query))
		{
			$query = (new SemanticParser())->parse($query);
		}
		elseif (preg_match('~^(?:board|topic),\d+\.[^.]+\.html~', $query))
		{
			$query = (new QuerylessParser())->parse($query);
		}

		parse_str(strtr($path, [';?' => '&', ';' => '&']), $pathParameters);
		parse_str(strtr($query, [';?' => '&', ';' => '&']), $queryParameters);
		$this->parameters = $queryParameters + $pathParameters;
	}

	/**
	 * Checks if the URL is for a board or topic.
	 *
	 * @return bool
	 */
	public function isBoardOrTopic(): bool
	{
		foreach (['board', 'topic'] as $key)
		{
			$value = $this->parameters[$key] ?? null;
			if (is_string($value) && preg_match('~^[1-9]\d*(?:\.|$)~', $value))
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Checks if the URL matches a specific rule.
	 *
	 * @param string $rule The rule to check against
	 * @return bool
	 */
	public function matchesRule(string $rule): bool
	{
		$action = $this->parameters['action'] ?? '';
		$subAction = $this->parameters['sa'] ?? '';
		$api = $this->parameters['api'] ?? '';
		$action = is_string($action) ? trim($action) : '';
		$subAction = is_string($subAction) ? trim($subAction) : '';

		return match ($rule)
		{
			'dlattach', 'action=dlattach' => in_array($action, ['dlattach', 'attachment'], true),
			'jslocale', 'action=jslocale' => $action === 'jslocale',
			'action=jsoption' => $action === 'jsoption',
			'sa=ical' => $action === 'calendar' && $subAction === 'ical',
			'sa=keepalive' => $action === 'auth' && $subAction === 'keepalive',
			';api=xml', ';api=json', ';api=html' => $api === substr($rule, 5),
			'action=mentions' => $action === 'mentions',
			'login' => in_array($action, ['login', 'login2'], true),
			'sa=login' => $action === 'auth' && in_array($subAction, ['', 'login', 'login2', 'check'], true),
			default => false,
		};
	}
}
