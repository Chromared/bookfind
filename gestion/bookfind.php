<?php
require_once dirname(__DIR__) . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/backupFunction.php';

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require ROOT_PATH . '/actions/database.php';
    if (!$db instanceof PDO) {
        fwrite(STDERR, "BookFind database connection is unavailable.\n");
        exit(1);
    }

    try {
        $filename = bookfind_create_backup($db);
        fwrite(STDOUT, "Backup created: " . $filename . PHP_EOL);
    } catch (Throwable $exception) {
        fwrite(STDERR, "BookFind backup failed: " . $exception->getMessage() . PHP_EOL);
        exit(1);
    }
    exit;
}

require_once ROOT_PATH . '/actions/functions/sessionInit.php';
?>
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

<?php
require ROOT_PATH . '/actions/database.php';
require_once ROOT_PATH . '/actions/functions/gettextFunction.php';
require ROOT_PATH . '/actions/users/securityAction.php';

// Centralized access check before loading sensitive actions
if (!isset($_SESSION['grade']) || $_SESSION['grade'] != '1') {
    http_response_code(403);
    require ROOT_PATH . '/errors/403.php';
    exit;
}

require ROOT_PATH . '/gestion/actions/users/securityAdminAction.php';
require ROOT_PATH . '/actions/functions/logFunction.php';
require ROOT_PATH . '/actions/functions/generateUsernameFunction.php';
require ROOT_PATH . '/actions/functions/csrfFunction.php';

$backupFeedback = null;
$backupFeedbackType = 'success';
if (($_GET['tab'] ?? '') === 'backups' && isset($_GET['download'])) {
    $stream = false;
    try {
        $filename = is_string($_GET['download']) ? $_GET['download'] : '';
        $path = bookfind_backup_file_path($filename);
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Unable to open the backup file.');
        }

        $size = filesize($path);
        if ($size === false) {
            fclose($stream);
            throw new RuntimeException('Unable to read backup file metadata.');
        }
    } catch (Throwable $exception) {
        if (is_resource($stream)) {
            fclose($stream);
        }
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo bookfind_translate('Backup file not found.');
        exit;
    }

    $output = fopen('php://output', 'wb');
    if ($output === false) {
        fclose($stream);
        error_log('BookFind could not open the backup download response stream.');
        http_response_code(500);
        exit;
    }

    session_write_close();
    header('Content-Type: application/gzip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . $size);
    header('Cache-Control: private, no-store, max-age=0');
    $bytesSent = stream_copy_to_stream($stream, $output);
    fclose($stream);
    fclose($output);
    if ($bytesSent === false || $bytesSent !== $size) {
        error_log('BookFind could not stream the complete backup download.');
    }
    exit;
}

if (($_GET['tab'] ?? '') === 'backups' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['createBackup'])) {
            if (!$db instanceof PDO) {
                throw new RuntimeException('Database connection is unavailable.');
            }
            $filename = bookfind_create_backup($db);
            header('Location: ' . url('gestion/bookfind.php?tab=backups&download=' . rawurlencode($filename)));
            exit;
        }

        if (isset($_POST['deleteBackup'])) {
            $filename = is_string($_POST['backup'] ?? null) ? $_POST['backup'] : '';
            $path = bookfind_backup_file_path($filename);
            if (!unlink($path)) {
                throw new RuntimeException('Unable to remove the backup file.');
            }
            header('Location: ' . url('gestion/bookfind.php?tab=backups&deleted=1'));
            exit;
        }

        http_response_code(400);
        throw new RuntimeException('Unknown backup operation.');
    } catch (Throwable $exception) {
        error_log('BookFind backup operation failed: ' . $exception->getMessage());
        $backupFeedback = isset($_POST['deleteBackup'])
            ? bookfind_translate('Unable to delete the backup. Check the server logs and folder permissions.')
            : bookfind_translate('Unable to create the backup. Check the server logs and folder permissions.');
        $backupFeedbackType = 'danger';
    }
}

if (($_GET['tab'] ?? '') === 'backups') {
    try {
        $backups = bookfind_backup_list();
    } catch (Throwable $exception) {
        error_log('BookFind could not list backups: ' . $exception->getMessage());
        $backups = [];
        $backupFeedback = bookfind_translate('Unable to list backups. Check the server logs and folder permissions.');
        $backupFeedbackType = 'danger';
    }
}

if (isset($_GET['tab']) && $_GET['tab'] == 'database') {
    require ROOT_PATH . '/gestion/actions/others/updateDatabase.php';
} elseif (isset($_GET['tab']) && $_GET['tab'] == 'classes') {
    require ROOT_PATH . '/gestion/actions/others/addClass.php';
    require ROOT_PATH . '/gestion/actions/others/updateClass.php';
    require ROOT_PATH . '/gestion/actions/others/deleteClass.php';
    require ROOT_PATH . '/gestion/actions/users/deleteClassUsers.php';
} elseif (isset($_GET['tab']) && $_GET['tab'] == 'users') {
    require ROOT_PATH . '/gestion/actions/users/importUsers.php';
    require ROOT_PATH . '/gestion/actions/users/regenUsernamesAction.php';
}

if ($_SESSION['grade'] != '1') {
    http_response_code(403);
    require ROOT_PATH . '/errors/403.php';
    exit;
}
if (!isset($_GET['tab']) or !in_array($_GET['tab'], ['database', 'classes', 'users', 'backups'], true)) {
    http_response_code(404);
    require ROOT_PATH . '/errors/404.php';
    exit;
}
?>

<!DOCTYPE html>
<html lang="<?= $GLOBALS['bookfindLocale'] === 'fr_FR' ? 'fr' : 'en'; ?>" data-theme="<?php include ROOT_PATH . '/actions/users/decodeThemeAction.php'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= bookfind_translate(($_GET['tab'] ?? '') === 'backups' ? 'BookFind — Backups' : 'BookFind — Administration'); ?></title>
    <?php include ROOT_PATH . '/includes/header.php'; ?>
</head>

<body class="admin">
    <?php include ROOT_PATH . '/gestion/includes/navbar.php'; ?>
    <main class="page">
        <div class="container">
            <div class="narrow stack">
                <?php if (isset($_GET['tab']) and $_GET['tab'] == 'database') { ?>
                    <!-- Database connection -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST" autocomplete="off">
                        <div class="card">
                            <div class="card__body">
                                <h1 class="card__title"><?= bookfind_translate('Database connection'); ?></h1>
                                <div class="alert alert--info" role="alert">
                                    <svg class="icon">
                                        <use href="#i-info" />
                                    </svg>
                                    <div><?= bookfind_translate('Fields marked with * are required.'); ?></div>
                                </div>
                                <?php if (isset($db_update_msg)) {
                                    $type = $db_update_type ?? 'info';
                                    $iconClass = '#i-info';
                                    if ($type === 'success') $iconClass = '#i-check';
                                    elseif ($type === 'danger' || $type === 'warning') $iconClass = '#i-alert';
                                ?>
                                    <div class="alert alert--<?php echo $type ?>" role="alert">
                                        <svg class="icon">
                                            <use href="<?php echo $iconClass ?>" />
                                        </svg>
                                        <div><?php echo $db_update_msg; ?></div>
                                    </div>
                                <?php } ?>
                                <div class="field">
                                    <label for="host" class="label"><?= bookfind_translate('Host*'); ?></label>
                                    <input type="text" name="host" id="host" class="input" value="<?php if (isset($host)) {
                                                                                                        echo $host;
                                                                                                    } ?>" required />
                                </div>
                                <div class="field">
                                    <label for="dbname" class="label"><?= bookfind_translate('Database name*'); ?></label>
                                    <input type="text" name="dbname" id="dbname" class="input" value="<?php if (isset($dbname)) {
                                                                                                            echo $dbname;
                                                                                                        } ?>" placeholder="bookfind" required />
                                </div>
                                <div class="field">
                                    <label for="user" class="label"><?= bookfind_translate('Username*'); ?></label>
                                    <input type="text" name="user" id="user" class="input" value="<?php if (isset($username)) {
                                                                                                        echo $username;
                                                                                                    } ?>" required />
                                </div>
                                <div class="field">
                                    <label for="password" class="label"><?= bookfind_translate('Password'); ?></label>
                                    <input type="password" name="password" id="password" class="input" placeholder="<?= bookfind_translate('Leave empty to keep the current password'); ?>" autocomplete="new-password" />
                                </div>
                                <div class="field">
                                    <?= csrf_field(); ?>
                                    <input type="submit" name="databaseValidate" class="btn btn--primary" value="<?= bookfind_translate('Save'); ?>" />
                                </div>
                            </div>
                        </div>
                    </form>
                <?php } elseif (isset($_GET['tab']) and $_GET['tab'] == 'classes') { ?>

                    <!-- Add a class -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST" autocomplete="off" id="addClass">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h1 class="card__title"><?= bookfind_translate('Add a class'); ?></h1>
                                <div class="alert alert--info" role="alert">
                                    <svg class="icon">
                                        <use href="#i-info" />
                                    </svg>
                                    <div><?= bookfind_translate('Fields marked with * are required.'); ?></div>
                                </div>
                                <?php if (isset($msgC1)) { ?>
                                    <div class="alert alert--warning" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= $msgC1; ?></div>
                                    </div>
                                <?php } elseif (isset($_GET['successAddClass'])) { ?>
                                    <div class="alert alert--success" role="alert">
                                        <svg class="icon">
                                            <use href="#i-check" />
                                        </svg>
                                        <div><?= bookfind_translate('Class added successfully'); ?></div>
                                    </div>
                                <?php } ?>
                                <div class="field">
                                    <label for="newClass" class="label"><?= bookfind_translate('New class*'); ?></label>
                                    <input type="text" name="newClass" id="newClass" class="input" required />
                                </div>
                                <div class="field">
                                    <input type="submit" name="classAddValidate" class="btn btn--success" value="<?= bookfind_translate('Add'); ?>" />
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Edit a class -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST" autocomplete="off" id="updateClass">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h2 class="card__title"><?= bookfind_translate('Edit a class'); ?></h2>
                                <div class="alert alert--info" role="alert">
                                    <svg class="icon">
                                        <use href="#i-info" />
                                    </svg>
                                    <div><?= bookfind_translate('Fields marked with * are required.'); ?></div>
                                </div>
                                <?php if (isset($msgC2)) { ?>
                                    <div class="alert alert--warning" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= $msgC2; ?></div>
                                    </div>
                                <?php } elseif (isset($_GET['successUpdateClass'])) { ?>
                                    <div class="alert alert--success" role="alert">
                                        <svg class="icon">
                                            <use href="#i-check" />
                                        </svg>
                                        <div><?= bookfind_translate('Class modified successfully'); ?></div>
                                    </div>
                                <?php } ?>
                                <div class="field">
                                    <label for="existingClass" class="label"><?= bookfind_translate('Existing class*'); ?></label>
                                    <select name="existingClass" id="existingClass" class="select" required>
                                        <option value=""><?php echo bookfind_translate('--- Select a class ---'); ?></option>
                                        <?php include ROOT_PATH . '/actions/functions/getClassesAndOptions.php'; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <label for="newClassName" class="label"><?= bookfind_translate('New class name*'); ?></label>
                                    <input type="text" name="newClassName" id="newClassName" class="input" required />
                                </div>
                                <div class="field">
                                    <input type="submit" name="classUpdateValidate" class="btn btn--primary" value="<?= bookfind_translate('Edit'); ?>" />
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Delete a class -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST" autocomplete="off" id="deleteClass">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h2 class="card__title"><?= bookfind_translate('Delete a class'); ?></h2>
                                <div class="alert alert--info" role="alert">
                                    <svg class="icon">
                                        <use href="#i-info" />
                                    </svg>
                                    <div><?= bookfind_translate('Fields marked with * are required.'); ?></div>
                                </div>
                                <?php if (isset($msgC3)) { ?>
                                    <div class="alert alert--warning" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= $msgC3; ?></div>
                                    </div>
                                <?php } elseif (isset($_GET['successDeleteClass'])) { ?>
                                    <div class="alert alert--success" role="alert">
                                        <svg class="icon">
                                            <use href="#i-check" />
                                        </svg>
                                        <div><?= bookfind_translate('Class deleted successfully'); ?></div>
                                    </div>
                                <?php } ?>
                                <div class="field">
                                    <label for="existingClass2" class="label"><?= bookfind_translate('Class to delete*'); ?></label>
                                    <select name="existingClass2" id="existingClass2" class="select" required>
                                        <option value=""><?php echo bookfind_translate('--- Select a class ---'); ?></option>
                                        <?php include ROOT_PATH . '/actions/functions/getClassesAndOptions.php'; ?>
                                    </select>
                                </div>
                                <div class="field">
                                    <input type="submit" name="classDeleteValidate" class="btn btn--danger" value="<?= bookfind_translate('Delete'); ?>" />
                                </div>
                            </div>
                        </div>
                    </form>

                    <!-- Delete every account in a selected class while keeping loan history -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST" autocomplete="off" id="deleteClassUsers">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h2 class="card__title"><?= bookfind_translate('Delete users from a class'); ?></h2>
                                <?php if (isset($msgClassUsers)) { ?>
                                    <div class="alert alert--warning" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= htmlspecialchars($msgClassUsers, ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php } elseif (isset($_GET['successDeleteClassUsers'])) { ?>
                                    <div class="alert alert--success" role="alert">
                                        <svg class="icon">
                                            <use href="#i-check" />
                                        </svg>
                                        <div><?= sprintf(bookfind_translate('%d user account(s) deleted. Loan history was kept.'), (int)$_GET['successDeleteClassUsers']); ?></div>
                                    </div>
                                <?php } ?>
                                <?php if (isset($classUsersDeletionPreview)) { ?>
                                    <input type="hidden" name="classToDelete" value="<?= htmlspecialchars($classUsersDeletionPreview['name'], ENT_QUOTES, 'UTF-8'); ?>" />
                                    <input type="hidden" name="expectedUserCount" value="<?= (int)$classUsersDeletionPreview['count']; ?>" />
                                    <div class="alert alert--danger" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= sprintf(bookfind_translate('This will permanently delete %d user account(s) from class "%s". Loan history will be kept and the borrowers will be anonymized.'), $classUsersDeletionPreview['count'], htmlspecialchars($classUsersDeletionPreview['name'], ENT_QUOTES, 'UTF-8')); ?></div>
                                    </div>
                                    <div class="field">
                                        <input type="submit" name="classUsersDeleteConfirm" class="btn btn--danger" value="<?= bookfind_translate('Confirm deletion'); ?>" />
                                    </div>
                                <?php } else { ?>
                                    <div class="field">
                                        <label for="classToDelete" class="label"><?= bookfind_translate('Class whose users should be deleted*'); ?></label>
                                        <select name="classToDelete" id="classToDelete" class="select" required>
                                            <option value=""><?= bookfind_translate('--- Select a class ---'); ?></option>
                                            <?php include ROOT_PATH . '/actions/functions/getClassesAndOptions.php'; ?>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <input type="submit" name="classUsersDeletePreview" class="btn btn--danger" value="<?= bookfind_translate('Delete users'); ?>" />
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </form>
                <?php } elseif (isset($_GET['tab']) and $_GET['tab'] == 'backups') { ?>
                    <div class="card">
                        <div class="card__body">
                            <h1 class="card__title"><?= bookfind_translate('Database backups'); ?></h1>
                            <p class="text-subtle"><?= bookfind_translate('Backups contain the complete database structure and its data. They are stored on this server and can only be downloaded or deleted by an administrator.'); ?></p>
                            <p><?= sprintf(bookfind_translate('Maximum backups kept: %d.'), BOOKFIND_BACKUP_RETENTION); ?></p>
                            <?php if ($backupFeedback !== null) { ?>
                                <div class="alert alert--<?= htmlspecialchars($backupFeedbackType, ENT_QUOTES, 'UTF-8'); ?>" role="alert">
                                    <svg class="icon"><use href="<?= $backupFeedbackType === 'success' ? '#i-check' : '#i-alert'; ?>" /></svg>
                                    <div><?= htmlspecialchars($backupFeedback, ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                            <?php } elseif (isset($_GET['deleted'])) { ?>
                                <div class="alert alert--success" role="status">
                                    <svg class="icon"><use href="#i-check" /></svg>
                                    <div><?= bookfind_translate('Backup deleted successfully.'); ?></div>
                                </div>
                            <?php } ?>
                            <form method="post" action="<?= url('gestion/bookfind.php?tab=backups'); ?>">
                                <?= csrf_field(); ?>
                                <button type="submit" name="createBackup" class="btn btn--primary">
                                    <?= bookfind_translate('Create and download a backup'); ?>
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card__body">
                            <h2 class="card__title"><?= bookfind_translate('Available backups'); ?></h2>
                            <?php if ($backups === []) { ?>
                                <p class="text-subtle"><?= bookfind_translate('No backup files found.'); ?></p>
                            <?php } else { ?>
                                <div class="table-wrap">
                                    <table class="table">
                                        <thead>
                                            <tr>
                                                <th scope="col"><?= bookfind_translate('File'); ?></th>
                                                <th scope="col"><?= bookfind_translate('Date'); ?></th>
                                                <th scope="col"><?= bookfind_translate('Size'); ?></th>
                                                <th scope="col"><?= bookfind_translate('Actions'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($backups as $backup) { ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($backup['name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                                    <td><?= date('Y-m-d H:i:s', $backup['modified']); ?></td>
                                                    <td><?= number_format($backup['size'] / 1024, 1); ?> KB</td>
                                                    <td>
                                                        <div class="btn-group">
                                                            <a class="btn btn--secondary" href="<?= url('gestion/bookfind.php?tab=backups&download=' . rawurlencode($backup['name'])); ?>"><?= bookfind_translate('Download'); ?></a>
                                                            <form method="post" action="<?= url('gestion/bookfind.php?tab=backups'); ?>">
                                                                <?= csrf_field(); ?>
                                                                <input type="hidden" name="backup" value="<?= htmlspecialchars($backup['name'], ENT_QUOTES, 'UTF-8'); ?>">
                                                                <button type="submit" name="deleteBackup" class="btn btn--danger"><?= bookfind_translate('Delete'); ?></button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php } ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php } ?>
                        </div>
                    </div>

                <?php } elseif (isset($_GET['tab']) and $_GET['tab'] == 'users') { ?>
                    <!-- Import users via CSV -->
                    <form method="POST" enctype="multipart/form-data" autocomplete="off" action="<?= url('gestion/bookfind.php?tab=users'); ?>">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h1 class="card__title"><?php echo bookfind_translate('Import users from a CSV'); ?></h1>
                                <div class="alert alert--info" role="alert">
                                    <svg class="icon">
                                        <use href="#i-info" />
                                    </svg>
                                    <div><?php echo bookfind_translate('Choose a CSV file containing the user data to import.'); ?></div>
                                </div>

                                <?php if (isset($msgImport) and !empty($msgImport)) { ?>
                                    <div class="alert alert--<?= htmlspecialchars($alertImportType ?? 'warning', ENT_QUOTES, 'UTF-8') ?>" role="alert">
                                        <svg class="icon">
                                            <use href="#i-alert" />
                                        </svg>
                                        <div><?= $msgImport; ?></div>
                                    </div>
                                <?php } ?>

                                <?php if (!isset($_SESSION['csv_preview'])): ?>
                                    <!-- CSV upload form -->
                                    <div class="field">
                                        <label for="csvFile" class="label"><?php echo bookfind_translate('CSV file'); ?></label>
                                        <input type="file" name="csvFile" id="csvFile" class="input" accept=".csv" required />
                                    </div>
                                    <div class="field">
                                        <label for="csvSeparator" class="label"><?php echo bookfind_translate('CSV separator'); ?></label>
                                        <select name="csvSeparator" id="csvSeparator" class="select">
                                            <option value=","><?= bookfind_translate('Comma (,)'); ?></option>
                                            <option value=";"><?= bookfind_translate('Semicolon (;)'); ?></option>
                                            <option value="\t"><?= bookfind_translate('Tab'); ?></option>
                                            <option value="|"><?= bookfind_translate('Vertical bar (|)'); ?></option>
                                        </select>
                                    </div>
                                    <div class="field">
                                        <span class="label"><?php echo bookfind_translate('CSV file format'); ?></span>
                                        <label class="check">
                                            <input type="radio" name="csvHasHeaders" id="csvHasHeaders1" value="1" checked>
                                            <?php echo bookfind_translate('First line = headers (do not import)'); ?>
                                        </label>
                                        <label class="check mt-1">
                                            <input type="radio" name="csvHasHeaders" id="csvHasHeaders0" value="0">
                                            <?php echo bookfind_translate('First line = data (to import)'); ?>
                                        </label>
                                    </div>
                                    <div class="field">
                                        <input type="submit" name="csvUpload" class="btn btn--primary" value="<?php echo bookfind_translate('Upload and analyze'); ?>" />
                                    </div>
                                <?php elseif (!isset($_SESSION['csv_user_import_plan'])): ?>
                                    <div class="field">
                                        <h2 class="card__title" style="font-size:16px;"><?php echo bookfind_translate('Column mapping'); ?></h2>
                                        <p class="hint"><?php echo bookfind_translate('For each database field, select the matching column in your CSV.'); ?></p>

                                        <!-- Button to switch CSV -->
                                        <div class="mb-3" style="text-align:right;">
                                            <input type="submit" name="csvCancel" class="btn btn--outline" value="<?php echo bookfind_translate('Change CSV file'); ?>" />
                                        </div>

                                        <div class="table-wrap">
                                            <table class="table">
                                                <thead>
                                                    <tr>
                                                        <th colspan="2"><?php echo bookfind_translate('Basic information'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Username'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[username]" id="map_username" class="select" onchange="toggleCustomField('username')" required>
                                                                <option value="algorithm"><?php echo bookfind_translate('Use the algorithm (first letter of first name + last name)'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Last name'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[last_name]" id="map_last_name" class="select" onchange="toggleCustomField('last_name')">
                                                                <option value=""><?php echo bookfind_translate('Not imported'); ?></option>
                                                                <option value="other"><?php echo bookfind_translate('Other value...'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                            <div id="custom_last_name_div" class="mt-2" style="display: none;">
                                                                <input type="text" name="custom_last_name" id="custom_last_name" class="input" placeholder="<?php echo bookfind_translate('Last name'); ?>">
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('First name'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[first_name]" id="map_first_name" class="select" onchange="toggleCustomField('first_name')">
                                                                <option value=""><?php echo bookfind_translate('Not imported'); ?></option>
                                                                <option value="other"><?php echo bookfind_translate('Other value...'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                            <div id="custom_first_name_div" class="mt-2" style="display: none;">
                                                                <input type="text" name="custom_first_name" id="custom_first_name" class="input" placeholder="<?php echo bookfind_translate('First name'); ?>">
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>

                                                <thead>
                                                    <tr>
                                                        <th colspan="2"><?php echo bookfind_translate('Class'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Class'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[class_name]" id="map_class_name" class="select" onchange="toggleCustomField('class_name')">
                                                                <option value=""><?php echo bookfind_translate('Not imported'); ?></option>
                                                                <option value="other"><?php echo bookfind_translate('Other value...'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                            <div id="custom_class_name_div" class="mt-2" style="display: none;">
                                                                <select name="custom_class_name" id="custom_class_name" class="select">
                                                                    <option value=""><?php echo bookfind_translate('--- Select a class ---'); ?></option>
                                                                    <?php
                                                                    $selectClasses = $db->query('SELECT name FROM classes');
                                                                    while ($classes = $selectClasses->fetch()) {
                                                                        echo '<option value="' . htmlspecialchars($classes['name']) . '">' . htmlspecialchars($classes['name']) . '</option>';
                                                                    }
                                                                    ?>
                                                                </select>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>

                                                <thead>
                                                    <tr>
                                                        <th colspan="2"><?php echo bookfind_translate('User settings'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Grade'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[grade]" id="map_grade" class="select">
                                                                <option value="fixed:0"><?php echo bookfind_translate('None (0)'); ?></option>
                                                                <option value="fixed:1"><?php echo bookfind_translate('Administrator (1)'); ?></option>
                                                                <option value="fixed:2"><?php echo bookfind_translate('Manager (2)'); ?></option>
                                                                <option value="fixed:3"><?php echo bookfind_translate('Assistant (3)'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Rules'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[rules_accepted]" id="map_rules" class="select">
                                                                <option value="fixed:0"><?php echo bookfind_translate('Use 0'); ?></option>
                                                                <option value="fixed:1"><?php echo bookfind_translate('Use 1'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Privacy'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[privacy_accepted]" id="map_privacy_accepted" class="select">
                                                                <option value="fixed:0"><?php echo bookfind_translate('Use 0'); ?></option>
                                                                <option value="fixed:1"><?php echo bookfind_translate('Use 1'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Max loans'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[max_loans]" id="map_max_loans" class="select" onchange="toggleCustomField('max_loans')">
                                                                <option value=""><?= bookfind_translate('Use 5'); ?></option>
                                                                <option value="other"><?php echo bookfind_translate('Other value...'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                            <div id="custom_max_loans_div" class="mt-2" style="display: none;">
                                                                <input type="number" name="custom_max_loans" id="custom_max_loans" class="input" min="1" placeholder="<?php echo bookfind_translate('Maximum'); ?>">
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>

                                                <thead>
                                                    <tr>
                                                        <th colspan="2"><?php echo bookfind_translate('Authentication'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr>
                                                        <td><span class="label"><?= bookfind_translate('Password'); ?></span></td>
                                                        <td>
                                                            <select name="db_mapping[password]" id="map_password" class="select" onchange="toggleCustomField('password')">
                                                                <option value="fixed:default"><?php echo bookfind_translate('Use "ChangeMe123!"'); ?></option>
                                                                <option value="other"><?php echo bookfind_translate('Other value...'); ?></option>
                                                                <optgroup label="<?php echo bookfind_translate('CSV columns'); ?>">
                                                                    <?php foreach ($_SESSION['csv_headers'] as $index => $header): ?>
                                                                        <option value="<?= $index ?>"><?= htmlspecialchars($header) ?></option>
                                                                    <?php endforeach; ?>
                                                                </optgroup>
                                                            </select>
                                                            <div id="custom_password_div" class="mt-2" style="display: none;">
                                                                <input type="password" name="custom_password" id="custom_password" class="input" placeholder="<?php echo bookfind_translate('Password'); ?>" autocomplete="new-password">
                                                            </div>
                                                        </td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div class="alert alert--info mt-3">
                                            <svg class="icon">
                                                <use href="#i-info" />
                                            </svg>
                                            <div><small><?= sprintf(bookfind_translate('Preview: %1$d of %2$d rows displayed.'), count($_SESSION['csv_preview']), $_SESSION['total_rows']); ?></small></div>
                                        </div>
                                    </div>
                                    <div class="btn-group">
                                        <input type="submit" name="csvImport" class="btn btn--success" value="<?php echo bookfind_translate('Import users'); ?>" />
                                        <input type="submit" name="csvCancel" class="btn btn--secondary" value="<?php echo bookfind_translate('Cancel'); ?>" />
                                    </div>
                                <?php else: ?>
                                    <?php $importPlan = $_SESSION['csv_user_import_plan']; ?>
                                    <?php
                                    $changeCounts = ['add' => 0, 'update' => 0, 'delete' => 0];
                                    foreach ($importPlan['entries'] as $plannedEntry) {
                                        $changeCounts[$plannedEntry['type']]++;
                                    }
                                    ?>
                                    <h2 class="card__title" style="font-size:16px;"><?= bookfind_translate('Review proposed changes'); ?></h2>
                                    <div class="alert alert--info" role="alert">
                                        <svg class="icon">
                                            <use href="#i-info" />
                                        </svg>
                                        <div>
                                            <?= sprintf(bookfind_translate('%1$d additions, %2$d modifications, %3$d deletions, %4$d unchanged.'), $changeCounts['add'], $changeCounts['update'], $changeCounts['delete'], $importPlan['unchanged_count']); ?>
                                            <?= bookfind_translate('Passwords and user IDs are never changed for existing users.'); ?>
                                        </div>
                                    </div>
                                    <?php if ($changeCounts['delete'] > 0): ?>
                                        <div class="alert alert--warning" role="alert">
                                            <svg class="icon">
                                                <use href="#i-alert" />
                                            </svg>
                                            <div>
                                                <?= bookfind_translate('Deletion proposals include every existing user absent from this CSV, across all classes. Each deletion is unchecked by default.'); ?>
                                                <?= bookfind_translate('Loan history is kept and borrowers are anonymized when an account is deleted.'); ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!$importPlan['valid_csv']): ?>
                                        <div class="alert alert--warning" role="alert">
                                            <svg class="icon">
                                                <use href="#i-alert" />
                                            </svg>
                                            <div><?= bookfind_translate('Some CSV rows are invalid. Deletions are not proposed until every row is valid.'); ?></div>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($importPlan['errors'] !== []): ?>
                                        <div class="alert alert--warning" role="alert">
                                            <div>
                                                <strong><?= bookfind_translate('CSV row errors'); ?></strong>
                                                <ul>
                                                    <?php foreach (array_slice($importPlan['errors'], 0, 10) as $importError): ?>
                                                        <li><?= htmlspecialchars($importError, ENT_QUOTES, 'UTF-8'); ?></li>
                                                    <?php endforeach; ?>
                                                    <?php if (count($importPlan['errors']) > 10): ?>
                                                        <li><?= sprintf(bookfind_translate('%d more errors.'), count($importPlan['errors']) - 10); ?></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </div>
                                        </div>
                                    <?php endif; ?>

                                    <div class="field">
                                        <label for="csvChangeFilter" class="label"><?= bookfind_translate('Show changes'); ?></label>
                                        <select id="csvChangeFilter" class="select">
                                            <option value="all"><?= bookfind_translate('All types'); ?></option>
                                            <option value="add"><?= bookfind_translate('Additions'); ?> (<?= $changeCounts['add']; ?>)</option>
                                            <option value="update"><?= bookfind_translate('Modifications'); ?> (<?= $changeCounts['update']; ?>)</option>
                                            <option value="delete"><?= bookfind_translate('Deletions'); ?> (<?= $changeCounts['delete']; ?>)</option>
                                        </select>
                                    </div>

                                    <?php if ($importPlan['entries'] === []): ?>
                                        <p><?= bookfind_translate('There are no changes to apply.'); ?></p>
                                    <?php else: ?>
                                        <div class="table-wrap">
                                            <table class="table" id="csvChangeTable">
                                                <thead>
                                                    <tr>
                                                        <th><?= bookfind_translate('Apply'); ?></th>
                                                        <th><?= bookfind_translate('Type'); ?></th>
                                                        <th><?= bookfind_translate('User'); ?></th>
                                                        <th><?= bookfind_translate('Changes'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($importPlan['entries'] as $entryId => $plannedEntry): ?>
                                                        <?php
                                                        $typeLabels = [
                                                            'add' => bookfind_translate('Addition'),
                                                            'update' => bookfind_translate('Modification'),
                                                            'delete' => bookfind_translate('Deletion'),
                                                        ];
                                                        ?>
                                                        <tr data-change-type="<?= htmlspecialchars($plannedEntry['type'], ENT_QUOTES, 'UTF-8'); ?>">
                                                            <td>
                                                                <label class="check">
                                                                    <input type="checkbox" name="csv_approved[]" value="<?= htmlspecialchars($entryId, ENT_QUOTES, 'UTF-8'); ?>" <?= $plannedEntry['type'] === 'delete' ? '' : 'checked'; ?>>
                                                                    <?= bookfind_translate('Approve'); ?>
                                                                </label>
                                                            </td>
                                                            <td><?= htmlspecialchars($typeLabels[$plannedEntry['type']], ENT_QUOTES, 'UTF-8'); ?></td>
                                                            <td>
                                                                <strong><?= htmlspecialchars($plannedEntry['username'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                                <?php if ($plannedEntry['display_name'] !== ''): ?>
                                                                    <br><?= htmlspecialchars($plannedEntry['display_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <?php if ($plannedEntry['type'] === 'update'): ?>
                                                                    <?php foreach ($plannedEntry['changes'] as $column => $change): ?>
                                                                        <?php
                                                                        $fieldLabels = [
                                                                            'first_name' => bookfind_translate('First name'),
                                                                            'last_name' => bookfind_translate('Last name'),
                                                                            'class_name' => bookfind_translate('Class'),
                                                                            'grade' => bookfind_translate('Grade'),
                                                                            'rules_accepted' => bookfind_translate('Rules'),
                                                                            'privacy_accepted' => bookfind_translate('Privacy'),
                                                                            'max_loans' => bookfind_translate('Max loans'),
                                                                        ];
                                                                        ?>
                                                                        <div><strong><?= htmlspecialchars($fieldLabels[$column] ?? $column, ENT_QUOTES, 'UTF-8'); ?>:</strong>
                                                                            <?= htmlspecialchars((string)$change['old'], ENT_QUOTES, 'UTF-8'); ?>
                                                                            &rarr;
                                                                            <?= htmlspecialchars((string)$change['new'], ENT_QUOTES, 'UTF-8'); ?>
                                                                        </div>
                                                                    <?php endforeach; ?>
                                                                <?php elseif ($plannedEntry['type'] === 'delete'): ?>
                                                                    <?= htmlspecialchars($plannedEntry['values']['class_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                                <?php else: ?>
                                                                    <div><strong><?= bookfind_translate('Class'); ?>:</strong> <?= htmlspecialchars($plannedEntry['data']['class_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                    <div><strong><?= bookfind_translate('Grade'); ?>:</strong> <?= htmlspecialchars((string)$plannedEntry['data']['grade'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                    <div><strong><?= bookfind_translate('Rules'); ?>:</strong> <?= htmlspecialchars((string)$plannedEntry['data']['rules_accepted'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                    <div><strong><?= bookfind_translate('Privacy'); ?>:</strong> <?= htmlspecialchars((string)$plannedEntry['data']['privacy_accepted'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                    <div><strong><?= bookfind_translate('Max loans'); ?>:</strong> <?= htmlspecialchars((string)$plannedEntry['data']['max_loans'], ENT_QUOTES, 'UTF-8'); ?></div>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php endif; ?>
                                    <div class="btn-group mt-3">
                                        <input type="hidden" name="csv_plan_token" value="<?= htmlspecialchars($importPlan['token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="submit" name="csvCommit" class="btn btn--success" value="<?= bookfind_translate('Apply selected changes'); ?>" <?= $importPlan['entries'] === [] ? 'disabled' : ''; ?>>
                                        <input type="submit" name="csvCancel" class="btn btn--secondary" value="<?= bookfind_translate('Cancel'); ?>">
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                    <script nonce="<?= htmlspecialchars($_SESSION['csp_nonce'] ?? '') ?>">
                        function toggleCustomField(field) {
                            const selectElement = document.getElementById(`map_${field}`);
                            const customDiv = document.getElementById(`custom_${field}_div`);

                            if (selectElement && customDiv) {
                                if (selectElement.value === 'other') {
                                    customDiv.style.display = 'block';
                                } else {
                                    customDiv.style.display = 'none';
                                }
                            }
                        }

                        const csvChangeFilter = document.getElementById('csvChangeFilter');
                        if (csvChangeFilter) {
                            csvChangeFilter.addEventListener('change', function() {
                                document.querySelectorAll('#csvChangeTable tbody tr').forEach(function(row) {
                                    row.hidden = csvChangeFilter.value !== 'all' && row.dataset.changeType !== csvChangeFilter.value;
                                });
                            });
                        }
                    </script>

                    <!-- Regenerate usernames -->
                    <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="POST">
                        <?= csrf_field(); ?>
                        <div class="card">
                            <div class="card__body">
                                <h2 class="card__title"><?php echo bookfind_translate('Regenerate usernames'); ?></h2>
                                <?php if (isset($msgRegenUsernames)) { ?>
                                    <div class="alert alert--<?= ($regenUsernamesSuccess ?? true) ? 'success' : 'danger' ?>" role="alert">
                                        <svg class="icon">
                                            <use href="<?= ($regenUsernamesSuccess ?? true) ? '#i-check' : '#i-alert' ?>" />
                                        </svg>
                                        <div><?= htmlspecialchars($msgRegenUsernames, ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                <?php } ?>
                                <div class="field">
                                    <button type="submit" name="regenUsernames" class="btn btn--primary"><?php echo bookfind_translate('Regenerate usernames'); ?></button>
                                </div>
                            </div>
                        </div>
                    </form>
                <?php } ?>
            </div>
        </div>
    </main>
    <?php include ROOT_PATH . '/includes/footer.php'; ?>
</body>

</html>
<?php