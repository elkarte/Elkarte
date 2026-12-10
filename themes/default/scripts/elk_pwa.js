/*!
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 */

const elkPwa = (opt) => {
	const settings = Object.assign({swUrl: 'elkServiceWorker.js?v=2', swOpt: {}}, opt);
	const boardPath = new URL(elk_board_url).pathname;
	const scope = new URL(settings.swOpt.sw_scope || boardPath.replace(/\/?$/, '/'), location.origin);
	const workerUrl = new URL(settings.swUrl, scope);

	for (const [key, value] of Object.entries(settings.swOpt))
	{
		workerUrl.searchParams.set(key, value);
	}

	async function init ()
	{
		if (!('serviceWorker' in navigator))
		{
			return;
		}

		// Push.js can register its fallback worker itself. Use exactly the same URL and scope.
		if (typeof Push !== 'undefined')
		{
			Push.config({serviceWorker: workerUrl.href});
		}

		try
		{
			const registration = await navigator.serviceWorker.register(workerUrl.href, {scope: scope.href});
			const worker = registration.active;
			if (workerUrl.searchParams.get('pwa_enabled') === '1' && worker && worker.scriptURL === workerUrl.href)
			{
				worker.postMessage({command: 'pruneCache'});
			}
		}
		catch (error)
		{
			console.error('[Error] Service worker registration failed:', error);
		}
	}

	async function removeServiceWorker ()
	{
		if (!('serviceWorker' in navigator))
		{
			return;
		}

		try
		{
			const existing = await navigator.serviceWorker.getRegistration(scope.href);
			if (!existing || existing.scope !== scope.href || ![existing.installing, existing.waiting, existing.active]
				.some(worker => worker && new URL(worker.scriptURL).pathname === workerUrl.pathname))
			{
				// Older versions could leave page caches behind after unregistering.
				const keys = await caches.keys();
				await Promise.all(keys.filter(key => key.startsWith('elk_sw_cache_pages::')).map(key => caches.delete(key)));
				return;
			}

			// Activating the disabled worker clears ElkArte caches and stops interception in open tabs.
			workerUrl.searchParams.set('pwa_enabled', '0');
			const registration = await navigator.serviceWorker.register(workerUrl.href, {scope: scope.href});
			const worker = [registration.installing, registration.waiting, registration.active]
				.find(candidate => candidate && candidate.scriptURL === workerUrl.href);
			if (worker && await waitForActivation(worker))
			{
				await registration.unregister();
			}
		}
		catch (error)
		{
			console.error('[Error] Service worker removal failed:', error);
		}
	}

	function waitForActivation (worker)
	{
		return new Promise(resolve => {
			const checkState = () => {
				if (worker.state === 'activated' || worker.state === 'redundant')
				{
					worker.removeEventListener('statechange', checkState);
					resolve(worker.state === 'activated');
				}
			};

			worker.addEventListener('statechange', checkState);
			checkState();
		});
	}

	return {init, removeServiceWorker};
};
