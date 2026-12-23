import { analyze, analyzeSecondary } from './analyze.js'
import { tokens } from './normalize.js'

const ORDER = { bad: 0, ok: 1, good: 2 }

// Panel and list badge share one rule: green from `good` (config score_good) upwards, red below
const toneOf = (score, good = 90) => (score >= good ? 'good' : 'bad')

let context
const textWidth = (text) => {
    context ??= document.createElement('canvas').getContext('2d')
    context.font = '20px Arial, sans-serif'
    return context.measureText(text).width
}

/** Cut at a word, like a search result. */
const clip = (text, fits) => {
    if (fits(text)) return text
    const words = text.split(' ')
    while (words.length > 1 && !fits(words.join(' ') + ' ...')) words.pop()
    return words.join(' ') + ' ...'
}

/** Reads 'ar_title' or 'title.ar' from the Livewire component. */
const read = (wire, path) => {
    const [first, ...rest] = path.split('.')
    return rest.reduce((value, key) => value?.[key], wire[first]) ?? ''
}

const register = () => {
    if (window.__ashrafSeoPanel) return
    window.__ashrafSeoPanel = true

    window.Alpine.data('ashrafSeoPanel', ({ lang, rtl, host, path, fields, labels, max, good = 90, hasMeta }) => ({
        rtl,
        labels,
        device: 'mobile',
        score: 0,
        checks: [],
        conflicts: [],
        keyword: '',
        max,
        secondary: [],
        secondaryChecks: [],
        owners: {},
        draft: '',
        meta: { title: '', canonical: '', noindex: false },
        plainTitle: '',
        title: '',
        description: '',
        slug: '',

        init() {
            const wire = this.$wire
            let timer
            let lookup
            let lookedUp = null
            this.keyword = read(wire, `focusKeywords.${lang}`)
            this.$watch('keyword', (value) => wire.$set(`focusKeywords.${lang}`, value, false))

            this.secondary = [...(read(wire, `secondaryKeywords.${lang}`) || [])]
            this.$watch('secondary', (value) => {
                wire.$set(`secondaryKeywords.${lang}`, [...value], false)
                this.findOwners()
            })
            if (this.secondary.length) this.findOwners()

            if (hasMeta) {
                const saved = read(wire, `seoMeta.${lang}`) || {}
                this.meta = { title: saved.title ?? '', canonical: saved.canonical ?? '', noindex: !!saved.noindex }
                this.$watch('meta', (value) => wire.$set(`seoMeta.${lang}`, { ...value }, false))
            }

            window.Alpine.effect(() => {
                const input = {
                    keyword: this.keyword,
                    // Google sees the SEO title when there is one
                    title: this.meta.title.trim() || String(read(wire, fields.title)),
                    slug: String(read(wire, fields.slug)),
                    description: String(read(wire, fields.description)),
                    html: String(read(wire, fields.content)),
                    conflicts: this.conflicts,
                    host,
                }
                const secondary = [...this.secondary]
                const plainTitle = String(read(wire, fields.title))
                clearTimeout(timer)
                timer = setTimeout(() => {
                    const result = analyze(input)
                    this.score = result.score
                    this.checks = result.checks.sort((a, b) => ORDER[a.status] - ORDER[b.status])
                    this.secondaryChecks = analyzeSecondary({ keywords: secondary, primary: input.keyword, html: input.html })
                    this.plainTitle = plainTitle
                    this.title = input.title.trim()
                    this.description = input.description.trim()
                    this.slug = input.slug
                }, 150)

                if (input.keyword !== lookedUp) {
                    lookedUp = input.keyword
                    clearTimeout(lookup)
                    lookup = setTimeout(async () => {
                        const asked = this.keyword
                        const found = asked.trim() ? await wire.keywordConflicts(lang, asked) : []
                        if (asked === this.keyword) this.conflicts = found
                    }, 500)
                }
            })
        },

        /** Enter, a comma or leaving the field adds what was typed. Several can be pasted at once. */
        addSecondary() {
            const known = new Set([this.keyword, ...this.secondary].map((k) => tokens(k).join(' ')))
            const list = [...this.secondary]
            for (const part of this.draft.split(/[,،\n]/)) {
                const keyword = part.trim().slice(0, 120)
                const key = tokens(keyword).join(' ')
                if (!key || known.has(key) || list.length >= max) continue
                known.add(key)
                list.push(keyword)
            }
            this.draft = ''
            if (list.length > this.secondary.length) this.secondary = list
        },
        removeSecondary(keyword) {
            this.secondary = this.secondary.filter((k) => k !== keyword)
        },
        async findOwners() {
            const asked = [...this.secondary]
            const found = asked.length ? await this.$wire.secondaryConflicts(lang, asked) : {}
            if (asked.join('\n') === this.secondary.join('\n')) this.owners = found
        },
        secondaryTone(check) {
            return check.status === 'good' && this.owners[check.keyword] ? 'ok' : check.status
        },

        get badCanonical() {
            const url = this.meta.canonical.trim()
            return url !== '' && !/^https?:\/\/[^\s<>"'\/]+(\/[^\s<>"']*)?$/i.test(url)
        },

        get tone() {
            return toneOf(this.score, good)
        },
        message(check) {
            return (this.labels.checks[check.id]?.[check.status] ?? check.id).replace(':n', check.n)
        },
        get previewTitle() {
            // Titles wrap to two lines on phones
            const max = this.device === 'mobile' ? 640 : 580
            return clip(this.title || this.labels.empty_title, (t) => textWidth(t) <= max)
        },
        get previewDescription() {
            const max = this.device === 'mobile' ? 120 : 158
            return clip(this.description || this.labels.empty_description, (t) => [...t].length <= max)
        },
        get previewUrl() {
            return [host, ...path.split('/'), this.slug].filter(Boolean).join(' › ')
        },
    }))

    // <x-seo-score>: the same score for a saved page, e.g. in a list of articles
    // Two colours: green from `good` (config score_good) upwards, red below it
    window.Alpine.data('ashrafSeoScore', (input, good = 90) => ({
        score: null,
        init() {
            this.score = analyze(input).score
        },
        get tone() {
            return this.score === null ? 'none' : toneOf(this.score, good)
        },
    }))
}

// Alpine may already be running after wire:navigate
if (window.Alpine) register()
else document.addEventListener('alpine:init', register)
