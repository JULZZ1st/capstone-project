export const initializeSecurityActivityFilters = (document, window) => {
    const form = document.querySelector('[data-activity-filter-form]');
    const results = document.querySelector('[data-activity-results]');
    const loading = document.querySelector('[data-activity-loading]');
    const errorMessage = document.querySelector('[data-activity-error]');

    if (!form || !results || !loading || !errorMessage) return;

    let activeRequest = null;
    let inputTimer = null;
    let liveSearchHistoryEntry = false;

    const clearInputTimer = () => {
        if (inputTimer !== null) {
            window.clearTimeout(inputTimer);
            inputTimer = null;
        }
    };

    const pageEndpoint = () => {
        const url = new URL(window.location.href);
        url.search = '';
        url.hash = '';
        return url;
    };

    const urlFromForm = () => {
        const url = pageEndpoint();
        const parameters = new window.URLSearchParams(new window.FormData(form));

        for (const [name, value] of parameters) {
            if (value === '') {
                url.searchParams.delete(name);
            } else {
                url.searchParams.set(name, value);
            }
        }

        return url;
    };

    const syncForm = (url) => {
        const action = form.querySelector('[name="action"]');
        if (action) {
            action.value = url.searchParams.get('action') || '';
            action.dispatchEvent(new window.Event('custom-select-refresh', { bubbles: true }));
        }

        const search = form.querySelector('[name="search"]');
        if (search) search.value = url.searchParams.get('search') || '';

        for (const name of ['date_from', 'date_to']) {
            const input = form.querySelector(`[name="${name}"]`);
            if (input) input.value = url.searchParams.get(name) || '';
        }

        const clearButton = form.querySelector('[data-activity-clear]');
        if (clearButton) {
            clearButton.hidden = !url.searchParams.get('action') && !url.searchParams.get('search') && !url.searchParams.get('date_from') && !url.searchParams.get('date_to');
        }
    };

    const updateHistory = (url, mode) => {
        if (url.href === window.location.href || mode === 'none') return;

        const state = window.history.state && typeof window.history.state === 'object'
            ? window.history.state
            : {};
        const nextState = { ...state, securityActivityFilters: true };

        if (mode === 'replace') {
            window.history.replaceState(nextState, '', url.href);
        } else {
            window.history.pushState(nextState, '', url.href);
        }
    };

    const setBusy = (busy) => {
        results.setAttribute('aria-busy', busy ? 'true' : 'false');
        loading.hidden = !busy;
    };

    const responseError = (message, response, responseType) => {
        const error = new Error(message);
        error.status = response.status;
        error.responseType = responseType;
        return error;
    };

    const requestError = (response, payload, responseType) => {
        let message;

        if (response.status === 401) {
            message = 'Your session has expired. Sign in again to continue.';
        } else if (response.status === 403) {
            message = 'You are not authorized to view these activity records.';
        } else if (response.status === 419) {
            message = 'Your session has expired. Refresh the page and try again.';
        } else if (response.status === 422) {
            const validationMessages = Object.values(payload?.errors || {}).flat();
            message = validationMessages.join(' ') || payload?.message || 'Check the filter values and try again.';
        } else if (response.status >= 500) {
            message = `The activity records could not be loaded due to a server error (HTTP ${response.status}). Please try again later.`;
        } else {
            message = `The activity request failed (HTTP ${response.status}). Please try again.`;
        }

        return responseError(message, response, responseType);
    };

    const logRequestFailure = (error, endpoint) => {
        window.console?.error?.('[Security Activity Trail] Update failed', {
            path: endpoint.pathname,
            status: error.status ?? null,
            responseType: error.responseType ?? null,
            errorType: error.name,
        });
    };

    const fetchResults = async (url, historyMode) => {
        const endpoint = pageEndpoint();
        if (url.origin !== endpoint.origin || url.pathname !== endpoint.pathname) return false;

        activeRequest?.abort();
        const request = new window.AbortController();
        activeRequest = request;
        errorMessage.hidden = true;
        setBusy(true);

        const scrollX = window.scrollX;
        const scrollY = window.scrollY;

        try {
            const response = await window.fetch(url.href, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: request.signal,
            });
            const contentType = response.headers.get('content-type') || '';
            const responseType = contentType.includes('json') ? 'json' : 'html';
            const responseBody = await response.text();
            let payload = null;
            let activityHtml = null;

            if (responseType === 'json') {
                try {
                    payload = JSON.parse(responseBody);
                } catch {
                    throw responseError(
                        `The server returned invalid JSON (HTTP ${response.status}). Please try again.`,
                        response,
                        responseType,
                    );
                }

                if (!response.ok) throw requestError(response, payload, responseType);
                if (typeof payload?.html === 'string') activityHtml = payload.html;
            } else if (!response.ok) {
                throw requestError(response, null, responseType);
            } else {
                const isFullDocument = /<!doctype\s+html|<html[\s>]/i.test(responseBody);
                if (isFullDocument) {
                    const parsedPage = new window.DOMParser().parseFromString(responseBody, 'text/html');
                    activityHtml = parsedPage.querySelector('[data-activity-results]')?.innerHTML ?? null;
                    if (activityHtml === null) {
                        throw responseError(
                            'The server returned a full page instead of activity results. Your session may have expired; sign in again.',
                            response,
                            responseType,
                        );
                    }
                } else if (responseBody.trim() !== '') {
                    activityHtml = responseBody;
                }
            }

            if (typeof activityHtml !== 'string') {
                const error = requestError(response, payload, responseType);
                if (response.ok) {
                    error.message = `The server returned an unexpected response (HTTP ${response.status}). Please try again.`;
                }
                throw error;
            }

            if (!response.ok) throw requestError(response, payload, responseType);

            results.innerHTML = activityHtml;
            syncForm(url);
            updateHistory(url, historyMode);
            window.scrollTo(scrollX, scrollY);

            return true;
        } catch (error) {
            if (error.name === 'AbortError') return false;
            logRequestFailure(error, endpoint);
            errorMessage.textContent = error.message || 'Unable to update activity records. Please try again.';
            errorMessage.hidden = false;

            return false;
        } finally {
            if (activeRequest === request) {
                activeRequest = null;
                setBusy(false);
            }
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        clearInputTimer();
        liveSearchHistoryEntry = false;
        fetchResults(urlFromForm(), 'push');
    });

    form.addEventListener('change', (event) => {
        if (
            !event.target.matches('[data-security-action-filter]')
            && !event.target.matches('[data-security-date-filter]')
        ) return;
        clearInputTimer();
        liveSearchHistoryEntry = false;
        fetchResults(urlFromForm(), 'push');
    });

    form.addEventListener('input', (event) => {
        if (!event.target.matches('[name="search"]')) return;

        clearInputTimer();
        inputTimer = window.setTimeout(async () => {
            inputTimer = null;
            const historyMode = liveSearchHistoryEntry ? 'replace' : 'push';
            const succeeded = await fetchResults(urlFromForm(), historyMode);
            if (succeeded) liveSearchHistoryEntry = true;
        }, 350);
    });

    form.addEventListener('click', (event) => {
        const clearButton = event.target.closest('[data-activity-clear]');
        if (!clearButton) return;

        event.preventDefault();
        clearInputTimer();
        liveSearchHistoryEntry = false;
        const url = new URL(window.location.href);
        url.searchParams.delete('action');
        url.searchParams.delete('search');
        url.searchParams.delete('date_from');
        url.searchParams.delete('date_to');
        url.searchParams.delete('page');
        fetchResults(url, 'push');
    });

    results.addEventListener('click', (event) => {
        const link = event.target.closest('[data-activity-pagination] a[href]');
        if (!link) return;

        const linkUrl = new URL(link.href, window.location.href);
        const endpoint = pageEndpoint();
        const formEndpoint = new URL(form.action, window.location.href);
        const allowedOrigins = [endpoint.origin, formEndpoint.origin];
        const allowedPaths = [endpoint.pathname, formEndpoint.pathname];
        if (!allowedOrigins.includes(linkUrl.origin) || !allowedPaths.includes(linkUrl.pathname)) return;

        event.preventDefault();
        clearInputTimer();
        liveSearchHistoryEntry = false;
        const url = new URL(endpoint.href);
        url.search = linkUrl.search;
        fetchResults(url, 'push');
    });

    window.addEventListener('popstate', () => {
        clearInputTimer();
        liveSearchHistoryEntry = false;
        fetchResults(new URL(window.location.href), 'none');
    });
};
