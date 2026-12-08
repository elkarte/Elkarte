<?php

/**
 * This class deals with the generation of Open Graph and Schema.org metadata / microdata
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 */

namespace ElkArte;

use ElkArte\Helper\Util;
use ElkArte\Http\UrlValidator;

/**
 * Class \ElkArte\MetadataIntegrate
 *
 * OG and Schema functions for creation of microdata
 */
class MetadataIntegrate
{
	/** @var array data from the post-renderer */
	public $data;

	/** @var array attachment data from AttachmentsDisplay Controller */
	public $attachments;

	/** @var array ila data from AttachmentsDisplay Controller */
	public $ila;

	/** @var array|null cached logo data */
	private ?array $logo = null;

	/**
	 * Register Metadata hooks to the system.
	 *
	 * @return array
	 */
	public static function register(): array
	{
		global $modSettings;

		if (empty($modSettings['metadata_enabled']))
		{
			return [];
		}

		// Simply load context with our data which will be consumed by the theme's index.template (if supported)
		return [
			// Display
			['integrate_action_display_after', '\\ElkArte\\MetadataIntegrate::prepare_topic_metadata'],
			// Board
			['integrate_action_boardindex_after', '\\ElkArte\\MetadataIntegrate::prepare_basic_metadata'],
			// MessageIndex
			['integrate_action_messageindex_after', '\\ElkArte\\MetadataIntegrate::prepare_basic_metadata'],
		];
	}

	/**
	 * Prepares Open Graph and Schema data for use in templates when viewing a specific topic
	 *
	 * - It will only generate full schema data when the pageindex of the topic is on page 1
	 *
	 * @param int $start
	 */
	public static function prepare_topic_metadata($start = -1): void
	{
		global $context;

		$meta = new self();
		$start = $context['start'] ?? $start;

		// Load in the post-data if available
		$meta->data = $meta->initPostData($start);
		$meta->attachments = $meta->data['attachments'] ?? [];
		$meta->ila = $meta->data['ila'] ?? [];

		// Set the data into context for template use
		$meta->setContext();
	}

	/**
	 * Prepares Open Graph and Schema data when viewing a message listing or the board index.
	 * Currently, this consists of a simple organizational card and OG with description
	 */
	public static function prepare_basic_metadata(): void
	{
		$meta = new self();

		// Set the data into context for template use
		$meta->setContext();
	}

	/*
	 * Set what we have created into context for template consumption.
	 *
	 * The schema data should be output in a template as
	 * <script type="application/ld+json">
	 * json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
	 * </script>
	 * OG data is an array of <meta> tags for implosion.
	 */
	private function setContext(): void
	{
		global $context;

		// Set the data into context for template use
		$context['smd_site'] = $this->getSiteSchema();
		$context['smd_article'] = $this->getPostSchema();
		$context['open_graph'] = $this->getOgData();
	}

	/**
	 * When viewing the first page of a topic, will return data from the first post
	 * to be used in creating microdata.
	 *
	 * Requires that display renderer, $context['get_message'], has been set via the Display Controller
	 *
	 * @param int $start
	 * @return array
	 */
	private function initPostData($start): array
	{
		global $context, $topic;

		$smd = [];

		// If this is a topic, and we are on the first page (so we can get first post-data)
		if (!empty($topic)
			&& $start === 0
			&& (!empty($context['get_message'][0]) && is_object($context['get_message'][0])))
		{
			// Grab the first post of the thread to get proper thread author data
			$controller = $context['get_message'][0];
			$smd = $controller->{$context['get_message'][1]}();

			// Tell the template to reset, or it will miss the first post!
			$context['reset_renderer'] = true;

			// Create a short body, leaving some very basic HTML
			$smd['raw_body'] = trim(strip_tags($smd['body']));
			$smd['html_body'] = trim(strip_tags($smd['body'], '<br><strong><em><blockquote>'));
			$smd['html_body'] = str_replace(["\n", "\t"], '', $smd['html_body']);

			// Strip attributes from any remaining tags
			$smd['html_body'] = preg_replace('~<([bse][a-z0-9]*)[^>]*?(/?)>~i', '<$1$2>', $smd['html_body']);
			$smd['html_body'] = Util::shorten_html($smd['html_body'], 375);

			// Create a short plain text description // $context['page_description']
			$description = empty($context['description'])
				? preg_replace('~\s\s+|&nbsp;|&quot;|&#039;~', ' ', $smd['raw_body'])
				: $context['description'];
			$smd['description'] = Util::shorten_text($description, 110, true);
		}

		return $smd;
	}

	/**
	 * Build and return the schema business card
	 *
	 * @return array
	 */
	public function getSiteSchema(): array
	{
		global $context, $boardurl, $mbname, $settings;

		$slogan = empty($settings['site_slogan']) ? un_htmlspecialchars($mbname) : $settings['site_slogan'];

		// The sites organizational card
		return [
			'@context' => 'https://schema.org',
			'@type' => 'Organization',
			'url' => empty($context['canonical_url']) ? $boardurl : $context['canonical_url'],
			'logo' => $this->getLogo(),
			'name' => un_htmlspecialchars($context['forum_name']),
			'slogan' => $slogan,
		];
	}

	/**
	 * Build the site logo metadata without fetching an image over HTTP.
	 */
	private function getLogo(): array
	{
		global $context, $boardurl;

		if ($this->logo !== null)
		{
			return $this->logo;
		}
		
		require_once(SUBSDIR . '/Attachments.subs.php');
		$url = empty($context['header_logo_url_html_safe'])
			? rtrim($boardurl, '/') . '/themes/default/images/logos/mobile.png'
			: $context['header_logo_url_html_safe'];
		
		// SVGs are not supported by schema.org, etc., so we will use a fallback image
		if (str_ends_with($url, '.svg'))
		{
			$url = substr($url, 0, -4) . '.png';
		}
		
		$this->logo = ['@type' => 'ImageObject', 'url' => $url];

		$file = $this->getLocalLogoPath(un_htmlspecialchars($url));
		$size = $file === null ? false : elk_getimagesize($file);
		if ($size !== false && $size[0] > 0 && $size[1] > 0)
		{
			[$this->logo['width'], $this->logo['height']] = $size;
		}

		return $this->logo;
	}

	/**
	 * Map a same-origin image URL under the forum URL to a file under BOARDDIR.
	 */
	private function getLocalLogoPath(string $url): ?string
	{
		global $boardurl;

		$base = parse_url($boardurl);
		$absolute = UrlValidator::buildAbsoluteUrl(rtrim($boardurl, '/') . '/', $url);
		$image = parse_url($absolute);
		if (empty($base['host']) || empty($base['scheme']) || empty($image['host']) || empty($image['scheme']))
		{
			return null;
		}

		$scheme = strtolower($base['scheme']);
		$port = $scheme === 'https' ? 443 : 80;
		if (strtolower($image['scheme']) !== $scheme || strcasecmp($image['host'], $base['host']) !== 0
			|| ($image['port'] ?? $port) !== ($base['port'] ?? $port))
		{
			return null;
		}

		$basePath = rtrim(rawurldecode($base['path'] ?? ''), '/') . '/';
		$imagePath = rawurldecode($image['path'] ?? '');
		if (!str_starts_with($imagePath, $basePath) || preg_match('~(?:^|/)\.\.(?:/|$)|[\x00\\\\]~', $imagePath))
		{
			return null;
		}

		$root = realpath(BOARDDIR);
		$file = $root === false ? false : realpath($root . '/' . substr($imagePath, strlen($basePath)));
		if ($file === false || !str_starts_with($file, rtrim($root, '/\\') . DIRECTORY_SEPARATOR) || !is_file($file))
		{
			return null;
		}

		return $file;
	}

	/**
	 * Build and return the article schema. This is intended for use when displaying a topic.
	 *
	 * @return array
	 */
	public function getPostSchema(): array
	{
		global $context, $mbname, $board_info;

		$smd = [];

		if (empty($this->data))
		{
			return $smd;
		}

		$likes = $this->getLikeCount();
		$smd = [
			'@context' => 'https://schema.org',
			'@type' => 'WebPage',
			'url' => $this->data['href'],
			'mainEntity' => [
				'@type' => 'DiscussionForumPosting',
				'@id' => $this->data['href'],
				'headline' => $this->getPageTitle(),
				'datePublished' => utcTime($this->data['timestamp'], true),
				'dateModified' => empty($this->data['modified']['name']) ? utcTime($this->data['timestamp'], true) : utcTime($this->data['modified']['timestamp'], true),
				'url' => $this->data['href'],
				'articleSection' => $board_info['name'] ?? '',
				'author' => [
					'@type' => 'Person',
					'name' => $this->data['member']['name'],
					'url' => $this->data['member']['href'] ?? ''
				],
				//num_views
				// count(likes)
				'interactionStatistic' => [
					[
						'@type' => 'InteractionCounter',
						'interactionType' => 'https://schema.org/ViewAction',
						'userInteractionCount' => empty($context['num_views']) ? 0 : $context['num_views'],
					],
					[
						'@type' => 'InteractionCounter',
						'interactionType' => 'https://schema.org/CommentAction',
						'userInteractionCount' => empty($context['real_num_replies']) ? 0 : $context['real_num_replies'],
					],
					[
						'@type' => 'InteractionCounter',
						'interactionType' => 'https://schema.org/LikeAction',
						'userInteractionCount' => $likes,
					]
				],
				'articleBody' => $this->data['html_body'],
				'wordCount' => str_word_count($this->data['raw_body']),
				'publisher' => [
					'@type' => 'Organization',
					'name' => un_htmlspecialchars($mbname),
					'logo' => $this->getLogo(),
				],
			]
		];

		// If the post has any attachments, set an ImageObject
		$image = $this->getAttachment();
		if (!empty($image))
		{
			$smd['image'] = $image;
		}

		return $smd;
	}

	/**
	 * Checks the post for any attachments to use as an image.  Will use the
	 * first below post-attachment, failing that the first ILA, failing that nothing
	 *
	 * @return array
	 */
	private function getAttachment(): array
	{
		global $boardurl;

		if (empty($this->data))
		{
			return [];
		}

		// If there are below post attachments, use the first one that is an image
		if (!empty($this->data['attachment']))
		{
			foreach ($this->data['attachment'] as $attachment)
			{
				if (!isset($attachment['is_image']))
				{
					continue;
				}

				if (empty($attachment['is_approved']))
				{
					continue;
				}

				return [
					'@type' => 'ImageObject',
					'url' => $attachment['href'],
					'width' => $attachment['real_width'] ?? 0,
					'height' => $attachment['real_height'] ?? 0
				];
			}
		}

		// Maybe it has an inline image?
		if (!empty($this->data['ila']))
		{
			foreach ($this->data['ila'] as $ila)
			{
				if (!isset($ila['is_image']))
				{
					continue;
				}

				if (empty($ila['is_approved']))
				{
					continue;
				}

				return [
					'@type' => 'ImageObject',
					'url' => $boardurl . '/index.php?action=dlattach;attach=' . $ila['id'] . ';image',
					'width' => $ila['real_width'] ?? 0,
					'height' => $ila['real_height'] ?? 0
				];
			}
		}

		return [];
	}

	/**
	 * Function to provide backup page name if none is defined
	 *
	 * @param string $description
	 * @return string html safe title
	 */
	private function getPageTitle($description = ''): string
	{
		global $context;

		// As long as you are calling this class from the right area, this will be set
		if (!empty($context['page_title']))
		{
			return Util::shorten_text(Util::htmlspecialchars(un_htmlspecialchars($context['page_title'])), 110, true);
		}

		// Otherwise, do the best we can
		$description = empty($description) ? $this->getDescription() : $description;

		return Util::shorten_text(Util::htmlspecialchars(un_htmlspecialchars($description)), 110, true);
	}

	/**
	 * Prepares the description for use in Metadata
	 *
	 * This is typically already generated and is one of
	 * - The board description, set in MessageIndex Controller
	 * - The topic description, set in Display Controller
	 *
	 * Failing that will use one of
	 * - The page title
	 * - The site slogan
	 * - The site name
	 *
	 * @return string html safe description
	 */
	private function getDescription(): string
	{
		global $context, $settings, $mbname;

		// Supplied one, simply use it.
		if (!empty($context['page_description']) || !empty(!empty($context['description'])))
		{
			return $context['page_description'] ?? $context['description'];
		}

		// Build out a default that makes some sense
		if (!empty($this->data['description']))
		{
			$description = $this->data['description'];
		}
		else
		{
			$sitename = un_htmlspecialchars($mbname);

			// Avoid if possible a description like sitename - Index
			if (isset($context['page_title']) && str_starts_with($context['page_title'], (string) $sitename))
			{
				$description = $settings['site_slogan'] ?? $context['page_title'];
			}
			else
			{
				$description = $context['page_title'] ?? $settings['site_slogan'] ?? $sitename;
			}
		}

		return Util::htmlspecialchars($description);
	}

	/**
	 * Basic OG Metadata to insert in to the <head></head> element.  See https://ogp.me
	 *
	 * This will generate *basic* og metadata, suitable for FB/Meta website/post-sharing.
	 *
	 * og:title - The title of your article without any branding (site name)
	 * og:type - The type of your object, e.g., "website".
	 * og:image - The URL of the image that appears when someone shares the content
	 * og:url - The canonical URL of your page.
	 * og:site_name - The name which should be displayed for the overall site.
	 * og:description - A brief description of the content, usually between 2 and 4 sentences.
	 *
	 * @return array
	 */
	public function getOgData(): array
	{
		global $context, $boardurl, $mbname, $topic;

		$description = strip_tags($this->getDescription());
		$page_title = $this->getPageTitle();
		$image = $this->getAttachment();
		if (!isset($image['url']))
		{
			$image = $this->getLogo();
		}

		$metaOg = [];
		$metaOg['title'] = '<meta property="og:title" content="' . $page_title . '" />';
		$metaOg['type'] = '<meta property="og:type" content="' . (empty($topic) ? 'website' : 'article') . '" />';
		$metaOg['url'] = '<meta property="og:url" content="' . (empty($context['canonical_url']) ? $boardurl : $context['canonical_url']) . '" />';
		$metaOg['image'] = '<meta property="og:image" content="' . $image['url'] . '" />';
		if (isset($image['width'], $image['height']))
		{
			$metaOg['image_width'] = '<meta property="og:image:width" content="' . $image['width'] . '" />';
			$metaOg['image_height'] = '<meta property="og:image:height" content="' . $image['height'] . '" />';
		}
		$metaOg['sitename'] = '<meta property="og:site_name" content="' . Util::htmlspecialchars($mbname) . '" />';
		$metaOg['description'] = '<meta property="og:description" content="' . $description . '" />';

		return $metaOg;
	}

	/**
	 * Get the total count of likes.
	 *
	 * This method calculates the total count of likes from the $context['likes'] array.
	 *
	 * @return int The total count of likes.
	 */
	public function getLikeCount(): int
	{
		global $context;

		$total = 0;
		if (empty($context['likes']))
		{
			return $total;
		}

		foreach($context['likes'] as $item) {
			$total += $item['count'];
		}

		return $total;
	}
}
