<?php
require_once dirname(__DIR__) . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/sessionInit.php';
require ROOT_PATH . '/actions/database.php';
require ROOT_PATH . '/actions/users/securityAction.php';
require ROOT_PATH . '/gestion/actions/users/securityAdminAction.php';
require_once ROOT_PATH . '/actions/functions/homepageFunction.php';

if (!in_array((string)($_SESSION['grade'] ?? ''), ['1', '2'], true)) {
    http_response_code(403);
    require ROOT_PATH . '/errors/403.php';
    exit;
}

function homepage_escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$homepage = bookfind_homepage_default();
$homepageError = null;
$homepageFeedback = $_SESSION['homepage_feedback'] ?? null;
unset($_SESSION['homepage_feedback']);
$books = [];
$bookLabels = [];

if (!$db instanceof PDO) {
    $homepageError = bookfind_translate('The database connection is unavailable.');
} else {
    try {
        bookfind_homepage_ensure_schema($db);
        $homepage = bookfind_homepage_load($db);
        $books = $db->query('SELECT id, title, author FROM books ORDER BY title, author')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($books as $book) {
            $bookLabels[(string)$book['id']] = $book['title'] . ' — ' . $book['author'];
        }
    } catch (Throwable $exception) {
        error_log('BookFind could not initialize homepage settings: ' . $exception->getMessage());
        $homepageError = bookfind_translate('Homepage settings could not be loaded. Check the server logs.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['saveHomepage']) && $db instanceof PDO && $homepageError === null) {
    require_once ROOT_PATH . '/actions/functions/csrfFunction.php';
    csrf_verify();

    try {
        bookfind_homepage_save($db, $homepage, $_POST, $_FILES);
        $_SESSION['homepage_feedback'] = [
            'type' => 'success',
            'message' => bookfind_translate('Homepage settings saved.'),
        ];
        header('Location: ' . url('gestion/homepage.php'));
        exit;
    } catch (InvalidArgumentException $exception) {
        $homepageFeedback = ['type' => 'danger', 'message' => $exception->getMessage()];
    } catch (Throwable $exception) {
        error_log('BookFind could not save homepage settings: ' . $exception->getMessage());
        $homepageFeedback = [
            'type' => 'danger',
            'message' => bookfind_translate('Homepage settings could not be saved. Check the server logs.'),
        ];
    }
}

$categoryForms = [];
foreach ($homepage['categories'] as $category) {
    $key = (string)$category['id'];
    $categoryForms[$key] = array_merge($category, [
        'key' => $key,
        'delete' => false,
    ]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_array($_POST['categories'] ?? null)) {
    foreach ($_POST['categories'] as $rawKey => $input) {
        $key = (string)$rawKey;
        if (!is_array($input)) {
            continue;
        }
        if (!isset($categoryForms[$key]) && !bookfind_homepage_is_new_block_key($key)) {
            continue;
        }
        $current = $categoryForms[$key] ?? [
            'id' => null,
            'items' => [],
            'enabled' => 1,
            'position' => count($categoryForms) + 1,
        ];
        $categoryForms[$key] = array_merge($current, [
            'key' => $key,
            'title' => is_string($input['title'] ?? null) ? $input['title'] : '',
            'enabled' => isset($input['enabled']) ? 1 : 0,
            'position' => (int)($input['position'] ?? $current['position']),
            'delete' => !empty($input['delete']),
        ]);
    }
}

$blockForms = [];
$playlistForms = [];
foreach ($homepage['categories'] as $category) {
    foreach ($category['items'] as $item) {
        $key = (string)$item['id'];
        $item['key'] = $key;
        $item['category'] = (string)$category['id'];
        $item['delete'] = false;
        if ($item['section_type'] === 'custom') {
            $blockForms[$key] = $item;
        } elseif ($item['section_type'] === 'playlist') {
            $playlistForms[$key] = $item;
        }
    }
}

foreach (['custom' => 'blocks', 'playlist' => 'playlists'] as $type => $field) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($_POST[$field] ?? null)) {
        continue;
    }
    foreach ($_POST[$field] as $rawKey => $input) {
        $key = (string)$rawKey;
        if (!is_array($input)) {
            continue;
        }
        $forms = $type === 'custom' ? $blockForms : $playlistForms;
        if (!isset($forms[$key]) && !bookfind_homepage_is_new_block_key($key)) {
            continue;
        }
        $current = $forms[$key] ?? [
            'id' => null,
            'section_type' => $type,
            'category' => '',
            'position' => count($forms) + 1,
            'enabled' => 1,
            'image_path' => null,
            'books' => [],
        ];
        $merged = array_merge($current, [
            'key' => $key,
            'category' => is_string($input['category'] ?? null) ? $input['category'] : '',
            'title' => is_string($input['title'] ?? null) ? $input['title'] : '',
            'body' => is_string($input['body'] ?? null) ? $input['body'] : '',
            'position' => (int)($input['position'] ?? $current['position']),
            'enabled' => isset($input['enabled']) ? 1 : 0,
            'delete' => !empty($input['delete']),
        ]);
        if ($type === 'custom') {
            $merged['link_label'] = is_string($input['link_label'] ?? null) ? $input['link_label'] : '';
            $merged['link_url'] = is_string($input['link_url'] ?? null) ? $input['link_url'] : '';
            $merged['clear_image'] = !empty($input['clear_image']);
        } else {
            $merged['books'] = is_array($input['book_ids'] ?? null)
                ? array_map('intval', $input['book_ids'])
                : [];
        }
        if ($type === 'custom') {
            $blockForms[$key] = $merged;
        } else {
            $playlistForms[$key] = $merged;
        }
    }
}

$sectionLabels = [
    'stats' => bookfind_translate('Library statistics'),
    'popular' => bookfind_translate('Most borrowed books'),
    'steps' => bookfind_translate('How does it work?'),
    'cta' => bookfind_translate('Sign-up invitation'),
];
$orderedSections = $homepage['sections'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sectionInputs = is_array($_POST['sections'] ?? null) ? $_POST['sections'] : [];
    $orderedSections = bookfind_homepage_section_form_state($orderedSections, $sectionInputs);
}
usort($orderedSections, static function ($left, $right) {
    return [$left['position'], $left['id'] ?? 0] <=> [$right['position'], $right['id'] ?? 0];
});
uasort($categoryForms, static function ($left, $right) {
    return [$left['position'], $left['id'] ?? 0] <=> [$right['position'], $right['id'] ?? 0];
});
uasort($blockForms, static function ($left, $right) {
    return [$left['position'], $left['id'] ?? 0] <=> [$right['position'], $right['id'] ?? 0];
});
uasort($playlistForms, static function ($left, $right) {
    return [$left['position'], $left['id'] ?? 0] <=> [$right['position'], $right['id'] ?? 0];
});
$homepageSectionForms = [];
foreach ($orderedSections as $section) {
    $key = $section['section_key'];
    if (!isset($sectionLabels[$key])) {
        continue;
    }
    $homepageSectionForms[] = [
        'type' => 'section',
        'key' => $key,
        'label' => $sectionLabels[$key],
        'position' => $section['position'],
        'enabled' => $section['enabled'],
    ];
}
foreach ($categoryForms as $key => $category) {
    $homepageSectionForms[] = [
        'type' => 'category',
        'key' => (string)$key,
        'label' => $category['title'] ?? '',
        'position' => $category['position'],
        'enabled' => $category['enabled'],
    ];
}
usort($homepageSectionForms, static function ($left, $right) {
    $leftPosition = filter_var($left['position'], FILTER_VALIDATE_INT);
    $rightPosition = filter_var($right['position'], FILTER_VALIDATE_INT);
    $leftPosition = $leftPosition === false ? PHP_INT_MAX : (int)$leftPosition;
    $rightPosition = $rightPosition === false ? PHP_INT_MAX : (int)$rightPosition;

    return [$leftPosition, $left['type'] === 'section' ? 0 : 1, (string)$left['key']]
        <=> [$rightPosition, $right['type'] === 'section' ? 0 : 1, (string)$right['key']];
});

?>
<!DOCTYPE html>
<html lang="<?= $GLOBALS['bookfindLocale'] === 'fr_FR' ? 'fr' : 'en'; ?>" data-theme="<?php include ROOT_PATH . '/actions/users/decodeThemeAction.php'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= bookfind_translate('BookFind — Homepage'); ?></title>
    <?php include ROOT_PATH . '/includes/header.php'; ?>
</head>

<body class="admin">
    <?php include ROOT_PATH . '/gestion/includes/navbar.php'; ?>
    <main class="page">
        <div class="container container--wide">
            <div class="page-head">
                <div>
                    <h1 class="page-head__title"><?= bookfind_translate('Homepage customization'); ?></h1>
                    <p class="page-head__sub"><?= bookfind_translate('Choose what visitors see on your school library homepage.'); ?></p>
                </div>
                <button class="btn btn--secondary" type="submit" form="homepageEditor" formaction="<?= url('index.php'); ?>" formmethod="post" formenctype="multipart/form-data" formtarget="_blank" name="previewHomepage" value="1" <?= $homepageError !== null ? 'disabled' : ''; ?>>
                    <?= bookfind_translate('Preview homepage'); ?>
                </button>
            </div>

            <?php if ($homepageFeedback !== null) { ?>
                <div class="alert alert--<?= homepage_escape($homepageFeedback['type']); ?>" role="alert">
                    <svg class="icon"><use href="#i-<?= $homepageFeedback['type'] === 'success' ? 'check' : 'alert'; ?>"/></svg>
                    <div><?= homepage_escape($homepageFeedback['message']); ?></div>
                </div>
            <?php } ?>
            <?php if ($homepageError !== null) { ?>
                <div class="alert alert--danger" role="alert">
                    <svg class="icon"><use href="#i-alert"/></svg>
                    <div><?= homepage_escape($homepageError); ?></div>
                </div>
            <?php } ?>

            <form id="homepageEditor" action="<?= url('gestion/homepage.php'); ?>" method="post" enctype="multipart/form-data" class="homepage-editor">
                <fieldset class="homepage-editor__fieldset" <?= $homepageError !== null ? 'disabled' : ''; ?>>
                    <?= csrf_field(); ?>
                    <section class="card">
                        <div class="card__header"><?= bookfind_translate('School identity'); ?></div>
                        <div class="card__body">
                            <div class="field">
                                <label class="label" for="school_name"><?= bookfind_translate('School name'); ?></label>
                                <input class="input" type="text" id="school_name" name="school_name" maxlength="120" value="<?= homepage_escape($_POST['school_name'] ?? $homepage['settings']['school_name'] ?? ''); ?>">
                            </div>
                            <div class="field">
                                <label class="label" for="school_logo"><?= bookfind_translate('School logo (optional)'); ?></label>
                                <input class="input" type="file" id="school_logo" name="school_logo" accept="image/jpeg,image/png,image/webp">
                                <p class="text-subtle"><?= bookfind_translate('JPEG, PNG, or WebP. The BookFind logo remains in the top navigation.'); ?></p>
                            </div>
                            <?php $schoolLogoUrl = bookfind_homepage_image_url($homepage['settings']['school_logo'] ?? null); ?>
                            <?php if ($schoolLogoUrl !== null) { ?>
                                <div class="homepage-image-preview">
                                    <img src="<?= homepage_escape($schoolLogoUrl); ?>" alt="<?= homepage_escape(bookfind_translate('Current school logo')); ?>">
                                    <label class="check">
                                        <input type="checkbox" name="clear_school_logo" value="1">
                                        <?= bookfind_translate('Remove the current school logo'); ?>
                                    </label>
                                </div>
                            <?php } ?>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card__header"><?= bookfind_translate('Homepage sections'); ?></div>
                        <div class="card__body">
                            <p class="text-subtle"><?= bookfind_translate('Enable sections and choose a position. Drag to reorder them; changing a position shifts the other sections automatically.'); ?></p>
                            <div class="homepage-section-list" id="homepageSections">
                                <?php foreach ($homepageSectionForms as $item) {
                                    $key = $item['key'];
                                    $isCategory = $item['type'] === 'category'; ?>
                                    <div class="homepage-section-row homepage-section-row--sortable" data-homepage-section-row <?= $isCategory ? 'data-homepage-category-key="' . homepage_escape($key) . '" data-default-title="' . homepage_escape(bookfind_translate('New category')) . '"' : ''; ?>>
                                        <button class="homepage-sort-handle" type="button" draggable="true" aria-label="<?= homepage_escape(bookfind_translate('Drag to reorder')); ?>">
                                            <span aria-hidden="true">↕</span>
                                        </button>
                                        <label class="check">
                                            <?php if ($isCategory) { ?>
                                                <input type="checkbox" name="categories[<?= homepage_escape($key); ?>][enabled]" value="1" <?= !empty($item['enabled']) ? 'checked' : ''; ?>>
                                                <?= bookfind_translate('Category'); ?>:
                                                <span data-category-section-title><?= homepage_escape($item['label'] !== '' ? $item['label'] : bookfind_translate('New category')); ?></span>
                                            <?php } else { ?>
                                                <input type="checkbox" name="sections[<?= homepage_escape($key); ?>][enabled]" value="1" <?= !empty($item['enabled']) ? 'checked' : ''; ?>>
                                                <?= homepage_escape($item['label']); ?>
                                            <?php } ?>
                                        </label>
                                        <label class="homepage-position">
                                            <span><?= bookfind_translate('Position'); ?></span>
                                            <input class="input homepage-top-position" type="number" min="1" max="<?= count($homepageSectionForms); ?>" name="<?= $isCategory ? 'categories[' . homepage_escape($key) . '][position]' : 'sections[' . homepage_escape($key) . '][position]'; ?>" value="<?= homepage_escape($item['position']); ?>" required>
                                        </label>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card__header"><?= bookfind_translate('Homepage categories'); ?></div>
                        <div class="card__body">
                            <p class="text-subtle"><?= bookfind_translate('Categories appear alongside the built-in sections and contain custom blocks or reading lists.'); ?></p>
                            <div class="homepage-category-list" id="homepageCategories">
                                <?php foreach ($categoryForms as $key => $category) { ?>
                                    <article class="homepage-category-editor">
                                        <div class="homepage-block__head">
                                            <h2><?= bookfind_translate('Category'); ?></h2>
                                            <?php if ($category['id'] !== null) { ?>
                                                <label class="check homepage-block__remove">
                                                    <input type="checkbox" name="categories[<?= homepage_escape($key); ?>][delete]" value="1" <?= !empty($category['delete']) ? 'checked' : ''; ?>>
                                                    <?= bookfind_translate('Remove this category'); ?>
                                                </label>
                                            <?php } ?>
                                        </div>
                                        <div class="field">
                                            <label class="label" for="category-title-<?= homepage_escape($key); ?>"><?= bookfind_translate('Category name'); ?></label>
                                            <input class="input" id="category-title-<?= homepage_escape($key); ?>" type="text" name="categories[<?= homepage_escape($key); ?>][title]" maxlength="120" value="<?= homepage_escape($category['title'] ?? ''); ?>" data-category-title>
                                        </div>
                                    </article>
                                <?php } ?>
                            </div>
                            <button class="btn btn--secondary mt-3" type="button" id="addHomepageCategory"><?= bookfind_translate('Add a category'); ?></button>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card__header"><?= bookfind_translate('Custom information blocks'); ?></div>
                        <div class="card__body">
                            <p class="text-subtle"><?= bookfind_translate('Create announcements, event posters, or other information. Text is displayed as plain text; HTML is not accepted.'); ?></p>
                            <div class="homepage-block-list" id="homepageBlocks">
                                <?php foreach ($blockForms as $key => $block) {
                                    $isExisting = $block['id'] !== null;
                                    $blockImageUrl = bookfind_homepage_image_url($block['image_path'] ?? null); ?>
                                    <article class="homepage-block">
                                        <div class="homepage-block__head">
                                            <h2><?= bookfind_translate('Information block'); ?></h2>
                                            <?php if ($isExisting) { ?>
                                                <label class="check homepage-block__remove">
                                                    <input type="checkbox" name="blocks[<?= homepage_escape($key); ?>][delete]" value="1" <?= !empty($block['delete']) ? 'checked' : ''; ?>>
                                                    <?= bookfind_translate('Remove this block'); ?>
                                                </label>
                                            <?php } ?>
                                        </div>
                                        <div class="grid grid--2">
                                            <div class="field">
                                                <label class="label" for="block-title-<?= homepage_escape($key); ?>"><?= bookfind_translate('Block title'); ?></label>
                                                <input class="input" id="block-title-<?= homepage_escape($key); ?>" type="text" name="blocks[<?= homepage_escape($key); ?>][title]" maxlength="160" value="<?= homepage_escape($block['title'] ?? ''); ?>">
                                            </div>
                                            <div class="field">
                                                <label class="label" for="block-category-<?= homepage_escape($key); ?>"><?= bookfind_translate('Category'); ?></label>
                                                <select class="select" id="block-category-<?= homepage_escape($key); ?>" name="blocks[<?= homepage_escape($key); ?>][category]" data-category-select>
                                                    <option value=""><?= bookfind_translate('--- Select a category ---'); ?></option>
                                                    <?php foreach ($categoryForms as $categoryKey => $category) { ?>
                                                        <option value="<?= homepage_escape($categoryKey); ?>" <?= (string)$block['category'] === (string)$categoryKey ? 'selected' : ''; ?>><?= homepage_escape($category['title'] ?? ''); ?></option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="field">
                                            <label class="label" for="block-body-<?= homepage_escape($key); ?>"><?= bookfind_translate('Text'); ?></label>
                                            <textarea class="textarea" id="block-body-<?= homepage_escape($key); ?>" name="blocks[<?= homepage_escape($key); ?>][body]" rows="4" maxlength="5000"><?= homepage_escape($block['body'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="field">
                                            <label class="label" for="block-image-<?= homepage_escape($key); ?>"><?= bookfind_translate('Image (optional)'); ?></label>
                                            <input class="input" id="block-image-<?= homepage_escape($key); ?>" type="file" name="block_image_<?= homepage_escape($key); ?>" accept="image/jpeg,image/png,image/webp">
                                            <?php if ($blockImageUrl !== null) { ?>
                                                <div class="homepage-image-preview">
                                                    <img src="<?= homepage_escape($blockImageUrl); ?>" alt="<?= homepage_escape($block['title']); ?>">
                                                    <label class="check">
                                                        <input type="checkbox" name="blocks[<?= homepage_escape($key); ?>][clear_image]" value="1" <?= !empty($block['clear_image']) ? 'checked' : ''; ?>>
                                                        <?= bookfind_translate('Remove this image'); ?>
                                                    </label>
                                                </div>
                                            <?php } ?>
                                        </div>
                                        <div class="grid grid--2">
                                            <div class="field">
                                                <label class="label" for="block-link-label-<?= homepage_escape($key); ?>"><?= bookfind_translate('Link label (optional)'); ?></label>
                                                <input class="input" id="block-link-label-<?= homepage_escape($key); ?>" type="text" name="blocks[<?= homepage_escape($key); ?>][link_label]" maxlength="100" value="<?= homepage_escape($block['link_label'] ?? ''); ?>">
                                            </div>
                                            <div class="field">
                                                <label class="label" for="block-link-url-<?= homepage_escape($key); ?>"><?= bookfind_translate('Link URL (optional)'); ?></label>
                                                <input class="input" id="block-link-url-<?= homepage_escape($key); ?>" type="text" name="blocks[<?= homepage_escape($key); ?>][link_url]" maxlength="2048" value="<?= homepage_escape($block['link_url'] ?? ''); ?>">
                                            </div>
                                        </div>
                                        <div class="homepage-section-row">
                                            <label class="check">
                                                <input type="checkbox" name="blocks[<?= homepage_escape($key); ?>][enabled]" value="1" <?= !empty($block['enabled']) ? 'checked' : ''; ?>>
                                                <?= bookfind_translate('Show this block'); ?>
                                            </label>
                                            <label class="homepage-position">
                                                <span><?= bookfind_translate('Position in category'); ?></span>
                                                <input class="input homepage-item-position" type="number" min="1" max="999" name="blocks[<?= homepage_escape($key); ?>][position]" value="<?= (int)$block['position']; ?>" required>
                                            </label>
                                        </div>
                                    </article>
                                <?php } ?>
                            </div>
                            <button class="btn btn--secondary mt-3" type="button" id="addHomepageBlock"><?= bookfind_translate('Add an information block'); ?></button>
                        </div>
                    </section>

                    <section class="card">
                        <div class="card__header"><?= bookfind_translate('Themed reading lists'); ?></div>
                        <div class="card__body">
                            <p class="text-subtle"><?= bookfind_translate('Create themed lists using books already in the catalog, and assign each list to a category.'); ?></p>
                            <div class="homepage-block-list" id="homepagePlaylists">
                                <?php foreach ($playlistForms as $key => $playlist) {
                                    $isExisting = $playlist['id'] !== null;
                                    $selectedBooks = [];
                                    foreach ($playlist['books'] ?? [] as $selectedBook) {
                                        $selectedBooks[] = (int)(is_array($selectedBook) ? ($selectedBook['id'] ?? 0) : $selectedBook);
                                    }
                                    $selectedBooks = array_values(array_unique($selectedBooks)); ?>
                                    <article class="homepage-block homepage-playlist-editor">
                                        <div class="homepage-block__head">
                                            <h2><?= bookfind_translate('Reading list'); ?></h2>
                                            <?php if ($isExisting) { ?>
                                                <label class="check homepage-block__remove">
                                                    <input type="checkbox" name="playlists[<?= homepage_escape($key); ?>][delete]" value="1" <?= !empty($playlist['delete']) ? 'checked' : ''; ?>>
                                                    <?= bookfind_translate('Remove this reading list'); ?>
                                                </label>
                                            <?php } ?>
                                        </div>
                                        <div class="grid grid--2">
                                            <div class="field">
                                                <label class="label" for="playlist-title-<?= homepage_escape($key); ?>"><?= bookfind_translate('List title'); ?></label>
                                                <input class="input" id="playlist-title-<?= homepage_escape($key); ?>" type="text" name="playlists[<?= homepage_escape($key); ?>][title]" maxlength="160" value="<?= homepage_escape($playlist['title'] ?? ''); ?>">
                                            </div>
                                            <div class="field">
                                                <label class="label" for="playlist-category-<?= homepage_escape($key); ?>"><?= bookfind_translate('Category'); ?></label>
                                                <select class="select" id="playlist-category-<?= homepage_escape($key); ?>" name="playlists[<?= homepage_escape($key); ?>][category]" data-category-select>
                                                    <option value=""><?= bookfind_translate('--- Select a category ---'); ?></option>
                                                    <?php foreach ($categoryForms as $categoryKey => $category) { ?>
                                                        <option value="<?= homepage_escape($categoryKey); ?>" <?= (string)$playlist['category'] === (string)$categoryKey ? 'selected' : ''; ?>><?= homepage_escape($category['title'] ?? ''); ?></option>
                                                    <?php } ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="field">
                                            <label class="label" for="playlist-body-<?= homepage_escape($key); ?>"><?= bookfind_translate('List description (optional)'); ?></label>
                                            <textarea class="textarea" id="playlist-body-<?= homepage_escape($key); ?>" name="playlists[<?= homepage_escape($key); ?>][body]" rows="3" maxlength="5000"><?= homepage_escape($playlist['body'] ?? ''); ?></textarea>
                                        </div>
                                        <div class="field">
                                            <button class="btn btn--secondary" type="button" data-modal-open="homepageBookPicker" data-book-picker-target="playlist-books-<?= homepage_escape($key); ?>" data-book-picker-name="playlists[<?= homepage_escape($key); ?>][book_ids][]">
                                                <?= bookfind_translate('Books in this list'); ?> (<span data-book-picker-count><?= count($selectedBooks); ?></span>)
                                            </button>
                                            <div class="homepage-book-selection" id="playlist-books-<?= homepage_escape($key); ?>">
                                                <?php foreach (array_unique($selectedBooks) as $selectedBookId) { ?>
                                                    <div class="homepage-book-selection__item">
                                                        <input type="hidden" name="playlists[<?= homepage_escape($key); ?>][book_ids][]" value="<?= (int)$selectedBookId; ?>">
                                                        <span><?= homepage_escape($bookLabels[(string)$selectedBookId] ?? ('#' . $selectedBookId)); ?></span>
                                                    </div>
                                                <?php } ?>
                                            </div>
                                        </div>
                                        <div class="homepage-section-row">
                                            <label class="check">
                                                <input type="checkbox" name="playlists[<?= homepage_escape($key); ?>][enabled]" value="1" <?= !empty($playlist['enabled']) ? 'checked' : ''; ?>>
                                                <?= bookfind_translate('Show this list'); ?>
                                            </label>
                                            <label class="homepage-position">
                                                <span><?= bookfind_translate('Position in category'); ?></span>
                                                <input class="input homepage-item-position" type="number" min="1" max="999" name="playlists[<?= homepage_escape($key); ?>][position]" value="<?= (int)$playlist['position']; ?>" required>
                                            </label>
                                        </div>
                                    </article>
                                <?php } ?>
                            </div>
                            <button class="btn btn--secondary mt-3" type="button" id="addHomepagePlaylist"><?= bookfind_translate('Add a reading list'); ?></button>
                        </div>
                    </section>

                    <div class="homepage-editor__actions">
                        <button class="btn btn--primary" type="submit" name="saveHomepage" value="1"><?= bookfind_translate('Save homepage settings'); ?></button>
                    </div>
                </fieldset>
            </form>

            <template id="homepageCategoryTemplate">
                <article class="homepage-category-editor">
                    <div class="homepage-block__head">
                        <h2><?= bookfind_translate('Category'); ?></h2>
                        <button class="btn btn--secondary homepage-block__remove" type="button" data-category-remove="__KEY__"><?= bookfind_translate('Remove this category'); ?></button>
                    </div>
                    <div class="field">
                        <label class="label" for="category-title-__KEY__"><?= bookfind_translate('Category name'); ?></label>
                        <input class="input" id="category-title-__KEY__" type="text" name="categories[__KEY__][title]" maxlength="120" data-category-title>
                    </div>
                </article>
            </template>

            <template id="homepageCategorySectionTemplate">
                <div class="homepage-section-row homepage-section-row--sortable" data-homepage-section-row data-homepage-category-key="__KEY__" data-default-title="<?= homepage_escape(bookfind_translate('New category')); ?>">
                    <button class="homepage-sort-handle" type="button" draggable="true" aria-label="<?= homepage_escape(bookfind_translate('Drag to reorder')); ?>">
                        <span aria-hidden="true">↕</span>
                    </button>
                    <label class="check">
                        <input type="checkbox" name="categories[__KEY__][enabled]" value="1" checked>
                        <?= bookfind_translate('Category'); ?>:
                        <span data-category-section-title><?= bookfind_translate('New category'); ?></span>
                    </label>
                    <label class="homepage-position">
                        <span><?= bookfind_translate('Position'); ?></span>
                        <input class="input homepage-top-position" type="number" min="1" max="1" name="categories[__KEY__][position]" value="1" required>
                    </label>
                </div>
            </template>

            <template id="homepageBlockTemplate">
                <article class="homepage-block">
                    <div class="homepage-block__head">
                        <h2><?= bookfind_translate('Information block'); ?></h2>
                        <button class="btn btn--secondary homepage-block__remove" type="button" data-homepage-item-remove><?= bookfind_translate('Remove this block'); ?></button>
                    </div>
                    <div class="grid grid--2">
                        <div class="field">
                            <label class="label" for="block-title-__KEY__"><?= bookfind_translate('Block title'); ?></label>
                            <input class="input" id="block-title-__KEY__" type="text" name="blocks[__KEY__][title]" maxlength="160">
                        </div>
                        <div class="field">
                            <label class="label" for="block-category-__KEY__"><?= bookfind_translate('Category'); ?></label>
                            <select class="select" id="block-category-__KEY__" name="blocks[__KEY__][category]" data-category-select>
                                <option value=""><?= bookfind_translate('--- Select a category ---'); ?></option>
                                <?php foreach ($categoryForms as $categoryKey => $category) { ?>
                                    <option value="<?= homepage_escape($categoryKey); ?>"><?= homepage_escape($category['title'] ?? ''); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label class="label" for="block-body-__KEY__"><?= bookfind_translate('Text'); ?></label>
                        <textarea class="textarea" id="block-body-__KEY__" name="blocks[__KEY__][body]" rows="4" maxlength="5000"></textarea>
                    </div>
                    <div class="field">
                        <label class="label" for="block-image-__KEY__"><?= bookfind_translate('Image (optional)'); ?></label>
                        <input class="input" id="block-image-__KEY__" type="file" name="block_image___KEY__" accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="grid grid--2">
                        <div class="field">
                            <label class="label" for="block-link-label-__KEY__"><?= bookfind_translate('Link label (optional)'); ?></label>
                            <input class="input" id="block-link-label-__KEY__" type="text" name="blocks[__KEY__][link_label]" maxlength="100">
                        </div>
                        <div class="field">
                            <label class="label" for="block-link-url-__KEY__"><?= bookfind_translate('Link URL (optional)'); ?></label>
                            <input class="input" id="block-link-url-__KEY__" type="text" name="blocks[__KEY__][link_url]" maxlength="2048">
                        </div>
                    </div>
                    <div class="homepage-section-row">
                        <label class="check">
                            <input type="checkbox" name="blocks[__KEY__][enabled]" value="1" checked>
                            <?= bookfind_translate('Show this block'); ?>
                        </label>
                        <label class="homepage-position">
                            <span><?= bookfind_translate('Position in category'); ?></span>
                            <input class="input homepage-item-position" type="number" min="1" max="999" name="blocks[__KEY__][position]" value="1" required>
                        </label>
                    </div>
                </article>
            </template>

            <template id="homepagePlaylistTemplate">
                <article class="homepage-block homepage-playlist-editor">
                    <div class="homepage-block__head">
                        <h2><?= bookfind_translate('Reading list'); ?></h2>
                        <button class="btn btn--secondary homepage-block__remove" type="button" data-homepage-item-remove><?= bookfind_translate('Remove this reading list'); ?></button>
                    </div>
                    <div class="grid grid--2">
                        <div class="field">
                            <label class="label" for="playlist-title-__KEY__"><?= bookfind_translate('List title'); ?></label>
                            <input class="input" id="playlist-title-__KEY__" type="text" name="playlists[__KEY__][title]" maxlength="160">
                        </div>
                        <div class="field">
                            <label class="label" for="playlist-category-__KEY__"><?= bookfind_translate('Category'); ?></label>
                            <select class="select" id="playlist-category-__KEY__" name="playlists[__KEY__][category]" data-category-select>
                                <option value=""><?= bookfind_translate('--- Select a category ---'); ?></option>
                                <?php foreach ($categoryForms as $categoryKey => $category) { ?>
                                    <option value="<?= homepage_escape($categoryKey); ?>"><?= homepage_escape($category['title'] ?? ''); ?></option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>
                    <div class="field">
                        <label class="label" for="playlist-body-__KEY__"><?= bookfind_translate('List description (optional)'); ?></label>
                        <textarea class="textarea" id="playlist-body-__KEY__" name="playlists[__KEY__][body]" rows="3" maxlength="5000"></textarea>
                    </div>
                    <div class="field">
                        <button class="btn btn--secondary" type="button" data-modal-open="homepageBookPicker" data-book-picker-target="playlist-books-__KEY__" data-book-picker-name="playlists[__KEY__][book_ids][]">
                            <?= bookfind_translate('Books in this list'); ?> (<span data-book-picker-count>0</span>)
                        </button>
                        <div class="homepage-book-selection" id="playlist-books-__KEY__"></div>
                    </div>
                    <div class="homepage-section-row">
                        <label class="check">
                            <input type="checkbox" name="playlists[__KEY__][enabled]" value="1" checked>
                            <?= bookfind_translate('Show this list'); ?>
                        </label>
                        <label class="homepage-position">
                            <span><?= bookfind_translate('Position in category'); ?></span>
                            <input class="input homepage-item-position" type="number" min="1" max="999" name="playlists[__KEY__][position]" value="1" required>
                        </label>
                    </div>
                </article>
            </template>

            <div class="modal" id="homepageBookPicker" data-book-picker-modal aria-hidden="true">
                <div class="modal__backdrop">
                    <section class="modal__dialog homepage-book-picker__dialog" role="dialog" aria-modal="true" aria-labelledby="homepageBookPickerTitle">
                        <div class="modal__header">
                            <h2 class="modal__title" id="homepageBookPickerTitle"><?= bookfind_translate('Books in this list'); ?></h2>
                            <button class="modal__close" type="button" data-modal-close aria-label="<?= homepage_escape(bookfind_translate('Close')); ?>">&times;</button>
                        </div>
                        <div class="modal__body">
                            <input class="input" type="search" data-book-picker-search data-autofocus placeholder="<?= homepage_escape(bookfind_translate('Filter books')); ?>" aria-label="<?= homepage_escape(bookfind_translate('Filter books')); ?>">
                            <div class="homepage-book-picker__list" data-book-picker-list>
                                <?php foreach ($books as $book) {
                                    $bookLabel = $bookLabels[(string)$book['id']]; ?>
                                    <label class="homepage-book-option">
                                        <input type="checkbox" data-book-picker-book value="<?= (int)$book['id']; ?>" data-book-label="<?= homepage_escape($bookLabel); ?>">
                                        <span><?= homepage_escape($bookLabel); ?></span>
                                    </label>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="modal__footer">
                            <button class="btn btn--primary" type="button" data-book-picker-apply data-modal-close><?= bookfind_translate('Apply'); ?></button>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </main>
    <script nonce="<?= homepage_escape($_SESSION['csp_nonce'] ?? ''); ?>">
        var homepageCounter = 0;
        function homepageKey() {
            return 'new_' + Date.now() + '_' + homepageCounter++;
        }
        function homepageMaximum(selector) {
            var fields = document.querySelectorAll(selector);
            var maximum = 0;
            for (var index = 0; index < fields.length; index++) {
                maximum = Math.max(maximum, parseInt(fields[index].value, 10) || 0);
            }
            return maximum;
        }
        var homepageDefaultCategoryTitle = <?= json_encode(bookfind_translate('New category'), JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
        function homepageUpdateCategoryOptions(key, title) {
            var visibleTitle = title || homepageDefaultCategoryTitle;
            var selects = document.querySelectorAll('[data-category-select]');
            for (var index = 0; index < selects.length; index++) {
                var option = selects[index].querySelector('option[value="' + key + '"]');
                if (!option) {
                    option = document.createElement('option');
                    option.value = key;
                    selects[index].appendChild(option);
                }
                option.textContent = visibleTitle;
            }
            var templates = document.querySelectorAll('template');
            for (var templateIndex = 0; templateIndex < templates.length; templateIndex++) {
                var templateSelects = templates[templateIndex].content.querySelectorAll('[data-category-select]');
                for (var selectIndex = 0; selectIndex < templateSelects.length; selectIndex++) {
                    var templateOption = templateSelects[selectIndex].querySelector('option[value="' + key + '"]');
                    if (!templateOption) {
                        templateOption = document.createElement('option');
                        templateOption.value = key;
                        templateSelects[selectIndex].appendChild(templateOption);
                    }
                    templateOption.textContent = visibleTitle;
                }
            }
            var categoryRows = document.querySelectorAll('[data-homepage-category-key]');
            for (var rowIndex = 0; rowIndex < categoryRows.length; rowIndex++) {
                if (categoryRows[rowIndex].getAttribute('data-homepage-category-key') === key) {
                    categoryRows[rowIndex].querySelector('[data-category-section-title]').textContent = visibleTitle;
                }
            }
        }
        document.getElementById('addHomepageCategory').addEventListener('click', function () {
            var key = homepageKey();
            var html = document.getElementById('homepageCategoryTemplate').innerHTML.replace(/__KEY__/g, key);
            document.getElementById('homepageCategories').insertAdjacentHTML('beforeend', html);
            html = document.getElementById('homepageCategorySectionTemplate').innerHTML.replace(/__KEY__/g, key);
            document.getElementById('homepageSections').insertAdjacentHTML('beforeend', html);
            homepageUpdateTopLevelPositions();
            homepageUpdateCategoryOptions(key, '');
            document.getElementById('category-title-' + key).focus();
        });
        document.getElementById('homepageCategories').addEventListener('input', function (event) {
            if (event.target.matches('[data-category-title]')) {
                var key = event.target.name.match(/^categories\[([^\]]+)\]/)[1];
                homepageUpdateCategoryOptions(key, event.target.value);
            }
        });
        document.getElementById('homepageCategories').addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-category-remove]');
            if (!removeButton) {
                return;
            }
            var key = removeButton.getAttribute('data-category-remove');
            var categoryEditor = document.getElementById('category-title-' + key).closest('.homepage-category-editor');
            if (categoryEditor) {
                categoryEditor.remove();
            }
            var categoryRows = document.querySelectorAll('[data-homepage-category-key]');
            for (var rowIndex = 0; rowIndex < categoryRows.length; rowIndex++) {
                if (categoryRows[rowIndex].getAttribute('data-homepage-category-key') === key) {
                    categoryRows[rowIndex].remove();
                    break;
                }
            }
            var selects = document.querySelectorAll('[data-category-select]');
            for (var selectIndex = 0; selectIndex < selects.length; selectIndex++) {
                if (selects[selectIndex].value === key) {
                    selects[selectIndex].value = '';
                }
                var option = selects[selectIndex].querySelector('option[value="' + key + '"]');
                if (option) {
                    option.remove();
                }
            }
            var templates = document.querySelectorAll('template');
            for (var templateIndex = 0; templateIndex < templates.length; templateIndex++) {
                var templateOptions = templates[templateIndex].content.querySelectorAll('[data-category-select] option');
                for (var optionIndex = 0; optionIndex < templateOptions.length; optionIndex++) {
                    if (templateOptions[optionIndex].value === key) {
                        templateOptions[optionIndex].remove();
                    }
                }
            }
            homepageUpdateTopLevelPositions();
        });
        document.getElementById('homepageEditor').addEventListener('click', function (event) {
            var removeButton = event.target.closest('[data-homepage-item-remove]');
            if (!removeButton) {
                return;
            }
            var item = removeButton.closest('.homepage-block');
            if (item) {
                item.remove();
            }
        });
        var homepageSections = document.getElementById('homepageSections');
        var homepageDraggedSection = null;
        function homepageUpdateTopLevelPositions() {
            var rows = homepageSections.querySelectorAll('[data-homepage-section-row]');
            var maximum = rows.length;
            for (var index = 0; index < rows.length; index++) {
                var position = rows[index].querySelector('.homepage-top-position');
                position.max = maximum;
                position.value = index + 1;
            }
        }
        homepageSections.addEventListener('change', function (event) {
            if (!event.target.matches('.homepage-top-position')) {
                return;
            }
            var row = event.target.closest('[data-homepage-section-row]');
            var rows = Array.prototype.slice.call(homepageSections.querySelectorAll('[data-homepage-section-row]'));
            var currentIndex = rows.indexOf(row);
            var requestedPosition = Number(event.target.value);
            if (!Number.isInteger(requestedPosition)) {
                requestedPosition = currentIndex + 1;
            }
            var targetIndex = Math.max(0, Math.min(rows.length - 1, requestedPosition - 1));
            if (targetIndex < currentIndex) {
                homepageSections.insertBefore(row, rows[targetIndex]);
            } else if (targetIndex > currentIndex) {
                homepageSections.insertBefore(row, rows[targetIndex].nextElementSibling);
            }
            homepageUpdateTopLevelPositions();
        });
        homepageSections.addEventListener('dragstart', function (event) {
            var handle = event.target.closest('.homepage-sort-handle');
            if (!handle) {
                event.preventDefault();
                return;
            }
            homepageDraggedSection = handle.closest('[data-homepage-section-row]');
            homepageDraggedSection.classList.add('homepage-section-row--dragging');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'homepage-section');
        });
        homepageSections.addEventListener('dragover', function (event) {
            var target = event.target.closest('[data-homepage-section-row]');
            if (!homepageDraggedSection || !target || target === homepageDraggedSection) {
                return;
            }
            event.preventDefault();
            var bounds = target.getBoundingClientRect();
            var insertAfter = event.clientY > bounds.top + bounds.height / 2;
            homepageSections.insertBefore(homepageDraggedSection, insertAfter ? target.nextElementSibling : target);
        });
        homepageSections.addEventListener('drop', function (event) {
            if (homepageDraggedSection) {
                event.preventDefault();
                homepageUpdateTopLevelPositions();
            }
        });
        homepageSections.addEventListener('dragend', function () {
            if (homepageDraggedSection) {
                homepageDraggedSection.classList.remove('homepage-section-row--dragging');
                homepageDraggedSection = null;
                homepageUpdateTopLevelPositions();
            }
        });
        document.getElementById('addHomepageBlock').addEventListener('click', function () {
            var key = homepageKey();
            var html = document.getElementById('homepageBlockTemplate').innerHTML.replace(/__KEY__/g, key);
            html = html.replace('name="blocks[' + key + '][position]" value="1"', 'name="blocks[' + key + '][position]" value="' + (homepageMaximum('.homepage-item-position') + 1) + '"');
            document.getElementById('homepageBlocks').insertAdjacentHTML('beforeend', html);
        });
        document.getElementById('addHomepagePlaylist').addEventListener('click', function () {
            var key = homepageKey();
            var html = document.getElementById('homepagePlaylistTemplate').innerHTML.replace(/__KEY__/g, key);
            html = html.replace('name="playlists[' + key + '][position]" value="1"', 'name="playlists[' + key + '][position]" value="' + (homepageMaximum('.homepage-item-position') + 1) + '"');
            document.getElementById('homepagePlaylists').insertAdjacentHTML('beforeend', html);
        });
        function homepageFilterBooks(search) {
            var filter = search.value.toLocaleLowerCase();
            var options = document.querySelectorAll('[data-book-picker-book]');
            for (var index = 0; index < options.length; index++) {
                var option = options[index];
                option.parentElement.hidden = option.getAttribute('data-book-label').toLocaleLowerCase().indexOf(filter) === -1;
            }
        }
        document.addEventListener('click', function (event) {
            var pickerTrigger = event.target.closest('[data-book-picker-target]');
            if (pickerTrigger) {
                var picker = document.querySelector('[data-book-picker-modal]');
                var selection = document.getElementById(pickerTrigger.getAttribute('data-book-picker-target'));
                if (!picker || !selection) {
                    return;
                }

                var selectedIds = {};
                var selectedInputs = selection.querySelectorAll('input[type="hidden"]');
                for (var selectedIndex = 0; selectedIndex < selectedInputs.length; selectedIndex++) {
                    selectedIds[selectedInputs[selectedIndex].value] = true;
                }
                var options = picker.querySelectorAll('[data-book-picker-book]');
                for (var optionIndex = 0; optionIndex < options.length; optionIndex++) {
                    options[optionIndex].checked = Boolean(selectedIds[options[optionIndex].value]);
                }
                var search = picker.querySelector('[data-book-picker-search]');
                search.value = '';
                homepageFilterBooks(search);
                picker.dataset.targetId = selection.id;
                picker.dataset.inputName = pickerTrigger.getAttribute('data-book-picker-name');
                picker.homepageBookPickerTrigger = pickerTrigger;
                return;
            }

            var applyButton = event.target.closest('[data-book-picker-apply]');
            if (!applyButton) {
                return;
            }
            var picker = applyButton.closest('[data-book-picker-modal]');
            var selection = picker && document.getElementById(picker.dataset.targetId);
            if (!picker || !selection || !picker.dataset.inputName) {
                return;
            }

            while (selection.firstChild) {
                selection.removeChild(selection.firstChild);
            }
            var selectedBooks = picker.querySelectorAll('[data-book-picker-book]:checked');
            for (var bookIndex = 0; bookIndex < selectedBooks.length; bookIndex++) {
                var checkbox = selectedBooks[bookIndex];
                var item = document.createElement('div');
                item.className = 'homepage-book-selection__item';
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = picker.dataset.inputName;
                input.value = checkbox.value;
                var label = document.createElement('span');
                label.textContent = checkbox.getAttribute('data-book-label');
                item.appendChild(input);
                item.appendChild(label);
                selection.appendChild(item);
            }
            var count = picker.homepageBookPickerTrigger.querySelector('[data-book-picker-count]');
            if (count) {
                count.textContent = selectedBooks.length;
            }
        });
        document.addEventListener('input', function (event) {
            if (!event.target.matches('[data-book-picker-search]')) {
                return;
            }
            homepageFilterBooks(event.target);
        });
    </script>
    <?php include ROOT_PATH . '/includes/footer.php'; ?>
</body>

</html>
