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
 * \file    lib/dolical_private.lib.php
 * \ingroup dolical
 * \brief   Private events : the others than its owner, its author and its participants see a busy slot only, without
 *          its title, place, people nor elements, and cannot open it. The mark is the native field visibility of the
 *          event (llx_actioncomm), in the words of iCalendar : 'private' (or 'confidential', from a file imported).
 *          An administrator is no exception.
 */

/**
 * Values of the native field that make an event private
 */
const DOLICAL_PRIVATE_VALUES = ['private', 'confidential'];

/**
 * The values of the native field that make an event private, for a query
 *
 * @return string
 */
function dolical_private_values_sql(): string
{
    return "'" . implode("', '", DOLICAL_PRIVATE_VALUES) . "'";
}

/**
 * Condition of a query on the events (table actioncomm) : the ones the user may see in full, that is the events not
 * private, and the private ones he owns, wrote or takes part in
 *
 * @param  User   $user  Current user
 * @param  string $alias Alias of the table actioncomm in the query
 * @return string        Condition between brackets
 */
function dolical_private_visible_sql(User $user, string $alias = 'a'): string
{
    $alias  = preg_replace('/[^A-Za-z0-9_]/', '', $alias);
    $userId = (int) $user->id;

    $sql  = '(' . $alias . '.visibility IS NULL OR ' . $alias . '.visibility NOT IN (' . dolical_private_values_sql() . ')';
    $sql .= ' OR ' . $alias . '.fk_user_action = ' . $userId . ' OR ' . $alias . '.fk_user_author = ' . $userId;
    $sql .= ' OR EXISTS (SELECT pr.fk_actioncomm FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as pr WHERE pr.fk_actioncomm = ' . $alias . ".id AND pr.element_type = 'user' AND pr.fk_element = " . $userId . '))';

    return $sql;
}

/**
 * The private events among some events
 *
 * @param  int[] $ids Events
 * @return int[]      The private ones
 */
function dolical_events_private(array $ids): array
{
    global $db;

    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (empty($ids)) {
        return [];
    }

    $sql   = 'SELECT id FROM ' . MAIN_DB_PREFIX . 'actioncomm';
    $sql  .= ' WHERE id IN (' . $db->sanitize(implode(',', $ids)) . ') AND visibility IN (' . dolical_private_values_sql() . ')';
    $resql = $db->query($sql);
    $found = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $found[] = (int) $obj->id;
    }

    return $found;
}

/**
 * The private events among some events that the user may not see : he neither owns, wrote nor takes part in them
 *
 * @param  User  $user Current user
 * @param  int[] $ids  Events
 * @return int[]       The ones hidden from him
 */
function dolical_hidden_events(User $user, array $ids): array
{
    global $db;

    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (empty($ids)) {
        return [];
    }

    // Written whole rather than as the opposite of dolical_private_visible_sql() : an event without owner would give
    // NULL, and the opposite of NULL leaves the event out
    $userId = (int) $user->id;
    $sql    = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql   .= ' WHERE a.id IN (' . $db->sanitize(implode(',', $ids)) . ') AND a.visibility IN (' . dolical_private_values_sql() . ')';
    $sql   .= ' AND COALESCE(a.fk_user_action, 0) <> ' . $userId . ' AND COALESCE(a.fk_user_author, 0) <> ' . $userId;
    $sql   .= ' AND NOT EXISTS (SELECT pr.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as pr WHERE pr.fk_actioncomm = a.id AND pr.element_type = 'user' AND pr.fk_element = " . $userId . ')';
    $resql  = $db->query($sql);
    $found  = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $found[] = (int) $obj->id;
    }

    return $found;
}

/**
 * Mark of an event, read once by request : the field is not loaded by ActionComm::fetch()
 *
 * @param  int       $id    Event
 * @param  bool|null $value To remember after a change, null to read it
 * @return bool             Whether it is private
 */
function dolical_event_private(int $id, ?bool $value = null): bool
{
    static $cache = [];

    if ($id <= 0) {
        return false;
    }
    if ($value !== null) {
        $cache[$id] = $value;
    }
    if (!isset($cache[$id])) {
        $cache[$id] = in_array($id, dolical_events_private([$id]), true);
    }

    return $cache[$id];
}

/**
 * Make an event private, or no longer : its native field, written alone
 *
 * @param  int  $id      Event, saved
 * @param  bool $private Whether it is private
 * @return bool          Whether it was written
 */
function dolical_set_private(int $id, bool $private): bool
{
    global $db;

    if ($id <= 0) {
        return false;
    }
    if (dolical_event_private($id) === $private) {
        return true;
    }

    // Back to the default value of the field : the agenda of Dolibarr gives no other one
    $sql  = 'UPDATE ' . MAIN_DB_PREFIX . "actioncomm SET visibility = '" . ($private ? 'private' : 'default') . "'";
    $sql .= ' WHERE id = ' . $id;
    if (!$db->query($sql)) {
        return false;
    }
    dolical_event_private($id, $private);

    return true;
}

/**
 * Whether an event is hidden from the user : private, and he neither owns, wrote nor takes part in it
 *
 * @param  User       $user  Current user
 * @param  ActionComm $event Event, resources loaded
 * @return bool
 */
function dolical_is_hidden_from(User $user, ActionComm $event): bool
{
    if (empty($event->id) || !dolical_event_private((int) $event->id)) {
        return false;
    }

    return !($event->userownerid == $user->id || $event->authorid == $user->id || isset($event->userassigned[$user->id]));
}

/**
 * A private event as the calendar gives it to the others : its slot and its availability only. Built from a short
 * list of what it may keep, so that a value added to the events later, by DoliCal or by another module, stays out
 *
 * @param  array $event   Event from dolical_fetch_events()
 * @param  int[] $keys    Agendas displayed : people, and team agendas by their key (negative)
 * @param  bool  $private Whether it is a private event, else an event of an agenda seen as availabilities : the slot is
 *                        the same, without the mention of private
 * @return array
 */
function dolical_masked_event(array $event, array $keys, bool $private = true): array
{
    global $langs;

    // The list of the calendar (ajax/events.php) loads no language of the module
    $langs->load('dolical@dolical');
    // The people of the event among the agendas displayed only : the event is drawn in their column, the others stay
    // unknown
    $userIds = array_values(array_intersect(array_map('intval', $event['userIds'] ?? []), $keys));
    $answers = array_intersect_key((array) ($event['answers'] ?? []), array_flip($userIds));

    return [
        'id'               => (int) $event['id'],
        'label'            => $langs->transnoentities('DoliCalBusyOther'),
        'start'            => (int) $event['start'],
        'end'              => (int) $event['end'],
        'allDay'           => !empty($event['allDay']),
        // No status : neither late nor done
        'percent'          => -1,
        'location'         => '',
        'busy'             => !empty($event['busy']),
        'ownerId'          => in_array((int) $event['ownerId'], $keys, true) ? (int) $event['ownerId'] : 0,
        'userIds'          => $userIds,
        'typeCode'         => '',
        'typeLabel'        => '',
        'typeColor'        => '',
        'typeIcon'         => $private ? 'fas fa-lock' : 'far fa-clock',
        'auto'             => false,
        'socName'          => '',
        'project'          => '',
        'recurring'        => false,
        'report'           => false,
        'toConfirm'        => false,
        'intervention'     => false,
        'interventionKept' => false,
        'editable'         => false,
        'contacts'         => 0,
        'tally'            => ['yes' => 0, 'maybe' => 0, 'no' => 0, 'pending' => 0],
        'answers'          => (object) $answers,
        'private'          => $private,
        'masked'           => true,
    ];
}
