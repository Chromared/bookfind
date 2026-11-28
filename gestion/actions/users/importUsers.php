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



<?php require_once ROOT_PATH . '/actions/functions/sessionInit.php'; // Import users via CSV

$otherValueOption = 'other';

// Initialize variables
$msgImport = "";
$alertImportType = "warning";

// Retrieve database connection (used globally)
global $db;

$maxAge = 24 * 60 * 60; // 24 hours
// Automatic cleanup of temporary files older than 24 hours
$tempDir = ROOT_PATH . '/temp';
if (is_dir($tempDir)) {
    $files = glob($tempDir . '/csv_import_*.csv');
    $maxAge = 24 * 60 * 60; // 24 hours
    $now = time();

    foreach ($files as $file) {
        $modifiedAt = is_file($file) ? @filemtime($file) : false;
        if ($modifiedAt !== false && ($now - $modifiedAt) > $maxAge) {
            @unlink($file);
        }
    }
}

function csvUserNormalizeMatchValue(string $value): string
{
    $value = trim(mb_strtolower($value, 'UTF-8'));
    if (function_exists('iconv')) {
        $asciiValue = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($asciiValue !== false) {
            $value = $asciiValue;
        }
    }

    return preg_replace('/[^a-z0-9]/', '', $value) ?? '';
}

function csvUserFindMatch(array $userData, array $existingUsers, array $matchedUserIds): ?array
{
    foreach ($existingUsers as $existingUser) {
        if (mb_strtolower((string)$existingUser['username'], 'UTF-8') === mb_strtolower((string)$userData['username'], 'UTF-8')) {
            return in_array((int)$existingUser['id'], $matchedUserIds, true)
                ? ['_duplicate' => true]
                : $existingUser;
        }
    }

    $firstName = csvUserNormalizeMatchValue((string)$userData['first_name']);
    $lastName = csvUserNormalizeMatchValue((string)$userData['last_name']);
    if ($firstName === '' || $lastName === '') {
        return null;
    }

    $matches = [];
    foreach ($existingUsers as $existingUser) {
        $alreadyMatched = in_array((int)$existingUser['id'], $matchedUserIds, true);
        if (csvUserNormalizeMatchValue((string)$existingUser['first_name']) !== $firstName) {
            continue;
        }

        $existingLastName = csvUserNormalizeMatchValue((string)$existingUser['last_name']);
        if ($existingLastName === '') {
            continue;
        }
        if ($existingLastName === $lastName) {
            $score = 1.0;
        } elseif (min(strlen($existingLastName), strlen($lastName)) >= 4) {
            $score = 1 - levenshtein($existingLastName, $lastName) / max(strlen($existingLastName), strlen($lastName));
        } else {
            continue;
        }

        if ($score >= 0.82) {
            $matches[] = ['user' => $existingUser, 'score' => $score, 'already_matched' => $alreadyMatched];
        }
    }

    usort($matches, static fn(array $left, array $right): int => $right['score'] <=> $left['score']);
    if ($matches === []) {
        return null;
    }
    if ($matches[0]['already_matched']) {
        return ['_duplicate' => true];
    }
    if (isset($matches[1]) && $matches[0]['score'] - $matches[1]['score'] < 0.05) {
        return ['_ambiguous' => true];
    }

    return $matches[0]['user'];
}

function csvUserClearImportState(): void
{
    if (isset($_SESSION['csv_file']) && is_file($_SESSION['csv_file'])) {
        @unlink($_SESSION['csv_file']);
    }

    unset(
        $_SESSION['csv_headers'],
        $_SESSION['csv_separator'],
        $_SESSION['csv_file'],
        $_SESSION['total_rows'],
        $_SESSION['csv_total_rows'],
        $_SESSION['csv_has_headers'],
        $_SESSION['csv_preview'],
        $_SESSION['csv_user_import_plan']
    );
}

// Step 1: Upload and analyze CSV
if (isset($_POST['csvUpload'])) {
    if (!isset($_FILES['csvFile']) || $_FILES['csvFile']['error'] !== UPLOAD_ERR_OK) {
        $msgImport = bookfind_translate('Error uploading the file. Please try again.');
    } else {
        $separator = $_POST['csvSeparator'] ?? ',';
        if ($separator === '\\t') {
            $separator = "\t";
        }
        if (!in_array($separator, [',', ';', "\t", '|'], true)) {
            $separator = ',';
        }
        $hasHeaders = isset($_POST['csvHasHeaders']) && (string)$_POST['csvHasHeaders'] === '0' ? 0 : 1;
        $_SESSION['csv_has_headers'] = $hasHeaders;

        $csvFile = $_FILES['csvFile']['tmp_name'];

        // Check file existence
        if (!file_exists($csvFile)) {
            $msgImport = bookfind_translate('The uploaded file cannot be found. Please try again.');
        } else {
            // Check CSV format
            $fileType = mime_content_type($csvFile);
            if ($fileType !== 'text/csv' && $fileType !== 'text/plain') {
                $msgImport = bookfind_translate('The file must be in CSV format.');
            } else {
                // Read CSV file
                $csvData = [];
                $headers = [];

                if (($handle = @fopen($csvFile, "r")) !== FALSE) {
                    // Read the first line
                    $firstLine = fgetcsv($handle, 0, $separator, '"', "\\");

                    if (!$firstLine) {
                        $msgImport = bookfind_translate('Unable to read the CSV file.');
                        fclose($handle);
                    } else {
                        if ($hasHeaders) {
                            // Use first line as headers
                            $headers = $firstLine;
                            if (isset($headers[0])) {
                                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);
                            }
                        } else {
                            // Create generic headers with preview of the first line
                            $headers = array_map(function ($i, $value) {
                                return "Column $i: " . (isset($value) ? substr($value, 0, 15) . (strlen($value) > 15 ? '...' : '') : '');
                            }, array_keys($firstLine), $firstLine);

                            // Treat first line as data
                            $csvData[] = $firstLine;
                        }

                        // Read data (max 5 rows for preview)
                        $previewRows = count($csvData); // 0 or 1 depending on whether the first line was already added
                        while ($previewRows < 5 && ($data = fgetcsv($handle, 0, $separator, '"', "\\")) !== FALSE) {
                            $csvData[] = $data;
                            $previewRows++;
                        }

                        // Continue reading the rest of the data without storing (just to count)
                        $totalRows = $previewRows;
                        while (($data = fgetcsv($handle, 0, $separator, '"', "\\")) !== FALSE) {
                            $totalRows++;
                        }

                        fclose($handle);

                        // Create dedicated temporary folder if needed
                        $tempDir = ROOT_PATH . '/temp';
                        if (!is_dir($tempDir)) {
                            @mkdir($tempDir, 0755, true);
                        }

                        // Generate unique filename with timestamp
                        $uniqueId = uniqid('csv_import_', true);
                        $tempFile = $tempDir . '/' . $uniqueId . '.csv';

                        if (@copy($csvFile, $tempFile)) {
                            // Store only metadata in session (not data)
                            $_SESSION['csv_headers'] = $headers;
                            $_SESSION['csv_separator'] = $separator;
                            $_SESSION['csv_file'] = $tempFile;
                            $_SESSION['total_rows'] = $totalRows;
                            $_SESSION['csv_preview'] = $csvData; // Only 5 rows for preview

                            $msgImport = sprintf(bookfind_translate('CSV file analyzed successfully. %d rows found. Please map the columns.'), $totalRows);
                            $alertImportType = "success";
                        } else {
                            $msgImport = bookfind_translate('Error processing the file. Please try again.');
                        }
                    }
                } else {
                    $msgImport = bookfind_translate('Unable to open the CSV file.');
                }
            }
        }
    }
}

// Cancel import
if (isset($_POST['csvCancel'])) {
    csvUserClearImportState();

    $msgImport = bookfind_translate('Import canceled.');
}

// Step 2: Analyze rows and prepare a reviewable change plan.
if (isset($_POST['csvImport'])) {
    if (
        !isset($_SESSION['csv_file'], $_SESSION['csv_headers'], $_SESSION['csv_separator'])
        || !is_file($_SESSION['csv_file'])
    ) {
        $msgImport = bookfind_translate('No CSV file awaiting import.');
    } else {
        $db_mapping = $_POST['db_mapping'] ?? [];
        $allowedColumns = ['username', 'last_name', 'first_name', 'class_name', 'grade', 'rules_accepted', 'privacy_accepted', 'max_loans', 'password'];
        $mappingIsValid = is_array($db_mapping);
        if ($mappingIsValid) {
            foreach ($db_mapping as $column => $csvIndex) {
                if (!in_array($column, $allowedColumns, true) || !is_scalar($csvIndex)) {
                    $mappingIsValid = false;
                    break;
                }

                $csvIndex = (string)$csvIndex;
                $db_mapping[$column] = $csvIndex;
                if (ctype_digit($csvIndex) && (int)$csvIndex < count($_SESSION['csv_headers'])) {
                    continue;
                }

                $allowedOptions = match ($column) {
                    'username' => ['algorithm', $otherValueOption],
                    'grade' => ['fixed:0', 'fixed:1', 'fixed:2', 'fixed:3'],
                    'rules_accepted', 'privacy_accepted' => ['fixed:0', 'fixed:1'],
                    'password' => ['', $otherValueOption, 'fixed:default'],
                    default => ['', $otherValueOption],
                };
                if (!in_array($csvIndex, $allowedOptions, true)) {
                    $mappingIsValid = false;
                    break;
                }
            }
        }

        if (!$mappingIsValid) {
            $msgImport = bookfind_translate('The column mapping is invalid. Please map the CSV columns again.');
        } elseif (
            !isset($db_mapping['username']) ||
            $db_mapping['username'] === $otherValueOption && empty($_POST['custom_username']) ||
            !ctype_digit($db_mapping['username']) && !in_array($db_mapping['username'], [$otherValueOption, 'algorithm'], true)
        ) {
            $msgImport = bookfind_translate('The column mapping is incorrect. The username field is required.');
        } else {
            $custom_username = isset($_POST['custom_username']) && is_string($_POST['custom_username']) ? trim($_POST['custom_username']) : null;
            $custom_last_name = isset($_POST['custom_last_name']) && is_string($_POST['custom_last_name']) ? trim($_POST['custom_last_name']) : null;
            $custom_first_name = isset($_POST['custom_first_name']) && is_string($_POST['custom_first_name']) ? trim($_POST['custom_first_name']) : null;
            $custom_class_name = isset($_POST['custom_class_name']) && is_string($_POST['custom_class_name']) ? trim($_POST['custom_class_name']) : null;
            $custom_password = isset($_POST['custom_password']) && is_string($_POST['custom_password']) ? $_POST['custom_password'] : null;
            $custom_max_loans = isset($_POST['custom_max_loans']) && is_numeric($_POST['custom_max_loans']) ? (int)$_POST['custom_max_loans'] : null;
            $errors = [];
            $validCsv = true;
            $entries = [];
            $unchangedCount = 0;
            $seenUsernames = [];
            $readRowCount = 0;

            try {
                $csvFile = $_SESSION['csv_file'];
                $separator = $_SESSION['csv_separator'];
                $headers = $_SESSION['csv_headers'];
                $hasHeaders = $_SESSION['csv_has_headers'] ?? 1;
                $existingUsers = $db->query('SELECT id, username, first_name, last_name, class_name, password, grade, rules_accepted, privacy_accepted, max_loans FROM users ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
                $matchedUserIds = [];

                if (($handle = @fopen($csvFile, 'r')) === false) {
                    throw new RuntimeException('Unable to open the uploaded CSV file.');
                }
                if ($hasHeaders) {
                    fgetcsv($handle, 0, $separator, '"', "\\");
                }

                $lineNumber = $hasHeaders ? 2 : 1;
                while (($data = fgetcsv($handle, 0, $separator, '"', "\\")) !== false) {
                    $readRowCount++;
                    if (count($data) !== count($headers)) {
                        $errors[] = sprintf(bookfind_translate('Line %d: Incorrect number of columns.'), $lineNumber);
                        $validCsv = false;
                        $lineNumber++;
                        continue;
                    }

                    $userData = [];
                    foreach ($db_mapping as $dbColumn => $csvIndex) {
                        if (ctype_digit((string)$csvIndex)) {
                            $columnIndex = (int)$csvIndex;
                            if (array_key_exists($columnIndex, $data)) {
                                $userData[$dbColumn] = $data[$columnIndex];
                            }
                        }
                    }
                    if (($db_mapping['last_name'] ?? '') === $otherValueOption) {
                        $userData['last_name'] = $custom_last_name;
                    } else {
                        $userData['last_name'] = $userData['last_name'] ?? '';
                    }
                    if (($db_mapping['first_name'] ?? '') === $otherValueOption) {
                        $userData['first_name'] = $custom_first_name;
                    } else {
                        $userData['first_name'] = $userData['first_name'] ?? '';
                    }

                    if (($db_mapping['username'] ?? '') === $otherValueOption) {
                        $userData['username'] = $custom_username;
                    } elseif (($db_mapping['username'] ?? '') === 'algorithm') {
                        if ($userData['first_name'] !== '' && $userData['last_name'] !== '') {
                            $userData['username'] = strtolower(substr((string)$userData['first_name'], 0, 1) . substr((string)$userData['last_name'], 0, 7));
                        } else {
                            $errors[] = sprintf(bookfind_translate('Line %d: Unable to generate username (missing last name or first name).'), $lineNumber);
                            $validCsv = false;
                            $lineNumber++;
                            continue;
                        }
                    }
                    $userData['username'] = mb_substr(trim((string)($userData['username'] ?? '')), 0, 10, 'UTF-8');
                    if ($userData['username'] === '') {
                        $errors[] = sprintf(bookfind_translate('Line %d: Empty username.'), $lineNumber);
                        $validCsv = false;
                        $lineNumber++;
                        continue;
                    }
                    $normalizedUsername = mb_strtolower($userData['username'], 'UTF-8');
                    if (isset($seenUsernames[$normalizedUsername])) {
                        $errors[] = sprintf(bookfind_translate('Line %d: Duplicate username in CSV.'), $lineNumber);
                        $validCsv = false;
                        $lineNumber++;
                        continue;
                    }
                    $seenUsernames[$normalizedUsername] = true;

                    if (($db_mapping['class_name'] ?? '') === $otherValueOption) {
                        $userData['class_name'] = $custom_class_name;
                        if ($custom_class_name === null || $custom_class_name === '') {
                            $errors[] = sprintf(bookfind_translate('Line %d: Class is required.'), $lineNumber);
                            $validCsv = false;
                            $lineNumber++;
                            continue;
                        }
                    } else {
                        $userData['class_name'] = $userData['class_name'] ?? '';
                    }

                    if (($db_mapping['password'] ?? '') === $otherValueOption) {
                        if ($custom_password === null || $custom_password === '') {
                            $errors[] = sprintf(bookfind_translate('Line %d: Password is required.'), $lineNumber);
                            $validCsv = false;
                            $lineNumber++;
                            continue;
                        }
                        $userData['password'] = password_hash($custom_password, PASSWORD_DEFAULT);
                    } elseif (($db_mapping['password'] ?? '') === 'fixed:default' || empty($userData['password'])) {
                        $userData['password'] = password_hash('ChangeMe123!', PASSWORD_DEFAULT);
                    } else {
                        $userData['password'] = password_hash((string)$userData['password'], PASSWORD_DEFAULT);
                    }

                    if (isset($db_mapping['grade']) && str_starts_with((string)$db_mapping['grade'], 'fixed:')) {
                        $userData['grade'] = (int)substr($db_mapping['grade'], 6);
                    } else {
                        $userData['grade'] = (int)($userData['grade'] ?? 0);
                    }
                    $userData['grade'] = max(0, min(3, $userData['grade']));
                    foreach (['rules_accepted', 'privacy_accepted'] as $flagColumn) {
                        if (isset($db_mapping[$flagColumn]) && str_starts_with((string)$db_mapping[$flagColumn], 'fixed:')) {
                            $userData[$flagColumn] = (int)substr($db_mapping[$flagColumn], 6);
                        }
                        $userData[$flagColumn] = isset($userData[$flagColumn]) ? (int)$userData[$flagColumn] : 0;
                    }
                    if (($db_mapping['max_loans'] ?? '') === $otherValueOption) {
                        if ($custom_max_loans === null || $custom_max_loans < 1) {
                            $errors[] = sprintf(bookfind_translate('Line %d: Maximum loans must be at least 1.'), $lineNumber);
                            $validCsv = false;
                            $lineNumber++;
                            continue;
                        }
                        $userData['max_loans'] = $custom_max_loans;
                    } elseif (empty($userData['max_loans'])) {
                        $userData['max_loans'] = 5;
                    } else {
                        $userData['max_loans'] = (int)$userData['max_loans'];
                    }
                    $userData['loans_count'] = 0;
                    $userData['theme'] = 0;

                    $existingUser = csvUserFindMatch($userData, $existingUsers, $matchedUserIds);
                    if ($existingUser !== null && isset($existingUser['_duplicate'])) {
                        $errors[] = sprintf(bookfind_translate('Line %d: This CSV row matches a user already matched by another row.'), $lineNumber);
                        $validCsv = false;
                        $lineNumber++;
                        continue;
                    }
                    if ($existingUser !== null && isset($existingUser['_ambiguous'])) {
                        $errors[] = sprintf(bookfind_translate('Line %d: More than one existing user matches this name; no match was selected.'), $lineNumber);
                        $validCsv = false;
                        $lineNumber++;
                        continue;
                    }
                    $entryId = 'e' . bin2hex(random_bytes(8));
                    if ($existingUser === null) {
                        $entries[$entryId] = [
                            'type' => 'add',
                            'data' => $userData,
                            'username' => $userData['username'],
                            'display_name' => trim($userData['first_name'] . ' ' . $userData['last_name']),
                            'values' => $userData,
                        ];
                    } else {
                        $userId = (int)$existingUser['id'];
                        $matchedUserIds[] = $userId;
                        $syncColumns = ['grade', 'rules_accepted', 'privacy_accepted', 'max_loans'];
                        foreach (['first_name', 'last_name', 'class_name'] as $nameColumn) {
                            if (($db_mapping[$nameColumn] ?? '') !== '') {
                                $syncColumns[] = $nameColumn;
                            }
                        }
                        $values = array_intersect_key($userData, array_flip($syncColumns));
                        $changes = [];
                        foreach ($values as $column => $value) {
                            if ((string)$existingUser[$column] !== (string)$value) {
                                $changes[$column] = ['old' => $existingUser[$column], 'new' => $value];
                            }
                        }
                        if ($changes === []) {
                            $unchangedCount++;
                        } else {
                            $entries[$entryId] = [
                                'type' => 'update',
                                'id' => $userId,
                                'username' => $existingUser['username'],
                                'display_name' => trim($userData['first_name'] . ' ' . $userData['last_name']),
                                'values' => array_intersect_key($values, $changes),
                                'changes' => $changes,
                                'snapshot' => array_intersect_key($existingUser, $values),
                            ];
                        }
                    }
                    $lineNumber++;
                }
                fclose($handle);

                if ($readRowCount === 0) {
                    $errors[] = bookfind_translate('The CSV file contains no user rows.');
                    $validCsv = false;
                }

                if ($validCsv) {
                    foreach ($existingUsers as $existingUser) {
                        if (!in_array((int)$existingUser['id'], $matchedUserIds, true)) {
                            $entryId = 'e' . bin2hex(random_bytes(8));
                            $entries[$entryId] = [
                                'type' => 'delete',
                                'id' => (int)$existingUser['id'],
                                'username' => $existingUser['username'],
                                'display_name' => trim($existingUser['first_name'] . ' ' . $existingUser['last_name']),
                                'values' => [
                                    'first_name' => $existingUser['first_name'],
                                    'last_name' => $existingUser['last_name'],
                                    'class_name' => $existingUser['class_name'],
                                ],
                                'snapshot' => [
                                    'username' => $existingUser['username'],
                                    'first_name' => $existingUser['first_name'],
                                    'last_name' => $existingUser['last_name'],
                                    'class_name' => $existingUser['class_name'],
                                    'grade' => $existingUser['grade'],
                                ],
                            ];
                        }
                    }
                }

                $_SESSION['csv_user_import_plan'] = [
                    'token' => bin2hex(random_bytes(32)),
                    'entries' => $entries,
                    'errors' => $errors,
                    'valid_csv' => $validCsv,
                    'unchanged_count' => $unchangedCount,
                ];
                $alertImportType = $errors === [] ? 'success' : 'warning';
            } catch (Throwable $exception) {
                if (isset($handle) && is_resource($handle)) {
                    fclose($handle);
                }
                error_log('CSV user import planning failed: ' . $exception->getMessage());
                $msgImport = bookfind_translate('Unable to prepare the CSV import. Please check the server logs.');
            }
        }
    }
}

// Step 3: Apply only the changes approved in the review screen.
if (isset($_POST['csvCommit'])) {
    $plan = $_SESSION['csv_user_import_plan'] ?? null;
    $postedToken = isset($_POST['csv_plan_token']) && is_string($_POST['csv_plan_token']) ? $_POST['csv_plan_token'] : '';
    if (!is_array($plan) || !isset($plan['token'], $plan['entries']) || !hash_equals($plan['token'], $postedToken)) {
        unset($_SESSION['csv_user_import_plan']);
        $msgImport = bookfind_translate('The import review expired. Please map the CSV columns again.');
    } else {
        $approvedEntries = $_POST['csv_approved'] ?? [];
        if (!is_array($approvedEntries)) {
            $approvedEntries = [];
        }
        $validatedApprovedEntries = [];
        foreach ($approvedEntries as $entryId) {
            if (gettype($entryId) === 'string') {
                $validatedApprovedEntries[] = $entryId;
            }
        }
        $approvedEntries = array_values(array_unique($validatedApprovedEntries));
        $selected = [];
        foreach ($approvedEntries as $entryId) {
            if (isset($plan['entries'][$entryId])) {
                $selected[$entryId] = $plan['entries'][$entryId];
            }
        }

        if ($selected === []) {
            $msgImport = bookfind_translate('Select at least one proposed change to apply.');
        } else {
            require_once ROOT_PATH . '/actions/users/deleteUsersPreservingLoans.php';
            $addedCount = 0;
            $updatedCount = 0;
            $deletedCount = 0;
            try {
                $db->beginTransaction();
                foreach ($selected as $entry) {
                    if ($entry['type'] === 'add') {
                        $checkUsername = $db->prepare('SELECT id FROM users WHERE username = ? FOR UPDATE');
                        $checkUsername->execute([$entry['username']]);
                        if ($checkUsername->fetchColumn() !== false) {
                            throw new RuntimeException('An imported username was created after the review was prepared.');
                        }
                        $columns = array_keys($entry['data']);
                        $insert = $db->prepare('INSERT INTO users (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')');
                        $insert->execute(array_values($entry['data']));
                        $addedCount++;
                        continue;
                    }

                    $lockUser = $db->prepare('SELECT id, username, first_name, last_name, class_name, grade, rules_accepted, privacy_accepted, max_loans FROM users WHERE id = ? FOR UPDATE');
                    $lockUser->execute([$entry['id']]);
                    $currentUser = $lockUser->fetch(PDO::FETCH_ASSOC);
                    if ($currentUser === false) {
                        throw new RuntimeException('A user in the reviewed import no longer exists.');
                    }
                    foreach ($entry['snapshot'] as $column => $value) {
                        if ((string)$currentUser[$column] !== (string)$value) {
                            throw new RuntimeException('A user changed after the import review was prepared.');
                        }
                    }

                    if ($entry['type'] === 'delete') {
                        deleteUsersPreservingLoans($db, [(int)$entry['id']]);
                        $deletedCount++;
                    } else {
                        $assignments = [];
                        $updateValues = [];
                        $allowedUpdateColumns = ['first_name', 'last_name', 'class_name', 'grade', 'rules_accepted', 'privacy_accepted', 'max_loans'];
                        foreach ($entry['values'] as $column => $value) {
                            if (!in_array($column, $allowedUpdateColumns, true)) {
                                throw new RuntimeException('An invalid field was found in the reviewed update.');
                            }
                            $assignments[] = $column . ' = ?';
                            $updateValues[] = $value;
                        }
                        $assignments = implode(', ', $assignments);
                        $update = $db->prepare('UPDATE users SET ' . $assignments . ' WHERE id = ?');
                        $updateValues[] = (int)$entry['id'];
                        $update->execute($updateValues);
                        $updatedCount++;
                    }
                }

                SaveLog($db, $_SERVER['REQUEST_URI'], 'Import users via CSV', sprintf('%d added, %d updated, %d deleted', $addedCount, $updatedCount, $deletedCount));
                $db->commit();
                csvUserClearImportState();
                $msgImport = sprintf(
                    bookfind_translate('Import completed: %1$d added, %2$d updated, %3$d deleted.'),
                    $addedCount,
                    $updatedCount,
                    $deletedCount
                );
                $alertImportType = 'success';
            } catch (Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log('CSV user import commit failed: ' . $exception->getMessage());
                unset($_SESSION['csv_user_import_plan']);
                $msgImport = bookfind_translate('The import could not be applied because the data changed or a database error occurred. Please review the CSV again.');
            }
        }
    }
}

// Return to the calling script with the messages
return [
    'msgImport' => $msgImport,
    'alertImportType' => $alertImportType
];
