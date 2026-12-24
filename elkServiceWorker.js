/*!
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 *
 * This is the service worker for ElkArte PWA and Push.
 *
 * The service worker is a performance-caching tool that intercepts network requests and serves cached
 *  responses when available, while also providing network fallback mechanisms for un-cached items.
 */

const SW_PARAMS = new URL(location).searchParams;
const CACHE_ID = SW_PARAMS.get('cache_id') || 'elk20B2';
const CACHE_PREFIX = 'elk_sw_cache_scope::' + encodeURIComponent(self.registration.scope) + '::';
const STATIC_CACHE_NAME = CACHE_PREFIX + 'static::' + CACHE_ID;
const IMAGES_CACHE_NAME = CACHE_PREFIX + 'images::' + CACHE_ID;
const PWA_ENABLED = SW_PARAMS.get('pwa_enabled') === '1';

self.addEventListener('install', event => {
	event.waitUntil((async () => {
		if (PWA_ENABLED)
		{
			const themeScope = SW_PARAMS.get('theme_scope') || '/themes/default/';
			const defaultThemeScope = SW_PARAMS.get('default_theme_scope') || '/themes/default/';
			const cacheStale = SW_PARAMS.get('cache_stale') || '?R20B2';
			const assets = defineAssets(themeScope, cacheStale, defaultThemeScope);
			const requests = [...new Set(assets)].map(url => new Request(url, {credentials: 'omit'}));

			try
			{
				const cache = await caches.open(STATIC_CACHE_NAME);
				await cache.addAll(requests);
			}
			catch (error)
			{
				console.error('[Error] Some assets failed to cache:', error.message);
			}
		}

		await self.skipWaiting();
	})());
});

self.addEventListener('activate', event => {
	event.waitUntil((async () => {
		const keys = await caches.keys();
		const current = PWA_ENABLED ? [STATIC_CACHE_NAME, IMAGES_CACHE_NAME] : [];
		const obsolete = keys.filter(key =>
			// Legacy caches lack a scope and may contain personalized responses.
			/^elk_sw_cache_(static|pages|images)::/.test(key) ||
			(key.startsWith(CACHE_PREFIX) && !current.includes(key))
		);
		await Promise.all(obsolete.map(key => caches.delete(key)));
		await self.clients.claim();
	})());
});

self.addEventListener('fetch', event => {
	const request = event.request;
	const url = new URL(request.url);

	if (!PWA_ENABLED || url.origin !== self.location.origin || request.method !== 'GET')
	{
		return;
	}

	// Excluded requests go straight to the network and are never intercepted, cached, or answered with the 
	// offline fallback:
	//   - `action=admin`, `action=moderate` 
	//      - session/CSRF-sensitive forms and admin/moderation pages; stale or cached copies would be broken.
	//   - `action=who`, `action=mentions`, `action=search`, `action=stats`, `action=memberlist` 
	//      — dynamic, often personalized or expensive queries; they shouldn't be cached and may leak user-specific content if cached.
	//   - `action=help`, `action=credits`
	//      — essentially low value to intercept, so kept network-only.
	//   - `scheduled`, `api=`, `install`
	//      — background tasks, API calls, and install/login flows that must always hit the server.
	//   - `dlattach`, `action=pdf`, `sa=ical`
	//      — file downloads; now also important because intercepting them triggers the iOS Safari .html filename bug.
	if (/scheduled|api=|dlattach|install|action=pdf|sa=ical|action=credits|action=admin|action=moderate|action=mentions|action=who|action=help|action=search|action=memberlist|action=stats/.test(request.url))
	{
		return;
	}

	// Keep all forum pages on the network, with a public fallback when navigations fail.
	if (request.mode === 'navigate')
	{
		event.respondWith(fetch(request).catch(() => offlinePage()));
		return;
	}

	const accept = request.headers.get('Accept') || '';
	if (accept.includes('text/css'))
	{
		processStaleWhileRevalidateRequest(event, STATIC_CACHE_NAME);
	}
	else if (request.destination === 'script' || accept.includes('text/javascript'))
	{
		processCacheFirstRequest(event, STATIC_CACHE_NAME);
	}
	else if (accept.includes('image'))
	{
		processCacheFirstRequest(event, IMAGES_CACHE_NAME);
	}
});

self.addEventListener('message', event => {
	if (PWA_ENABLED && event.data && event.data.command === 'pruneCache')
	{
		event.waitUntil(Promise.all([
			pruneCache(25, STATIC_CACHE_NAME),
			pruneCache(100, IMAGES_CACHE_NAME)
		]));
	}
	else if (event.data === '')
	{
		// Push.js sends an empty message after displaying a notification.
		self.client = event.source;
	}
});

/**
 * Generate the same offline page for public and members-only forums.
 */
function offlinePage ()
{
	return new Response(`<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>You’re offline</title>
</head>
<body>
	<main>
		<h1>You’re offline</h1>
		<p>Check your connection and try again.</p>
		<p><a href="">Try again</a></p>
	</main>
</body>
</html>`, {
		status: 503,
		headers: {'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store'}
	});
}

/**
 * Defines / resolves the assets for a given theme scope.
 *
 * @param {string} themeScope - The theme scope.
 * @param {string} cache_stale - The cache stale value.
 * @param {string} defaultThemeScope - The default theme scope.
 *
 * @returns {string[]} - An array of asset URLs.
 */
function defineAssets (themeScope, cache_stale, defaultThemeScope)
{
	const assets = [
		`${themeScope}css/index.css${cache_stale}`,
		`${defaultThemeScope}css/icons_svg.css${cache_stale}`,
		`${defaultThemeScope}scripts/elk_menu.js${cache_stale}`,
		`${defaultThemeScope}scripts/script.js${cache_stale}`,
		`${defaultThemeScope}scripts/script_elk.js${cache_stale}`,
		`${defaultThemeScope}scripts/theme.js${cache_stale}`,
		`${defaultThemeScope}scripts/editor/jquery.sceditor.bbcode.min.js${cache_stale}`,
		`${themeScope}images/logos/logo.png`,
		`${themeScope}images/logos/icon_pwa_small.png`,
		`${themeScope}images/logos/icon_pwa_large.png`,
	];

	// Add theme fallbacks for theme-specific assets (only those not already in the base list)
	if (themeScope !== defaultThemeScope)
	{
		assets.push(
			`${defaultThemeScope}images/logos/logo.png`,
			`${defaultThemeScope}images/logos/icon_pwa_small.png`,
			`${defaultThemeScope}images/logos/icon_pwa_large.png`
		);
	}

	return assets;
}

/**
 * Serve cached assets first and use the network for a cache miss.
 */
function processCacheFirstRequest (event, cacheName)
{
	event.respondWith((async () => {
		const cache = await caches.open(cacheName);
		return await cache.match(event.request) || await fetchAndCacheAsset(event.request, cache);
	})());
}

/**
 * Update cached styles in the background when possible.
 */
function processStaleWhileRevalidateRequest (event, cacheName)
{
	event.respondWith((async () => {
		const cache = await caches.open(cacheName);
		const cached = await cache.match(event.request);
		const refresh = fetchAndCacheAsset(event.request, cache);

		if (cached)
		{
			event.waitUntil(refresh.catch(() => {}));
			return cached;
		}

		return refresh;
	})());
}

/**
 * Store only reusable assets. Never store HTML or a private response.
 */
async function fetchAndCacheAsset (request, cache)
{
	const response = await fetch(request);
	const type = response.headers.get('Content-Type') || '';
	const cacheControl = response.headers.get('Cache-Control') || '';

	if (response.ok && !response.redirected &&
		/^(image\/|text\/css\b|(?:text|application)\/(?:java|ecma)script\b)/i.test(type) &&
		!/(?:^|,)\s*(?:no-store|private)\b/i.test(cacheControl))
	{
		await cache.put(request, response.clone()).catch(() => {});
	}

	return response;
}

/**
 * Prunes a cache by removing the oldest items until the maximum item limit is reached.
 *
 * @param {number} maxItems - The maximum number of items to keep in the cache.
 * @param {string} cache_name - The name of the cache to prune.
 * @returns {Promise<void>} - A promise that resolves when the cache has been pruned.
 */
async function pruneCache (maxItems, cache_name)
{
	const cache = await caches.open(cache_name);
	const keys = await cache.keys();

	if (keys.length > maxItems)
	{
		const toDelete = keys.slice(0, keys.length - maxItems);
		await Promise.all(toDelete.map(key => cache.delete(key)));
	}
}

/**
 * Below is used by PUSH Notifications API.  We override the default elkServiceWorker.min.js
 * used by Push in favor of this full service worker.
 *
 * @param funcStr
 */
function runFunctionString (funcStr)
{
	if (funcStr && funcStr.trim().length > 0)
	{
		// Send structured message to main thread instead of executing arbitrary code
		if (self.client && self.client.postMessage)
		{
			self.client.postMessage(
				JSON.stringify({
					action: 'notification_callback',
					callback: funcStr,
					timestamp: Date.now()
				})
			);
		}
	}
}

/**
 * Handles the close event on a notification. It runs any specified onClose callback and sends a
 * message to the main thread to execute the close callback.
 *
 * @param notification
 */
self.onnotificationclose = ({notification}) => {
	runFunctionString(notification.data.onClose);

	/* Tell Push to execute close callback */
	if (self.client && self.client.postMessage)
	{
		self.client.postMessage(
			JSON.stringify({
				id: notification.data.id,
				action: 'close'
			})
		);
	}
};

/**
 * Handles the click event on a notification. It checks if the notification has a link and focuses an
 * existing client/browser tab with that link or opens a new window if no such client exists. It also runs any
 * specified onClick callback.
 *
 * @param event
 */
self.onnotificationclick = event => {
	let link, origin, href;

	if (
		typeof event.notification.data.link !== 'undefined' &&
		event.notification.data.link !== null
	)
	{
		origin = event.notification.data.origin;
		link = event.notification.data.link;
		href = origin.substring(0, origin.indexOf('/', 8)) + '/';

		// Removes prepending slash, as we don't need it
		if (link[0] === '/')
		{
			link = link.length > 1 ? link.substring(1, link.length) : '';
		}

		event.notification.close();

		// This looks to see if the current is already open and focuses if it is
		event.waitUntil(
			clients
				.matchAll({
					type: 'window'
				})
				.then(clientList => {
					let client, full_url;

					for (let i = 0; i < clientList.length; i++)
					{
						client = clientList[i];
						full_url = href + link;

						// Covers case where full_url might be http://example.com/john and the client URL is http://example.com/john/
						if (
							full_url[full_url.length - 1] !== '/' &&
							client.url[client.url.length - 1] === '/'
						)
						{
							full_url += '/';
						}

						if (client.url === full_url && 'focus' in client)
						{
							return client.focus();
						}
					}

					if (clients.openWindow)
					{
						return clients.openWindow('/' + link);
					}
				})
				.catch(({message}) => {
					throw new Error(
						'A ServiceWorker error occurred: ' + message
					);
				})
		);
	}

	runFunctionString(event.notification.data.onClick);
};
