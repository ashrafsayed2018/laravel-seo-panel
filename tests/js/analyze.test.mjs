import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { analyze, analyzeSecondary } from '../../resources/js/analyze.js'
import { tokens } from '../../resources/js/normalize.js'

const cases = JSON.parse(readFileSync(new URL('../fixtures/keyword-normalization.json', import.meta.url)))
const status = (result, id) => result.checks.find((c) => c.id === id)?.status
const filler = 'كلمة مختلفة هنا عن موضوع آخر تماما '.repeat(100)
const base = {
    keyword: 'تصليح غسالات الكويت',
    title: 'تصليح الغسالات بالكويت خدمة منزلية سريعة لجميع الماركات',
    slug: 'تصليح-الغسالات-بالكويت-خدمة-منزلية',
    description: 'تصليح غسالات في الكويت مع فني متخصص يصلك إلى البيت ويحدد العطل والسعر قبل بدء العمل، ونغطي جميع المناطق طوال أيام الأسبوع.',
    html: `<p>&nbsp;تصليح غسالات بالكويت</p><h2>أسعار تصليح الغسالات في الكويت</h2><p>${filler}</p><a href="/ar/services/x">a</a><a href="https://khadamatkkw.com/ar/blog/y">b</a><img src="a.webp" alt="فني">`,
    host: 'khadamatkkw.com',
}

test('normalizes like the PHP class', () => cases.forEach(([input, key]) => assert.equal(tokens(input).join(' '), key)))
test('a complete arabic article scores 100 across spelling variants', () => {
    const r = analyze(base)
    assert.equal(r.score, 100, JSON.stringify(r.checks.filter((c) => c.status !== 'good')))
})
test('empty article scores 0', () => assert.equal(analyze({ ...base, title: '', slug: '', description: '', html: '', conflicts: [{ type: 'keyword' }] }).score, 0))
test('without a keyword only general checks run', () => {
    const r = analyze({ ...base, keyword: ' ' })
    assert.equal(r.score, 32)
    assert.ok(!r.checks.some((c) => c.id.startsWith('kw_')))
})
test('duplicate keyword fails, title overlap only warns', () => {
    assert.equal(status(analyze({ ...base, conflicts: [{ type: 'keyword' }] }), 'kw_unique'), 'bad')
    assert.equal(status(analyze({ ...base, conflicts: [{ type: 'title' }] }), 'kw_unique'), 'ok')
})
test('repeating the keyword is flagged', () => assert.equal(status(analyze({ ...base, html: '<p>' + 'تصليح غسالات الكويت '.repeat(30) + '</p>' }), 'kw_stuffing'), 'bad'))
test('external, phone and look-alike links are not internal', () => {
    const r = analyze({ ...base, html: '<a href="https://other.com/khadamatkkw.com">1</a><a href="tel:1">2</a><a href="https://khadamatkkw.com.evil.com">3</a>' })
    assert.equal(r.checks.find((c) => c.id === 'internal_links').n, 0)
})
test('empty alt text is counted', () => assert.equal(analyze({ ...base, html: "<img src='a' alt=''><img src='b' alt='x'>" }).checks.find((c) => c.id === 'image_alt').n, 1))

test('secondary keywords report where they are used and never touch the score', () => {
    const html = `<h2>أسعار تصليح الغسالات</h2><p>فني غسّالات بالكويت يصلك. صيانة سريعة لكل غسالات البيت.</p>`
    const list = analyzeSecondary({ keywords: ['أسعار تصليح غسالات', 'فني غسالات الكويت', 'صيانة غسالات', 'ضمان القطع', 'تصليح الغسالات في الكويت'], primary: base.keyword, html })
    assert.deepEqual(list.map((c) => c.id), ['in_heading', 'in_content', 'split', 'missing', 'same_as_primary'])
})
test('words far apart in a long article do not count as a secondary keyword', () => {
    const html = `<p>صيانة ${filler} غسالات</p>`
    assert.equal(analyzeSecondary({ keywords: ['صيانة غسالات'], primary: 'x', html })[0].id, 'missing')
})

// The PHP SeoScore class is tested against the same cases
test('scores match the shared fixtures', () => {
    for (const c of JSON.parse(readFileSync(new URL('../fixtures/score-cases.json', import.meta.url)))) {
        assert.equal(analyze(c.input).score, c.score, c.name)
    }
})
