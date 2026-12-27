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
 * \file    lib/dolical_caldav.lib.php
 * \ingroup dolical
 * \brief   Synchronization with the calendars of the phones and of the mail clients (CalDAV) : the native events of a
 *          person written as iCalendar, and the events created, moved, answered or deleted on a phone written back
 *          into them. Nothing new is stored : the file name and the identifier a phone gives to an event it created
 *          go to the external reference of the native event.
 */

require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';
require_once __DIR__ . '/dolical_series.lib.php';
// The reminders (VTODO), served beside the agendas
require_once __DIR__ . '/dolical_caldav_todo.lib.php';

/**
 * Days of the past a phone gets : the older events stay in Dolibarr only
 */
const DOLICAL_CALDAV_PAST_DAYS = 180;

/**
 * Dates of a series walked through at most, from a phone or an imported file, before the ones kept
 */
const DOLICAL_CALDAV_MAX_STEPS = 10000;

/**
 * Seconds an event a phone put in another agenda waits for its removal from the agenda it left : the phone sends the
 * two in the same synchronization
 */
const DOLICAL_CALDAV_MOVE_WINDOW = 900;

/**
 * Names a person keeps at most for the events his phone filed under a name of its own (dolical_caldav_set_name())
 */
const DOLICAL_CALDAV_MAX_NAMES = 300;

/**
 * Whether the synchronization is open : closed until an administrator opens it in the setup of DoliCal
 *
 * @return bool
 */
function dolical_caldav_enabled(): bool
{
    return getDolGlobalInt('DOLICAL_CALDAV', 0) > 0;
}

/**
 * Whether the request may carry a password : HTTPS, or plain HTTP when the setup allows it for a test installation
 *
 * @return bool
 */
function dolical_caldav_transport_ok(): bool
{
    return isHTTPS() || getDolGlobalInt('DOLICAL_CALDAV_ALLOW_HTTP') > 0;
}

/**
 * The synchronization password of a person : never his Dolibarr password, one made for his devices, kept hashed in his
 * user parameter DOLICAL_CALDAV_PASSWORD as "date|hash"
 *
 * @param  User  $user Person, his parameters loaded
 * @return array       ['hash' => string, 'date' => int], empty hash when he has none
 */
function dolical_caldav_password(User $user): array
{
    $value = (string) ($user->conf->DOLICAL_CALDAV_PASSWORD ?? '');
    $parts = explode('|', $value, 2);

    return count($parts) === 2 && $parts[1] !== '' ? ['hash' => $parts[1], 'date' => (int) $parts[0]] : ['hash' => '', 'date' => 0];
}

/**
 * Make a new synchronization password for a person, the previous one stops working
 *
 * @param  User   $user Person
 * @return string       The password in clear, to show him once ; empty on error
 */
function dolical_caldav_new_password(User $user): string
{
    global $conf, $db;

    // 6 groups of 4 among letters and digits that cannot be mistaken for each other on a phone keyboard
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $groups   = [];
    for ($group = 0; $group < 6; $group++) {
        $chars = '';
        for ($index = 0; $index < 4; $index++) {
            $chars .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $groups[] = $chars;
    }
    $password = implode('-', $groups);

    $stored = dol_now() . '|' . password_hash($password, PASSWORD_DEFAULT);
    if (dol_set_user_param($db, $conf, $user, ['DOLICAL_CALDAV_PASSWORD' => $stored]) <= 0) {
        return '';
    }
    $user->conf->DOLICAL_CALDAV_PASSWORD = $stored;

    return $password;
}

/**
 * Remove the synchronization password of a person : his devices stop synchronizing
 *
 * @param  User $user Person
 * @return bool
 */
function dolical_caldav_revoke_password(User $user): bool
{
    global $conf, $db;

    $done = dol_set_user_param($db, $conf, $user, ['DOLICAL_CALDAV_PASSWORD' => '']) > 0;
    if ($done) {
        unset($user->conf->DOLICAL_CALDAV_PASSWORD);
    }

    return $done;
}

/**
 * Active people of the entity with a synchronization password : the devices that closing CalDAV would cut
 *
 * @return int
 */
function dolical_caldav_synced_users_count(): int
{
    global $conf, $db;

    $sql  = 'SELECT COUNT(DISTINCT p.fk_user) as nb FROM ' . MAIN_DB_PREFIX . 'user_param as p';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . 'user as u ON u.rowid = p.fk_user AND u.statut = 1';
    $sql .= " WHERE p.param = 'DOLICAL_CALDAV_PASSWORD' AND p.value LIKE '%|%' AND p.entity = " . ((int) $conf->entity);
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ? (int) $obj->nb : 0;
}

/**
 * Whether a password is the synchronization password of a person
 *
 * @param  User   $user     Person, his parameters loaded
 * @param  string $password Password given by the device
 * @return bool
 */
function dolical_caldav_check_password(User $user, string $password): bool
{
    $stored = dolical_caldav_password($user);
    // The devices type it as shown, the spaces some of them add around are not part of it
    $password = strtolower(trim($password));
    if ($stored['hash'] === '') {
        // The same time spent as for a true check : nothing tells who has a password
        password_verify($password, '$2y$10$lB3iv.2vXpnaA4yj4QV5Iez.bgvEWRuYndX.ESJsahv9jT6Piy.Ci');
        return false;
    }

    return password_verify($password, $stored['hash']);
}

/**
 * File keeping the recent failures of one key (a login or an address) : nothing in the database, a few bytes in the
 * temporary directory of the module, forgotten after the window
 *
 * @param  string $key 'login:<login>' or 'ip:<address>'
 * @return string
 */
function dolical_caldav_throttle_file(string $key): string
{
    global $conf;

    $dir = DOL_DATA_ROOT . '/dolical/temp/caldav';
    dol_mkdir($dir);

    return $dir . '/' . hash('sha256', ($conf->file->instance_unique_id ?? '') . '|' . $key) . '.json';
}

/**
 * The failures of a key still within the window
 *
 * @param  string $key    'login:<login>' or 'ip:<address>'
 * @param  int    $window Seconds
 * @return int[]          Timestamps
 */
function dolical_caldav_failures(string $key, int $window): array
{
    $file  = dolical_caldav_throttle_file($key);
    $times = is_file($file) ? json_decode((string) @file_get_contents($file), true) : [];
    $since = dol_now() - $window;

    return array_values(array_filter(is_array($times) ? array_map('intval', $times) : [], function ($time) use ($since) {
        return $time > $since;
    }));
}

/**
 * Keys a login attempt is counted on, with their limit : the login, and the address it comes from
 *
 * @param  string $login Login typed
 * @return array         [key => most failures allowed in the window], 0 lifting a limit
 */
function dolical_caldav_throttle_keys(string $login): array
{
    return [
        'login:' . dol_strtolower(trim($login)) => getDolGlobalInt('DOLICAL_CALDAV_MAX_FAILS_LOGIN', 5),
        'ip:' . getUserRemoteIP()               => getDolGlobalInt('DOLICAL_CALDAV_MAX_FAILS_IP', 20),
    ];
}

/**
 * Whether a login, or the address it comes from, failed too often lately : no password is checked then, the right one
 * included
 *
 * @param  string $login Login typed
 * @return bool
 */
function dolical_caldav_blocked(string $login): bool
{
    $window = 60 * getDolGlobalInt('DOLICAL_CALDAV_FAIL_WINDOW', 15);
    foreach (dolical_caldav_throttle_keys($login) as $key => $max) {
        if ($max > 0 && count(dolical_caldav_failures($key, $window)) >= $max) {
            return true;
        }
    }

    return false;
}

/**
 * Count a failed attempt on the login and on the address
 *
 * @param  string $login Login typed
 * @return void
 */
function dolical_caldav_record_failure(string $login): void
{
    $window = 60 * getDolGlobalInt('DOLICAL_CALDAV_FAIL_WINDOW', 15);
    foreach (array_keys(dolical_caldav_throttle_keys($login)) as $key) {
        $times   = dolical_caldav_failures($key, $window);
        $times[] = dol_now();
        // The last ones are enough to decide
        @file_put_contents(dolical_caldav_throttle_file($key), json_encode(array_slice($times, -100)), LOCK_EX);
    }
}

/**
 * Forget the failures of a login once it connected : the address keeps its own
 *
 * @param  string $login Login
 * @return void
 */
function dolical_caldav_clear_failures(string $login): void
{
    $file = dolical_caldav_throttle_file('login:' . dol_strtolower(trim($login)));
    if (is_file($file)) {
        @unlink($file);
    }
}

/**
 * Address to give to the phone
 *
 * @return string
 */
function dolical_caldav_url(): string
{
    return dol_buildpath('/dolical/dav/caldav.php', 3) . '/';
}

/**
 * Agendas a person gets on the phone : his own, then the ones of the colleagues he chose among the agendas he sees,
 * with the rights of the module Agenda on the events of the others or through the agendas shared to him (#197). Each is
 * written where he plans in it (dolical_caldav_writable()), else read only
 *
 * @param  User  $user Person
 * @return int[]       Ids of users, his own first
 */
function dolical_caldav_calendar_users(User $user): array
{
    $ids = [(int) $user->id];
    if (!dolical_access_others($user, 'read')) {
        return $ids;
    }
    $chosen = array_filter(array_map('intval', explode(',', (string) ($user->conf->DOLICAL_CALDAV_SHARED ?? ''))));
    // The people whose agenda he sees at least as availabilities, for one type of event or more
    $shown  = dolical_get_calendar_users($user);
    foreach ($chosen as $id) {
        if (isset($shown[$id])) {
            $ids[] = $id;
        }
    }

    return array_values(array_unique($ids));
}

/**
 * Team agendas a person gets on the phone, after the agendas of the people : the ones he chose among the ones he sees
 * (their negative key in the same user parameter DOLICAL_CALDAV_SHARED), served as those
 *
 * @param  User  $user Person
 * @return int[]       Ids of team agendas, in the order of their names
 */
function dolical_caldav_calendar_teams(User $user): array
{
    if (!dolical_access_others($user, 'read')) {
        return [];
    }
    $chosen = array_map('dolical_agenda_from_key', array_map('intval', explode(',', (string) ($user->conf->DOLICAL_CALDAV_SHARED ?? ''))));
    $shown  = array_column(dolical_team_agendas($user), 'agendaId');

    return array_values(array_intersect(array_keys(dolical_team_agenda_rows()), $chosen, $shown));
}

/**
 * Whether the phone of a person gets the list of reminders of someone : his own always, the ones of the colleagues
 * whose agenda he chose only when he asked for them too (user parameter DOLICAL_CALDAV_SHARED_REMINDERS), and only
 * with the right on the events of everyone : the agendas shared to him give availabilities and events, not reminders
 *
 * @param  User $user    Person synchronizing
 * @param  int  $ownerId Person whose list it is
 * @return bool
 */
function dolical_caldav_reminders_listed(User $user, int $ownerId): bool
{
    if ($ownerId === (int) $user->id) {
        return true;
    }

    return !empty($user->conf->DOLICAL_CALDAV_SHARED_REMINDERS) && dolical_access_all($user, 'read') && in_array($ownerId, dolical_caldav_calendar_users($user), true);
}

/**
 * Whether the phone of a person changes the agenda of someone, and his list of reminders : his own always, the others
 * where he plans, with the rights of the module Agenda on the events of everyone or through the agendas shared to him
 * (at least for one type of event : dolical_caldav_may_create() asks for the type)
 *
 * @param  User $user    Person synchronizing
 * @param  int  $ownerId Person whose agenda it is, or key of a team agenda (negative)
 * @return bool
 */
function dolical_caldav_writable(User $user, int $ownerId): bool
{
    return $ownerId === (int) $user->id || dolical_access_can_plan($user, $ownerId);
}

/**
 * Whether the phone of a person may create an event of the type the server writes in the agenda of someone : in his
 * own agenda always (the right to create is asked beside), in the others where he plans for that type
 *
 * @param  User   $user      Person synchronizing
 * @param  int    $agendaKey Person whose agenda it is, or key of a team agenda (negative)
 * @param  string $type      Code of the type of the event written
 * @return bool
 */
function dolical_caldav_may_create(User $user, int $agendaKey, string $type): bool
{
    return $agendaKey === (int) $user->id || dolical_access_can_plan($user, $agendaKey, $type);
}

/**
 * What the shares give a person on an agenda, for the tag of that agenda : empty when he holds none, which is the tag
 * of an agenda served by the rights of the module Agenda alone. Changes with a level, a type or the right to plan
 *
 * @param  User $user      Person synchronizing
 * @param  int  $agendaKey Person whose agenda it is, or key of a team agenda (negative)
 * @return string
 */
function dolical_caldav_access_tag(User $user, int $agendaKey): string
{
    $byType = dolical_access_by_type($user, $agendaKey);
    if (empty($byType)) {
        return '';
    }
    ksort($byType);

    return md5(json_encode([$byType, dolical_caldav_writable($user, $agendaKey)]));
}

/**
 * File of the events the phone of a person just put in another agenda : a few bytes in the temporary directory of the
 * module, nothing in the database
 *
 * @param  User   $user Person synchronizing
 * @return string
 */
function dolical_caldav_moves_file(User $user): string
{
    global $conf;

    $dir = DOL_DATA_ROOT . '/dolical/temp/caldav';
    dol_mkdir($dir);

    return $dir . '/' . hash('sha256', ($conf->file->instance_unique_id ?? '') . '|moves:' . ((int) $conf->entity) . ':' . ((int) $user->id)) . '.json';
}

/**
 * Events the phone of a person put in another agenda in the last DOLICAL_CALDAV_MOVE_WINDOW seconds, waiting for their
 * removal from the agenda they left
 *
 * @param  User  $user Person synchronizing
 * @return array       [event id => ['event', 'to' => person whose agenda got it, or key of a team agenda, 'at' => time]]
 */
function dolical_caldav_moves(User $user): array
{
    $file  = dolical_caldav_moves_file($user);
    $lines = is_file($file) ? json_decode((string) @file_get_contents($file), true) : [];
    $since = dol_now() - DOLICAL_CALDAV_MOVE_WINDOW;
    $moves = [];
    foreach (is_array($lines) ? $lines : [] as $line) {
        if (is_array($line) && (int) ($line['at'] ?? 0) > $since && (int) ($line['event'] ?? 0) > 0 && (int) ($line['to'] ?? 0) !== 0) {
            $moves[(int) $line['event']] = ['event' => (int) $line['event'], 'to' => (int) $line['to'], 'at' => (int) $line['at']];
        }
    }

    return $moves;
}

/**
 * Person whose agenda the phone of a person just put an event in
 *
 * @param  User $user    Person synchronizing
 * @param  int  $eventId Event
 * @return int           0 when the event was not moved
 */
function dolical_caldav_moved_to(User $user, int $eventId): int
{
    return dolical_caldav_moves($user)[$eventId]['to'] ?? 0;
}

/**
 * Remember, or forget, that the phone of a person put an event in the agenda of someone
 *
 * @param  User $user    Person synchronizing
 * @param  int  $eventId Event
 * @param  int  $toUser  Person whose agenda got it, or key of a team agenda (negative), 0 to forget it
 * @return void
 */
function dolical_caldav_remember_move(User $user, int $eventId, int $toUser): void
{
    $file  = dolical_caldav_moves_file($user);
    $moves = dolical_caldav_moves($user);
    unset($moves[$eventId]);
    if ($toUser !== 0) {
        $moves[$eventId] = ['event' => $eventId, 'to' => $toUser, 'at' => dol_now()];
    }
    if (empty($moves)) {
        if (is_file($file)) {
            @unlink($file);
        }
        return;
    }

    @file_put_contents($file, json_encode(array_values(array_slice($moves, -50, null, true))), LOCK_EX);
}

/**
 * Event of Dolibarr a phone puts in an agenda under an identifier already known : it moves it from another agenda,
 * or adds it once more. Only an event the person may change, and not a series made on a phone, whose dates share
 * their identifier
 *
 * @param  User            $user Person synchronizing
 * @param  string          $uid  Identifier given by the phone
 * @return ActionComm|null
 */
function dolical_caldav_known_event(User $user, string $uid): ?ActionComm
{
    if ($uid === '') {
        return null;
    }
    $event = dolical_event_from_uid($uid, $user);
    if ($event === null || dolical_event_uid($event) !== $uid || !dolical_can_edit_event($user, $event)) {
        return null;
    }
    if (!empty($event->recurid) && dolical_dav_reference($event)['uid'] !== '') {
        return null;
    }

    return $event;
}

/**
 * Whether an identifier given by a phone is the one of an event the person sees only as a busy slot, and may not
 * change : what the phone sends back is the slot, never an event to write (a copy of it would be a new event under the
 * identifier of one he does not see)
 *
 * @param  User   $user Person synchronizing
 * @param  string $uid  Identifier read by the parser
 * @return bool
 */
function dolical_caldav_slot_uid(User $user, string $uid): bool
{
    global $db;

    // With the right on the events of everyone nothing is a slot : the server answers as it did
    $id = dolical_access_all($user, 'read') ? 0 : dolical_event_id_from_uid($uid);
    if ($id <= 0) {
        return false;
    }
    $event = new ActionComm($db);
    if ($event->fetch($id) <= 0) {
        return false;
    }
    $event->fetch_userassigned();
    dolical_event_load_agenda($event);

    return dolical_event_uid($event) === trim($uid) && !dolical_can_read_event($user, $event) && dolical_access_event_level($user, $event) >= DOLICAL_LEVEL_AVAILABILITY;
}

/**
 * A person takes part in an event a phone put in his agenda : no copy is made, the documents, links and report stay
 * with the event. Put in a team agenda, the event goes in it, its owner staying among its participants
 *
 * @param  User       $user    Person synchronizing
 * @param  ActionComm $event   Event, resources loaded
 * @param  int        $ownerId Person whose agenda got the event, or key of a team agenda (negative)
 * @return int                 > 0 when done
 */
function dolical_caldav_join(User $user, ActionComm $event, int $ownerId): int
{
    $data = dolical_event_values($event);
    if ($ownerId < 0) {
        if ((int) $data['owner_id'] === $ownerId) {
            return 1;
        }
        if ((int) $data['owner_id'] > 0) {
            $data['user_ids'][] = (int) $data['owner_id'];
        }
        $data['owner_id'] = $ownerId;

        return dolical_save_event($event, $data, $user);
    }
    if ((int) $data['owner_id'] === $ownerId || in_array($ownerId, $data['user_ids'], true)) {
        return 1;
    }
    $data['user_ids'][] = $ownerId;

    return dolical_save_event($event, $data, $user);
}

/**
 * A person leaves an event the phone moved from his agenda to the agenda of someone else : the event goes on, the
 * other one owning it when the person did. The same for a team agenda the event left : the agenda it went to gets it
 *
 * @param  User       $user      Person synchronizing
 * @param  ActionComm $event     Event, resources loaded
 * @param  int        $leaverId  Person whose agenda the event left, or key of a team agenda (negative)
 * @param  int        $toUser    Person whose agenda got it, or key of a team agenda (negative)
 * @return int                   > 0 when done
 */
function dolical_caldav_leave(User $user, ActionComm $event, int $leaverId, int $toUser): int
{
    global $db;

    $data             = dolical_event_values($event);
    $data['user_ids'] = array_values(array_diff($data['user_ids'], [$leaverId]));
    if ((int) $data['owner_id'] === $leaverId) {
        $data['owner_id'] = $toUser;
        $data['user_ids'] = array_values(array_diff($data['user_ids'], [$toUser]));
    }

    $result = dolical_save_event($event, $data, $user);
    if ($result > 0 && $leaverId > 0) {
        // His reminders to come leave with him : he would be told of an event no longer his
        $db->query('DELETE FROM ' . MAIN_DB_PREFIX . 'actioncomm_reminder WHERE fk_actioncomm = ' . ((int) $event->id) . ' AND fk_user = ' . $leaverId . ' AND status = ' . ActionCommReminder::STATUS_TODO);
    }

    return $result;
}

/**
 * Name of the file of an event in the calendar : the one the phone chose, else one made from its id
 *
 * @param  int    $id     Event
 * @param  string $refExt External reference of the event
 * @return string
 */
function dolical_caldav_uri(int $id, string $refExt): string
{
    if (strpos($refExt, 'dav:') === 0) {
        $uri = explode('|', substr($refExt, 4), 2)[0];
        if ($uri !== '') {
            return $uri;
        }
    }

    return 'dolical-' . $id . '.ics';
}

/**
 * Names the phone of a person gave to events Dolibarr already had, when it put them in one of his agendas : an event
 * moved from another agenda, or from another calendar of the phone that had it from Dolibarr (an invitation, a file
 * imported). The phone reads the event back under that name, or it removes it from the agenda
 *
 * @param  User  $user Person synchronizing
 * @return array       ['<agenda>:<event>' => name], the agenda being the person (> 0) or the key of a team agenda (< 0)
 */
function dolical_caldav_names(User $user): array
{
    $names = json_decode((string) ($user->conf->DOLICAL_CALDAV_NAMES ?? ''), true);

    return is_array($names) ? array_filter($names, 'is_string') : [];
}

/**
 * Remember, or forget, the name the phone of a person gave to an event in one of his agendas
 *
 * @param  User   $user     Person synchronizing
 * @param  int    $agendaId Person whose agenda it is, or key of a team agenda (negative)
 * @param  int    $eventId  Event
 * @param  string $name     Name of its file in that agenda, '' to forget it
 * @return void
 */
function dolical_caldav_set_name(User $user, int $agendaId, int $eventId, string $name): void
{
    global $conf, $db;

    $names = dolical_caldav_names($user);
    $key   = $agendaId . ':' . $eventId;
    if (($names[$key] ?? '') === $name) {
        return;
    }
    // The last one given comes last : the oldest leave first
    unset($names[$key]);
    if ($name !== '') {
        $names[$key] = $name;
    }
    $value = empty($names) ? '' : json_encode(array_slice($names, -DOLICAL_CALDAV_MAX_NAMES, null, true));

    require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php';
    if (dol_set_user_param($db, $conf, $user, ['DOLICAL_CALDAV_NAMES' => $value]) > 0) {
        $user->conf->DOLICAL_CALDAV_NAMES = $value;
    }
}

/**
 * Description of an event for the phone : its own, then its report under a line the way back recognizes
 *
 * @param  string $note   Description of the event, HTML or text
 * @param  string $report Report
 * @return string
 */
function dolical_caldav_description(string $note, string $report): string
{
    // The editor writes a line feed after each <br> : one line, not two (2)
    $text = trim(dol_html_entity_decode(dol_string_nohtmltag($note, 2), ENT_QUOTES | ENT_HTML5));
    if ($report !== '') {
        $text .= ($text !== '' ? "\n\n" : '') . dolical_caldav_report_mark() . "\n" . $report;
    }

    return $text;
}

/**
 * Line putting the report apart from the description, on the phone
 *
 * @return string
 */
function dolical_caldav_report_mark(): string
{
    global $langs;

    return '— ' . $langs->transnoentities('DoliCalReport') . ' —';
}

/**
 * Events of the agenda of a person, or of a team agenda, as iCalendar objects, as much as the person synchronizing sees
 * of each : in full, a busy slot (an agenda seen as availabilities, a private event of someone else), or not at all
 * (a type of event no share gives)
 *
 * @param  User $user           Person synchronizing
 * @param  int  $calendarUserId Person whose agenda it is, or key of a team agenda (negative) : the alarms are then the
 *                              ones of the person synchronizing
 * @return array                [uri => ['id', 'uri', 'etag', 'size', 'lastmodified', 'calendardata', 'component', 'event' => id, 'masked' => bool]]
 */
function dolical_caldav_objects(User $user, int $calendarUserId): array
{
    global $db, $langs;

    $langs->loadLangs(['agenda', 'dolical@dolical']);

    $sql  = 'SELECT a.id, a.ref_ext, a.label, a.note, a.location, a.datep, a.datep2, a.fulldayevent, a.transparency, a.percent,';
    $sql .= ' a.fk_user_action, a.fk_user_author, a.datec, a.tms, a.entity, a.recurid, a.visibility, ca.code as type_code';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as ca ON ca.id = a.fk_action';
    $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
    $sql .= " AND a.datep IS NOT NULL AND COALESCE(a.datep2, a.datep) >= '" . $db->idate(dol_now() - DOLICAL_CALDAV_PAST_DAYS * 86400) . "'";
    // The reminders go to the list beside the agenda, not twice
    $sql .= " AND (ca.code IS NULL OR ca.code <> '" . $db->escape(DOLICAL_TODO_TYPE) . "')";
    // No automatic event, nor an event without duration (note or e-mail recorded on a document, signature, relaunch), as
    // in the calendar (dolical_fetch_events()). The ones made on a phone or imported stay, and the dates of a series :
    // what a person puts in his agenda does not vanish from it
    $sql .= " AND (ca.type IS NULL OR ca.type <> 'systemauto')";
    $sql .= " AND (a.fulldayevent = 1 OR a.datep2 > a.datep OR a.ref_ext LIKE 'dav:%' OR a.recurid <> '')";
    if ($calendarUserId < 0) {
        // A team agenda : its events, whoever takes part in them
        $sql .= ' AND ' . dolical_team_agenda_sql([dolical_agenda_from_key($calendarUserId)]);
    } else {
        $sql .= ' AND (a.fk_user_action = ' . $calendarUserId;
        $sql .= ' OR EXISTS (SELECT r.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as r WHERE r.fk_actioncomm = a.id AND r.element_type = 'user' AND r.fk_element = " . $calendarUserId . '))';
        // Declined : out of the calendar of the phone, as it is out of the day of the person (an event of a team
        // agenda has no owner)
        $sql .= ' AND NOT EXISTS (SELECT r.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as r WHERE r.fk_actioncomm = a.id AND r.element_type = 'user' AND r.fk_element = " . $calendarUserId . ' AND r.answer_status = -1 AND COALESCE(a.fk_user_action, 0) <> ' . $calendarUserId . ')';
    }
    // The relaunches of ReedCRM the person hid in his calendar : off his phone too, in every agenda he synchronizes. The
    // phone drops the ones it already has at its next synchronization, as for an event deleted
    if (dolical_hides_relaunches($user)) {
        $sql .= ' AND ' . dolical_not_relaunch_sql();
    }
    if ($user->socid > 0) {
        $sql .= ' AND a.fk_soc = ' . ((int) $user->socid);
    }
    $sql .= ' ORDER BY a.datep ASC';
    $sql .= $db->plimit(3000);

    $rows  = [];
    $resql = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }
    while ($obj = $db->fetch_object($resql)) {
        $rows[(int) $obj->id] = $obj;
    }
    $db->free($resql);
    if (empty($rows)) {
        return [];
    }
    $idList = $db->sanitize(implode(',', array_keys($rows)));

    // People of the events, with their answer, in two queries
    $people = [];
    $sql    = 'SELECT r.fk_actioncomm, r.element_type, r.fk_element, r.answer_status, u.firstname as ufirst, u.lastname as ulast, u.email as uemail,';
    $sql   .= ' sp.firstname as cfirst, sp.lastname as clast, sp.email as cemail';
    $sql   .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources as r';
    $sql   .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "user as u ON r.element_type = 'user' AND u.rowid = r.fk_element";
    $sql   .= ' LEFT JOIN ' . MAIN_DB_PREFIX . "socpeople as sp ON r.element_type = 'socpeople' AND sp.rowid = r.fk_element";
    $sql   .= " WHERE r.element_type IN ('user', 'socpeople') AND r.fk_actioncomm IN (" . $idList . ')';
    $sql   .= ' ORDER BY r.rowid';
    $resql  = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $isUser = $obj->element_type === 'user';
        $people[(int) $obj->fk_actioncomm][] = [
            'kind'   => $isUser ? 'u' : 'c',
            'id'     => (int) $obj->fk_element,
            'name'   => trim($isUser ? $obj->ufirst . ' ' . $obj->ulast : $obj->cfirst . ' ' . $obj->clast),
            'email'  => trim((string) ($isUser ? $obj->uemail : $obj->cemail)),
            'status' => (int) $obj->answer_status,
        ];
    }

    // The reminders of the person become the alarms of the phone ; a team agenda has none, as the agenda of a colleague
    // changed from the phone sets none
    $alarms = [];
    $resql  = $calendarUserId < 0 ? false : $db->query('SELECT fk_actioncomm, offsetvalue, offsetunit FROM ' . MAIN_DB_PREFIX . 'actioncomm_reminder WHERE fk_user = ' . $calendarUserId . ' AND fk_actioncomm IN (' . $idList . ') ORDER BY rowid');
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $alarms[(int) $obj->fk_actioncomm][(int) $obj->offsetvalue * (DOLICAL_REMINDER_UNITS[$obj->offsetunit] ?? 60)] = true;
    }

    $reports = array_flip(dolical_events_with_report(array_keys($rows)));
    $texts   = [];
    if (!empty($reports)) {
        $resql = $db->query('SELECT fk_object, dolical_report FROM ' . MAIN_DB_PREFIX . 'actioncomm_extrafields WHERE fk_object IN (' . $db->sanitize(implode(',', array_keys($reports))) . ')');
        while ($resql && ($obj = $db->fetch_object($resql))) {
            $texts[(int) $obj->fk_object] = trim((string) $obj->dolical_report);
        }
    }
    // The video call links : the phone offers to join from the event
    $visios = [];
    if (dolical_visio_available()) {
        $resql = $db->query('SELECT fk_object, dolical_visio FROM ' . MAIN_DB_PREFIX . "actioncomm_extrafields WHERE fk_object IN (" . $idList . ") AND dolical_visio IS NOT NULL AND dolical_visio <> ''");
        while ($resql && ($obj = $db->fetch_object($resql))) {
            $visios[(int) $obj->fk_object] = trim((string) $obj->dolical_visio);
        }
    }

    // The agenda of someone else, for a person without the right to read the events of everyone : only the events the
    // agendas shared to him give, each as the calendar gives it (a type no share gives is out, an event of an agenda
    // seen as availabilities is a busy slot)
    $busy = [];
    if ($calendarUserId !== (int) $user->id && !dolical_access_all($user, 'read')) {
        $teams = dolical_events_agendas(array_keys($rows));
        foreach ($rows as $id => $row) {
            $userIds = [];
            foreach ($people[$id] ?? [] as $person) {
                if ($person['kind'] === 'u') {
                    $userIds[] = $person['id'];
                }
            }
            $ownerId = (int) $row->fk_user_action;
            if ($ownerId > 0) {
                $userIds[] = $ownerId;
            }
            // An event of a team agenda has no owner : its agenda is among its people
            if (isset($teams[$id])) {
                $ownerId   = 0;
                $userIds[] = dolical_agenda_key($teams[$id]);
            }
            $event = ['ownerId' => $ownerId, 'authorId' => (int) $row->fk_user_author, 'userIds' => array_values(array_unique($userIds)), 'typeCode' => (string) $row->type_code];
            // What this agenda gives for the type of the event, unless he is in the event himself : a share limited to
            // other types of this agenda shows nothing of it, even when another agenda of the event is shared
            $involved = $ownerId === (int) $user->id || (int) $row->fk_user_author === (int) $user->id || in_array((int) $user->id, $event['userIds'], true);
            $served   = $involved ? DOLICAL_LEVEL_DETAIL : dolical_access_level($user, $calendarUserId, (string) $row->type_code);
            if ($served < DOLICAL_LEVEL_AVAILABILITY || dolical_event_unseen($user, $event)) {
                unset($rows[$id]);
            } elseif ($served < DOLICAL_LEVEL_DETAIL || dolical_event_seen_as_busy($user, $event)) {
                $busy[$id] = true;
            }
        }
    }

    // The private events of the others, in the agenda of a colleague or of a team : a busy slot, without its title,
    // place, description, people, alarms, report nor video call link
    $hidden = array_flip(dolical_hidden_events($user, array_keys($rows)));

    $owners  = [];
    $objects = [];
    $names   = dolical_caldav_names($user);
    foreach ($rows as $id => $row) {
        if (isset($hidden[$id])) {
            $row           = clone $row;
            $row->label    = $langs->transnoentities('DoliCalBusyOther');
            $row->location = '';
            $row->note     = '';
            $data          = dolical_caldav_vcalendar($row, [], ['name' => '', 'email' => ''], [], '', '');
        } elseif (isset($busy[$id])) {
            // An agenda seen as availabilities : the slot and nothing of what it is
            $row           = clone $row;
            $row->label    = $langs->transnoentities('DoliCalBusyOther');
            $row->location = '';
            $row->note     = '';
            $data          = dolical_caldav_vcalendar($row, [], ['name' => '', 'email' => ''], [], '', '', true);
        } else {
            $ownerId = (int) $row->fk_user_action;
            if ($ownerId > 0 && !isset($owners[$ownerId])) {
                $owner = new User($db);
                $owners[$ownerId] = $owner->fetch($ownerId) > 0 ? ['name' => $owner->getFullName($langs), 'email' => (string) $owner->email] : ['name' => '', 'email' => ''];
            }
            $data = dolical_caldav_vcalendar($row, $people[$id] ?? [], $owners[$ownerId] ?? ['name' => '', 'email' => ''], array_keys($alarms[$id] ?? []), $texts[$id] ?? '', $visios[$id] ?? '');
        }
        // Under the name the phone of the person gave it in this agenda, if it gave one
        $uri  = $names[$calendarUserId . ':' . $id] ?? dolical_caldav_uri($id, (string) $row->ref_ext);

        $objects[$uri] = [
            'id'           => $id,
            'event'        => $id,
            'uri'          => $uri,
            // A slot of availabilities has none : the date of the change of what it hides is not for the phone
            'lastmodified' => isset($busy[$id]) && !isset($hidden[$id]) ? null : (int) $db->jdate($row->tms),
            'etag'         => '"' . md5($data) . '"',
            'size'         => strlen($data),
            'calendardata' => $data,
            'component'    => 'vevent',
            // A slot seen as availabilities : read only, neither changed nor deleted from a phone
            'masked'       => isset($busy[$id]) && !isset($hidden[$id]),
        ];
    }

    return $objects;
}

/**
 * One event as an iCalendar object. Written the same way every time, its tag only changes with the event
 *
 * @param  object $row     Row of llx_actioncomm
 * @param  array  $people  Participants, with their answer
 * @param  array  $owner   ['name', 'email'] of the organizer
 * @param  int[]  $alarms  Delays of the reminders before the start, in seconds
 * @param  string $report  Report of the meeting
 * @param  string $visio   Video call link : the place when there is none, and the conference of the standard
 * @param  bool   $slot    Whether it is a busy slot of an agenda seen as availabilities : marked private, and no link to
 *                         the event, which does not open, no date of creation or change (its stamp is its start)
 * @return string
 */
function dolical_caldav_vcalendar($row, array $people, array $owner, array $alarms, string $report, string $visio = '', bool $slot = false): string
{
    global $db;

    $event           = new ActionComm($db);
    $event->id       = (int) $row->id;
    $event->entity   = (int) $row->entity;
    $event->ref_ext  = (string) $row->ref_ext;
    $start           = (int) $db->jdate($row->datep);
    $end             = $row->datep2 ? max($start, (int) $db->jdate($row->datep2)) : $start;
    $utc             = new DateTimeZone('UTC');

    $vcalendar = new \Sabre\VObject\Component\VCalendar(['PRODID' => '-//Eoxia//DoliCal//FR']);
    $vevent    = $vcalendar->createComponent('VEVENT', [
        'UID'     => dolical_event_uid($event),
        // A slot of availabilities never tells when its hidden event changed : its stamp is its start
        'DTSTAMP' => new DateTime('@' . ($slot ? (int) $db->jdate($row->datep) : (int) $db->jdate($row->tms)), $utc),
        'SUMMARY' => dol_html_entity_decode((string) $row->label, ENT_QUOTES | ENT_HTML5),
    ]);
    $vcalendar->add($vevent);
    if (!$slot && !empty($row->datec)) {
        $vevent->add('CREATED', new DateTime('@' . (int) $db->jdate($row->datec), $utc));
    }
    if (!$slot) {
        $vevent->add('LAST-MODIFIED', new DateTime('@' . (int) $db->jdate($row->tms), $utc));
    }

    if (!empty($row->fulldayevent)) {
        // A day, in the time zone of the agenda : the phone shows it on that day wherever it is
        $first = dolical_local_date($start);
        $last  = dolical_local_date($end)->modify('+1 day');
        $vevent->add('DTSTART', new DateTime($first->format('Y-m-d')), ['VALUE' => 'DATE']);
        $vevent->add('DTEND', new DateTime($last->format('Y-m-d')), ['VALUE' => 'DATE']);
    } else {
        $vevent->add('DTSTART', new DateTime('@' . $start, $utc));
        $vevent->add('DTEND', new DateTime('@' . max($end, $start + 60), $utc));
    }

    if (trim((string) $row->location) !== '') {
        $vevent->add('LOCATION', dol_html_entity_decode((string) $row->location, ENT_QUOTES | ENT_HTML5));
    } elseif ($visio !== '') {
        // Read back unchanged, the place stays empty : the way back only takes what the phone changed
        $vevent->add('LOCATION', $visio);
    }
    if ($visio !== '') {
        $vevent->add('CONFERENCE', $visio, ['VALUE' => 'URI', 'FEATURE' => ['AUDIO', 'VIDEO']]);
    }
    $description = dolical_caldav_description((string) $row->note, $report);
    if ($description !== '') {
        $vevent->add('DESCRIPTION', $description);
    }
    $vevent->add('TRANSP', !empty($row->transparency) ? 'OPAQUE' : 'TRANSPARENT');
    // Private : the phones that know it say so. Only on the private ones, the others keep their tag
    if ($slot || in_array((string) ($row->visibility ?? ''), DOLICAL_PRIVATE_VALUES, true)) {
        $vevent->add('CLASS', 'PRIVATE');
    }
    if (!$slot) {
        $vevent->add('STATUS', 'CONFIRMED');
        $vevent->add('URL', dol_buildpath('/dolical/dolicalindex.php', 3) . '?event=' . ((int) $row->id));
    }

    // Organizer and participants with an email, their answer as the phone knows it
    $partstat = [1 => 'ACCEPTED', 2 => 'TENTATIVE', -1 => 'DECLINED', 0 => 'NEEDS-ACTION'];
    $ownerId  = (int) $row->fk_user_action;
    if ($owner['email'] !== '' && !empty($people)) {
        $vevent->add('ORGANIZER', 'mailto:' . $owner['email'], ['CN' => $owner['name']]);
    }
    foreach ($people as $person) {
        if ($person['email'] === '' || !isValidEmail($person['email'])) {
            continue;
        }
        $isOwner = $person['kind'] === 'u' && $person['id'] === $ownerId;
        if ($isOwner && count($people) === 1) {
            continue;
        }
        $vevent->add('ATTENDEE', 'mailto:' . $person['email'], [
            'CN'       => $person['name'],
            'CUTYPE'   => 'INDIVIDUAL',
            'ROLE'     => $isOwner ? 'CHAIR' : 'REQ-PARTICIPANT',
            'PARTSTAT' => $isOwner ? 'ACCEPTED' : ($partstat[$person['status']] ?? 'NEEDS-ACTION'),
        ]);
    }

    sort($alarms);
    foreach (array_unique($alarms) as $seconds) {
        $alarm = $vcalendar->createComponent('VALARM', ['ACTION' => 'DISPLAY', 'DESCRIPTION' => dol_html_entity_decode((string) $row->label, ENT_QUOTES | ENT_HTML5)]);
        $alarm->add('TRIGGER', $seconds > 0 ? '-' . dolical_caldav_duration($seconds) : 'PT0S', ['RELATED' => 'START']);
        $vevent->add($alarm);
    }

    return $vcalendar->serialize();
}

/**
 * Delay in the iCalendar syntax : PT15M, PT2H, P1D, P1W
 *
 * @param  int    $seconds Delay
 * @return string
 */
function dolical_caldav_duration(int $seconds): string
{
    if ($seconds % 604800 === 0) {
        return 'P' . ($seconds / 604800) . 'W';
    }
    if ($seconds % 86400 === 0) {
        return 'P' . ($seconds / 86400) . 'D';
    }
    if ($seconds % 3600 === 0) {
        return 'PT' . ($seconds / 3600) . 'H';
    }

    return 'PT' . max(1, (int) round($seconds / 60)) . 'M';
}

/**
 * What a phone sent, read : the main event, its dates as the agenda stores them, and the answer and alarm of the
 * person
 *
 * @param  string $calendarData iCalendar object
 * @param  string $email        Email of the person synchronizing, to find his answer
 * @return array                ['vcalendar', 'vevent', 'uid', 'label', 'start', 'end', 'fullday', 'location', 'note', 'busy', 'private' => bool|null, 'rrule', 'answer' => int|null, 'alarm' => seconds|null, 'emails' => [email => partstat], 'names' => [email => name shown], 'organizer' => email]
 * @throws \Sabre\DAV\Exception\BadRequest
 */
function dolical_caldav_read(string $calendarData, string $email): array
{
    try {
        $vcalendar = \Sabre\VObject\Reader::read($calendarData);
    } catch (Exception $exception) {
        throw new \Sabre\DAV\Exception\BadRequest('Invalid iCalendar : ' . $exception->getMessage());
    }

    // The main event : the one without RECURRENCE-ID, the exceptions of a series go with it
    $vevent = null;
    foreach ($vcalendar->select('VEVENT') as $candidate) {
        if (!isset($candidate->{'RECURRENCE-ID'})) {
            $vevent = $candidate;
            break;
        }
    }
    if ($vevent === null || !isset($vevent->DTSTART)) {
        throw new \Sabre\DAV\Exception\BadRequest('No event in the calendar object');
    }
    [$startTs, $endTs, $fullday] = dolical_caldav_dates($vevent);

    // The answer of the person, and every address with its answer and the name shown with it
    $answers = ['ACCEPTED' => 1, 'TENTATIVE' => 2, 'DECLINED' => -1, 'NEEDS-ACTION' => 0];
    $emails  = [];
    $names   = [];
    $answer  = null;
    foreach ($vevent->select('ATTENDEE') as $attendee) {
        $address = dol_strtolower(preg_replace('/^mailto:/i', '', (string) $attendee->getValue()));
        $status  = isset($attendee['PARTSTAT']) ? strtoupper((string) $attendee['PARTSTAT']) : 'NEEDS-ACTION';
        $emails[$address] = $answers[$status] ?? 0;
        $names[$address]  = isset($attendee['CN']) ? trim((string) $attendee['CN']) : '';
        if ($email !== '' && $address === dol_strtolower($email)) {
            $answer = $answers[$status] ?? 0;
        }
    }
    // The organizer takes part too, even when the agenda did not list him among the attendees
    $organizer = '';
    if (isset($vevent->ORGANIZER)) {
        $address   = dol_strtolower(preg_replace('/^mailto:/i', '', (string) $vevent->ORGANIZER->getValue()));
        $organizer = $address;
        if (!isset($emails[$address])) {
            $emails[$address] = 1;
            $names[$address]  = isset($vevent->ORGANIZER['CN']) ? trim((string) $vevent->ORGANIZER['CN']) : '';
        }
    }

    // The first alarm before the start, the one a reminder can hold
    $alarm = null;
    foreach ($vevent->select('VALARM') as $valarm) {
        if (!isset($valarm->TRIGGER) || (isset($valarm->TRIGGER['VALUE']) && strtoupper((string) $valarm->TRIGGER['VALUE']) === 'DATE-TIME')) {
            continue;
        }
        try {
            $interval = \Sabre\VObject\DateTimeParser::parseDuration((string) $valarm->TRIGGER->getValue());
        } catch (Exception $exception) {
            continue;
        }
        $seconds = (new DateTimeImmutable('@0'))->add($interval)->getTimestamp();
        if ($seconds <= 0 && (!isset($valarm->TRIGGER['RELATED']) || strtoupper((string) $valarm->TRIGGER['RELATED']) === 'START')) {
            $alarm = $alarm === null ? -$seconds : min($alarm, -$seconds);
        }
    }

    return [
        'vcalendar' => $vcalendar,
        'vevent'    => $vevent,
        'uid'       => isset($vevent->UID) ? preg_replace('/[\x00-\x1F\x7F]/', '', (string) $vevent->UID) : '',
        'label'     => isset($vevent->SUMMARY) ? trim((string) $vevent->SUMMARY) : '',
        'start'     => $startTs,
        'end'       => $endTs,
        'fullday'   => $fullday,
        'location'  => isset($vevent->LOCATION) ? trim((string) $vevent->LOCATION) : '',
        'note'      => isset($vevent->DESCRIPTION) ? (string) $vevent->DESCRIPTION : '',
        'busy'      => !isset($vevent->TRANSP) || strtoupper((string) $vevent->TRANSP) !== 'TRANSPARENT',
        // Unknown when the phone does not say : many leave the property out, and must not make an event public
        'private'   => isset($vevent->CLASS) ? in_array(strtolower(trim((string) $vevent->CLASS)), DOLICAL_PRIVATE_VALUES, true) : null,
        'rrule'     => isset($vevent->RRULE) ? (string) $vevent->RRULE : '',
        'answer'    => $answer,
        'alarm'     => $alarm,
        'emails'    => $emails,
        'names'     => $names,
        'organizer' => $organizer,
    ];
}

/**
 * Dates of an event of a phone as the agenda stores them : a day from 00:00 to 23:59:59 of its last day, where the
 * phone counts up to the next day excluded
 *
 * @param  \Sabre\VObject\Component\VEvent $vevent Event, with its DTSTART
 * @return array                                   [start, end, fullday]
 */
function dolical_caldav_dates(\Sabre\VObject\Component\VEvent $vevent): array
{
    try {
        $zone = new DateTimeZone(dolical_reference_timezone());
    } catch (Exception $exception) {
        $zone = new DateTimeZone('UTC');
    }
    $fullday = !$vevent->DTSTART->hasTime();
    $start   = $vevent->DTSTART->getDateTime($zone);
    if (isset($vevent->DTEND)) {
        $end = $vevent->DTEND->getDateTime($zone);
    } elseif (isset($vevent->DURATION)) {
        $end = $start->add($vevent->DURATION->getDateInterval());
    } else {
        $end = $fullday ? $start->modify('+1 day') : $start;
    }

    if ($fullday) {
        $first = new DateTimeImmutable($start->format('Y-m-d') . ' 00:00:00', $zone);
        $last  = new DateTimeImmutable($end->format('Y-m-d') . ' 00:00:00', $zone);
        $last  = $last > $first ? $last->modify('-1 second') : $first->setTime(23, 59, 59);

        return [$first->getTimestamp(), $last->getTimestamp(), true];
    }

    return [$start->getTimestamp(), max($start->getTimestamp(), $end->getTimestamp()), false];
}

/**
 * Users, contacts and third party of the instance behind the people of an iCalendar event, with their answer : the
 * one of the person acting, and the one a contact gave with his address ; the other users and the contacts found by
 * their name only stay to answer (0). A person is found by his address (the professional or the personal one of a user), else by his name : the
 * one the agenda shows with the address, or the "firstname.lastname" of the address, when only one person bears it.
 * The third party is the one with that address, else the one of a contact found, else the only one of the domain the
 * outside addresses share : neither the mail providers of everyone nor the domains of the users of the instance
 *
 * @param  array $emails       [address => answer 1, 2, -1 or 0], as dolical_caldav_read() gives them
 * @param  User  $user         The one acting : the contacts and third parties are the ones he may see
 * @param  int   $exceptUserId Owner of the event, left out ; the one acting when 0
 * @param  array $names        [address => name shown], as dolical_caldav_read() gives them
 * @return array               ['users' => int[], 'contacts' => int[], 'socid' => int, 'unknown' => string[] addresses of nobody,
 *                             'answers' => ['user' => [id => answer], 'socpeople' => [id => answer]]]
 */
function dolical_caldav_people(array $emails, User $user, int $exceptUserId = 0, array $names = []): array
{
    global $db;

    $exceptUserId = $exceptUserId > 0 ? $exceptUserId : (int) $user->id;

    $found   = ['users' => [], 'contacts' => [], 'socid' => 0, 'unknown' => [], 'answers' => ['user' => [], 'socpeople' => []]];
    $answers = [];
    foreach ($emails as $email => $answer) {
        $email = dol_strtolower((string) $email);
        if (isValidEmail($email)) {
            $answers[$email] = (int) $answer;
        }
    }
    if (empty($answers)) {
        return $found;
    }
    $list = "'" . implode("', '", array_map([$db, 'escape'], array_keys($answers))) . "'";

    $people = [];
    // Only the person acting answers for himself : the answer another agenda shows for a colleague is not his, he
    // stays to answer. A contact keeps the answer given with his address, not one guessed from a name
    $addUser = function (int $userId, string $email) use (&$found, &$people, $answers, $exceptUserId, $user) {
        $people[$email] = true;
        if ($userId !== $exceptUserId && !isset($found['answers']['user'][$userId])) {
            $found['users'][]                   = $userId;
            $found['answers']['user'][$userId] = $userId === (int) $user->id ? ($answers[$email] ?? 0) : 0;
        }
    };
    $companies = [];
    $addContact = function (int $contactId, int $socid, string $email, bool $byName = false) use (&$found, &$people, &$companies, $answers) {
        $people[$email] = true;
        if (!isset($found['answers']['socpeople'][$contactId])) {
            $found['contacts'][]                         = $contactId;
            $found['answers']['socpeople'][$contactId] = $byName ? 0 : ($answers[$email] ?? 0);
            if ($socid > 0) {
                $companies['contact'][] = $socid;
            }
        }
    };

    $sql   = 'SELECT rowid, LOWER(email) as email, LOWER(personal_email) as personal FROM ' . MAIN_DB_PREFIX . 'user';
    $sql  .= ' WHERE statut = 1 AND entity IN (0, ' . getEntity('user') . ') AND (LOWER(email) IN (' . $list . ') OR LOWER(personal_email) IN (' . $list . '))';
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $addUser((int) $obj->rowid, isset($answers[$obj->email]) ? $obj->email : $obj->personal);
    }
    // One contact per address, the oldest the user may see
    $seen  = [];
    $resql = $db->query('SELECT rowid, fk_soc, LOWER(email) as email FROM ' . MAIN_DB_PREFIX . 'socpeople WHERE entity IN (' . getEntity('contact') . ') AND statut = 1 AND LOWER(email) IN (' . $list . ') ORDER BY rowid');
    while ($resql && ($obj = $db->fetch_object($resql))) {
        if (!isset($seen[$obj->email]) && dolical_can_see_object($user, 'contact', (int) $obj->rowid)) {
            $seen[$obj->email] = true;
            $addContact((int) $obj->rowid, (int) $obj->fk_soc, $obj->email);
        }
    }

    // The others by their name, when only one person bears it
    foreach (array_keys($answers) as $email) {
        if (isset($people[$email])) {
            continue;
        }
        $guesses = dolical_caldav_name_guesses($email, (string) ($names[$email] ?? ''));
        if (empty($guesses)) {
            continue;
        }
        $match = dolical_caldav_find_by_name('user', $guesses);
        if ($match !== null) {
            $addUser($match['id'], $email);
            continue;
        }
        $match = dolical_caldav_find_by_name('socpeople', $guesses);
        if ($match !== null && dolical_can_see_object($user, 'contact', $match['id'])) {
            $addContact($match['id'], $match['socid'], $email, true);
        }
    }

    // The third party : the one with the address, else the one of a contact, else the only one of a domain
    $resql = $db->query('SELECT rowid FROM ' . MAIN_DB_PREFIX . 'societe WHERE entity IN (' . getEntity('societe') . ') AND status = 1 AND LOWER(email) IN (' . $list . ') ORDER BY rowid');
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $companies['email'][] = (int) $obj->rowid;
    }
    // A domain tells the company only when every outside address of the event leads to the same one : a meeting with
    // a company not in the instance, where someone of another one takes part, is not the meeting of the latter
    $internal = dolical_caldav_internal_domains();
    $domains  = [];
    foreach (array_keys($answers) as $email) {
        $domain = substr((string) strrchr($email, '@'), 1);
        if ($domain !== '' && !isset($internal[$domain])) {
            $domains[$domain] = dolical_caldav_find_company_by_domain($domain);
        }
    }
    if (!empty($domains) && count(array_unique($domains)) === 1 && reset($domains) > 0) {
        $companies['domain'][] = reset($domains);
    }
    foreach (['email', 'contact', 'domain'] as $source) {
        foreach ($companies[$source] ?? [] as $socid) {
            if (dolical_can_see_object($user, 'societe', $socid)) {
                $found['socid'] = $socid;
                break 2;
            }
        }
    }

    foreach (array_keys($answers) as $email) {
        if (!isset($people[$email])) {
            $found['unknown'][] = $email;
        }
    }

    return $found;
}

/**
 * A name as it is compared : no accent, no case, words of letters only
 *
 * @param  string $name Name
 * @return string
 */
function dolical_caldav_name_key(string $name): string
{
    return trim(preg_replace('/[^a-z]+/', ' ', dol_strtolower(dol_string_unaccent($name))));
}

/**
 * Names a person behind an address may bear : the one the agenda shows, and the "firstname.lastname" of the address.
 * A single word (a login, a lastname alone) names nobody for sure
 *
 * @param  string $email Address
 * @param  string $name  Name shown with it
 * @return array         Names, as dolical_caldav_name_key() gives them
 */
function dolical_caldav_name_guesses(string $email, string $name): array
{
    $guesses = [];
    if ($name !== '' && strpos($name, '@') === false) {
        $guesses[] = dolical_caldav_name_key($name);
    }
    $local = (string) strstr($email, '@', true);
    if (preg_match('/^[^._\-+]+[._\-][^._\-+]+$/', $local)) {
        $guesses[] = dolical_caldav_name_key($local);
    }

    return array_values(array_unique(array_filter($guesses, function ($guess) {
        return strpos($guess, ' ') !== false;
    })));
}

/**
 * The only active user, or the only active contact, bearing one of some names, firstname or lastname first
 *
 * @param  string $table   'user' or 'socpeople'
 * @param  array  $guesses Names, as dolical_caldav_name_key() gives them
 * @return array|null      ['id', 'socid'] ; null when nobody or several people bear them
 */
function dolical_caldav_find_by_name(string $table, array $guesses): ?array
{
    global $db;

    $words = [];
    foreach ($guesses as $guess) {
        foreach (explode(' ', $guess) as $word) {
            $words[$word] = "'" . $db->escape($word) . "'";
        }
    }

    $sql = 'SELECT rowid, firstname, lastname' . ($table === 'socpeople' ? ', fk_soc' : '') . ' FROM ' . MAIN_DB_PREFIX . $table;
    if ($table === 'user') {
        $sql .= ' WHERE statut = 1 AND entity IN (0, ' . getEntity('user') . ')';
    } else {
        $sql .= ' WHERE statut = 1 AND entity IN (' . getEntity('contact') . ')';
    }
    // The database narrows on the lastname, its collation ignores case and accents ; the name is checked whole below
    $sql .= ' AND lastname IN (' . implode(', ', $words) . ')';

    $matches = [];
    $resql   = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $first = dolical_caldav_name_key((string) $obj->firstname);
        $last  = dolical_caldav_name_key((string) $obj->lastname);
        if ($first !== '' && $last !== '' && array_intersect($guesses, [$first . ' ' . $last, $last . ' ' . $first])) {
            $matches[(int) $obj->rowid] = ['id' => (int) $obj->rowid, 'socid' => (int) ($obj->fk_soc ?? 0)];
        }
    }

    return count($matches) === 1 ? reset($matches) : null;
}

/**
 * Mail domains that say nothing of the company of a person : the providers of everyone, and the domains of the users
 * of the instance and of its own company
 *
 * @return array [domain => true]
 */
function dolical_caldav_internal_domains(): array
{
    global $db, $mysoc;

    static $domains = null;
    if ($domains !== null) {
        return $domains;
    }

    $domains = array_fill_keys(['gmail.com', 'googlemail.com', 'outlook.com', 'outlook.fr', 'hotmail.com', 'hotmail.fr', 'live.com', 'live.fr', 'msn.com',
        'yahoo.com', 'yahoo.fr', 'icloud.com', 'me.com', 'aol.com', 'orange.fr', 'wanadoo.fr', 'free.fr', 'sfr.fr', 'neuf.fr', 'laposte.net', 'bbox.fr',
        'gmx.fr', 'gmx.com', 'protonmail.com', 'proton.me'], true);
    $resql = $db->query('SELECT DISTINCT LOWER(SUBSTRING_INDEX(email, \'@\', -1)) as domain FROM ' . MAIN_DB_PREFIX . "user WHERE statut = 1 AND email LIKE '%@%'");
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $domains[$obj->domain] = true;
    }
    if (!empty($mysoc->email) && strpos($mysoc->email, '@') !== false) {
        $domains[dol_strtolower(substr(strrchr($mysoc->email, '@'), 1))] = true;
    }

    return $domains;
}

/**
 * The only active third party whose address or website is on a domain
 *
 * @param  string $domain Domain, lower case
 * @return int            Id, 0 when none or several
 */
function dolical_caldav_find_company_by_domain(string $domain): int
{
    global $db;

    static $cache = [];
    if (isset($cache[$domain])) {
        return $cache[$domain];
    }

    $like  = $db->escape($db->escapeforlike($domain));
    $sql   = 'SELECT rowid, LOWER(email) as email, LOWER(url) as url FROM ' . MAIN_DB_PREFIX . 'societe';
    $sql  .= ' WHERE entity IN (' . getEntity('societe') . ") AND status = 1 AND (LOWER(email) LIKE '%@" . $like . "' OR LOWER(url) LIKE '%" . $like . "%')";
    $found = [];
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $host = (string) parse_url(preg_match('#^[a-z]+://#', (string) $obj->url) ? (string) $obj->url : 'http://' . $obj->url, PHP_URL_HOST);
        $host = preg_replace('/^www\./', '', $host);
        if (substr((string) $obj->email, -strlen('@' . $domain)) === '@' . $domain || $host === $domain) {
            $found[(int) $obj->rowid] = true;
        }
    }

    return $cache[$domain] = count($found) === 1 ? (int) array_key_first($found) : 0;
}

/**
 * Reminder of the person from the alarm of the phone : same delay, the kinds he already had, else a notification
 *
 * @param  ActionComm $event   Event
 * @param  int|null   $seconds Delay before the start, null to remove
 * @param  User       $user    Person synchronizing
 * @return void
 */
function dolical_caldav_set_alarm(ActionComm $event, ?int $seconds, User $user): void
{
    $current = dolical_get_reminders($event, (int) $user->id);
    $types   = !empty($current['types']) ? $current['types'] : array_slice(array_keys(dolical_reminder_types()), 0, 1);
    $unit    = 'i';
    $offset  = (int) round(((int) $seconds) / 60);
    foreach (['w' => 10080, 'd' => 1440, 'h' => 60] as $candidate => $minutes) {
        if ($offset > 0 && $offset % $minutes === 0) {
            $unit   = $candidate;
            $offset = $offset / $minutes;
            break;
        }
    }
    dolical_save_reminders($event, dolical_reminder_clean(['enabled' => $seconds !== null, 'offset' => $offset, 'unit' => $unit, 'types' => $types, 'everyone' => false]), $user);
}

/**
 * Write the answer of a person to an event, and to the dates to come of its series
 *
 * @param  ActionComm $event  Event, resources loaded
 * @param  int        $userId Person
 * @param  int        $status 1, 2, -1 or 0
 * @return void
 */
function dolical_caldav_set_answer(ActionComm $event, int $userId, int $status): void
{
    global $db;

    if (isset($event->userassigned[$userId])) {
        $db->query('UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . $status . ' WHERE fk_actioncomm = ' . ((int) $event->id) . " AND element_type = 'user' AND fk_element = " . $userId);
    } elseif ((int) $event->userownerid !== $userId) {
        return;
    } else {
        $db->query('INSERT INTO ' . MAIN_DB_PREFIX . 'actioncomm_resources (fk_actioncomm, element_type, fk_element, mandatory, transparency, answer_status) VALUES (' . ((int) $event->id) . ", 'user', " . $userId . ', 0, ' . ((int) $event->transparency) . ', ' . $status . ')');
    }
}

/**
 * Dates of a series as its rule, its extra dates (RDATE), its exceptions and its moved dates give them, the cancelled
 * ones left out : the last ones up to a date, as many as a series of the agenda holds. A date changed on its own keeps
 * its own title, place and description
 *
 * @param  array $read  From dolical_caldav_read()
 * @param  int   $until Last start to take
 * @return array        [[0 => start, 1 => end, 'label', 'location', 'note']] in order, the first one being the event
 *                      the series starts with ; empty on error
 */
function dolical_caldav_occurrences(array $read, int $until): array
{
    // A rule more frequent than a day (every hour, every minute, or several hours or minutes a day) is no series the
    // agenda holds, and would be walked through date after date : the event is kept alone
    if (preg_match('/(^|;)\s*(FREQ=(SECONDLY|MINUTELY|HOURLY)|BY(HOUR|MINUTE|SECOND)=[^;]*,)/i', (string) $read['rrule'])) {
        dol_syslog(__FUNCTION__ . ' rule more frequent than a day, kept as one event: ' . $read['rrule'], LOG_INFO);
        return [];
    }

    try {
        $zone = new DateTimeZone(dolical_reference_timezone());
    } catch (Exception $exception) {
        $zone = new DateTimeZone('UTC');
    }

    $occurrences = [];
    $seen        = [];
    $end         = new DateTimeImmutable('@' . $until);
    // The dates before the ones kept are walked through too : the library would stop on its own count of them
    $limit = \Sabre\VObject\Settings::$maxRecurrences;
    \Sabre\VObject\Settings::$maxRecurrences = -1;
    try {
        $iterator = new \Sabre\VObject\Recur\EventIterator($read['vcalendar']->select('VEVENT'), null, $zone);
        // At most DOLICAL_CALDAV_MAX_STEPS dates walked through : a daily series of more than 25 years, or a list of
        // extra dates without end, stops there
        for ($steps = 0; $iterator->valid() && $iterator->getDtStart() <= $end && $steps < DOLICAL_CALDAV_MAX_STEPS; $steps++) {
            $occurrence = $iterator->getEventObject();
            // The extra dates often repeat the first one : the same date twice is one date
            $startKey = $iterator->getDtStart()->getTimestamp();
            if (!isset($seen[$startKey]) && (!isset($occurrence->STATUS) || strtoupper((string) $occurrence->STATUS) !== 'CANCELLED')) {
                $seen[$startKey] = true;
                [$first, $last, $fullday] = dolical_caldav_dates($occurrence);
                if ($fullday) {
                    // The library gives the end of a date as its start plus a length in seconds : across a change of
                    // time it is an hour off midnight, and the date would lose or win a day
                    $next = $iterator->getDtEnd()->setTimezone($zone)->modify('+12 hours')->setTime(0, 0);
                    $day  = (new DateTimeImmutable('@' . $first))->setTimezone($zone);
                    $last = ($next > $day ? $next->modify('-1 second') : $day->setTime(23, 59, 59))->getTimestamp();
                }
                $occurrences[] = [
                    $first,
                    $last,
                    'label'    => isset($occurrence->SUMMARY) ? trim((string) $occurrence->SUMMARY) : $read['label'],
                    'location' => isset($occurrence->LOCATION) ? trim((string) $occurrence->LOCATION) : $read['location'],
                    'note'     => isset($occurrence->DESCRIPTION) ? (string) $occurrence->DESCRIPTION : $read['note'],
                ];
                if (count($occurrences) > DOLICAL_RECURRENCE_MAX + 1) {
                    array_shift($occurrences);
                }
            }
            $iterator->next();
        }
    } catch (Exception $exception) {
        dol_syslog(__FUNCTION__ . ' ' . $exception->getMessage(), LOG_WARNING);
        $occurrences = [];
    } finally {
        \Sabre\VObject\Settings::$maxRecurrences = $limit;
    }

    return $occurrences;
}

/**
 * The type of the events created from a phone or an imported file : the default type of the agenda when it uses the
 * types, the generic "Other" otherwise (what dolical_save_event() makes of any type then)
 *
 * @return string Code of the type
 */
function dolical_caldav_type(): string
{
    $type = getDolGlobalString('AGENDA_USE_EVENT_TYPE_DEFAULT', 'AC_RDV');
    // What dolical_save_event() writes of it, "Other" included when the type is no longer active
    $asked = getDolGlobalString('AGENDA_USE_EVENT_TYPE') && isset(dolical_get_event_types()[$type]) ? $type : 'AC_RDV';

    return dolical_event_type_for($asked);
}

/**
 * Create the events of an iCalendar object, sent by a phone or read from an imported file : one, or a series with
 * the dates its rule and its extra dates give, the answers already given and the alarm of the owner
 *
 * @param  User       $user   Person acting : the one synchronizing, or the one importing
 * @param  string     $uri    File name of the event in the calendar
 * @param  array      $read   From dolical_caldav_read(), read with the address of the owner ; 'extra' : text added to
 *                            every description, 'percent' : status, to do (0) when not given
 * @param  User|null  $owner    Person whose agenda gets the event, the one acting when null
 * @param  int        $until    Last start of a series ; a year after its first date when 0
 * @param  array|null $people   From dolical_caldav_people(), when already found
 * @param  int        $agendaId Team agenda that gets the event instead of a person : no owner, nobody answers nor
 *                              gets an alarm for it
 * @return int                  Id of the event, < 0 on error
 */
function dolical_caldav_create(User $user, string $uri, array $read, ?User $owner = null, int $until = 0, ?array $people = null, int $agendaId = 0): int
{
    global $db, $langs;

    $owner = $owner ?? $user;
    if ($agendaId > 0) {
        $read['alarm'] = null;
    }

    // A series : the dates as the rule computes them, its extra dates and exceptions included. Read before anything
    // is written : a phone sends again what failed, it must not leave half a series behind
    $occurrences = [];
    if ($read['rrule'] !== '' || isset($read['vevent']->RDATE)) {
        $occurrences = dolical_caldav_occurrences($read, $until > 0 ? $until : (new DateTimeImmutable('@' . $read['start']))->modify('+1 year')->getTimestamp());
        if (!empty($occurrences)) {
            // The series starts with the first date kept : the first one of the rule may be cancelled, or too old, or
            // changed on its own
            $first            = array_shift($occurrences);
            $read['start']    = $first[0];
            $read['end']      = $first[1];
            $read['label']    = $first['label'];
            $read['location'] = $first['location'];
            $read['note']     = $first['note'];
        }
    }
    // What the importer adds to every description (people outside the instance, categories, links)
    $extra = trim((string) ($read['extra'] ?? ''));
    $note  = function (string $text) use ($extra): string {
        return trim(trim($text) . ($extra !== '' ? "\n\n" . $extra : ''));
    };

    $people = $people ?? dolical_caldav_people($read['emails'], $user, $agendaId > 0 ? 0 : (int) $owner->id, $read['names'] ?? []);
    $typeCode = dolical_caldav_type();

    $event          = new ActionComm($db);
    $event->ref_ext = dol_trunc('dav:' . $uri . '|' . $read['uid'], 255, 'right', 'UTF-8', 1);
    $data           = [
        'label'        => $read['label'] !== '' ? $read['label'] : $langs->transnoentities('DoliCalUntitled'),
        'type_code'    => $typeCode,
        'fullday'      => $read['fullday'] ? 1 : 0,
        'start'        => $read['start'],
        'end'          => $read['end'],
        'location'     => $read['location'],
        'percent'      => (int) ($read['percent'] ?? 0),
        'busy'         => $read['busy'] ? 1 : 0,
        'owner_id'     => $agendaId > 0 ? dolical_agenda_key($agendaId) : (int) $owner->id,
        'user_ids'     => $people['users'],
        'socid'        => $people['socid'],
        'contact_ids'  => $people['contacts'],
        'project_id'   => 0,
        'elements'     => [],
        'note'         => $note($read['note']),
        'note_changed' => 1,
    ];
    // Private on the phone, or in the file imported (CLASS:PRIVATE of Google, Outlook...)
    if (!empty($read['private'])) {
        $data['private'] = 1;
    }
    $id = dolical_save_event($event, $data, $user);
    if ($id <= 0) {
        return -1;
    }

    // The answers already given, before the dates of the series, which copy them : the owner's when he is the one
    // acting (a colleague's agenda imported does not answer for him), the others as dolical_caldav_people() kept them
    if (!empty($read['answer']) && $agendaId === 0 && (int) $owner->id === (int) $user->id) {
        dolical_caldav_set_answer($event, (int) $owner->id, (int) $read['answer']);
    }
    foreach ($people['answers']['user'] as $userId => $answer) {
        if ($answer !== 0) {
            dolical_caldav_set_answer($event, (int) $userId, $answer);
        }
    }
    foreach ($people['answers']['socpeople'] as $contactId => $answer) {
        if ($answer !== 0 && isset($event->socpeopleassigned[$contactId])) {
            $db->query('UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . ((int) $answer) . ' WHERE fk_actioncomm = ' . ((int) $id) . " AND element_type = 'socpeople' AND fk_element = " . ((int) $contactId));
        }
    }

    $event->fetch($id);
    if ($read['alarm'] !== null) {
        dolical_caldav_set_alarm($event, $read['alarm'], $owner);
    }

    if (!empty($occurrences)) {
        // Extra dates without a rule make a series of their own dates only
        $last = end($occurrences);
        dolical_set_series([$id], dolical_new_recurid($id), $read['rrule'] !== '' ? dolical_recurrence_normalize($read['rrule']) : '', (int) $last[0]);
        $event->fetch($id);
        foreach (dolical_create_occurrences($event, $occurrences, $user) as $index => $occurrenceId) {
            $occurrence = $occurrences[$index];
            // A date changed on its own keeps its own text, written the way dolical_save_event() writes it
            if ($occurrence['label'] !== $read['label'] || $occurrence['location'] !== $read['location'] || $occurrence['note'] !== $read['note']) {
                $label    = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', sanitizeVal($occurrence['label'], 'alphanohtml')));
                $location = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', sanitizeVal($occurrence['location'], 'alphanohtml')));
                $sql      = 'UPDATE ' . MAIN_DB_PREFIX . "actioncomm SET label = '" . $db->escape(dol_trunc($label !== '' ? $label : $event->label, 255, 'right', 'UTF-8', 1)) . "',";
                $sql     .= " location = '" . $db->escape(dol_trunc($location, 128, 'right', 'UTF-8', 1)) . "',";
                $sql     .= " note = '" . $db->escape(sanitizeVal($note($occurrence['note']), 'restricthtml')) . "'";
                $sql     .= ' WHERE id = ' . ((int) $occurrenceId);
                $db->query($sql);
            }
            $copy = new ActionComm($db);
            if ($read['alarm'] !== null && $copy->fetch($occurrenceId) > 0) {
                dolical_caldav_set_alarm($copy, $read['alarm'], $owner);
            }
        }
    }

    return $id;
}

/**
 * What the phone changed in the event itself, against what it was given : title, dates, place, availability and
 * description. Not the answer of the person nor his alarm, which are his own
 *
 * @param  array      $before From dolical_caldav_read(), on what the phone was given
 * @param  array      $read   From dolical_caldav_read(), on what the phone sent
 * @param  array      $data   Values of the event, from dolical_event_values()
 * @return array|null         The values with what the phone changed, null when it changed none of them
 */
function dolical_caldav_changed_values(array $before, array $read, array $data): ?array
{
    $changed = false;
    if ($read['label'] !== $before['label']) {
        $data['label'] = $read['label'] !== '' ? $read['label'] : $data['label'];
        $changed       = true;
    }
    if ($read['start'] !== $before['start'] || $read['end'] !== $before['end'] || $read['fullday'] !== $before['fullday']) {
        $data['start']   = $read['start'];
        $data['end']     = $read['end'];
        $data['fullday'] = $read['fullday'] ? 1 : 0;
        $changed         = true;
    }
    if ($read['location'] !== $before['location']) {
        $data['location'] = $read['location'];
        $changed          = true;
    }
    if ($read['busy'] !== $before['busy']) {
        $data['busy'] = $read['busy'] ? 1 : 0;
        $changed      = true;
    }
    // Only a phone that says it : one that leaves the property out keeps the event as it was
    if (isset($read['private']) && $read['private'] !== !empty($before['private'])) {
        $data['private'] = $read['private'] ? 1 : 0;
        $changed         = true;
    }
    if (trim($read['note']) !== trim($before['note'])) {
        // The report travels under the description : what the phone changed is the description above it
        $note = "\n" . $read['note'];
        $mark = strpos($note, "\n" . dolical_caldav_report_mark());
        if ($mark !== false) {
            $note = substr($note, 0, $mark);
        }
        $data['note']         = trim($note);
        $data['note_changed'] = 1;
        $changed              = true;
    }

    return $changed ? $data : null;
}

/**
 * Whether the phone changed an event the person may not change (dolical_can_edit_event()), such as the event of a
 * colleague he takes part in. Only his answer and his alarm would be kept, and the next synchronization would put the
 * rest back on the phone without a word : the phone is refused instead, and says so
 *
 * @param  User       $user   Person synchronizing
 * @param  ActionComm $event  Event, resources loaded
 * @param  string     $served iCalendar object the phone was given
 * @param  array      $read   From dolical_caldav_read()
 * @return bool
 */
function dolical_caldav_forbidden_change(User $user, ActionComm $event, string $served, array $read): bool
{
    if (dolical_can_edit_event($user, $event)) {
        return false;
    }

    return dolical_caldav_changed_values(dolical_caldav_read($served, (string) $user->email), $read, dolical_event_values($event)) !== null;
}

/**
 * Write back what a phone changed : only what differs from what it was given, the rest of the event (documents,
 * third party, project, people without email...) stays as it is. Whoever may not change the event only answers
 * and sets his own reminder (a phone that changed more is refused before : dolical_caldav_forbidden_change())
 *
 * @param  User       $user      Person synchronizing
 * @param  ActionComm $event     Event, resources loaded
 * @param  string     $served    iCalendar object the phone was given
 * @param  array      $read      From dolical_caldav_read()
 * @param  bool       $ownAgenda Whether the phone changed it in the agenda of the person : the alarms of the agenda
 *                               of a colleague are his, they stay as they are
 * @return int                   > 0 when done
 */
function dolical_caldav_update(User $user, ActionComm $event, string $served, array $read, bool $ownAgenda = true): int
{
    $before = dolical_caldav_read($served, (string) $user->email);

    if ($read['answer'] !== null && $read['answer'] !== $before['answer'] && (int) $event->userownerid !== (int) $user->id) {
        dolical_caldav_set_answer($event, (int) $user->id, (int) $read['answer']);
    }
    if ($ownAgenda && $read['alarm'] !== $before['alarm']) {
        dolical_caldav_set_alarm($event, $read['alarm'], $user);
    }

    if (!dolical_can_edit_event($user, $event)) {
        return 1;
    }

    $data = dolical_caldav_changed_values($before, $read, dolical_event_values($event));
    if ($data === null) {
        return 1;
    }
    // Made private by the people of the event only, as in the form : someone else would hide it from himself
    if (array_key_exists('private', $data) && !dolical_is_event_mine($user, $event)) {
        unset($data['private']);
    }

    $result = dolical_save_event($event, $data, $user);
    if ($result > 0) {
        dolical_shift_reminders($event);
    }

    return $result;
}

/**
 * Whether a person may delete an event from his phone : not a private event of someone else, and in his own agenda only
 * what is his or what the right on the events of everyone gives. What a share gives on another agenda is not used there :
 * the participant of a meeting of someone else only declines it, even where she plans that person's agenda
 *
 * @param  User       $user      Person synchronizing
 * @param  ActionComm $event     Event, resources loaded
 * @param  bool       $ownAgenda Whether the event is removed from his own agenda
 * @return bool
 */
function dolical_caldav_may_delete(User $user, ActionComm $event, bool $ownAgenda): bool
{
    if (!$ownAgenda) {
        return dolical_can_delete_event($user, $event);
    }
    if (dolical_is_hidden_from($user, $event)) {
        return false;
    }

    return (($event->authorid == $user->id || $event->userownerid == $user->id) && dolical_access_can_delete($user, (int) $user->id)) || dolical_access_all($user, 'delete');
}

/**
 * Remove an event from the phone : deleted by whoever may, declined by the others, gone from his calendar either way
 *
 * @param  User       $user      Person synchronizing
 * @param  ActionComm $event     Event, resources loaded
 * @param  bool       $ownAgenda Whether the event is removed from his own agenda (dolical_caldav_may_delete())
 * @return bool
 */
function dolical_caldav_delete(User $user, ActionComm $event, bool $ownAgenda = false): bool
{
    if (dolical_caldav_may_delete($user, $event, $ownAgenda)) {
        return dolical_delete_event_series($event, 'one', $user)['success'];
    }
    dolical_caldav_set_answer($event, (int) $user->id, -1);

    return true;
}
