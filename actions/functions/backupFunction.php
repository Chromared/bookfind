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

const BOOKFIND_BACKUP_RETENTION = 10;
const BOOKFIND_BACKUP_INTERVAL = 86400;
const BOOKFIND_BACKUP_CHECK_INTERVAL = 3600;

function bookfind_backup_directory(): string
{
    $directory = ROOT_PATH . DIRECTORY_SEPARATOR . 'var' . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the backup directory.');
    }

    $accessRules = $directory . DIRECTORY_SEPARATOR . '.htaccess';
    if (!is_file($accessRules) || !is_readable($accessRules)) {
        throw new RuntimeException('The backup directory access rules are missing.');
    }

    $rules = file_get_contents($accessRules);
    if ($rules === false || !str_contains($rules, 'Require all denied')) {
        throw new RuntimeException('The backup directory is not protected from direct web access.');
    }

    return $directory;
}

function bookfind_backup_filename_is_valid(string $filename): bool
{
    return preg_match('/^bookfind-\d{8}-\d{6}-[a-f0-9]{8}\.sql\.gz$/D', $filename) === 1;
}

function bookfind_backup_file_path(string $filename): string
{
    if (!bookfind_backup_filename_is_valid($filename)) {
        throw new InvalidArgumentException('Invalid backup filename.');
    }

    $directory = bookfind_backup_directory();
    $path = $directory . DIRECTORY_SEPARATOR . $filename;
    if (is_link($path) || !is_file($path)) {
        throw new RuntimeException('Backup file not found.');
    }

    $realPath = realpath($path);
    if ($realPath === false || dirname($realPath) !== realpath($directory)) {
        throw new RuntimeException('Backup file path is invalid.');
    }

    return $realPath;
}

function bookfind_backup_list(): array
{
    $directory = bookfind_backup_directory();
    $entries = scandir($directory);
    if ($entries === false) {
        throw new RuntimeException('Unable to list backup files.');
    }

    $backups = [];
    foreach ($entries as $filename) {
        if (!bookfind_backup_filename_is_valid($filename) || is_link($directory . DIRECTORY_SEPARATOR . $filename)) {
            continue;
        }

        $path = $directory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path)) {
            continue;
        }

        $modified = filemtime($path);
        $size = filesize($path);
        if ($modified === false || $size === false) {
            throw new RuntimeException('Unable to read backup file metadata.');
        }

        $backups[] = ['name' => $filename, 'modified' => $modified, 'size' => $size];
    }

    usort($backups, static function (array $left, array $right): int {
        return ($right['modified'] <=> $left['modified']) ?: strcmp($right['name'], $left['name']);
    });

    return $backups;
}

function bookfind_backup_write($stream, string $contents): void
{
    $length = strlen($contents);
    for ($offset = 0; $offset < $length;) {
        $written = gzwrite($stream, substr($contents, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Unable to write the backup file.');
        }
        $offset += $written;
    }
}

function bookfind_backup_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function bookfind_backup_prune(string $keepFilename): void
{
    $backups = bookfind_backup_list();
    $directory = bookfind_backup_directory();
    usort($backups, static function (array $left, array $right) use ($keepFilename): int {
        if ($left['name'] === $keepFilename) {
            return -1;
        }
        if ($right['name'] === $keepFilename) {
            return 1;
        }
        return ($right['modified'] <=> $left['modified']) ?: strcmp($right['name'], $left['name']);
    });

    foreach (array_slice($backups, BOOKFIND_BACKUP_RETENTION) as $backup) {
        $path = $directory . DIRECTORY_SEPARATOR . $backup['name'];
        if (!unlink($path)) {
            throw new RuntimeException('Unable to remove an expired backup.');
        }
    }
}

function bookfind_create_backup(PDO $db): string
{
    $directory = bookfind_backup_directory();
    $filename = 'bookfind-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sql.gz';
    $partialPath = $directory . DIRECTORY_SEPARATOR . $filename . '.partial';
    $finalPath = $directory . DIRECTORY_SEPARATOR . $filename;
    $stream = gzopen($partialPath, 'wb9');
    if ($stream === false) {
        throw new RuntimeException('Unable to open the backup file for writing.');
    }

    $transactionStarted = false;
    try {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        $transactionStarted = true;

        bookfind_backup_write($stream, "-- BookFind database backup\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        $objects = $db->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        $views = [];
        foreach ($objects as $object) {
            if (($object[1] ?? '') === 'VIEW') {
                $views[] = (string) $object[0];
            } else {
                $tables[] = (string) $object[0];
            }
        }

        foreach ($tables as $table) {
            $quotedTable = bookfind_backup_quote_identifier($table);
            $createTable = $db->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_NUM);
            if (!isset($createTable[1])) {
                throw new RuntimeException('Unable to read a table definition.');
            }

            bookfind_backup_write($stream, 'DROP TABLE IF EXISTS ' . $quotedTable . ";\n" . $createTable[1] . ";\n\n");

            $columns = $db->query('SHOW FULL COLUMNS FROM ' . $quotedTable)->fetchAll(PDO::FETCH_ASSOC);
            $columnNames = array_map(static fn(array $column): string => (string) $column['Field'], $columns);
            $binaryColumns = [];
            foreach ($columns as $index => $column) {
                if (preg_match('/(?:binary|blob)/i', (string) $column['Type']) === 1) {
                    $binaryColumns[$index] = true;
                }
            }

            if ($columnNames === []) {
                continue;
            }

            $rows = $db->query('SELECT * FROM ' . $quotedTable);
            while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
                $values = [];
                foreach ($row as $index => $value) {
                    if ($value === null) {
                        $values[] = 'NULL';
                        continue;
                    }

                    if (is_resource($value)) {
                        $value = stream_get_contents($value);
                        if ($value === false) {
                            throw new RuntimeException('Unable to read a binary database value.');
                        }
                    }

                    if (isset($binaryColumns[$index])) {
                        $values[] = '0x' . bin2hex((string) $value);
                        continue;
                    }

                    $quotedValue = $db->quote((string) $value);
                    if ($quotedValue === false) {
                        throw new RuntimeException('Unable to encode a database value.');
                    }
                    $values[] = $quotedValue;
                }

                $quotedColumns = array_map('bookfind_backup_quote_identifier', $columnNames);
                $statement = 'INSERT INTO ' . $quotedTable . ' (' . implode(', ', $quotedColumns) . ') VALUES (' . implode(', ', $values) . ");\n";
                bookfind_backup_write($stream, $statement);
            }
            bookfind_backup_write($stream, "\n");
        }

        foreach ($views as $view) {
            $quotedView = bookfind_backup_quote_identifier($view);
            $createView = $db->query('SHOW CREATE VIEW ' . $quotedView)->fetch(PDO::FETCH_NUM);
            if (!isset($createView[1])) {
                throw new RuntimeException('Unable to read a view definition.');
            }

            bookfind_backup_write($stream, 'DROP VIEW IF EXISTS ' . $quotedView . ";\n" . $createView[1] . ";\n\n");
        }

        $db->commit();
        $transactionStarted = false;

        if (!gzclose($stream)) {
            $stream = false;
            throw new RuntimeException('Unable to finish writing the backup file.');
        }
        $stream = false;

        if (!rename($partialPath, $finalPath)) {
            throw new RuntimeException('Unable to finalize the backup file.');
        }

        bookfind_backup_prune($filename);
        return $filename;
    } catch (Throwable $exception) {
        if ($transactionStarted && $db->inTransaction()) {
            $db->rollBack();
        }
        if ($stream !== false) {
            gzclose($stream);
        }
        if (is_file($partialPath) && !unlink($partialPath)) {
            error_log('BookFind could not remove an incomplete backup file.');
        }
        throw $exception;
    }
}

function bookfind_create_backup_if_due(PDO $db): ?string
{
    $directory = bookfind_backup_directory();
    $lockPath = $directory . DIRECTORY_SEPARATOR . '.auto-backup.lock';
    $lock = fopen($lockPath, 'c');
    if ($lock === false) {
        throw new RuntimeException('Unable to open the automatic backup lock.');
    }

    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Unable to lock automatic backup creation.');
        }

        $backups = bookfind_backup_list();
        if ($backups !== [] && time() - $backups[0]['modified'] <= BOOKFIND_BACKUP_INTERVAL) {
            return null;
        }

        return bookfind_create_backup($db);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function bookfind_check_automatic_backup(PDO $db): void
{
    if (!isset($_SESSION['auth']) || !in_array((string) ($_SESSION['grade'] ?? ''), ['1', '2'], true)) {
        return;
    }

    $now = time();
    if ($now - (int) ($_SESSION['bookfind_backup_last_check'] ?? 0) < BOOKFIND_BACKUP_CHECK_INTERVAL) {
        return;
    }

    $_SESSION['bookfind_backup_last_check'] = $now;
    try {
        bookfind_create_backup_if_due($db);
    } catch (Throwable $exception) {
        error_log('BookFind automatic backup failed: ' . $exception->getMessage());
    }
}
