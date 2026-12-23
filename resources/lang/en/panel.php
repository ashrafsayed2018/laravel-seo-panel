<?php

return [
    'languages' => ['ar' => 'Arabic', 'en' => 'English'],
    'title' => 'SEO analysis',
    'focus_keyword' => 'Focus keyword',
    'focus_placeholder_ar' => 'e.g. تصليح غسالات بالكويت',
    'focus_placeholder_en' => 'e.g. washing machine repair Kuwait',
    'secondary' => 'Secondary keywords',
    'secondary_placeholder' => 'Type a keyword and press Enter',
    'secondary_note' => 'Close variations of the same topic. They do not affect the score. Do not add a different service.',
    'secondary_owner' => 'Primary keyword of another page:',
    'remove' => 'Remove',
    'secondary_checks' => [
        'in_heading' => 'Used in a subheading.',
        'in_content' => 'Used in the content.',
        'split' => 'The words are there, but not together.',
        'missing' => 'Not in the content.',
        'same_as_primary' => 'Same as the primary keyword. Remove it.',
    ],
    'score_note' => 'The score is a writing checklist, not a ranking guarantee.',
    'no_keyword' => 'Enter a focus keyword to run every check.',
    'score_label' => 'SEO score for',
    'score_no_keyword' => 'No focus keyword yet',
    'score_required' => 'The :language SEO score is :score%. It must be at least :min% to publish. Fix the checks below, or untick "Is Published" to save it as a draft.',
    'preview' => 'Search result preview',
    'mobile' => 'Mobile',
    'desktop' => 'Desktop',
    'empty_title' => 'The article title appears here',
    'empty_description' => 'The meta description appears here',
    'conflicts_title' => 'Pages competing for this keyword',
    'conflict_types' => [
        'keyword' => 'Same focus keyword',
        'service' => 'Service page',
        'title' => 'Keyword in title',
    ],
    'conflicts_tip' => 'Choose a more specific keyword, or improve the existing page instead of adding an article.',
    'status' => [
        'good' => 'Good',
        'ok' => 'Could improve',
        'bad' => 'Missing',
    ],
    'checks' => [
        'kw_title' => [
            'good' => 'Focus keyword is in the title.',
            'ok' => 'The keyword words are in the title, but not together.',
            'bad' => 'Add the focus keyword to the title.',
        ],
        'kw_title_start' => [
            'good' => 'Focus keyword is near the start of the title.',
            'ok' => 'Move the focus keyword closer to the start of the title.',
            'bad' => 'Start the title with the focus keyword.',
        ],
        'kw_description' => [
            'good' => 'Focus keyword is in the meta description.',
            'ok' => 'The keyword words are in the description, but not together.',
            'bad' => 'Add the focus keyword to the meta description.',
        ],
        'kw_slug' => [
            'good' => 'Focus keyword is in the URL.',
            'ok' => 'The keyword words are in the URL, but not together.',
            'bad' => 'The URL does not contain the focus keyword. Do not change a published URL just for this.',
        ],
        'kw_intro' => [
            'good' => 'Focus keyword is in the first 100 words.',
            'ok' => 'The keyword words are in the introduction, but not together.',
            'bad' => 'Use the focus keyword in the first 100 words.',
        ],
        'kw_heading' => [
            'good' => 'Focus keyword is in a subheading.',
            'ok' => 'The keyword words are in a subheading, but not together.',
            'bad' => 'Add the focus keyword to an H2 or H3 subheading.',
        ],
        'kw_usage' => [
            'good' => 'Focus keyword appears :n times in the content.',
            'ok' => 'Focus keyword appears only once in the content.',
            'bad' => 'Focus keyword is not in the content.',
        ],
        'kw_stuffing' => [
            'bad' => 'Focus keyword appears :n times, which is too many. Use it less.',
        ],
        'kw_unique' => [
            'good' => 'No other page targets this keyword.',
            'ok' => 'The keyword is in the title of other pages (:n).',
            'bad' => 'Another page already targets this keyword.',
        ],
        'title_length' => [
            'good' => 'Title length is good (:n characters).',
            'ok' => 'Title is :n characters. Aim for 50 to 65.',
            'bad' => 'Title is :n characters. Aim for 50 to 65.',
        ],
        'description_length' => [
            'good' => 'Description length is good (:n characters).',
            'ok' => 'Description is :n characters. Aim for 110 to 160.',
            'bad' => 'Description is :n characters. Aim for 110 to 160.',
        ],
        'content_length' => [
            'good' => 'Content length is good (:n words).',
            'ok' => 'Content is :n words. Add useful details if you have them.',
            'bad' => 'Content is short (:n words).',
        ],
        'internal_links' => [
            'good' => ':n internal links found.',
            'ok' => 'Only one internal link. Add another, such as the service page.',
            'bad' => 'Add internal links to the service page and related articles.',
        ],
        'images' => [
            'bad' => 'Add an image to the content.',
        ],
        'image_alt' => [
            'good' => 'Every content image has alt text.',
            'ok' => 'Images without alt text: :n.',
        ],
    ],
];
