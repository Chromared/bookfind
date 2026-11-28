<?php require_once dirname(__DIR__, 3) . '/includes/paths.php'; ?>
<?php
//This file belongs to the BookFind project.
//Copyright (C) 2026 Chromared
//
//This program is free software: you can redistribute it and/or modify
//it under the terms of the GNU Affero General Public License as
//published by the Free Software Foundation, either version 3 of the
//License, or (at your option) any later version.
//
//This program is distributed in the hope that it will be useful,
//but WITHOUT ANY WARRANTY; without even the implied warranty of
//MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//GNU Affero General Public License for more details.
//
//You should have received a copy of the GNU Affero General Public License
//along with this program.  If not, see <https://www.gnu.org/licenses/>.
?>

<?php require_once ROOT_PATH . '/actions/functions/sessionInit.php';
require_once ROOT_PATH . '/actions/database.php';
// For AJAX requests, return 401/403 rather than an HTML page
if (empty($_SESSION['auth'])) {
    http_response_code(401);
    exit();
}
if (!isset($_SESSION['grade']) || $_SESSION['grade'] == '0') {
    http_response_code(403);
    exit();
}
require_once ROOT_PATH . '/actions/functions/conversionDateHour.php';

// Purge old logs: run rarely (approx. 1% of requests)
if (mt_rand(1, 100) === 1) {
    $twoYearsAgo = (new DateTime())->modify('-730 days')->format('Y-m-d H:i:s');
    $query = $db->prepare("DELETE FROM logs WHERE datetime <= ?");
    $query->execute([$twoYearsAgo]);
}

// Pagination/search parameters
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = isset($_GET['per_page']) ? max(1, min(200, (int)$_GET['per_page'])) : 50; // cap 200
$showAll = isset($_GET['show_all']) && ($_GET['show_all'] === '1' || $_GET['show_all'] === 'true');
$q = trim((string)($_GET['q'] ?? ''));

// Build WHERE clause for search (if provided)
$where = '';
$params = [];
if ($q !== '') {
    $like = '%' . str_replace('%', '\\%', $q) . '%';
    $where = 'WHERE (type LIKE ? OR user_name LIKE ? OR comment LIKE ? OR page LIKE ? OR user_ip LIKE ?)';
    $params = [$like, $like, $like, $like, $like];
}

// Calculate total for pagination
$countSql = 'SELECT COUNT(*) AS total FROM logs ' . $where;
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$total = (int) ($countStmt->fetchColumn() ?? 0);

// Reasonable limit if 'show_all' requested
if ($showAll) {
    $perPage = max(100, min(1000, $total));
    $page = 1;
}

$offset = ($page - 1) * $perPage;

// Retrieve only necessary fields
$sql = 'SELECT type, user_name, comment, datetime, UNIX_TIMESTAMP(datetime) AS datetime_timestamp, user_ip, page, user_id FROM logs ' . $where . ' ORDER BY datetime DESC';
if (!$showAll) {
    // MySQL does not always support placeholders for LIMIT/OFFSET depending on configuration.
    // Values are cast to int below to prevent injection.
    $sql .= ' LIMIT ' . ((int)$perPage) . ' OFFSET ' . ((int)$offset);
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
} else {
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
}
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Build output in memory to reduce echo calls
$out = '<div class="stack">';
foreach ($rows as $log) {
    $timestamp = $log['datetime_timestamp'] ?? null;
    $dateFormattee = !is_numeric($timestamp)
        ? bookfind_translate('Invalid date format')
        : '<time data-local-datetime data-local-datetime-seconds datetime="' . gmdate('Y-m-d\TH:i:s\Z', (int) $timestamp) . '">'
            . htmlspecialchars(gmdate('d/m/Y', (int) $timestamp) . ' ' . bookfind_translate('at') . ' ' . gmdate('H:i:s', (int) $timestamp), ENT_QUOTES, 'UTF-8')
            . '</time>';
    $type = htmlspecialchars($log['type'] ?? '', ENT_QUOTES);
    $user_name = htmlspecialchars($log['user_name'] ?? '', ENT_QUOTES);
    // The comment field was sanitized on insertion via SaveLog(); it contains only safe fragments (text + <a>).
    $comment = $log['comment'] ?? '';
    $user_ip = htmlspecialchars($log['user_ip'] ?? '', ENT_QUOTES);
    $storedPage = html_entity_decode($log['page'] ?? '', ENT_QUOTES, 'UTF-8');
    $pageParts = parse_url($storedPage);
    $logPageHref = $storedPage;
    if ($pageParts !== false && !isset($pageParts['scheme']) && !isset($pageParts['host'])) {
        $pagePath = ltrim($pageParts['path'] ?? '', '/');
        $basePath = ltrim(BASE_URL, '/');
        if ($basePath !== '' && strpos($pagePath, $basePath . '/') === 0) {
            $pagePath = substr($pagePath, strlen($basePath) + 1);
        }
        $logPageHref = url($pagePath);
        if (isset($pageParts['query'])) {
            $logPageHref .= '?' . $pageParts['query'];
        }
        if (isset($pageParts['fragment'])) {
            $logPageHref .= '#' . $pageParts['fragment'];
        }
    }
    $logPageHref = htmlspecialchars($logPageHref, ENT_QUOTES, 'UTF-8');
    $log_page = htmlspecialchars($storedPage, ENT_QUOTES, 'UTF-8');
    $user_id = (int) ($log['user_id'] ?? 0);

    $out .= '<div class="card">'
        . '<div class="card__body">'
        . '<h2 class="card__title">' . $type . '</h2>'
        . '<p class="card__subtitle">' . $user_name . '</p>'
        . '<p class="card__text">' . $comment . '</p>'
        . '<div class="mt-3">'
        . '<div class="kv"><span class="kv__k">' . bookfind_translate('Date') . '</span><span class="kv__v">' . $dateFormattee . '</span></div>'
        . '<div class="kv"><span class="kv__k">IP</span><span class="kv__v mono">' . $user_ip . '</span></div>'
        . '<div class="kv"><span class="kv__k">' . bookfind_translate('Page') . '</span><span class="kv__v"><a href="' . $logPageHref . '">' . $log_page . '</a></span></div>'
        . '</div>'
        . '<div class="btn-group mt-4"><a href="' . htmlspecialchars(url('profile.php?id=' . $user_id), ENT_QUOTES, 'UTF-8') . '" class="btn btn--primary">' . bookfind_translate('View user') . '</a></div>'
        . '</div></div>';
}
$out .= '</div>';

// Pagination HTML (numbered, condensed window)
$totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 1;
$out .= '<div class="pagination mt-4">';

// Prev
if ($page > 1) {
    $out .= '<button class="btn btn--outline log-page-btn" data-page="' . ($page - 1) . '">' . bookfind_translate('Previous') . '</button>';
}

if (!$showAll) {
    $maxButtons = 7; // maximum number of numeric buttons displayed
    if ($totalPages <= $maxButtons) {
        for ($p = 1; $p <= $totalPages; $p++) {
            $cls = $p == $page ? 'btn--primary' : 'btn--outline';
            $out .= '<button class="btn ' . $cls . ' log-page-btn" data-page="' . $p . '">' . $p . '</button>';
        }
    } else {
        $side = (int) floor(($maxButtons - 3) / 2); // space around current page
        $start = max(2, $page - $side);
        $end = min($totalPages - 1, $page + $side);
        // adjust if close to edges
        if ($start <= 2) {
            $start = 2;
            $end = $start + ($maxButtons - 3);
        }
        if ($end >= $totalPages - 1) {
            $end = $totalPages - 1;
            $start = $end - ($maxButtons - 3);
        }

        // first
        $cls = 1 == $page ? 'btn--primary' : 'btn--outline';
        $out .= '<button class="btn ' . $cls . ' log-page-btn" data-page="1">1</button>';
        if ($start > 2) $out .= '<span class="text-subtle">…</span>';

        for ($p = $start; $p <= $end; $p++) {
            $cls = $p == $page ? 'btn--primary' : 'btn--outline';
            $out .= '<button class="btn ' . $cls . ' log-page-btn" data-page="' . $p . '">' . $p . '</button>';
        }

        if ($end < $totalPages - 1) $out .= '<span class="text-subtle">…</span>';
        $cls = $totalPages == $page ? 'btn--primary' : 'btn--outline';
        $out .= '<button class="btn ' . $cls . ' log-page-btn" data-page="' . $totalPages . '">' . $totalPages . '</button>';
    }
} else {
    // when show_all enabled, do not offer numbered pagination
    $out .= '<span class="text-subtle">' . sprintf(bookfind_translate('Full display (%d entries)'), $total) . '</span>';
}

// Next
if (!$showAll && $page < $totalPages) {
    $out .= '<button class="btn btn--outline log-page-btn" data-page="' . ($page + 1) . '">' . bookfind_translate('Next') . '</button>';
}

// Show all / revert button
if (!$showAll) {
    $out .= '<button class="btn btn--outline log-showall-btn" data-showall="1">' . bookfind_translate('Show all') . '</button>';
} else {
    $out .= '<button class="btn btn--outline log-showall-btn" data-showall="0">' . bookfind_translate('Limit display') . '</button>';
}

$out .= '</div>';

echo $out;
