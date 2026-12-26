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
 * \file    lib/dolical_time.lib.php
 * \ingroup dolical
 * \brief   Time of the meetings logged on the projects, as native time spent : on the project of the meeting, else on
 *          the project « Commercial follow-up » of its third party, made the first time it is needed. And what that time
 *          brings : hours against money, by third party and by project.
 */

require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
require_once DOL_DOCUMENT_ROOT . '/projet/class/task.class.php';
require_once __DIR__ . '/dolical.lib.php';

/**
 * Mark of the commercial project of a third party, in llx_projet.ref_ext
 */
const DOLICAL_TIME_COMMERCIAL = 'DOLICAL_COMMERCIAL';

/**
 * Whether the table of the module is there : it comes with the activation of the module, the files alone do not make it
 *
 * @return bool
 */
function dolical_time_installed(): bool
{
    global $db;

    static $installed = null;
    if ($installed === null) {
        $installed = !empty($db->DDLListTables($db->database_name, MAIN_DB_PREFIX . 'dolical_event_time'));
    }

    return $installed;
}

/**
 * Whether the time of the meetings can be logged by the user : the right Dolibarr asks to add time on a task
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_time_available(User $user): bool
{
    return isModEnabled('project') && !getDolGlobalInt('PROJECT_HIDE_TASKS') && $user->hasRight('projet', 'time') && dolical_time_installed();
}

/**
 * Whether ReedCRM gives the projects a commercial task (extra field commtask)
 *
 * @return bool
 */
function dolical_time_has_commtask(): bool
{
    global $db;

    static $found = null;
    if ($found === null) {
        $extrafields = new ExtraFields($db);
        $extrafields->fetch_name_optionals_label('projet');
        $found = isModEnabled('reedcrm') && isset($extrafields->attributes['projet']['label']['commtask']);
    }

    return $found;
}

/**
 * Length of a meeting : whole days count for the working day
 *
 * @param  ActionComm $event Event
 * @return int               Seconds, 0 when it has no length
 */
function dolical_time_event_seconds(ActionComm $event): int
{
    $start = (int) $event->datep;
    $end   = (int) ($event->datef ?: $event->datep);
    if ($event->fulldayevent) {
        require_once __DIR__ . '/dolical_intervention.lib.php';
        return max(1, (int) round(($end - $start) / 86400)) * dolical_intervention_unit_minutes('1d') * 60;
    }

    return max(0, $end - $start);
}

/**
 * Date the time of a meeting is logged at. The native screens read the time spent in the time zone of the server, the
 * agenda reads the meetings in the one of the user : the hour written is the one of the card, whatever the server
 *
 * @param  ActionComm $event Event
 * @return int               Date, in the time zone of the server
 */
function dolical_time_date(ActionComm $event): int
{
    require_once __DIR__ . '/dolical_invitation.lib.php';
    require_once __DIR__ . '/dolical_recurrence.lib.php';
    $local = dolical_local_date((int) $event->datep);

    return (int) dol_mktime((int) $local->format('G'), (int) $local->format('i'), 0, (int) $local->format('n'), (int) $local->format('j'), (int) $local->format('Y'));
}

/**
 * Users of a meeting whose time counts : the ones who did not decline
 *
 * @param  ActionComm $event Event, resources loaded
 * @return int[]             The owner first
 */
function dolical_time_people(ActionComm $event): array
{
    $ids = $event->userownerid > 0 ? [(int) $event->userownerid] : [];
    foreach ($event->userassigned as $userId => $assigned) {
        if ((int) ($assigned['answer_status'] ?? 0) !== -1) {
            $ids[] = (int) $userId;
        }
    }

    return array_values(array_unique(array_filter($ids)));
}

/**
 * Times logged for a meeting
 *
 * @param  int   $eventId Event
 * @return array          [user => {rowid : link, entity, timeId, seconds, eventStart, eventSeconds, taskId, taskLabel, projectId, invoiceId}]
 */
function dolical_time_rows(int $eventId): array
{
    global $db;

    if (!dolical_time_installed()) {
        return [];
    }

    $sql  = 'SELECT l.rowid, l.entity, l.fk_user, l.event_start, l.event_duration, et.rowid as time_id, et.element_duration, et.invoice_id, et.note, t.rowid as task_id, t.label as task_label, t.fk_projet';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'dolical_event_time as l';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "element_time as et ON et.rowid = l.fk_element_time AND et.elementtype = 'task'";
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.rowid = et.fk_element';
    $sql .= ' WHERE l.fk_actioncomm = ' . $eventId . ' ORDER BY l.rowid';

    $rows  = [];
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $rows[(int) $obj->fk_user] = [
            'rowid'        => (int) $obj->rowid,
            'entity'       => (int) $obj->entity,
            'timeId'       => (int) $obj->time_id,
            'seconds'      => (int) $obj->element_duration,
            'eventStart'   => (int) $db->jdate($obj->event_start),
            'eventSeconds' => (int) $obj->event_duration,
            'taskId'       => (int) $obj->task_id,
            'taskLabel'    => (string) $obj->task_label,
            'projectId'    => (int) $obj->fk_projet,
            'invoiceId'    => (int) $obj->invoice_id,
            'note'         => (string) $obj->note,
        ];
    }

    return $rows;
}

/**
 * Take over the times another module logged for the meeting : ReedCRM logs the duration of an event created done, on its
 * project and at its date. Linked to the meeting they are counted once, and follow it
 *
 * @param  ActionComm $event Event
 * @return void
 */
function dolical_time_adopt(ActionComm $event): void
{
    global $conf, $db;

    $people = dolical_time_people($event);
    if ($event->fk_project <= 0 || empty($people)) {
        return;
    }

    $sql  = 'SELECT et.rowid, et.fk_user FROM ' . MAIN_DB_PREFIX . 'element_time as et';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.rowid = et.fk_element AND t.fk_projet = ' . ((int) $event->fk_project);
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'dolical_event_time as l ON l.fk_element_time = et.rowid';
    $sql .= " WHERE et.elementtype = 'task' AND l.rowid IS NULL";
    $sql .= ' AND et.fk_user IN (' . $db->sanitize(implode(',', $people)) . ')';
    $sql .= " AND et.element_datehour IN ('" . $db->idate($event->datep) . "', '" . $db->idate(dolical_time_date($event)) . "')";

    $resql = $db->query($sql);
    $done  = dolical_time_rows((int) $event->id);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        if (!isset($done[(int) $obj->fk_user])) {
            $done[(int) $obj->fk_user] = true;
            dolical_time_link($event, (int) $obj->fk_user, (int) $obj->rowid, (int) $conf->entity);
        }
    }
}

/**
 * Remember which time is the one of a meeting, with the start and the length the meeting had then
 *
 * @param  ActionComm $event  Event
 * @param  int        $userId User
 * @param  int        $timeId Time spent
 * @param  int        $entity Entity
 * @return bool
 */
function dolical_time_link(ActionComm $event, int $userId, int $timeId, int $entity): bool
{
    global $db;

    $eventId = (int) $event->id;
    $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_event_time WHERE fk_actioncomm = ' . $eventId . ' AND fk_user = ' . $userId);
    $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'dolical_event_time (entity, fk_actioncomm, fk_user, fk_element_time, event_start, event_duration, date_creation)';
    $sql .= ' VALUES (' . $entity . ', ' . $eventId . ', ' . $userId . ', ' . $timeId . ", '" . $db->idate($event->datep) . "', " . dolical_time_event_seconds($event) . ", '" . $db->idate(dol_now()) . "')";

    return (bool) $db->query($sql);
}

/**
 * Task of the commercial follow-up of a project : the one of ReedCRM (extra field commtask) when it has one
 *
 * @param  Project $project Project, extra fields loaded
 * @return int              0 when there is none yet
 */
function dolical_time_commercial_task(Project $project): int
{
    global $db, $langs;

    $taskId = (int) ($project->array_options['options_commtask'] ?? 0);
    if ($taskId > 0) {
        return $taskId;
    }

    $sql   = 'SELECT MIN(rowid) as id FROM ' . MAIN_DB_PREFIX . 'projet_task WHERE fk_projet = ' . ((int) $project->id);
    $sql  .= " AND label = '" . $db->escape($langs->transnoentities('DoliCalTimeCommercial')) . "'";
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ? (int) $obj->id : 0;
}

/**
 * Commercial project of a third party, made when asked : outside the opportunities, its time can be billed
 *
 * @param  int      $socid  Third party
 * @param  User     $user   User that logs the time
 * @param  bool     $create Make it when there is none
 * @param  string   $error  Filled when it could not be made
 * @return Project|null
 */
function dolical_time_commercial_project(int $socid, User $user, bool $create, string &$error = ''): ?Project
{
    global $db, $langs;

    $sql     = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'projet WHERE fk_soc = ' . $socid . " AND ref_ext = '" . DOLICAL_TIME_COMMERCIAL . "'";
    $sql    .= ' AND fk_statut < 2 AND entity IN (' . getEntity('project') . ') ORDER BY rowid LIMIT 1';
    $resql   = $db->query($sql);
    $obj     = $resql ? $db->fetch_object($resql) : null;
    $project = new Project($db);
    if ($obj) {
        return $project->fetch((int) $obj->rowid) > 0 ? $project : null;
    }
    if (!$create) {
        return null;
    }

    $company = new Societe($db);
    if ($company->fetch($socid) <= 0) {
        $error = $langs->transnoentities('ErrorRecordNotFound');
        return null;
    }

    $numbering = getDolGlobalString('PROJECT_ADDON', 'mod_project_simple');
    require_once DOL_DOCUMENT_ROOT . '/core/modules/project/' . $numbering . '.php';
    $project->ref             = (new $numbering())->getNextValue($company, $project);
    $project->title           = $langs->transnoentities('DoliCalTimeCommercial') . ' - ' . $company->name;
    $project->socid           = $socid;
    $project->date_start      = dol_now();
    $project->public          = 1;
    $project->usage_task      = 1;
    $project->usage_bill_time = 1;
    $project->status          = Project::STATUS_DRAFT;
    if ($project->create($user) <= 0) {
        $error = $project->error;
        return null;
    }
    $db->query('UPDATE ' . MAIN_DB_PREFIX . "projet SET ref_ext = '" . DOLICAL_TIME_COMMERCIAL . "' WHERE rowid = " . ((int) $project->id));
    $project->add_contact($user->id, 'PROJECTLEADER', 'internal');
    $project->setValid($user);
    $project->fetch($project->id);

    return $project;
}

/**
 * Task of a project the time goes on, made when it has none
 *
 * @param  Project $project    Project
 * @param  bool    $commercial The commercial follow-up, else the interventions
 * @param  User    $user       User that logs the time
 * @param  string  $error      Filled when it could not be made
 * @return int                 Task, 0 on error
 */
function dolical_time_project_task(Project $project, bool $commercial, User $user, string &$error): int
{
    global $db, $langs;

    $label = $langs->transnoentities($commercial ? 'DoliCalTimeCommercial' : 'DoliCalTimeWork');
    if ($commercial) {
        $taskId = dolical_time_commercial_task($project);
    } else {
        $resql  = $db->query('SELECT MIN(rowid) as id FROM ' . MAIN_DB_PREFIX . 'projet_task WHERE fk_projet = ' . ((int) $project->id) . " AND label = '" . $db->escape($label) . "'");
        $obj    = $resql ? $db->fetch_object($resql) : null;
        $taskId = $obj ? (int) $obj->id : 0;
    }
    if ($taskId > 0) {
        return $taskId;
    }

    $task             = new Task($db);
    $task->fk_project = $project->id;
    $task->label      = $label;
    $task->date_c     = dol_now();
    $task->date_start = dol_now();
    $numbering        = getDolGlobalString('PROJECT_TASK_ADDON', 'mod_task_simple');
    require_once DOL_DOCUMENT_ROOT . '/core/modules/project/task/' . $numbering . '.php';
    $task->ref = (new $numbering())->getNextValue(null, $task);
    if ($task->create($user) <= 0) {
        $error = $task->error;
        return 0;
    }
    $task->add_contact($user->id, 'TASKEXECUTIVE', 'internal');

    // ReedCRM logs its own commercial time there too
    if ($commercial && dolical_time_has_commtask()) {
        $project->array_options['options_commtask'] = $task->id;
        $project->updateExtraField('commtask');
    }

    return (int) $task->id;
}

/**
 * Whether a meeting is work already sold : planned from a proposal, or linked to a signed one
 *
 * @param  ActionComm $event Event
 * @return bool
 */
function dolical_time_is_sold(ActionComm $event): bool
{
    global $db;

    require_once __DIR__ . '/dolical_event.lib.php';
    foreach (dolical_get_event_links($event) as $link) {
        if ($link['element'] === 'propal') {
            $resql = $db->query('SELECT fk_statut FROM ' . MAIN_DB_PREFIX . 'propal WHERE rowid = ' . ((int) $link['id']));
            $obj   = $resql ? $db->fetch_object($resql) : null;
            if ($obj && in_array((int) $obj->fk_statut, [2, 4], true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Where the time of a meeting can go, the best place chosen : its project when it has one, else the commercial project
 * of its third party
 *
 * @param  User  $user      Current user
 * @param  int   $socid     Third party
 * @param  int   $projectId Project of the meeting
 * @param  bool  $sold      Whether the meeting is work already sold
 * @param  int   $taskId    Task its time is already on
 * @return array            [{label, options : [{value, label, selected}]}]
 */
function dolical_time_places(User $user, int $socid, int $projectId, bool $sold, int $taskId = 0): array
{
    global $db, $langs;

    require_once __DIR__ . '/dolical_event.lib.php';
    $groups     = [];
    $commercial = $langs->transnoentities('DoliCalTimeCommercial');
    $work       = $langs->transnoentities('DoliCalTimeWork');
    $project    = new Project($db);

    if ($projectId > 0 && $project->fetch($projectId) > 0 && dolical_can_see_object($user, 'project', $projectId)) {
        $isCommercial = (string) $project->ref_ext === DOLICAL_TIME_COMMERCIAL;
        $socid        = $socid ?: (int) $project->socid;
        $commTask     = dolical_time_commercial_task($project);
        $path         = $project->title . ' › ';
        $options      = [['value' => 'project:' . $projectId . ':commercial', 'label' => $isCommercial ? $project->title : $path . $commercial, 'selected' => $taskId > 0 ? $taskId === $commTask : ($isCommercial || !$sold)]];
        $hasWork      = false;
        $sql          = 'SELECT rowid, ref, label FROM ' . MAIN_DB_PREFIX . 'projet_task WHERE fk_projet = ' . $projectId . ' AND rowid <> ' . $commTask . ' ORDER BY rowid DESC LIMIT 30';
        $resql        = $db->query($sql);
        while ($resql && ($obj = $db->fetch_object($resql))) {
            $isWork    = (string) $obj->label === $work;
            $hasWork   = $hasWork || $isWork;
            $options[] = ['value' => 'task:' . ((int) $obj->rowid), 'label' => $path . $obj->label, 'selected' => $taskId > 0 ? $taskId === (int) $obj->rowid : ($sold && $isWork)];
        }
        if (!$isCommercial && !$hasWork) {
            array_splice($options, 1, 0, [['value' => 'project:' . $projectId . ':work', 'label' => $path . $work, 'selected' => $taskId === 0 && $sold]]);
        }
        $groups[] = ['label' => $langs->transnoentities('Project') . ' ' . $project->ref, 'options' => $options];
        if ($isCommercial) {
            return $groups;
        }
    }

    $company = new Societe($db);
    if ($socid > 0 && $company->fetch($socid) > 0) {
        $groups[] = ['label' => $langs->transnoentities('DoliCalTimeNoProject'), 'options' => [['value' => 'company:' . $socid, 'label' => $commercial . ' - ' . $company->name, 'selected' => empty($groups)]]];
        if ($projectId <= 0) {
            $options = [];
            $sql     = 'SELECT rowid, ref, title FROM ' . MAIN_DB_PREFIX . 'projet WHERE fk_soc = ' . $socid . ' AND fk_statut = 1';
            $sql    .= " AND (ref_ext IS NULL OR ref_ext <> '" . DOLICAL_TIME_COMMERCIAL . "') AND entity IN (" . getEntity('project') . ') ORDER BY rowid DESC LIMIT 20';
            $resql   = $db->query($sql);
            while ($resql && ($obj = $db->fetch_object($resql))) {
                if (dolical_can_see_object($user, 'project', (int) $obj->rowid)) {
                    $options[] = ['value' => 'project:' . ((int) $obj->rowid) . ':commercial', 'label' => $obj->ref . ' - ' . $obj->title, 'selected' => false];
                }
            }
            if (!empty($options)) {
                $groups[] = ['label' => $langs->transnoentities('DoliCalTimeOpenProjects'), 'options' => $options];
            }
        }
    }

    return $groups;
}

/**
 * What the window of the report shows about the time
 *
 * @param  ActionComm $event Event, resources loaded
 * @param  User       $user  Current user
 * @return array|null        Null when the user logs no time, or the meeting has no length
 */
function dolical_time_form(ActionComm $event, User $user): ?array
{
    global $db, $langs;

    $length = dolical_time_event_seconds($event);
    if (!dolical_time_available($user) || $length <= 0 || (int) $event->datep > dol_now()) {
        return null;
    }

    dolical_time_adopt($event);
    $rows   = dolical_time_rows((int) $event->id);
    $first  = reset($rows);
    $people  = [];
    $canEdit = dolical_can_edit_event($user, $event);
    foreach (array_unique(array_merge(dolical_time_people($event), array_keys($rows))) as $userId) {
        $person = new User($db);
        if ($person->fetch($userId) > 0) {
            $name     = $person->getFullName($langs);
            $locked   = $canEdit && !dolical_time_may_set($event, (int) $userId, $user);
            $people[] = [
                'id'       => $userId,
                'name'     => $name,
                'initials' => dolical_initials($name),
                'color'    => dolical_user_color($userId, (string) $person->color),
                // Locked : a share lets the user change the meeting, not the time of this person
                'locked'   => $locked,
                'checked'  => !$locked && (empty($rows) || isset($rows[$userId])),
                'billed'   => !empty($rows[$userId]['invoiceId']),
            ];
        }
    }
    $seconds = $first ? $first['seconds'] : $length;

    $places  = dolical_time_places($user, (int) $event->socid, (int) ($first ? $first['projectId'] : $event->fk_project), dolical_time_is_sold($event), $first ? $first['taskId'] : 0);

    return [
        'logged'  => !empty($rows),
        // Ticked at first for the meeting of a client, not for a report corrected later whose time was not logged
        'checked' => !empty($rows) || (!empty($places) && dolical_get_report($event) === ''),
        'billed'  => count(array_filter(array_column($people, 'billed'))) === count($people),
        'hours'   => intdiv($seconds, 3600),
        'minutes' => intdiv($seconds % 3600, 60),
        'people'  => $people,
        'places'  => $places,
    ];
}

/**
 * Task chosen in the window, made when it is not there yet
 *
 * @param  string $place Value of dolical_time_places()
 * @param  User   $user  Current user
 * @param  string $error Filled when the place cannot be used
 * @return int           Task, 0 on error
 */
function dolical_time_resolve(string $place, User $user, string &$error): int
{
    global $db, $langs;

    require_once __DIR__ . '/dolical_event.lib.php';
    $project = new Project($db);
    if (preg_match('/^company:(\d+)$/', $place, $found) && dolical_can_see_object($user, 'societe', (int) $found[1])) {
        $made = dolical_time_commercial_project((int) $found[1], $user, true, $error);
        return $made !== null ? dolical_time_project_task($made, true, $user, $error) : 0;
    }
    if (preg_match('/^project:(\d+):(commercial|work)$/', $place, $found) && dolical_can_see_object($user, 'project', (int) $found[1]) && $project->fetch((int) $found[1]) > 0) {
        return dolical_time_project_task($project, $found[2] === 'commercial', $user, $error);
    }
    if (preg_match('/^task:(\d+)$/', $place, $found)) {
        $task = new Task($db);
        if ($task->fetch((int) $found[1]) > 0 && dolical_can_see_object($user, 'project', (int) $task->fk_project)) {
            return (int) $task->id;
        }
    }
    $error = $langs->transnoentities('DoliCalTimeNoPlace');

    return 0;
}

/**
 * Remove the time of a user from a meeting
 *
 * @param  array $row  Row of dolical_time_rows()
 * @param  User  $user Current user
 * @return bool
 */
function dolical_time_drop(array $row, User $user): bool
{
    global $db;

    $task = new Task($db);
    $task->fetchTimeSpent($row['timeId']);
    $task->fetch($row['taskId']);
    $task->timespent_id       = $row['timeId'];
    $task->timespent_duration = $row['seconds'];
    if ($task->delTimeSpent($user) < 0) {
        return false;
    }

    return (bool) $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'dolical_event_time WHERE rowid = ' . ((int) $row['rowid']));
}

/**
 * Add the time of a user for a meeting
 *
 * @param  ActionComm $event   Event
 * @param  int        $userId  User whose time it is
 * @param  int        $taskId  Task
 * @param  int        $seconds Time
 * @param  string     $note    Note of the time
 * @param  User       $user    Current user
 * @param  string     $error   Filled when it failed
 * @return bool
 */
function dolical_time_add(ActionComm $event, int $userId, int $taskId, int $seconds, string $note, User $user, string &$error): bool
{
    global $conf, $db;

    $task = new Task($db);
    if ($task->fetch($taskId) <= 0) {
        $error = $task->error;
        return false;
    }
    $task->timespent_duration   = $seconds;
    $task->timespent_date       = dolical_time_date($event);
    $task->timespent_datehour   = $task->timespent_date;
    $task->timespent_withhour   = $event->fulldayevent ? 0 : 1;
    $task->timespent_fk_user    = $userId;
    $task->timespent_fk_product = null;
    $task->timespent_note       = $note;
    $timeId = $task->addTimeSpent($user);
    if ($timeId <= 0) {
        $error = $task->error;
        return false;
    }

    return dolical_time_link($event, $userId, (int) $timeId, (int) $conf->entity);
}

/**
 * Whether the user logs or removes the time of someone in a meeting : his own always, the one of the others when he may
 * change the meeting, and he wrote it, owns it or may change the events of everyone ; else only for the people whose
 * agenda he plans in (a share of planning gives the meeting of an agenda, not the time of all its people)
 *
 * @param  ActionComm $event  Meeting, resources loaded
 * @param  int        $userId Person whose time it is
 * @param  User       $user   Current user
 * @return bool
 */
function dolical_time_may_set(ActionComm $event, int $userId, User $user): bool
{
    if ($userId === (int) $user->id) {
        return true;
    }
    if (!dolical_can_edit_event($user, $event)) {
        return false;
    }

    return dolical_access_all($user, 'plan') || $event->authorid == $user->id || $event->userownerid == $user->id || dolical_access_can_plan($user, $userId, (string) $event->type_code);
}

/**
 * Log the time of a meeting, for each of its people ; what is already billed stays as it is
 *
 * @param  ActionComm $event   Event, resources loaded
 * @param  string     $place   Value of dolical_time_places()
 * @param  int        $seconds Time of each one, 0 to remove it
 * @param  int[]      $userIds People whose time counts
 * @param  User       $user    Current user
 * @return string              Error message, empty on success
 */
function dolical_time_save(ActionComm $event, string $place, int $seconds, array $userIds, User $user): string
{
    global $db;

    $error  = '';
    $taskId = 0;
    $wanted = $seconds > 0 ? array_intersect($userIds, array_merge(dolical_time_people($event), array_keys(dolical_time_rows((int) $event->id)))) : [];

    $db->begin();
    if (!empty($wanted)) {
        $taskId = dolical_time_resolve($place, $user, $error);
        if ($taskId <= 0) {
            $db->rollback();
            return $error;
        }
    }

    // The time of the others : for whoever may change the meeting
    $wanted = array_filter($wanted, function ($userId) use ($event, $user) {
        return dolical_time_may_set($event, (int) $userId, $user);
    });
    foreach (dolical_time_rows((int) $event->id) as $userId => $row) {
        if (!dolical_time_may_set($event, (int) $userId, $user)) {
            continue;
        }
        // Billed, or already the time asked : it stays as it is, with its service and its note
        if ($row['invoiceId'] > 0 || ($row['taskId'] === $taskId && $row['seconds'] === $seconds && in_array($userId, $wanted, true))) {
            $wanted = array_diff($wanted, [$userId]);
        } elseif (!dolical_time_drop($row, $user)) {
            $db->rollback();
            return $db->lasterror();
        }
    }
    foreach ($wanted as $userId) {
        if (!dolical_time_add($event, (int) $userId, $taskId, $seconds, (string) $event->label, $user, $error)) {
            $db->rollback();
            return $error;
        }
    }

    // The meeting goes with its time : in the project, and with the third party chosen in the window
    if ($taskId > 0) {
        $task = new Task($db);
        $task->fetch($taskId);
        $project = new Project($db);
        $project->fetch((int) $task->fk_project);
        if ((int) $event->fk_project !== (int) $project->id || ((int) $event->socid <= 0 && $project->socid > 0)) {
            $event->oldcopy    = clone $event;
            $event->fk_project = (int) $project->id;
            $event->socid      = (int) ($event->socid ?: $project->socid);
            if ($event->update($user) < 0) {
                $db->rollback();
                return (string) $event->error;
            }
        }
    }
    $db->commit();

    return '';
}

/**
 * The time follows its meeting : moved, it moves ; made longer, it gets longer unless another duration was typed. When the
 * new date is refused (time too old for the settings of the projects), the time stays as it was
 *
 * @param  ActionComm $event Event changed
 * @param  User       $user  Current user
 * @return void
 */
function dolical_time_follow(ActionComm $event, User $user): void
{
    global $db;

    $length = dolical_time_event_seconds($event);
    foreach (dolical_time_rows((int) $event->id) as $userId => $row) {
        $moved = $row['eventStart'] !== (int) $event->datep;
        if ($row['invoiceId'] > 0 || $length <= 0 || (!$moved && $length === $row['eventSeconds'])) {
            continue;
        }
        // Changed in place : its service and its note stay, and a refusal leaves it whole
        $task = new Task($db);
        $task->fetchTimeSpent($row['timeId']);
        $task->fetch($row['taskId']);
        $task->timespent_old_duration = $row['seconds'];
        $task->timespent_duration     = $row['seconds'] === $row['eventSeconds'] ? $length : $row['seconds'];
        $task->timespent_date         = dolical_time_date($event);
        $task->timespent_datehour     = $task->timespent_date;
        $task->timespent_withhour     = $event->fulldayevent ? 0 : 1;
        if ($task->updateTimeSpent($user) > 0) {
            dolical_time_link($event, $userId, $row['timeId'], $row['entity']);
        } else {
            dol_syslog('dolical_time_follow event ' . ((int) $event->id) . ' user ' . $userId . ' : ' . $task->error, LOG_WARNING);
        }
    }
}

/**
 * The time goes with its meeting when it is deleted, except what is already billed
 *
 * @param  int  $eventId Event
 * @param  User $user    Current user
 * @return void
 */
function dolical_time_forget(int $eventId, User $user): void
{
    foreach (dolical_time_rows($eventId) as $row) {
        if ($row['invoiceId'] <= 0) {
            dolical_time_drop($row, $user);
        }
    }
}

/**
 * What the card of an event says about its time
 *
 * @param  ActionComm $event Event, resources loaded
 * @param  User       $user  Current user
 * @return array|null        {due : over and not logged, total, people, where, billed : reference of the invoice}
 */
function dolical_time_card(ActionComm $event, User $user): ?array
{
    global $db, $langs;

    if (!dolical_time_available($user) || $event->type === 'systemauto' || $event->percentage < 0 || dolical_time_event_seconds($event) <= 0) {
        return null;
    }
    dolical_time_adopt($event);
    $rows = dolical_time_rows((int) $event->id);
    if (empty($rows)) {
        return (int) ($event->datef ?: $event->datep) < dol_now() ? ['due' => true] : null;
    }

    $first   = reset($rows);
    $project = new Project($db);
    $project->fetch($first['projectId']);
    $billed = '';
    if ($first['invoiceId'] > 0) {
        require_once DOL_DOCUMENT_ROOT . '/compta/facture/class/facture.class.php';
        $invoice = new Facture($db);
        $billed  = $invoice->fetch($first['invoiceId']) > 0 ? $invoice->getNomUrl(0) : '';
    }
    $total = (int) array_sum(array_column($rows, 'seconds'));

    return [
        'due'    => false,
        'total'  => dolical_format_duration($total),
        'people' => count($rows) > 1 ? $langs->transnoentities('DoliCalTimeEach', count($rows), dolical_format_duration($first['seconds'])) : '',
        'task'   => $first['taskLabel'],
        'where'  => $project->getNomUrl(0, '', 1),
        'billed' => $billed,
    ];
}

/**
 * Whether the user may see the money of everyone : the projects, the invoices and the third parties of all
 *
 * @param  User $user Current user
 * @return bool
 */
function dolical_time_can_see_money(User $user): bool
{
    return isModEnabled('project') && isModEnabled('invoice') && empty($user->socid)
        && $user->hasRight('projet', 'all', 'lire') && $user->hasRight('facture', 'lire') && $user->hasRight('societe', 'client', 'voir');
}

/**
 * Hours against money, by third party and by project
 *
 * @param  int   $from Start of the period, 0 for everything
 * @param  int   $to   End of the period, 0 for everything
 * @return array       [{id, name, seconds, commercial, sold, billed, projects : [{id, ref, title, ...same figures}]}], the
 *                     ones that took the most time first
 */
function dolical_time_money(int $from, int $to): array
{
    global $db;

    require_once __DIR__ . '/dolical_intervention.lib.php';
    $empty     = ['seconds' => 0, 'commercial' => 0, 'sold' => 0, 'billed' => 0.0];
    $companies = [];
    $projects  = [];
    $add       = function (stdClass $obj, string $field, float $value) use (&$companies, &$projects, $empty): void {
        $socid     = (int) $obj->socid;
        $projectId = (int) $obj->project_id;
        if (!isset($companies[$socid])) {
            $companies[$socid] = ['id' => $socid, 'name' => (string) $obj->soc_name, 'projects' => []] + $empty;
        }
        if (!isset($projects[$socid][$projectId])) {
            $projects[$socid][$projectId] = ['id' => $projectId, 'ref' => (string) $obj->ref, 'title' => (string) $obj->title, 'isCommercial' => (string) $obj->ref_ext === DOLICAL_TIME_COMMERCIAL] + $empty;
        }
        $companies[$socid][$field]            += $value;
        $projects[$socid][$projectId][$field] += $value;
    };
    $period = function (string $field) use ($db, $from, $to): string {
        return ($from > 0 ? ' AND ' . $field . " >= '" . $db->idate($from) . "'" : '') . ($to > 0 ? ' AND ' . $field . " <= '" . $db->idate($to) . "'" : '');
    };
    $columns = 'p.rowid as project_id, p.ref, p.title, p.ref_ext';

    // Time spent, the commercial one apart : the commercial projects, and the commercial task of the others
    $withTask = dolical_time_has_commtask();
    $sql      = 'SELECT p.fk_soc as socid, s.nom as soc_name, ' . $columns . ', t.rowid as task_id, t.label, ' . ($withTask ? 'pe.commtask' : '0') . ' as commtask, SUM(et.element_duration) as seconds';
    $sql     .= ' FROM ' . MAIN_DB_PREFIX . 'element_time as et';
    $sql     .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet_task as t ON t.rowid = et.fk_element';
    $sql     .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = t.fk_projet';
    $sql     .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = p.fk_soc';
    $sql     .= $withTask ? ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet_extrafields as pe ON pe.fk_object = p.rowid' : '';
    $sql     .= " WHERE et.elementtype = 'task' AND p.entity IN (" . getEntity('project') . ')' . $period('et.element_date');
    $sql     .= ' GROUP BY p.fk_soc, s.nom, p.rowid, p.ref, p.title, p.ref_ext, t.rowid, t.label' . ($withTask ? ', pe.commtask' : '');
    $resql    = $db->query($sql);
    $label    = $GLOBALS['langs']->transnoentities('DoliCalTimeCommercial');
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $add($obj, 'seconds', (float) $obj->seconds);
        if ((string) $obj->ref_ext === DOLICAL_TIME_COMMERCIAL || (int) $obj->commtask === (int) $obj->task_id || (string) $obj->label === $label) {
            $add($obj, 'commercial', (float) $obj->seconds);
        }
    }

    // Time sold : the services of the signed proposals, their quantity by the duration of their card
    $signed = 'COALESCE(pr.date_signature, pr.date_cloture, pr.datep)';
    $sql    = 'SELECT pr.fk_soc as socid, s.nom as soc_name, ' . $columns . ', pd.qty, prod.duration';
    $sql   .= ' FROM ' . MAIN_DB_PREFIX . 'propal as pr';
    $sql   .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'propaldet as pd ON pd.fk_propal = pr.rowid';
    $sql   .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'product as prod ON prod.rowid = pd.fk_product';
    $sql   .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = pr.fk_soc';
    $sql   .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = pr.fk_projet';
    $sql   .= ' WHERE pr.fk_statut IN (2, 4) AND pr.entity IN (' . getEntity('propal') . ')' . dolical_intervention_scope_sql() . $period($signed);
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $add($obj, 'sold', (float) $obj->qty * dolical_intervention_unit_minutes((string) $obj->duration) * 60);
    }

    // Money billed, without tax. The final invoice already takes its deposits off, unless they are mere payments
    $types  = getDolGlobalString('FACTURE_DEPOSITS_ARE_JUST_PAYMENTS') ? '0,1,2,5' : '0,1,2,3,5';
    $sql    = 'SELECT f.fk_soc as socid, s.nom as soc_name, ' . $columns . ', SUM(f.total_ht) as billed';
    $sql   .= ' FROM ' . MAIN_DB_PREFIX . 'facture as f';
    $sql   .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = f.fk_soc';
    $sql   .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = f.fk_projet';
    $sql   .= ' WHERE f.fk_statut IN (1, 2) AND f.type IN (' . $types . ') AND f.entity IN (' . getEntity('invoice') . ')' . $period('f.datef');
    $sql   .= ' GROUP BY f.fk_soc, s.nom, p.rowid, p.ref, p.title, p.ref_ext';
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $add($obj, 'billed', (float) $obj->billed);
    }

    // The time without third party closes the list : it brings no money
    $byTime = function (array $a, array $b): int {
        return [isset($b['name']) && $b['id'] > 0, $b['seconds'], $b['billed']] <=> [isset($a['name']) && $a['id'] > 0, $a['seconds'], $a['billed']];
    };
    foreach ($companies as $socid => $company) {
        $companies[$socid]['projects'] = array_values($projects[$socid]);
        usort($companies[$socid]['projects'], $byTime);
    }
    usort($companies, $byTime);

    return $companies;
}

/**
 * Meetings of a user that are over, linked to a third party or a project, without time
 *
 * @param  User  $user  User
 * @param  int   $days  How far back
 * @param  int   $limit Number of meetings
 * @return array        [{id, label, start, seconds, company, project}], the last one first
 */
function dolical_time_missing(User $user, int $days = 30, int $limit = 6): array
{
    global $db;

    $sql  = 'SELECT DISTINCT a.id, a.label, a.datep, a.datep2, s.nom as company, p.ref as project';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as c ON c.id = a.fk_action';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "actioncomm_resources as r ON r.fk_actioncomm = a.id AND r.element_type = 'user' AND r.fk_element = " . ((int) $user->id);
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = a.fk_soc';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = a.fk_project';
    $sql .= " WHERE c.type <> 'systemauto' AND a.percent >= 0 AND a.fulldayevent = 0 AND a.datep2 > a.datep";
    // A time deleted from the screens of the projects leaves its link behind : it counts no more
    $sql .= ' AND NOT EXISTS (SELECT l.rowid FROM ' . MAIN_DB_PREFIX . 'dolical_event_time as l INNER JOIN ' . MAIN_DB_PREFIX . 'element_time as et ON et.rowid = l.fk_element_time WHERE l.fk_actioncomm = a.id)';
    $sql .= ' AND (a.fk_soc > 0 OR a.fk_project > 0) AND a.entity IN (' . getEntity('agenda') . ')';
    $sql .= " AND a.datep2 < '" . $db->idate(dol_now()) . "' AND a.datep > '" . $db->idate(dol_now() - $days * 86400) . "'";
    $sql .= ' ORDER BY a.datep DESC LIMIT ' . $limit;

    $events = [];
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $start    = (int) $db->jdate($obj->datep);
        $events[] = ['id' => (int) $obj->id, 'label' => (string) $obj->label, 'start' => $start, 'seconds' => (int) $db->jdate($obj->datep2) - $start, 'company' => (string) $obj->company, 'project' => (string) $obj->project];
    }

    return $events;
}
