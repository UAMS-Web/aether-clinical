import { afterEach, describe, expect, it, vi } from 'vitest';
import { allUrl, countText, ListUnavailable, nearestFirst, pageOf, pointOf, sortByDistance, start } from '../../resources/frontend/locations-distance.js';

const card = (name, lat, lng) => ({
    name,
    getAttribute: (attribute) => ({ 'data-lat': lat, 'data-lng': lng })[attribute] ?? null,
});

const littleRock = card('Little Rock', '34.7465', '-92.2896');
const fayetteville = card('Fayetteville', '36.0626', '-94.1574');
const jonesboro = card('Jonesboro', '35.8423', '-90.7043');
const nowhere = card('No coordinates');
const elsewhere = card('Also none', '', '');

const names = (cards) => cards.map((entry) => entry.name);

const given = (latitude, longitude) => ({
    getCurrentPosition: (resolve) => resolve({ coords: { latitude, longitude } }),
});

describe('sortByDistance', () => {
    it('puts the nearest first and the cards without coordinates last, in their order', () => {
        const sorted = sortByDistance([nowhere, fayetteville, elsewhere, jonesboro, littleRock], {
            lat: 34.75,
            lng: -92.29,
        });

        expect(names(sorted)).toEqual(['Little Rock', 'Jonesboro', 'Fayetteville', 'No coordinates', 'Also none']);
    });

    it('reads no point from a value that is not a number', () => {
        expect(pointOf(card('bad', 'north', '-92'))).toBeNull();
    });
});

describe('pageOf', () => {
    const cards = Array.from({ length: 25 }, (_, index) => index);

    it('returns twelve to a page and holds the page within range', () => {
        expect(pageOf(cards, 2)).toEqual({ page: 2, pages: 3, cards: cards.slice(12, 24) });
        expect(pageOf(cards, 9).cards).toEqual([24]);
        expect(pageOf([], 0)).toEqual({ page: 1, pages: 1, cards: [] });
    });
});

describe('countText', () => {
    it('gives the range of the page shown ahead of the same total', () => {
        expect(countText(' 13-24 of 25 Locations ', 1, 25)).toBe('1-12 of 25 Locations');
        expect(countText('25 Locations', 3, 25)).toBe('25-25 of 25 Locations');
        expect(countText('7 Locations', 1, 7)).toBe('7 Locations');
    });
});

describe('allUrl', () => {
    it('keeps the filters and sort, and drops the page and anything else', () => {
        expect(allUrl('/location?page=2', '?q=eye&region=&type=clinic&sort=title_desc&page=2&utm=x')).toBe(
            '/location?q=eye&type=clinic&sort=title_desc&list=all',
        );
    });

    it('keeps every checked box and the area of expertise', () => {
        const url = allUrl('/location', '?type%5B%5D=clinic&type%5B%5D=hospital&region%5B1%5D=central&expertise=heart');

        expect([...new URLSearchParams(url.split('?')[1])]).toEqual([
            ['type[]', 'clinic'],
            ['type[]', 'hospital'],
            ['region[1]', 'central'],
            ['expertise', 'heart'],
            ['list', 'all'],
        ]);
    });
});

describe('nearestFirst', () => {
    it('loads every card from an address without the position, and orders them', async () => {
        const load = vi.fn(async () => [fayetteville, littleRock]);

        const cards = await nearestFirst({ geolocation: given(34.75, -92.29), load }, '/location?list=all');

        expect(names(cards)).toEqual(['Little Rock', 'Fayetteville']);
        expect(load.mock.calls).toEqual([['/location?list=all']]);
    });

    it.each([
        ['fails', async () => Promise.reject(new Error('503'))],
        ['comes back empty', async () => []],
    ])('says the list is unavailable when it %s', async (_, load) => {
        const geolocation = given(34.75, -92.29);

        await expect(nearestFirst({ geolocation, load }, '/location?list=all')).rejects.toBeInstanceOf(ListUnavailable);
    });

    it('requests nothing without a position', async () => {
        const load = vi.fn();
        const geolocation = { getCurrentPosition: (resolve, reject) => reject(new Error('denied')) };

        await expect(nearestFirst({ geolocation, load }, '/location?list=all')).rejects.toThrow('denied');
        expect(load).not.toHaveBeenCalled();
    });
});

describe('start', () => {
    afterEach(() => vi.unstubAllGlobals());

    it('leaves the list alone when another filter was chosen while the cards loaded', async () => {
        const listeners = {};
        const replaceChildren = vi.fn();
        const results = { querySelector: () => ({ replaceChildren }), append: () => {} };
        const button = { dataset: { archive: '/location' }, setAttribute: vi.fn(), removeAttribute: vi.fn() };
        const location = { search: '' };
        vi.stubGlobal('document', {
            querySelector: (selector) =>
                ({ '[data-locations-distance]': button, '[data-locations-results]': results })[selector] ?? { textContent: '' },
            addEventListener: (type, listener) => {
                listeners[type] = listener;
            },
        });
        vi.stubGlobal('window', { location });
        vi.stubGlobal('navigator', { geolocation: given(34.75, -92.29) });
        vi.stubGlobal('fetch', async () => {
            location.search = '?region=central-arkansas';

            return { ok: true, text: async () => '' };
        });
        vi.stubGlobal(
            'DOMParser',
            class {
                parseFromString() {
                    return { querySelectorAll: () => [littleRock] };
                }
            },
        );
        start();

        await listeners.click({ target: { closest: () => button } });

        expect(replaceChildren).not.toHaveBeenCalled();
        expect(button.removeAttribute).toHaveBeenCalledWith('aria-disabled');
    });
});

