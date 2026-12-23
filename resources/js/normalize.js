// Keep in sync with src/Support/KeywordNormalizer.php (shared test fixtures).
const STOP_WORDS = new Set(['في', 'من', 'علي', 'عن', 'الي', 'و', 'the', 'a', 'an', 'in', 'of', 'for', 'to', 'and'])
const LETTERS = { أ: 'ا', إ: 'ا', آ: 'ا', ٱ: 'ا', ى: 'ي', ة: 'ه', ؤ: 'و', ئ: 'ي' }

/** Every word with unified spelling. */
export const words = (text) =>
    String(text ?? '')
        .toLowerCase()
        .replace(/[\u0610-\u061A\u064B-\u065F\u0670\u0640]/g, '')
        .replace(/[أإآٱىةؤئ]/g, (c) => LETTERS[c])
        .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x0660)
        .split(/[^\p{L}\p{N}]+/u)
        .filter(Boolean)

/** words() without stop words and articles, to compare keywords. */
export const tokens = (text) =>
    words(text)
        .filter((t) => !STOP_WORDS.has(t))
        .map((t) => t.replace(/^(?:[وبكف]?ال|لل)+(?=\p{L}{3})/u, ''))

/** How many times the phrase appears, and where it starts first (in tokens). */
export const findPhrase = (haystack, phrase) => {
    let count = 0
    let first = -1
    if (!phrase.length) return { count, first }
    for (let i = 0; i <= haystack.length - phrase.length; i++) {
        if (phrase.every((t, j) => haystack[i + j] === t)) {
            if (first < 0) first = i
            count++
            i += phrase.length - 1
        }
    }
    return { count, first }
}
