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
 * \file    lib/dolical_substitute.lib.php
 * \ingroup dolical
 * \brief   The substitutes (table llx_dolical_substitute) : a person is replaced in the agendas by a person or by the
 *          members of a group, for a period or for good. Read and written by the page view/dolical_shares.php (the
 *          administration, every line) and by the page view/dolical_myshares.php (each person, his own lines). What a
 *          substitute holds is decided in lib/dolical_access.lib.php (#197).
 *
 *          A line of the administration has no owner ; a line a person set for himself has him as its owner, and as the
 *          person replaced. A date of the period is a day, kept as Y-m-d ; none is no limit.
 */

/**
 * Whether the table of the substitutes is there : not until the module is enabled again after an update. The substitutes
 * are then not read, so nobody gets more than before
 *
 * @return bool
 */
function dolical_substitute_schema_ready(): bool
{
    global $db;

    return (bool) $db->query('SELECT fk_user FROM ' . MAIN_DB_PREFIX . 'dolical_substitute WHERE 1 = 0');
}

/**
 * The day a form posted : three fields named after the prefix (day, month, year), as the selector of a date writes them
 *
 * @param  string $prefix Prefix of the fields
 * @return string|null    Y-m-d ; '' for no date ; null for a date that does not exist or is half written
 */
function dolical_substitute_posted_date(string $prefix): ?string
{
    $day   = GETPOSTINT($prefix . 'day');
    $month = GETPOSTINT($prefix . 'month');
    $year  = GETPOSTINT($prefix . 'year');
    if ($day === 0 && $month === 0 && $year === 0) {
        return '';
    }

    return checkdate($month, $day, $year) && $year >= 1970 && $year <= 2999 ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
}

/**
 * Write a substitute : refused when it is not valid, left as it is when the same one is already there
 *
 * @param  int         $person     The person replaced (an employee, active and internal)
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     The substitute
 * @param  string      $dateStart  First day, Y-m-d ; '' for no limit
 * @param  string      $dateEnd    Last day, Y-m-d ; '' for no limit
 * @param  User        $user       Current user
 * @param  int|null    $owner      The person who sets her own substitute : she is then the person replaced. Null for the administration
 * @return int                     1 when written (or already there) ; -1 when the parameters are wrong ; -2 when a person or
 *                                 a group is not found or may not be one ; -3 on a write error
 */
function dolical_substitute_save(int $person, string $targetType, int $target, string $dateStart, string $dateEnd, User $user, ?int $owner = null): int
{
    global $conf, $db;

    // Nobody sets a substitute for another person, nor replaces himself ; the period is two days in order
    $dateOk = function (string $date): bool {
        return $date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    };
    if (($owner !== null && $owner !== $person) || !in_array($targetType, ['user', 'group'], true)
        || ($targetType === 'user' && $target === $person) || !$dateOk($dateStart) || !$dateOk($dateEnd)
        || ($dateStart !== '' && $dateEnd !== '' && $dateEnd < $dateStart)) {
        return -1;
    }
    if (!dolical_share_exists('user', $person) || !dolical_share_exists($targetType, $target)) {
        return -2;
    }

    $where  = dolical_substitute_key_sql($person, $targetType, $target, $dateStart, $dateEnd, $owner);
    $resql  = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'dolical_substitute WHERE ' . $where);
    $result = 1;
    if ($resql && !$db->fetch_object($resql)) {
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_substitute (entity, fk_user, target_type, fk_target, date_start, date_end, fk_user_owner, date_creation, fk_user_creat)';
        $sql .= ' VALUES (' . ((int) $conf->entity) . ', ' . $person . ", '" . $db->escape($targetType) . "', " . $target . ', ';
        $sql .= ($dateStart === '' ? 'NULL' : "'" . $db->escape($dateStart) . "'") . ', ' . ($dateEnd === '' ? 'NULL' : "'" . $db->escape($dateEnd) . "'") . ', ';
        $sql .= ($owner === null ? 'NULL' : $owner) . ", '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ')';
        $resql = $db->query($sql);
    }
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        $result = -3;
    }
    dolical_access_reset();

    return $result;
}

/**
 * Condition on the key of a substitute : the same person, the same substitute, the same period, the same owner
 *
 * @param  int         $person     The person replaced
 * @param  string      $targetType 'user' or 'group'
 * @param  int         $target     The substitute
 * @param  string      $dateStart  First day, Y-m-d ; '' for no limit
 * @param  string      $dateEnd    Last day, Y-m-d ; '' for no limit
 * @param  int|null    $owner      The person who set it for herself, null for the administration
 * @return string                  SQL condition on the table llx_dolical_substitute
 */
function dolical_substitute_key_sql(int $person, string $targetType, int $target, string $dateStart, string $dateEnd, ?int $owner): string
{
    global $db;

    $sql  = 'fk_user = ' . $person . " AND target_type = '" . $db->escape($targetType) . "' AND fk_target = " . $target;
    $sql .= ' AND date_start ' . ($dateStart === '' ? 'IS NULL' : "= '" . $db->escape($dateStart) . "'");
    $sql .= ' AND date_end ' . ($dateEnd === '' ? 'IS NULL' : "= '" . $db->escape($dateEnd) . "'");

    return $sql . ' AND fk_user_owner ' . ($owner === null ? 'IS NULL' : '= ' . $owner) . ' AND entity IN (' . getEntity('dolical_substitute') . ')';
}

/**
 * Remove a substitute : the administration removes any line, a person only her own
 *
 * @param  int      $id    Its id
 * @param  int|null $owner The person who removes a line she set for herself : nothing else is removed. Null for the
 *                         administration, which removes any line
 * @return int             Number of lines removed (0 when none matched), -1 on error
 */
function dolical_substitute_delete(int $id, ?int $owner = null): int
{
    global $db;

    $sql = 'DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_substitute WHERE rowid = ' . $id . ' AND entity IN (' . getEntity('dolical_substitute') . ')';
    if ($owner !== null) {
        $sql .= ' AND fk_user_owner = ' . $owner . ' AND fk_user = ' . $owner;
    }
    $resql = $db->query($sql);
    dolical_access_reset();

    return $resql ? (int) $db->affected_rows($resql) : -1;
}

/**
 * Remove every substitute that has to do with a person or a group that is deleted
 *
 * @param  string $type 'user' or 'group'
 * @param  int    $id   Its id
 * @return void
 */
function dolical_substitute_delete_party(string $type, int $id): void
{
    global $db;

    $sql = 'DELETE FROM ' . MAIN_DB_PREFIX . "dolical_substitute WHERE (target_type = '" . $db->escape($type) . "' AND fk_target = " . $id . ')';
    if ($type === 'user') {
        $sql .= ' OR fk_user = ' . $id . ' OR fk_user_owner = ' . $id;
    }
    $db->query($sql);
    dolical_access_reset();
}

/**
 * The substitutes, as the pages list them
 *
 * @param  string $kind   'all' (every line), 'mine' (the lines where the person $userId is replaced, whoever set them) or
 *                        'replacing' (the lines where the person $userId is the substitute, by himself or by a group of his)
 * @param  int    $userId The person for 'mine' and 'replacing'
 * @return array<int, array<string, mixed>> [['id', 'person', 'targetType', 'target', 'start', 'end', 'owner']] by person replaced, then by start
 */
function dolical_substitute_list(string $kind, int $userId = 0): array
{
    global $db;

    $sql  = 'SELECT rowid, fk_user, target_type, fk_target, date_start, date_end, fk_user_owner FROM ' . MAIN_DB_PREFIX . 'dolical_substitute';
    $sql .= ' WHERE entity IN (' . getEntity('dolical_substitute') . ')';
    if ($kind === 'mine') {
        // A line of somebody else's for the person replaced is not a substitution (dolical_access_substituted())
        $sql .= ' AND fk_user = ' . $userId . ' AND (fk_user_owner IS NULL OR fk_user_owner = fk_user)';
    } elseif ($kind === 'replacing') {
        $target = "(target_type = 'user' AND fk_target = " . $userId . ')';
        $groups = dolical_access_groups($userId);
        if (!empty($groups)) {
            $target .= " OR (target_type = 'group' AND fk_target IN (" . $db->sanitize(implode(',', $groups)) . '))';
        }
        // A line of somebody else's for the person replaced is not a substitution (dolical_access_substituted())
        $sql .= ' AND fk_user <> ' . $userId . ' AND (fk_user_owner IS NULL OR fk_user_owner = fk_user) AND (' . $target . ')';
    }
    $sql .= ' ORDER BY fk_user, date_start, rowid';

    $lines = [];
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $lines[] = [
            'id'         => (int) $obj->rowid,
            'person'     => (int) $obj->fk_user,
            'targetType' => (string) $obj->target_type,
            'target'     => (int) $obj->fk_target,
            'start'      => $obj->date_start === null ? '' : (string) $obj->date_start,
            'end'        => $obj->date_end === null ? '' : (string) $obj->date_end,
            'owner'      => $obj->fk_user_owner === null ? null : (int) $obj->fk_user_owner,
        ];
    }

    return $lines;
}

/**
 * The period of a substitute, as the pages write it
 *
 * @param  string $start First day, Y-m-d, '' for no limit
 * @param  string $end   Last day, Y-m-d, '' for no limit
 * @return string        'Permanent', 'From ... to ...', 'From ...', 'Until ...'
 */
function dolical_substitute_period(string $start, string $end): string
{
    global $langs;

    $show = function (string $day): string {
        return dol_print_date(dol_mktime(12, 0, 0, (int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4), 'tzserver'), 'day', 'tzserver');
    };
    if ($start === '' && $end === '') {
        return $langs->trans('DoliCalSubstitutePermanent');
    }
    if ($start !== '' && $end !== '') {
        return $langs->trans('DoliCalSubstituteFromTo', $show($start), $show($end));
    }

    return $start !== '' ? $langs->trans('DoliCalSubstituteFrom', $show($start)) : $langs->trans('DoliCalSubstituteUntil', $show($end));
}
