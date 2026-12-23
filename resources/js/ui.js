import rules from '../checks.json' with { type: 'json' }

const ORDER = { bad: 0, ok: 1, good: 2 }
const baseOf = (id) => rules.variants[id] ?? id

/** Sections of the panel. open: problems that change the score. */
export const grouped = (result) => {
    const all = [...result.checks, ...result.tips.map((check) => ({ ...check, tip: true }))]
    const section = (id, checks, score = null) => ({
        id,
        score,
        checks: checks.map((check) => ({ ...check, base: baseOf(check.id) })).sort((a, b) => ORDER[a.status] - ORDER[b.status]),
        open: checks.filter((check) => check.status !== 'good' && !check.tip).length,
    })

    return [
        ...Object.entries(rules.groups).map(([id, ids]) => section(id, all.filter((check) => ids.includes(baseOf(check.id))))),
        section('readability', result.readability.checks, result.readability.score),
    ].filter(({ checks }) => checks.length)
}

export const message = (texts, check) =>
    (texts[check.id]?.[check.status] ?? check.id).replace(':n', () => check.n).replace(':text', () => check.text ?? '')

/** The form field where a check can be fixed. */
export const targetOf = (id) => {
    const base = baseOf(id)
    if (['kw_title', 'kw_title_start', 'title_length'].includes(base)) return 'title'
    if (['kw_description', 'description_length'].includes(base)) return 'description'
    if (base === 'kw_slug') return 'slug'
    if (base === 'kw_unique') return 'keyword'
    return 'content'
}

/** The words of a text with any white space between them. */
export const wordsPattern = (text) => new RegExp(text.split(/\s+/).map((word) => word.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')).join('\\s+'), 'u')
