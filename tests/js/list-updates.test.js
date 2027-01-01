import { describe, expect, it, vi } from 'vitest';
import { createUpdater, opensInPlace, submittedUrl, syncNode } from '../../resources/frontend/list-updates.js';

/**
 * A stand-in for the parts of the DOM the sync uses.
 */
class Node {
    constructor(nodeName, attributes = {}, children = [], text = '') {
        this.nodeName = nodeName;
        this.nodeType = nodeName === '#text' ? 3 : 1;
        this.nodeValue = text;
        this.held = new Map(Object.entries(attributes));
        this.childNodes = [];
        children.forEach((child) => this.insertBefore(child, null));
        this.checked = this.held.has('checked');
        this.value = this.held.get('value') ?? '';
        this.selectedIndex = 0;
        this.ownerDocument = { importNode: (node) => node.copy() };
    }

    get id() {
        return this.held.get('id') ?? '';
    }

    get type() {
        return this.held.get('type') ?? '';
    }

    get classList() {
        return { contains: (name) => (this.held.get('class') ?? '').split(' ').includes(name) };
    }

    get options() {
        return this.childNodes;
    }

    get attributes() {
        return [...this.held].map(([name, value]) => ({ name, value }));
    }

    hasAttribute(name) {
        return this.held.has(name);
    }

    getAttribute(name) {
        return this.held.get(name) ?? null;
    }

    setAttribute(name, value) {
        this.held.set(name, value);
    }

    removeAttribute(name) {
        this.held.delete(name);
    }

    insertBefore(child, before) {
        const from = this.childNodes.indexOf(child);
        if (from >= 0) {
            this.childNodes.splice(from, 1);
        }
        const at = before ? this.childNodes.indexOf(before) : this.childNodes.length;
        this.childNodes.splice(at, 0, child);
    }

    removeChild(child) {
        this.childNodes.splice(this.childNodes.indexOf(child), 1);
    }

    descendants() {
        return this.childNodes.flatMap((child) => [child, ...child.descendants()]);
    }

    querySelector(selector) {
        const matches = selector === '[id]' ? (node) => node.id : (node) => node.nodeName === 'A';

        return this.descendants().find(matches) ?? null;
    }

    copy() {
        return new Node(
            this.nodeName,
            Object.fromEntries(this.held),
            this.childNodes.map((child) => child.copy()),
            this.nodeValue,
        );
    }
}

const element = (name, attributes, ...children) => new Node(name, attributes, children);
const text = (value) => new Node('#text', {}, [], value);

const chip = (label, href) =>
    element('LI', {}, text(label), element('A', { href }, text('x')));

describe('syncNode', () => {
    it('changes the text and keeps the element that is announced', () => {
        const status = element('DIV', { role: 'status' }, element('SPAN', {}, text('25 Locations')));
        const span = status.childNodes[0];

        syncNode(status, element('DIV', { role: 'status' }, element('SPAN', {}, text('3 Locations'))), new Map());

        expect(status.childNodes[0]).toBe(span);
        expect(span.childNodes[0].nodeValue).toBe('3 Locations');
    });

    it('keeps the link that stays when another chosen filter is removed', () => {
        const list = element('UL', {}, chip('Clinic', '?region=a'), chip('Central', '?type=b'));
        const [first, second] = list.childNodes;

        syncNode(list, element('UL', {}, chip('Central', '?type=b')), new Map());

        expect(list.childNodes).toEqual([second]);
        expect(list.childNodes).not.toContain(first);
    });

    it('draws a row for another entry as a new element', () => {
        const row = (href) =>
            element('DIV', { class: 'col-12 item-container' }, element('A', { href }, element('IMG', { src: `${href}.jpg` })));
        const rows = element('DIV', {}, row('/one'));
        const shown = rows.childNodes[0];

        syncNode(rows, element('DIV', {}, row('/two')), new Map());

        expect(rows.childNodes).toHaveLength(1);
        expect(rows.childNodes[0]).not.toBe(shown);
        expect(rows.childNodes[0].childNodes[0].getAttribute('href')).toBe('/two');
    });

    it('keeps the checkbox in place while an option before it disappears', () => {
        const option = (id) => element('DIV', { class: 'form-check' }, element('INPUT', { id, type: 'checkbox' }));
        const group = element('FIELDSET', {}, option('a'), option('b'));
        const kept = group.childNodes[1];

        syncNode(group, element('FIELDSET', {}, option('b')), new Map());

        expect(group.childNodes).toEqual([kept]);
    });

    it('takes what the server says for a control the reader has left alone', () => {
        const box = element('INPUT', { type: 'checkbox', checked: '' });
        const search = element('INPUT', { type: 'search', value: 'eye' });
        search.value = 'eye';
        const before = new Map([
            [box, true],
            [search, 'eye'],
        ]);

        syncNode(box, element('INPUT', { type: 'checkbox' }), before);
        syncNode(search, element('INPUT', { type: 'search', value: '' }), before);

        expect(box.checked).toBe(false);
        expect(search.value).toBe('');
    });

    it('keeps what the reader chose after the request was made', () => {
        const box = element('INPUT', { type: 'checkbox' });
        const search = element('INPUT', { type: 'search', value: 'eye' });
        const before = new Map([
            [box, false],
            [search, 'eye'],
        ]);
        box.checked = true;
        search.value = 'eyes';

        syncNode(box, element('INPUT', { type: 'checkbox' }), before);
        syncNode(search, element('INPUT', { type: 'search', value: 'eye' }), before);

        expect(box.checked).toBe(true);
        expect(search.value).toBe('eyes');
    });

    it('selects the option the server marks, or the first where it marks none', () => {
        const select = (marked) =>
            element(
                'SELECT',
                {},
                ...['', 'a', 'b'].map((value) =>
                    element('OPTION', value === marked ? { value, selected: '' } : { value }),
                ),
            );
        const shown = select('b');

        syncNode(shown, select('a'), new Map());
        expect(shown.selectedIndex).toBe(1);

        syncNode(shown, select(null), new Map());
        expect(shown.selectedIndex).toBe(0);
    });
});

describe('opensInPlace', () => {
    const here = { origin: 'https://example.test', pathname: '/providers' };
    const link = (href, extra = {}) => ({ href, target: '', hasAttribute: () => false, ...extra });
    const click = { defaultPrevented: false, button: 0 };

    it('takes an ordinary click on another view of the list', () => {
        expect(opensInPlace(click, link('https://example.test/providers?page=2'), here)).toBe(true);
    });

    it.each([
        ['no link', click, null],
        ['a profile', click, link('https://example.test/provider/smith')],
        ['another site', click, link('https://other.test/providers')],
        ['a fragment', click, link('https://example.test/providers#top')],
        ['a new tab', { ...click, ctrlKey: true }, link('https://example.test/providers')],
        ['a new window', { ...click, shiftKey: true }, link('https://example.test/providers')],
        ['the middle button', { ...click, button: 1 }, link('https://example.test/providers')],
        ['a target', click, link('https://example.test/providers', { target: '_blank' })],
        ['a handled click', { ...click, defaultPrevented: true }, link('https://example.test/providers')],
    ])('leaves %s to the browser', (_, event, clicked) => {
        expect(opensInPlace(event, clicked, here)).toBe(false);
    });
});

describe('submittedUrl', () => {
    it('builds the address the browser would open for the form', () => {
        expect(
            submittedUrl('https://example.test/providers?page=3#x', [
                ['q', 'a b'],
                ['gender[]', 'female'],
            ]),
        ).toBe('https://example.test/providers?q=a+b&gender%5B%5D=female');
    });
});

describe('createUpdater', () => {
    const steps = (load) => ({ load, render: vi.fn(() => true), navigate: vi.fn(), busy: vi.fn() });

    it('shows only the last of two choices made quickly, whichever answers first', async () => {
        const answers = {};
        const aborted = {};
        const given = steps(
            (url, signal) =>
                new Promise((resolve) => {
                    answers[url] = resolve;
                    signal.addEventListener('abort', () => {
                        aborted[url] = true;
                    });
                }),
        );
        const update = createUpdater(given);

        const first = update('/a');
        const second = update('/b');
        answers['/b']('B');
        answers['/a']('A');
        await Promise.all([first, second]);

        expect(given.render.mock.calls.map(([page]) => page)).toEqual(['B']);
        expect(aborted).toEqual({ '/a': true });
        expect(given.navigate).not.toHaveBeenCalled();
    });

    it('opens the address when the request fails', async () => {
        const given = steps(() => Promise.reject(new Error('offline')));

        await createUpdater(given)('/a');

        expect(given.navigate).toHaveBeenCalledWith('/a');
        expect(given.busy.mock.calls).toEqual([[true], [false]]);
    });

    it('opens the address when the answer is not the list', async () => {
        const given = { ...steps(() => Promise.resolve('page')), render: () => false };

        await createUpdater(given)('/a');

        expect(given.navigate).toHaveBeenCalledWith('/a');
    });

    it('says nothing of a replaced request that fails', async () => {
        let calls = 0;
        const given = steps(() => (++calls === 1 ? Promise.reject(new Error('aborted')) : Promise.resolve('B')));
        const update = createUpdater(given);

        await Promise.all([update('/a'), update('/b')]);

        expect(given.navigate).not.toHaveBeenCalled();
        expect(given.render).toHaveBeenCalledTimes(1);
    });
});
