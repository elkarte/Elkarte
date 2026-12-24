<?php

namespace tests\ElkArte\UrlGenerators;

use ElkArte\UrlGenerator\Queryless\ParseQuery as QuerylessParseQuery;
use ElkArte\UrlGenerator\Semantic\ParseQuery as SemanticParseQuery;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the reverse conversion of pretty URLs back to standard query strings.
 *
 * The parsers must only rewrite the URL format they own: a standard query such as
 * "page=recenttopics" has to survive untouched, otherwise its first letter is
 * mistaken for a pretty URL type marker.
 */
class ParseQueryTest extends TestCase
{
	/**
	 * @dataProvider semanticProvider
	 */
	public function testSemanticParse(string $query, string $expected): void
	{
		$parser = new SemanticParseQuery();

		$this->assertSame($expected, $parser->parse($query));
	}

	public function semanticProvider(): array
	{
		return [
			'standard action query' => ['action=portal;sa=index', 'action=portal;sa=index'],
			'standard page query' => ['page=recenttopics', 'page=recenttopics'],
			'standard bare page query' => ['page', 'page'],
			'standard p query' => ['p=1', 'p=1'],
			'standard params query' => ['params=x=1', 'params=x=1'],
			'standard query with session first' => ['PHPSESSID=abc&page=recenttopics', 'PHPSESSID=abc&page=recenttopics'],
			'standard topic query' => ['topic=1.0', 'topic=1.0'],
			'standard board query' => ['board=1.0', 'board=1.0'],
			'empty query' => ['', ''],
			'semantic profile' => ['p/Name-7', 'action=profile;u=7;'],
			'semantic topic' => ['t/Welcome-to-ElkArte%21-1.5', 'topic=1.5;'],
			'semantic topic with topicseen' => ['t/Welcome-to-ElkArte%21-1.5;topicseen', 'topic=1.5;topicseen;'],
			'semantic topic with glued topicseen' => ['t/Welcome-to-ElkArte%21-1.5topicseen', 'topic=1.5;topicseen;'],
			'semantic board' => ['b/General-Category-1', 'board=1;'],
		];
	}

	/**
	 * @dataProvider querylessProvider
	 */
	public function testQuerylessParse(string $query, string $expected): void
	{
		$parser = new QuerylessParseQuery();

		$this->assertSame($expected, $parser->parse($query));
	}

	public function querylessProvider(): array
	{
		return [
			'queryless board' => ['board,1.0.html', 'board=1.0'],
			'queryless topic' => ['topic,1.40.html', 'topic=1.40'],
			'queryless topic with topicseen' => ['topic,1.40.html;topicseen', 'topic=1.40;topicseen'],
			'queryless topic with glued topicseen' => ['topic,1.40.htmltopicseen', 'topic=1.40;topicseen'],
			'standard action query' => ['action=portal;sa=index', 'action=portal;sa=index'],
			'standard page query' => ['page=recenttopics', 'page=recenttopics'],
			'standard p query' => ['p=1', 'p=1'],
			'standard topic query' => ['topic=1.0', 'topic=1.0'],
			'empty query' => ['', ''],
		];
	}
}
