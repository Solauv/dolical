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
 * \file    ajax/interventions.php
 * \ingroup dolical
 * \brief   Interventions to plan. Read by GET : the lines of the proposals with their blocks, or the window that places
 *          them. Changed by POST, with the token : a block placed, on a slot or on an event already there, cut or put
 *          together again, one of the calendar moved with its people, cut or taken out of it.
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

require_once __DIR__ . '/../lib/dolical_intervention.lib.php';

global $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'errors']);

header('Content-Type: application/json; charset=utf-8');

/**
 * Answer the JavaScript and stop
 *
 * @param  array $payload Answer, its error in plain text or encoded by trans()
 * @param  int   $code    HTTP code
 * @return void
 */
function dolical_interventions_answer(array $payload, int $code = 200): void
{
    if (isset($payload['error'])) {
        $payload['error']   = dol_html_entity_decode((string) $payload['error'], ENT_QUOTES | ENT_HTML5);
        $payload['success'] = $payload['success'] ?? $payload['error'] === '';
    }
    http_response_code($code);
    echo json_encode($payload);
    exit;
}

if (!dolical_intervention_available($user)) {
    dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
}

// The window, for the pages that do not have it yet
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && GETPOST('action', 'aZ09') === 'window') {
    header('Content-Type: text/html; charset=utf-8');
    $calendarConfig = dolical_calendar_config($user, dolical_get_calendar_users($user), []);
    require __DIR__ . '/../core/tpl/dolical_plan_modal.tpl.php';
    exit;
}

// What the people already have at the time of a block
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && GETPOST('action', 'aZ09') === 'conflict') {
    $people    = array_map('intval', explode(',', GETPOST('users', 'intcomma')));
    $conflicts = dolical_find_conflicts($user, GETPOSTINT('start'), GETPOSTINT('end'), $people, GETPOSTINT('id'));
    dolical_interventions_answer(['success' => true, 'conflict' => $conflicts[0] ?? null]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $keep = array_filter(array_map('intval', explode(',', GETPOST('keep', 'intcomma'))));
    dolical_interventions_answer(['success' => true] + dolical_intervention_to_plan($user, GETPOSTINT('line'), $keep));
}

// Every change requires the token of the session, whatever the setup
if (!dolical_valid_post()) {
    dolical_interventions_answer(['error' => $langs->trans('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry')], 403);
}

$lineId = GETPOSTINT('line');
$block  = ['unit' => GETPOSTINT('unit'), 'piece' => GETPOSTINT('piece')];

switch (GETPOST('action', 'aZ09')) {
    case 'place':
        dolical_interventions_answer(dolical_intervention_place($user, $lineId, $block, [
            'start'  => GETPOSTINT('start'),
            'end'    => GETPOSTINT('end'),
            'allday' => GETPOSTINT('allday'),
            'user'   => GETPOSTINT('user'),
            'users'  => array_map('intval', explode(',', GETPOST('users', 'intcomma'))),
        ]));
        break;

    case 'fit':
        // On an event already in the calendar : its date is the one of the block
        $event = dolical_load_event(GETPOSTINT('id'), $user);
        if ($event === null || !dolical_can_edit_event($user, $event)) {
            dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        dolical_interventions_answer(dolical_intervention_fit($event, $user, $lineId, $block, (bool) GETPOSTINT('stretch')));
        break;

    case 'move':
        // A block placed : its date, and the people who carry it out
        $event = dolical_load_event(GETPOSTINT('id'), $user);
        if ($event === null || !dolical_can_edit_event($user, $event)) {
            dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        dolical_interventions_answer(['error' => dolical_intervention_move($event, GETPOSTINT('start'), GETPOSTINT('end'), (bool) GETPOSTINT('allday'), array_map('intval', explode(',', GETPOST('users', 'intcomma'))), $user)]);
        break;

    case 'cut':
        dolical_interventions_answer(['error' => dolical_intervention_cut($user, $lineId, $block, GETPOSTINT('parts'))]);
        break;

    case 'join':
        dolical_interventions_answer(['error' => dolical_intervention_join($user, $lineId, $block['unit'])]);
        break;

    case 'uncut':
        // The cut undone : the second part goes back in the first one
        $event = dolical_load_event(GETPOSTINT('id'), $user);
        $other = dolical_load_event(GETPOSTINT('other'), $user);
        if ($event === null || $other === null || !dolical_can_edit_event($user, $event) || !dolical_can_delete_event($user, $other)) {
            dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        dolical_interventions_answer(['error' => dolical_intervention_uncut($event, $other, $user)]);
        break;

    case 'cutevent':
    case 'unplace':
        $event = dolical_load_event(GETPOSTINT('id'), $user);
        if ($event === null) {
            dolical_interventions_answer(['error' => $langs->trans('ErrorRecordNotFound')], 404);
        }
        if (GETPOST('action', 'aZ09') === 'cutevent') {
            if (!dolical_can_edit_event($user, $event) || !dolical_can_create($user)) {
                dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
            }
            dolical_interventions_answer(dolical_intervention_cut_event($event, GETPOSTINT('at'), $user));
        }
        // An event that was there before its block is not deleted, it only loses it
        $kept = !empty(dolical_intervention_of_event((int) $event->id)->kept);
        if ($kept ? !dolical_can_edit_event($user, $event) : !dolical_can_delete_event($user, $event)) {
            dolical_interventions_answer(['error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        dolical_interventions_answer(dolical_intervention_unplace($event, $user, GETPOSTINT('end'), GETPOSTINT('rest')));
        break;
}

dolical_interventions_answer(['error' => 'UnknownAction'], 400);
