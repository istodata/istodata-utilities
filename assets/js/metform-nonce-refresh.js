(function (settings) {
    const fetchOriginal = window.fetch.bind(window);
    const insertEndpoint = new URL(settings.insertUrl, window.location.origin);
    const routeParameter = 'rest_route';
    const routePrefix = insertEndpoint.searchParams.get(routeParameter);

    function isMetFormInsert(resource, options) {
        if (typeof resource !== 'string' || !options
            || options.method !== 'POST' || !(options.body instanceof FormData)) {
            return false;
        }

        let url;
        try {
            url = new URL(resource, window.location.href);
        } catch {
            return false;
        }
        if (url.origin !== window.location.origin) {
            return false;
        }

        const route = routePrefix ? url.searchParams.get(routeParameter) : url.pathname;
        const prefix = routePrefix || insertEndpoint.pathname;
        return Boolean(route && route.startsWith(prefix) && /^\d+\/?$/.test(route.slice(prefix.length))
            && (!routePrefix || url.pathname === insertEndpoint.pathname));
    }

    async function sendMetForm(resource, options) {
        let nonces;
        try {
            const response = await fetchOriginal(settings.refreshUrl, {
                cache: 'no-store',
                credentials: 'same-origin',
                signal: options.signal,
            });
            const result = await response.json();
            if (!response.ok || !result.success || !result.data) {
                throw new Error('MetForm nonce refresh failed');
            }
            if (result.data.enabled === false) {
                return fetchOriginal(resource, options);
            }
            if (!result.data.formNonce || !result.data.restNonce) {
                throw new Error('MetForm nonce refresh failed');
            }
            nonces = result.data;
        } catch (error) {
            if (options.signal?.aborted) {
                throw error;
            }
            return new Response(JSON.stringify({
                status: 0,
                failure_type: 'security',
                error: [settings.error],
                message: settings.error,
            }), { status: 503, headers: { 'Content-Type': 'application/json' } });
        }

        const headers = new Headers(options.headers);
        headers.set('X-WP-Nonce', nonces.restNonce);
        options.body.set('form_nonce', nonces.formNonce);
        return fetchOriginal(resource, { ...options, headers });
    }

    window.fetch = function (resource, options) {
        if (isMetFormInsert(resource, options)) {
            return sendMetForm(resource, options);
        }
        return fetchOriginal(resource, options);
    };
})
