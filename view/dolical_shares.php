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
 * \file    view/dolical_shares.php
 * \ingroup dolical
 * \brief   Sharing of the agendas, set by the administration : the teams by role (members, leads, planners), then the
 *          other shares from a person, a group or a team agenda to a person or a group, then the agendas each person opened
 *          (removed here, never changed), then the substitutes : who replaces whom, for which period (any line removed)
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

// Security check : the calendar is for the internal users, and the shares are set by whoever has the right to
if (!$user->hasRight('agenda', 'myactions', 'read') || !dolical_share_can_set($user)) {
    accessforbidden();
}

$action  = GETPOST('action', 'aZ09');
$groupId = GETPOSTINT('group');

/**
 * The person or the group chosen among the selectors of one side of a share
 *
 * @param  string[] $fields Name of the selector => type of what it chooses ('user', 'group' or 'agenda')
 * @return array|null       [type, id] ; null when none is chosen, or more than one
 */
$chosen = function (array $fields): ?array {
    $found = [];
    foreach ($fields as $name => $type) {
        if (GETPOSTINT($name) > 0) {
            $found[] = [$type, GETPOSTINT($name)];
        }
    }

    return count($found) === 1 ? $found[0] : null;
};

/*
 * Actions : each one is a form with the token
 */

if ($action !== '' && dolical_valid_post()) {
    // One selector of level by form, named after it
    $levelOf = ['setmember' => 'member', 'setlead' => 'lead', 'setplanner' => 'planner', 'addshare' => 'new'][$action] ?? '';
    $level   = $levelOf !== '' ? GETPOSTINT('level_' . $levelOf) : 0;
    $result = -1;
    // One selector of type of event by form, named after it : every type, or one
    $type   = $levelOf !== '' ? dolical_share_type_posted('type_' . $levelOf) : DOLICAL_ALL_TYPES;
    if ($type === null) {
        $action = 'wrongtype';
    }
    if (in_array($action, ['setmember', 'setlead', 'setplanner', 'removeteam'], true)) {
        if (!dolical_share_exists('group', $groupId)) {
            $result = -2;
        } elseif ($action === 'setmember') {
            $result = dolical_share_save('group', $groupId, 'group', $groupId, $level, 'member', $user, null, $type);
        } elseif ($action === 'setlead') {
            $target = $chosen(['lead_user' => 'user']);
            $result = $target !== null && $level > 0 ? dolical_share_save('group', $groupId, 'user', $target[1], $level, 'lead', $user, null, $type) : -1;
        } elseif ($action === 'setplanner') {
            $target = $chosen(['planner_user' => 'user', 'planner_group' => 'group']);
            $result = $target !== null && $level > 0 ? dolical_share_save('group', $groupId, $target[0], $target[1], $level, 'planner', $user, null, $type) : -1;
        } else {
            $result = dolical_share_removed(dolical_share_delete(GETPOSTINT('share'), 'team', $groupId));
        }
    } elseif ($action === 'addshare') {
        $source = $chosen(['source_user' => 'user', 'source_group' => 'group', 'source_agenda' => 'agenda']);
        $target = $chosen(['target_user' => 'user', 'target_group' => 'group']);
        $result = $source !== null && $target !== null && $level > 0 ? dolical_share_save($source[0], $source[1], $target[0], $target[1], $level, null, $user, null, $type) : -1;
    } elseif ($action === 'addsubstitute') {
        // The person replaced, the substitute (a person or a group) and a period of two days in order, each one optional
        $target = $chosen(['substitute_user' => 'user', 'substitute_group' => 'group']);
        $start  = dolical_substitute_posted_date('substart');
        $end    = dolical_substitute_posted_date('subend');
        if ($start === null || $end === null || ($start !== '' && $end !== '' && $end < $start)) {
            $result = -4;
        } elseif (GETPOSTINT('substitute_person') > 0 && $target !== null) {
            $result = dolical_substitute_save(GETPOSTINT('substitute_person'), $target[0], $target[1], $start, $end, $user);
        }
    } elseif ($action === 'removesubstitute') {
        $result = dolical_share_removed(dolical_substitute_delete(GETPOSTINT('substitute')));
    } elseif (in_array($action, ['removeshare', 'removeorphan', 'removeown'], true)) {
        $scope  = ['removeshare' => 'simple', 'removeorphan' => 'orphan', 'removeown' => 'own'][$action];
        $result = dolical_share_removed(dolical_share_delete(GETPOSTINT('share'), $scope));
    }
    // One message by cause : what was chosen, what was not found, what failed to be written
    // The substitutes have their own messages
    $word     = strpos($action, 'substitute') !== false ? 'DoliCalSubstitute' : 'DoliCalShare';
    $messages = [-1 => $word . 'Choose', -2 => $word . 'NotFound', -3 => $word . 'WriteError', -4 => 'DoliCalSubstitutePeriodWrong'];
    setEventMessages($langs->trans($result > 0 ? $word . 'Saved' : $messages[$result]), null, $result > 0 ? 'mesgs' : 'errors');
    header('Location: ' . $_SERVER['PHP_SELF'] . ($groupId > 0 ? '?group=' . $groupId : ''));
    exit;
}

/*
 * View
 */

$form        = new Form($db);
$levels      = [
    DOLICAL_LEVEL_NONE         => $langs->trans('DoliCalLevelNone'),
    DOLICAL_LEVEL_AVAILABILITY => $langs->trans('DoliCalLevelAvailability'),
    DOLICAL_LEVEL_DETAIL       => $langs->trans('DoliCalLevelDetail'),
    DOLICAL_LEVEL_PLAN         => $langs->trans('DoliCalLevelPlan'),
];
$teamAgendas = array_column(dolical_team_agenda_rows(), 'label', 'id');
$team        = ['member' => [], 'lead' => [], 'planner' => []];
if ($groupId > 0 && dolical_share_exists('group', $groupId)) {
    foreach (dolical_share_list('team', $groupId) as $share) {
        $team[$share['role']][] = $share;
    }
} else {
    $groupId = 0;
}
$shares = dolical_share_list('simple');
$own    = dolical_share_list('own');
// The substitutes come with a table that exists only once the module is enabled again after the update
$substitutesReady = dolical_substitute_schema_ready();
$substitutes      = $substitutesReady ? dolical_substitute_list('all') : [];
$people = dolical_share_person_ids();

$title = $langs->trans('DoliCalShares');

dolical_header($title, 'dolical-page');

require __DIR__ . '/../core/tpl/dolical_shares.tpl.php';

// End of page
llxFooter();
$db->close();
