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
 *          The rights of the module Agenda answer first : his own agenda with the rights on his own events, the others
 *          with the rights on the events of the others. The agendas shared to someone (table llx_dolical_share) widen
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
 * Level on an agenda : its events in full, and planning in it (create, change, move and delete the events organized there)
 */
const DOLICAL_LEVEL_PLAN = 3;

/**
 * The type of event of a share that is for every type
 */
const DOLICAL_ALL_TYPES = '';

/**
 * Key, among the agendas received, of "every agenda of the others" : what a substitute holds from the rights Agenda of the
 * person he replaces on the events of the others. One entry stands for all the agendas, so that nobody is listed ; it is
 * never read for the agenda of the user himself, nor for the key 0
 */
const DOLICAL_ALL_AGENDAS = PHP_INT_MAX;

/**
 * Rights of the module Agenda on the events of the others, by action
 */
const DOLICAL_ACCESS_RIGHTS = ['read' => 'read', 'plan' => 'create', 'delete' => 'delete'];

/**
 * What the user sees of an agenda, for the events of one type or, without a type, for at least one type : the highest
 * level of his shares and of his substitutes. A share is for one type of event or for all of them (DOLICAL_ALL_TYPES) ; the
 * rights of the module Agenda are for every type
 *
 * @param  User        $user        Current user
 * @param  int         $agendaKey   A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @param  string|null $type        Code of the type of the event (c_actioncomm), null for the highest level on any type
 * @param  bool        $forDeleting Whether the level is read to delete : a substitute may plan where the person he replaces
 *                                  may not delete (dolical_access_received())
 * @return int                      One of the DOLICAL_LEVEL_* constants
 */
function dolical_access_level(User $user, int $agendaKey, ?string $type = null, bool $forDeleting = false): int
{
    // The entry "every agenda" is no agenda : nobody asks for it
    if ($agendaKey === DOLICAL_ALL_AGENDAS) {
        return DOLICAL_LEVEL_NONE;
    }
    $level = dolical_access_pick(dolical_access_by_type($user, $agendaKey, $forDeleting), $type);
    if (($agendaKey === (int) $user->id && $user->hasRight('agenda', 'myactions', 'read')) || dolical_access_all($user, 'read')) {
        $level = max($level, DOLICAL_LEVEL_DETAIL);
    }

    return $level;
}

/**
 * The levels the user received on an agenda, by type : the ones of this agenda, and the ones of every agenda of the others
 * (DOLICAL_ALL_AGENDAS), but never on his own agenda
 *
 * @param  User $user        Current user
 * @param  int  $agendaKey   A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @param  bool $forDeleting See dolical_access_level()
 * @return array<string, int> [code of a type, DOLICAL_ALL_TYPES for every type => level]
 */
function dolical_access_by_type(User $user, int $agendaKey, bool $forDeleting = false): array
{
    if ($agendaKey === DOLICAL_ALL_AGENDAS) {
        return [];
    }
    $received = dolical_access_received($user, $forDeleting);
    $byType   = $received[$agendaKey] ?? [];
    if ($agendaKey !== (int) $user->id && $agendaKey !== 0) {
        foreach ($received[DOLICAL_ALL_AGENDAS] ?? [] as $code => $level) {
            $byType[$code] = max($byType[$code] ?? DOLICAL_LEVEL_NONE, $level);
        }
    }

    return $byType;
}

/**
 * The level among the ones of an agenda, by type
 *
 * @param  array<string, int> $byType [code of a type, DOLICAL_ALL_TYPES for every type => level]
 * @param  string|null        $type   Code of the type of an event, null for the highest on any type
 * @return int
 */
function dolical_access_pick(array $byType, ?string $type): int
{
    if ($type === null) {
        return $byType ? max($byType) : DOLICAL_LEVEL_NONE;
    }

    return max($byType[DOLICAL_ALL_TYPES] ?? DOLICAL_LEVEL_NONE, $type !== DOLICAL_ALL_TYPES ? ($byType[$type] ?? DOLICAL_LEVEL_NONE) : DOLICAL_LEVEL_NONE);
}

/**
 * Ignore the shares for the rest of the request, or take them into account again. The phones (CalDAV) follow the rights
 * of the module Agenda alone until the shares reach them (#197) : their server switches this on before anything is
 * computed, so that reading, changing and deleting an event there are exactly the ones of the module Agenda
 *
 * @param  bool|null $ignore True to ignore the shares, false to read them again, null to only ask
 * @return bool              Whether the shares are ignored
 */
function dolical_access_ignore_shares(?bool $ignore = null): bool
{
    static $ignored = false;

    if ($ignore !== null) {
        $ignored = $ignore;
    }

    return $ignored;
}

/**
 * The agendas a user holds, with the level of each : from the shares to him and to his groups, and from the people he
 * replaces today (dolical_access_inherited()). Read once by request and by user, until dolical_access_reset(). Nothing for
 * a user who is inactive or external. The tables come with the module enabled again after its update : until then there
 * are none, and nothing fails
 *
 * @param  User $user        Current user
 * @param  bool $forDeleting False for the levels to see and plan ; true for the ones that also allow deleting. They differ
 *                           only for a substitute : a person who may plan her own agenda but not delete in it gives her
 *                           substitute the first and not the second. A share gives both alike
 * @return array<int, array<string, int>> [key of the agenda (a person, a team agenda negative, DOLICAL_ALL_AGENDAS) => [code of a type, or DOLICAL_ALL_TYPES => level]], the highest of what he holds
 */
function dolical_access_received(User $user, bool $forDeleting = false): array
{
    if (dolical_access_ignore_shares() || !empty($user->socid) || empty($user->id) || (int) $user->status !== 1) {
        return [];
    }
    $cache = dolical_access_cache();
    if (!isset($cache['received'][(int) $user->id])) {
        $plan   = dolical_access_shares($user);
        $delete = $plan;
        foreach (dolical_access_substituted($user) as $person) {
            [$inheritedPlan, $inheritedDelete] = dolical_access_inherited($person, $user);
            $plan   = dolical_access_merge($plan, $inheritedPlan);
            $delete = dolical_access_merge($delete, $inheritedDelete);
        }
        $cache = dolical_access_cache();
        $cache['received'][(int) $user->id] = [$plan, $delete];
        dolical_access_cache($cache);
    }

    return dolical_access_typed_only_with_types(dolical_access_cache()['received'][(int) $user->id][$forDeleting ? 1 : 0]);
}

/**
 * The highest of two sets of agendas received, by agenda and by type
 *
 * @param  array<int, array<string, int>> $one   Agendas received
 * @param  array<int, array<string, int>> $other Agendas received
 * @return array<int, array<string, int>>
 */
function dolical_access_merge(array $one, array $other): array
{
    foreach ($other as $key => $byType) {
        foreach ($byType as $code => $level) {
            $one[$key][$code] = max($one[$key][$code] ?? DOLICAL_LEVEL_NONE, $level);
        }
    }

    return $one;
}

/**
 * The groups of a user : a share or a substitute to a group reaches its members of the moment
 *
 * @param  int $userId The user
 * @return int[]
 */
function dolical_access_groups(int $userId): array
{
    global $db;

    $groups = [];
    $sql    = 'SELECT fk_usergroup FROM ' . MAIN_DB_PREFIX . 'usergroup_user WHERE fk_user = ' . $userId . ' AND entity IN (' . getEntity('usergroup') . ')';
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $groups[] = (int) $obj->fk_usergroup;
    }

    return $groups;
}

/**
 * The agendas shared to a user, with the level of each : the shares to him and to his groups, the source of a group
 * being its members. Without his substitutes
 *
 * @param  User $user Current user, active and internal
 * @return array<int, array<string, int>> As dolical_access_received(), the types not yet filtered
 */
function dolical_access_shares(User $user): array
{
    global $db;

    $cache = dolical_access_cache();
    if (isset($cache['shares'][(int) $user->id])) {
        return $cache['shares'][(int) $user->id];
    }

    $groups = dolical_access_groups((int) $user->id);
    $target = "(s.target_type = 'user' AND s.fk_target = " . ((int) $user->id) . ')';
    if (!empty($groups)) {
        $target .= " OR (s.target_type = 'group' AND s.fk_target IN (" . $db->sanitize(implode(',', $groups)) . '))';
    }
    // Only the administration gives the level of planning : the share of a person is held to the detail
    $sql    = 'SELECT s.source_type, s.fk_source, s.event_type, CASE WHEN s.fk_user_owner IS NULL THEN s.level ELSE LEAST(s.level, ' . DOLICAL_LEVEL_DETAIL . ') END as level FROM ' . MAIN_DB_PREFIX . 'dolical_share as s';
    $sql   .= ' WHERE s.entity IN (' . getEntity('dolical_share') . ') AND s.level > 0 AND (' . $target . ')';
    // A share a person opened is his own agenda : any other line with an owner gives nothing
    $sql   .= " AND (s.fk_user_owner IS NULL OR (s.fk_user_owner > 0 AND s.source_type = 'user' AND s.fk_source = s.fk_user_owner AND s.role IS NULL))";
    $resql  = $db->query($sql);
    $shares  = [];
    $members = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $shares[] = [(string) $obj->source_type, (int) $obj->fk_source, (int) $obj->level, (string) $obj->event_type];
        if ($obj->source_type === 'group') {
            $members[(int) $obj->fk_source] = [];
        }
    }
    // The members of the groups shared, of the moment
    if (!empty($members)) {
        $sql   = 'SELECT fk_usergroup, fk_user FROM ' . MAIN_DB_PREFIX . 'usergroup_user';
        $sql  .= ' WHERE fk_usergroup IN (' . $db->sanitize(implode(',', array_keys($members))) . ') AND entity IN (' . getEntity('usergroup') . ')';
        $resql = $db->query($sql);
        while ($resql && ($obj = $db->fetch_object($resql))) {
            $members[(int) $obj->fk_usergroup][] = (int) $obj->fk_user;
        }
    }

    $received = [];
    foreach ($shares as [$type, $source, $level, $eventType]) {
        // Key 0 is an event of nobody : never the agenda of a share
        if ($source <= 0) {
            continue;
        }
        if ($type === 'user') {
            $keys = [$source];
        } elseif ($type === 'group') {
            $keys = $members[$source];
        } else {
            $keys = [dolical_agenda_key($source)];
        }
        foreach ($keys as $key) {
            if ($key === 0) {
                continue;
            }
            $received[$key][$eventType] = max($received[$key][$eventType] ?? DOLICAL_LEVEL_NONE, $level);
        }
    }
    $cache = dolical_access_cache();
    $cache['shares'][(int) $user->id] = $received;
    dolical_access_cache($cache);

    return $received;
}

/**
 * Whether the table of the substitutes is there : not until the module is enabled again after an update. The substitutes
 * are then not read, so nobody gets more than before. Asked once by request, without a query that fails (nothing in the log)
 *
 * @return bool
 */
function dolical_substitute_schema_ready(): bool
{
    global $db;
    static $ready = null;

    if ($ready === null) {
        $resql = $db->query("SHOW TABLES LIKE '" . $db->escape(str_replace('_', '\\_', MAIN_DB_PREFIX . 'dolical_substitute')) . "'");
        $ready = $resql && $db->num_rows($resql) > 0;
    }

    return $ready;
}

/**
 * Today, as the day the substitutes' periods are compared with (their bounds are days, and included)
 *
 * @return string Y-m-d, in the time zone of the server
 */
function dolical_access_today(): string
{
    return dol_print_date(dol_now(), '%Y-%m-%d', 'tzserver');
}

/**
 * The people a user replaces today : the lines of the table of the substitutes that name him, or a group he is in, and whose
 * period holds today. Only the ones the administration set, or the person set for herself : the line of a person for someone
 * else is no substitution. Never himself. The people not active or external give nothing
 *
 * @param  User $user Current user, active and internal
 * @return User[]     The people replaced, with their rights loaded
 */
function dolical_access_substituted(User $user): array
{
    global $db;

    // As the shares : nothing for the phones, nor for a user who is inactive or external
    if (dolical_access_ignore_shares() || !empty($user->socid) || empty($user->id) || (int) $user->status !== 1) {
        return [];
    }
    if (!dolical_substitute_schema_ready()) {
        return [];
    }
    $cache = dolical_access_cache();
    if (!isset($cache['substituted'][(int) $user->id])) {
        $groups = dolical_access_groups((int) $user->id);
        $target = "(s.target_type = 'user' AND s.fk_target = " . ((int) $user->id) . ')';
        if (!empty($groups)) {
            $target .= " OR (s.target_type = 'group' AND s.fk_target IN (" . $db->sanitize(implode(',', $groups)) . '))';
        }
        $today = $db->escape(dolical_access_today());
        $sql   = 'SELECT DISTINCT s.fk_user FROM ' . MAIN_DB_PREFIX . 'dolical_substitute as s';
        $sql  .= ' WHERE s.entity IN (' . getEntity('dolical_substitute') . ') AND s.fk_user > 0 AND s.fk_user <> ' . ((int) $user->id) . ' AND (' . $target . ')';
        $sql  .= " AND (s.date_start IS NULL OR s.date_start <= '" . $today . "') AND (s.date_end IS NULL OR s.date_end >= '" . $today . "')";
        $sql  .= ' AND (s.fk_user_owner IS NULL OR s.fk_user_owner = s.fk_user)';
        $resql = $db->query($sql);
        $ids   = [];
        while ($resql && ($obj = $db->fetch_object($resql))) {
            if (dolical_access_person((int) $obj->fk_user) !== null) {
                $ids[] = (int) $obj->fk_user;
            }
        }
        $cache = dolical_access_cache();
        $cache['substituted'][(int) $user->id] = $ids;
        dolical_access_cache($cache);
    }

    $people = [];
    foreach (dolical_access_cache()['substituted'][(int) $user->id] as $id) {
        $people[$id] = dolical_access_person($id);
    }

    return array_filter($people);
}

/**
 * A person who is replaced, with her rights : read once by request. Null when she is not active and internal
 *
 * @param  int $id Her id
 * @return User|null
 */
function dolical_access_person(int $id): ?User
{
    global $db;
    static $people = [];

    if (!array_key_exists($id, $people)) {
        $person = new User($db);
        $people[$id] = null;
        if ($person->fetch($id) > 0 && (int) $person->status === 1 && empty($person->socid)) {
            $person->loadRights();
            $people[$id] = $person;
        }
    }

    return $people[$id];
}

/**
 * What a substitute holds from the person he replaces : never more than she has, and never on his own agenda.
 *  - her own agenda : planning if she may change her own events, seeing if she may read them, nothing otherwise ; and
 *    deleting if she may delete her own ;
 *  - the agendas she holds from her shares, the types they are for included, planning where she may change her own events,
 *    deleting where she may delete her own ;
 *  - the rights Agenda of the core on the events of the others : one entry for all the agendas, DOLICAL_ALL_AGENDAS (reading
 *    the detail, creating and changing the planning, deleting the deleting) ;
 *  - not what she holds as the substitute of a third person : no chain.
 * The substitute still needs the rights Agenda on his own events to plan or delete with what he holds (dolical_access_can_plan())
 *
 * @param  User $person     The person replaced, with her rights
 * @param  User $substitute The substitute
 * @return array{0: array<int, array<string, int>>, 1: array<int, array<string, int>>} What he holds to see and plan, then to delete, as dolical_access_received()
 */
function dolical_access_inherited(User $person, User $substitute): array
{
    $plan   = [];
    $delete = [];
    $own    = (int) $person->id;

    // Her own agenda : never more than the level she has on it herself, which starts with reading her events
    if ($person->hasRight('agenda', 'myactions', 'read') || dolical_access_all($person, 'read')) {
        $plan[$own][DOLICAL_ALL_TYPES] = dolical_access_can_plan($person, $own) ? DOLICAL_LEVEL_PLAN : DOLICAL_LEVEL_DETAIL;
        if (dolical_access_can_delete($person, $own)) {
            $delete[$own][DOLICAL_ALL_TYPES] = DOLICAL_LEVEL_PLAN;
        }
    }

    // What she holds from her shares, as she may use it
    $mayPlan   = $person->hasRight('agenda', 'myactions', 'create');
    $mayDelete = $person->hasRight('agenda', 'myactions', 'delete');
    foreach (dolical_access_shares($person) as $key => $byType) {
        if ($key === $own) {
            continue;
        }
        foreach ($byType as $code => $level) {
            $plan[$key][$code] = $level >= DOLICAL_LEVEL_PLAN && !$mayPlan ? DOLICAL_LEVEL_DETAIL : $level;
            if ($level >= DOLICAL_LEVEL_PLAN && $mayDelete) {
                $delete[$key][$code] = DOLICAL_LEVEL_PLAN;
            }
        }
    }

    // What the rights Agenda of the core give her on the events of the others, for all the agendas : planning and
    // deleting need reading, as the level she has herself
    if (dolical_access_all($person, 'read')) {
        $plan[DOLICAL_ALL_AGENDAS][DOLICAL_ALL_TYPES] = dolical_access_all($person, 'plan') ? DOLICAL_LEVEL_PLAN : DOLICAL_LEVEL_DETAIL;
        if (dolical_access_all($person, 'delete')) {
            $delete[DOLICAL_ALL_AGENDAS][DOLICAL_ALL_TYPES] = DOLICAL_LEVEL_PLAN;
        }
    }

    // Nothing on his own agenda, which only his own rights rule
    unset($plan[(int) $substitute->id], $delete[(int) $substitute->id]);

    return [$plan, $delete];
}

/**
 * Without the types of event in the Agenda module every event is "Other" : a line limited to a type gives nothing, so the
 * shares received are the ones for every type only
 *
 * @param  array<int, array<string, int>> $received From dolical_access_received()
 * @return array<int, array<string, int>>
 */
function dolical_access_typed_only_with_types(array $received): array
{
    if (getDolGlobalString('AGENDA_USE_EVENT_TYPE')) {
        return $received;
    }
    $kept = [];
    foreach ($received as $key => $byType) {
        if (isset($byType[DOLICAL_ALL_TYPES])) {
            $kept[$key] = [DOLICAL_ALL_TYPES => $byType[DOLICAL_ALL_TYPES]];
        }
    }

    return $kept;
}

/**
 * Forget the shares and the substitutes read : to call after every write of a share or of a substitute, and of the members
 * of a group
 *
 * @return void
 */
function dolical_access_reset(): void
{
    dolical_access_cache([]);
}

/**
 * What is read for the request, by user id : 'shares', 'substituted' and 'received'
 *
 * @param  array<string, array<int, mixed>>|null $replace What to keep instead, null to read
 * @return array<string, array<int, mixed>>              ['shares' => [user id => shares], 'substituted' => [user id => ids of the people replaced], 'received' => [user id => [to plan, to delete]]]
 */
function dolical_access_cache(?array $replace = null): array
{
    static $cache = [];

    if ($replace !== null) {
        $cache = $replace;
    }

    return $cache;
}

/**
 * Whether a share limits the user to some types of event in an agenda
 *
 * @param  User $user      Current user
 * @param  int  $agendaKey A person (his id), a team agenda (negative key)
 * @return bool
 */
function dolical_access_is_typed(User $user, int $agendaKey): bool
{
    foreach (array_keys(dolical_access_by_type($user, $agendaKey)) as $code) {
        if ((string) $code !== DOLICAL_ALL_TYPES) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the user may plan in an agenda : create, change and move its events. In the agenda of someone else, a share at
 * the level of planning gives it too, to whoever may change his own events
 *
 * @param  User        $user      Current user
 * @param  int         $agendaKey A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @param  string|null $type      Code of the type of the event, null for at least one type (the lists of agendas)
 * @return bool
 */
function dolical_access_can_plan(User $user, int $agendaKey, ?string $type = null): bool
{
    if ($agendaKey === DOLICAL_ALL_AGENDAS) {
        return false;
    }
    if ($agendaKey === (int) $user->id) {
        // His own agenda : the rights of the module Agenda alone, a share never gives them
        return $user->hasRight('agenda', 'myactions', 'create') || dolical_access_all($user, 'plan');
    }

    // A share gives planning to whoever may plan his own events
    return dolical_access_all($user, 'plan') || ($user->hasRight('agenda', 'myactions', 'create') && dolical_access_level($user, $agendaKey, $type) >= DOLICAL_LEVEL_PLAN);
}

/**
 * The types of event the user plans in an agenda, when a share limits it to some of them
 *
 * @param  User $user      Current user
 * @param  int  $agendaKey A person (his id), a team agenda (negative key)
 * @return string[]|null   Codes of the types ; null when every type is planned, or when the agenda is not planned by type
 */
function dolical_access_plan_types(User $user, int $agendaKey): ?array
{
    if (!dolical_access_can_plan($user, $agendaKey, null) || dolical_access_can_plan($user, $agendaKey, DOLICAL_ALL_TYPES)) {
        return null;
    }
    $codes = [];
    foreach (dolical_access_by_type($user, $agendaKey) as $code => $level) {
        if ($level >= DOLICAL_LEVEL_PLAN && (string) $code !== DOLICAL_ALL_TYPES) {
            $codes[] = (string) $code;
        }
    }

    return $codes;
}

/**
 * Whether the user may delete the events of an agenda : a share at the level of planning gives it in the agenda of
 * someone else, to whoever may delete his own events
 *
 * @param  User        $user      Current user
 * @param  int         $agendaKey A person (his id), a team agenda (negative key), 0 for an event of nobody
 * @param  string|null $type      Code of the type of the event, null for at least one type
 * @return bool
 */
function dolical_access_can_delete(User $user, int $agendaKey, ?string $type = null): bool
{
    if ($agendaKey === DOLICAL_ALL_AGENDAS) {
        return false;
    }
    if ($agendaKey === (int) $user->id) {
        return $user->hasRight('agenda', 'myactions', 'delete') || dolical_access_all($user, 'delete');
    }

    // A share gives deleting to whoever may delete his own events
    return dolical_access_all($user, 'delete') || ($user->hasRight('agenda', 'myactions', 'delete') && dolical_access_level($user, $agendaKey, $type, true) >= DOLICAL_LEVEL_PLAN);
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
 * not ask for one agenda in particular, each agenda then asked for itself. A share gives reading, and planning or
 * deleting at the level of planning
 *
 * @param  User   $user   Current user
 * @param  string $action 'read', 'plan' or 'delete'
 * @return bool
 */
function dolical_access_others(User $user, string $action): bool
{
    if (dolical_access_all($user, $action)) {
        return true;
    }

    if (!array_key_exists($action, DOLICAL_ACCESS_RIGHTS)) {
        return false;
    }
    // Planning and deleting need the level of planning, and the right to do it on his own events ; reading any level
    $own    = ['read' => true, 'plan' => $user->hasRight('agenda', 'myactions', 'create'), 'delete' => $user->hasRight('agenda', 'myactions', 'delete')];
    if (!$own[$action]) {
        return false;
    }
    $needed = $action === 'read' ? DOLICAL_LEVEL_AVAILABILITY : DOLICAL_LEVEL_PLAN;
    foreach (dolical_access_received($user, $action === 'delete') as $key => $byType) {
        if ($key !== (int) $user->id && dolical_access_pick($byType, null) >= $needed) {
            return true;
        }
    }

    return false;
}

/**
 * What the user sees of an event : the most he sees of the agendas it is in, the one it is organized in and the ones
 * of its participants ; his own when he owns it, wrote it or takes part in it. A private event of someone else is
 * apart (dolical_is_hidden_from())
 *
 * @param  User       $user  Current user
 * @param  ActionComm $event Event, resources loaded
 * @return int               One of the DOLICAL_LEVEL_* constants, which may stop at the detail once it is reached
 */
function dolical_access_event_level(User $user, ActionComm $event): int
{
    $keys = array_map('intval', array_keys((array) $event->userassigned));
    if ($event->authorid == $user->id || $event->userownerid == $user->id) {
        $keys[] = (int) $user->id;
    }
    $keys[] = (int) $event->userownerid;

    // Each share is for a type of event, or for all of them : the level is the one for the type of this event
    $type  = (string) $event->type_code;
    $level = DOLICAL_LEVEL_NONE;
    foreach (array_unique($keys) as $key) {
        $level = max($level, dolical_access_level($user, $key, $type));
        if ($level >= DOLICAL_LEVEL_DETAIL) {
            return $level;
        }
    }

    // The agenda it is organized in, last : it costs a query
    return max($level, dolical_access_level($user, dolical_access_event_agenda($event), $type));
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
    if (empty($event->id)) {
        return dolical_access_can_plan($user, (int) $user->id);
    }
    // His own : he wrote it or owns it. Else, or besides, the agenda it is organized in
    if (($event->authorid == $user->id || $event->userownerid == $user->id) && dolical_access_can_plan($user, (int) $user->id)) {
        return true;
    }

    // Allowed in every agenda : no need to know which one, a query spared
    return dolical_access_all($user, 'plan') || dolical_access_can_plan($user, dolical_access_event_agenda($event), (string) $event->type_code);
}

/**
 * Whether the user may give an event the type it now holds : where he planned it for its old type, he plans the agenda it
 * is in for the new type too. Nothing is asked where the old type was not his to plan : the page decides that, as before
 *
 * @param  User       $user    Current user
 * @param  ActionComm $event   Event, with its new type
 * @param  string     $oldType Its type before
 * @return bool
 */
function dolical_access_can_retype(User $user, ActionComm $event, string $oldType): bool
{
    $before            = clone $event;
    $before->type_code = $oldType;

    return !dolical_access_can_plan_event($user, $before) || dolical_access_can_plan_event($user, $event);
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
    // His own : he wrote it or owns it. Else, or besides, the agenda it is organized in
    if (($event->authorid == $user->id || $event->userownerid == $user->id) && dolical_access_can_delete($user, (int) $user->id)) {
        return true;
    }

    // Allowed in every agenda : no need to know which one, a query spared
    return dolical_access_all($user, 'delete') || dolical_access_can_delete($user, dolical_access_event_agenda($event), (string) $event->type_code);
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
