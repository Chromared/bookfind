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
<?php require_once __DIR__ . '/includes/paths.php';
require_once ROOT_PATH . '/actions/functions/sessionInit.php'; ?>

<?php
require_once ROOT_PATH . '/actions/functions/sessionInit.php';
require_once ROOT_PATH . '/actions/database.php';
?>
<?php
if (isset($_POST['googleBooksApiKeyValidate'])) {
    $newGoogleBooksApiKey = trim($_POST['googleBooksApiKey'] ?? '');
    $filePath = ROOT_PATH . '/actions/database.php';

    if ($newGoogleBooksApiKey === '') {
        $google_books_key_msg = bookfind_translate('Enter a Google Books API key.');
        $google_books_key_type = 'danger';
    } else {
        $fileContent = file_get_contents($filePath);
        if ($fileContent === false) {
            $google_books_key_msg = bookfind_translate('Unable to read actions/database.php.');
            $google_books_key_type = 'danger';
        } else {
            $matchCount = 0;
            $updatedContent = preg_replace_callback('/^[ \t]*\$googleBooksApiKey[ \t]*=[^\r\n]*;[ \t]*$/m', function () use ($newGoogleBooksApiKey) {
                return '    $googleBooksApiKey = ' . var_export($newGoogleBooksApiKey, true) . ';';
            }, $fileContent, 1, $matchCount);

            if ($updatedContent === null || $matchCount !== 1) {
                $google_books_key_msg = bookfind_translate('Unable to update the Google Books API key in actions/database.php.');
                $google_books_key_type = 'danger';
            } elseif (file_put_contents($filePath, $updatedContent, LOCK_EX) === false) {
                $google_books_key_msg = bookfind_translate('Unable to save actions/database.php.');
                $google_books_key_type = 'danger';
            } else {
                $googleBooksApiKey = $newGoogleBooksApiKey;
                if (function_exists('opcache_invalidate')) {
                    opcache_invalidate($filePath, true);
                }
                $google_books_key_msg = bookfind_translate('Google Books API key saved successfully.');
                $google_books_key_type = 'success';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= $GLOBALS['bookfindLocale'] === 'fr_FR' ? 'fr' : 'en'; ?>" data-theme="<?php include ROOT_PATH . '/actions/users/decodeThemeAction.php'; ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= bookfind_translate('BookFind — Project configuration'); ?></title>
    <?php include ROOT_PATH . '/includes/header.php'; ?>
</head>

<body>
    <?php include ROOT_PATH . '/includes/navbar.php'; ?>

    <main class="page">
        <div class="container">
            <div class="narrow stack">
                <div class="center">
                    <h1><?= bookfind_translate('Welcome to BookFind!'); ?></h1>
                    <h2 class="text-subtle" style="font-size:1rem;font-weight:500;"><?= bookfind_translate('Site configuration file'); ?></h2>
                    <div class="alert alert--warning center" role="alert">
                        <svg class="icon">
                            <use href="#i-alert" />
                        </svg>
                        <div><?= bookfind_translate('Follow the steps in order. Some will disappear once completed.'); ?></div>
                    </div>
                </div>

                <!-- Step 1: Database access -->
                <?php if (empty($host) && empty($dbname) && empty($username)) { ?>
                    <div class="card">
                        <div class="card__header">1. <?= bookfind_translate('Configure MySQL access'); ?></div>
                        <div class="card__body">
                            <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post">
                                <?= csrf_field(); ?>
                                <div class="field">
                                    <label for="host" class="label"><?= bookfind_translate('Host'); ?></label>
                                    <input type="text" class="input" id="host" name="host" required>
                                </div>
                                <div class="field">
                                    <label for="username" class="label"><?= bookfind_translate('Username'); ?></label>
                                    <input type="text" class="input" id="username" name="username" required>
                                </div>
                                <div class="field">
                                    <label for="password" class="label"><?= bookfind_translate('Password'); ?></label>
                                    <input type="password" class="input" id="password" name="password">
                                </div>
                                <button type="submit" class="btn btn--primary btn--block">
                                    <svg class="icon">
                                        <use href="#i-save" />
                                    </svg><?= bookfind_translate('Save'); ?>
                                </button>
                            </form>
                            <?php
                            if (isset($_POST['host'], $_POST['username'], $_POST['password']) && !empty($_POST['host']) && !empty($_POST['username'])) {
                                $host = trim($_POST['host']);
                                $username = trim($_POST['username']);
                                $password = $_POST['password'];
                                $filePath = ROOT_PATH . '/actions/database.php';
                                $fileContent = file_get_contents($filePath);

                                // Write safe PHP values using var_export via callback
                                $fileContent = preg_replace_callback('/\$host\s*=\s*\'[^\']*\';/', function ($m) use ($host) {
                                    return '$host = ' . var_export($host, true) . ';';
                                }, $fileContent);
                                $fileContent = preg_replace_callback('/\$username\s*=\s*\'[^\']*\';/', function ($m) use ($username) {
                                    return '$username = ' . var_export($username, true) . ';';
                                }, $fileContent);
                                $fileContent = preg_replace_callback('/\$password\s*=\s*\'[^\']*\';/', function ($m) use ($password) {
                                    return '$password = ' . var_export($password, true) . ';';
                                }, $fileContent);

                                file_put_contents($filePath, $fileContent);
                                if (function_exists('opcache_invalidate')) {
                                    opcache_invalidate($filePath, true);
                                }
                                echo '<div class="alert alert--success mt-3"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Saved successfully!') . ' <a href="' . htmlspecialchars(url('configuration.php'), ENT_QUOTES, 'UTF-8') . '">' . bookfind_translate('Reload the page') . '</a>.</div></div>';
                            }
                            ?>
                        </div>
                    </div>
                <?php } else {
                    echo '<div class="alert alert--success"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Step 1 completed.') . '</div></div>';
                    $step1 = true;
                } ?>

                <!-- Step 2: Import database -->
                <?php if (empty($dbname)) { ?>
                    <div class="card">
                        <div class="card__header">2. <?= bookfind_translate('Import the database'); ?></div>
                        <div class="card__body">
                            <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post" class="mb-3">
                                <?= csrf_field(); ?>
                                <div class="mb-2">
                                    <button type="submit" name="import" class="btn btn--primary btn--block">
                                        <svg class="icon">
                                            <use href="#i-db" />
                                        </svg><?= bookfind_translate('Import the database (create + tables)'); ?>
                                    </button>
                                </div>
                                <label class="check mb-3">
                                    <input type="checkbox" value="1" id="onlyTables" name="onlyTables">
                                    <?= bookfind_translate('The database already exists — import tables only'); ?>
                                </label>
                                <div class="input-group">
                                    <input type="text" name="dbname_import" class="input" placeholder="<?= bookfind_translate("Database name (optional, default 'bookfind')"); ?>">
                                    <button type="submit" name="import" class="btn btn--secondary"><?= bookfind_translate('Import'); ?></button>
                                </div>
                            </form>
                            <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post">
                                <?= csrf_field(); ?>
                                <div class="input-group">
                                    <input type="text" name="dbname" class="input" placeholder="<?= bookfind_translate('Database name'); ?>" required>
                                    <button type="submit" name="alreadyImport" class="btn btn--secondary"><?= bookfind_translate('I have already imported the database'); ?></button>
                                </div>
                            </form>
                            <?php
                            if (isset($_POST['dbname'], $_POST['alreadyImport']) && !empty($_POST['dbname'])) {
                                if (!empty($host) && !empty($username)) {
                                    $dbname = $_POST['dbname'];
                                    $filePath = ROOT_PATH . '/actions/database.php';
                                    $fileContent = file_get_contents($filePath);
                                    $fileContent = preg_replace_callback('/\$dbname\s*=\s*\'[^\']*\';/', function ($m) use ($dbname) {
                                        return '$dbname = ' . var_export($dbname, true) . ';';
                                    }, $fileContent);
                                    file_put_contents($filePath, $fileContent);
                                    try {
                                        $db = new PDO('mysql:host=' . $host . ';dbname=' . $dbname . ';charset=utf8', $username, $password);
                                        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                    } catch (PDOException $e) {
                                        $db = null;
                                        echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Cannot connect to database') . ' "' . htmlspecialchars($dbname) . '": ' . htmlspecialchars($e->getMessage()) . '</div>';
                                    }
                                    $sqlFilePath = ROOT_PATH . '/actions/bookfind.sql';
                                    if (file_exists($sqlFilePath) && isset($db) && $db !== null) {
                                        $sql = file_get_contents($sqlFilePath);
                                        $sql = preg_replace('/CREATE DATABASE\s+IF NOT EXISTS.*?;|CREATE DATABASE.*?;|USE `.*?`;/is', '', $sql);
                                        $queries = array_filter(array_map('trim', explode(';', $sql)));
                                        foreach ($queries as $query) {
                                            if (!empty($query)) {
                                                try {
                                                    $db->exec($query);
                                                } catch (Exception $e) {
                                                    echo '<div class="alert alert--danger">' . bookfind_translate('SQL execution error:') . ' ' . htmlspecialchars($e->getMessage()) . '</div>';
                                                }
                                            }
                                        }
                                        echo '<div class="alert alert--success mt-3">' . bookfind_translate('Tables imported.') . ' <a href="' . htmlspecialchars(url('configuration.php'), ENT_QUOTES, 'UTF-8') . '">' . bookfind_translate('Reload the page') . '</a>.</div>';
                                    } elseif (!file_exists($sqlFilePath)) {
                                        echo '<div class="alert alert--warning mt-3">' . bookfind_translate('SQL file not found.') . '</div>';
                                    } else {
                                        echo '<div class="alert alert--danger mt-3">' . sprintf(bookfind_translate('Cannot connect to database "%s". Check your MySQL credentials and that the server is running.'), htmlspecialchars($dbname)) . '</div>';
                                    }
                                } else {
                                    echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Missing MySQL credentials. Fill in the form above first.') . '</div>';
                                }
                            }

                            if (isset($_POST['import'])) {
                                if (!empty($host) && !empty($username)) {
                                    // If the user requests to import only tables
                                    if (!empty($_POST['onlyTables'])) {
                                        $dbnameInput = !empty($_POST['dbname_import']) ? trim($_POST['dbname_import']) : 'bookfind';
                                        $sqlFilePath = ROOT_PATH . '/actions/bookfind.sql';
                                        if (!file_exists($sqlFilePath)) {
                                            echo '<div class="alert alert--warning mt-3">' . bookfind_translate('SQL file not found.') . '</div>';
                                            goto end_import;
                                        }
                                        // Connect directly to the provided database
                                        // (including database.php would serve the old version from the OPcache)
                                        try {
                                            $db = new PDO('mysql:host=' . $host . ';dbname=' . $dbnameInput . ';charset=utf8', $username, $password);
                                            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                        } catch (PDOException $e) {
                                            echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Cannot connect to database') . ' "' . htmlspecialchars($dbnameInput) . '": ' . htmlspecialchars($e->getMessage()) . '</div>';
                                            goto end_import;
                                        }
                                        $sql = file_get_contents($sqlFilePath);
                                        $cleanSql = preg_replace('/CREATE DATABASE\s+IF NOT EXISTS.*?;|CREATE DATABASE.*?;|USE `.*?`;/is', '', $sql);
                                        $queries = array_filter(array_map('trim', explode(';', $cleanSql)));
                                        foreach ($queries as $query) {
                                            if (!empty($query)) {
                                                try {
                                                    $db->exec($query);
                                                } catch (Exception $e) {
                                                    echo '<div class="alert alert--danger">' . bookfind_translate('SQL execution error:') . ' ' . htmlspecialchars($e->getMessage()) . '</div>';
                                                }
                                            }
                                        }
                                        // Only write the DB name to the config file once the import succeeded
                                        $filePath = ROOT_PATH . '/actions/database.php';
                                        $fileContent = file_get_contents($filePath);
                                        $fileContent = preg_replace_callback('/\$dbname\s*=\s*\'[^\']*\';/', function ($m) use ($dbnameInput) {
                                            return '$dbname = ' . var_export($dbnameInput, true) . ';';
                                        }, $fileContent);
                                        file_put_contents($filePath, $fileContent);
                                        if (function_exists('opcache_invalidate')) {
                                            opcache_invalidate($filePath, true);
                                        }
                                        echo '<div class="alert alert--success mt-3">' . bookfind_translate('Tables imported.') . ' <a href="' . htmlspecialchars(url('configuration.php'), ENT_QUOTES, 'UTF-8') . '">' . bookfind_translate('Reload the page') . '</a>.</div>';
                                        // End of import-only-tables flow
                                        goto end_import;
                                    }

                                    $sqlFilePath = ROOT_PATH . '/actions/bookfind.sql';
                                    if (file_exists($sqlFilePath)) {
                                        $sql = file_get_contents($sqlFilePath);
                                        // Create the database without connecting to a non-existent database
                                        try {
                                            $tmpDsn = 'mysql:host=' . $host . ';charset=utf8';
                                            $tmpPdo = new PDO($tmpDsn, $username, $password);
                                            $tmpPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                            $tmpPdo->exec('CREATE DATABASE IF NOT EXISTS `bookfind` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
                                        } catch (Exception $e) {
                                            echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Unable to create the database:') . ' ' . htmlspecialchars($e->getMessage()) . '</div>';
                                            // Stop here
                                            goto end_import;
                                        }
                                        // Connect directly to the newly created database
                                        // (including database.php would serve the old version from the OPcache)
                                        try {
                                            $db = new PDO('mysql:host=' . $host . ';dbname=bookfind;charset=utf8', $username, $password);
                                            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                                        } catch (PDOException $e) {
                                            echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Cannot connect to database') . ' "bookfind": ' . htmlspecialchars($e->getMessage()) . '</div>';
                                            goto end_import;
                                        }
                                        // Remove any CREATE DATABASE / USE lines from the dump before execution
                                        $cleanSql = preg_replace('/CREATE DATABASE\s+IF NOT EXISTS.*?;|CREATE DATABASE.*?;|USE `.*?`;/is', '', $sql);
                                        $queries = array_filter(array_map('trim', explode(';', $cleanSql)));
                                        foreach ($queries as $query) {
                                            if (!empty($query)) {
                                                try {
                                                    $db->exec($query);
                                                } catch (Exception $e) {
                                                    echo '<div class="alert alert--danger">' . bookfind_translate('SQL execution error:') . ' ' . htmlspecialchars($e->getMessage()) . '</div>';
                                                }
                                            }
                                        }
                                        // Only write the DB name to the config file once the import succeeded
                                        $filePath = ROOT_PATH . '/actions/database.php';
                                        $fileContent = file_get_contents($filePath);
                                        $fileContent = preg_replace_callback('/\$dbname\s*=\s*\'[^\']*\';/', function ($m) {
                                            return '$dbname = ' . var_export('bookfind', true) . ';';
                                        }, $fileContent);
                                        file_put_contents($filePath, $fileContent);
                                        if (function_exists('opcache_invalidate')) {
                                            opcache_invalidate($filePath, true);
                                        }
                                        echo '<div class="alert alert--success mt-3">' . bookfind_translate('Database imported.') . ' <a href="' . htmlspecialchars(url('configuration.php'), ENT_QUOTES, 'UTF-8') . '">' . bookfind_translate('Reload the page') . '</a>.</div>';
                                    } else {
                                        echo '<div class="alert alert--warning mt-3">' . bookfind_translate('SQL file not found.') . '</div>';
                                    }
                                } else {
                                    echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Missing MySQL credentials. Fill in the form above first.') . '</div>';
                                }
                            }
                            end_import:
                            ?>
                        </div>
                    </div>
                <?php } else {
                    echo '<div class="alert alert--success"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Step 2 completed.') . '</div></div>';
                    $step2 = true;
                } ?>

                <!-- Step 3: Create classes -->
                <div class="card">
                    <div class="card__header">3. <?= bookfind_translate('Create classes'); ?></div>
                    <div class="card__body">
                        <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post" class="mb-3">
                            <?= csrf_field(); ?>
                            <div class="input-group"> <input type="text" list="classes" id="class_name" name="class_name" class="input" placeholder="<?= bookfind_translate('e.g. 6B'); ?>" required>
                                <button type="submit" name="validate" class="btn btn--primary"><?= bookfind_translate('Add'); ?></button>
                            </div>
                            <datalist id="classes">
                                <?php echo '<option value="' . htmlspecialchars($_POST['class_name'] ?? '') . '">' . htmlspecialchars($_POST['class_name'] ?? '') . '</option>'; ?>
                                <?php if (isset($db) && $db !== null) {
                                    include ROOT_PATH . '/actions/functions/getClassesAndOptions.php';
                                } ?>
                            </datalist>
                        </form>
                        <?php
                        if (isset($_POST['validate'], $_POST['class_name']) && !empty($_POST['class_name'])) {
                            if (!empty($host) && !empty($dbname) && !empty($username) && isset($db) && $db !== null) {
                                $class_name = $_POST['class_name'];
                                $checkIfClassAlreadyExists = $db->prepare('SELECT name FROM classes WHERE name = ?');
                                $checkIfClassAlreadyExists->execute([$class_name]);
                                if ($checkIfClassAlreadyExists->rowCount() == 0) {
                                    $addClass = $db->prepare('INSERT INTO classes SET name = ?');
                                    $addClass->execute([$class_name]);
                                    echo '<div class="alert alert--success mt-3">' . bookfind_translate('Class added successfully.') . '</div>';
                                } else {
                                    echo '<div class="alert alert--warning mt-3">' . bookfind_translate('This class already exists.') . '</div>';
                                }
                            } else {
                                echo '<div class="alert alert--danger mt-3">' . bookfind_translate('Missing MySQL credentials. Fill in the form above first.') . '</div>';
                            }
                        }

                        if (!empty($host) && !empty($dbname) && !empty($username) && isset($db) && $db !== null) {
                            $checkIfClassExists = $db->query('SELECT name FROM classes');
                            if ($checkIfClassExists->rowCount() > 0) {
                                echo '<div class="alert alert--success"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Step 3 completed.') . '</div></div>';
                                $step3 = true;
                            }
                        }
                        ?>
                    </div>
                </div>

                <!-- Step 4: Administrator account -->
                <?php $dbOk = isset($db) && $db !== null;
                $hasUsers = $dbOk && $db->query('SELECT id FROM users')->rowCount() > 0;
                if (!$hasUsers) { ?>
                    <div class="alert alert--info">
                        <svg class="icon">
                            <use href="#i-info" />
                        </svg>
                        <div>4. <?= bookfind_translate('Create the first administrator account by signing up via the'); ?> <a href="<?= url('signup.php'); ?>"><?= bookfind_translate('signup page'); ?></a>.</div>
                    </div>
                <?php } else {
                    echo '<div class="alert alert--success"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Step 4 completed.') . '</div></div>';
                    $step4 = true;
                } ?>

                <!-- Step 5: Google Books API key -->
                <?php if (empty($googleBooksApiKey)) { ?>
                    <div class="card">
                        <div class="card__header">5. <?= bookfind_translate('Configure the Google Books API key'); ?></div>
                        <div class="card__body">
                            <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post">
                                <?= csrf_field(); ?>
                                <div class="field">
                                    <label for="googleBooksApiKey" class="label"><?= bookfind_translate('Google Books API key'); ?></label>
                                    <input type="password" class="input" id="googleBooksApiKey" name="googleBooksApiKey" autocomplete="off" required>
                                </div>
                                <button type="submit" name="googleBooksApiKeyValidate" class="btn btn--primary btn--block">
                                    <svg class="icon"><use href="#i-save" /></svg><?= bookfind_translate('Save'); ?>
                                </button>
                            </form>
                            <?php if (isset($google_books_key_msg)) { ?>
                                <div class="alert alert--<?= htmlspecialchars($google_books_key_type, ENT_QUOTES, 'UTF-8'); ?> mt-3"><?= htmlspecialchars($google_books_key_msg, ENT_QUOTES, 'UTF-8'); ?></div>
                            <?php } ?>
                        </div>
                    </div>
                <?php } else {
                    echo '<div class="alert alert--success"><svg class="icon"><use href="#i-check"/></svg><div>' . bookfind_translate('Step 5 completed.') . '</div></div>';
                    $step5 = true;
                } ?>

                <!-- Remove configuration file -->
                <?php if (isset($step1, $step2, $step3, $step4, $step5) && $step1 && $step2 && $step3 && $step4 && $step5) { ?>
                    <div class="card">
                        <div class="card__body center">
                            <h2><?= bookfind_translate('Congratulations! Configuration complete.'); ?></h2>
                            <p class="text-subtle"><?= bookfind_translate('For security reasons, please delete this file.'); ?></p>
                            <form action="<?= url(ltrim(str_replace(BASE_URL, '', $_SERVER['SCRIPT_NAME']), '/')) . (!empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''); ?>" method="post">
                                <?= csrf_field(); ?>
                                <button type="submit" name="delete" class="btn btn--danger">
                                    <svg class="icon">
                                        <use href="#i-trash" />
                                    </svg><?= bookfind_translate('Delete this file'); ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php if (isset($_POST['delete'])) {
                        unlink(ROOT_PATH . '/configuration.php');
                        echo '<div class="alert alert--success mt-3">' . bookfind_translate('File deleted successfully. You can now access the') . ' <a href="' . htmlspecialchars(url('index.php'), ENT_QUOTES, 'UTF-8') . '">' . bookfind_translate('site') . '</a>.</div>';
                    }
                } ?>
            </div>
        </div>
    </main>
    <?php include ROOT_PATH . '/includes/footer.php'; ?>
</body>

</html>