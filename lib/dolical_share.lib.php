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
 * \file    lib/dolical_share.lib.php
 * \ingroup dolical
 * \brief   The shares of the agendas (table llx_dolical_share) : the ones set by the administration, read and written by
 *          the page view/dolical_shares.php, and the ones each person sets on his own agenda, by the page
 *          view/dolical_myshares.php. What a share gives is decided in lib/dolical_access.lib.php (#197).
 *
 *          A share gives the agenda of its source (a person, the members of a group, a team agenda) to its target (a
 *          person, the members of a group), at a level. The screen of a team writes the shares of a group by role. A
 *          share of the administration has no owner ; a share of a person is his own agenda (source), he is its owner.
 */

/**
 * Levels a share gives, from the lowest
 */
const DOLICAL_SHARE_LEVELS = [DOLICAL_LEVEL_AVAILABILITY, DOLICAL_LEVEL_DETAIL, DOLICAL_LEVEL_PLAN];

/**
 * What a form posts to say every type of event
 */
const DOLICAL_SHARE_POST_ALL = 'all';

/**
 * Roles of the shares written by the screen of a team : the members among themselves, the leads, the planners
 */
const DOLICAL_SHARE_ROLES = ['member', 'lead', 'planner'];

/**
 * Whether the user may set the shares of the agendas
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_share_can_set(User $user): bool
{
    return $user->hasRight('dolical', 'read') && $user->hasRight('dolical', 'share', 'write') && empty($user->socid);
}

/**
 * Condition of a query on the table user (alias u) : the people whose agenda DoliCal shows, an employee active and
 * internal, as dolical_get_calendar_users()
 *
 * @return string SQL condition
 */
function dolical_share_person_sql(): string
{
    return 'u.statut = 1 AND u.employee = 1 AND (u.fk_soc IS NULL OR u.fk_soc = 0) AND u.entity IN (' . getEntity('user') . ')';
}

/**
 * The people a share may be about : employees active and internal
 *
 * @return int[]
 */
function dolical_share_person_ids(): array
{
    global $db;

    $ids   = [];
    $resql = $db->query('SELECT u.rowid FROM ' . MAIN_DB_PREFIX . 'user as u WHERE ' . dolical_share_person_sql());
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $ids[] = (int) $obj->rowid;
    }

    return $ids;
}

/**
 * Whether a source or a target of a share exists and may be one : a person who is an employee active and internal, a
 * group, a team agenda
 *
 * @param  string $type 'user', 'group' or 'agenda' (a team agenda is a source only)
 * @param  int    $id   Its id
 * @return bool
 */
function dolical_share_exists(string $type, int $id): bool
{
    global $db;

    if ($id <= 0) {
        return false;
    }
    if ($type === 'agenda') {
        return isset(dolical_team_agenda_rows()[$id]);
    }
    if ($type === 'user') {
        $resql = $db->query('SELECT u.rowid FROM ' . MAIN_DB_PREFIX . 'user as u WHERE u.rowid = ' . $id . ' AND ' . dolical_share_person_sql());
    } elseif ($type === 'group') {
        $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup WHERE rowid = ' . $id . ' AND entity IN (' . getEntity('usergroup') . ')');
    } else {
        return false;
    }

    return $resql && $db->num_rows($resql) > 0;
}

/**
 * Condition on the key of a share : the same agendas, the same target, the same role, the same owner, the same type
 *
 * @param  string      $sourceType 'user', 'group' or 'agenda'
 * @param  int         $source     Source
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     Target
 * @param  string|null $role       Role in the screen of a team, null for a simple share
 * @param  int|null    $owner      The person who opened his own agenda, null for the administration
 * @param  string      $eventType  Code of the type of event, DOLICAL_ALL_TYPES for every type
 * @return string                  SQL condition on the table llx_dolical_share
 */
function dolical_share_key_sql(string $sourceType, int $source, string $targetType, int $target, ?string $role, ?int $owner = null, string $eventType = DOLICAL_ALL_TYPES): string
{
    global $db;

    $sql  = "source_type = '" . $db->escape($sourceType) . "' AND fk_source = " . $source;
    $sql .= " AND target_type = '" . $db->escape($targetType) . "' AND fk_target = " . $target;
    $sql .= ' AND role ' . ($role === null ? 'IS NULL' : "= '" . $db->escape($role) . "'");

    $sql .= " AND event_type = '" . $db->escape($eventType) . "'";

    // The ones of this owner only : the administration when none
    return $sql . ' AND fk_user_owner ' . ($owner === null ? 'IS NULL' : '= ' . $owner) . ' AND entity IN (' . getEntity('dolical_share') . ')';
}

/**
 * Write a share : created, or its level changed when the same one is already there (the unique key cannot tell it, a
 * null role or owner is not compared), removed at level 0
 *
 * @param  string      $sourceType 'user', 'group' or 'agenda'
 * @param  int         $source     Source
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     Target
 * @param  int         $level      DOLICAL_LEVEL_NONE (removes it), DOLICAL_LEVEL_AVAILABILITY, DOLICAL_LEVEL_DETAIL or, for the
 *                                 administration only, DOLICAL_LEVEL_PLAN
 * @param  string|null $role       One of DOLICAL_SHARE_ROLES, null for a simple share
 * @param  User        $user       Current user
 * @param  int|null    $owner      The person who opens his own agenda : the source is then he, with no role. Null for the
 *                                 administration
 * @param  string      $eventType  Code of the type of event the level is for (c_actioncomm), DOLICAL_ALL_TYPES for every type
 * @return int                     1 when written or removed ; -1 when the parameters are wrong ; -2 when a person, a
 *                                 group or a team agenda is not found or may not be shared ; -3 on a write error
 */
function dolical_share_save(string $sourceType, int $source, string $targetType, int $target, int $level, ?string $role, User $user, ?int $owner = null, string $eventType = DOLICAL_ALL_TYPES): int
{
    global $conf, $db;

    // Nobody opens an agenda that is not his own, nor a team of his own, and only the administration gives the level of
    // planning
    if ($owner !== null && ($sourceType !== 'user' || $source !== $owner || $role !== null || $level > DOLICAL_LEVEL_DETAIL)) {
        return -1;
    }
    if (!in_array($sourceType, ['user', 'group', 'agenda'], true) || !in_array($targetType, ['user', 'group'], true)
        || ($role !== null && !in_array($role, DOLICAL_SHARE_ROLES, true))
        || ($level !== DOLICAL_LEVEL_NONE && !in_array($level, DOLICAL_SHARE_LEVELS, true))
        || ($sourceType === 'user' && $targetType === 'user' && $source === $target)
        || ($eventType !== DOLICAL_ALL_TYPES && !isset(dolical_get_event_types()[$eventType]))) {
        return -1;
    }
    // A team agenda, a person or a group must exist
    if (!dolical_share_exists($sourceType, $source) || !dolical_share_exists($targetType, $target)) {
        return -2;
    }

    $where  = dolical_share_key_sql($sourceType, $source, $targetType, $target, $role, $owner, $eventType);
    $result = 1;
    if ($level === DOLICAL_LEVEL_NONE) {
        $result = $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE ' . $where) ? 1 : -3;
    } else {
        $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE ' . $where);
        $obj   = $resql ? $db->fetch_object($resql) : null;
        if ($obj) {
            $sql    = 'UPDATE ' . MAIN_DB_PREFIX . 'dolical_share SET level = ' . $level . ', fk_user_modif = ' . ((int) $user->id) . ' WHERE rowid = ' . ((int) $obj->rowid);
            $result = $db->query($sql) ? 1 : -3;
        } else {
            $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_share (entity, source_type, fk_source, target_type, fk_target, level, event_type, role, fk_user_owner, date_creation, fk_user_creat)';
            $sql .= ' VALUES (' . ((int) $conf->entity) . ", '" . $db->escape($sourceType) . "', " . $source . ", '" . $db->escape($targetType) . "', " . $target . ', ' . $level . ", '" . $db->escape($eventType) . "'";
            $sql .= ', ' . ($role === null ? 'NULL' : "'" . $db->escape($role) . "'") . ', ' . ($owner === null ? 'NULL' : $owner) . ", '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ')';
            $result = $db->query($sql) ? 1 : -3;
        }
    }
    if ($result < 0) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
    }
    dolical_access_reset();

    return $result;
}

/**
 * The types of event a share may be limited to, as a selector offers them : every type first
 *
 * @return array<string, string> [value posted => label] ; DOLICAL_SHARE_POST_ALL for every type, else the code of a type ;
 *                               every type alone when the agenda does not use the types of event (AGENDA_USE_EVENT_TYPE)
 */
function dolical_share_type_options(): array
{
    global $langs;

    $options = [DOLICAL_SHARE_POST_ALL => $langs->trans('DoliCalShareAllTypes')];
    // Without the types of event in the Agenda module, every event is "Other" : nothing to limit a share to
    if (!getDolGlobalString('AGENDA_USE_EVENT_TYPE')) {
        return $options;
    }
    foreach (dolical_get_event_types() as $code => $type) {
        // The code of a type is posted as the module reads a code everywhere : letters, digits, _ - and .
        if (dolical_share_type_code_ok((string) $code)) {
            $options[$code] = $type['label'];
        }
    }

    return $options;
}

/**
 * Whether the code of a type may be chosen for a share : the one the forms of the module read (letters, digits, _ - and .)
 * so that what is offered is what is read back. The dictionary lets a user write others
 *
 * @param  string $code Code of a type
 * @return bool
 */
function dolical_share_type_code_ok(string $code): bool
{
    return $code !== '' && sanitizeVal($code, 'aZ09') === $code;
}

/**
 * The type of event a form posted for a share
 *
 * @param  string $name Name of the selector
 * @return string|null  The code of a type, DOLICAL_ALL_TYPES for every type when the form says it (DOLICAL_SHARE_POST_ALL) ;
 *                      null for nothing posted, or a code that is not a type : the share is refused, never widened
 */
function dolical_share_type_posted(string $name): ?string
{
    $posted = GETPOSTISSET($name) ? GETPOST($name, 'alphanohtml') : null;
    if ($posted === DOLICAL_SHARE_POST_ALL) {
        return DOLICAL_ALL_TYPES;
    }
    if ($posted === null || $posted === '') {
        return null;
    }

    return getDolGlobalString('AGENDA_USE_EVENT_TYPE') && dolical_share_type_code_ok($posted) && isset(dolical_get_event_types()[$posted]) ? $posted : null;
}

/**
 * Whether the table of the shares has its column of the type of event : not until the module is enabled again after an
 * update. The shares are then not read, so nobody gets more than the rights of the module Agenda
 *
 * @param  string $table Table to look at, the one of the shares by default
 * @return bool
 */
function dolical_share_schema_ready(string $table = 'dolical_share'): bool
{
    global $db;

    return (bool) $db->query('SELECT event_type FROM ' . MAIN_DB_PREFIX . $table . ' WHERE 1 = 0') || $db->lasterrno() !== 'DB_ERROR_NOSUCHFIELD';
}

/**
 * Name of the type of a share, for the page
 *
 * @param  string $code Code of the type, DOLICAL_ALL_TYPES for every type
 * @return string       Label ; the code for a type that is no longer in the dictionary
 */
function dolical_share_type_label(string $code): string
{
    global $langs;

    if ($code === DOLICAL_ALL_TYPES) {
        return $langs->trans('DoliCalShareAllTypes');
    }

    return dolical_get_event_types()[$code]['label'] ?? $code;
}

/**
 * Remove one share of the administration, or one that a person set on his own agenda
 *
 * @param  int    $shareId Its id
 * @param  string $scope   'simple' (a share without role), 'team' (a share of the screen of the team $groupId),
 *                         'orphan' (a share of the screen of a team whose group no longer exists) or 'own' (the agenda
 *                         opened by its owner : the administration removes it, it never changes it)
 * @param  int    $groupId The group of the team for 'team'
 * @return int             Number of shares removed (0 when none matched), -1 on error
 */
function dolical_share_delete(int $shareId, string $scope = 'simple', int $groupId = 0): int
{
    global $db;

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE rowid = ' . $shareId;
    $sql .= ' AND entity IN (' . getEntity('dolical_share') . ')';
    if ($scope === 'own') {
        $sql .= " AND role IS NULL AND source_type = 'user' AND fk_user_owner > 0 AND fk_source = fk_user_owner";
    } elseif ($scope === 'team') {
        $sql .= " AND role IS NOT NULL AND source_type = 'group' AND fk_source = " . $groupId;
    } elseif ($scope === 'orphan') {
        $sql .= " AND role IS NOT NULL AND source_type = 'group' AND NOT EXISTS (SELECT g.rowid FROM " . MAIN_DB_PREFIX . 'usergroup as g WHERE g.rowid = fk_source)';
    } else {
        $sql .= ' AND role IS NULL';
    }
    // The ones of the administration have no owner, the ones opened by a person have one
    if ($scope !== 'own') {
        $sql .= ' AND fk_user_owner IS NULL';
    }
    $resql = $db->query($sql);
    dolical_access_reset();

    return $resql ? (int) $db->affected_rows($resql) : -1;
}

/**
 * Remove a share that the user set on his own agenda : only his own lines, from his own agenda, so that an id sent for
 * another share removes nothing
 *
 * @param  int  $shareId Its id
 * @param  User $user    Current user
 * @return int           Number of shares removed (0 when none matched), -1 on error
 */
function dolical_share_delete_own(int $shareId, User $user): int
{
    global $db;

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE rowid = ' . $shareId . ' AND fk_user_owner = ' . ((int) $user->id);
    $sql .= " AND source_type = 'user' AND fk_source = " . ((int) $user->id) . ' AND role IS NULL AND entity IN (' . getEntity('dolical_share') . ')';
    $resql = $db->query($sql);
    dolical_access_reset();

    return $resql ? (int) $db->affected_rows($resql) : -1;
}

/**
 * The answer of a removal as the one of a write
 *
 * @param  int $removed Number of shares removed, -1 on error
 * @return int          1 when one was removed, -2 when none matched (not found), -3 on error
 */
function dolical_share_removed(int $removed): int
{
    return $removed > 0 ? 1 : ($removed === 0 ? -2 : -3);
}

/**
 * Remove every share that has to do with a person or a group that is deleted : as the source, as the target
 *
 * @param  string $type 'user' or 'group'
 * @param  int    $id   Its id
 * @return void
 */
function dolical_share_delete_party(string $type, int $id): void
{
    global $db;

    $type = $db->escape($type);
    $db->query('DELETE FROM ' . MAIN_DB_PREFIX . "dolical_share WHERE (source_type = '" . $type . "' AND fk_source = " . $id . ") OR (target_type = '" . $type . "' AND fk_target = " . $id . ') OR fk_user_owner = ' . ($type === 'user' ? $id : 0));
    dolical_access_reset();
}

/**
 * Remove the shares of a team agenda that is deleted : its source, nothing is left to share
 *
 * @param  int $agendaId Team agenda
 * @return void
 */
function dolical_share_delete_agenda(int $agendaId): void
{
    global $db;

    $db->query('DELETE FROM ' . MAIN_DB_PREFIX . "dolical_share WHERE source_type = 'agenda' AND fk_source = " . $agendaId);
    dolical_access_reset();
}

/**
 * The shares, as the pages list them
 *
 * @param  string $kind 'simple' (set by the administration, no role, and the ones of a team whose group no longer
 *                      exists), 'team' (set by the administration, the roles of a team, of the group given), 'own' (the
 *                      agendas opened by each person : his own agenda, to a person or a group) or 'mine' (the ones of
 *                      the person $userId)
 * @param  int    $groupId The group of the team for 'team'
 * @param  int    $userId  The person for 'mine'
 * @return array<int, array<string, mixed>> [['id', 'sourceType', 'source', 'targetType', 'target', 'level', 'eventType', 'role', 'owner']] in the order of writing
 */
function dolical_share_list(string $kind, int $groupId = 0, int $userId = 0): array
{
    global $db;

    $sql  = 'SELECT rowid, source_type, fk_source, target_type, fk_target, level, event_type, role, fk_user_owner FROM ' . MAIN_DB_PREFIX . 'dolical_share';
    $sql .= ' WHERE entity IN (' . getEntity('dolical_share') . ')';
    if ($kind === 'own' || $kind === 'mine') {
        // Only a person's own agenda, from its owner : any other line gives nothing (dolical_access_received())
        $sql .= " AND role IS NULL AND source_type = 'user' AND fk_user_owner > 0 AND fk_source = fk_user_owner" . ($kind === 'mine' ? ' AND fk_user_owner = ' . $userId : '');
    } elseif ($kind === 'team') {
        $sql .= " AND fk_user_owner IS NULL AND role IS NOT NULL AND source_type = 'group' AND fk_source = " . $groupId;
    } else {
        $sql .= ' AND fk_user_owner IS NULL AND (role IS NULL OR NOT EXISTS (SELECT g.rowid FROM ' . MAIN_DB_PREFIX . 'usergroup as g WHERE g.rowid = fk_source))';
    }
    $sql .= ' ORDER BY rowid';

    $shares = [];
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $shares[] = [
            'id'         => (int) $obj->rowid,
            'sourceType' => (string) $obj->source_type,
            'source'     => (int) $obj->fk_source,
            'targetType' => (string) $obj->target_type,
            'target'     => (int) $obj->fk_target,
            // The share of a person is held to the detail, as dolical_access_received() reads it
            'level'      => $obj->fk_user_owner === null ? (int) $obj->level : min((int) $obj->level, DOLICAL_LEVEL_DETAIL),
            'eventType'  => (string) $obj->event_type,
            'role'       => $obj->role === null ? null : (string) $obj->role,
            'owner'      => $obj->fk_user_owner === null ? null : (int) $obj->fk_user_owner,
        ];
    }

    return $shares;
}

/**
 * The shares of the administration that reach the agenda of a person : from him, or from a group he is in (a team
 * included), at least at availability. What he cannot change, only see
 *
 * @param  int $userId The person
 * @return array<int, array<string, mixed>> Same shape as dolical_share_list()
 */
function dolical_share_list_reaching(int $userId): array
{
    global $db;

    $groups = [0];
    $resql  = $db->query('SELECT fk_usergroup FROM ' . MAIN_DB_PREFIX . 'usergroup_user WHERE fk_user = ' . $userId . ' AND entity IN (' . getEntity('usergroup') . ')');
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $groups[] = (int) $obj->fk_usergroup;
    }

    $sql  = 'SELECT rowid, source_type, fk_source, target_type, fk_target, level, event_type, role, fk_user_owner FROM ' . MAIN_DB_PREFIX . 'dolical_share';
    $sql .= ' WHERE fk_user_owner IS NULL AND level > 0 AND entity IN (' . getEntity('dolical_share') . ')';
    $sql .= " AND ((source_type = 'user' AND fk_source = " . $userId . ") OR (source_type = 'group' AND fk_source IN (" . $db->sanitize(implode(',', $groups)) . '))) ORDER BY rowid';

    $shares = [];
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $shares[] = [
            'id'         => (int) $obj->rowid,
            'sourceType' => (string) $obj->source_type,
            'source'     => (int) $obj->fk_source,
            'targetType' => (string) $obj->target_type,
            'target'     => (int) $obj->fk_target,
            'level'      => (int) $obj->level,
            'eventType'  => (string) $obj->event_type,
            'role'       => $obj->role === null ? null : (string) $obj->role,
            'owner'      => null,
        ];
    }

    return $shares;
}

/**
 * Name of a person, a group or a team agenda, for the page
 *
 * @param  string $type 'user', 'group' or 'agenda'
 * @param  int    $id   Its id
 * @return string       Name, '#id' for one that no longer exists
 */
function dolical_share_name(string $type, int $id): string
{
    global $db, $langs;
    static $names = [];

    require_once DOL_DOCUMENT_ROOT . '/user/class/usergroup.class.php';

    if (!isset($names[$type][$id])) {
        $names[$type][$id] = '#' . $id;
        if ($type === 'agenda') {
            $names[$type][$id] = dolical_team_agenda_name($id) ?: '#' . $id;
        } elseif ($type === 'user') {
            $person = new User($db);
            if ($person->fetch($id) > 0) {
                $names[$type][$id] = $person->getFullName($langs) ?: $person->login;
            }
        } else {
            $group = new UserGroup($db);
            if ($group->fetch($id) > 0) {
                $names[$type][$id] = $group->name;
            }
        }
    }

    return $names[$type][$id];
}
