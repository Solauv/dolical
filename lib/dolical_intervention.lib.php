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
 * \file    lib/dolical_intervention.lib.php
 * \ingroup dolical
 * \brief   Interventions : the service lines of the proposals, planned by dragging their blocks into the calendar. A line
 *          asks for one block per unit of quantity, as long as the service lasts ; a block may be cut in several ones.
 *          Placed, a block is a native event ; its row of llx_dolical_intervention ties it to its line. Several people
 *          may carry it out together : they are all in its event, the first one is its agenda.
 *
 *          A block may also take the date of an event already in the calendar : no other event is made, and that one
 *          stays in the calendar when the block leaves it.
 *
 *          The services planned are the ones whose card tells how long they last, in minutes, hours or days : a service
 *          without duration, or sold by the month or the year (a subscription), is not.
 */

require_once __DIR__ . '/dolical_event.lib.php';
require_once __DIR__ . '/dolical_series.lib.php';

/**
 * Smallest block, in minutes : the step of the grid of the calendar
 */
const DOLICAL_INTERVENTION_STEP = 15;

/**
 * Column kept of llx_dolical_intervention, 0 when the event was made for the block : the event was in the calendar
 * before the block, and what the block gave it, taken back when it leaves it (the link to the proposal, its third party,
 * its project)
 */
const DOLICAL_INTERVENTION_KEPT    = 1;
const DOLICAL_INTERVENTION_LINK    = 2;
const DOLICAL_INTERVENTION_SOC     = 4;
const DOLICAL_INTERVENTION_PROJECT = 8;

/**
 * Duration of the services that are planned, as the card of a product stores it : "30i", "7h", "0.5d" ; not "0h", "h"
 * nor "1m"
 */
const DOLICAL_INTERVENTION_DURATION_PATTERN = '^[0-9.]*[1-9][0-9.]*[ihd]$';

/**
 * Whether a service tells how long it lasts : without any, nothing is planned. Read once a page
 *
 * @return bool
 */
function dolical_intervention_services_exist(): bool
{
    global $db;

    static $exist = null;
    if ($exist === null) {
        $sql   = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'product WHERE fk_product_type = 1 AND entity IN (' . getEntity('product') . ')';
        $sql  .= ' AND ' . $db->regexpsql('duration', DOLICAL_INTERVENTION_DURATION_PATTERN, 1) . $db->plimit(1);
        $resql = $db->query($sql);
        $exist = $resql && $db->num_rows($resql) > 0;
    }

    return $exist;
}

/**
 * Whether the user plans interventions : a service tells its duration, and he reads the calendar and the proposals
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_intervention_available(User $user): bool
{
    return isModEnabled('dolical') && isModEnabled('propal') && empty($user->socid) && $user->hasRight('dolical', 'read')
        && $user->hasRight('agenda', 'myactions', 'read') && $user->hasRight('propal', 'lire') && dolical_intervention_services_exist();
}

/**
 * Length of a block whose length is not known : a date taken over from ReedCRM without any. Hidden setting
 * DOLICAL_INTERVENTION_DURATION, taken over from ReedCRM too
 *
 * @return int Minutes
 */
function dolical_intervention_default_minutes(): int
{
    return min(1440, max(DOLICAL_INTERVENTION_STEP, getDolGlobalInt('DOLICAL_INTERVENTION_DURATION', 60)));
}

/**
 * Length of one unit of a service, from the duration of its card ("30i", "7h", "2d") : a day is a working day. The
 * default length when it has none, or one that is no working time (a subscription of a year)
 *
 * @param  string $duration Duration of the product
 * @return int              Minutes
 */
function dolical_intervention_unit_minutes(string $duration): int
{
    $minutes = 0;
    if (preg_match('/^\s*([0-9.]+)\s*([ihd])\s*$/i', $duration, $matches)) {
        // A day of Dolibarr may be set to 24 hours : nobody works that long, it is a usual day of 7 hours
        $workday = intdiv(getDolGlobalInt('MAIN_DURATION_OF_WORKDAY', 7 * 3600), 60);
        $units   = ['i' => 1, 'h' => 60, 'd' => $workday >= 60 && $workday <= 720 ? $workday : 420];
        $minutes = (int) round((float) $matches[1] * $units[strtolower($matches[2])]);
    }

    return $minutes > 0 ? max(DOLICAL_INTERVENTION_STEP, $minutes) : dolical_intervention_default_minutes();
}

/**
 * Number of units of a line : a quantity of 2.5 asks for 3 interventions
 *
 * @param  float $qty Quantity of the line
 * @return int        At most 24 (hidden setting DOLICAL_INTERVENTION_MAX_PER_LINE)
 */
function dolical_intervention_units(float $qty): int
{
    // Rounded first : a 2.0000001 read from a float column asks for 2 interventions
    return max(0, min((int) ceil(round($qty, 6)), max(1, getDolGlobalInt('DOLICAL_INTERVENTION_MAX_PER_LINE', 24))));
}

/**
 * Name of a service line : its own, else the one of its product, else the beginning of its description
 *
 * @param  stdClass $line Row of llx_propaldet, with the label of its product
 * @return string         Plain text, never empty
 */
function dolical_intervention_line_label(stdClass $line): string
{
    global $langs;

    foreach ([$line->label, $line->product_label, $line->description] as $text) {
        $text = trim(strtok(trim(dol_string_nohtmltag((string) $text, 1)), "\n") ?: '');
        if ($text !== '') {
            return dol_trunc(dol_html_entity_decode($text, ENT_QUOTES | ENT_HTML5), 120, 'right', 'UTF-8', 1);
        }
    }

    return $langs->transnoentities('Service');
}

/**
 * Service lines of the proposals, read in one query
 *
 * @param  array $where Conditions added to the query, that start with ' AND '
 * @param  int   $limit Lines read at most
 * @return array        [id of the line => row]
 */
function dolical_intervention_read_lines(array $where, int $limit = 500): array
{
    global $db;

    $sql  = 'SELECT pd.rowid, pd.fk_propal, pd.fk_product, pd.product_type, pd.label, pd.description, pd.qty,';
    $sql .= ' prod.label as product_label, prod.duration as product_duration,';
    $sql .= ' p.ref, p.fk_soc, p.fk_projet, s.nom as socname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'propaldet as pd';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'propal as p ON p.rowid = pd.fk_propal';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'product as prod ON prod.rowid = pd.fk_product';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = p.fk_soc';
    $sql .= ' WHERE p.entity IN (' . getEntity('propal') . ')';
    $sql .= implode('', $where);
    $sql .= ' ORDER BY p.datep DESC, p.rowid DESC, pd.rang ASC, pd.rowid ASC';
    $sql .= $db->plimit($limit);

    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }
    $lines = [];
    while ($obj = $db->fetch_object($resql)) {
        $lines[(int) $obj->rowid] = $obj;
    }
    $db->free($resql);

    return $lines;
}

/**
 * Condition of the lines that are planned : a service with a quantity, whose product tells how long it lasts. Read on
 * the product joined by dolical_intervention_read_lines()
 *
 * @return string Starts with ' AND '
 */
function dolical_intervention_scope_sql(): string
{
    global $db;

    return ' AND pd.product_type = 1 AND pd.qty > 0 AND ' . $db->regexpsql('prod.duration', DOLICAL_INTERVENTION_DURATION_PATTERN, 1);
}

/**
 * Blocks of lines, as they are stored : placed when their event is still there, else to place
 *
 * @param  int[] $lineIds Lines
 * @return array          [id of the line => [['id', 'unit', 'minutes', 'eventId' => 0 when it is to place, 'start', 'end',
 *                        'allDay', 'ownerId', 'userIds' => people in its event, 'authorId', 'done', 'kept' => whether its
 *                        event was there before it, 'series' => whether it repeats, 'rich' => whether more than its slot
 *                        and its people would be lost]]]
 */
function dolical_intervention_rows(array $lineIds): array
{
    global $db;

    $lineIds = array_filter(array_map('intval', $lineIds));
    if (empty($lineIds)) {
        return [];
    }

    // The event read and not only its id : deleted from anywhere (agenda of Dolibarr, phone), its block is to place again.
    // Its people are given back with it when it is placed again, its contacts are not. All the columns of the block : kept
    // is missing until the module is enabled again, and the blocks must not look unplaced meanwhile
    $sql   = 'SELECT i.*, a.id as event_id, a.datep, a.datep2, a.percent,';
    $sql  .= ' a.fulldayevent, a.fk_user_action, a.fk_user_author, a.note, a.recurid, ca.code as type_code,';
    $sql  .= ' (SELECT COUNT(ar.rowid) FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as ar WHERE ar.fk_actioncomm = a.id AND ar.element_type <> 'user') as contacts";
    $sql  .= ' FROM ' . MAIN_DB_PREFIX . 'dolical_intervention as i';
    $sql  .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'actioncomm as a ON a.id = i.fk_actioncomm';
    $sql  .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as ca ON ca.id = a.fk_action';
    $sql  .= ' WHERE i.fk_propaldet IN (' . $db->sanitize(implode(',', $lineIds)) . ')';
    $sql  .= ' ORDER BY i.unit ASC, i.rowid ASC';
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }
    $rows = [];
    while ($obj = $db->fetch_object($resql)) {
        $rows[(int) $obj->fk_propaldet][] = [
            'id'      => (int) $obj->rowid,
            'unit'    => (int) $obj->unit,
            'minutes' => max(DOLICAL_INTERVENTION_STEP, (int) $obj->duration),
            'eventId' => (int) $obj->event_id,
            'start'   => $obj->event_id > 0 ? (int) $db->jdate($obj->datep) : 0,
            'end'     => $obj->event_id > 0 ? (int) $db->jdate($obj->datep2 ?: $obj->datep) : 0,
            'allDay'  => !empty($obj->fulldayevent),
            'ownerId' => (int) $obj->fk_user_action,
            'userIds' => [],
            'authorId' => (int) $obj->fk_user_author,
            'typeCode' => (string) $obj->type_code,
            'done'    => (int) $obj->percent === 100,
            'kept'    => !empty($obj->kept),
            'series'  => !empty($obj->recurid),
            'rich'    => empty($obj->kept) && ((int) $obj->percent === 100 || (int) $obj->contacts > 0 || trim((string) $obj->note) !== ''),
        ];
    }
    $db->free($resql);

    $eventIds = [];
    foreach ($rows as $lineRows) {
        $eventIds = array_merge($eventIds, array_column($lineRows, 'eventId'));
    }
    $people = dolical_intervention_people($eventIds);
    foreach ($rows as $lineId => $lineRows) {
        foreach ($lineRows as $index => $row) {
            $rows[$lineId][$index]['userIds'] = $people[$row['eventId']] ?? [];
        }
    }

    return $rows;
}

/**
 * People in events, in the order they were put in
 *
 * @param  int[] $eventIds Events
 * @return array           [id of the event => ids of the people]
 */
function dolical_intervention_people(array $eventIds): array
{
    global $db;

    $eventIds = array_filter(array_map('intval', $eventIds));
    if (empty($eventIds)) {
        return [];
    }

    $sql    = 'SELECT fk_actioncomm, fk_element FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources';
    $sql   .= " WHERE element_type = 'user' AND fk_element > 0 AND fk_actioncomm IN (" . $db->sanitize(implode(',', $eventIds)) . ') ORDER BY rowid';
    $resql  = $db->query($sql);
    $people = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $people[(int) $obj->fk_actioncomm][] = (int) $obj->fk_element;
    }

    return $people;
}

/**
 * The type of the events made for the blocks : the one of the interventions when the agenda uses the types, the generic
 * "Other" otherwise (what dolical_save_event() makes of any type then)
 *
 * @return string Code of the type
 */
function dolical_intervention_type(): string
{
    return getDolGlobalString('AGENDA_USE_EVENT_TYPE') ? 'AC_INT' : 'AC_OTH';
}

/**
 * People who carry out a block, its agenda first : a person, or a team agenda (negative key)
 *
 * @param  int   $agendaKey Agenda of the block
 * @param  array $row       Row of the block, from dolical_intervention_rows()
 * @return int[]
 */
function dolical_intervention_row_people(int $agendaKey, array $row): array
{
    return array_values(array_unique(array_filter(array_merge([$agendaKey], $row['userIds']))));
}

/**
 * People who carry out a block with the one of its agenda : the ones the user shows and may plan for
 *
 * @param  User  $user      Current user
 * @param  int   $agendaKey Agenda of the block : a person, or a team agenda (negative key)
 * @param  int[] $userIds   People asked for
 * @param  string|null $type Type of the event, the one of the blocks made when null
 * @return int[]            Each one once, the person of the agenda left out
 */
function dolical_intervention_others(User $user, int $agendaKey, array $userIds, ?string $type = null): array
{
    if (!dolical_access_others($user, 'plan')) {
        return [];
    }
    $type ??= dolical_intervention_type();
    $shown = dolical_get_calendar_users($user);

    return array_values(array_unique(array_filter(array_map('intval', $userIds), function ($userId) use ($user, $agendaKey, $shown, $type) {
        return $userId > 0 && $userId !== $agendaKey && isset($shown[$userId]) && dolical_access_can_plan($user, $userId, $type);
    })));
}

/**
 * Blocks of a line : the ones placed, and the ones to place, a unit nobody touched yet being one block
 *
 * @param  stdClass $line Row of dolical_intervention_read_lines()
 * @param  array    $rows Its rows, from dolical_intervention_rows()
 * @return array          ['placed' => rows placed, 'blocks' => [['piece' => id of the row or 0, 'unit', 'minutes', 'cut']]]
 */
function dolical_intervention_blocks(stdClass $line, array $rows): array
{
    $units  = dolical_intervention_units((float) $line->qty);
    $placed = array_values(array_filter($rows, function ($row) {
        return $row['eventId'] > 0;
    }));

    $byUnit = [];
    foreach ($rows as $row) {
        if ($row['eventId'] === 0 && $row['unit'] <= $units) {
            $byUnit[$row['unit']][] = $row;
        }
    }
    $known = array_flip(array_column($rows, 'unit'));

    $blocks = [];
    for ($unit = 1; $unit <= $units; $unit++) {
        foreach ($byUnit[$unit] ?? [] as $row) {
            $blocks[] = ['piece' => $row['id'], 'unit' => $unit, 'minutes' => $row['minutes'], 'cut' => count($byUnit[$unit]) > 1];
        }
        if (!isset($known[$unit])) {
            $blocks[] = ['piece' => 0, 'unit' => $unit, 'minutes' => dolical_intervention_unit_minutes((string) $line->product_duration), 'cut' => false];
        }
    }

    return ['placed' => $placed, 'blocks' => $blocks];
}

/**
 * Lines to plan, with their blocks : the ones of the proposals sent, signed or billed since the date of the setup, and
 * those of the proposal of the line asked for, whatever its status
 *
 * @param  User  $user   Current user
 * @param  int   $lineId Line planned from its proposal, 0 for none
 * @param  int[] $keep   Lines planned in the meantime : given even when they have nothing left to place
 * @return array         ['focus' => id of the proposal of the line, 0 for none, 'lines' => [['id', 'propalId', 'ref',
 *                       'label', 'soc', 'placed', 'total', 'blocks', 'events' => blocks placed [['id' => event, 'start',
 *                       'end', 'allDay', 'ownerId' => its agenda, 'people' => its agenda then the others, 'kept',
 *                       'series', 'rich', 'editable']]]]]
 */
function dolical_intervention_to_plan(User $user, int $lineId = 0, array $keep = []): array
{
    $result = ['focus' => 0, 'lines' => []];
    if (!dolical_intervention_available($user)) {
        return $result;
    }

    $scope = dolical_intervention_scope_sql();
    // Same restriction as the native lists for a user limited to his own customers
    if (!$user->hasRight('societe', 'client', 'voir')) {
        $scope .= ' AND EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux as sc WHERE sc.fk_soc = p.fk_soc AND sc.fk_user = ' . ((int) $user->id) . ')';
    }

    $focused = [];
    if ($lineId > 0) {
        $focused = dolical_intervention_read_lines([$scope, ' AND p.rowid = (SELECT fk_propal FROM ' . MAIN_DB_PREFIX . 'propaldet WHERE rowid = ' . $lineId . ')']);
        // The line asked for first : it is the one the user came to place
        if (isset($focused[$lineId])) {
            $focused         = [$lineId => $focused[$lineId]] + $focused;
            $result['focus'] = (int) $focused[$lineId]->fk_propal;
        } else {
            $focused = [];
        }
    }

    // Validated, signed or billed : a draft or a refused proposal has nothing to plan yet
    $where = [$scope, ' AND p.fk_statut IN (1, 2, 4)'];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', getDolGlobalString('DOLICAL_INTERVENTION_FROM'))) {
        $where[] = " AND p.datep >= '" . getDolGlobalString('DOLICAL_INTERVENTION_FROM') . "'";
    }
    $lines = $focused + dolical_intervention_read_lines($where);
    $rows  = dolical_intervention_rows(array_keys($lines));

    // The agenda of each block : a person, or a team agenda (negative key)
    $eventIds = [];
    foreach ($rows as $lineRows) {
        $eventIds = array_merge($eventIds, array_column($lineRows, 'eventId'));
    }
    $teams = array_map('dolical_agenda_key', dolical_events_agendas(array_filter($eventIds)));

    // The same rule as the calendar : mine when I own it or wrote it, else its agenda
    foreach ($lines as $id => $line) {
        $state = dolical_intervention_blocks($line, $rows[$id] ?? []);
        if (empty($state['blocks']) && !isset($focused[$id]) && !in_array($id, $keep, true)) {
            continue;
        }
        $result['lines'][] = [
            'id'       => $id,
            'propalId' => (int) $line->fk_propal,
            'ref'      => (string) $line->ref,
            'label'    => dolical_intervention_line_label($line),
            'soc'      => dol_html_entity_decode((string) $line->socname, ENT_QUOTES | ENT_HTML5),
            'placed'   => count($state['placed']),
            'total'    => count($state['placed']) + count($state['blocks']),
            'blocks'   => $state['blocks'],
            'events'   => array_map(function ($row) use ($user, $teams) {
                $agendaKey = $teams[$row['eventId']] ?? $row['ownerId'];
                return [
                    'id'       => $row['eventId'],
                    'start'    => $row['start'],
                    'end'      => max($row['start'], $row['end']),
                    'allDay'   => $row['allDay'],
                    'ownerId'  => $agendaKey,
                    'people'   => dolical_intervention_row_people($agendaKey, $row),
                    'kept'     => $row['kept'],
                    'series'   => $row['series'],
                    'rich'     => $row['rich'],
                    'editable' => dolical_access_can_plan($user, in_array((int) $user->id, [$row['ownerId'], $row['authorId']], true) ? (int) $user->id : (int) $agendaKey, $row['typeCode']),
                ];
            }, $state['placed']),
        ];
    }

    return $result;
}

/**
 * State of the lines of a proposal, for the buttons of its card : how many blocks are placed, and when
 *
 * @param  int   $propalId Proposal
 * @return array           [id of the line => ['placed', 'total', 'events' => blocks placed [['start', 'people' => the
 *                         people who carry it out]], the first one first]]
 */
function dolical_intervention_of_proposal(int $propalId): array
{
    $lines  = dolical_intervention_read_lines([dolical_intervention_scope_sql(), ' AND p.rowid = ' . $propalId]);
    $rows   = dolical_intervention_rows(array_keys($lines));
    $states = [];
    foreach ($lines as $id => $line) {
        $state  = dolical_intervention_blocks($line, $rows[$id] ?? []);
        $events = array_map(function ($row) {
            return ['start' => $row['start'], 'people' => dolical_intervention_row_people($row['ownerId'], $row)];
        }, $state['placed']);
        usort($events, function ($a, $b) {
            return $a['start'] <=> $b['start'];
        });
        $states[$id] = ['placed' => count($events), 'total' => count($events) + count($state['blocks']), 'events' => $events];
    }

    return $states;
}

/**
 * Among events, the ones that are blocks of an intervention
 *
 * @param  int[] $ids Events
 * @return array      [id of the event => whether it was in the calendar before its block]
 */
function dolical_events_interventions(array $ids): array
{
    global $db;

    $ids = array_filter(array_map('intval', $ids));
    if (empty($ids)) {
        return [];
    }

    $resql = $db->query('SELECT * FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE fk_actioncomm IN (' . $db->sanitize(implode(',', $ids)) . ')');
    $found = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $found[(int) $obj->fk_actioncomm] = !empty($obj->kept);
    }

    return $found;
}

/**
 * Row of the block placed at an event
 *
 * @param  int           $eventId Event
 * @return stdClass|null          Row of llx_dolical_intervention, null when the event is not a block
 */
function dolical_intervention_of_event(int $eventId): ?stdClass
{
    global $db;

    $resql = $db->query('SELECT * FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE fk_actioncomm = ' . $eventId);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ?: null;
}

/**
 * A line the user may plan : in the scope of the setup, of a proposal he may see, with the right to create events
 *
 * @param  User          $user   Current user
 * @param  int           $lineId Line
 * @return stdClass|null         Row of dolical_intervention_read_lines(), null when he may not
 */
function dolical_intervention_line(User $user, int $lineId): ?stdClass
{
    if ($lineId <= 0 || !dolical_intervention_available($user) || !dolical_can_create($user)) {
        return null;
    }
    $line = dolical_intervention_read_lines([dolical_intervention_scope_sql(), ' AND pd.rowid = ' . $lineId], 1)[$lineId] ?? null;

    return $line !== null && dolical_can_see_object($user, 'propal', (int) $line->fk_propal) ? $line : null;
}

/**
 * Lock a line and find a block to place on it : two people who place or cut the same block at once get it once. Called
 * inside a transaction
 *
 * @param  stdClass $line    Line
 * @param  int      $unit    Unit of the block
 * @param  int      $pieceId Row of the block, 0 for a unit nobody touched yet
 * @return int               Its minutes, 0 when it is not to place any more
 */
function dolical_intervention_lock_block(stdClass $line, int $unit, int $pieceId): int
{
    global $db;

    $lineId = (int) $line->rowid;
    $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'propaldet WHERE rowid = ' . $lineId . ' FOR UPDATE');
    foreach (dolical_intervention_blocks($line, dolical_intervention_rows([$lineId])[$lineId] ?? [])['blocks'] as $block) {
        if ($block['piece'] === $pieceId && $block['unit'] === $unit) {
            return $block['minutes'];
        }
    }

    return 0;
}

/**
 * Add a block to a line
 *
 * @param  stdClass $line    Line (rowid, fk_propal)
 * @param  int      $unit    Unit of the block
 * @param  int      $minutes Its length
 * @param  int      $eventId Its event, 0 when it is to place
 * @param  User     $user    Current user
 * @param  int      $kept    Column kept, 0 when the event was made for the block
 * @return bool
 */
function dolical_intervention_add_block(stdClass $line, int $unit, int $minutes, int $eventId, User $user, int $kept = 0): bool
{
    global $conf, $db;

    $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_intervention (entity, fk_propal, fk_propaldet, unit, duration, fk_actioncomm, date_creation, fk_user_creat' . ($kept > 0 ? ', kept' : '') . ')';
    $sql .= ' VALUES (' . ((int) $conf->entity) . ', ' . ((int) $line->fk_propal) . ', ' . ((int) $line->rowid) . ', ' . $unit . ', ' . $minutes . ', ' . ($eventId > 0 ? $eventId : 'NULL');
    $sql .= ", '" . $db->idate(dol_now()) . "', " . ((int) $user->id) . ($kept > 0 ? ', ' . $kept : '') . ')';

    return (bool) $db->query($sql);
}

/**
 * Tie a block to its event, its row made when it has none yet
 *
 * @param  stdClass $line    Line
 * @param  int      $unit    Unit of the block
 * @param  int      $pieceId Row of the block, 0 for a unit nobody touched yet
 * @param  int      $minutes Its length
 * @param  int      $eventId Its event
 * @param  User     $user    Current user
 * @param  int      $kept    Column kept, 0 when the event was made for the block
 * @return bool
 */
function dolical_intervention_attach(stdClass $line, int $unit, int $pieceId, int $minutes, int $eventId, User $user, int $kept = 0): bool
{
    global $db;

    if ($pieceId <= 0) {
        return dolical_intervention_add_block($line, $unit, $minutes, $eventId, $user, $kept);
    }

    // The event it was on may have been deleted from elsewhere : what was kept of it goes
    $resql  = $db->query('SELECT * FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid = ' . $pieceId);
    $row    = $resql ? $db->fetch_object($resql) : null;
    $change = $kept > 0 || !empty($row->kept) ? ', kept = ' . $kept : '';

    return (bool) $db->query('UPDATE ' . MAIN_DB_PREFIX . 'dolical_intervention SET duration = ' . $minutes . ', fk_actioncomm = ' . $eventId . $change . ' WHERE rowid = ' . $pieceId);
}

/**
 * Title of the event of a block : the reference of the proposal, first since the calendar cuts the long titles, then the
 * service. A draft has no lasting reference yet, it is left out
 *
 * @param  stdClass $line Line
 * @return string         Plain text
 */
function dolical_intervention_title(stdClass $line): string
{
    $label = dolical_intervention_line_label($line);

    return preg_match('/^\(?PROV/i', (string) $line->ref) ? $label : $line->ref . ' - ' . $label;
}

/**
 * Make the event of a block : the proposal and the service in title, with the third party and the project of the proposal, linked to it
 *
 * @param  stdClass $line      Line
 * @param  int      $start     Start
 * @param  int      $end       End
 * @param  bool     $allDay    Whether it lasts all day
 * @param  int      $agendaKey Agenda : a person, or a team agenda (negative key)
 * @param  User     $user      Current user
 * @param  array    $more      ['label', 'location', 'note', 'user_ids' => the other people], the ones that differ
 * @param  string   $error     Error, filled when it is refused
 * @return int                 Id of the event, 0 on error
 */
function dolical_intervention_create_event(stdClass $line, int $start, int $end, bool $allDay, int $agendaKey, User $user, array $more, string &$error): int
{
    global $db, $langs;

    $event = new ActionComm($db);
    $id    = dolical_save_event($event, [
        'label'       => (string) ($more['label'] ?? dolical_intervention_title($line)),
        'type_code'   => 'AC_INT',
        'fullday'     => $allDay,
        'start'       => $start,
        'end'         => $end,
        'location'    => (string) ($more['location'] ?? ''),
        'percent'     => 0,
        'busy'        => 1,
        'owner_id'    => $agendaKey,
        'user_ids'    => (array) ($more['user_ids'] ?? []),
        'socid'       => (int) $line->fk_soc,
        'contact_ids' => [],
        // A project the user may not see does not prevent him from planning
        'project_id'  => dolical_can_see_object($user, 'project', (int) $line->fk_projet) ? (int) $line->fk_projet : 0,
        'elements'    => ['propal:' . ((int) $line->fk_propal)],
        'note'        => (string) ($more['note'] ?? ''),
    ], $user);
    if ($id <= 0) {
        $error = $event->error ?: $langs->trans('Error');
    }

    return max(0, $id);
}

/**
 * Place a block in the calendar
 *
 * @param  User  $user    Current user
 * @param  int   $lineId  Line
 * @param  array $block   ['unit', 'piece'], from dolical_intervention_blocks()
 * @param  array $slot    ['start', 'end' => used for a whole day only, 'allday', 'user' => agenda, 'users' => the other
 *                        people who carry it out]
 * @return array          ['id' => event, 0 on error, 'error']
 */
function dolical_intervention_place(User $user, int $lineId, array $block, array $slot): array
{
    global $db, $langs;

    $line = dolical_intervention_line($user, $lineId);
    if ($line === null) {
        return ['id' => 0, 'error' => $langs->trans('NotEnoughPermissions')];
    }
    if ($slot['start'] <= 0) {
        return ['id' => 0, 'error' => 'BadDate'];
    }
    // In the agenda of someone else : one the user shows, with the right to write in it
    $agendaKey = (int) $slot['user'];
    if (!dolical_access_can_plan($user, $agendaKey, dolical_intervention_type()) || !isset((dolical_get_calendar_users($user) + dolical_team_agendas($user))[$agendaKey])) {
        $agendaKey = (int) $user->id;
    }
    $others = dolical_intervention_others($user, $agendaKey, (array) ($slot['users'] ?? []));

    $error = '';
    $db->begin();
    $minutes = dolical_intervention_lock_block($line, $block['unit'], $block['piece']);
    $eventId = 0;
    if ($minutes > 0) {
        $allDay  = !empty($slot['allday']);
        // The end of a whole day is the one of the browser, a day of a change of time lasts 23 or 25 hours
        $end     = $allDay ? max($slot['start'], min((int) $slot['end'], $slot['start'] + 25 * 3600)) : $slot['start'] + $minutes * 60;
        $eventId = dolical_intervention_create_event($line, $slot['start'], $end, $allDay, $agendaKey, $user, ['user_ids' => $others], $error);
        if ($eventId > 0 && !dolical_intervention_attach($line, $block['unit'], $block['piece'], $minutes, $eventId, $user)) {
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
            $eventId = 0;
        }
    } else {
        $error = $langs->trans('DoliCalInterventionGone');
    }
    if ($eventId <= 0) {
        $db->rollback();
        return ['id' => 0, 'error' => $error ?: $langs->trans('Error')];
    }
    $db->commit();

    return ['id' => $eventId, 'error' => ''];
}

/**
 * Place a block on an event already in the calendar : its date is the one of the intervention, no other event is made.
 * It keeps its title, its hours, its people and its description ; it gets the link to the proposal, and its third party
 * and its project when it has none. Shorter than the block, what it does not cover stays to place
 *
 * @param  ActionComm $event   Event, loaded by dolical_load_event() ; the caller checks the rights
 * @param  User       $user    Current user
 * @param  int        $lineId  Line
 * @param  array      $block   ['unit', 'piece'], from dolical_intervention_blocks()
 * @param  bool       $stretch Whether a shorter event is made as long as the block, rather than cutting the block
 * @return array               ['id' => event, 0 on error, 'rest' => block left to place, 0 for none, 'error']
 */
function dolical_intervention_fit(ActionComm $event, User $user, int $lineId, array $block, bool $stretch): array
{
    global $db, $langs;

    $line = dolical_intervention_line($user, $lineId);
    if ($line === null) {
        return ['id' => 0, 'rest' => 0, 'error' => $langs->trans('NotEnoughPermissions')];
    }
    // A trace or a reminder without duration is no date to come
    $allDay = !empty($event->fulldayevent);
    $length = intdiv(max(0, (int) $event->datef - (int) $event->datep), 60);
    if ($event->type === 'systemauto' || (!$allDay && $length < DOLICAL_INTERVENTION_STEP)) {
        return ['id' => 0, 'rest' => 0, 'error' => $langs->trans('DoliCalPlanFitRefused')];
    }

    $error  = '';
    $restId = 0;
    $db->begin();
    $minutes = dolical_intervention_lock_block($line, $block['unit'], $block['piece']);
    if ($minutes <= 0) {
        $error = $langs->trans('DoliCalInterventionGone');
    } elseif (dolical_intervention_of_event((int) $event->id) !== null) {
        $error = $langs->trans('DoliCalPlanFitTaken');
    } else {
        // A whole day takes the block whole, as a longer event does. Less than a step left over is nothing to place
        $stretch = $stretch && !$allDay && $length < $minutes;
        $left    = $allDay || $stretch || $minutes - $length < DOLICAL_INTERVENTION_STEP ? 0 : $minutes - $length;
        $kept    = dolical_intervention_give($event, $line, $stretch ? (int) $event->datep + $minutes * 60 : 0, $user);
        $done    = $kept > 0 && dolical_intervention_attach($line, $block['unit'], $block['piece'], $minutes - $left, (int) $event->id, $user, $kept);
        if ($done && $left > 0) {
            $done   = dolical_intervention_add_block($line, $block['unit'], $left, 0, $user);
            $restId = $done ? (int) $db->last_insert_id(MAIN_DB_PREFIX . 'dolical_intervention') : 0;
        }
        if (!$done) {
            // The column is made when the module is enabled
            $error = $db->lasterrno() === 'DB_ERROR_NOSUCHFIELD' ? $langs->trans('DoliCalPlanFitEnable') : ($event->error ?: $langs->trans('Error'));
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror() . ' ' . $event->error, LOG_ERR);
        }
    }
    if ($error !== '') {
        $db->rollback();
        return ['id' => 0, 'rest' => 0, 'error' => $error];
    }
    $db->commit();

    return ['id' => (int) $event->id, 'rest' => $restId, 'error' => ''];
}

/**
 * Give an event what it lacks to be the one of a block : the link to the proposal, its third party, its project. Nothing
 * it has is replaced
 *
 * @param  ActionComm $event Event
 * @param  stdClass   $line  Line
 * @param  int        $end   New end, 0 to keep its own
 * @param  User       $user  Current user
 * @return int               Column kept of the block, 0 on error
 */
function dolical_intervention_give(ActionComm $event, stdClass $line, int $end, User $user): int
{
    $propalId = (int) $line->fk_propal;
    $kept     = DOLICAL_INTERVENTION_KEPT;
    $linked   = isset(dolical_get_event_links($event)['propal:' . $propalId]);
    $primary  = !$linked && empty($event->fk_element);

    $event->oldcopy = clone $event;
    if ($end > 0) {
        $event->datef = $end;
    }
    if ($event->socid <= 0 && $line->fk_soc > 0) {
        $event->socid = (int) $line->fk_soc;
        $kept        |= DOLICAL_INTERVENTION_SOC;
    }
    // The project of the proposal, for an event of the same third party ; one the user may not see is left out
    if ($event->fk_project <= 0 && $line->fk_projet > 0 && (int) $event->socid === (int) $line->fk_soc && dolical_can_see_object($user, 'project', (int) $line->fk_projet)) {
        $event->fk_project = (int) $line->fk_projet;
        $kept             |= DOLICAL_INTERVENTION_PROJECT;
    }
    if (!$linked) {
        $kept |= DOLICAL_INTERVENTION_LINK;
    }
    if ($primary) {
        $event->fk_element  = $propalId;
        $event->elementtype = dolical_element_to_actioncomm('propal');
    }

    // update() writes the contacts again without their answers
    $done = $event->update($user) > 0 && dolical_restore_contact_answers($event);
    if ($done && !$linked && !$primary) {
        $done = $event->add_object_linked('propal', $propalId) > 0;
    }

    return $done ? $kept : 0;
}

/**
 * Take back from an event what a block gave it, the block leaving it : the event stays in the calendar, as it was before.
 * What was changed on it since is left as it is
 *
 * @param  ActionComm $event Event, loaded by dolical_load_event()
 * @param  stdClass   $row   Row of the block
 * @param  int        $end   End to give back to an event that was stretched, 0 to keep its own
 * @param  User       $user  Current user
 * @return bool
 */
function dolical_intervention_take_back(ActionComm $event, stdClass $row, int $end, User $user): bool
{
    global $db;

    $kept   = (int) $row->kept;
    $link   = dolical_get_event_links($event)['propal:' . ((int) $row->fk_propal)] ?? null;
    $resql  = $db->query('SELECT fk_soc, fk_projet FROM ' . MAIN_DB_PREFIX . 'propal WHERE rowid = ' . ((int) $row->fk_propal));
    $propal = $resql ? $db->fetch_object($resql) : null;

    $event->oldcopy = clone $event;
    if ($end > $event->datep && $end < $event->datef && empty($event->fulldayevent)) {
        $event->datef = $end;
    }
    if (($kept & DOLICAL_INTERVENTION_PROJECT) && $propal && (int) $event->fk_project === (int) $propal->fk_projet) {
        $event->fk_project = 0;
    }
    if (($kept & DOLICAL_INTERVENTION_SOC) && $propal && (int) $event->socid === (int) $propal->fk_soc) {
        $event->socid = 0;
    }

    $done = $event->update($user) > 0 && dolical_restore_contact_answers($event);
    if ($done && ($kept & DOLICAL_INTERVENTION_LINK) && $link !== null) {
        // update() does not empty the native link
        $done = $link['primary']
            ? (bool) $db->query('UPDATE ' . MAIN_DB_PREFIX . 'actioncomm SET fk_element = NULL, elementtype = NULL WHERE id = ' . ((int) $event->id))
            : $event->deleteObjectLinked(null, '', null, '', $link['linkid']) > 0;
    }

    return $done;
}

/**
 * Move a block placed and change the people who carry it out : the first one is its agenda, a person or a team agenda
 * (negative key), the others are in its event with him. The ones who stay keep their answer
 *
 * @param  ActionComm $event  Event, loaded by dolical_load_event() ; the caller checks the rights
 * @param  int        $start  New start
 * @param  int        $end    New end
 * @param  bool       $allDay Whether it lasts all day
 * @param  int[]      $people Agenda first, then the other people
 * @param  User       $user   Current user
 * @return string             Error, '' when done
 */
function dolical_intervention_move(ActionComm $event, int $start, int $end, bool $allDay, array $people, User $user): string
{
    global $db, $langs;

    require_once __DIR__ . '/dolical_reminder.lib.php';

    $agendaKey = (int) ($people[0] ?? 0);
    if (dolical_intervention_of_event((int) $event->id) === null || $start <= 0) {
        return $langs->trans('DoliCalInterventionGone');
    }
    if (!dolical_access_others($user, 'plan') || !dolical_access_can_plan($user, $agendaKey, (string) $event->type_code)
        || !isset((dolical_get_calendar_users($user) + dolical_team_agendas($user))[$agendaKey])) {
        return $langs->trans('NotEnoughPermissions');
    }
    $others   = dolical_intervention_others($user, $agendaKey, array_slice($people, 1), (string) $event->type_code);
    $agendaId = dolical_event_agenda((int) $event->id);
    $current  = $agendaId > 0 ? dolical_agenda_key($agendaId) : (int) $event->userownerid;
    $switch   = $agendaKey !== $current;
    // The people already there whom the user does not plan for stay : only the ones added are filtered
    $staying  = array_values(array_filter(array_map('intval', array_keys($event->userassigned)), function ($userId) use ($user, $current, $agendaKey, $event) {
        return $userId > 0 && $userId !== $current && $userId !== $agendaKey && !dolical_access_can_plan($user, $userId, (string) $event->type_code);
    }));
    $others   = array_values(array_unique(array_merge($others, $staying)));

    $db->begin();
    // The agenda first : its owner, or its team agenda, as when it is dropped in another column of the calendar
    $done = dolical_move_event($event, $start, $end, $allDay, $switch ? $current : 0, $switch ? $agendaKey : 0, $user) > 0;
    if ($done) {
        $assigned = [];
        foreach (array_merge($event->userownerid > 0 ? [(int) $event->userownerid] : [], $others) as $userId) {
            $values            = is_array($event->userassigned[$userId] ?? null) ? $event->userassigned[$userId] : [];
            $assigned[$userId] = [
                'id'            => $userId,
                'mandatory'     => (int) ($values['mandatory'] ?? 0),
                'answer_status' => (int) ($values['answer_status'] ?? 0),
                'transparency'  => (int) ($values['transparency'] ?? $event->transparency),
            ];
        }
        if (array_keys($assigned) !== array_map('intval', array_keys($event->userassigned))) {
            $event->oldcopy      = clone $event;
            $event->userassigned = $assigned;
            $done                = $event->update($user) > 0;
        }
    }
    if (!$done) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror() . ' ' . $event->error, LOG_ERR);
        $db->rollback();
        return $event->error ?: $langs->trans('Error');
    }
    $db->commit();
    // The reminders go with the event
    dolical_shift_reminders($event);

    return '';
}

/**
 * Lengths of the parts of a block cut in equal ones, on the grid of the calendar : the first ones take what is left over
 *
 * @param  int   $minutes Block
 * @param  int   $parts   Parts wanted
 * @return int[]          Minutes of each part, empty when the block is too short
 */
function dolical_intervention_cut_lengths(int $minutes, int $parts): array
{
    $steps = intdiv($minutes, DOLICAL_INTERVENTION_STEP);
    if ($parts < 2 || $parts > 24 || $steps < $parts) {
        return [];
    }
    $lengths = [];
    for ($i = 0; $i < $parts; $i++) {
        $lengths[] = (intdiv($steps, $parts) + ($i < $steps % $parts ? 1 : 0)) * DOLICAL_INTERVENTION_STEP;
    }
    // The minutes that do not fill a step stay in the last part
    $lengths[$parts - 1] += $minutes - array_sum($lengths);

    return $lengths;
}

/**
 * Cut a block to place in several ones
 *
 * @param  User   $user   Current user
 * @param  int    $lineId Line
 * @param  array  $block  ['unit', 'piece']
 * @param  int    $parts  Number of blocks
 * @return string         Error, '' when done
 */
function dolical_intervention_cut(User $user, int $lineId, array $block, int $parts): string
{
    global $db, $langs;

    $line = dolical_intervention_line($user, $lineId);
    if ($line === null) {
        return $langs->trans('NotEnoughPermissions');
    }

    $db->begin();
    $minutes = dolical_intervention_lock_block($line, $block['unit'], $block['piece']);
    $lengths = dolical_intervention_cut_lengths($minutes, $parts);
    $done    = !empty($lengths);
    if ($done && $block['piece'] > 0) {
        $done = (bool) $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid = ' . ((int) $block['piece']));
    }
    foreach ($done ? $lengths : [] as $length) {
        $done = $done && dolical_intervention_add_block($line, $block['unit'], $length, 0, $user);
    }
    if (!$done) {
        $db->rollback();
        return $minutes > 0 ? $langs->trans('DoliCalInterventionTooShort') : $langs->trans('DoliCalInterventionGone');
    }
    $db->commit();

    return '';
}

/**
 * Put the blocks to place of a unit together again
 *
 * @param  User   $user   Current user
 * @param  int    $lineId Line
 * @param  int    $unit   Unit
 * @return string         Error, '' when done
 */
function dolical_intervention_join(User $user, int $lineId, int $unit): string
{
    global $db, $langs;

    $line = dolical_intervention_line($user, $lineId);
    if ($line === null) {
        return $langs->trans('NotEnoughPermissions');
    }

    $db->begin();
    $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'propaldet WHERE rowid = ' . $lineId . ' FOR UPDATE');
    $rows   = array_filter(dolical_intervention_rows([$lineId])[$lineId] ?? [], function ($row) use ($unit) {
        return $row['unit'] === $unit;
    });
    $pieces = array_filter($rows, function ($row) {
        return $row['eventId'] === 0;
    });
    $done = count($pieces) > 1;
    if ($done) {
        $ids  = array_column($pieces, 'id');
        $done = (bool) $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid IN (' . $db->sanitize(implode(',', $ids)) . ')');
        // Nothing of the unit is placed : it is whole again, without any row
        if ($done && count($pieces) < count($rows)) {
            $done = dolical_intervention_add_block($line, $unit, array_sum(array_column($pieces, 'minutes')), 0, $user);
        }
    }
    if (!$done) {
        $db->rollback();
        return $langs->trans('DoliCalInterventionGone');
    }
    $db->commit();

    return '';
}

/**
 * Cut a block already placed : its event ends at the cut, a second one takes what follows, with the same people, documents
 * and description
 *
 * @param  ActionComm $event Event, loaded by dolical_load_event() ; the caller checks the rights
 * @param  int        $at    Time of the cut, the middle of the event when it is not inside it
 * @param  User       $user  Current user
 * @return array             ['id' => second event, 0 on error, 'error']
 */
function dolical_intervention_cut_event(ActionComm $event, int $at, User $user): array
{
    global $db, $langs;

    $row   = dolical_intervention_of_event((int) $event->id);
    $start = (int) $event->datep;
    $end   = (int) $event->datef;
    $step  = DOLICAL_INTERVENTION_STEP * 60;
    if ($row === null || !empty($event->recurid)) {
        return ['id' => 0, 'error' => $langs->trans('NotEnoughPermissions')];
    }
    if (!empty($event->fulldayevent) || $end - $start < 2 * $step) {
        return ['id' => 0, 'error' => $langs->trans('DoliCalInterventionTooShort')];
    }
    if ($at <= $start || $at >= $end) {
        $at = intdiv($start + $end, 2);
    }
    $cut = $start + (int) round(($at - $start) / $step) * $step;
    $cut = max($start + $step, min($end - $step, $cut));

    $db->begin();
    $eventId = (int) (dolical_create_occurrences($event, [[$cut, $end]], $user)[0] ?? 0);
    $done    = $eventId > 0 && dolical_move_event($event, $start, $cut, false, 0, 0, $user) > 0;
    if ($done) {
        $line = (object) ['rowid' => (int) $row->fk_propaldet, 'fk_propal' => (int) $row->fk_propal];
        $done = $db->query('UPDATE ' . MAIN_DB_PREFIX . 'dolical_intervention SET duration = ' . intdiv($cut - $start, 60) . ' WHERE rowid = ' . ((int) $row->rowid))
            && dolical_intervention_add_block($line, (int) $row->unit, intdiv($end - $cut, 60), $eventId, $user);
    }
    if (!$done) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror() . ' ' . $event->error, LOG_ERR);
        $db->rollback();
        return ['id' => 0, 'error' => $event->error ?: $langs->trans('Error')];
    }
    $db->commit();

    return ['id' => $eventId, 'error' => ''];
}

/**
 * Undo the cut of a block placed : the second part, which follows the first one, goes back in it
 *
 * @param  ActionComm $event First part, loaded by dolical_load_event() ; the caller checks the rights
 * @param  ActionComm $other Second part
 * @param  User       $user  Current user
 * @return string            Error, '' when done
 */
function dolical_intervention_uncut(ActionComm $event, ActionComm $other, User $user): string
{
    global $db, $langs;

    $row  = dolical_intervention_of_event((int) $event->id);
    $next = dolical_intervention_of_event((int) $other->id);
    if ($row === null || $next === null || (int) $row->fk_propaldet !== (int) $next->fk_propaldet || (int) $row->unit !== (int) $next->unit
        || !empty($next->kept) || (int) $event->datef !== (int) $other->datep) {
        return $langs->trans('DoliCalInterventionGone');
    }

    $db->begin();
    $done = dolical_move_event($event, (int) $event->datep, (int) $other->datef, false, 0, 0, $user) > 0
        && $db->query('UPDATE ' . MAIN_DB_PREFIX . 'dolical_intervention SET duration = ' . ((int) $row->duration + (int) $next->duration) . ' WHERE rowid = ' . ((int) $row->rowid))
        && $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid = ' . ((int) $next->rowid))
        && dolical_delete_event_series($other, 'one', $user)['success'];
    if (!$done) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror() . ' ' . $event->error, LOG_ERR);
        $db->rollback();
        return $event->error ?: $langs->trans('Error');
    }
    $db->commit();

    return '';
}

/**
 * Take a block out of the calendar : its event is deleted, the block is to place again, as long as the event was. An
 * event that was there before the block stays, without it
 *
 * @param  ActionComm $event  Event, loaded by dolical_load_event() ; the caller checks the rights
 * @param  User       $user   Current user
 * @param  int        $end    Undone at once : end to give back to an event that was stretched, 0 to keep its own
 * @param  int        $restId Undone at once : block left to place by dolical_intervention_fit(), put back in this one
 * @return array              ['success' => bool, 'error', 'cancelled' => people told by email, 'line', 'unit', 'piece' =>
 *                            its block, to place it again]
 */
function dolical_intervention_unplace(ActionComm $event, User $user, int $end = 0, int $restId = 0): array
{
    global $db, $langs;

    $row = dolical_intervention_of_event((int) $event->id);
    if ($row === null) {
        return ['success' => false, 'error' => $langs->trans('ErrorRecordNotFound'), 'cancelled' => 0];
    }
    $kept    = !empty($row->kept);
    $minutes = empty($event->fulldayevent) && !$kept ? intdiv((int) $event->datef - (int) $event->datep, 60) : (int) $row->duration;

    $db->begin();
    if ($kept && $restId > 0) {
        // Placed or cut meanwhile, it is left as it is
        $where = ' FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid = ' . $restId . ' AND fk_actioncomm IS NULL AND fk_propaldet = ' . ((int) $row->fk_propaldet) . ' AND unit = ' . ((int) $row->unit);
        $resql = $db->query('SELECT duration' . $where);
        $rest  = $resql ? $db->fetch_object($resql) : null;
        if ($rest && $db->query('DELETE' . $where)) {
            $minutes += (int) $rest->duration;
        }
    }
    $freed   = $db->query('UPDATE ' . MAIN_DB_PREFIX . 'dolical_intervention SET fk_actioncomm = NULL' . ($kept ? ', kept = 0' : '') . ', duration = ' . max(DOLICAL_INTERVENTION_STEP, $minutes) . ' WHERE rowid = ' . ((int) $row->rowid));
    $deleted = ['success' => false, 'errors' => [], 'cancelled' => 0];
    if ($freed && $kept) {
        $deleted['success'] = dolical_intervention_take_back($event, $row, $end, $user);
    } elseif ($freed) {
        $deleted = dolical_delete_event_series($event, 'one', $user);
    }
    if (!$deleted['success']) {
        $db->rollback();
        return ['success' => false, 'error' => implode(' ', $deleted['errors']) ?: $langs->trans('Error'), 'cancelled' => 0];
    }
    $db->commit();

    return [
        'success'   => true,
        'error'     => implode(' ', $deleted['errors']),
        'cancelled' => (int) $deleted['cancelled'],
        'line'      => (int) $row->fk_propaldet,
        'unit'      => (int) $row->unit,
        'piece'     => (int) $row->rowid,
    ];
}

/**
 * Plan a line at a date agreed elsewhere, for the other modules (an appointment noted in a follow-up) : the event given
 * is moved, else the first block of the line. The line may be out of the scope of the setup ; the module checks the rights
 *
 * @param  User  $user    Current user
 * @param  int   $lineId  Line of the proposal
 * @param  array $data    ['start' => date, 'minutes' => length, 'owner_id' => person, 'label', 'location', 'note']
 * @param  int   $eventId Event already made for it, 0 for none
 * @return int            Id of the event, < 0 on error
 */
function dolical_intervention_book(User $user, int $lineId, array $data, int $eventId = 0): int
{
    global $db;

    $line = dolical_intervention_read_lines([' AND pd.rowid = ' . $lineId], 1)[$lineId] ?? null;
    if ($line === null || empty($data['start'])) {
        return -1;
    }
    $minutes = max(DOLICAL_INTERVENTION_STEP, (int) ($data['minutes'] ?? 0));
    $owner   = (int) ($data['owner_id'] ?? 0) > 0 ? (int) $data['owner_id'] : (int) $user->id;

    // The block of the first unit : its event when it is placed already, whoever placed it
    $piece = null;
    foreach (dolical_intervention_rows([$lineId])[$lineId] ?? [] as $row) {
        if ($row['unit'] === 1 && ($piece === null || ($piece['eventId'] === 0 && $row['eventId'] > 0))) {
            $piece = $row;
        }
    }
    $eventId = $eventId > 0 ? $eventId : (int) ($piece['eventId'] ?? 0);

    $event = new ActionComm($db);
    if ($eventId > 0 && $event->fetch($eventId) > 0) {
        $event->oldcopy     = clone $event;
        $event->datep       = (int) $data['start'];
        $event->datef       = (int) $data['start'] + $minutes * 60;
        $event->location    = dol_trunc((string) ($data['location'] ?? $event->location), 128, 'right', 'UTF-8', 1);
        if ((int) $event->userownerid !== $owner) {
            unset($event->userassigned[$event->userownerid]);
            $event->userownerid  = $owner;
            $event->userassigned = [$owner => ['id' => $owner, 'mandatory' => 0, 'transparency' => 1]] + $event->userassigned;
        }
        if ($event->update($user) <= 0) {
            return -1;
        }
        dolical_shift_reminders($event);

        return (int) $event->id;
    }

    $error = '';
    $db->begin();
    $eventId = dolical_intervention_create_event($line, (int) $data['start'], (int) $data['start'] + $minutes * 60, false, $owner, $user, $data, $error);
    if ($eventId <= 0 || !dolical_intervention_attach($line, 1, (int) ($piece['id'] ?? 0), $minutes, $eventId, $user)) {
        dol_syslog(__FUNCTION__ . ' ' . $error . ' ' . $db->lasterror(), LOG_ERR);
        $db->rollback();
        return -1;
    }
    $db->commit();

    return $eventId;
}

/**
 * Dates of the blocks placed of lines, for the other modules : each block holds its share of its unit of quantity
 *
 * @param  int[] $lineIds Lines
 * @return array          [id of the line => [['start' => date, 'share' => part of one unit]]]
 */
function dolical_intervention_dates(array $lineIds): array
{
    $dates = [];
    foreach (dolical_intervention_rows($lineIds) as $lineId => $rows) {
        $units = [];
        foreach ($rows as $row) {
            $units[$row['unit']] = ($units[$row['unit']] ?? 0) + $row['minutes'];
        }
        foreach ($rows as $row) {
            if ($row['eventId'] > 0) {
                $dates[$lineId][] = ['start' => $row['start'], 'share' => $row['minutes'] / $units[$row['unit']]];
            }
        }
    }

    return $dates;
}

/**
 * Forget blocks whose line changed or is gone : the ones to come leave the calendar, the ones carried out stay in it, and
 * so do the events that were there before their block
 *
 * @param  string $where Condition on llx_dolical_intervention as i
 * @param  User   $user  Current user
 * @return void
 */
function dolical_intervention_forget(string $where, User $user): void
{
    global $db;

    $resql = $db->query('SELECT i.*, a.id as event_id, a.percent FROM ' . MAIN_DB_PREFIX . 'dolical_intervention as i LEFT JOIN ' . MAIN_DB_PREFIX . 'actioncomm as a ON a.id = i.fk_actioncomm WHERE ' . $where);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return;
    }
    $rows = [];
    while ($obj = $db->fetch_object($resql)) {
        $rows[] = $obj;
    }
    $db->free($resql);

    foreach ($rows as $obj) {
        $event = new ActionComm($db);
        if ($obj->event_id > 0 && (int) $obj->percent !== 100 && $event->fetch((int) $obj->event_id) > 0) {
            if (empty($obj->kept)) {
                dolical_delete_occurrence($event, $user);
            } else {
                dolical_event_load_agenda($event);
                dolical_intervention_take_back($event, $obj, 0, $user);
            }
        }
        $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_intervention WHERE rowid = ' . ((int) $obj->rowid));
    }
}

/**
 * Take over the intervention dates of ReedCRM, where they were planned before : its setup once, then every date not taken
 * over yet. The table of ReedCRM is only read (and told the events made here). Called when the module is enabled
 *
 * @param  User $user Current user
 * @return int        Number of dates taken over, < 0 on error
 */
function dolical_intervention_import_reedcrm(User $user): int
{
    global $conf, $db, $langs;

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';

    if (!getDolGlobalInt('DOLICAL_INTERVENTION_IMPORTED')) {
        // The tag of the services planned is not : here, the duration of a service tells it is planned
        $constants = [
            'REEDCRM_INTERVENTION_DATE_FROM'             => 'DOLICAL_INTERVENTION_FROM',
            'REEDCRM_INTERVENTION_DATE_DEFAULT_DURATION' => 'DOLICAL_INTERVENTION_DURATION',
            'REEDCRM_INTERVENTION_DATE_MAX_PER_LINE'     => 'DOLICAL_INTERVENTION_MAX_PER_LINE',
        ];
        foreach ($constants as $from => $to) {
            if (getDolGlobalString($from) !== '' && getDolGlobalString($to) === '') {
                dolibarr_set_const($db, $to, getDolGlobalString($from), 'chaine', 0, '', $conf->entity);
            }
        }
        dolibarr_set_const($db, 'DOLICAL_INTERVENTION_IMPORTED', 1, 'integer', 0, '', $conf->entity);
    }

    $source = MAIN_DB_PREFIX . 'reedcrm_intervention_date';
    if (empty($db->DDLListTables($db->database_name, $source))) {
        return 0;
    }
    $langs->load('dolical@dolical');

    $db->begin();

    // The dates without event (ReedCRM could be set not to make one) : they get theirs, else they would not be seen
    $sql   = 'SELECT i.rowid, i.date_intervention, i.duration, i.location, i.note, i.status, i.fk_user_intervenant, i.fk_user_creat, i.fk_element_line FROM ' . $source . ' as i';
    $sql  .= " WHERE i.element_type = 'propal' AND i.entity = " . ((int) $conf->entity) . ' AND i.date_intervention IS NOT NULL AND (i.fk_actioncomm IS NULL OR i.fk_actioncomm = 0)';
    $resql = $db->query($sql);
    $bare  = [];
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $bare[] = $obj;
    }
    foreach ($bare as $obj) {
        $lineId = (int) $obj->fk_element_line;
        $line   = dolical_intervention_read_lines([' AND pd.rowid = ' . $lineId], 1)[$lineId] ?? null;
        if ($line === null) {
            continue;
        }
        $start              = (int) $db->jdate($obj->date_intervention);
        $owner              = (int) ($obj->fk_user_intervenant ?: $obj->fk_user_creat);
        $event              = new ActionComm($db);
        $event->type_code   = 'AC_INT';
        $event->label       = dol_trunc(dolical_intervention_title($line), 128, 'right', 'UTF-8', 1);
        $event->datep       = $start;
        $event->datef       = $start + 60 * ($obj->duration > 0 ? (int) $obj->duration : dolical_intervention_default_minutes());
        $event->percentage  = (int) $obj->status === 2 ? 100 : 0;
        $event->transparency = 1;
        $event->location    = dol_trunc((string) $obj->location, 128, 'right', 'UTF-8', 1);
        $event->note_private = (string) $obj->note;
        $event->socid       = (int) $line->fk_soc;
        $event->fk_project  = (int) $line->fk_projet;
        $event->fk_element  = (int) $line->fk_propal;
        $event->elementtype = 'propal';
        $event->userownerid = $owner;
        $event->userassigned = [$owner => ['id' => $owner, 'mandatory' => 0, 'transparency' => 1]];
        $eventId            = $event->create($user);
        if ($eventId <= 0 || !$db->query('UPDATE ' . $source . ' SET fk_actioncomm = ' . ((int) $eventId) . ' WHERE rowid = ' . ((int) $obj->rowid))) {
            dol_syslog(__FUNCTION__ . ' ' . $event->error . ' ' . $db->lasterror(), LOG_ERR);
            $db->rollback();
            return -1;
        }
    }

    $sql   = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_intervention (entity, fk_propal, fk_propaldet, unit, duration, fk_actioncomm, date_creation, fk_user_creat)';
    $sql  .= ' SELECT i.entity, i.element_id, i.fk_element_line, i.position, CASE WHEN i.duration > 0 THEN i.duration ELSE 60 END, i.fk_actioncomm, i.date_creation, i.fk_user_creat';
    $sql  .= ' FROM ' . $source . ' as i INNER JOIN ' . MAIN_DB_PREFIX . 'actioncomm as a ON a.id = i.fk_actioncomm';
    $sql  .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'dolical_intervention as d ON d.fk_actioncomm = i.fk_actioncomm';
    $sql  .= " WHERE i.element_type = 'propal' AND d.rowid IS NULL";
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        $db->rollback();
        return -1;
    }
    $count = (int) $db->affected_rows($resql);
    $db->commit();

    return $count;
}
