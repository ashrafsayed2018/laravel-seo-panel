import { findPhrase, tokens } from './normalize.js'

const decode = (text) => {
    if (typeof document !== 'undefined') {
        const el = document.createElement('textarea')
        el.innerHTML = text
        return el.value
    }
    return text.replace(/&nbsp;|&#160;/g, ' ').replace(/&amp;/g, '&')
}
const toText = (html) => decode(html.replace(/<(script|style)[\s\S]*?<\/\1>/gi, ' ').replace(/<[^>]+>/g, ' '))
const attr = (tag, name) => decode(tag.match(new RegExp(`\\s${name}\\s*=\\s*("([^"]*)"|'([^']*)')`, 'i'))?.slice(2).find((v) => v !== undefined) ?? '')

const isInternal = (href, host) => {
    if (!href || /^(#|tel:|mailto:|javascript:)/i.test(href)) return false
    if (!/^(https?:)?\/\//i.test(href)) return true
    return new RegExp(`^(https?:)?//(www\\.)?${host.replace(/^www\./, '').replace(/\./g, '\\.')}(/|:|\\?|#|$)`, 'i').test(href)
}

/**
 * @returns {{score: number, checks: {id: string, status: 'good'|'ok'|'bad', n: number|string}[]}}
 */
export const analyze = ({ keyword, title, slug, description, html, host, conflicts = [] }) => {
    title = (title ?? '').trim()
    description = (description ?? '').trim()
    html = html ?? ''

    const kw = tokens(keyword)
    const text = toText(html)
    const words = text.split(/\s+/).filter((w) => /[\p{L}\p{N}]/u.test(w)).length
    const body = tokens(text)
    const checks = []
    let score = 0

    // value: 1 = good, 0.5 = ok, 0 = bad
    const add = (id, max, value, n = '') => {
        score += max * value
        checks.push({ id, status: value === 1 ? 'good' : value > 0 ? 'ok' : 'bad', n })
    }
    const has = (value) => findPhrase(tokens(value), kw).count > 0
    const hasAllWords = (value) => {
        const t = tokens(value)
        return kw.length > 0 && kw.every((k) => t.includes(k))
    }
    const phraseValue = (value) => (has(value) ? 1 : hasAllWords(value) ? 0.5 : 0)

    if (kw.length) {
        const inTitle = findPhrase(tokens(title), kw)
        const count = findPhrase(body, kw).count
        const density = body.length ? (count * kw.length * 100) / body.length : 0
        const headings = [...html.matchAll(/<h[2-4]\b[^>]*>([\s\S]*?)<\/h[2-4]>/gi)].map((m) => toText(m[1]))

        add('kw_title', 15, phraseValue(title))
        add('kw_title_start', 5, inTitle.first < 0 ? 0 : inTitle.first <= 2 ? 1 : 0.5)
        add('kw_description', 10, phraseValue(description))
        add('kw_slug', 10, phraseValue((slug ?? '').replace(/-/g, ' ')))
        add('kw_intro', 10, phraseValue(text.trim().split(/\s+/).slice(0, 100).join(' ')))
        add('kw_heading', 8, Math.max(0, ...headings.map(phraseValue)))
        // Long phrases weigh more words, so allow at least 3 uses before calling it stuffing
        const stuffed = count > 3 && density > 4
        add('kw_usage', 5, stuffed || !count ? 0 : count >= 2 ? 1 : 0.5, count)
        if (stuffed) checks.at(-1).id = 'kw_stuffing'
        const strong = conflicts.some((c) => c.type !== 'title')
        add('kw_unique', 5, strong ? 0 : conflicts.length ? 0.5 : 1, conflicts.length)
    }

    const tl = [...title].length
    add('title_length', 5, tl >= 50 && tl <= 65 ? 1 : tl >= 30 && tl <= 70 ? 0.5 : 0, tl)
    const dl = [...description].length
    add('description_length', 7, dl >= 110 && dl <= 160 ? 1 : dl >= 70 && dl <= 180 ? 0.5 : 0, dl)
    add('content_length', 8, words >= 600 ? 1 : words >= 300 ? 0.5 : 0, words)

    const links = [...html.matchAll(/<a\b[^>]*>/gi)].filter((m) => isInternal(attr(m[0], 'href'), host)).length
    add('internal_links', 7, links >= 2 ? 1 : links ? 0.5 : 0, links)

    const images = [...html.matchAll(/<img\b[^>]*>/gi)].map((m) => attr(m[0], 'alt').trim())
    const missing = images.filter((alt) => !alt).length
    add(images.length ? 'image_alt' : 'images', 5, !images.length ? 0 : missing ? 0.5 : 1, images.length ? missing : 0)

    return { score: Math.round(score), checks }
}
