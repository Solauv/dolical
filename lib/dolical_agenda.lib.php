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
 * \file    lib/dolical_agenda.lib.php
 * \ingroup dolical
 * \brief   Team agendas : agendas of nobody in particular (team, fairs, rooms...), shared by everyone who sees the
 *          agendas of the others, written by everyone who may change them, as the agendas of the colleagues.
 *
 * An agenda of the calendar goes by a key : the id of a user (> 0), or the opposite of the id of a team agenda (< 0).
 * An event of a team agenda has no owner (fk_user_action empty) : it belongs to its agenda by a line of
 * llx_actioncomm_resources of type 'dolical_agenda'. ActionComm::update() rewrites only the lines of the users and of
 * the contacts, ActionComm::delete() removes it with the event. Its participants see it in their own agenda too.
 */

/**
 * Type of the line of llx_actioncomm_resources that puts an event in a team agenda
 */
const DOLICAL_AGENDA_RESOURCE = 'dolical_agenda';

/**
 * Team agendas of the entity, whoever reads them. The table comes with the module enabled again after its update :
 * until then there is none, and nothing fails
 *
 * @param  bool  $reload Read them again, after a change
 * @return array         [id => ['id', 'label', 'color' (rrggbb or '')]], in the order of their names
 */
function dolical_team_agenda_rows(bool $reload = false): array
{
    global $db;
    static $rows = null;

    if ($rows !== null && !$reload) {
        return $rows;
    }

    $rows  = [];
    $sql   = 'SELECT rowid, label, color FROM ' . MAIN_DB_PREFIX . 'dolical_agenda';
    $sql  .= ' WHERE entity IN (' . getEntity('agenda') . ')';
    $sql  .= ' ORDER BY label, rowid';
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $rows[(int) $obj->rowid] = [
            'id'    => (int) $obj->rowid,
            'label' => (string) $obj->label,
            'color' => dolical_team_agenda_clean_color((string) $obj->color),
        ];
    }

    return $rows;
}

/**
 * Team agendas as the calendar lists them, beside the people : the same keys as the people, negative. Seen by
 * whoever sees them (dolical_access_level()), as the agenda of a colleague
 *
 * @param  User  $user Current user
 * @return array       [key => ['id' => key, 'agendaId', 'name', 'login', 'email', 'color', 'baseColor', 'initials',
 *                     'team' => true]]
 */
function dolical_team_agendas(User $user): array
{
    $agendas = [];
    foreach (dolical_team_agenda_rows() as $row) {
        $key = dolical_agenda_key($row['id']);
        if (dolical_access_level($user, $key) < DOLICAL_LEVEL_AVAILABILITY) {
            continue;
        }
        $agendas[$key] = [
            'id'        => $key,
            'agendaId'  => $row['id'],
            'name'      => $row['label'],
            'login'     => '',
            'email'     => '',
            'color'     => dolical_user_color($key, $row['color']),
            'baseColor' => dolical_base_color($key, $row['color']),
            'initials'  => dolical_initials($row['label']),
            'team'      => true,
        ];
    }

    return $agendas;
}

/**
 * Key of a team agenda among the agendas of the calendar
 *
 * @param  int $agendaId Team agenda
 * @return int           Negative
 */
function dolical_agenda_key(int $agendaId): int
{
    return -abs($agendaId);
}

/**
 * Team agenda a key of the calendar stands for
 *
 * @param  int $key Key of an agenda : a user (> 0) or a team agenda (< 0)
 * @return int      Id of the team agenda, 0 for a person
 */
function dolical_agenda_from_key(int $key): int
{
    return $key < 0 ? -$key : 0;
}

/**
 * Name of a team agenda
 *
 * @param  int    $agendaId Team agenda
 * @return string           Empty when it does not exist
 */
function dolical_team_agenda_name(int $agendaId): string
{
    return dolical_team_agenda_rows()[$agendaId]['label'] ?? '';
}

/**
 * A color as stored : six hexadecimal digits, lower case, without #
 *
 * @param  string $color Color, with or without #
 * @return string        rrggbb, empty when it is not one
 */
function dolical_team_agenda_clean_color(string $color): string
{
    return preg_match('/^#?([0-9a-f]{6})$/i', trim($color), $matches) ? strtolower($matches[1]) : '';
}

/**
 * Whether the user may create, rename and color the team agendas : the right to change the events of the others,
 * the one that writes in them
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_can_manage_team_agendas(User $user): bool
{
    return dolical_access_all($user, 'read') && dolical_access_all($user, 'plan');
}

/**
 * Whether the user may delete a team agenda : its events go with it, it takes the right to delete the events of the
 * others too
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_can_delete_team_agendas(User $user): bool
{
    return dolical_can_manage_team_agendas($user) && dolical_access_all($user, 'delete');
}

/**
 * Team agendas of events, in one query
 *
 * @param  int[] $eventIds Events
 * @return array           [event id => team agenda id], only the events in a team agenda
 */
function dolical_events_agendas(array $eventIds): array
{
    global $db;

    $eventIds = array_values(array_filter(array_map('intval', $eventIds)));
    if (empty($eventIds)) {
        return [];
    }

    $agendas = [];
    $sql     = 'SELECT fk_actioncomm, fk_element FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources';
    $sql    .= " WHERE element_type = '" . DOLICAL_AGENDA_RESOURCE . "' AND fk_element > 0";
    $sql    .= ' AND fk_actioncomm IN (' . $db->sanitize(implode(',', $eventIds)) . ')';
    $resql   = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $agendas[(int) $obj->fk_actioncomm] = (int) $obj->fk_element;
    }

    return $agendas;
}

/**
 * Team agenda of an event
 *
 * @param  int $eventId Event
 * @return int          Team agenda, 0 when the event is in the agenda of a person
 */
function dolical_event_agenda(int $eventId): int
{
    return $eventId > 0 ? (dolical_events_agendas([$eventId])[$eventId] ?? 0) : 0;
}

/**
 * Team agenda of an event just loaded by ActionComm::fetch(), which gives an event without owner its first
 * participant as owner : DoliCal drops it, an event of a team agenda has no owner, its participants are participants
 *
 * @param  ActionComm $event Event, resources loaded
 * @return int               Team agenda, 0 when the event is in the agenda of a person
 */
function dolical_event_load_agenda(ActionComm $event): int
{
    $agendaId = dolical_event_agenda((int) $event->id);
    if ($agendaId > 0) {
        $event->userownerid = 0;
    }

    return $agendaId;
}

/**
 * Owner of an event as DoliCal sees it, however it was loaded : none for an event of a team agenda
 *
 * @param  ActionComm $event Event
 * @return int               User, 0 when none
 */
function dolical_event_owner_id(ActionComm $event): int
{
    return dolical_event_agenda((int) $event->id) > 0 ? 0 : (int) $event->userownerid;
}

/**
 * Organizer of an event for the invitations and the answers : its owner, or the person who created an event of a
 * team agenda
 *
 * @param  ActionComm $event Event
 * @return int               User, 0 when none
 */
function dolical_event_organizer_id(ActionComm $event): int
{
    return dolical_event_agenda((int) $event->id) > 0 ? (int) $event->authorid : (int) $event->userownerid;
}

/**
 * Put an event in a team agenda, or take it out of the one it was in
 *
 * @param  int $eventId  Event
 * @param  int $agendaId Team agenda, 0 to take it out
 * @return int           > 0 when done
 */
function dolical_set_event_agenda(int $eventId, int $agendaId): int
{
    global $db;

    if ($eventId <= 0) {
        return -1;
    }
    $sql = 'DELETE FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources WHERE fk_actioncomm = ' . $eventId . " AND element_type = '" . DOLICAL_AGENDA_RESOURCE . "'";
    if (!$db->query($sql)) {
        return -1;
    }
    if ($agendaId > 0) {
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'actioncomm_resources (fk_actioncomm, element_type, fk_element, mandatory, transparency, answer_status)';
        $sql .= ' VALUES (' . $eventId . ", '" . DOLICAL_AGENDA_RESOURCE . "', " . $agendaId . ', 0, 0, 0)';
        if (!$db->query($sql)) {
            return -1;
        }
    }

    return 1;
}

/**
 * Condition of a query on llx_actioncomm (as a) : the events of some team agendas
 *
 * @param  int[]  $agendaIds Team agendas
 * @return string            SQL, '' without agenda
 */
function dolical_team_agenda_sql(array $agendaIds): string
{
    global $db;

    $agendaIds = array_values(array_filter(array_map('intval', $agendaIds)));
    if (empty($agendaIds)) {
        return '';
    }

    return 'EXISTS (SELECT ag.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as ag WHERE ag.fk_actioncomm = a.id AND ag.element_type = '" . DOLICAL_AGENDA_RESOURCE . "' AND ag.fk_element IN (" . $db->sanitize(implode(',', $agendaIds)) . '))';
}

/**
 * Keep the keys of agendas that exist : active users of the entity, team agendas of the entity. What comes from the
 * browser or from a saved setting is not trusted
 *
 * @param  int[] $keys Keys of agendas
 * @return int[]       The ones that exist, in the given order
 */
function dolical_filter_agenda_keys(array $keys): array
{
    $keys    = array_values(array_unique(array_filter(array_map('intval', $keys))));
    $users   = dolical_filter_active_users(array_filter($keys, function ($key) {
        return $key > 0;
    }));
    $agendas = dolical_team_agenda_rows();

    return array_values(array_filter($keys, function ($key) use ($users, $agendas) {
        return $key > 0 ? in_array($key, $users, true) : isset($agendas[dolical_agenda_from_key($key)]);
    }));
}

/**
 * Number of events of team agendas
 *
 * @param  int[] $agendaIds Team agendas
 * @return array            [agenda id => count]
 */
function dolical_team_agenda_counts(array $agendaIds): array
{
    global $db;

    $agendaIds = array_values(array_filter(array_map('intval', $agendaIds)));
    $counts    = array_fill_keys($agendaIds, 0);
    if (empty($agendaIds)) {
        return $counts;
    }

    $sql   = 'SELECT r.fk_element, COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as r';
    $sql  .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'actioncomm as a ON a.id = r.fk_actioncomm';
    $sql  .= " WHERE r.element_type = '" . DOLICAL_AGENDA_RESOURCE . "' AND r.fk_element IN (" . $db->sanitize(implode(',', $agendaIds)) . ')';
    $sql  .= ' AND a.entity IN (' . getEntity('agenda') . ')';
    $sql  .= ' GROUP BY r.fk_element';
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $counts[(int) $obj->fk_element] = (int) $obj->nb;
    }

    return $counts;
}

/**
 * A sentence about a number of events, worded for none, one or more : the key, then the same key ending in None and One
 *
 * @param  string $key        Translation key of the plural ; %s is the count
 * @param  int    $count      Number of events
 * @param  bool   $noEntities Without HTML entities, for an attribute or a message escaped later
 * @return string             Translated
 */
function dolical_events_trans(string $key, int $count, bool $noEntities = false): string
{
    global $langs;

    $key .= $count === 0 ? 'None' : ($count === 1 ? 'One' : '');

    return $noEntities ? $langs->transnoentities($key, $count) : $langs->trans($key, $count);
}

/**
 * Create a team agenda, or rename it and change its color
 *
 * @param  int    $agendaId Team agenda, 0 to create one
 * @param  string $label    Name
 * @param  string $color    Color, rrggbb with or without # ; a color of the palette when empty
 * @param  User   $user     Current user
 * @return int              Id of the team agenda, < 0 on error
 */
function dolical_team_agenda_save(int $agendaId, string $label, string $color, User $user): int
{
    global $conf, $db;

    $label = dol_trunc(trim(preg_replace('/\s+/', ' ', $label)), 128, 'right', 'UTF-8', 1);
    if ($label === '' || ($agendaId > 0 && !isset(dolical_team_agenda_rows()[$agendaId]))) {
        return -1;
    }
    $color = dolical_team_agenda_clean_color($color);
    if ($color === '' && $agendaId <= 0) {
        // The next color of the palette : two agendas made one after the other do not look alike
        $palette = dolical_palette();
        $color   = ltrim($palette[count(dolical_team_agenda_rows()) % count($palette)], '#');
    }

    if ($agendaId > 0) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . "dolical_agenda SET label = '" . $db->escape($label) . "'";
        $sql .= $color !== '' ? ", color = '" . $db->escape($color) . "'" : '';
        $sql .= ', fk_user_modif = ' . ((int) $user->id);
        $sql .= ' WHERE rowid = ' . $agendaId . ' AND entity IN (' . getEntity('agenda') . ')';
        $result = $db->query($sql) ? $agendaId : -1;
    } else {
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_agenda (entity, label, color, date_creation, fk_user_creat)';
        $sql .= ' VALUES (' . ((int) $conf->entity) . ", '" . $db->escape($label) . "', '" . $db->escape($color) . "', '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ')';
        $result = $db->query($sql) ? (int) $db->last_insert_id(MAIN_DB_PREFIX . 'dolical_agenda') : -1;
    }
    if ($result < 0) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
    }
    dolical_team_agenda_rows(true);

    return $result;
}

/**
 * Delete a team agenda and its events, as an agenda of Nextcloud or Google goes with its events. The agenda stays
 * while one of its events could not be deleted : none is left without agenda
 *
 * @param  int   $agendaId Team agenda
 * @param  User  $user     Current user
 * @return array           ['success' => bool, 'deleted' => events deleted, 'failed' => events left]
 */
function dolical_team_agenda_delete(int $agendaId, User $user): array
{
    global $db;

    require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
    require_once __DIR__ . '/dolical_event.lib.php';

    $result = ['success' => false, 'deleted' => 0, 'failed' => 0];
    if (!isset(dolical_team_agenda_rows()[$agendaId])) {
        return $result;
    }

    $ids   = [];
    $sql   = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a WHERE a.entity IN (' . getEntity('agenda') . ') AND ' . dolical_team_agenda_sql([$agendaId]);
    $resql = $db->query($sql);
    if (!$resql) {
        return $result;
    }
    while ($obj = $db->fetch_object($resql)) {
        $ids[] = (int) $obj->id;
    }

    foreach ($ids as $id) {
        $event = new ActionComm($db);
        if ($event->fetch($id) <= 0) {
            continue;
        }
        if ($event->delete($user) > 0) {
            // Its attachments go with it, as when the calendar deletes it
            dolical_delete_event_dir($event);
            $result['deleted']++;
        } else {
            dol_syslog(__FUNCTION__ . ' ' . $id . ' ' . $event->error, LOG_ERR);
            $result['failed']++;
        }
    }

    if ($result['failed'] === 0) {
        $result['success'] = (bool) $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_agenda WHERE rowid = ' . $agendaId . ' AND entity IN (' . getEntity('agenda') . ')');
        if ($result['success']) {
            // The agenda is no longer shared to anyone
            dolical_share_delete_agenda($agendaId);
        }
    }
    dolical_team_agenda_rows(true);

    return $result;
}
