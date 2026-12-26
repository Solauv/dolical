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
 * \file    lib/dolical_access.lib.php
 * \ingroup dolical
 * \brief   What a user may do with an agenda : the one of a person (his id) or a team agenda (its negative key).
 *          DoliCal asks here for each agenda and each event ; only the doors of the module (menus, pages) read the
 *          rights of the module Agenda themselves.
 *
 *          For now the rights of the module Agenda answer, as before : his own agenda with the rights on his own
 *          events, the others with the rights on the events of the others. The agendas shared to someone will widen
 *          these answers, never narrow them (#197).
 */

/**
 * Level on an agenda : nothing
 */
const DOLICAL_LEVEL_NONE = 0;

/**
 * Level on an agenda : its busy slots, without what they are
 */
const DOLICAL_LEVEL_AVAILABILITY = 1;

/**
 * Level on an agenda : its events in full
 */
const DOLICAL_LEVEL_DETAIL = 2;

/**
 * Rights of the module Agenda on the events of the others, by action
 */
const DOLICAL_ACCESS_RIGHTS = ['read' => 'read', 'plan' => 'create', 'delete' => 'delete'];

/**
 * What the user sees of an agenda
 *
 * @param  User $user      Current user
 * @param  int  $agendaKey A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @return int             One of the DOLICAL_LEVEL_* constants
 */
function dolical_access_level(User $user, int $agendaKey): int
{
    if ($agendaKey === (int) $user->id && $user->hasRight('agenda', 'myactions', 'read')) {
        return DOLICAL_LEVEL_DETAIL;
    }

    return dolical_access_all($user, 'read') ? DOLICAL_LEVEL_DETAIL : DOLICAL_LEVEL_NONE;
}

/**
 * Whether the user may plan in an agenda : create, change and move its events
 *
 * @param  User $user      Current user
 * @param  int  $agendaKey A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @return bool
 */
function dolical_access_can_plan(User $user, int $agendaKey): bool
{
    if ($agendaKey === (int) $user->id && $user->hasRight('agenda', 'myactions', 'create')) {
        return true;
    }

    return dolical_access_all($user, 'plan');
}

/**
 * Whether the user may delete the events of an agenda
 *
 * @param  User $user      Current user
 * @param  int  $agendaKey A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @return bool
 */
function dolical_access_can_delete(User $user, int $agendaKey): bool
{
    if ($agendaKey === (int) $user->id && $user->hasRight('agenda', 'myactions', 'delete')) {
        return true;
    }

    return dolical_access_all($user, 'delete');
}

/**
 * Whether the user may read, plan or delete in every agenda of the others : the rights of the module Agenda on the
 * events of the others, which no shared agenda gives. Also for what only such a user does : the team agendas, the
 * imports of everyone
 *
 * @param  User   $user   Current user
 * @param  string $action 'read', 'plan' or 'delete'
 * @return bool
 */
function dolical_access_all(User $user, string $action): bool
{
    if (!array_key_exists($action, DOLICAL_ACCESS_RIGHTS)) {
        dol_syslog(__FUNCTION__ . ' unknown action ' . $action, LOG_WARNING);
        return false;
    }

    return (bool) $user->hasRight('agenda', 'allactions', DOLICAL_ACCESS_RIGHTS[$action]);
}

/**
 * Whether the user may read, plan or delete in at least one agenda of the others : the pages and the lists that do
 * not ask for one agenda in particular, each agenda then asked for itself
 *
 * @param  User   $user   Current user
 * @param  string $action 'read', 'plan' or 'delete'
 * @return bool
 */
function dolical_access_others(User $user, string $action): bool
{
    return dolical_access_all($user, $action);
}

/**
 * What the user sees of an event : the most he sees of the agendas it is in, the one it is organized in and the ones
 * of its participants ; his own when he owns it, wrote it or takes part in it. A private event of someone else is
 * apart (dolical_is_hidden_from())
 *
 * @param  User       $user  Current user
 * @param  ActionComm $event Event, resources loaded
 * @return int               One of the DOLICAL_LEVEL_* constants
 */
function dolical_access_event_level(User $user, ActionComm $event): int
{
    $keys = array_map('intval', array_keys((array) $event->userassigned));
    if ($event->authorid == $user->id || $event->userownerid == $user->id) {
        $keys[] = (int) $user->id;
    }
    $keys[] = (int) $event->userownerid;

    $level = DOLICAL_LEVEL_NONE;
    foreach (array_unique($keys) as $key) {
        $level = max($level, dolical_access_level($user, $key));
        if ($level >= DOLICAL_LEVEL_DETAIL) {
            return $level;
        }
    }

    // The agenda it is organized in, last : it costs a query
    return max($level, dolical_access_level($user, dolical_access_event_agenda($event)));
}

/**
 * Whether the user may change an event : in his agenda when he creates it, wrote it or owns it, else in the agenda it
 * is organized in
 *
 * @param  User       $user  Current user
 * @param  ActionComm $event Event, new when it has no id
 * @return bool
 */
function dolical_access_can_plan_event(User $user, ActionComm $event): bool
{
    if (empty($event->id) || $event->authorid == $user->id || $event->userownerid == $user->id) {
        return dolical_access_can_plan($user, (int) $user->id);
    }

    // Allowed in every agenda : no need to know which one, a query spared
    return dolical_access_all($user, 'plan') || dolical_access_can_plan($user, dolical_access_event_agenda($event));
}

/**
 * Whether the user may delete an event : in his agenda when he wrote it or owns it, else in the agenda it is
 * organized in
 *
 * @param  User       $user  Current user
 * @param  ActionComm $event Event
 * @return bool
 */
function dolical_access_can_delete_event(User $user, ActionComm $event): bool
{
    if ($event->authorid == $user->id || $event->userownerid == $user->id) {
        return dolical_access_can_delete($user, (int) $user->id);
    }

    // Allowed in every agenda : no need to know which one, a query spared
    return dolical_access_all($user, 'delete') || dolical_access_can_delete($user, dolical_access_event_agenda($event));
}

/**
 * The agenda an event is organized in : its team agenda (negative key), else its owner
 *
 * @param  ActionComm $event Event
 * @return int               Key of the agenda, 0 for an event of nobody
 */
function dolical_access_event_agenda(ActionComm $event): int
{
    $agendaId = dolical_event_agenda((int) $event->id);

    return $agendaId > 0 ? dolical_agenda_key($agendaId) : (int) $event->userownerid;
}
