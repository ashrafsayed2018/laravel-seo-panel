import rules from '../checks.json' with { type: 'json' }
import { words } from './normalize.js'
import { wordsPattern } from './ui.js'

/** The TinyMCE editor of a Livewire property: its id or name is the property, or it is inside an element bound to it. */
export const editorFor = (property, root = document) => {
    const editors = window.tinymce?.get?.()
    if (!editors) return null
    const id = property.replace(/\./g, '_')
    return (
        editors.find((editor) => {
            const el = editor.getElement?.()
            return [editor.id, el?.name].some((name) => name === property || name === id) || !!(el && (boundTo(el, property) || el.parentElement?.closest('[data-seo-field]')?.dataset.seoField === property))
        }) ?? editors.find((editor) => root.contains(editor.getElement?.()) && editor.id.includes(id)) ?? null
    )
}

// data-seo-field names the property of an element that has no wire:model
const boundTo = (el, property) => [...el.attributes].some((a) => (a.name.startsWith('wire:model') || a.name === 'data-seo-field') && a.value === property)

/** The visible input or textarea of a Livewire property. */
export const inputFor = (property, root = document) => [...root.querySelectorAll('input, textarea, select, [contenteditable]')].find((el) => boundTo(el, property)) ?? null

const count = (text) => words(text).length

/** The element a check complains about, or null for the whole text. */
export const problemIn = (body, check) => {
    const all = (selector) => [...body.querySelectorAll(selector)]
    const longest = (list, size) => list.reduce((best, el) => (size(el) > (best ? size(best) : 0) ? el : best), null)

    switch (check.id) {
        case 'heading_h1':
            return body.querySelector('h1')
        case 'heading_structure':
            return all('h1, h2, h3, h4, h5, h6').find((el, i, list) => Number(el.tagName[1]) > (i ? Number(list[i - 1].tagName[1]) : 1) + 1) ?? null
        case 'section_length': {
            let heading = body.firstElementChild
            const sizes = new Map([[heading, 0]])
            for (const el of body.children) {
                if (/^H[1-6]$/.test(el.tagName)) sizes.set((heading = el), 0)
                else sizes.set(heading, sizes.get(heading) + count(el.textContent))
            }
            return longest([...sizes.keys()].filter(Boolean), (el) => sizes.get(el) + 1)
        }
        case 'paragraph_length':
            return longest(all('p'), (el) => count(el.textContent))
        case 'sentence_length':
            return all('p, li, td').find((el) => el.textContent.split(/[.!?؟]+(?=\s|$)/u).some((s) => count(s) > rules.limits.sentence_words)) ?? null
        case 'link_text':
            return all('a[href]').find((el) => {
                const label = words(el.textContent).join(' ')
                return label ? rules.generic_links.includes(label) : !el.querySelector('img')
            }) ?? null
        case 'image_alt':
            return all('img').find((el) => !el.alt.trim()) ?? null
        case 'kw_alt':
            return body.querySelector('img')
        case 'kw_heading':
            return body.querySelector('h2, h3, h4')
        case 'repetition':
            return all('p, li, td').find((el) => check.text && words(el.textContent).join(' ').includes(check.text)) ?? null
        default:
            return null
    }
}

/** Turns the first matching words outside links and headings into a link. */
export const addLink = (editor, text, url) => {
    const doc = editor.getDoc()
    const walker = doc.createTreeWalker(editor.getBody(), 4 /* text nodes */)
    const pattern = wordsPattern(text)
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        const match = pattern.exec(node.data)
        if (!match || node.parentElement.closest('a, h1, h2, h3, h4, h5, h6')) continue
        // By default TinyMCE makes links relative to the edit page. /ar/blog/x then becomes ../../../blog/x,
        // which is another address when the reader opens the article.
        editor.options?.set('convert_urls', false)
        const range = doc.createRange()
        range.setStart(node, match.index)
        range.setEnd(node, match.index + match[0].length)
        editor.focus()
        editor.undoManager.transact(() => {
            editor.selection.setRng(range)
            const link = editor.dom.create('a', { href: url })
            link.append(range.extractContents())
            range.insertNode(link)
            editor.selection.select(link)
        })
        editor.nodeChanged()
        // The app copies the content to Livewire when the editor reports a change
        editor.dispatch ? editor.dispatch('change') : editor.fire('change')
        editor.selection.scrollIntoView()
        return true
    }
    return false
}
