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
 * \file    lib/dolical_core_screens.lib.php
 * \ingroup dolical
 * \brief   The screens of the agenda of Dolibarr (card, list, tab « Events », monthly, weekly and daily calendars) show
 *          to a user who may not read the events of the others the events he sees in full in DoliCal, through the
 *          agendas shared to him (#197). Reading only : availabilities show nothing there, a private event of someone
 *          else stays hidden, and the buttons and actions of the core keep the rights of the user.
 *
 *          The conditions written here only add a way in : they are always put in brackets, ANDed with the conditions
 *          of the core (entity, third party, type, dates) and with the rule of the private events.
 */

/**
 * Whether the shares may widen what the screens of the agenda of Dolibarr show to the user : an internal user who reads
 * his own events and not the ones of the others
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_core_widens(User $user): bool
{
    return empty($user->socid) && (int) $user->status === 1 && !dolical_access_ignore_shares()
        && !dolical_access_all($user, 'read') && $user->hasRight('agenda', 'myactions', 'read');
}

/**
 * The types of event a set of levels gives in full
 *
 * @param  array<string, int> $byType [code of a type, DOLICAL_ALL_TYPES for every type => level]
 * @return string[]|null              The codes of the types, null for every type, empty for none
 */
function dolical_core_detail_types(array $byType): ?array
{
    if (($byType[DOLICAL_ALL_TYPES] ?? DOLICAL_LEVEL_NONE) >= DOLICAL_LEVEL_DETAIL) {
        return null;
    }
    $codes = [];
    foreach ($byType as $code => $level) {
        if ((string) $code !== DOLICAL_ALL_TYPES && $level >= DOLICAL_LEVEL_DETAIL) {
            $codes[] = (string) $code;
        }
    }

    return $codes;
}

/**
 * Condition on the events (alias a of the table actioncomm) that are in an agenda the user sees in full, for their type.
 * The agendas are the ones he received (shares, substitutes), never his own : the core gives him those. Written like
 * the level of an event (dolical_access_event_level()) : an event is in the agenda of its owner, of its participants
 * and of its team agenda, and the level of its type is the one that counts
 *
 * @param  User $user Current user
 * @return string     Condition between brackets, empty when no agenda is seen in full
 */
function dolical_core_detail_sql(User $user): string
{
    global $db;

    $received = dolical_access_received($user);
    // Agendas that share the same types of event are written once
    $groups = [];
    $every  = [];
    foreach (array_keys($received) as $key) {
        $key = (int) $key;
        if ($key === 0 || $key === (int) $user->id) {
            continue;
        }
        $codes = dolical_core_detail_types($key === DOLICAL_ALL_AGENDAS ? $received[$key] : dolical_access_by_type($user, $key));
        if ($codes === []) {
            continue;
        }
        if ($key === DOLICAL_ALL_AGENDAS) {
            $every = [$codes];
            continue;
        }
        $signature = $codes === null ? '*' : implode(',', $codes);
        $groups[$signature]['codes']  = $codes;
        $groups[$signature]['people'] = $groups[$signature]['people'] ?? [];
        $groups[$signature]['teams']  = $groups[$signature]['teams'] ?? [];
        if ($key > 0) {
            $groups[$signature]['people'][] = $key;
        } else {
            $groups[$signature]['teams'][] = abs($key);
        }
    }

    $resources = ' FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as ar WHERE ar.fk_actioncomm = a.id AND ar.element_type';
    $ors       = [];
    foreach ($groups as $group) {
        $places = [];
        if (!empty($group['people'])) {
            $list     = $db->sanitize(implode(',', array_map('intval', $group['people'])));
            $places[] = '(a.fk_user_action IN (' . $list . ') OR EXISTS (SELECT ar.fk_actioncomm' . $resources . " = 'user' AND ar.fk_element IN (" . $list . ')))';
        }
        if (!empty($group['teams'])) {
            $places[] = dolical_team_agenda_sql($group['teams']);
        }
        // The places are one term, in brackets, so that the types restrict all of them (AND binds tighter than OR)
        $ors[] = '((' . implode(' OR ', $places) . ')' . dolical_core_types_sql($group['codes']) . ')';
    }
    // Every agenda of the others : the events that are in any agenda
    foreach ($every as $codes) {
        $ors[] = '((a.fk_user_action > 0 OR EXISTS (SELECT ar.fk_actioncomm' . $resources . " IN ('user', '" . DOLICAL_AGENDA_RESOURCE . "')))" . dolical_core_types_sql($codes) . ')';
    }

    return empty($ors) ? '' : '(' . implode(' OR ', $ors) . ')';
}

/**
 * Condition on the third party of the events (alias a) for a user who does not see every third party : the core keeps,
 * for him, the events of the third parties he is a sales representative of (and those of no third party). The lists and
 * the calendars of the core write it themselves ; the tabs « Events » do not
 *
 * @param  User $user Current user
 * @return string     Starts with ' AND ', empty when the user sees every third party
 */
function dolical_core_thirdparty_sql(User $user): string
{
    if (!isModEnabled('societe') || $user->hasRight('societe', 'client', 'voir')) {
        return '';
    }

    return ' AND (a.fk_soc IS NULL OR EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux as sc WHERE sc.fk_soc = a.fk_soc AND sc.fk_user = ' . ((int) $user->id) . '))';
}

/**
 * Condition on the type of the events (alias a)
 *
 * @param  string[]|null $codes Codes of the types, null for every type
 * @return string               Starts with ' AND ', empty for every type
 */
function dolical_core_types_sql(?array $codes): string
{
    global $db;

    if ($codes === null) {
        return '';
    }
    $quoted = array_map(function ($code) use ($db) {
        return "'" . $db->escape($code) . "'";
    }, $codes);

    return ' AND a.fk_action IN (SELECT t.id FROM ' . MAIN_DB_PREFIX . 'c_actioncomm as t WHERE t.code IN (' . implode(', ', $quoted) . '))';
}

/**
 * Condition on the events (alias a) of a user who reads his own events : the ones he takes part in, and the ones he sees
 * in full through the agendas shared to him, never a private event of someone else
 *
 * @param  User $user       Current user
 * @param  bool $ownerCount True when the owner of an event counts as a participant (the list and the tabs), false when
 *                          only the people assigned do (the calendars)
 * @return string           Condition between brackets, empty when nothing is added to what the core shows
 */
function dolical_core_visible_sql(User $user, bool $ownerCount): string
{
    $shared = dolical_core_detail_sql($user);
    if ($shared === '') {
        return '';
    }
    $userId = (int) $user->id;
    $mine   = 'EXISTS (SELECT ar.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as ar WHERE ar.fk_actioncomm = a.id AND ar.element_type = 'user' AND ar.fk_element = " . $userId . ')';
    if ($ownerCount) {
        // As the list of the core writes it : owned, or assigned with another owner
        $mine = '(a.fk_user_action = ' . $userId . ' OR (a.fk_user_action <> ' . $userId . ' AND ' . $mine . '))';
    }

    return '((' . $mine . ' OR ' . $shared . ') AND ' . dolical_private_visible_sql($user) . ')';
}

/**
 * The user as the checks of the core see him when he reads the events of everyone : the card of an event is opened
 * to him by the same checks (entity, third party), but for the one on the owner of the event. A copy : the real user
 * keeps his rights
 *
 * @param  User $user Current user
 * @return User
 */
function dolical_core_reader(User $user): User
{
    $rights = json_decode((string) json_encode($user->rights));
    if (!is_object($rights)) {
        $rights = new stdClass();
    }
    if (!isset($rights->agenda) || !is_object($rights->agenda)) {
        $rights->agenda = new stdClass();
    }
    if (!isset($rights->agenda->allactions) || !is_object($rights->agenda->allactions)) {
        $rights->agenda->allactions = new stdClass();
    }
    $rights->agenda->allactions->read = 1;

    $reader         = clone $user;
    $reader->rights = $rights;

    return $reader;
}

/**
 * Whether the user may open an event of the agenda of Dolibarr through the agendas shared to him : he is not part of
 * it, he sees it in full, and the checks of the core other than the one on its owner let him in. For reading only : the
 * page asks to see it, not to change it
 *
 * @param  User       $user       Current user
 * @param  ActionComm $event      Event, resources loaded
 * @param  array<string, mixed> $parameters Parameters of the hook restrictedArea (object or id, dbt_keyfield, dbt_select, mode)
 * @return bool
 */
function dolical_core_may_open(User $user, ActionComm $event, array $parameters): bool
{
    if (!dolical_core_widens($user) || dolical_is_event_mine($user, $event) || dolical_is_hidden_from($user, $event)) {
        return false;
    }
    // Reading : never a request that writes, deletes or sends something
    $mode = (string) ($parameters['mode'] ?? '');
    if ($mode !== 'read' && ($mode !== '' || !in_array(GETPOST('action', 'aZ09'), ['', 'view'], true)
        || GETPOST('sendit', 'alpha') || GETPOST('linkit', 'alpha') || GETPOST('roworder', 'alpha', 2))) {
        return false;
    }
    if (dolical_access_event_level($user, $event) < DOLICAL_LEVEL_DETAIL) {
        return false;
    }

    return checkUserAccessToObject(
        dolical_core_reader($user),
        ['agenda'],
        $parameters['object'] ?? $event->id,
        'actioncomm&societe',
        ['myactions', 'allactions'],
        (string) ($parameters['dbt_keyfield'] ?? 'fk_soc'),
        (string) ($parameters['dbt_select'] ?? 'id')
    );
}
