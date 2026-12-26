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
 * \file    view/dolical_agendas.php
 * \ingroup dolical
 * \brief   Team agendas : created, renamed, colored and deleted by whoever may change the events of the others
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

global $conf, $db, $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'errors']);

// Security check : the calendar is for the internal users ; the team agendas are seen as the agendas of the colleagues
$permissionToRead = $user->hasRight('dolical', 'read') && $user->hasRight('agenda', 'myactions', 'read') && dolical_access_all($user, 'read');
if (!$permissionToRead || $user->socid > 0) {
    accessforbidden();
}
$canManage = dolical_can_manage_team_agendas($user);
$canDelete = dolical_can_delete_team_agendas($user);

$action   = GETPOST('action', 'aZ09');
$agendaId = GETPOSTINT('agenda');

/*
 * Actions
 */

if (in_array($action, ['create', 'update'], true) && $canManage && dolical_valid_post()) {
    $label = GETPOST('label', 'alphanohtml');
    if (trim($label) === '') {
        setEventMessages($langs->trans('ErrorFieldRequired', $langs->transnoentities('DoliCalTeamAgendaName')), null, 'errors');
    } elseif ($action === 'update' && !isset(dolical_team_agenda_rows()[$agendaId])) {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    } else {
        $saved = dolical_team_agenda_save($action === 'update' ? $agendaId : 0, $label, GETPOST('color', 'alphanohtml'), $user);
        if ($saved > 0) {
            setEventMessages($langs->trans($action === 'create' ? 'DoliCalTeamAgendaCreated' : 'DoliCalTeamAgendaSaved', dolical_team_agenda_name($saved)), null);
        } else {
            setEventMessages($langs->trans('Error'), null, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Its events go with it : asked in a modal first (js/modules/agendas.js)
if ($action === 'delete' && $canDelete && dolical_valid_post()) {
    $name = dolical_team_agenda_name($agendaId);
    if ($name === '') {
        setEventMessages($langs->trans('ErrorRecordNotFound'), null, 'errors');
    } else {
        // An agenda of years takes a while : longer than a page, never without end
        require_once __DIR__ . '/../lib/dolical_import.lib.php';
        dolical_import_time_limit();
        $deleted = dolical_team_agenda_delete($agendaId, $user);
        if ($deleted['success']) {
            $message = $deleted['deleted'] > 0 ? $langs->trans('DoliCalTeamAgendaDeletedWith', $name, dolical_events_trans('DoliCalTeamAgendaEvents', (int) $deleted['deleted'], true)) : $langs->trans('DoliCalTeamAgendaDeleted', $name);
            setEventMessages($message, null);
        } else {
            setEventMessages($langs->trans('DoliCalTeamAgendaDeleteFailed', $name, $deleted['failed']), null, 'errors');
        }
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

/*
 * View
 */

$agendas = dolical_team_agendas($user);
$counts  = dolical_team_agenda_counts(array_column($agendas, 'agendaId'));
$palette = dolical_palette();

$title = $langs->trans('DoliCalTeamAgendas');

dolical_header($title, 'dolical-page');

require __DIR__ . '/../core/tpl/dolical_agendas.tpl.php';

// End of page
llxFooter();
$db->close();
