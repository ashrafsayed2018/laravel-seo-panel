import assert from 'node:assert/strict'
import { test } from 'node:test'
import { analyze } from '../../resources/js/analyze.js'
import { grouped, message, targetOf, wordsPattern } from '../../resources/js/ui.js'

const input = { keyword: 'dryer repair', title: 'x', slug: 'x', description: 'x', html: '<p>Some text about cost.</p>', host: 'localhost' }

test('every check is in exactly one section, problems first', () => {
    for (const ruleset of [1, 2]) {
        const result = analyze(input, ruleset)
        const sections = grouped(result)
        assert.deepEqual(sections.map((s) => s.id), ['keyword', 'search', 'content', 'links', 'readability'])
        const shown = sections.flatMap((s) => s.checks.map((c) => c.id))
        assert.equal(new Set(shown).size, shown.length)
        assert.equal(shown.length, result.checks.length + result.tips.length + result.readability.checks.length)
        for (const { checks } of sections) {
            const order = checks.map((c) => ({ bad: 0, ok: 1, good: 2 })[c.status])
            assert.deepEqual(order, [...order].sort())
        }
    }
})

test('tips are marked and not counted as problems', () => {
    const links = grouped(analyze(input, 1)).find((s) => s.id === 'links')
    assert.equal(links.checks.find((c) => c.id === 'external_links').tip, true)
    assert.equal(links.open, 2) // internal links and image
})

test('messages keep special characters of the text', () => {
    assert.equal(message({ repetition: { bad: ':n x ":text"' } }, { id: 'repetition', status: 'bad', n: 4, text: "$& $' cost" }), '4 x "$& $\' cost"')
    assert.equal(message({}, { id: 'new_check', status: 'bad', n: '' }), 'new_check')
})

test('every check leads somewhere', () => {
    assert.equal(targetOf('kw_title_start'), 'title')
    assert.equal(targetOf('description_length'), 'description')
    assert.equal(targetOf('kw_slug'), 'slug')
    assert.equal(targetOf('kw_unique'), 'keyword')
    for (const id of ['kw_intro', 'heading_h1', 'link_text', 'images', 'sentence_length']) assert.equal(targetOf(id), 'content')
})

test('finds words in the editor with other spaces between them', () => {
    assert.ok(wordsPattern('تصليح الغسّالات').test('x تصليح\u00a0 الغسّالات y'))
    assert.ok(!wordsPattern('a.b (c)').test('axb (c)'))
})
