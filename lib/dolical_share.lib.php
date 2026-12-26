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
 * Whether a source or a target of a share exists : a person active and internal, a group, a team agenda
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
    if ($type === 'user') {
        return dolical_filter_active_users([$id]) === [$id];
    }
    if ($type === 'agenda') {
        return isset(dolical_team_agenda_rows()[$id]);
    }
    if ($type !== 'group') {
        return false;
    }

    $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'usergroup WHERE rowid = ' . $id . ' AND entity IN (' . getEntity('usergroup') . ')');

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
 * @return int                     > 0 when written or removed, < 0 on error or when the share is not allowed
 */
function dolical_share_save(string $sourceType, int $source, string $targetType, int $target, int $level, ?string $role, User $user): int
{
    global $conf, $db;

    if (!in_array($sourceType, ['user', 'group', 'agenda'], true) || !in_array($targetType, ['user', 'group'], true)
        || ($role !== null && !in_array($role, DOLICAL_SHARE_ROLES, true))
        || ($level !== DOLICAL_LEVEL_NONE && !in_array($level, DOLICAL_SHARE_LEVELS, true))) {
        return -1;
    }
    // Nothing to give to oneself ; and a team agenda, a person or a group must exist
    if (($sourceType === $targetType && $source === $target && $sourceType === 'user') || !dolical_share_exists($sourceType, $source) || !dolical_share_exists($targetType, $target)) {
        return -1;
    }

    $where  = dolical_share_key_sql($sourceType, $source, $targetType, $target, $role);
    $result = 1;
    if ($level === DOLICAL_LEVEL_NONE) {
        $result = $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE ' . $where) ? 1 : -1;
    } else {
        $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE ' . $where);
        $obj   = $resql ? $db->fetch_object($resql) : null;
        if ($obj) {
            $sql    = 'UPDATE ' . MAIN_DB_PREFIX . 'dolical_share SET level = ' . $level . ', fk_user_modif = ' . ((int) $user->id) . ' WHERE rowid = ' . ((int) $obj->rowid);
            $result = $db->query($sql) ? 1 : -1;
        } else {
            $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_share (entity, source_type, fk_source, target_type, fk_target, level, role, date_creation, fk_user_creat)';
            $sql .= ' VALUES (' . ((int) $conf->entity) . ", '" . $db->escape($sourceType) . "', " . $source . ", '" . $db->escape($targetType) . "', " . $target . ', ' . $level;
            $sql .= ', ' . ($role === null ? 'NULL' : "'" . $db->escape($role) . "'") . ", '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ')';
            $result = $db->query($sql) ? 1 : -1;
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
 * @param  int  $shareId Its id
 * @param  bool $teams   Whether the ones of the screen of a team are meant too, else the simple ones only
 * @return bool          Whether the query went through
 */
function dolical_share_delete(int $shareId, bool $teams = false): bool
{
    global $db;

    $sql  = 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_share WHERE rowid = ' . $shareId . ' AND fk_user_owner IS NULL';
    $sql .= ' AND entity IN (' . getEntity('dolical_share') . ')' . ($teams ? '' : ' AND role IS NULL');
    $ok   = (bool) $db->query($sql);
    dolical_access_reset();

    return $ok;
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
 * @param  string $kind 'simple' (no role) or 'team' (the roles of a team, of the group given)
 * @param  int    $groupId The group of the team for 'team'
 * @return array<int, array<string, mixed>> [['id', 'sourceType', 'source', 'targetType', 'target', 'level', 'role']] in the order of writing
 */
function dolical_share_list(string $kind, int $groupId = 0): array
{
    global $db;

    $sql  = 'SELECT rowid, source_type, fk_source, target_type, fk_target, level, role FROM ' . MAIN_DB_PREFIX . 'dolical_share';
    $sql .= ' WHERE fk_user_owner IS NULL AND entity IN (' . getEntity('dolical_share') . ')';
    $sql .= $kind === 'team' ? " AND role IS NOT NULL AND source_type = 'group' AND fk_source = " . $groupId : ' AND role IS NULL';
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
