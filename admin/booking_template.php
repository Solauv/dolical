<?php
/* Copyright (C) 2026 EVARISK <technique@evarisk.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    admin/booking_template.php
 * \ingroup dolical
 * \brief   Former address of the weekly template of the online booking, common to everybody : each person has his own
 *          now (view/dolical_booking_template.php). The links kept in a browser open it, on one's own
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

global $user;

if ($user->socid > 0) {
    accessforbidden();
}

$query = array_filter(['id' => GETPOSTINT('id') > 0 ? GETPOSTINT('id') : 0, 'from' => 'setup']);
header('Location: ' . dol_buildpath('/dolical/view/dolical_booking_template.php', 1) . '?' . http_build_query($query));
exit;
