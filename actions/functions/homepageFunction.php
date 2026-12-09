<?php

require_once ROOT_PATH . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/gettextFunction.php';

function bookfind_homepage_section_definitions(): array
{
    return [
        'stats' => [
            'type' => 'stats',
            'title' => bookfind_translate('Library statistics'),
            'position' => 1,
        ],
        'popular' => [
            'type' => 'popular',
            'title' => bookfind_translate('Featured books'),
            'position' => 2,
        ],
        'steps' => [
            'type' => 'steps',
            'title' => bookfind_translate('How does it work?'),
            'position' => 3,
        ],
        'cta' => [
            'type' => 'cta',
            'title' => bookfind_translate('Ready to explore the catalog?'),
            'position' => 4,
        ],
    ];
}

function bookfind_homepage_default(): array
{
    $sections = [];
    foreach (bookfind_homepage_section_definitions() as $key => $definition) {
        $sections[] = [
            'id' => null,
            'section_key' => $key,
            'section_type' => $definition['type'],
            'title' => '',
            'body' => '',
            'image_path' => null,
            'link_label' => '',
            'link_url' => '',
            'enabled' => 1,
            'position' => $definition['position'],
        ];
    }

    return [
        'settings' => ['school_name' => '', 'school_logo' => null],
        'sections' => $sections,
        'categories' => [],
    ];
}

function bookfind_homepage_schema_exists(PDO $db): bool
{
    $statement = $db->query(
        "SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE()
           AND table_name IN (
               'homepage_settings',
               'homepage_sections',
               'homepage_categories',
               'homepage_playlist_books'
           )"
    );

    if ((int)$statement->fetchColumn() !== 4) {
        return false;
    }

    $column = $db->query(
        "SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'homepage_sections'
           AND column_name = 'category_id'"
    );

    return (int)$column->fetchColumn() === 1;
}

function bookfind_homepage_ensure_schema(PDO $db): void
{
    $db->exec(
        "CREATE TABLE IF NOT EXISTS homepage_settings (
            id TINYINT UNSIGNED NOT NULL,
            school_name VARCHAR(120) NOT NULL DEFAULT '',
            school_logo VARCHAR(255) DEFAULT NULL,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS homepage_categories (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            category_key VARCHAR(40) NOT NULL,
            title VARCHAR(120) NOT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            position INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY homepage_categories_key (category_key),
            KEY homepage_categories_order (position, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS homepage_sections (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            section_key VARCHAR(80) NOT NULL,
            section_type VARCHAR(24) NOT NULL,
            category_id INT UNSIGNED DEFAULT NULL,
            title VARCHAR(160) NOT NULL DEFAULT '',
            body TEXT NOT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            link_label VARCHAR(100) NOT NULL DEFAULT '',
            link_url VARCHAR(2048) NOT NULL DEFAULT '',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            position INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY homepage_sections_key (section_key),
            KEY homepage_sections_order (position, id),
            KEY homepage_sections_category_order (category_id, position, id),
            CONSTRAINT homepage_sections_category
                FOREIGN KEY (category_id) REFERENCES homepage_categories (id)
                ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );
    $db->exec(
        "CREATE TABLE IF NOT EXISTS homepage_playlist_books (
            section_id INT UNSIGNED NOT NULL,
            book_id INT NOT NULL,
            position INT NOT NULL DEFAULT 0,
            PRIMARY KEY (section_id, book_id),
            KEY homepage_playlist_books_order (section_id, position, book_id),
            CONSTRAINT homepage_playlist_books_section
                FOREIGN KEY (section_id) REFERENCES homepage_sections (id)
                ON DELETE CASCADE,
            CONSTRAINT homepage_playlist_books_book
                FOREIGN KEY (book_id) REFERENCES books (id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    $column = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'homepage_sections'
           AND column_name = 'category_id'"
    );
    $column->execute();
    if ((int)$column->fetchColumn() === 0) {
        $db->exec('ALTER TABLE homepage_sections ADD COLUMN category_id INT UNSIGNED DEFAULT NULL');
    }

    $index = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.statistics
         WHERE table_schema = DATABASE()
           AND table_name = 'homepage_sections'
           AND index_name = 'homepage_sections_category_order'"
    );
    $index->execute();
    if ((int)$index->fetchColumn() === 0) {
        $db->exec('ALTER TABLE homepage_sections ADD KEY homepage_sections_category_order (category_id, position, id)');
    }

    $foreignKey = $db->prepare(
        "SELECT COUNT(*) FROM information_schema.key_column_usage
         WHERE constraint_schema = DATABASE()
           AND table_name = 'homepage_sections'
           AND column_name = 'category_id'
           AND referenced_table_name = 'homepage_categories'"
    );
    $foreignKey->execute();
    if ((int)$foreignKey->fetchColumn() === 0) {
        $db->exec(
            'ALTER TABLE homepage_sections
             ADD CONSTRAINT homepage_sections_category
             FOREIGN KEY (category_id) REFERENCES homepage_categories (id)
             ON DELETE RESTRICT'
        );
    }

    $db->exec('INSERT IGNORE INTO homepage_settings (id) VALUES (1)');
    $insert = $db->prepare(
        "INSERT IGNORE INTO homepage_sections
            (section_key, section_type, title, body, link_label, link_url, enabled, position)
         VALUES (:section_key, :section_type, '', '', '', '', 1, :position)"
    );

    foreach (bookfind_homepage_section_definitions() as $key => $definition) {
        $insert->execute([
            'section_key' => $key,
            'section_type' => $definition['type'],
            'position' => $definition['position'],
        ]);
    }

    $legacyBlocks = $db->query(
        "SELECT COUNT(*) FROM homepage_sections
         WHERE section_type = 'custom' AND category_id IS NULL"
    );
    if ((int)$legacyBlocks->fetchColumn() > 0) {
        $position = (int)$db->query(
            "SELECT COALESCE(MAX(position), 0) + 1
             FROM homepage_sections WHERE section_type <> 'custom'"
        )->fetchColumn();
        $category = $db->prepare(
            "INSERT IGNORE INTO homepage_categories (category_key, title, enabled, position)
             VALUES ('general', :title, 1, :position)"
        );
        $category->execute([
            'title' => bookfind_translate('General'),
            'position' => $position,
        ]);
        $categoryId = (int)$db->query(
            "SELECT id FROM homepage_categories WHERE category_key = 'general'"
        )->fetchColumn();
        $assign = $db->prepare(
            "UPDATE homepage_sections SET category_id = :category_id
             WHERE section_type = 'custom' AND category_id IS NULL"
        );
        $assign->execute(['category_id' => $categoryId]);

        $legacy = $db->prepare(
            "SELECT id FROM homepage_sections
             WHERE section_type = 'custom' AND category_id = :category_id
             ORDER BY position, id"
        );
        $legacy->execute(['category_id' => $categoryId]);
        $updatePosition = $db->prepare(
            'UPDATE homepage_sections SET position = :position WHERE id = :id'
        );
        foreach ($legacy->fetchAll(PDO::FETCH_COLUMN) as $index => $sectionId) {
            $updatePosition->execute(['position' => $index + 1, 'id' => $sectionId]);
        }
    }
}

function bookfind_homepage_load(PDO $db): array
{
    $homepage = bookfind_homepage_default();

    try {
        if (!bookfind_homepage_schema_exists($db)) {
            return $homepage;
        }

        $settings = $db->query(
            'SELECT school_name, school_logo FROM homepage_settings WHERE id = 1'
        )->fetch(PDO::FETCH_ASSOC);
        if (is_array($settings)) {
            $homepage['settings'] = $settings;
        }

        $categories = $db->query(
            'SELECT id, category_key, title, enabled, position
             FROM homepage_categories ORDER BY position, id'
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($categories as &$category) {
            $category['id'] = (int)$category['id'];
            $category['enabled'] = (int)$category['enabled'];
            $category['position'] = (int)$category['position'];
            $category['items'] = [];
        }
        unset($category);
        $categoryIndexes = [];
        foreach ($categories as $index => $category) {
            $categoryIndexes[(string)$category['id']] = $index;
        }
        $homepage['categories'] = $categories;

        $rows = $db->query(
            'SELECT id, section_key, section_type, category_id, title, body, image_path,
                    link_label, link_url, enabled, position
             FROM homepage_sections ORDER BY position, id'
        )->fetchAll(PDO::FETCH_ASSOC);

        if ($rows !== []) {
            $definitions = bookfind_homepage_section_definitions();
            $homepage['sections'] = [];
            foreach ($rows as $row) {
                if ($row['section_type'] === 'custom' || $row['section_type'] === 'playlist') {
                    $categoryKey = (string)($row['category_id'] ?? '');
                    if (!isset($categoryIndexes[$categoryKey])) {
                        continue;
                    }

                    $row['id'] = (int)$row['id'];
                    $row['category_id'] = (int)$row['category_id'];
                    $row['enabled'] = (int)$row['enabled'];
                    $row['position'] = (int)$row['position'];
                    $row['books'] = [];
                    $homepage['categories'][$categoryIndexes[$categoryKey]]['items'][] = $row;
                    continue;
                }

                if ($row['section_type'] !== 'custom' && !isset($definitions[$row['section_key']])) {
                    continue;
                }

                if ($row['section_type'] !== 'custom' && $row['title'] === '') {
                    $row['title'] = $definitions[$row['section_key']]['title'];
                }

                $row['id'] = $row['id'] === null ? null : (int)$row['id'];
                $row['enabled'] = (int)$row['enabled'];
                $row['position'] = (int)$row['position'];
                $homepage['sections'][] = $row;
            }
        }

        $playlistBooks = $db->query(
            "SELECT pb.section_id, pb.book_id, b.title, b.author, b.type, b.genre, b.series, b.volume, b.status
             FROM homepage_playlist_books pb
             JOIN homepage_sections hs ON hs.id = pb.section_id AND hs.section_type = 'playlist'
             JOIN books b ON b.id = pb.book_id
             ORDER BY pb.section_id, pb.position, b.title"
        )->fetchAll(PDO::FETCH_ASSOC);
        $categoryItems = [];
        foreach ($homepage['categories'] as $categoryIndex => $category) {
            foreach ($category['items'] as $itemIndex => $item) {
                if ($item['section_type'] === 'playlist') {
                    $categoryItems[(string)$item['id']] = [$categoryIndex, $itemIndex];
                }
            }
        }
        foreach ($playlistBooks as $book) {
            $sectionId = (string)$book['section_id'];
            if (isset($categoryItems[$sectionId])) {
                [$categoryIndex, $itemIndex] = $categoryItems[$sectionId];
                $book['id'] = (int)$book['book_id'];
                unset($book['book_id'], $book['section_id']);
                $homepage['categories'][$categoryIndex]['items'][$itemIndex]['books'][] = $book;
            }
        }
        foreach ($homepage['categories'] as &$category) {
            usort($category['items'], static function ($left, $right) {
                return [$left['position'], $left['id']] <=> [$right['position'], $right['id']];
            });
        }
        unset($category);
    } catch (PDOException $exception) {
        error_log('BookFind could not load homepage configuration: ' . $exception->getMessage());
    }

    return $homepage;
}

function bookfind_homepage_is_new_block_key(string $key): bool
{
    return preg_match('/\Anew_[0-9]+_[0-9]+\z/', $key) === 1;
}

function bookfind_homepage_resequence_positions(array $items): array
{
    usort($items, static function ($left, $right) {
        $requestedComparison = (int)$left['requested_position'] <=> (int)$right['requested_position'];
        if ($requestedComparison !== 0) {
            return $requestedComparison;
        }

        $leftMoved = (int)$left['requested_position'] !== (int)$left['old_position'];
        $rightMoved = (int)$right['requested_position'] !== (int)$right['old_position'];
        if ($leftMoved !== $rightMoved) {
            return $leftMoved ? -1 : 1;
        }

        return [(int)$left['old_position'], (string)$left['key']]
            <=> [(int)$right['old_position'], (string)$right['key']];
    });

    foreach ($items as $index => &$item) {
        $item['position'] = $index + 1;
    }
    unset($item);

    return $items;
}

function bookfind_homepage_section_form_state(array $sections, array $inputs): array
{
    foreach ($sections as &$section) {
        $key = (string)($section['section_key'] ?? '');
        $input = $inputs[$key] ?? [];
        if (!is_array($input)) {
            $input = [];
        }

        if (is_scalar($input['position'] ?? null)) {
            $section['position'] = (string)$input['position'];
        }
        $enabled = $input['enabled'] ?? null;
        $section['enabled'] = is_scalar($enabled) && (string)$enabled === '1' ? 1 : 0;
    }
    unset($section);

    return $sections;
}

function bookfind_homepage_preview(array $homepage, array $post, array $files, ?PDO $db = null): array
{
    if (!is_string($post['school_name'] ?? null)) {
        throw new InvalidArgumentException(bookfind_translate('The homepage settings are invalid.'));
    }

    $normalizePosition = static function ($value, int $fallback): int {
        $position = filter_var($value, FILTER_VALIDATE_INT);
        return $position !== false && $position >= 1 && $position <= 999 ? $position : $fallback;
    };
    $sectionOldPositions = [];
    foreach ($homepage['sections'] as $section) {
        $sectionOldPositions[$section['section_key']] = (int)$section['position'];
    }
    $homepage['settings']['school_name'] = trim($post['school_name']);
    $schoolLogoPreview = bookfind_homepage_preview_image($files['school_logo'] ?? []);
    if ($schoolLogoPreview !== null) {
        $homepage['settings']['school_logo_preview'] = $schoolLogoPreview;
    } elseif (!empty($post['clear_school_logo'])) {
        $homepage['settings']['school_logo'] = null;
        unset($homepage['settings']['school_logo_preview']);
    }

    $sectionInputs = is_array($post['sections'] ?? null) ? $post['sections'] : [];
    $homepage['sections'] = bookfind_homepage_section_form_state($homepage['sections'], $sectionInputs);
    foreach ($homepage['sections'] as &$section) {
        $oldPosition = $sectionOldPositions[$section['section_key']] ?? (int)$section['position'];
        $section['position'] = $normalizePosition($section['position'], $oldPosition);
    }
    unset($section);

    $categories = [];
    foreach ($homepage['categories'] as $category) {
        $key = (string)$category['id'];
        $category['key'] = $key;
        $category['_old_position'] = (int)$category['position'];
        $category['items'] = [];
        $categories[$key] = $category;
    }

    $categoryInputs = $post['categories'] ?? [];
    if (!is_array($categoryInputs) || count($categoryInputs) > 50) {
        throw new InvalidArgumentException(bookfind_translate('The homepage category settings are invalid.'));
    }
    foreach ($categoryInputs as $rawKey => $input) {
        $key = (string)$rawKey;
        if (!is_array($input)) {
            continue;
        }
        if (!isset($categories[$key]) && !bookfind_homepage_is_new_block_key($key)) {
            continue;
        }
        if (!empty($input['delete'])) {
            unset($categories[$key]);
            continue;
        }

        $current = $categories[$key] ?? [
            'id' => null,
            'category_key' => $key,
            'items' => [],
            'enabled' => 1,
            'position' => 1,
            '_old_position' => 1,
        ];
        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        if ($current['id'] === null && $title === '') {
            continue;
        }
        $current['_old_position'] = (int)($current['_old_position'] ?? $current['position'] ?? 1);
        $current['key'] = $key;
        $current['title'] = $title;
        $current['enabled'] = isset($input['enabled']) ? 1 : 0;
        $current['position'] = $normalizePosition($input['position'] ?? null, $current['_old_position']);
        $current['items'] = [];
        $categories[$key] = $current;
    }

    $existingItems = ['custom' => [], 'playlist' => []];
    foreach ($homepage['categories'] as $category) {
        foreach ($category['items'] as $item) {
            $existingItems[$item['section_type']][(string)$item['id']] = $item;
        }
    }

    $itemInputs = [
        'custom' => $post['blocks'] ?? [],
        'playlist' => $post['playlists'] ?? [],
    ];
    if (!is_array($itemInputs['custom']) || count($itemInputs['custom']) > 24
        || !is_array($itemInputs['playlist']) || count($itemInputs['playlist']) > 80) {
        throw new InvalidArgumentException(bookfind_translate('The homepage content is invalid.'));
    }

    $items = [];
    foreach ($itemInputs as $type => $inputs) {
        foreach ($inputs as $rawKey => $input) {
            $key = (string)$rawKey;
            if (!is_array($input)) {
                continue;
            }
            $isExisting = isset($existingItems[$type][$key]);
            if (!$isExisting && !bookfind_homepage_is_new_block_key($key)) {
                continue;
            }
            if (!empty($input['delete'])) {
                continue;
            }

            $current = $isExisting ? $existingItems[$type][$key] : [
                'id' => null,
                'section_type' => $type,
                'category_id' => null,
                'category' => '',
                'position' => 1,
                'enabled' => 1,
                'image_path' => null,
                'books' => [],
                'link_label' => '',
                'link_url' => '',
            ];
            $categoryKey = is_string($input['category'] ?? null)
                ? $input['category']
                : (string)($current['category_id'] ?? '');
            $current['key'] = $key;
            $current['category'] = $categoryKey;
            $current['title'] = is_string($input['title'] ?? null) ? $input['title'] : (string)($current['title'] ?? '');
            $current['body'] = is_string($input['body'] ?? null) ? $input['body'] : (string)($current['body'] ?? '');
            $current['_old_position'] = (int)($current['_old_position'] ?? $current['position'] ?? 1);
            $current['position'] = $normalizePosition($input['position'] ?? null, $current['_old_position']);
            $current['enabled'] = isset($input['enabled']) ? 1 : 0;

            if ($type === 'custom') {
                $current['link_label'] = is_string($input['link_label'] ?? null)
                    ? $input['link_label']
                    : (string)($current['link_label'] ?? '');
                $current['link_url'] = bookfind_homepage_validate_link(
                    is_string($input['link_url'] ?? null) ? $input['link_url'] : (string)($current['link_url'] ?? '')
                );
                $imagePreview = bookfind_homepage_preview_image(bookfind_homepage_block_upload($files, $key) ?? []);
                if ($imagePreview !== null) {
                    $current['preview_image_url'] = $imagePreview;
                } elseif (!empty($input['clear_image'])) {
                    $current['image_path'] = null;
                    unset($current['preview_image_url']);
                }
            } else {
                $bookIds = is_array($input['book_ids'] ?? null) ? $input['book_ids'] : [];
                $current['books'] = bookfind_homepage_preview_books($db, $bookIds);
            }

            $hasCustomContent = $type === 'custom'
                && ($current['link_label'] !== '' || $current['link_url'] !== '' || isset($current['preview_image_url']));
            $hasPlaylistContent = $type === 'playlist' && $current['books'] !== [];
            $isBlankNew = !$isExisting
                && trim($current['title']) === ''
                && trim($current['body']) === ''
                && !$hasCustomContent
                && !$hasPlaylistContent;
            if ($isBlankNew || !isset($categories[$categoryKey])) {
                continue;
            }
            if ($current['title'] === '' && $isExisting) {
                $current['title'] = (string)($existingItems[$type][$key]['title'] ?? '');
            }
            $items[] = $current;
        }
    }

    foreach ($existingItems as $typeItems) {
        foreach ($typeItems as $key => $item) {
            $wasSubmitted = isset($itemInputs[$item['section_type']][$key]);
            if ($wasSubmitted || !isset($categories[(string)($item['category_id'] ?? '')])) {
                continue;
            }
            $item['key'] = $key;
            $item['category'] = (string)$item['category_id'];
            $items[] = $item;
        }
    }

    $topLevel = [];
    foreach ($homepage['sections'] as $index => $section) {
        $topLevel[] = [
            'key' => 'section:' . $section['section_key'],
            'kind' => 'section',
            'index' => $index,
            'old_position' => $sectionOldPositions[$section['section_key']] ?? (int)$section['position'],
            'requested_position' => $section['position'],
        ];
    }
    foreach ($categories as $key => $category) {
        $topLevel[] = [
            'key' => 'category:' . $key,
            'kind' => 'category',
            'category_key' => $key,
            'old_position' => (int)($category['_old_position'] ?? $category['position'] ?? 1),
            'requested_position' => $category['position'],
        ];
    }
    foreach (bookfind_homepage_resequence_positions($topLevel) as $entry) {
        if ($entry['kind'] === 'section') {
            $homepage['sections'][$entry['index']]['position'] = $entry['position'];
        } else {
            $categories[$entry['category_key']]['position'] = $entry['position'];
        }
    }

    $itemsByCategory = [];
    foreach ($items as $index => $item) {
        $itemsByCategory[$item['category']][] = [
            'key' => (string)$item['section_type'] . ':' . (string)($item['id'] ?? $item['key']),
            'item_index' => $index,
            'old_position' => (int)($item['_old_position'] ?? $item['position'] ?? 1),
            'requested_position' => $item['position'] ?? 1,
        ];
    }
    foreach ($itemsByCategory as $categoryKey => $group) {
        foreach (bookfind_homepage_resequence_positions($group) as $entry) {
            $items[$entry['item_index']]['position'] = $entry['position'];
            $categories[$categoryKey]['items'][] = $items[$entry['item_index']];
        }
    }

    $homepage['categories'] = array_values($categories);
    return $homepage;
}

function bookfind_homepage_preview_image(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)
        || !is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException(bookfind_translate('The image could not be uploaded.'));
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file($file['tmp_name']);
    if (!is_array($imageInfo)
        || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
        || ($imageInfo['mime'] ?? '') !== $mime) {
        throw new InvalidArgumentException(bookfind_translate('Use a JPEG, PNG, or WebP image.'));
    }
    if (!bookfind_homepage_image_dimensions_are_allowed((int)$imageInfo[0], (int)$imageInfo[1])) {
        throw new InvalidArgumentException(bookfind_translate('The image dimensions are too large.'));
    }

    $contents = file_get_contents($file['tmp_name']);
    if ($contents === false || $contents === '') {
        throw new InvalidArgumentException(bookfind_translate('The image could not be uploaded.'));
    }

    return 'data:' . $mime . ';base64,' . base64_encode($contents);
}

function bookfind_homepage_preview_books(?PDO $db, array $bookIds): array
{
    if (!$db instanceof PDO || $bookIds === []) {
        return [];
    }

    $ids = [];
    foreach ($bookIds as $bookId) {
        if (is_scalar($bookId) && ctype_digit((string)$bookId) && (int)$bookId > 0) {
            $ids[] = (int)$bookId;
        }
    }
    $ids = array_values(array_unique($ids));
    if ($ids === []) {
        return [];
    }

    $statement = $db->prepare(
        'SELECT id, title, author, type, genre, series, volume, status
         FROM books WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
    );
    $statement->execute($ids);
    $booksById = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $book) {
        $book['id'] = (int)$book['id'];
        $booksById[(string)$book['id']] = $book;
    }

    $books = [];
    foreach ($ids as $id) {
        if (isset($booksById[(string)$id])) {
            $books[] = $booksById[(string)$id];
        }
    }
    return $books;
}

function bookfind_homepage_image_dimensions_are_allowed(int $width, int $height): bool
{
    $maximumDimension = 12000;
    $maximumPixels = 50000000;

    return $width > 0
        && $height > 0
        && $width <= $maximumDimension
        && $height <= $maximumDimension
        && $width <= intdiv($maximumPixels, $height);
}

function bookfind_homepage_save(PDO $db, array $homepage, array $post, array $files): void
{
    $existingCategories = [];
    foreach ($homepage['categories'] as $category) {
        $existingCategories[(string)$category['id']] = $category;
    }

    $existingItems = [];
    foreach ($homepage['categories'] as $category) {
        foreach ($category['items'] as $item) {
            $existingItems[$item['section_type']][(string)$item['id']] = $item;
        }
    }

    $newUploadPaths = [];
    try {
        if (!is_string($post['school_name'] ?? null)) {
            throw new InvalidArgumentException(bookfind_translate('The homepage settings are invalid.'));
        }
        $schoolName = trim($post['school_name']);
        if (mb_strlen($schoolName) > 120) {
            throw new InvalidArgumentException(bookfind_translate('The school name must be 120 characters or fewer.'));
        }

        $definitions = bookfind_homepage_section_definitions();
        $sectionInputs = $post['sections'] ?? null;
        if (!is_array($sectionInputs)) {
            throw new InvalidArgumentException(bookfind_translate('The homepage section settings are invalid.'));
        }

        $sectionUpdates = [];
        $topLevel = [];
        foreach ($definitions as $key => $definition) {
            $input = $sectionInputs[$key] ?? null;
            if (!is_array($input)) {
                throw new InvalidArgumentException(bookfind_translate('The homepage section settings are invalid.'));
            }
            $requestedPosition = filter_var($input['position'] ?? null, FILTER_VALIDATE_INT);
            if ($requestedPosition === false || $requestedPosition < 1 || $requestedPosition > 999) {
                throw new InvalidArgumentException(bookfind_translate('Enter a position from 1 to 999.'));
            }

            $sectionUpdates[$key] = [
                'enabled' => isset($input['enabled']) && (string)$input['enabled'] === '1' ? 1 : 0,
            ];
            $oldPosition = $definition['position'];
            foreach ($homepage['sections'] as $section) {
                if ($section['section_key'] === $key) {
                    $oldPosition = (int)$section['position'];
                    break;
                }
            }
            $topLevel[] = [
                'key' => 'section:' . $key,
                'kind' => 'section',
                'section_key' => $key,
                'old_position' => $oldPosition,
                'requested_position' => $requestedPosition,
            ];
        }

        $categoryInputs = $post['categories'] ?? [];
        if (!is_array($categoryInputs) || count($categoryInputs) > 50) {
            throw new InvalidArgumentException(bookfind_translate('You can create up to 50 homepage categories.'));
        }
        $categories = [];
        foreach ($categoryInputs as $rawKey => $input) {
            $key = (string)$rawKey;
            if (!is_array($input)) {
                throw new InvalidArgumentException(bookfind_translate('The homepage category settings are invalid.'));
            }

            $isExisting = ctype_digit($key);
            if ($isExisting && !isset($existingCategories[$key])) {
                throw new InvalidArgumentException(bookfind_translate('The homepage category settings are invalid.'));
            }
            if (!$isExisting && !bookfind_homepage_is_new_block_key($key)) {
                throw new InvalidArgumentException(bookfind_translate('The homepage category settings are invalid.'));
            }
            if (!empty($input['delete'])) {
                if (!$isExisting) {
                    throw new InvalidArgumentException(bookfind_translate('The homepage category settings are invalid.'));
                }
                $categories[$key] = ['key' => $key, 'id' => (int)$key, 'delete' => true];
                continue;
            }

            $title = trim(is_string($input['title'] ?? null) ? $input['title'] : '');
            if (!$isExisting && $title === '') {
                continue;
            }
            $requestedPosition = filter_var($input['position'] ?? null, FILTER_VALIDATE_INT);
            if ($title === '' || mb_strlen($title) > 120 || $requestedPosition === false || $requestedPosition < 1 || $requestedPosition > 999) {
                throw new InvalidArgumentException(bookfind_translate('Enter a category name and a position from 1 to 999.'));
            }
            $oldPosition = $isExisting ? (int)$existingCategories[$key]['position'] : $requestedPosition;
            $categories[$key] = [
                'key' => $key,
                'id' => $isExisting ? (int)$key : null,
                'title' => $title,
                'enabled' => isset($input['enabled']) && (string)$input['enabled'] === '1' ? 1 : 0,
                'old_position' => $oldPosition,
                'requested_position' => $requestedPosition,
            ];
            $topLevel[] = [
                'key' => 'category:' . $key,
                'kind' => 'category',
                'category_key' => $key,
                'old_position' => $oldPosition,
                'requested_position' => $requestedPosition,
            ];
        }
        foreach ($existingCategories as $key => $category) {
            if (!isset($categories[$key])) {
                $categories[$key] = [
                    'key' => $key,
                    'id' => (int)$key,
                    'title' => $category['title'],
                    'enabled' => (int)$category['enabled'],
                    'old_position' => (int)$category['position'],
                    'requested_position' => (int)$category['position'],
                ];
                $topLevel[] = [
                    'key' => 'category:' . $key,
                    'kind' => 'category',
                    'category_key' => $key,
                    'old_position' => (int)$category['position'],
                    'requested_position' => (int)$category['position'],
                ];
            }
        }

        $blockInputs = $post['blocks'] ?? [];
        $playlistInputs = $post['playlists'] ?? [];
        if (!is_array($blockInputs) || !is_array($playlistInputs) || count($blockInputs) > 24 || count($playlistInputs) > 80) {
            throw new InvalidArgumentException(bookfind_translate('The homepage content is invalid.'));
        }

        $bookIds = array_fill_keys(
            array_map('strval', $db->query('SELECT id FROM books')->fetchAll(PDO::FETCH_COLUMN)),
            true
        );
        $items = [];
        $deletedCounts = ['custom' => 0, 'playlist' => 0];
        foreach (['custom' => $blockInputs, 'playlist' => $playlistInputs] as $type => $inputs) {
            foreach ($inputs as $rawKey => $input) {
                $key = (string)$rawKey;
                if (!is_array($input)) {
                    throw new InvalidArgumentException(bookfind_translate('The homepage content settings are invalid.'));
                }

                $isExisting = ctype_digit($key);
                if ($isExisting && !isset($existingItems[$type][$key])) {
                    throw new InvalidArgumentException(bookfind_translate('The homepage content settings are invalid.'));
                }
                if (!$isExisting && !bookfind_homepage_is_new_block_key($key)) {
                    throw new InvalidArgumentException(bookfind_translate('The homepage content settings are invalid.'));
                }
                if (!empty($input['delete'])) {
                    if (!$isExisting) {
                        throw new InvalidArgumentException(bookfind_translate('The homepage content settings are invalid.'));
                    }
                    $items[] = ['type' => $type, 'key' => $key, 'id' => (int)$key, 'delete' => true];
                    $deletedCounts[$type]++;
                    continue;
                }

                $title = trim(is_string($input['title'] ?? null) ? $input['title'] : '');
                $body = trim(is_string($input['body'] ?? null) ? $input['body'] : '');
                $categoryKey = is_string($input['category'] ?? null) ? $input['category'] : '';
                $requestedPosition = filter_var($input['position'] ?? null, FILTER_VALIDATE_INT);
                if ($requestedPosition === false || $requestedPosition < 1 || $requestedPosition > 999) {
                    throw new InvalidArgumentException(bookfind_translate('Enter a position from 1 to 999.'));
                }

                $item = [
                    'type' => $type,
                    'key' => $key,
                    'id' => $isExisting ? (int)$key : null,
                    'category_key' => $categoryKey,
                    'title' => $title,
                    'body' => $body,
                    'position' => $requestedPosition,
                    'old_position' => $isExisting ? (int)$existingItems[$type][$key]['position'] : $requestedPosition,
                    'enabled' => isset($input['enabled']) && (string)$input['enabled'] === '1' ? 1 : 0,
                    'requested_position' => $requestedPosition,
                ];

                if ($type === 'custom') {
                    $item['link_label'] = trim(is_string($input['link_label'] ?? null) ? $input['link_label'] : '');
                    $item['link_url'] = bookfind_homepage_validate_link(is_string($input['link_url'] ?? null) ? $input['link_url'] : '');
                    $item['upload'] = bookfind_homepage_block_upload($files, $key);
                    $item['clear_image'] = !empty($input['clear_image']);
                    $isBlankNew = !$isExisting && $title === '' && $body === '' && $item['link_label'] === '' && $item['link_url'] === '' && $item['upload'] === null;
                    if ($isBlankNew) {
                        continue;
                    }
                    if ($title === '' || mb_strlen($title) > 160 || mb_strlen($body) > 5000 || mb_strlen($item['link_label']) > 100) {
                        throw new InvalidArgumentException(bookfind_translate('Each custom block needs a title. Text is limited to 5,000 characters.'));
                    }
                    if (($item['link_label'] === '') !== ($item['link_url'] === '')) {
                        throw new InvalidArgumentException(bookfind_translate('Enter both a link label and a link URL, or leave both empty.'));
                    }
                    $currentImage = $isExisting ? ($existingItems[$type][$key]['image_path'] ?? null) : null;
                    $item['image_path'] = !empty($item['upload'])
                        ? null
                        : ($item['clear_image'] ? null : $currentImage);
                } else {
                    $selectedBookIds = $input['book_ids'] ?? [];
                    if (!is_array($selectedBookIds) || count($selectedBookIds) > 100) {
                        throw new InvalidArgumentException(bookfind_translate('Choose up to 100 books for each reading list.'));
                    }
                    $item['book_ids'] = [];
                    foreach ($selectedBookIds as $bookId) {
                        if (!is_scalar($bookId) || !ctype_digit((string)$bookId) || !isset($bookIds[(string)$bookId])) {
                            throw new InvalidArgumentException(bookfind_translate('A selected book is not in the catalog.'));
                        }
                        if (!in_array((int)$bookId, $item['book_ids'], true)) {
                            $item['book_ids'][] = (int)$bookId;
                        }
                    }
                    $isBlankNew = !$isExisting && $title === '' && $body === '' && $item['book_ids'] === [];
                    if ($isBlankNew) {
                        continue;
                    }
                    if ($title === '' || mb_strlen($title) > 160 || mb_strlen($body) > 5000 || $item['book_ids'] === []) {
                        throw new InvalidArgumentException(bookfind_translate('Each reading list needs a title and at least one book.'));
                    }
                }

                if (!isset($categories[$categoryKey])) {
                    throw new InvalidArgumentException(bookfind_translate('Choose a valid category for each homepage item.'));
                }
                if (!empty($categories[$categoryKey]['delete'])) {
                    throw new InvalidArgumentException(bookfind_translate('Move or remove the items in a category before deleting it.'));
                }
                $items[] = $item;
            }
        }

        foreach ($existingItems as $type => $typeItems) {
            foreach ($typeItems as $key => $existingItem) {
                $wasSubmitted = false;
                foreach ($items as $item) {
                    if ($item['type'] === $type && $item['key'] === $key) {
                        $wasSubmitted = true;
                        break;
                    }
                }
                if (!$wasSubmitted) {
                    $items[] = [
                        'type' => $type,
                        'key' => $key,
                        'id' => (int)$key,
                        'category_key' => (string)$existingItem['category_id'],
                        'title' => $existingItem['title'],
                        'body' => $existingItem['body'],
                        'position' => (int)$existingItem['position'],
                        'old_position' => (int)$existingItem['position'],
                        'requested_position' => (int)$existingItem['position'],
                        'enabled' => (int)$existingItem['enabled'],
                        'link_label' => $existingItem['link_label'] ?? '',
                        'link_url' => $existingItem['link_url'] ?? '',
                        'image_path' => $existingItem['image_path'] ?? null,
                        'book_ids' => array_map('intval', array_column($existingItem['books'] ?? [], 'id')),
                        'upload' => null,
                        'clear_image' => false,
                    ];
                }
            }
        }

        $liveBlockCount = count($existingItems['custom'] ?? []) - $deletedCounts['custom'];
        $newBlockCount = count(array_filter($items, static function ($item) {
            return $item['type'] === 'custom' && $item['id'] === null;
        }));
        if ($liveBlockCount + $newBlockCount > 12) {
            throw new InvalidArgumentException(bookfind_translate('You can configure up to 12 custom homepage blocks.'));
        }
        $livePlaylistCount = count($existingItems['playlist'] ?? []) - $deletedCounts['playlist'];
        $newPlaylistCount = count(array_filter($items, static function ($item) {
            return $item['type'] === 'playlist' && $item['id'] === null;
        }));
        if ($livePlaylistCount + $newPlaylistCount > 40) {
            throw new InvalidArgumentException(bookfind_translate('You can configure up to 40 reading lists.'));
        }

        foreach ($categories as $key => $category) {
            if (empty($category['delete'])) {
                continue;
            }
            foreach ($items as $item) {
                if (empty($item['delete']) && $item['category_key'] === $key) {
                    throw new InvalidArgumentException(bookfind_translate('Move or remove the items in a category before deleting it.'));
                }
            }
        }

        $orderedTopLevel = bookfind_homepage_resequence_positions($topLevel);
        foreach ($orderedTopLevel as $entry) {
            if ($entry['kind'] === 'section') {
                $sectionUpdates[$entry['section_key']]['position'] = $entry['position'];
            } else {
                $categories[$entry['category_key']]['position'] = $entry['position'];
            }
        }
        $categoryItems = [];
        foreach ($items as $index => $item) {
            if (!empty($item['delete'])) {
                continue;
            }
            $categoryItems[$item['category_key']][] = [
                'key' => $index,
                'item_index' => $index,
                'old_position' => $item['old_position'],
                'requested_position' => $item['requested_position'],
            ];
        }
        foreach ($categoryItems as $group) {
            foreach (bookfind_homepage_resequence_positions($group) as $entry) {
                $items[$entry['item_index']]['position'] = $entry['position'];
            }
        }

        $schoolLogoUpload = bookfind_homepage_upload_image($files['school_logo'] ?? []);
        if ($schoolLogoUpload !== null) {
            $newUploadPaths[] = $schoolLogoUpload;
        }
        $schoolLogo = $schoolLogoUpload
            ?? (!empty($post['clear_school_logo']) ? null : ($homepage['settings']['school_logo'] ?? null));

        foreach ($items as &$item) {
            if ($item['type'] !== 'custom' || !empty($item['delete'])) {
                continue;
            }
            $item['uploaded_image_path'] = bookfind_homepage_upload_image($item['upload'] ?? []);
            if ($item['uploaded_image_path'] !== null) {
                $newUploadPaths[] = $item['uploaded_image_path'];
                $item['image_path'] = $item['uploaded_image_path'];
            }
        }
        unset($item);

        $oldImagePaths = [];
        if (!empty($homepage['settings']['school_logo'])) {
            $oldImagePaths[] = $homepage['settings']['school_logo'];
        }
        foreach ($existingItems['custom'] ?? [] as $item) {
            if (!empty($item['image_path'])) {
                $oldImagePaths[] = $item['image_path'];
            }
        }

        $db->beginTransaction();
        $updateSettings = $db->prepare(
            'UPDATE homepage_settings SET school_name = :school_name, school_logo = :school_logo WHERE id = 1'
        );
        $updateSettings->execute(['school_name' => $schoolName, 'school_logo' => $schoolLogo]);

        $updateSection = $db->prepare(
            'UPDATE homepage_sections SET enabled = :enabled, position = :position
             WHERE section_key = :section_key AND section_type = :section_type'
        );
        foreach ($sectionUpdates as $key => $section) {
            $updateSection->execute([
                'enabled' => $section['enabled'],
                'position' => $section['position'],
                'section_key' => $key,
                'section_type' => $definitions[$key]['type'],
            ]);
        }

        $categoryIds = [];
        $insertCategory = $db->prepare(
            'INSERT INTO homepage_categories (category_key, title, enabled, position)
             VALUES (:category_key, :title, :enabled, :position)'
        );
        $updateCategory = $db->prepare(
            'UPDATE homepage_categories SET title = :title, enabled = :enabled, position = :position WHERE id = :id'
        );
        foreach ($categories as $key => $category) {
            if (!empty($category['delete'])) {
                continue;
            }
            if ($category['id'] === null) {
                $insertCategory->execute([
                    'category_key' => 'category-' . bin2hex(random_bytes(12)),
                    'title' => $category['title'],
                    'enabled' => $category['enabled'],
                    'position' => $category['position'],
                ]);
                $categoryIds[$key] = (int)$db->lastInsertId();
            } else {
                $updateCategory->execute([
                    'title' => $category['title'],
                    'enabled' => $category['enabled'],
                    'position' => $category['position'],
                    'id' => $category['id'],
                ]);
                $categoryIds[$key] = $category['id'];
            }
        }

        $deleteSection = $db->prepare('DELETE FROM homepage_sections WHERE id = :id AND section_type = :section_type');
        $updateItem = $db->prepare(
            'UPDATE homepage_sections SET category_id = :category_id, title = :title, body = :body,
                    image_path = :image_path, link_label = :link_label, link_url = :link_url,
                    enabled = :enabled, position = :position
             WHERE id = :id AND section_type = :section_type'
        );
        $insertItem = $db->prepare(
            'INSERT INTO homepage_sections
                (section_key, section_type, category_id, title, body, image_path, link_label, link_url, enabled, position)
             VALUES (:section_key, :section_type, :category_id, :title, :body, :image_path, :link_label, :link_url, :enabled, :position)'
        );
        $deletePlaylistBooks = $db->prepare('DELETE FROM homepage_playlist_books WHERE section_id = :section_id');
        $insertPlaylistBook = $db->prepare(
            'INSERT INTO homepage_playlist_books (section_id, book_id, position) VALUES (:section_id, :book_id, :position)'
        );
        foreach ($items as $item) {
            if (!empty($item['delete'])) {
                $deleteSection->execute(['id' => $item['id'], 'section_type' => $item['type']]);
                continue;
            }

            $categoryId = $categoryIds[$item['category_key']];
            $imagePath = $item['type'] === 'custom' ? $item['image_path'] : null;
            $values = [
                'section_type' => $item['type'],
                'category_id' => $categoryId,
                'title' => $item['title'],
                'body' => $item['body'],
                'image_path' => $imagePath,
                'link_label' => $item['type'] === 'custom' ? $item['link_label'] : '',
                'link_url' => $item['type'] === 'custom' ? $item['link_url'] : '',
                'enabled' => $item['enabled'],
                'position' => $item['position'],
            ];
            if ($item['id'] === null) {
                $values['section_key'] = $item['type'] . '-' . bin2hex(random_bytes(12));
                $insertItem->execute($values);
                $sectionId = (int)$db->lastInsertId();
            } else {
                $values['id'] = $item['id'];
                $updateItem->execute($values);
                $sectionId = $item['id'];
            }

            if ($item['type'] === 'playlist') {
                $deletePlaylistBooks->execute(['section_id' => $sectionId]);
                foreach ($item['book_ids'] as $position => $bookId) {
                    $insertPlaylistBook->execute([
                        'section_id' => $sectionId,
                        'book_id' => $bookId,
                        'position' => $position + 1,
                    ]);
                }
            }
        }

        $deleteCategory = $db->prepare('DELETE FROM homepage_categories WHERE id = :id');
        foreach ($categories as $category) {
            if (!empty($category['delete'])) {
                $deleteCategory->execute(['id' => $category['id']]);
            }
        }
        $db->commit();

        try {
            bookfind_homepage_remove_unused_uploads($db, $oldImagePaths);
        } catch (Throwable $cleanupException) {
            error_log('BookFind could not clean up old homepage images: ' . $cleanupException->getMessage());
        }
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($newUploadPaths !== []) {
            try {
                bookfind_homepage_remove_unused_uploads($db, $newUploadPaths);
            } catch (Throwable $cleanupException) {
                error_log('BookFind could not clean up an unused homepage upload: ' . $cleanupException->getMessage());
            }
        }
        throw $exception;
    }
}

function bookfind_homepage_validate_link(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }
    if (strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
        throw new InvalidArgumentException(bookfind_translate('Enter a valid homepage link.'));
    }

    $scheme = parse_url($value, PHP_URL_SCHEME);
    if ($scheme !== null) {
        if (!in_array(strtolower($scheme), ['http', 'https'], true) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException(bookfind_translate('Enter a valid homepage link.'));
        }
        return $value;
    }

    if (str_starts_with($value, '//') || str_starts_with($value, '\\')) {
        throw new InvalidArgumentException(bookfind_translate('Enter a valid homepage link.'));
    }

    return $value;
}

function bookfind_homepage_link_href(string $value): string
{
    $scheme = parse_url($value, PHP_URL_SCHEME);
    return $scheme === null ? url(ltrim($value, '/')) : $value;
}

function bookfind_homepage_upload_image(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
        throw new InvalidArgumentException(bookfind_translate('The image could not be uploaded.'));
    }

    $temporaryPath = $file['tmp_name'];
    if (!is_uploaded_file($temporaryPath)) {
        throw new InvalidArgumentException(bookfind_translate('The image could not be uploaded.'));
    }

    $size = filesize($temporaryPath);
    if ($size === false || $size < 1) {
        throw new InvalidArgumentException(bookfind_translate('The image could not be uploaded.'));
    }

    $imageInfo = @getimagesize($temporaryPath);
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fileInfo->file($temporaryPath);
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!is_array($imageInfo) || !isset($allowedTypes[$mime]) || ($imageInfo['mime'] ?? '') !== $mime) {
        throw new InvalidArgumentException(bookfind_translate('Use a JPEG, PNG, or WebP image.'));
    }

    $width = (int)$imageInfo[0];
    $height = (int)$imageInfo[1];
    if (!bookfind_homepage_image_dimensions_are_allowed($width, $height)) {
        throw new InvalidArgumentException(bookfind_translate('The image dimensions are too large.'));
    }

    $uploadDirectory = ROOT_PATH . '/assets/uploads/homepage';
    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException(bookfind_translate('The image upload directory could not be created.'));
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mime];
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException(bookfind_translate('The uploaded image could not be saved.'));
    }

    return 'assets/uploads/homepage/' . $filename;
}

function bookfind_homepage_block_upload(array $files, string $key): ?array
{
    $file = $files['block_image_' . $key] ?? null;
    if (!is_array($file)) {
        return null;
    }

    return ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? null : $file;
}

function bookfind_homepage_image_url(?string $path): ?string
{
    if ($path === null || !preg_match('/\Aassets\/uploads\/homepage\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $path)) {
        return null;
    }

    $absolutePath = ROOT_PATH . '/' . $path;
    return is_file($absolutePath) ? asset($path) : null;
}

function bookfind_homepage_remove_unused_uploads(PDO $db, array $candidatePaths): void
{
    $referenced = $db->query(
        "SELECT school_logo AS image_path FROM homepage_settings WHERE school_logo IS NOT NULL
         UNION
         SELECT image_path FROM homepage_sections WHERE image_path IS NOT NULL"
    )->fetchAll(PDO::FETCH_COLUMN);
    $referenced = array_fill_keys($referenced, true);

    foreach (array_unique($candidatePaths) as $path) {
        if (!isset($referenced[$path]) && preg_match('/\Aassets\/uploads\/homepage\/[a-f0-9]{32}\.(?:jpg|png|webp)\z/', $path)) {
            $absolutePath = ROOT_PATH . '/' . $path;
            if (is_file($absolutePath) && !unlink($absolutePath)) {
                error_log('BookFind could not remove an unused homepage image: ' . $path);
            }
        }
    }
}
