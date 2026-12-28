import rules from '../checks.json' with { type: 'json' }
import { countAny, findPhrase, forms, tokens, words as wordsOf } from './normalize.js'

const { limits } = rules

const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: '\u00A0' }
const decode = (text) => {
    if (typeof document !== 'undefined') {
        const el = document.createElement('textarea')
        el.innerHTML = text
        return el.value
    }
    return text.replace(/&(?:#x([\da-f]+)|#(\d+)|(\w+));/gi, (all, hex, dec, name) =>
        name ? (ENTITIES[name] ?? all) : String.fromCodePoint(hex ? parseInt(hex, 16) : Number(dec))
    )
}
const stripCode = (html) => html.replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ')
const toText = (html) => decode(stripCode(html).replace(/<[^>]+>/g, ' '))
const attr = (tag, name) => decode(tag.match(new RegExp(`\\s${name}\\s*=\\s*("([^"]*)"|'([^']*)')`, 'i'))?.slice(2).find((v) => v !== undefined) ?? '')

const isInternal = (href, host) => {
    if (!href || /^(#|tel:|mailto:|javascript:)/i.test(href)) return false
    if (!/^(https?:)?\/\//i.test(href)) return true
    return new RegExp(`^(https?:)?//(www\\.)?${escape(host.replace(/^www\./, ''))}(/|:|\\?|#|$)`, 'i').test(href)
}
const escape = (text) => text.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')

const spaces = (text) => text.split(/\s+/).filter(Boolean)
const countWords = (text) => spaces(text).filter((w) => /[\p{L}\p{N}]/u.test(w)).length

const headingsOf = (html) => [...html.matchAll(/<h[2-4]\b[^>]*>([\s\S]*?)<\/h[2-4]>/gi)].map((m) => toText(m[1]))
const formsOf = (text) => forms(tokens(text))
const includesAll = (list, words) => words.length > 0 && words.every((w) => list.includes(w))

const HEADING = /<h[1-6]\b[^>]*>[\s\S]*?<\/h[1-6]>/gi
const BLOCK = /<\/?(?:p|div|li|ul|ol|dl|dt|dd|table|tr|td|th|blockquote|figure|figcaption|section|article|pre|hr|br)\b[^>]*>/gi

/** Sentences outside headings. "1.5" and "د.ك" do not end one, the end of a paragraph does. */
const sentencesOf = (html) =>
    stripCode(html)
        .replace(HEADING, '\u0001')
        .replace(BLOCK, '\u0001')
        .split('\u0001')
        .flatMap((block) => spaces(decode(block.replace(/<[^>]+>/g, ' '))).join(' ').split(/[.!?؟]+(?= |$)/u))
        .filter((sentence) => countWords(sentence) > 0)

const currency = rules.currencies.map(escape).join('|')
const PRICE = new RegExp(`\\d ?(?:${currency})(?!\\p{L})|(?:^|[^\\p{L}])(?:${currency}) ?\\d`, 'u')
const hasPrice = (text) =>
    PRICE.test(
        spaces(text)
            .join(' ')
            .toLowerCase()
            .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x0660)
    )

const isTransition = (sentence) => {
    const text = ` ${wordsOf(sentence).join(' ')} `
    return rules.transitions.some((t) => text.includes(` ${t} `) || text.includes(` و${t} `) || text.includes(` ف${t} `))
}

/** The phrase repeated most often inside sentences, not counting phrases with the keyword. */
const mostRepeated = (sentences, phrases) => {
    const size = limits.repetition_words
    const found = new Map()
    sentences.forEach((sentence, s) => {
        const list = wordsOf(sentence)
        for (let i = 0; i <= list.length - size; i++) {
            const text = list.slice(i, i + size).join(' ')
            const seen = found.get(text)
            if (!seen) found.set(text, { n: 1, s, i })
            else if (seen.s !== s || i >= seen.i + size) Object.assign(seen, { n: seen.n + 1, s, i })
        }
    })
    let best = { n: 0, text: '' }
    for (const [text, { n }] of found) {
        if (n >= limits.repetition.ok && n > best.n && !countAny(formsOf(text), phrases)) best = { n, text }
    }
    return best
}

const between = (n, { good, ok }) => (n >= good[0] && n <= good[1] ? 1 : n >= ok[0] && n <= ok[1] ? 0.5 : 0)
const atLeast = (n, { good, ok }) => (n >= good ? 1 : n >= ok ? 0.5 : 0)
const atMost = (n, { good, ok }) => (n <= good ? 1 : n <= ok ? 0.5 : 0)
const statusOf = (value) => (value === 1 ? 'good' : value > 0 ? 'ok' : 'bad')

/**
 * Keep in sync with src/Support/SeoScore.php. ScoringTest compares the two on random pages.
 *
 * checks: scored in this ruleset. tips: never change the score. readability: a separate score.
 */
export const analyze = ({ keyword, synonyms = [], title, slug, slug_fixed = false, description, html, host, conflicts = [] }, ruleset = 1) => {
    title = (title ?? '').trim()
    description = (description ?? '').trim()
    html = html ?? ''
    host = host ?? ''

    const weights = rules.rulesets[ruleset] ?? rules.rulesets[1]
    const exact = tokens(keyword)
    const kw = forms(exact)
    // Synonyms count in the texts, but the title and the address need the keyword itself
    const phrases = kw.length ? [kw, ...synonyms.map(formsOf).filter((phrase) => phrase.length)] : []
    const text = toText(html)
    const words = countWords(text)
    const checks = []
    const tips = []
    let score = 0

    // value: 1 = good, 0.5 = ok, 0 = bad
    const add = (id, value, n = '', extra = {}) => {
        const check = { id, status: statusOf(value), n, ...extra }
        const weight = weights[rules.variants[id] ?? id]
        if (weight === undefined) return tips.push(check)
        score += weight * value
        checks.push(check)
    }
    const phraseValue = (value, wanted = phrases) => {
        const list = formsOf(value)
        return Math.max(0, ...wanted.map((phrase) => (findPhrase(list, phrase).count ? 1 : includesAll(list, phrase) ? 0.5 : 0)))
    }
    const best = (values) => Math.max(0, ...values.map((value) => phraseValue(value)))
    const alts = [...html.matchAll(/<img\b[^>]*>/gi)].map((m) => attr(m[0], 'alt').trim())

    if (kw.length) {
        const body = tokens(text)
        const bodyForms = forms(body)
        const inTitle = findPhrase(formsOf(title), kw)
        // Only the exact keyword can be used too often
        const repeats = findPhrase(body, exact).count
        const density = body.length ? (repeats * exact.length * 100) / body.length : 0
        const count = Math.max(findPhrase(bodyForms, kw).count, countAny(bodyForms, phrases))

        add('kw_title', phraseValue(title, [kw]))
        add('kw_title_start', inTitle.first < 0 ? 0 : inTitle.first <= 2 ? 1 : 0.5)
        add('kw_description', phraseValue(description))
        const slugValue = phraseValue((slug ?? '').replace(/-/g, ' '), [kw])
        if (slugValue < 1 && (slug_fixed === true || (slug && slug_fixed === slug))) {
            // A live address should stay as it is, so it costs no points
            score += weights.kw_slug ?? 0
            tips.push({ id: 'kw_slug_fixed', status: 'ok', n: '' })
        } else add('kw_slug', slugValue)
        add('kw_intro', phraseValue(spaces(text).slice(0, limits.intro_words).join(' ')))
        add('kw_heading', best(headingsOf(html)))
        // Long phrases weigh more words, so allow at least 3 uses before calling it stuffing
        const stuffed = repeats > 3 && density > 4
        add(stuffed ? 'kw_stuffing' : 'kw_usage', stuffed || !count ? 0 : count >= 2 ? 1 : 0.5, stuffed ? repeats : count)
        const strong = conflicts.some((c) => c.type !== 'title')
        add('kw_unique', strong ? 0 : conflicts.length ? 0.5 : 1, conflicts.length)
    }

    const tl = [...title].length
    add('title_length', between(tl, limits.title_length), tl)
    const dl = [...description].length
    add('description_length', between(dl, limits.description_length), dl)
    add('content_length', atLeast(words, limits.content_length), words)

    const anchors = [...html.matchAll(/<a\b[^>]*>/gi)].map((m) => attr(m[0], 'href'))
    const links = anchors.filter((href) => isInternal(href, host)).length
    add('internal_links', atLeast(links, limits.internal_links), links)

    const missing = alts.filter((alt) => !alt).length
    add(alts.length ? 'image_alt' : 'images', !alts.length ? 0 : missing ? 0.5 : 1, missing)

    // Below: checks added in ruleset 2, tips in ruleset 1
    const levels = [...html.matchAll(/<h([1-6])\b/gi)].map((m) => Number(m[1]))
    if (levels.includes(1)) add('heading_h1', 0)
    else {
        const skipped = levels.some((level, i) => level > (levels[i - 1] ?? 1) + 1)
        const none = !words || (!levels.length && words >= limits.headings_needed_from)
        add('heading_structure', none ? 0 : skipped ? 0.5 : 1)
    }

    const section = Math.max(...html.split(HEADING).map((part) => countWords(toText(part))))
    add('section_length', words ? atMost(section, limits.section_length) : 0, section)

    if (kw.length) add('kw_alt', best(alts))

    const vague = [...html.matchAll(/<a\b([^>]*)>([\s\S]*?)<\/a>/gi)].filter(([, attributes, inner]) => {
        const label = wordsOf(toText(inner)).join(' ')
        return /\shref\s*=/i.test(attributes) && (label ? rules.generic_links.includes(label) : !/<img\b/i.test(inner))
    }).length
    add('link_text', !words ? 0 : vague ? (vague === 1 ? 0.5 : 0) : 1, vague)

    const external = anchors.filter((href) => /^(https?:)?\/\//i.test(href) && !isInternal(href, host)).length
    add('external_links', external ? 1 : 0.5, external)
    add('price_info', hasPrice(text) ? 1 : 0.5)

    const sentences = sentencesOf(html)
    const repeated = mostRepeated(sentences, phrases)
    add('repetition', !words || repeated.n >= limits.repetition.bad ? 0 : repeated.n ? 0.5 : 1, repeated.n, { text: repeated.text })

    return { score: Math.round(score), checks, tips, readability: readability(html, sentences, words) }
}

const readability = (html, sentences, words) => {
    if (!sentences.length) return { score: null, checks: [] }

    const percent = (n) => Math.round((n * 100) / sentences.length)
    const long = percent(sentences.filter((s) => countWords(s) > limits.sentence_words).length)
    const paragraph = Math.max(0, ...[...html.matchAll(/<p\b[^>]*>([\s\S]*?)<\/p>/gi)].map((m) => countWords(toText(m[1]))))
    const linked = percent(sentences.filter(isTransition).length)

    let score = 0
    const checks = [
        ['sentence_length', atMost(long, limits.sentence_length), long],
        ['paragraph_length', atMost(paragraph, limits.paragraph_length), paragraph],
        ['transition_words', atLeast(linked, limits.transition_words), linked],
    ].map(([id, value, n]) => {
        score += rules.readability[id] * value
        return { id, status: statusOf(value), n }
    })

    // A few words say nothing about how a page reads
    return { score: words >= limits.readability_from ? Math.round(score) : null, checks }
}

/**
 * Lighter checks that never change the score.
 * @returns {{keyword: string, id: string, status: 'good'|'ok'|'bad'}[]}
 */
export const analyzeSecondary = ({ keywords, primary, html }) => {
    const main = tokens(primary).join(' ')
    const body = formsOf(toText(html ?? ''))
    const headings = headingsOf(html ?? '').map(formsOf)

    return keywords.map((keyword) => {
        const kw = formsOf(keyword)
        const result = (id, status) => ({ keyword, id, status })
        if (tokens(keyword).join(' ') === main) return result('same_as_primary', 'bad')
        if (headings.some((h) => findPhrase(h, kw).count)) return result('in_heading', 'good')
        if (findPhrase(body, kw).count) return result('in_content', 'good')
        // Words must be close enough to belong together, not anywhere in a long article
        const near = body.some((_, i) => includesAll(body.slice(i, i + kw.length + 4), kw))
        return near ? result('split', 'ok') : result('missing', 'bad')
    })
}
