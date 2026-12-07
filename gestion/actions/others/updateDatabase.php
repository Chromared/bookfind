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
if (isset($_POST['databaseValidate'])) {
    require_once ROOT_PATH . '/actions/functions/csrfFunction.php';
    csrf_verify();
    $newHost = trim($_POST['host'] ?? '');
    $newDbname = trim($_POST['dbname'] ?? '');
    $newUsername = trim($_POST['user'] ?? '');
    $newPassword = $_POST['password'] ?? '';

    $filePath = realpath(ROOT_PATH . '/actions/database.php');
    if ($filePath === false) {
        $filePath = ROOT_PATH . '/actions/database.php';
    }

    $testOk = false;
    $testBdd = null;
    try {
        $testBdd = new PDO('mysql:host=' . $newHost . ';dbname=' . $newDbname . ';charset=utf8', $newUsername, $newPassword);
        $testBdd->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $testOk = true;
    } catch (PDOException $e) {
        $db_update_msg = bookfind_translate('Unable to connect with these credentials.');
        $db_update_type = 'danger';
    }

    $expectedTables = [];
    if ($testOk) {
        $sqlPath = realpath(ROOT_PATH . '/actions/bookfind.sql');
        if ($sqlPath === false) {
            $sqlPath = ROOT_PATH . '/actions/bookfind.sql';
        }

        if (is_readable($sqlPath)) {
            $sqlContent = file_get_contents($sqlPath);
            if ($sqlContent !== false) {
                if (preg_match_all('/CREATE TABLE\s+`([^`]+)`/i', $sqlContent, $matches)) {
                    $expectedTables = array_values(array_unique($matches[1]));
                }
            }
        } else {
            $db_update_msg = bookfind_translate('Unable to read actions/bookfind.sql to verify the tables.');
            $db_update_type = 'danger';
            $testOk = false;
        }

        if ($testOk && !empty($expectedTables)) {
            $missingTables = [];
            $checkStmt = $testBdd->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = :schema AND table_name = :table');
            $homepageTables = [
                'homepage_settings',
                'homepage_sections',
                'homepage_categories',
                'homepage_playlist_books',
            ];
            foreach ($expectedTables as $t) {
                $checkStmt->execute(['schema' => $newDbname, 'table' => $t]);
                $count = (int) $checkStmt->fetchColumn();
                if ($count === 0 && !in_array($t, $homepageTables, true)) {
                    $missingTables[] = $t;
                }
            }

            if (!empty($missingTables)) {
                $db_update_msg = sprintf(bookfind_translate('Connection successful but missing tables: %s. Update refused.'), implode(', ', $missingTables));
                $db_update_type = 'danger';
                $testOk = false;
            }
        }
    }

    if ($testOk) {
        require_once ROOT_PATH . '/actions/functions/homepageFunction.php';
        try {
            bookfind_homepage_ensure_schema($testBdd);
        } catch (Throwable $exception) {
            error_log('BookFind could not migrate homepage configuration tables: ' . $exception->getMessage());
            $db_update_msg = bookfind_translate('Unable to prepare the homepage settings tables. Check the database privileges.');
            $db_update_type = 'danger';
            $testOk = false;
        }
    }

    if ($testOk) {
        $fileContent = file_get_contents($filePath);

        // Use preg_replace_callback + var_export to write properly escaped PHP values
        $fileContent = preg_replace_callback('/\\$host\s*=\s*\'[^\']*\';/', function ($m) use ($newHost) {
            return '$host = ' . var_export($newHost, true) . ';';
        }, $fileContent);

        $fileContent = preg_replace_callback('/\\$username\s*=\s*\'[^\']*\';/', function ($m) use ($newUsername) {
            return '$username = ' . var_export($newUsername, true) . ';';
        }, $fileContent);

        $fileContent = preg_replace_callback('/\\$password\s*=\s*\'[^\']*\';/', function ($m) use ($newPassword) {
            return '$password = ' . var_export($newPassword, true) . ';';
        }, $fileContent);

        $fileContent = preg_replace_callback('/\\$dbname\s*=\s*\'[^\']*\';/', function ($m) use ($newDbname) {
            return '$dbname = ' . var_export($newDbname, true) . ';';
        }, $fileContent);

        file_put_contents($filePath, $fileContent);

        if (is_readable($filePath)) {
            include $filePath;
        }

        $appBdd = $GLOBALS['db'] ?? null;
        if ($appBdd instanceof PDO) {
            try {
                $check = $appBdd->prepare("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'logs'");
                $check->execute();
                if ((int) $check->fetchColumn() > 0) {
                    SaveLog($appBdd, $_SERVER['REQUEST_URI'], 'database.php modified', 'Database connection details modified');
                }
            } catch (Exception $e) {
            }
        }

        $db_update_msg = bookfind_translate('Details saved successfully.');
        $db_update_type = 'success';

        header('Location: ' . url('gestion/bookfind.php?tab=database'));
    }
}
