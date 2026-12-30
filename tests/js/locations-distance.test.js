import { describe, expect, it, vi } from 'vitest';
import { allUrl, nearestFirst, pageOf, pointOf, sortByDistance } from '../../resources/frontend/locations-distance.js';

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

describe('allUrl', () => {
    it('keeps the filters and sort, and drops the page and anything else', () => {
        expect(allUrl('/location?page=2', '?q=eye&region=&type=clinic&sort=title_desc&page=2&utm=x')).toBe(
            '/location?q=eye&type=clinic&sort=title_desc&list=all',
        );
    });
});

describe('nearestFirst', () => {
    it('loads every card from an address without the position, and orders them', async () => {
        const load = vi.fn(async () => [fayetteville, littleRock]);

        const cards = await nearestFirst({ geolocation: given(34.75, -92.29), load }, '/location?list=all');

        expect(names(cards)).toEqual(['Little Rock', 'Fayetteville']);
        expect(load.mock.calls).toEqual([['/location?list=all']]);
    });

    it('requests nothing without a position', async () => {
        const load = vi.fn();
        const geolocation = { getCurrentPosition: (resolve, reject) => reject(new Error('denied')) };

        await expect(nearestFirst({ geolocation, load }, '/location?list=all')).rejects.toThrow('denied');
        expect(load).not.toHaveBeenCalled();
    });
});
