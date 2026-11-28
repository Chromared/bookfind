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
require_once ROOT_PATH . '/actions/functions/sessionInit.php';
if (!isset($_SESSION['auth'])) {
    header('Location: ' . url('login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'])));
    exit();
}

if (isset($db) && $db instanceof PDO && in_array((string) ($_SESSION['grade'] ?? ''), ['1', '2'], true)) {
    require_once ROOT_PATH . '/actions/functions/backupFunction.php';
    bookfind_check_automatic_backup($db);
}
