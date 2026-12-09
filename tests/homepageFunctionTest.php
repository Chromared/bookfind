<?php

require_once dirname(__DIR__) . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/homepageFunction.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$homepage = bookfind_homepage_default();
$assert(count($homepage['sections']) === 4, 'The default homepage must include all built-in sections.');
$assert($homepage['settings']['school_name'] === '', 'The default homepage must not replace the BookFind heading.');
$preview = bookfind_homepage_preview($homepage, [
    'school_name' => '  Example school  ',
    'sections' => [
        'stats' => ['enabled' => '1', 'position' => '1'],
        'popular' => ['enabled' => '1', 'position' => '2'],
        'steps' => ['enabled' => '1', 'position' => '3'],
        'cta' => ['enabled' => '1', 'position' => '4'],
    ],
    'categories' => [
        'new_1764090000000_0' => ['title' => 'Events', 'position' => '5', 'enabled' => '1'],
    ],
    'blocks' => [
        'new_1764090000000_1' => [
            'category' => 'new_1764090000000_0',
            'title' => 'Opening hours',
            'body' => 'Open on weekdays',
            'position' => '1',
            'enabled' => '1',
        ],
    ],
], []);
$assert(
    $preview['settings']['school_name'] === 'Example school'
        && $preview['categories'][0]['title'] === 'Events'
        && $preview['categories'][0]['items'][0]['title'] === 'Opening hours'
        && $homepage['settings']['school_name'] === '',
    'Homepage previews must apply submitted settings and content without mutating the saved configuration.'
);
$assert(
    bookfind_homepage_is_new_block_key('new_1764090000000_0'),
    'Generated custom block keys must be accepted.'
);
$assert(
    !bookfind_homepage_is_new_block_key('new_1764090000000'),
    'Malformed custom block keys must be rejected.'
);
$blockUpload = bookfind_homepage_block_upload([
    'block_image_new_1764090000000_0' => [
        'name' => 'poster.png',
        'type' => 'image/png',
        'tmp_name' => 'C:\\tmp\\upload',
        'error' => UPLOAD_ERR_OK,
        'size' => 1024,
    ],
], 'new_1764090000000_0');
$assert(
    is_array($blockUpload) && $blockUpload['name'] === 'poster.png' && $blockUpload['tmp_name'] === 'C:\\tmp\\upload',
    'Custom block upload fields must be associated with their block key.'
);
$assert(
    bookfind_homepage_block_upload([
        'block_image_new_1764090000000_0' => [
            'name' => '',
            'type' => '',
            'tmp_name' => '',
            'error' => UPLOAD_ERR_NO_FILE,
            'size' => 0,
        ],
    ], 'new_1764090000000_0') === null,
    'Empty custom block upload controls must be ignored.'
);
$reordered = bookfind_homepage_resequence_positions([
    ['key' => 'A', 'old_position' => 3, 'requested_position' => 1],
    ['key' => 'B', 'old_position' => 1, 'requested_position' => 1],
    ['key' => 'C', 'old_position' => 2, 'requested_position' => 2],
]);
$assert(
    array_column($reordered, 'key') === ['A', 'B', 'C']
        && array_column($reordered, 'position') === [1, 2, 3],
    'Moving an item onto an occupied position must shift the other items down.'
);

$sectionState = bookfind_homepage_section_form_state([
    ['section_key' => 'stats', 'position' => 1, 'enabled' => 1],
    ['section_key' => 'popular', 'position' => 2, 'enabled' => 1],
    ['section_key' => 'steps', 'position' => 3, 'enabled' => 1],
], [
    'stats' => ['position' => '7', 'enabled' => '1'],
    'popular' => ['position' => 'invalid'],
]);
$assert(
    $sectionState[0]['position'] === '7'
        && $sectionState[0]['enabled'] === 1
        && $sectionState[1]['position'] === 'invalid'
        && $sectionState[1]['enabled'] === 0
        && $sectionState[2]['position'] === 3
        && $sectionState[2]['enabled'] === 0,
    'Submitted section positions and checkbox states must survive validation errors.'
);

$assert(
    bookfind_homepage_image_dimensions_are_allowed(4960, 7016),
    'Large A4 posters at 600 DPI must be accepted.'
);
$assert(
    !bookfind_homepage_image_dimensions_are_allowed(12001, 1)
        && !bookfind_homepage_image_dimensions_are_allowed(10000, 5001)
        && !bookfind_homepage_image_dimensions_are_allowed(0, 100),
    'Unreasonably large or invalid image dimensions must be rejected.'
);

$keys = array_column($homepage['sections'], 'section_key');
$assert($keys === ['stats', 'popular', 'steps', 'cta'], 'Built-in homepage sections must have the expected default order.');

$assert(
    bookfind_homepage_validate_link('https://example.org/events') === 'https://example.org/events',
    'HTTPS links should be accepted.'
);
$assert(
    bookfind_homepage_validate_link('books.php?s=reading') === 'books.php?s=reading',
    'Relative links within the site should be accepted.'
);

foreach (['javascript:alert(1)', '//example.org/path', 'https://example.org/a b'] as $unsafeLink) {
    try {
        bookfind_homepage_validate_link($unsafeLink);
        throw new RuntimeException('An unsafe homepage link was accepted: ' . $unsafeLink);
    } catch (InvalidArgumentException $exception) {
    }
}

$assert(bookfind_homepage_image_url('../index.php') === null, 'Image paths must not allow traversal.');
$assert(
    bookfind_homepage_image_url('assets/uploads/homepage/' . str_repeat('a', 32) . '.php') === null,
    'Image paths must only allow supported image extensions.'
);

fwrite(STDOUT, "Homepage helper tests passed.\n");
