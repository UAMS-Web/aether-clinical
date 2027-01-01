/**
 * Sorts the locations archive by distance from the visitor (UAMS-Web/aether-clinical#409).
 *
 * The visitor's position is read from the browser and used only here: the one request this
 * makes asks for every location that matches the filters, and carries no position.
 */

const PER_PAGE = 12;

// The location type and Region checkboxes send a list, as `type[]` or `type[0]`
const FILTER = /^(q|expertise|sort|(type|region)(\[\d*\])?)$/;

/**
 * Return the great-circle distance between two points, in kilometers.
 *
 * @param {{lat: number, lng: number}} from The first point
 * @param {{lat: number, lng: number}} to The second point
 * @returns {number} The distance
 */
export function distanceKm(from, to) {
    const radians = (degrees) => (degrees * Math.PI) / 180;
    const lat = radians(to.lat - from.lat);
    const lng = radians(to.lng - from.lng);
    const half =
        Math.sin(lat / 2) ** 2 +
        Math.cos(radians(from.lat)) * Math.cos(radians(to.lat)) * Math.sin(lng / 2) ** 2;

    return 12742 * Math.asin(Math.sqrt(half));
}

/**
 * Read a card's coordinates, or null when it has none.
 *
 * @param {{getAttribute: (name: string) => ?string}} card The card
 * @returns {?{lat: number, lng: number}} The point
 */
export function pointOf(card) {
    const lat = card.getAttribute('data-lat');
    const lng = card.getAttribute('data-lng');
    if (!lat || !lng || Number.isNaN(Number(lat)) || Number.isNaN(Number(lng))) {
        return null;
    }

    return { lat: Number(lat), lng: Number(lng) };
}

/**
 * Order cards nearest first. A card without coordinates follows every card with them, and
 * cards that tie keep the order they came in.
 *
 * @param {Array<object>} cards The cards
 * @param {{lat: number, lng: number}} position The visitor's position
 * @returns {Array<object>} A new, ordered array
 */
export function sortByDistance(cards, position) {
    const measure = (card) => {
        const point = pointOf(card);

        return point ? distanceKm(position, point) : Number.MAX_VALUE;
    };

    return cards
        .map((card) => ({ card, distance: measure(card) }))
        .sort((a, b) => a.distance - b.distance)
        .map((entry) => entry.card);
}

/**
 * Return one page of the cards, with the page number held within the pages there are.
 *
 * @param {Array<object>} cards The cards
 * @param {number} page The page asked for, from 1
 * @returns {{page: number, pages: number, cards: Array<object>}} The page
 */
export function pageOf(cards, page) {
    const pages = Math.max(1, Math.ceil(cards.length / PER_PAGE));
    const held = Math.min(Math.max(page, 1), pages);

    return { page: held, pages, cards: cards.slice((held - 1) * PER_PAGE, held * PER_PAGE) };
}

/**
 * Return the result count's text for a page of the sorted list: the range the page shows in
 * place of the one the server printed, ahead of the same total and noun.
 *
 * @param {string} text The count as it reads now, such as `1-12 of 25 Locations`
 * @param {number} page The page shown, from 1
 * @param {number} total How many cards there are
 * @returns {string} The text
 */
export function countText(text, page, total) {
    const rest = text.trim().replace(/^\d+-\d+ of /, '');
    if (total <= PER_PAGE) {
        return rest;
    }

    return `${(page - 1) * PER_PAGE + 1}-${Math.min(page * PER_PAGE, total)} of ${rest}`;
}

/**
 * Return the address that lists every location the current filters match.
 *
 * @param {string} archive The archive's address
 * @param {string} search The current query string
 * @returns {string} The address
 */
export function allUrl(archive, search) {
    const current = new URLSearchParams(search);
    const params = new URLSearchParams();
    for (const [name, value] of current) {
        if (FILTER.test(name) && value) {
            params.append(name, value);
        }
    }
    params.set('list', 'all');

    return `${archive.split('?')[0]}?${params}`;
}

/**
 * The list of every match could not be loaded, which is a different failure from having no
 * position.
 */
export class ListUnavailable extends Error {}

/**
 * Ask for the position, then for every matching card, and return the cards nearest first.
 * Nothing is requested until the browser has given a position.
 *
 * @param {object} browser What the browser provides
 * @param {object} browser.geolocation `navigator.geolocation`
 * @param {(url: string) => Promise<Array<object>>} browser.load Loads the cards at an address
 * @param {string} url The address that lists every matching location
 * @returns {Promise<Array<object>>} The ordered cards
 */
export async function nearestFirst({ geolocation, load }, url) {
    const { coords } = await new Promise((resolve, reject) => {
        geolocation.getCurrentPosition(resolve, reject, { maximumAge: 300000, timeout: 20000 });
    });
    let cards;
    try {
        cards = await load(url);
    } catch (error) {
        throw new ListUnavailable('The list of every location did not load', { cause: error });
    }
    // A page that answers with no cards is not the list, so keep the one that is shown
    if (cards.length === 0) {
        throw new ListUnavailable('The list of every location came back empty');
    }

    return sortByDistance(cards, { lat: coords.latitude, lng: coords.longitude });
}

/**
 * Load the cards of the archive page at an address.
 *
 * @param {string} url The address
 * @returns {Promise<Array<Element>>} The cards
 */
async function loadCards(url) {
    const response = await fetch(url, { headers: { Accept: 'text/html' } });
    if (!response.ok) {
        throw new Error(`The locations list answered ${response.status}`);
    }
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');

    return [...page.querySelectorAll('[data-locations-results] .card-list > .item')];
}

/**
 * Show one page of the ordered cards, with its own Previous and Next buttons.
 *
 * @param {Element} results The results region
 * @param {Array<Element>} cards The ordered cards
 * @param {number} number The page
 * @param {Element} status Where a change is announced
 */
function show(results, cards, number, status) {
    const { page, pages, cards: visible } = pageOf(cards, number);
    const list = results.querySelector('.card-list');
    list.replaceChildren(...visible.map((card) => document.importNode(card, true)));

    let nav = results.querySelector('.locations-pagination');
    nav?.remove();
    if (pages > 1) {
        nav = document.createElement('nav');
        nav.className = 'locations-pagination';
        nav.setAttribute('aria-label', 'Locations pagination');
        const button = (label, target) => {
            const control = document.createElement('button');
            control.type = 'button';
            control.className = 'btn btn-outline-primary';
            control.textContent = label;
            control.disabled = target < 1 || target > pages;
            control.addEventListener('click', () => {
                show(results, cards, target, status);
                // The pressed button is rebuilt, so put focus at the start of the new page
                list.querySelector('a, button')?.focus();
            });

            return control;
        };
        const position = document.createElement('span');
        position.textContent = ` Page ${page} of ${pages} `;
        nav.append(button('Previous', page - 1), position, button('Next', page + 1));
        results.append(nav);
    }

    const count = results.querySelector('.locations-result-count');
    if (count) {
        count.textContent = countText(count.textContent, page, cards.length);
    }

    status.textContent = `Sorted by distance, nearest first. Page ${page} of ${pages}.`;

    // Give the new cards' directions links the platform's maps app, as the first cards have
    const directions = document.querySelector('script[src*="aether-map-embeds"][src*="directions"]');
    if (directions) {
        import(directions.src)
            .then((module) => module.rewriteLinks(list, module.detectPlatform(navigator)))
            .catch(() => {});
    }
}

/**
 * Wire the sort button, which stays hidden where the browser cannot give a position.
 *
 * The list updates in place when a reader changes a filter, so the button and the results are
 * looked up when they are used rather than once.
 */
export function start() {
    if (!navigator.geolocation) {
        return;
    }

    const reveal = () => {
        const button = document.querySelector('[data-locations-distance]');
        if (button) {
            button.hidden = false;
        }
    };
    reveal();
    document.addEventListener('aether-clinical:list-updated', reveal);

    let busy = false;
    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-locations-distance]');
        const results = document.querySelector('[data-locations-results]');
        const status = document.querySelector('[data-locations-distance-status]');
        if (!button || !results || !status || busy) {
            return;
        }
        // `aria-disabled` rather than `disabled`, which would drop keyboard focus from the button
        busy = true;
        button.setAttribute('aria-disabled', 'true');
        status.textContent = 'Finding your location.';
        const asked = window.location.search;
        try {
            const url = allUrl(button.dataset.archive, asked);
            const cards = await nearestFirst({ geolocation: navigator.geolocation, load: loadCards }, url);
            // A filter chosen in the meantime has its own list, which these cards do not match
            if (window.location.search === asked) {
                show(results, cards, 1, status);
            }
        } catch (error) {
            status.textContent =
                error instanceof ListUnavailable
                    ? 'The locations could not be sorted just now, so the list keeps its order.'
                    : 'Your location is not available, so the list keeps its order.';
        }
        busy = false;
        button.removeAttribute('aria-disabled');
    });
}

if (typeof document !== 'undefined') {
    start();
}
