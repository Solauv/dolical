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
 * \file    view/dolical_myshares.php
 * \ingroup dolical
 * \brief   Each person opens his own agenda to people or groups, at a level : the shares of the administration that
 *          already reach it are listed, read only. He also names his own substitutes, for a period or for good, and sees
 *          whom he replaces
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/usergroup.class.php';

global $db, $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'errors', 'users']);

// Security check : the calendar is for the internal users, and one opens his own agenda only if he has one
if (!$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read') || !empty($user->socid)) {
    accessforbidden();
}

$action = GETPOST('action', 'aZ09');

/*
 * Actions : each one is a form with the token, and writes or removes what is his own only
 */

if ($action !== '' && dolical_valid_post()) {
    $result = -1;
    if ($action === 'addmine') {
        $targetUser  = GETPOSTINT('target_user');
        $targetGroup = GETPOSTINT('target_group');
        $level       = GETPOSTINT('level_new');
        $type        = dolical_share_type_posted('type_new');
        // One target and a level : a level of none is not a way to remove, the trash does
        if ($type !== null && ($targetUser > 0) !== ($targetGroup > 0) && $level > 0 && dolical_share_exists('user', (int) $user->id)) {
            $result = dolical_share_save('user', (int) $user->id, $targetUser > 0 ? 'user' : 'group', $targetUser > 0 ? $targetUser : $targetGroup, $level, null, $user, (int) $user->id, $type);
        }
    } elseif ($action === 'removemine') {
        $result = dolical_share_removed(dolical_share_delete_own(GETPOSTINT('share'), $user));
    } elseif ($action === 'addmysubstitute') {
        // Himself the person replaced and the owner of the line : nothing posted says otherwise
        $targetUser  = GETPOSTINT('substitute_user');
        $targetGroup = GETPOSTINT('substitute_group');
        $start       = dolical_substitute_posted_date('substart');
        $end         = dolical_substitute_posted_date('subend');
        if ($start === null || $end === null || ($start !== '' && $end !== '' && $end < $start)) {
            $result = -4;
        } elseif (($targetUser > 0) !== ($targetGroup > 0)) {
            $result = dolical_substitute_save((int) $user->id, $targetUser > 0 ? 'user' : 'group', $targetUser > 0 ? $targetUser : $targetGroup, $start, $end, $user, (int) $user->id);
        }
    } elseif ($action === 'removemysubstitute') {
        $result = dolical_share_removed(dolical_substitute_delete(GETPOSTINT('substitute'), (int) $user->id));
    }
    // One message by cause : what was chosen, what was not found, what failed to be written
    // The substitutes have their own messages
    $word     = strpos($action, 'substitute') !== false ? 'DoliCalSubstitute' : 'DoliCalShare';
    $messages = [-1 => $word . 'Choose', -2 => $word . 'NotFound', -3 => $word . 'WriteError', -4 => 'DoliCalSubstitutePeriodWrong'];
    setEventMessages($langs->trans($result > 0 ? $word . 'Saved' : $messages[$result]), null, $result > 0 ? 'mesgs' : 'errors');
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/*
 * View
 */

$form     = new Form($db);
// What a share shows in the tables (the three levels, the administration gives planning) and what a person offers
$levels   = [
    DOLICAL_LEVEL_AVAILABILITY => $langs->trans('DoliCalLevelAvailability'),
    DOLICAL_LEVEL_DETAIL       => $langs->trans('DoliCalLevelDetail'),
    DOLICAL_LEVEL_PLAN         => $langs->trans('DoliCalLevelPlan'),
];
$offered  = array_diff_key($levels, [DOLICAL_LEVEL_PLAN => '']);
$mine     = dolical_share_list('mine', 0, (int) $user->id);
$reaching = dolical_share_list_reaching((int) $user->id);
$canShare = dolical_share_exists('user', (int) $user->id);
$people   = array_values(array_diff(dolical_share_person_ids(), [(int) $user->id]));
// The substitutes come with a table that exists only once the module is enabled again after the update
$substitutesReady = dolical_substitute_schema_ready();
$mySubstitutes    = $substitutesReady ? dolical_substitute_list('mine', (int) $user->id) : [];
$replacing        = $substitutesReady ? dolical_substitute_list('replacing', (int) $user->id) : [];

$title = $langs->trans('DoliCalMyShares');

dolical_header($title, 'dolical-page');

require __DIR__ . '/../core/tpl/dolical_myshares.tpl.php';

// End of page
llxFooter();
$db->close();
