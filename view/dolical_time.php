<?php
/* Copyright (C) 2026 EVARISK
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
 * \file    view/dolical_time.php
 * \ingroup dolical
 * \brief   Hours against money, by third party and by project, and the meetings that are over without time
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once __DIR__ . '/../lib/dolical_event.lib.php';
require_once __DIR__ . '/../lib/dolical_time.lib.php';

global $db, $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'projects', 'bills', 'companies']);

// Security check : the money of everyone, for whoever may read every project and every invoice
if (!$user->hasRight('dolical', 'read') || !dolical_time_can_see_money($user)) {
    accessforbidden();
}

/*
 * View
 */

$periods = ['12months' => 'DoliCalMoney12Months', 'year' => 'DoliCalMoneyYear', 'all' => 'DoliCalMoneyAll'];
$period  = GETPOST('period', 'aZ09');
$period  = isset($periods[$period]) ? $period : '12months';
$now     = dol_now();
$from    = $period === 'all' ? 0 : ($period === 'year' ? dol_mktime(0, 0, 0, 1, 1, (int) dol_print_date($now, '%Y')) : dol_time_plus_duree($now, -12, 'm'));

$companies = dolical_time_money($from, $period === 'all' ? 0 : $now);
$missing   = dolical_time_available($user) ? dolical_time_missing($user) : [];
// The totals are the ones of the third parties : the time inside the company would hide what an hour brings
$totals    = [];
$clients   = array_filter($companies, function (array $company): bool {
    return $company['id'] > 0;
});
foreach (['seconds', 'commercial', 'sold', 'billed'] as $field) {
    $totals[$field] = array_sum(array_column($clients, $field));
}

$calendarUsers = dolical_get_calendar_users($user);
$config        = dolical_calendar_config($user, $calendarUsers, []);

dolical_header($langs->trans('DoliCalMoney'), 'dolical-page');

require __DIR__ . '/../core/tpl/dolical_money.tpl.php';

// End of page
llxFooter();
$db->close();
