<?php
/* Copyright (C) 2026 Solauv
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
 * \file    ajax/eventsearch.php
 * \ingroup dolical
 * \brief   Result list of the search field of the calendar, as JSON : the events that match, in the agendas shown and
 *          then in the other agendas the user may display. Only when the setting DOLICAL_SEARCH_LIST is on
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
    define('NOREQUIREHTML', '1');
}

if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once __DIR__ . '/../lib/dolical_event.lib.php';

global $hookmanager, $user;

header('Content-Type: application/json; charset=utf-8');

// The calendar is for the internal users, as its pages ; the list is a setting of the module
if (!$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read') || $user->socid > 0) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'NotEnoughPermissions']);
    exit;
}
if (!getDolGlobalInt('DOLICAL_SEARCH_LIST')) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Disabled']);
    exit;
}

// Nothing is written to the session from here : release its lock, else the loading of the period (events.php) of the same
// person waits behind the list, and so do the requests that were aborted by the browser and still run
session_write_close();

// The list answers from 2 characters (a single letter matches almost everything) and reads at most 100 ; the filter of the
// period keeps its own behaviour
$search = dol_substr(trim(GETPOST('search', 'alphanohtml')), 0, 100);
if (dol_strlen($search) < 2) {
    echo json_encode(['success' => true, 'groups' => ['shown' => ['events' => [], 'more' => false], 'others' => ['events' => [], 'more' => false]]]);
    exit;
}

// The other modules filter and complete the events by the context of the calendar (see dolical_fetch_events())
$hookmanager->initHooks(['dolicalcalendar']);

$filters = [
    'hideauto'       => GETPOSTINT('hideauto'),
    'hiderelaunches' => GETPOSTINT('hiderelaunches'),
    'status'         => in_array(GETPOST('status', 'aZ09'), ['todo', 'done']) ? GETPOST('status', 'aZ09') : 'all',
    'types'          => array_filter(explode(',', GETPOST('types', 'alphanohtml'))),
    'socid'          => 0,
    'projectid'      => 0,
    'search'         => $search,
];
$ticked = array_filter(array_map('intval', explode(',', GETPOST('users', 'intcomma'))));

echo json_encode(['success' => true, 'groups' => dolical_search_results($user, $ticked, $filters, 20, GETPOST('scope', 'aZ09') === 'all')]);
