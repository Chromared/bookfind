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



<?php function ConversionDateHour($timestamp) {
    if (!is_numeric($timestamp)) {
        echo bookfind_translate("Invalid date format");
    } else {
        $timestamp = (int) $timestamp;
        $formattedDate = gmdate("d/m/Y", $timestamp) . ' ' . bookfind_translate('at') . ' ' . gmdate("H\hi", $timestamp);
        echo '<time data-local-datetime datetime="' . gmdate('Y-m-d\TH:i:s\Z', $timestamp) . '">'
            . htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8')
            . '</time>';
    }
}