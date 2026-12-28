import { analyze, analyzeSecondary } from './analyze.js'
import { addLink, editorFor, inputFor, problemIn } from './editor.js'
import { tokens } from './normalize.js'
import { grouped, message, targetOf } from './ui.js'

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
    // A text can be spread over several properties
    if (Array.isArray(path)) return path.map((one) => read(wire, one)).filter((text) => typeof text === 'string' && text).join('\n')
    if (!path) return ''
    const [first, ...rest] = path.split('.')
    return rest.reduce((value, key) => value?.[key], wire[first]) ?? ''
}

const register = () => {
    if (window.__ashrafSeoPanel) return
    window.__ashrafSeoPanel = true

    window.Alpine.data('ashrafSeoPanel', ({ lang, rtl, host, path, fields, labels, max, maxSynonyms = 4, good = 90, hasMeta, ruleset = 1, imageBase = '', slugFixed = false }) => ({
        rtl,
        labels,
        device: 'mobile',
        score: 0,
        sections: [],
        help: null,
        notice: '',
        ideas: { field: null, list: [], error: null, busy: false },
        links: { list: null, busy: false },
        conflicts: [],
        keyword: '',
        synonymText: '',
        important: false,
        max,
        secondary: [],
        secondaryChecks: [],
        owners: {},
        draft: '',
        meta: { title: '', canonical: '', noindex: false, nofollow: false, og_title: '', og_description: '', og_image: '' },
        image: '',
        imageFailed: false,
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
            this.$watch('socialImage', () => (this.imageFailed = false))
            this.$watch('keyword', (value) => wire.$set(`focusKeywords.${lang}`, value, false))

            const listOf = (text) => text.split(/[,،\n]/).map((one) => one.trim()).filter(Boolean).slice(0, maxSynonyms)
            this.synonymText = [...(read(wire, `keywordSynonyms.${lang}`) || [])].join(rtl ? '، ' : ', ')
            this.$watch('synonymText', (value) => wire.$set(`keywordSynonyms.${lang}`, listOf(value), false))
            this.important = !!read(wire, `importantPages.${lang}`)
            this.$watch('important', (value) => wire.$set(`importantPages.${lang}`, value, false))

            this.secondary = [...(read(wire, `secondaryKeywords.${lang}`) || [])]
            this.$watch('secondary', (value) => {
                wire.$set(`secondaryKeywords.${lang}`, [...value], false)
                this.findOwners()
            })
            if (this.secondary.length) this.findOwners()

            if (hasMeta) {
                const saved = read(wire, `seoMeta.${lang}`) || {}
                this.meta = Object.fromEntries(Object.entries(this.meta).map(([key, empty]) => [key, saved[key] ?? empty]))
                this.$watch('meta', (value) => wire.$set(`seoMeta.${lang}`, { ...value }, false))
            }

            window.Alpine.effect(() => {
                const input = {
                    keyword: this.keyword,
                    synonyms: listOf(this.synonymText),
                    // Google sees the SEO title when there is one
                    title: this.meta.title.trim() || String(read(wire, fields.seo_title)).trim() || String(read(wire, fields.title)),
                    slug: String(read(wire, fields.slug)),
                    slug_fixed: slugFixed,
                    description: String(read(wire, fields.description)),
                    html: String(read(wire, fields.content)),
                    conflicts: this.conflicts,
                    host,
                }
                const secondary = [...this.secondary]
                const plainTitle = String(read(wire, fields.title))
                const image = fields.image ? read(wire, fields.image) : ''
                clearTimeout(timer)
                timer = setTimeout(() => {
                    const result = analyze(input, ruleset)
                    this.score = result.score
                    this.sections = grouped(result)
                    // An upload in progress is not a text
                    this.image = typeof image === 'string' ? image : ''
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
            return message(this.labels.checks, check)
        },

        /** Goes to the field or the exact place in the text that a check is about. */
        locate(check) {
            this.notice = ''
            const target = targetOf(check.id)
            // The table's own SEO title is what Google sees, when it is filled
            const ownTitle = target === 'title' && String(read(this.$wire, fields.seo_title)).trim() !== ''
            const property = ownTitle ? fields.seo_title : fields[target]
            const properties = [property].flat().filter(Boolean)
            // Apps with another editor can listen to this event, move the cursor themselves and call preventDefault()
            const event = new CustomEvent('seo-panel:locate', { bubbles: true, cancelable: true, detail: { check: { ...check }, target, property, locale: lang } })
            if (!this.$root.dispatchEvent(event)) return

            const editors = target === 'content' ? properties.map((one) => editorFor(one)).filter(Boolean) : []
            if (editors.length) {
                const editor = editors.find((one) => problemIn(one.getBody(), check)) ?? editors[0]
                editor.getContainer()?.scrollIntoView({ block: 'center' })
                editor.focus()
                const problem = problemIn(editor.getBody(), check)
                if (problem) {
                    editor.selection.select(problem)
                    problem.scrollIntoView({ block: 'center' })
                }
                return
            }

            const usesSeoTitle = target === 'title' && this.meta.title.trim() !== ''
            const el = target === 'keyword' || usesSeoTitle ? document.getElementById(`seo-panel-${target}-${lang}`) : properties.map((one) => inputFor(one)).find(Boolean)
            if (!el) {
                this.notice = this.labels.not_located
                return
            }
            const closed = el.closest('details')
            if (closed) closed.open = true
            el.scrollIntoView({ block: 'center' })
            el.focus()
        },

        async suggest(field) {
            this.ideas = { field, list: [], error: null, busy: true }
            const result = await this.$wire.suggestWithAi(lang, field).catch(() => null)
            // The writer may have asked for the other field meanwhile
            if (this.ideas.field === field) this.ideas = { field, list: result?.suggestions ?? [], error: result ? result.error : this.labels.ai_errors.failed, busy: false }
        },
        useIdea(text) {
            if (this.ideas.field === 'title' && hasMeta) this.meta.title = text
            else this.$wire.$set((this.ideas.field === 'title' && fields.seo_title) || fields[this.ideas.field], text, false)
            this.ideas = { field: null, list: [], error: null, busy: false }
        },

        async findLinks() {
            this.notice = ''
            this.links = { list: this.links.list, busy: true }
            const list = await this.$wire.linkSuggestions(lang).catch(() => [])
            this.links = { list, busy: false }
        },
        insertLink(page) {
            const editors = [fields.content].flat().map((one) => editorFor(one)).filter(Boolean)
            this.notice = ''
            if (editors.some((editor) => addLink(editor, page.text, page.url))) this.links.list = this.links.list.filter((other) => other !== page)
            else this.notice = this.labels.link_not_added
        },

        get socialTitle() {
            return this.meta.og_title.trim() || this.title || this.labels.empty_title
        },
        get socialDescription() {
            return this.meta.og_description.trim() || this.description
        },
        get socialImage() {
            const image = this.meta.og_image.trim() || this.image
            return !image || /^(https?:\/\/|\/(?!\/))/i.test(image) ? image : imageBase + image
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
    window.Alpine.data('ashrafSeoScore', (input, good = 90, ruleset = 1) => ({
        score: null,
        init() {
            this.score = analyze(input, ruleset).score
        },
        get tone() {
            return this.score === null ? 'none' : toneOf(this.score, good)
        },
    }))
}

// Alpine may already be running after wire:navigate
if (window.Alpine) register()
else document.addEventListener('alpine:init', register)
