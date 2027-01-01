/**
 * Updates the provider, location and clinical resource lists in place when a reader filters,
 * sorts or changes page (UAMS-Web/aether-clinical#500).
 *
 * The server does not change: this asks for the address the form or link already leads to and
 * copies the filter form and the results out of the answer. The nodes already on the page are
 * changed rather than replaced, so the control in use keeps focus and the result count is
 * announced. Anything that goes wrong opens the address the ordinary way.
 */

/** Dispatched on the list once it shows another address, for the site to report the choice. */
export const UPDATED_EVENT = 'aether-clinical:list-updated';

const TIMEOUT = 60000;

/**
 * Return the address the browser would open for a submitted `GET` form.
 *
 * @param {string} action The form's action
 * @param {Iterable<[string, string]>} fields The form's fields, in order
 * @returns {string} The address
 */
export function submittedUrl(action, fields) {
    const url = new URL(action);
    url.search = new URLSearchParams([...fields]).toString();
    url.hash = '';

    return url.href;
}

/**
 * Whether a click on a link leads to another view of the list that is shown, and is an
 * ordinary click rather than one that asks for a tab, a window or a download.
 *
 * @param {object} event The click
 * @param {?object} link The link clicked, if any
 * @param {{origin: string, pathname: string}} location Where the list is
 * @returns {boolean} Whether to update in place
 */
export function opensInPlace(event, link, location) {
    if (!link || event.defaultPrevented || event.button !== 0) {
        return false;
    }
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return false;
    }
    if (link.target || link.hasAttribute('download')) {
        return false;
    }
    const url = new URL(link.href);

    return url.origin === location.origin && url.pathname === location.pathname && !url.hash;
}

/**
 * Ask for addresses and show them, where only the last one asked for is shown.
 *
 * @param {object} steps What the page provides
 * @param {(url: string, signal: AbortSignal) => Promise<*>} steps.load Loads an address
 * @param {(page: *, url: string, context: *) => boolean} steps.render Shows it; false when it
 *   is not the list
 * @param {(url: string) => void} steps.navigate Opens an address the ordinary way
 * @param {(loading: boolean) => void} steps.busy Shows or hides the loading state
 * @returns {(url: string, context: *) => Promise<void>} Shows one address
 */
export function createUpdater({ load, render, navigate, busy }) {
    let latest = 0;
    let request = null;

    return async (url, context) => {
        const turn = ++latest;
        request?.abort();
        request = new AbortController();
        busy(true);

        try {
            const page = await load(url, AbortSignal.any([request.signal, AbortSignal.timeout(TIMEOUT)]));
            if (turn !== latest) {
                return;
            }
            busy(false);
            if (!render(page, url, context)) {
                navigate(url);
            }
        } catch {
            // A request a later choice replaced fails too, and is no failure
            if (turn === latest) {
                busy(false);
                navigate(url);
            }
        }
    };
}

/**
 * What a form control holds: its tick for a checkbox or radio button, otherwise its value.
 *
 * @param {object} control The control
 * @returns {boolean|string} The state
 */
export function stateOf(control) {
    return control.type === 'checkbox' || control.type === 'radio' ? control.checked : control.value;
}

/**
 * What tells one element from its siblings: its own id or the first id inside it, and for a
 * list item or a link where it leads. Without the address, removing one chosen filter would
 * turn its link, which holds focus, into the link that removes another.
 *
 * @param {object} node The node
 * @returns {string} The key, or ''
 */
function keyOf(node) {
    if (node.nodeType !== 1) {
        return '';
    }
    const id = node.id || node.querySelector('[id]')?.id;
    if (id) {
        return id;
    }
    // A row or card for another entry is a new element, so no photo shows beside another's name
    const entry = node.classList.contains('item') || node.classList.contains('item-container');
    if (!entry && node.nodeName !== 'LI' && node.nodeName !== 'A') {
        return '';
    }

    return (node.nodeName === 'A' ? node : node.querySelector('a'))?.getAttribute('href') ?? '';
}

/**
 * Change a node on the page into the node the server sent.
 *
 * A control the reader has changed since the request was made keeps what they chose.
 *
 * @param {object} node The node on the page
 * @param {object} next The server's node, of the same name
 * @param {Map<object, boolean|string>} before What each control held when the request was made
 */
export function syncNode(node, next, before) {
    if (node.nodeType !== 1) {
        if (node.nodeValue !== next.nodeValue) {
            node.nodeValue = next.nodeValue;
        }

        return;
    }

    // A page read by script parses `noscript` differently from the page shown
    if (node.nodeName === 'NOSCRIPT') {
        return;
    }

    const edited = before.has(node) && stateOf(node) !== before.get(node);
    const chosen = edited ? stateOf(node) : null;

    for (const { name } of [...node.attributes]) {
        if (!next.hasAttribute(name)) {
            node.removeAttribute(name);
        }
    }
    for (const { name, value } of [...next.attributes]) {
        if (node.getAttribute(name) !== value) {
            node.setAttribute(name, value);
        }
    }

    if (node.nodeName !== 'TEXTAREA') {
        syncChildren(node, next, before);
    }

    if (node.nodeName === 'INPUT') {
        if (node.type === 'checkbox' || node.type === 'radio') {
            node.checked = edited ? chosen : next.hasAttribute('checked');
        } else {
            const value = edited ? chosen : (next.getAttribute('value') ?? '');
            if (node.value !== value) {
                node.value = value;
            }
        }
    } else if (node.nodeName === 'SELECT') {
        if (edited) {
            node.value = chosen;
        } else {
            const selected = [...node.options].findIndex((option) => option.hasAttribute('selected'));
            node.selectedIndex = Math.max(selected, 0);
        }
    }
}

/**
 * Change the children of a node on the page into those of the server's node.
 *
 * @param {object} node The node on the page
 * @param {object} next The server's node
 * @param {Map<object, boolean|string>} before What each control held when the request was made
 */
export function syncChildren(node, next, before) {
    const wanted = [...next.childNodes];

    wanted.forEach((child, index) => {
        const key = keyOf(child);
        let match = null;
        for (let at = index; at < node.childNodes.length && !match; at++) {
            const candidate = node.childNodes[at];
            if (candidate.nodeName === child.nodeName && keyOf(candidate) === key) {
                match = candidate;
            }
        }

        const current = node.childNodes[index] ?? null;
        if (!match) {
            node.insertBefore(node.ownerDocument.importNode(child, true), current);

            return;
        }
        if (match !== current) {
            node.insertBefore(match, current);
        }
        syncNode(match, child, before);
    });

    while (node.childNodes.length > wanted.length) {
        node.removeChild(node.childNodes[wanted.length]);
    }
}

/**
 * Find the parts of a list that change with the address.
 *
 * @param {Document} page The page to look in
 * @returns {?{list: Element, form: HTMLFormElement, results: Element}} The parts, or null
 */
function partsOf(page) {
    const list = page.querySelector('[data-clinical-list]');
    const form = list?.querySelector('.filter-col form');
    const results = list?.querySelector('[data-clinical-results]');

    return list && form && results ? { list, form, results } : null;
}

/**
 * Update the page's list in place, where it has one.
 */
export function start() {
    const parts = partsOf(document);
    if (!parts) {
        return;
    }
    const { list, form, results } = parts;

    // The view last asked for, which may still be loading
    const view = (url) => {
        const { pathname, search } = new URL(url);

        return pathname + search;
    };
    let wanted = view(window.location.href);
    // The view at the address, which is the earlier one while another loads
    let address = wanted;

    const focusResults = () => {
        const heading = results.querySelector('h2');
        heading?.setAttribute('tabindex', '-1');
        heading?.focus();
    };

    const update = createUpdater({
        async load(url, signal) {
            const response = await fetch(url, { headers: { Accept: 'text/html' }, signal });
            if (!response.ok) {
                throw new Error(`The list answered ${response.status}`);
            }

            return new DOMParser().parseFromString(await response.text(), 'text/html');
        },
        render(page, url, context) {
            const next = partsOf(page);
            if (!next) {
                return false;
            }
            // Where the reader is now: focus they have since moved elsewhere is left there
            const active = document.activeElement;
            const stayed = active === context.focused || active === document.body;

            syncNode(form, next.form, context.before);
            syncNode(results, next.results, context.before);

            if (context.push) {
                // Asking again for the same address adds no step to go back through
                const method = url === window.location.href ? 'replaceState' : 'pushState';
                window.history[method](null, '', url);
                address = view(url);
            }

            if (context.toResults && stayed) {
                focusResults();
            } else if (stayed && context.focused && context.focused !== document.body) {
                // The heading takes focus only while it has the `tabindex` the server does not send
                const heading = context.focused === results.querySelector('h2');
                if (heading || !context.focused.isConnected || context.focused.disabled) {
                    focusResults();
                } else if (document.activeElement !== context.focused) {
                    context.focused.focus();
                }
            }

            // The directions links of new location cards open the platform's maps app, as the first ones do
            const directions = document.querySelector('script[src*="aether-map-embeds"][src*="directions"]');
            if (directions) {
                import(directions.src)
                    .then((module) => module.rewriteLinks(results, module.detectPlatform(navigator)))
                    .catch(() => {});
            }

            list.dispatchEvent(new CustomEvent(UPDATED_EVENT, { bubbles: true, detail: { url } }));

            return true;
        },
        navigate: (url) => window.location.assign(url),
        busy(loading) {
            results.setAttribute('aria-busy', loading ? 'true' : 'false');
            results.style.opacity = loading ? '0.6' : '';
            const notice = results.querySelector('[data-clinical-loading]');
            if (notice) {
                notice.hidden = !loading;
            }
        },
    });

    const show = (url, { push = true, toResults = false } = {}) => {
        const controls = [...form.elements].filter((control) => control.matches('input, select'));
        wanted = view(url);
        update(url, {
            push,
            toResults,
            focused: document.activeElement,
            before: new Map(controls.map((control) => [control, stateOf(control)])),
        });
    };

    list.addEventListener('submit', (event) => {
        if (event.target !== form || event.defaultPrevented) {
            return;
        }
        event.preventDefault();
        show(submittedUrl(form.action, new FormData(form)));
    });

    list.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!opensInPlace(event, link, window.location)) {
            return;
        }
        event.preventDefault();
        show(link.href, { toResults: Boolean(link.closest('[class$="-pagination"]')) });
    });

    window.addEventListener('popstate', () => {
        // Moving between fragments of the same view changes nothing, and ends no request
        const moved = view(window.location.href) !== address;
        address = view(window.location.href);
        if (moved && address !== wanted) {
            show(window.location.href, { push: false });
        }
    });
}

if (typeof document !== 'undefined') {
    start();
}
