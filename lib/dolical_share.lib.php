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
 * \brief   The shares of the agendas set by the administration (table llx_dolical_share) : read and written by the
 *          page view/dolical_shares.php. What a share gives is decided in lib/dolical_access.lib.php (#197).
 *
 *          A share gives the agenda of its source (a person, the members of a group, a team agenda) to its target (a
 *          person, the members of a group), at a level. The screen of a team writes the shares of a group by role.
 */

/**
 * Levels a share gives, from the lowest
 */
const DOLICAL_SHARE_LEVELS = [DOLICAL_LEVEL_AVAILABILITY, DOLICAL_LEVEL_DETAIL];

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
 * Condition on the key of a share written by the administration : the same agendas, the same target, the same role
 *
 * @param  string      $sourceType 'user', 'group' or 'agenda'
 * @param  int         $source     Source
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     Target
 * @param  string|null $role       Role in the screen of a team, null for a simple share
 * @return string                  SQL condition on the table llx_dolical_share
 */
function dolical_share_key_sql(string $sourceType, int $source, string $targetType, int $target, ?string $role): string
{
    global $db;

    $sql  = "source_type = '" . $db->escape($sourceType) . "' AND fk_source = " . $source;
    $sql .= " AND target_type = '" . $db->escape($targetType) . "' AND fk_target = " . $target;
    $sql .= ' AND role ' . ($role === null ? 'IS NULL' : "= '" . $db->escape($role) . "'");

    // The ones set by the administration only
    return $sql . ' AND fk_user_owner IS NULL AND entity IN (' . getEntity('dolical_share') . ')';
}

/**
 * Write a share of the administration : created, or its level changed when the same one is already there (the unique
 * key cannot tell it, a null role or owner is not compared), removed at level 0
 *
 * @param  string      $sourceType 'user', 'group' or 'agenda'
 * @param  int         $source     Source
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     Target
 * @param  int         $level      DOLICAL_LEVEL_NONE (removes it), DOLICAL_LEVEL_AVAILABILITY or DOLICAL_LEVEL_DETAIL
 * @param  string|null $role       One of DOLICAL_SHARE_ROLES, null for a simple share
 * @param  User        $user       Current user
 * @return int                     1 when written or removed ; -1 when the parameters are wrong ; -2 when a person, a
 *                                 group or a team agenda is not found or may not be shared ; -3 on a write error
 */
function dolical_share_save(string $sourceType, int $source, string $targetType, int $target, int $level, ?string $role, User $user): int
{
    global $conf, $db;

    if (!in_array($sourceType, ['user', 'group', 'agenda'], true) || !in_array($targetType, ['user', 'group'], true)
        || ($role !== null && !in_array($role, DOLICAL_SHARE_ROLES, true))
        || ($level !== DOLICAL_LEVEL_NONE && !in_array($level, DOLICAL_SHARE_LEVELS, true))
        || ($sourceType === 'user' && $targetType === 'user' && $source === $target)) {
        return -1;
    }
    // A team agenda, a person or a group must exist
    if (!dolical_share_exists($sourceType, $source) || !dolical_share_exists($targetType, $target)) {
        return -2;
    }

    $where  = dolical_share_key_sql($sourceType, $source, $targetType, $target, $role);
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
            $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_share (entity, source_type, fk_source, target_type, fk_target, level, role, date_creation, fk_user_creat)';
            $sql .= ' VALUES (' . ((int) $conf->entity) . ", '" . $db->escape($sourceType) . "', " . $source . ", '" . $db->escape($targetType) . "', " . $target . ', ' . $level;
            $sql .= ', ' . ($role === null ? 'NULL' : "'" . $db->escape($role) . "'") . ", '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ')';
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
 * Remove one share of the administration
 *
 * @param  int    $shareId Its id
 * @param  string $scope   'simple' (a share without role), 'team' (a share of the screen of the team $groupId) or
 *                         'orphan' (a share of the screen of a team whose group no longer exists)
 * @param  int    $groupId The group of the team for 'team'
 * @return int             Number of shares removed (0 when none matched), -1 on error
 */
function dolical_share_delete(int $shareId, string $scope = 'simple', int $groupId = 0): int
{
    global $db;

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE rowid = ' . $shareId . ' AND fk_user_owner IS NULL';
    $sql .= ' AND entity IN (' . getEntity('dolical_share') . ')';
    if ($scope === 'team') {
        $sql .= " AND role IS NOT NULL AND source_type = 'group' AND fk_source = " . $groupId;
    } elseif ($scope === 'orphan') {
        $sql .= " AND role IS NOT NULL AND source_type = 'group' AND NOT EXISTS (SELECT g.rowid FROM " . MAIN_DB_PREFIX . 'usergroup as g WHERE g.rowid = fk_source)';
    } else {
        $sql .= ' AND role IS NULL';
    }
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
 * The shares set by the administration, as the page lists them
 *
 * @param  string $kind 'simple' (no role, and the ones of a team whose group no longer exists) or 'team' (the roles of a
 *                      team, of the group given)
 * @param  int    $groupId The group of the team for 'team'
 * @return array<int, array<string, mixed>> [['id', 'sourceType', 'source', 'targetType', 'target', 'level', 'role']] in the order of writing
 */
function dolical_share_list(string $kind, int $groupId = 0): array
{
    global $db;

    $sql  = 'SELECT rowid, source_type, fk_source, target_type, fk_target, level, role FROM ' . MAIN_DB_PREFIX . 'dolical_share';
    $sql .= ' WHERE fk_user_owner IS NULL AND entity IN (' . getEntity('dolical_share') . ')';
    if ($kind === 'team') {
        $sql .= " AND role IS NOT NULL AND source_type = 'group' AND fk_source = " . $groupId;
    } else {
        $sql .= ' AND (role IS NULL OR NOT EXISTS (SELECT g.rowid FROM ' . MAIN_DB_PREFIX . 'usergroup as g WHERE g.rowid = fk_source))';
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
            'level'      => (int) $obj->level,
            'role'       => $obj->role === null ? null : (string) $obj->role,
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
