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
 * \file    ajax/mailline.php
 * \ingroup dolical
 * \brief   The line of DoliCal above a mail in a mail application (js/dolical_inbox.js), JSON : its dates or the meeting
 *          planned from it (GET), the meeting planned on one of its dates (POST, action=plan). The mail is given by a
 *          token of one use (inboxctx), read with the rights of the user : nothing of it is in the address.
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

require_once __DIR__ . '/../lib/dolical_mailline.lib.php';

global $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'errors']);

$action = GETPOST('action', 'aZ09');

/**
 * Answer the JavaScript and stop
 *
 * @param  array $payload Answer
 * @param  int   $code    HTTP code
 * @return void
 */
function dolical_mailline_exit(array $payload, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

// The calendar is for the internal users, as its pages
if (!$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read') || $user->socid > 0) {
    dolical_mailline_exit(['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')], 403);
}
if ($action !== '' && !dolical_valid_post()) {
    dolical_mailline_exit(['success' => false, 'error' => $langs->transnoentities('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry')], 403);
}
if ($action !== '' && !dolical_can_create($user)) {
    dolical_mailline_exit(['success' => false, 'error' => $langs->transnoentities('NotEnoughPermissions')], 403);
}

$mail = null;
if (isModEnabled('inbox') && dol_include_once('/inbox/class/inboxmailcontext.class.php') && class_exists('InboxMailContext')) {
    $mail = InboxMailContext::take(GETPOST('inboxctx', 'alpha'), $user);
}
if (!is_array($mail)) {
    dolical_mailline_exit(['success' => false, 'error' => $langs->transnoentities('ErrorRecordNotFound')], 404);
}

/*
 * Actions
 */

if ($action === 'plan') {
    $planned = dolical_plan_from_mail($mail, GETPOSTINT('start'), [
        'socid'       => GETPOSTINT('socid'),
        'project_id'  => GETPOSTINT('projectid'),
        'contact_ids' => array_filter(array_map('intval', explode(',', GETPOST('contactids', 'intcomma')))),
        'elements'    => array_filter(explode(',', GETPOST('elements', 'alphanohtml'))),
    ], $user);
    if ($planned['id'] <= 0) {
        dolical_mailline_exit(['success' => false, 'error' => dol_html_entity_decode($planned['error'], ENT_QUOTES | ENT_HTML5)]);
    }
}

/*
 * View
 */

$texts = [];
foreach (['title' => 'DoliCalMailLine', 'other' => 'DoliCalMailOther', 'planned' => 'DoliCalMailPlanned', 'confirm' => 'DoliCalMailConfirm', 'edit' => 'Modify', 'cancel' => 'Cancel', 'cancelled' => 'DoliCalMailCancelled', 'error' => 'Error'] as $name => $key) {
    $texts[$name] = $langs->transnoentities($key);
}

dolical_mailline_exit(array_merge(['success' => true, 'texts' => $texts], dolical_mail_line($mail, $user)));
