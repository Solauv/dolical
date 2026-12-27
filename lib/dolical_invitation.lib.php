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
 * \file    lib/dolical_invitation.lib.php
 * \ingroup dolical
 * \brief   Invitations by email : signed answer link, iCalendar file, mails, answers and their trace.
 *
 * Nothing new is stored. The answer of each participant is the native answer_status of
 * llx_actioncomm_resources ; a person invited by a plain email becomes a native contact ; every invitation sent
 * and every answer received leaves an automatic event (AC_OTH_AUTO) linked to the event, carrying the email, as
 * Dolibarr does for the documents it sends. The link needs no storage either : it is signed with the unique key
 * of the instance, for one person and one event.
 */

require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';
require_once __DIR__ . '/dolical_event.lib.php';
require_once __DIR__ . '/dolical_visio.lib.php';

/**
 * Codes of the automatic events left by the invitations
 */
const DOLICAL_CODE_INVITE = 'AC_DOLICAL_INVITE';
const DOLICAL_CODE_UPDATE = 'AC_DOLICAL_UPDATE';
const DOLICAL_CODE_REMIND = 'AC_DOLICAL_REMIND';
const DOLICAL_CODE_CANCEL = 'AC_DOLICAL_CANCEL';
const DOLICAL_CODE_ANSWER = 'AC_DOLICAL_ANSWER';
// Reminder of an appointment booked online, before it starts : apart from the reminders of the guests without answer
const DOLICAL_CODE_BOOKING_REMIND = 'AC_DOLICAL_BOOKREMIND';

/**
 * What each kind of mail needs : its code of trace, its template type, its texts, whether it carries the answer
 * link, and how the iCalendar file treats the copy the person already has
 */
const DOLICAL_MAIL_MODES = [
    'invitation' => ['code' => DOLICAL_CODE_INVITE, 'template' => 'dolical_invitation', 'subject' => 'DoliCalMailInvitationSubject', 'intro' => 'DoliCalMailInvitationIntro', 'note' => 'DoliCalMailInvitationNote', 'trace' => 'DoliCalTraceInvitationSent', 'answer' => true, 'method' => 'PUBLISH', 'bump' => 0],
    'update'     => ['code' => DOLICAL_CODE_UPDATE, 'template' => 'dolical_update', 'subject' => 'DoliCalMailUpdateSubject', 'intro' => 'DoliCalMailUpdateIntro', 'note' => 'DoliCalMailInvitationNote', 'trace' => 'DoliCalTraceUpdateSent', 'answer' => true, 'method' => 'PUBLISH', 'bump' => 1],
    'reminder'   => ['code' => DOLICAL_CODE_REMIND, 'template' => 'dolical_reminder', 'subject' => 'DoliCalMailReminderSubject', 'intro' => 'DoliCalMailReminderIntro', 'note' => 'DoliCalMailInvitationNote', 'trace' => 'DoliCalTraceReminderSent', 'answer' => true, 'method' => 'PUBLISH', 'bump' => 0],
    'cancel'     => ['code' => DOLICAL_CODE_CANCEL, 'template' => 'dolical_cancel', 'subject' => 'DoliCalMailCancelSubject', 'intro' => 'DoliCalMailCancelIntro', 'note' => 'DoliCalMailCancelNote', 'trace' => 'DoliCalTraceCancelSent', 'answer' => false, 'method' => 'CANCEL', 'bump' => 1],
];

/**
 * Signature of an answer link : one person ('u' user, 'c' contact) for one event of one entity
 *
 * @param  int    $entity   Entity of the event
 * @param  int    $eventId  Id of the event
 * @param  string $kind     'u' or 'c'
 * @param  int    $personId Id of the user or of the contact
 * @return string
 */
function dolical_invitation_signature(int $entity, int $eventId, string $kind, int $personId): string
{
    return substr(hash_hmac('sha256', 'dolical-invitation|' . $entity . '|' . $eventId . '|' . $kind . '|' . $personId, dolical_invitation_secret()), 0, 40);
}

/**
 * Secret of the public links (answers to invitations, booking pages) : the secret of the module when it was made
 * once, else the unique id of the instance, else a random secret of the module, made once. Nothing anyone could
 * guess from the setup. The secret of the module wins over the unique id so that the links already sent keep
 * working when an old installation gets a unique id in its conf.php later
 *
 * @return string
 */
function dolical_invitation_secret(): string
{
    global $conf, $db;

    $secret = getDolGlobalString('DOLICAL_INVITATION_SECRET');
    if ($secret !== '') {
        return $secret;
    }

    if (!empty($conf->file->instance_unique_id)) {
        return $conf->file->instance_unique_id;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/admin.lib.php';
    $secret = bin2hex(random_bytes(32));
    dolibarr_set_const($db, 'DOLICAL_INVITATION_SECRET', $secret, 'chaine', 0, '', 0);

    return $secret;
}

/**
 * Public link a person follows to answer
 *
 * @param  ActionComm $event    Event
 * @param  string     $kind     'u' or 'c'
 * @param  int        $personId Id of the user or of the contact
 * @param  bool       $ics      Link to the iCalendar file instead of the page
 * @param  int        $oneDate  One date of a series, answered alone : the start it had in the series. 0 for the series
 * @return string               Absolute URL
 */
function dolical_invitation_url(ActionComm $event, string $kind, int $personId, bool $ics = false, int $oneDate = 0): string
{
    global $conf;

    $entity = (int) (!empty($event->entity) ? $event->entity : $conf->entity);
    $params = ['e' => (int) $event->id, 'k' => $kind, 'p' => $personId, 'entity' => $entity, 's' => dolical_invitation_signature($entity, (int) $event->id, $kind, $personId)];
    // Not signed : it only makes the answer of the person count for fewer dates
    if ($oneDate > 0) {
        $params['d'] = $oneDate;
    }
    if ($ics) {
        $params['ics'] = 1;
    }

    return dol_buildpath('/dolical/public/invitation.php', 3) . '?' . http_build_query($params);
}

/**
 * Time zone the dates are written in when no browser tells it : mails, public page
 *
 * @return string
 */
function dolical_reference_timezone(): string
{
    $zones = timezone_identifiers_list();
    if (!empty($_SESSION['dol_tz_string']) && in_array($_SESSION['dol_tz_string'], $zones, true)) {
        return $_SESSION['dol_tz_string'];
    }
    $zone = getDolGlobalString('DOLICAL_TIMEZONE', 'Europe/Paris');

    return in_array($zone, $zones, true) ? $zone : date_default_timezone_get();
}

/**
 * dol_print_date() in a given time zone
 *
 * @param  int    $timestamp Date
 * @param  string $format    Format of dol_print_date()
 * @param  string $zone      Time zone, the reference one by default
 * @return string
 */
function dolical_print_date(int $timestamp, string $format, string $zone = ''): string
{
    try {
        $offset = (new DateTimeZone($zone !== '' ? $zone : dolical_reference_timezone()))->getOffset(new DateTime('@' . $timestamp));
    } catch (Exception $exception) {
        $offset = 0;
    }

    return dol_print_date($timestamp + $offset, $format, 'gmt');
}

/**
 * A day in words, without leading zero : « mardi 3 novembre 2026 ». French writes the day and the month in
 * lower case, Dolibarr translates them with a capital
 *
 * @param  int    $timestamp Date
 * @return string
 */
function dolical_print_day(int $timestamp): string
{
    global $langs;

    $text = dolical_print_date($timestamp, '%A') . ' ' . ((int) dolical_print_date($timestamp, '%d')) . ' ' . dolical_print_date($timestamp, '%B %Y');

    return strpos((string) $langs->defaultlang, 'fr') === 0 ? dol_strtolower($text) : $text;
}

/**
 * When the event takes place, in words : « mercredi 28 octobre 2026, 11:00 – 12:30 »
 *
 * @param  ActionComm $event Event
 * @return string
 */
function dolical_event_when(ActionComm $event): string
{
    global $langs;

    $start   = (int) $event->datep;
    $end     = (int) ($event->datef ?: $event->datep);
    $sameDay = dolical_print_date($start, '%Y%m%d') === dolical_print_date($end, '%Y%m%d');

    if ($event->fulldayevent) {
        $text = dolical_print_day($start);
        if (!$sameDay) {
            $text .= ' → ' . dolical_print_day($end);
        }
        return $text . ' (' . $langs->transnoentities('DoliCalAllDay') . ')';
    }
    if ($sameDay) {
        return dolical_print_day($start) . ', ' . dolical_print_date($start, '%H:%M') . ' – ' . dolical_print_date($end, '%H:%M');
    }

    return dolical_print_day($start) . ' ' . dolical_print_date($start, '%H:%M') . ' → ' . dolical_print_day($end) . ' ' . dolical_print_date($end, '%H:%M');
}

/**
 * When a series takes place, in words : « Toutes les semaines le lundi, 10:00 – 11:00, du lundi 2 novembre 2026
 * au lundi 28 décembre 2026 »
 *
 * @param  ActionComm $event First event of the series
 * @return string
 */
function dolical_series_when(ActionComm $event): string
{
    global $langs;

    require_once __DIR__ . '/dolical_recurrence.lib.php';

    $start = (int) $event->datep;
    $end   = (int) ($event->datef ?: $event->datep);
    $text  = dolical_recurrence_label((string) $event->recurrule, $start);
    if ($text === '') {
        return dolical_event_when($event);
    }
    $text .= ', ' . ($event->fulldayevent ? $langs->transnoentities('DoliCalAllDay') : dolical_print_date($start, '%H:%M') . ' – ' . dolical_print_date($end, '%H:%M'));
    // The last date there is, rather than the end of the rule : a series cut the day before a monday ends on a sunday
    $dates = !empty($event->id) ? dolical_series_occurrences($event) : [];
    $last  = !empty($dates) ? (int) max($dates) : (int) $event->recurdateend;
    if ($last > $start) {
        return $text . ', ' . $langs->transnoentities('DoliCalSeriesFromTo', dolical_print_day($start), dolical_print_day($last));
    }

    return $text . ', ' . $langs->transnoentities('DoliCalSeriesFrom', dolical_print_day($start));
}

/**
 * Events the invitations of an event are counted on : all the dates of its series, the traces of a series
 * belonging to the date they were sent from
 *
 * @param  ActionComm $event Event
 * @return int[]
 */
function dolical_invitation_scope(ActionComm $event): array
{
    if (empty($event->recurid)) {
        return [(int) $event->id];
    }

    return array_values(array_unique(array_merge([(int) $event->id], array_keys(dolical_series_occurrences($event)))));
}

/**
 * People an invitation can be sent to : the participants with an email, the organizer excepted
 *
 * @param  ActionComm $event    Event, resources loaded
 * @param  string     $kind     Only this person : 'u' or 'c', all of them when empty
 * @param  int        $personId Only this person : id of the user or of the contact
 * @return array                [['kind', 'id', 'name', 'email', 'status']]
 */
function dolical_invitation_recipients(ActionComm $event, string $kind = '', int $personId = 0): array
{
    $recipients = [];
    foreach (dolical_get_event_participants($event)['people'] as $person) {
        $personKind = $person['kind'] === 'user' ? 'u' : 'c';
        if ($person['owner'] || $person['email'] === '' || !isValidEmail($person['email'])) {
            continue;
        }
        if ($kind !== '' && ($personKind !== $kind || $person['id'] !== $personId)) {
            continue;
        }
        $recipients[] = ['kind' => $personKind, 'id' => $person['id'], 'name' => $person['name'], 'email' => $person['email'], 'status' => (int) $person['status']];
    }

    return $recipients;
}

/**
 * The recipients already invited by email : only them have the event in their calendar
 *
 * @param  array $recipients From dolical_invitation_recipients()
 * @param  array $history    From dolical_invitation_history()
 * @return array
 */
function dolical_invited_only(array $recipients, array $history): array
{
    return array_values(array_filter($recipients, function ($recipient) use ($history) {
        return isset($history[dol_strtolower($recipient['email'])]);
    }));
}

/**
 * Whether new dates really change when the event takes place : whole days compared as days, hours to the minute, the
 * inputs of the form give no second
 *
 * @param  ActionComm $event  Event, with its present dates
 * @param  int        $start  New start
 * @param  int        $end    New end
 * @param  bool       $allDay Whether it now lasts all day
 * @return bool
 */
function dolical_date_changes(ActionComm $event, int $start, int $end, bool $allDay): bool
{
    if ($allDay !== !empty($event->fulldayevent)) {
        return true;
    }
    $format = $allDay ? '%Y%m%d' : '%Y%m%d%H%M';
    $before = [(int) $event->datep, (int) ($event->datef ?: $event->datep)];
    foreach ([$start, max($start, $end)] as $index => $date) {
        if (dolical_print_date($date, $format) !== dolical_print_date($before[$index], $format)) {
            return true;
        }
    }

    return false;
}

/**
 * The people counting on the date of an event : the ones who answered, and the ones invited by email who have not yet.
 * Neither the organizer, nor the user who changes the date
 *
 * @param  ActionComm $event Event, resources loaded
 * @param  User       $user  Current user
 * @return array             ['u12' => ['kind', 'id', 'name', 'status', 'reachable' => has an address, 'booked' => took
 *                           this appointment online]]
 */
function dolical_date_guests(ActionComm $event, User $user): array
{
    require_once __DIR__ . '/dolical_booking.lib.php';

    $history   = dolical_invitation_history($event);
    $isBooking = dolical_booking_is_booking($event);
    $guests    = [];
    foreach (dolical_get_event_participants($event)['people'] as $person) {
        $kind = $person['kind'] === 'user' ? 'u' : 'c';
        if ($person['owner'] || ($kind === 'u' && $person['id'] === (int) $user->id)) {
            continue;
        }
        if ((int) $person['status'] === 0 && !isset($history[dol_strtolower($person['email'])])) {
            continue;
        }
        $guests[$kind . $person['id']] = [
            'kind'      => $kind,
            'id'        => (int) $person['id'],
            'name'      => $person['name'],
            'status'    => (int) $person['status'],
            'reachable' => $person['email'] !== '' && isValidEmail($person['email']),
            'booked'    => $isBooking && $kind === 'c',
        ];
    }

    return $guests;
}

/**
 * The same people for the window that asks whether to tell them (js : util.askGuests) : no address goes to the browser
 *
 * @param  array $guests From dolical_date_guests()
 * @return array         [['name', 'state' => accepted|tentative|declined|pending, 'label', 'reachable']]
 */
function dolical_date_guests_view(array $guests): array
{
    global $langs;

    $answers = [1 => ['accepted', 'DoliCalAnswerAccepted'], 2 => ['tentative', 'DoliCalAnswerTentative'], -1 => ['declined', 'DoliCalAnswerDeclined'], 0 => ['pending', 'DoliCalAnswerPending']];

    return array_values(array_map(function ($guest) use ($answers, $langs) {
        [$state, $labelKey] = $answers[$guest['status']] ?? $answers[0];
        $label              = $langs->transnoentities($guest['booked'] ? 'DoliCalMoveGuestsBooked' : $labelKey);
        if (!$guest['reachable']) {
            $label .= ', ' . $langs->transnoentities('DoliCalNoEmail');
        }
        return ['name' => $guest['name'], 'state' => $state, 'label' => $label, 'reachable' => $guest['reachable']];
    }, $guests));
}

/**
 * The answers given for another date : back to « waiting », each one answers again. The customer of an appointment
 * booked online keeps his : his page offers to cancel the appointment, not to accept it
 *
 * @param  array $guests   From dolical_date_guests()
 * @param  int[] $eventIds Events whose date changed
 * @return bool
 */
function dolical_reset_answers(array $guests, array $eventIds): bool
{
    global $db;

    $done = true;
    foreach (['u' => 'user', 'c' => 'socpeople'] as $kind => $type) {
        $ids = array_column(array_filter($guests, function ($guest) use ($kind) {
            return $guest['kind'] === $kind && !$guest['booked'];
        }), 'id');
        if (empty($ids) || empty($eventIds)) {
            continue;
        }
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . "actioncomm_resources SET answer_status = 0 WHERE element_type = '" . $type . "'";
        $sql .= ' AND fk_element IN (' . $db->sanitize(implode(',', $ids)) . ') AND fk_actioncomm IN (' . $db->sanitize(implode(',', $eventIds)) . ')';
        $done = $db->query($sql) && $done;
    }

    return $done;
}

/**
 * Whether a person has already answered for other dates to come of the series of an event
 *
 * @param  ActionComm $event    Event
 * @param  string     $kind     'u' or 'c'
 * @param  int        $personId Id of the user or of the contact
 * @return bool
 */
function dolical_answered_other_dates(ActionComm $event, string $kind, int $personId): bool
{
    global $db;

    $now   = dol_now();
    $dates = array_diff(array_keys(array_filter(dolical_series_occurrences($event), function ($start) use ($now) {
        return $start >= $now;
    })), [(int) $event->id]);
    if (empty($dates)) {
        return false;
    }
    $sql   = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . "actioncomm_resources WHERE element_type = '" . ($kind === 'u' ? 'user' : 'socpeople') . "'";
    $sql  .= ' AND fk_element = ' . ((int) $personId) . ' AND answer_status <> 0 AND fk_actioncomm IN (' . $db->sanitize(implode(',', $dates)) . ')';
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj && (int) $obj->nb > 0;
}

/**
 * Last mail sent to each address, read from the automatic events left by the sendings
 *
 * @param  ActionComm $event Event
 * @param  string[]   $codes Kinds of mails, the invitations and their changes by default
 * @return array             [lowercase email => timestamp]
 */
function dolical_invitation_history(ActionComm $event, array $codes = [DOLICAL_CODE_INVITE, DOLICAL_CODE_UPDATE, DOLICAL_CODE_REMIND]): array
{
    global $db;

    $sql  = 'SELECT email_to, datep FROM ' . MAIN_DB_PREFIX . 'actioncomm';
    $sql .= ' WHERE fk_element IN (' . $db->sanitize(implode(',', dolical_invitation_scope($event))) . ") AND elementtype = 'action'";
    $sql .= " AND code IN ('" . implode("', '", array_map([$db, 'escape'], $codes)) . "')";
    $sql .= ' ORDER BY datep ASC';

    $history = [];
    $resql   = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $history[dol_strtolower(trim((string) $obj->email_to))] = (int) $db->jdate($obj->datep);
        }
        $db->free($resql);
    }

    return $history;
}

/**
 * Version of the event for the calendars : how many times its change was sent to the participants
 *
 * @param  ActionComm $event Event
 * @return int
 */
function dolical_invitation_sequence(ActionComm $event): int
{
    global $db;

    $sql   = 'SELECT COUNT(DISTINCT datep) as nb FROM ' . MAIN_DB_PREFIX . 'actioncomm';
    $sql  .= ' WHERE fk_element IN (' . $db->sanitize(implode(',', dolical_invitation_scope($event))) . ") AND elementtype = 'action' AND code = '" . DOLICAL_CODE_UPDATE . "'";
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ? (int) $obj->nb : 0;
}

/**
 * VTIMEZONE of a zone over a period : one part for each change of time, as PHP knows them
 *
 * @param  string   $zone Time zone
 * @param  int      $from Start of the period
 * @param  int      $to   End of the period
 * @return string[]       Lines of the component
 */
function dolical_ics_timezone(string $zone, int $from, int $to): array
{
    try {
        $timezone = new DateTimeZone($zone);
    } catch (Exception $exception) {
        return [];
    }
    $offset = function (int $seconds): string {
        return ($seconds < 0 ? '-' : '+') . sprintf('%02d%02d', intdiv(abs($seconds), 3600), intdiv(abs($seconds) % 3600, 60));
    };

    $transitions = $timezone->getTransitions($from - 366 * 86400, $to + 366 * 86400);
    $lines       = ['BEGIN:VTIMEZONE', 'TZID:' . $zone];
    $previous    = null;
    foreach ($transitions as $transition) {
        if ($previous !== null) {
            $kind    = $transition['isdst'] ? 'DAYLIGHT' : 'STANDARD';
            $lines[] = 'BEGIN:' . $kind;
            // The local time the change happens at, read on the clock before it
            $lines[] = 'DTSTART:' . gmdate('Ymd\THis', $transition['ts'] + $previous['offset']);
            $lines[] = 'TZOFFSETFROM:' . $offset((int) $previous['offset']);
            $lines[] = 'TZOFFSETTO:' . $offset((int) $transition['offset']);
            $lines[] = 'TZNAME:' . $transition['abbr'];
            $lines[] = 'END:' . $kind;
        }
        $previous = $transition;
    }
    // A zone without change of time : its offset alone
    if (count($lines) === 2 && $previous !== null) {
        $lines = array_merge($lines, ['BEGIN:STANDARD', 'DTSTART:19700101T000000', 'TZOFFSETFROM:' . $offset((int) $previous['offset']), 'TZOFFSETTO:' . $offset((int) $previous['offset']), 'TZNAME:' . $previous['abbr'], 'END:STANDARD']);
    }
    $lines[] = 'END:VTIMEZONE';

    return $lines;
}

/**
 * Identifier of an event for the calendars : the same in the invitations and in the synchronization, the one the
 * phone chose for an event created on it
 *
 * @param  ActionComm $event  Event
 * @param  bool       $series The identifier of its whole series
 * @return string
 */
function dolical_event_uid(ActionComm $event, bool $series = false): string
{
    global $conf;

    $host   = parse_url(DOL_MAIN_URL_ROOT, PHP_URL_HOST) ?: 'dolibarr';
    $entity = (int) ($event->entity ?: $conf->entity);
    if ($series && !empty($event->recurid)) {
        // A series made here is named after its first event : it keeps the identifier of that event
        if (preg_match('/^ev(\d+)$/', (string) $event->recurid, $matches)) {
            return 'dolical-' . $entity . '-' . $matches[1] . '@' . $host;
        }
        return 'dolical-' . $entity . '-r' . preg_replace('/[^A-Za-z0-9-]/', '', (string) $event->recurid) . '@' . $host;
    }
    $dav = dolical_dav_reference($event);
    if ($dav['uid'] !== '') {
        // Given by a phone : one line of printable text, or it would add lines to the iCalendar file
        return preg_replace('/[\x00-\x1F\x7F]/', '', $dav['uid']);
    }

    return 'dolical-' . $entity . '-' . ((int) $event->id) . '@' . $host;
}

/**
 * Id of the event an identifier of the calendars stands for, whoever may read it : the checks are the caller's
 *
 * @param  string $uid Identifier, as in an invitation
 * @return int         Id, 0 when it is not one of ours
 */
function dolical_event_id_from_uid(string $uid): int
{
    global $conf, $db;

    $uid  = trim($uid);
    $host = parse_url(DOL_MAIN_URL_ROOT, PHP_URL_HOST) ?: 'dolibarr';
    $id   = 0;
    if (preg_match('/^dolical-(\d+)-(r?)([A-Za-z0-9-]+)@(.+)$/', $uid, $matches)) {
        if ((int) $matches[1] !== (int) $conf->entity || strcasecmp($matches[4], $host) !== 0) {
            return 0;
        }
        if ($matches[2] === '') {
            $id = (int) $matches[3];
        } else {
            $sql  = 'SELECT id FROM ' . MAIN_DB_PREFIX . "actioncomm WHERE recurid = '" . $db->escape($matches[3]) . "'";
            // getRow() adds its LIMIT : a second one made the query fail
            $sql .= ' AND entity IN (' . getEntity('agenda') . ') ORDER BY (datep < ' . "'" . $db->idate(dol_now()) . "'" . '), datep';
            $row  = $db->getRow($sql);
            $id   = is_object($row) ? (int) $row->id : 0;
        }
    } elseif ($uid !== '' && strlen($uid) <= 255 && !preg_match('/[\x00-\x1F\x7F]/', $uid)) {
        // Made on a phone : the identifier it chose, kept after the address of the event (dolical_dav_reference())
        $sql  = 'SELECT id FROM ' . MAIN_DB_PREFIX . "actioncomm WHERE ref_ext LIKE 'dav:%|" . $db->escape($db->escapeforlike($uid)) . "'";
        $sql .= ' AND entity IN (' . getEntity('agenda') . ') ORDER BY id';
        $row  = $db->getRow($sql);
        $id   = is_object($row) ? (int) $row->id : 0;
    }

    return $id;
}

/**
 * Event of this Dolibarr an identifier of the calendars stands for (dolical_event_uid()) : an event, a series (its
 * next date, else its first), or an event a phone created. Null when it is not one of ours or the user may not read it
 *
 * @param  string $uid  Identifier, as in an invitation
 * @param  User   $user Current user
 * @return ActionComm|null
 */
function dolical_event_from_uid(string $uid, User $user): ?ActionComm
{
    $id = dolical_event_id_from_uid($uid);

    return $id > 0 ? dolical_load_event($id, $user) : null;
}

/**
 * iCalendar file of the event, to add it to any calendar. Published, not requested : the answer goes through
 * the link, the buttons of the mail clients would only write to the organizer
 *
 * @param  ActionComm $event     Event
 * @param  User       $organizer Organizer
 * @param  string     $url       Answer link of the person
 * @param  int        $sequence  Version of the event : the number of changes sent, so that a calendar replaces its copy
 * @param  string     $method    'PUBLISH', or 'CANCEL' to take the event out of the calendar of the person
 * @param  array      $options   ['series' => true] for the whole series of the event, given by its first date ;
 *                               ['recurrenceId' => original start] for one date of a series ;
 *                               ['urlLabel' => key of translation] for the text before the link in the description ;
 *                               ['description' => text] at the top of the description
 * @return string
 */
function dolical_build_ics(ActionComm $event, User $organizer, string $url, int $sequence = 0, string $method = 'PUBLISH', array $options = []): string
{
    global $langs;

    $escape = function (string $text): string {
        return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', ''], $text);
    };
    $utc  = function (int $timestamp): string {
        return gmdate('Ymd\THis\Z', $timestamp);
    };
    $end  = (int) ($event->datef ?: $event->datep);

    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Eoxia//DoliCal//FR',
        'CALSCALE:GREGORIAN',
        'METHOD:' . ($method === 'CANCEL' ? 'CANCEL' : 'PUBLISH'),
        'BEGIN:VEVENT',
        'UID:' . dolical_event_uid($event, !empty($options['series']) || !empty($options['recurrenceId'])),
        'DTSTAMP:' . $utc(dol_now()),
        'SEQUENCE:' . max(0, $sequence),
    ];
    $isSeries = !empty($options['series']) && !empty($event->recurid);
    if ($event->fulldayevent) {
        $lines[] = 'DTSTART;VALUE=DATE:' . dolical_print_date((int) $event->datep, '%Y%m%d');
        $lines[] = 'DTEND;VALUE=DATE:' . dolical_print_date($end + 86400, '%Y%m%d');
    } elseif ($isSeries) {
        // A series repeats on the wall clock : in its time zone, else it would shift by an hour at the change of time
        $zone    = dolical_reference_timezone();
        $lines[] = 'DTSTART;TZID=' . $zone . ':' . dolical_print_date((int) $event->datep, '%Y%m%dT%H%M%S', $zone);
        $lines[] = 'DTEND;TZID=' . $zone . ':' . dolical_print_date(max($end, (int) $event->datep + 60), '%Y%m%dT%H%M%S', $zone);
    } else {
        $lines[] = 'DTSTART:' . $utc((int) $event->datep);
        $lines[] = 'DTEND:' . $utc(max($end, (int) $event->datep + 60));
    }
    // A series : the rule and its last day ; one date of it : the date it replaces
    if ($isSeries) {
        $rule = dolical_recurrence_normalize((string) $event->recurrule);
        if ($rule !== '') {
            if (!empty($event->recurdateend)) {
                $last  = dolical_local_date((int) $event->recurdateend)->setTime(23, 59, 59)->getTimestamp();
                $rule .= ';UNTIL=' . ($event->fulldayevent ? dolical_print_date($last, '%Y%m%d') : $utc($last));
            }
            $lines[] = 'RRULE:' . $rule;
        }
    } elseif (!empty($options['recurrenceId'])) {
        $lines[] = $event->fulldayevent ? 'RECURRENCE-ID;VALUE=DATE:' . dolical_print_date((int) $options['recurrenceId'], '%Y%m%d') : 'RECURRENCE-ID:' . $utc((int) $options['recurrenceId']);
    }
    $lines[] = 'SUMMARY:' . $escape(dol_html_entity_decode((string) $event->label, ENT_QUOTES | ENT_HTML5));
    // The video call link : the place when there is none (the calendars offer to join from it), the description, and
    // the property of the standard (RFC 7986) for the calendars that read it
    $visio = $method === 'CANCEL' ? '' : dolical_get_visio($event);
    if (!empty($event->location) || $visio !== '') {
        $lines[] = 'LOCATION:' . $escape(!empty($event->location) ? (string) $event->location : $visio);
    }
    $description = [];
    // A text of the setup first : what the person wants the customer to find in his calendar
    if (!empty($options['description']) && $method !== 'CANCEL') {
        $description[] = (string) $options['description'];
    }
    if ($visio !== '') {
        $description[] = $langs->transnoentities('DoliCalIcsVisio') . ' ' . $visio;
        $lines[]       = 'CONFERENCE;VALUE=URI;FEATURE=AUDIO,VIDEO:' . $visio;
    }
    if ($url !== '') {
        $description[] = $langs->transnoentities($options['urlLabel'] ?? 'DoliCalIcsAnswerHere') . ' ' . $url;
    }
    if (!empty($description)) {
        $lines[] = 'DESCRIPTION:' . $escape(implode("\n\n", $description));
    }
    if ($url !== '') {
        $lines[] = 'URL:' . $url;
    }
    if (!empty($organizer->email)) {
        $lines[] = 'ORGANIZER;CN=' . $escape($organizer->getFullName($langs)) . ':mailto:' . $organizer->email;
    }
    $lines[] = 'STATUS:' . ($method === 'CANCEL' ? 'CANCELLED' : 'CONFIRMED');
    $lines[] = 'END:VEVENT';
    // The time zone of a series, described before the event for the calendars that do not know it by its name (Outlook)
    if ($isSeries && !$event->fulldayevent) {
        array_splice($lines, array_search('BEGIN:VEVENT', $lines, true), 0, dolical_ics_timezone(dolical_reference_timezone(), (int) $event->datep, (int) ($event->recurdateend ?: $event->datep)));
    }
    $lines[] = 'END:VCALENDAR';

    // Lines of 75 octets at most, the next ones starting with a space
    $folded = [];
    foreach ($lines as $line) {
        while (strlen($line) > 75) {
            $cut = 75;
            while ($cut > 1 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $folded[] = substr($line, 0, $cut);
            $line     = ' ' . substr($line, $cut);
        }
        $folded[] = $line;
    }

    return implode("\r\n", $folded) . "\r\n";
}

/**
 * Template of a mail written by the administrator in the email templates of Dolibarr, if any
 *
 * @param  string $type          'dolical_invitation', 'dolical_update' or 'dolical_answer'
 * @param  string $language      Language of the mail, fr_FR...
 * @return array|null            ['topic', 'content']
 */
function dolical_mail_template(string $type, string $language): ?array
{
    global $db;

    // Read in SQL : CEmailTemplate::fetch() by id adds an empty label to its filter and finds nothing
    $sql  = 'SELECT topic, content FROM ' . MAIN_DB_PREFIX . 'c_email_templates';
    $sql .= " WHERE type_template = '" . $db->escape($type) . "' AND active = 1";
    $sql .= ' AND entity IN (' . getEntity('c_email_templates') . ')';
    $sql .= " AND (lang IS NULL OR lang = '' OR lang = '" . $db->escape($language) . "')";
    $sql .= " ORDER BY (lang = '" . $db->escape($language) . "') DESC, position ASC, rowid ASC";
    $sql .= $db->plimit(1);

    $resql = $db->query($sql);
    if ($resql && ($obj = $db->fetch_object($resql))) {
        return ['topic' => (string) $obj->topic, 'content' => (string) $obj->content];
    }

    return null;
}

/**
 * Subject and body of a mail from an email template of Dolibarr. The values of DoliCal come from the event and the
 * people : escaped when the template is HTML, the whole text escaped when it is plain. They are put last and in one
 * pass : a token typed in a name or a title (a booking form) stays text, it is never replaced in its turn
 *
 * @param  array     $template      ['topic', 'content'], from dolical_mail_template()
 * @param  array     $substitutions Common substitutions and the __DOLICAL_*__ values, as plain text
 * @param  Translate $outputLangs   Language of the mail
 * @param  array     $blocks        [token => ['html' => block made here, 'text' => the same as plain text]] : the
 *                                  table of the details, the text of the setup ; the HTML is put as it is
 * @return array                    [subject, html]
 */
function dolical_mail_from_template(array $template, array $substitutions, Translate $outputLangs, array $blocks = []): array
{
    $common  = [];
    $dolical = [];
    foreach ($substitutions as $key => $value) {
        if (strpos($key, '__DOLICAL_') === 0) {
            $dolical[$key] = (string) $value;
        } else {
            $common[$key] = $value;
        }
    }
    foreach ($blocks as $key => $block) {
        $dolical[$key] = (string) $block['text'];
    }

    // A subject holds one line
    $subject = strtr(make_substitutions($template['topic'], $common, $outputLangs), array_map(function ($text) {
        return trim(preg_replace('/\s+/', ' ', $text));
    }, $dolical));
    if (!dol_textishtml($template['content'])) {
        $text = strtr(make_substitutions($template['content'], $common, $outputLangs), $dolical);
        return [$subject, dol_nl2br(dol_escape_htmltag($text, 0, 1))];
    }

    $html = array_map(function ($value) {
        return dol_escape_htmltag($value);
    }, $dolical);
    foreach ($blocks as $key => $block) {
        $html[$key] = (string) $block['html'];
    }

    return [$subject, strtr(make_substitutions($template['content'], $common, $outputLangs), $html)];
}

/**
 * Table of the details of a mail : one row per [label, text] or [label, text, link], the text linking to it alone
 * (the link of a video call : written under it, the address became a second link in the mail clients)
 *
 * @param  array $rows Rows
 * @return string      HTML with its styles inline, empty without rows
 */
function dolical_mail_rows_html(array $rows): string
{
    if (empty($rows)) {
        return '';
    }
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;background:#f5f8fa;border-radius:8px;">';
    foreach ($rows as $row) {
        $html .= '<tr><td style="padding:10px 14px;width:110px;color:#718096;font-size:13px;vertical-align:top;">' . dol_escape_htmltag((string) $row[0]) . '</td>';
        if (!empty($row[2])) {
            $html .= '<td style="padding:10px 14px;font-size:14px;font-weight:bold;"><a href="' . dol_escape_htmltag((string) $row[2]) . '" style="color:#4f9ab8;">' . dol_escape_htmltag((string) $row[1]) . '</a></td>';
        } else {
            $html .= '<td style="padding:10px 14px;font-size:14px;font-weight:bold;">' . dol_nl2br(dol_escape_htmltag((string) $row[1], 0, 1)) . '</td>';
        }
        $html .= '</tr>';
    }

    return $html . '</table>';
}

/**
 * The same details as plain text, for a template written without HTML
 *
 * @param  array $rows Rows, as dolical_mail_rows_html() takes them
 * @return string      One « label : text » line per row
 */
function dolical_mail_rows_text(array $rows): string
{
    return implode("\n", array_map(function ($row) {
        return $row[0] . ' : ' . (!empty($row[2]) ? $row[2] : $row[1]);
    }, $rows));
}

/**
 * A text of the setup in a mail : its lines kept, its addresses of the web made links
 *
 * @param  string $text Plain text
 * @return string       HTML paragraph, empty without text
 */
function dolical_mail_extra_html(string $text): string
{
    if (trim($text) === '') {
        return '';
    }
    // Escaped first : only the links made here are HTML
    $html = preg_replace('~https?://[^\s<>"\']+~i', '<a href="$0" style="color:#4f9ab8;word-break:break-all;">$0</a>', dol_escape_htmltag($text, 0, 1));

    return '<p style="margin:0 0 24px;font-size:14px;line-height:1.6;">' . dol_nl2br($html) . '</p>';
}

/**
 * The mails of DoliCal an email template replaces, in the order of the list of the templates : type => what the
 * template written from the mail holds. 'subject' and 'intro' : key of translation and its values (tokens) ;
 * 'button' : [link token, key of its text] ; 'ics' : the link « Add to my calendar » ; 'text' : the text of the setup
 * of the online booking ; 'note' : the small text at the foot
 */
const DOLICAL_TEMPLATES = [
    'dolical_invitation'       => ['label' => 'DoliCalTemplateInvitation', 'subject' => ['DoliCalMailInvitationSubject', '__DOLICAL_EVENT_LABEL__'], 'intro' => ['DoliCalMailInvitationIntro', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ORGANIZER_NAME__'], 'button' => ['__DOLICAL_ANSWER_LINK__', 'DoliCalMailAnswerButton'], 'ics' => true, 'text' => false, 'note' => 'DoliCalMailInvitationNote'],
    'dolical_update'           => ['label' => 'DoliCalTemplateUpdate', 'subject' => ['DoliCalMailUpdateSubject', '__DOLICAL_EVENT_LABEL__'], 'intro' => ['DoliCalMailUpdateIntro', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ORGANIZER_NAME__'], 'button' => ['__DOLICAL_ANSWER_LINK__', 'DoliCalMailAnswerButton'], 'ics' => true, 'text' => false, 'note' => 'DoliCalMailInvitationNote'],
    'dolical_reminder'         => ['label' => 'DoliCalTemplateReminder', 'subject' => ['DoliCalMailReminderSubject', '__DOLICAL_EVENT_LABEL__'], 'intro' => ['DoliCalMailReminderIntro', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ORGANIZER_NAME__'], 'button' => ['__DOLICAL_ANSWER_LINK__', 'DoliCalMailAnswerButton'], 'ics' => true, 'text' => false, 'note' => 'DoliCalMailInvitationNote'],
    'dolical_cancel'           => ['label' => 'DoliCalTemplateCancel', 'subject' => ['DoliCalMailCancelSubject', '__DOLICAL_EVENT_LABEL__'], 'intro' => ['DoliCalMailCancelIntro', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ORGANIZER_NAME__'], 'button' => [], 'ics' => false, 'text' => false, 'note' => 'DoliCalMailCancelNote'],
    'dolical_answer'           => ['label' => 'DoliCalTemplateAnswer', 'subject' => ['DoliCalMailAnswerSubject', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ANSWER__', '__DOLICAL_EVENT_LABEL__'], 'intro' => ['DoliCalMailAnswerIntro', '__DOLICAL_RECIPIENT_NAME__', '__DOLICAL_ANSWER__'], 'button' => ['__DOLICAL_EVENT_LINK__', 'DoliCalMailOpenEvent'], 'ics' => false, 'text' => false, 'note' => ''],
    'dolical_booking'          => ['label' => 'DoliCalTemplateBooking', 'subject' => ['DoliCalBookingMailSubject', '__DOLICAL_ORGANIZER_NAME__', '__DOLICAL_EVENT_DATE__'], 'intro' => ['DoliCalBookingMailIntro', '__DOLICAL_RECIPIENT_NAME__'], 'button' => ['__DOLICAL_ANSWER_LINK__', 'DoliCalBookingManage'], 'ics' => true, 'text' => true, 'note' => 'DoliCalBookingMailNote'],
    'dolical_booking_reminder' => ['label' => 'DoliCalTemplateBookingReminder', 'subject' => ['DoliCalBookingReminderSubject', '__DOLICAL_EVENT_LABEL__', '__DOLICAL_EVENT_DATE__'], 'intro' => ['DoliCalBookingReminderIntro', '__DOLICAL_RECIPIENT_NAME__'], 'button' => ['__DOLICAL_ANSWER_LINK__', 'DoliCalBookingManage'], 'ics' => true, 'text' => true, 'note' => 'DoliCalBookingReminderNote'],
];

/**
 * Email template written from a mail DoliCal sends without one : its texts and its button, the tokens in place of the
 * values. Only the text : the editor of Dolibarr drops the styles of a whole mail, the frame (name of the company,
 * card) is put around it at the sending (dolical_template_mail())
 *
 * @param  string    $type        Key of DOLICAL_TEMPLATES
 * @param  Translate $outputLangs Language of the template
 * @return array                  ['label', 'topic', 'content'], empty for a type unknown
 */
function dolical_default_template(string $type, Translate $outputLangs): array
{
    if (!isset(DOLICAL_TEMPLATES[$type])) {
        return [];
    }
    $spec = DOLICAL_TEMPLATES[$type];
    $text = function (array $keyAndValues) use ($outputLangs): string {
        return dol_escape_htmltag($outputLangs->transnoentities(...$keyAndValues));
    };

    $content = '<h2>__DOLICAL_EVENT_LABEL__</h2>' . "\n" . '<p>' . $text($spec['intro']) . '</p>' . "\n" . '<div>__DOLICAL_EVENT_DETAILS__</div>' . "\n";
    if ($spec['text']) {
        $content .= '<div>__DOLICAL_BOOKING_TEXT__</div>' . "\n";
    }
    if (!empty($spec['button'])) {
        $content .= '<p style="text-align:center"><a href="' . $spec['button'][0] . '" style="display:inline-block;padding:12px 28px;background:#63acc9;border-radius:24px;color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;">' . $text([$spec['button'][1]]) . '</a></p>' . "\n";
    }
    if ($spec['ics']) {
        $content .= '<p style="text-align:center"><a href="__DOLICAL_ICS_LINK__" style="color:#4f9ab8;font-size:13px;">' . $text(['DoliCalAddToCalendar']) . '</a></p>' . "\n";
    }
    if ($spec['note'] !== '') {
        $content .= '<p><span style="color:#718096;font-size:12px;">' . $text([$spec['note']]) . '</span></p>' . "\n";
    }

    return [
        'label'   => $outputLangs->transnoentities($spec['label']),
        'topic'   => $outputLangs->transnoentities(...$spec['subject']),
        'content' => trim($content),
    ];
}

/**
 * Subject and body of a mail from its email template, put in the frame of the mails of DoliCal. A template that is
 * already a whole mail (its own page, or the frame of DoliCal in it) is sent as it is
 *
 * @param  array     $template      ['topic', 'content'], from dolical_mail_template()
 * @param  array     $substitutions Common substitutions and the __DOLICAL_*__ values, as plain text
 * @param  Translate $outputLangs   Language of the mail
 * @param  array     $blocks        Blocks of dolical_mail_from_template() : the table of the details...
 * @return array                    [subject, html]
 */
function dolical_template_mail(array $template, array $substitutions, Translate $outputLangs, array $blocks = []): array
{
    [$subject, $html] = dolical_mail_from_template($template, $substitutions, $outputLangs, $blocks);
    if (stripos($template['content'], '<html') === false && strpos($template['content'], 'max-width:560px') === false) {
        $html = dolical_mail_html(['body' => $html]);
    }

    return [$subject, $html];
}

/**
 * The table of the details of a mail as a block of an email template (__DOLICAL_EVENT_DETAILS__), empty rows left out
 *
 * @param  array $rows Rows, as dolical_mail_rows_html() takes them
 * @return array       For dolical_mail_from_template()
 */
function dolical_mail_details_block(array $rows): array
{
    return ['__DOLICAL_EVENT_DETAILS__' => ['html' => dolical_mail_rows_html($rows), 'text' => dolical_mail_rows_text($rows)]];
}

/**
 * Email template of a type in the current entity, the one DoliCal reads first, in any language
 *
 * @param  string $type Type of template
 * @return int          Id, 0 when there is none
 */
function dolical_template_id(string $type): int
{
    global $conf, $db;

    $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . "c_email_templates WHERE type_template = '" . $db->escape($type) . "'";
    $sql .= ' AND entity = ' . ((int) $conf->entity) . ' ORDER BY active DESC, position ASC, rowid ASC';
    // getRow() adds its LIMIT
    $row  = $db->getRow($sql);

    return is_object($row) ? (int) $row->rowid : 0;
}

/**
 * Open the email template of a mail in the editor of Dolibarr, made from the mail when there is none : the buttons
 * « Change the emails » of the setup. Redirects ; returns only when the template could not be made
 *
 * @param  string $type Key of DOLICAL_TEMPLATES
 * @return void
 */
function dolical_open_template(string $type): void
{
    if (!isset(DOLICAL_TEMPLATES[$type]) || dolical_create_templates() < 0) {
        return;
    }
    $templateId = dolical_template_id($type);
    if ($templateId > 0) {
        header('Location: ' . DOL_URL_ROOT . '/admin/mails_templates.php?search_type_template=' . urlencode($type) . '&rowid=' . $templateId . '&action=edit&token=' . newToken());
        exit;
    }
}

/**
 * The email templates of the mails of DoliCal where the entity has none, written from the mails it sends without them :
 * the administrator changes their text in the editor of Dolibarr rather than writing a mail from nothing. In the
 * language of the instance : a person of another language keeps the mail of DoliCal in his own
 *
 * @return int Number of templates created, -1 on error
 */
function dolical_create_templates(): int
{
    global $conf, $db, $langs;

    $language = getDolGlobalString('MAIN_LANG_DEFAULT');
    if ($language === '' || $language === 'auto') {
        $language = (string) $langs->defaultlang;
    }
    $outputLangs = new Translate('', $conf);
    $outputLangs->setDefaultLang($language);
    $outputLangs->loadLangs(['main', 'agenda', 'dolical@dolical']);

    $created  = 0;
    $position = 0;
    foreach (array_keys(DOLICAL_TEMPLATES) as $type) {
        $position++;
        if (dolical_template_id($type) > 0) {
            continue;
        }
        $template = dolical_default_template($type, $outputLangs);
        $sql      = 'INSERT INTO ' . MAIN_DB_PREFIX . 'c_email_templates (entity, module, type_template, lang, private, datec, label, position, enabled, active, topic, joinfiles, content)';
        $sql     .= ' VALUES (' . ((int) $conf->entity) . ", 'dolical', '" . $db->escape($type) . "', '" . $db->escape($outputLangs->defaultlang) . "', 0, '" . $db->idate(dol_now()) . "',";
        $sql     .= " '" . $db->escape($template['label']) . "', " . $position . ", '1', 1, '" . $db->escape($template['topic']) . "', '0', '" . $db->escape($template['content']) . "')";
        if (!$db->query($sql)) {
            dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
            return -1;
        }
        $created++;
    }

    return $created;
}

/**
 * Body of a mail drawn by the template of the module
 *
 * @param  array $mail ['title', 'intro', 'rows' => [[label, value]], 'button' => [url, text], 'secondary' => [url, text], 'note']
 * @return string      HTML
 */
function dolical_mail_html(array $mail): string
{
    global $langs, $mysoc;

    ob_start();
    include __DIR__ . '/../core/tpl/dolical_mail.tpl.php';

    return (string) ob_get_clean();
}

/**
 * Send a mail through the mail setup of Dolibarr
 *
 * @param  string $to          Recipient
 * @param  string $subject     Subject
 * @param  string $html        Body
 * @param  string $replyTo     Answer address, the organizer
 * @param  string $senderName  Name shown as sender
 * @param  string $trackId     Track id of the mail
 * @param  array  $attachments [['path', 'mime', 'name']]
 * @return string              Empty when sent, the error otherwise
 */
function dolical_send_mail(string $to, string $subject, string $html, string $replyTo, string $senderName, string $trackId, array $attachments = []): string
{
    // A subject stays on one line : a line break in it would add headers to the mail
    $subject = trim(preg_replace('/[\r\n]+/', ' ', $subject));

    // The robot address of the instance sends, the organizer receives the replies : the domain of the
    // organizer would fail the checks of the receiving servers
    $fromEmail = getDolGlobalString('MAIN_MAIL_EMAIL_FROM', $replyTo);
    $from      = $senderName !== '' ? dol_string_nospecial($senderName, ' ', [',', ';', '<', '>', '"']) . ' <' . $fromEmail . '>' : $fromEmail;

    $mail = new CMailFile(
        $subject,
        $to,
        $from,
        $html,
        array_column($attachments, 'path'),
        array_column($attachments, 'mime'),
        array_column($attachments, 'name'),
        '',
        '',
        0,
        1,
        '',
        '',
        $trackId,
        '',
        'standard',
        $replyTo
    );
    if (!empty($mail->error)) {
        return $mail->error;
    }

    return $mail->sendfile() ? '' : ($mail->error ?: 'Error');
}

/**
 * Leave an automatic event about the invitation on the event : who, when, which address
 *
 * @param  ActionComm $event     Event
 * @param  User       $author    Who sent, or the organizer for an answer received
 * @param  string     $code      DOLICAL_CODE_*
 * @param  string     $label     Label of the trace
 * @param  string     $emailTo   Address concerned
 * @param  string     $subject   Subject of the mail
 * @param  int        $contactId Contact concerned
 * @param  bool       $linked    Linked to the event ; a cancellation is not, the event is gone and the trace stays
 *                               in the history of the third party and of the contact
 * @return void
 */
function dolical_log_invitation(ActionComm $event, User $author, string $code, string $label, string $emailTo = '', string $subject = '', int $contactId = 0, bool $linked = true): void
{
    global $db;

    $trace = new ActionComm($db);
    $trace->type_code     = 'AC_OTH_AUTO';
    $trace->code          = $code;
    $trace->label         = dol_trunc($label, 250, 'right', 'UTF-8', 1);
    $trace->datep         = dol_now();
    $trace->datef         = $trace->datep;
    $trace->percentage    = -1;
    $trace->userownerid   = (int) ($author->id ?: $event->userownerid);
    $trace->userassigned  = [$trace->userownerid => ['id' => $trace->userownerid]];
    $trace->socid         = (int) $event->socid;
    $trace->contact_id    = $contactId;
    $trace->fk_project    = (int) $event->fk_project;
    if ($linked) {
        $trace->fk_element  = (int) $event->id;
        $trace->elementtype = 'action';
    }
    $trace->email_to      = $emailTo;
    $trace->email_subject = $subject;
    $trace->email_from    = getDolGlobalString('MAIN_MAIL_EMAIL_FROM');
    $trace->create($author, 1);
}

/**
 * Remove the automatic events the invitations of an event left : they would point to nothing
 *
 * @param  int  $eventId Id of the deleted event
 * @param  User $user    Current user
 * @return void
 */
function dolical_delete_invitation_traces(int $eventId, User $user): void
{
    global $db;

    $sql  = 'SELECT id FROM ' . MAIN_DB_PREFIX . 'actioncomm';
    $sql .= ' WHERE fk_element = ' . $eventId . " AND elementtype = 'action'";
    $sql .= " AND code IN ('" . DOLICAL_CODE_INVITE . "', '" . DOLICAL_CODE_UPDATE . "', '" . DOLICAL_CODE_REMIND . "', '" . DOLICAL_CODE_ANSWER . "', '" . DOLICAL_CODE_BOOKING_REMIND . "')";

    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $trace = new ActionComm($db);
        if ($trace->fetch((int) $obj->id) > 0) {
            $trace->delete($user, 1);
        }
    }
}

/**
 * Send an invitation, the news of a change, a reminder or a cancellation to some participants
 *
 * @param  ActionComm $event      Event, resources loaded
 * @param  User       $sender     Who sends
 * @param  array      $recipients From dolical_invitation_recipients()
 * @param  string     $mode       Key of DOLICAL_MAIL_MODES : 'invitation', 'update', 'reminder' or 'cancel'
 * @param  array      $options    Options of dolical_build_ics() : the whole series, or one date of it
 * @return array                  ['sent' => int, 'errors' => string[]]
 */
function dolical_send_invitations(ActionComm $event, User $sender, array $recipients, string $mode = 'invitation', array $options = []): array
{
    global $conf, $db, $langs;

    $langs->load('dolical@dolical');

    $result = ['sent' => 0, 'errors' => []];
    if (empty($recipients) || !isset(DOLICAL_MAIL_MODES[$mode])) {
        return $result;
    }
    $settings = DOLICAL_MAIL_MODES[$mode];

    // The owner organizes ; an event of a team agenda has none, the person sending does
    $organizer = new User($db);
    $ownerId   = dolical_event_owner_id($event);
    if ($ownerId <= 0 || $organizer->fetch($ownerId) <= 0) {
        $organizer = $sender;
    }
    $organizerName = $organizer->getFullName($langs);
    $replyTo       = !empty($organizer->email) ? $organizer->email : (string) $sender->email;
    $label         = dol_html_entity_decode((string) $event->label, ENT_QUOTES | ENT_HTML5);
    $when          = !empty($options['series']) && !empty($event->recurid) ? dolical_series_when($event) : dolical_event_when($event);
    $template      = dolical_mail_template($settings['template'], $langs->defaultlang);
    // Counted once : the traces of this sending would raise it from one mail to the next
    $sequence      = dolical_invitation_sequence($event) + $settings['bump'];
    // A cancelled event has no call left to join
    $visio         = $mode !== 'cancel' ? dolical_get_visio($event) : '';
    // Only the video call link was added or changed : the mail gives it, nothing else to confirm
    $visioOnly     = $mode === 'update' && !empty($options['visioOnly']) && $visio !== '';
    // An appointment booked online : its customer gets it as he booked it, with the page of his appointment
    require_once __DIR__ . '/dolical_booking.lib.php';
    $isBooking     = dolical_booking_is_booking($event);
    $customerView  = $isBooking ? dolical_booking_customer_view($event, $organizer) : null;
    $tempDir       = $conf->dolical->dir_temp ?? (DOL_DATA_ROOT . '/dolical/temp');
    dol_mkdir($tempDir);

    foreach ($recipients as $recipient) {
        $forCustomer = $customerView !== null && $recipient['kind'] === 'c';
        $mailEvent   = $forCustomer ? $customerView : $event;
        $mailLabel   = $forCustomer ? dol_html_entity_decode((string) $customerView->label, ENT_QUOTES | ENT_HTML5) : $label;
        // A cancelled event has nothing left to answer
        $url = '';
        $icsUrl = '';
        if ($settings['answer']) {
            // One date of a series changed, or the only one left to answer : the answer is for it, the others keep theirs
            $oneDate = (int) ($options['recurrenceId'] ?? 0);
            if ($mode === 'reminder' && !empty($event->recurid) && dolical_answered_other_dates($event, $recipient['kind'], (int) $recipient['id'])) {
                $oneDate = (int) $event->datep;
            }
            $url    = $forCustomer ? dolical_booking_manage_url($event, (int) $recipient['id']) : dolical_invitation_url($event, $recipient['kind'], (int) $recipient['id'], false, $oneDate);
            $icsUrl = $forCustomer ? dolical_booking_manage_url($event, (int) $recipient['id'], ['ics' => 1]) : dolical_invitation_url($event, $recipient['kind'], (int) $recipient['id'], true, $oneDate);
        }

        $substitutions = array_merge(getCommonSubstitutionArray($langs, 0, null, $event), [
            '__DOLICAL_EVENT_LABEL__'    => $mailLabel,
            '__DOLICAL_EVENT_DATE__'     => $when,
            '__DOLICAL_EVENT_LOCATION__' => (string) $event->location,
            '__DOLICAL_EVENT_VISIO__'    => $visio,
            '__DOLICAL_ORGANIZER_NAME__' => $organizerName,
            '__DOLICAL_RECIPIENT_NAME__' => $recipient['name'],
            '__DOLICAL_ANSWER_LINK__'    => $url,
            '__DOLICAL_ICS_LINK__'       => $icsUrl,
        ]);

        // The details of the event, the same with or without a template
        $rows = [[$langs->transnoentities('DoliCalMailWhen'), $when]];
        if (!empty($event->location)) {
            $rows[] = [$langs->transnoentities('Location'), (string) $event->location];
        }
        $rows[] = [$langs->transnoentities($forCustomer ? 'DoliCalBookingWith' : 'DoliCalOrganizer'), $organizerName];
        if ($visio !== '') {
            $rows[] = dolical_visio_mail_row($visio, $langs);
        }
        // The customer of an appointment booked online : the phone number to reach the person
        if ($forCustomer && dolical_booking_text('DOLICAL_BOOKING_PHONE', $ownerId) !== '') {
            $rows[] = [$langs->transnoentities('Phone'), dolical_booking_text('DOLICAL_BOOKING_PHONE', $ownerId)];
        }

        // The customer of an appointment booked online has nothing to accept, he cancels it when it no longer suits : the
        // template of a change asks to confirm, he gets the mail of DoliCal
        $customerUpdate = $forCustomer && $mode === 'update';
        if ($template !== null && !$customerUpdate) {
            [$subject, $html] = dolical_template_mail($template, $substitutions, $langs, dolical_mail_details_block($rows));
        } else {
            $subject = $langs->transnoentities($visioOnly ? 'DoliCalMailVisioSubject' : $settings['subject'], $mailLabel);
            $intro   = $customerUpdate ? 'DoliCalMailUpdateBookingIntro' : $settings['intro'];
            $html    = dolical_mail_html([
                'title'     => $mailLabel,
                'intro'     => $langs->transnoentities($visioOnly ? 'DoliCalMailVisioIntro' : $intro, $recipient['name'], $organizerName),
                'rows'      => $rows,
                'button'    => $settings['answer'] ? [$url, $langs->transnoentities($forCustomer ? 'DoliCalBookingManage' : 'DoliCalMailAnswerButton')] : [],
                'secondary' => $settings['answer'] ? [$icsUrl, $langs->transnoentities('DoliCalAddToCalendar')] : [],
                'note'      => $langs->transnoentities($forCustomer && $settings['answer'] ? 'DoliCalBookingMailNote' : $settings['note']),
            ]);
        }

        $icsFile = $tempDir . '/invitation-' . ((int) $event->id) . '-' . $recipient['kind'] . ((int) $recipient['id']) . '.ics';
        // The customer of an appointment booked online : the organizer address and the description of the person
        $icsOptions = $forCustomer ? $options + ['urlLabel' => 'DoliCalBookingIcsManage', 'description' => dolical_booking_text_values('DOLICAL_BOOKING_ICS_TEXT', $ownerId, $substitutions, dolical_booking_hidden_links($event, $ownerId))] : $options;
        file_put_contents($icsFile, dolical_build_ics($mailEvent, $forCustomer ? dolical_booking_organizer($organizer) : $organizer, $url, $sequence, $settings['method'], $icsOptions));

        $error = dolical_send_mail($recipient['email'], $subject, $html, $forCustomer ? dolical_booking_reply_to($organizer) : $replyTo, $organizerName, 'rea' . ((int) $event->id), [['path' => $icsFile, 'mime' => 'text/calendar', 'name' => 'invitation.ics']]);
        dol_delete_file($icsFile, 0, 1, 0, null, false, 0);

        if ($error !== '') {
            $result['errors'][] = $recipient['email'] . ' : ' . strip_tags($error);
            continue;
        }

        $result['sent']++;
        dolical_log_invitation(
            $event,
            $sender,
            $settings['code'],
            $langs->transnoentities($settings['trace'], $recipient['name'], $label),
            $recipient['email'],
            $subject,
            $recipient['kind'] === 'c' ? (int) $recipient['id'] : 0,
            $mode !== 'cancel'
        );
    }

    return $result;
}

/**
 * Language a person reads his mails in, also from a scheduled job : his own, else the one of the instance, else
 * the one of the country of the company. "auto" means the browser, and a scheduled job has none : it would fall
 * back on English
 *
 * @param  User   $person User
 * @return string         Language code, fr_FR...
 */
function dolical_mail_language(User $person): string
{
    global $mysoc;

    if (!empty($person->lang)) {
        return $person->lang;
    }
    $default = getDolGlobalString('MAIN_LANG_DEFAULT');
    if ($default !== '' && $default !== 'auto') {
        return $default;
    }
    if (!empty($mysoc->country_code)) {
        $fromCountry = getLanguageCodeFromCountryCode($mysoc->country_code);
        if (!empty($fromCountry)) {
            return $fromCountry;
        }
    }

    return 'auto';
}

/**
 * Participants invited by email who have not answered yet
 *
 * @param  ActionComm $event Event, resources loaded
 * @return array             From dolical_invitation_recipients()
 */
function dolical_pending_recipients(ActionComm $event): array
{
    return array_values(array_filter(dolical_invited_only(dolical_invitation_recipients($event), dolical_invitation_history($event)), function ($recipient) {
        return $recipient['status'] === 0;
    }));
}

/**
 * Number of mails left by a person in the last hour, read from the traces of the sendings : on one event (its series
 * included), or on all the events when none is given
 *
 * @param  User            $sender Who sent
 * @param  ActionComm|null $event  Event, all of them when null
 * @return int
 */
function dolical_mails_sent_last_hour(User $sender, ?ActionComm $event = null): int
{
    global $db;

    $sql  = 'SELECT COUNT(*) as nb FROM ' . MAIN_DB_PREFIX . 'actioncomm';
    $sql .= ' WHERE fk_user_author = ' . ((int) $sender->id) . " AND elementtype = 'action'";
    $sql .= " AND code IN ('" . DOLICAL_CODE_INVITE . "', '" . DOLICAL_CODE_UPDATE . "', '" . DOLICAL_CODE_REMIND . "')";
    $sql .= " AND datep >= '" . $db->idate(dol_now() - 3600) . "'";
    if ($event !== null) {
        $sql .= ' AND fk_element IN (' . $db->sanitize(implode(',', dolical_invitation_scope($event))) . ')';
    }
    $resql = $db->query($sql);
    $obj   = $resql ? $db->fetch_object($resql) : null;

    return $obj ? (int) $obj->nb : 0;
}

/**
 * The recipients a person may still write to from the calendar, so that the invitations cannot be sent in mass : a
 * person who got a mail of the event a few minutes ago does not get it again (DOLICAL_MAIL_RESEND_DELAY, in minutes),
 * and a sender leaves at most so many mails an hour on one event (DOLICAL_MAIL_MAX_PER_EVENT) and on all of them
 * (DOLICAL_MAIL_MAX_PER_USER). 0 lifts a limit. The scheduled reminder is not concerned : it reminds each guest once
 *
 * @param  ActionComm $event      Event
 * @param  User       $sender     Who sends
 * @param  array      $recipients From dolical_invitation_recipients()
 * @param  bool       $resend     Whether the mail is sent again on purpose (invitation, reminder) : the delay applies
 * @param  string[]   $errors     Why some recipients were left out, filled
 * @return array                  The recipients kept
 */
function dolical_throttle_recipients(ActionComm $event, User $sender, array $recipients, bool $resend, array &$errors): array
{
    global $langs;

    if (empty($recipients)) {
        return [];
    }
    $langs->load('dolical@dolical');

    $delay = getDolGlobalInt('DOLICAL_MAIL_RESEND_DELAY', 10);
    if ($resend && $delay > 0) {
        $history = dolical_invitation_history($event);
        $since   = dol_now() - 60 * $delay;
        $recipients = array_values(array_filter($recipients, function ($recipient) use ($history, $since, $delay, $langs, &$errors) {
            $last = $history[dol_strtolower($recipient['email'])] ?? 0;
            if ($last > $since) {
                $errors[] = $langs->trans('DoliCalMailTooSoon', $recipient['name'], $delay);
                return false;
            }
            return true;
        }));
    }

    $left = PHP_INT_MAX;
    foreach (['DOLICAL_MAIL_MAX_PER_EVENT' => [50, $event], 'DOLICAL_MAIL_MAX_PER_USER' => [200, null]] as $constName => [$default, $scope]) {
        $max = getDolGlobalInt($constName, $default);
        if ($max > 0) {
            $left = min($left, max(0, $max - dolical_mails_sent_last_hour($sender, $scope)));
        }
    }
    if (count($recipients) > $left) {
        $errors[]   = $langs->trans('DoliCalMailHourlyLimit', count($recipients) - $left);
        $recipients = array_slice($recipients, 0, $left);
    }

    return $recipients;
}

/**
 * Remind once the guests who have not answered, for the events starting within some days. Run by the scheduled
 * job of the module ; each organizer sends in his own language
 *
 * @param  int   $days Events starting between now and now + $days days
 * @return array       ['events' => int, 'sent' => int, 'errors' => string[]]
 */
function dolical_send_due_reminders(int $days): array
{
    global $conf, $db, $langs;

    $now  = dol_now();
    $sql  = 'SELECT DISTINCT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "actioncomm as t ON t.fk_element = a.id AND t.elementtype = 'action'";
    $sql .= " AND t.code IN ('" . DOLICAL_CODE_INVITE . "', '" . DOLICAL_CODE_UPDATE . "')";
    $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
    $sql .= " AND a.datep > '" . $db->idate($now) . "' AND a.datep <= '" . $db->idate($now + max(1, $days) * 86400) . "'";
    $sql .= ' AND a.percent < 100';

    $summary = ['events' => 0, 'sent' => 0, 'errors' => []];
    $resql   = $db->query($sql);
    if (!$resql) {
        $summary['errors'][] = $db->lasterror();
        return $summary;
    }
    $ids = [];
    while ($obj = $db->fetch_object($resql)) {
        $ids[] = (int) $obj->id;
    }

    $savedLangs = $langs;
    foreach ($ids as $id) {
        $event = new ActionComm($db);
        if ($event->fetch($id) <= 0) {
            continue;
        }
        // Once per guest : a person already reminded is not reminded again
        $reminded = dolical_invitation_history($event, [DOLICAL_CODE_REMIND]);
        $pending  = array_values(array_filter(dolical_pending_recipients($event), function ($recipient) use ($reminded) {
            return !isset($reminded[dol_strtolower($recipient['email'])]);
        }));
        // The organizer : the owner, or for an event of a team agenda, which has none, the person who created it
        $organizerId = dolical_event_organizer_id($event);
        $organizer   = new User($db);
        if (empty($pending) || $organizerId <= 0 || $organizer->fetch($organizerId) <= 0) {
            continue;
        }

        $langs = new Translate('', $conf);
        $langs->setDefaultLang(dolical_mail_language($organizer));
        $langs->loadLangs(['main', 'agenda', 'dolical@dolical']);

        $result = dolical_send_invitations($event, $organizer, $pending, 'reminder');
        $summary['events']++;
        $summary['sent']  += $result['sent'];
        $summary['errors'] = array_merge($summary['errors'], $result['errors']);
    }
    $langs = $savedLangs;

    return $summary;
}

/**
 * Whether a person is still one of the participants of the event
 *
 * @param  ActionComm $event    Event, resources loaded
 * @param  string     $kind     'u' or 'c'
 * @param  int        $personId Id of the user or of the contact
 * @return bool
 */
function dolical_is_participant(ActionComm $event, string $kind, int $personId): bool
{
    if ($kind === 'u') {
        return isset($event->userassigned[$personId]) || (int) $event->userownerid === $personId;
    }

    return isset($event->socpeopleassigned[$personId]) || (int) $event->contact_id === $personId;
}

/**
 * Record the answer of a participant in the native answer_status, leave its trace and tell the organizer
 *
 * @param  ActionComm $event    Event, resources loaded
 * @param  string     $kind     'u' or 'c'
 * @param  int        $personId Id of the user or of the contact
 * @param  int        $status   1 accepted, 2 maybe, -1 declined
 * @param  string     $name     Name of the person
 * @param  string     $email    Address of the person : the trace keeps it, to tell the organizer once in a while
 * @param  bool       $oneDate  The answer is for this date of the series alone
 * @return bool
 */
function dolical_record_answer(ActionComm $event, string $kind, int $personId, int $status, string $name, string $email = '', bool $oneDate = false): bool
{
    global $conf, $db, $langs;

    if (!in_array($status, [-1, 1, 2], true) || !dolical_is_participant($event, $kind, $personId)) {
        return false;
    }

    $type     = $kind === 'u' ? 'user' : 'socpeople';
    $assigned = $kind === 'u' ? $event->userassigned : $event->socpeopleassigned;
    $exists   = isset($assigned[$personId]);
    // The same answer once more, the link of the mail followed again : nothing to record nor to tell the organizer
    if ($exists && (int) ($assigned[$personId]['answer_status'] ?? 0) === $status) {
        return true;
    }
    if ($exists) {
        $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . ((int) $status);
        $sql .= ' WHERE fk_actioncomm = ' . ((int) $event->id) . " AND element_type = '" . $type . "' AND fk_element = " . ((int) $personId);
    } else {
        // The main contact or the owner may have no line of their own yet
        $sql  = 'INSERT INTO ' . MAIN_DB_PREFIX . 'actioncomm_resources (fk_actioncomm, element_type, fk_element, mandatory, transparency, answer_status)';
        $sql .= ' VALUES (' . ((int) $event->id) . ", '" . $type . "', " . ((int) $personId) . ', 0, 0, ' . ((int) $status) . ')';
    }
    if (!$db->query($sql)) {
        return false;
    }

    // The invitation of a series is answered once for all its dates to come
    if (!empty($event->recurid) && !$oneDate) {
        $from  = min((int) $event->datep, dol_now());
        $dates = array_keys(array_filter(dolical_series_occurrences($event), function ($start) use ($from) {
            return $start >= $from;
        }));
        if (!empty($dates)) {
            $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . ((int) $status);
            $sql .= " WHERE element_type = '" . $type . "' AND fk_element = " . ((int) $personId);
            $sql .= ' AND fk_actioncomm IN (' . $db->sanitize(implode(',', $dates)) . ')';
            $db->query($sql);
        }
    }

    // The organizer : the owner, or for an event of a team agenda, which has none, the person who created it
    $organizerId = dolical_event_organizer_id($event);
    $organizer   = new User($db);
    if ($organizerId <= 0 || $organizer->fetch($organizerId) <= 0) {
        return true;
    }

    // The organizer reads it in his own language, whoever answered
    $outputLangs = new Translate('', $conf);
    $outputLangs->setDefaultLang(dolical_mail_language($organizer));
    $outputLangs->loadLangs(['main', 'agenda', 'dolical@dolical']);

    $answerKeys = [1 => 'DoliCalAnswerAccepted', 2 => 'DoliCalAnswerTentative', -1 => 'DoliCalAnswerDeclined'];
    $answerText = $outputLangs->transnoentities($answerKeys[$status]);
    $label      = dol_html_entity_decode((string) $event->label, ENT_QUOTES | ENT_HTML5);

    // An answer changed again and again from the link would send as many mails : the organizer is told once in a few
    // minutes (DOLICAL_ANSWER_MAIL_DELAY), every answer keeps its trace on the event
    $delay    = getDolGlobalInt('DOLICAL_ANSWER_MAIL_DELAY', 10);
    $answered = $email !== '' ? dolical_invitation_history($event, [DOLICAL_CODE_ANSWER]) : [];
    $tooSoon  = $delay > 0 && ($answered[dol_strtolower(trim($email))] ?? 0) > dol_now() - 60 * $delay;

    dolical_log_invitation($event, $organizer, DOLICAL_CODE_ANSWER, $outputLangs->transnoentities('DoliCalTraceAnswer', $name, $answerText, $label), $email, '', $kind === 'c' ? $personId : 0);

    if ($tooSoon || !getDolGlobalInt('DOLICAL_NOTIFY_ORGANIZER', 1) || empty($organizer->email) || ($kind === 'u' && $personId === (int) $organizer->id)) {
        return true;
    }

    $savedLangs = $langs;
    $langs      = $outputLangs;
    $eventUrl   = dol_buildpath('/dolical/dolicalindex.php', 3) . '?event=' . ((int) $event->id);
    $rows       = [[$outputLangs->transnoentities('DoliCalMailWhen'), dolical_event_when($event)]];
    $template   = dolical_mail_template('dolical_answer', $outputLangs->defaultlang);
    if ($template !== null) {
        $substitutions = array_merge(getCommonSubstitutionArray($outputLangs, 0, null, $event), [
            '__DOLICAL_EVENT_LABEL__'    => $label,
            '__DOLICAL_EVENT_DATE__'     => dolical_event_when($event),
            '__DOLICAL_EVENT_LOCATION__' => (string) $event->location,
            '__DOLICAL_ORGANIZER_NAME__' => $organizer->getFullName($outputLangs),
            '__DOLICAL_RECIPIENT_NAME__' => $name,
            '__DOLICAL_ANSWER__'         => $answerText,
            '__DOLICAL_EVENT_LINK__'     => $eventUrl,
        ]);
        [$subject, $html] = dolical_template_mail($template, $substitutions, $outputLangs, dolical_mail_details_block($rows));
    } else {
        $subject = $outputLangs->transnoentities('DoliCalMailAnswerSubject', $name, $answerText, $label);
        $html    = dolical_mail_html([
            'title'  => $label,
            'intro'  => $outputLangs->transnoentities('DoliCalMailAnswerIntro', $name, $answerText),
            'rows'   => $rows,
            'button' => [$eventUrl, $outputLangs->transnoentities('DoliCalMailOpenEvent')],
            'note'   => '',
        ]);
    }
    dolical_send_mail($organizer->email, $subject, $html, '', 'DoliCal', 'rea' . ((int) $event->id));
    $langs = $savedLangs;

    return true;
}

/**
 * The active contact of an address that the user may see, the ones of the third party first
 *
 * @param  string $email Address
 * @param  int    $socid Third party of the event, 0 if none
 * @param  User   $user  Current user
 * @return int           Id of the contact, 0 if none
 */
function dolical_find_contact_by_email(string $email, int $socid, User $user): int
{
    global $db;

    $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . 'socpeople';
    $sql .= " WHERE email = '" . $db->escape($email) . "' AND statut = 1 AND entity IN (" . getEntity('contact') . ')';
    $sql .= ' ORDER BY ' . ($socid > 0 ? '(fk_soc = ' . ((int) $socid) . ') DESC, ' : '') . 'rowid ASC';
    $sql .= $db->plimit(20);
    $found = 0;
    $resql = $db->query($sql);
    if ($resql) {
        while (!$found && ($obj = $db->fetch_object($resql))) {
            $found = dolical_can_see_object($user, 'contact', (int) $obj->rowid) ? (int) $obj->rowid : 0;
        }
        $db->free($resql);
    }

    return $found;
}

/**
 * Message-ID of a mail an event comes from (field email_msgid of the event), without its angle brackets
 *
 * @param  string $value Value received
 * @return string        The Message-ID, '' when it does not look like one
 */
function dolical_clean_msgid(string $value): string
{
    $value = trim($value, " \t<>");

    return preg_match('/^[^\s<>"\'@]{1,200}@[^\s<>"\'@]{1,200}$/', $value) ? $value : '';
}

/**
 * Contacts of the form : ids of existing contacts, and people typed as an email, found among the contacts
 * or created as new contacts of the third party of the event
 *
 * @param  array  $values Values of the field : ids, or 'new:' followed by the typed text, URL encoded
 * @param  int    $socid  Third party of the event
 * @param  User   $user   Current user
 * @param  array  $errors Errors, filled
 * @param  array  $created Ids of the contacts created by this call, filled : the caller removes them when the event is
 *                         refused in the end
 * @param  array  $resolved Contact of each value, filled [value => id] : a person typed as an email is invited by the
 *                         value the form sent for him
 * @return int[]          Ids of contacts
 */
function dolical_resolve_contacts(array $values, int $socid, User $user, array &$errors, array &$created = [], array &$resolved = []): array
{
    global $db, $langs;

    // A contact created here goes to the third party of the event only when the user may see it : never to a third
    // party of another entity, or one hidden from him
    if ($socid > 0 && !dolical_can_see_object($user, 'societe', $socid)) {
        $socid = 0;
    }

    $ids = [];
    foreach ($values as $value) {
        $value = (string) $value;
        if (preg_match('/^\d+$/', $value)) {
            $ids[]            = (int) $value;
            $resolved[$value] = (int) $value;
            continue;
        }
        if (strpos($value, 'new:') !== 0) {
            continue;
        }

        // "Jean Dupont <jean@example.com>", "Jean Dupont jean@example.com" or the address alone. The value is decoded
        // here, after GETPOST : its HTML is removed now, or it would reach the name of the contact
        $typed = trim(rawurldecode(substr($value, 4)));
        $name  = '';
        $email = $typed;
        if (preg_match('/^(.*?)\s*<([^<>\s]+)>\s*$/', $typed, $matches) || preg_match('/^(.*?)\s*([^\s<>]+@[^\s<>]+)\s*$/', $typed, $matches)) {
            $name  = trim(sanitizeVal($matches[1], 'alphanohtml'), " \t\"'");
            $email = trim($matches[2]);
        }
        if (!isValidEmail($email)) {
            $errors[] = $langs->trans('ErrorBadEMail', $typed);
            continue;
        }

        // An existing contact of this address, among the ones the user may see
        $found = dolical_find_contact_by_email($email, $socid, $user);
        if ($found > 0) {
            $ids[]            = $found;
            $resolved[$value] = $found;
            continue;
        }

        if (!$user->hasRight('societe', 'contact', 'creer')) {
            $errors[] = $langs->trans('DoliCalCannotCreateContact', $email);
            continue;
        }

        if ($name === '') {
            // An address allows & / = ` in its first part : the name made of it is cleaned the same way
            $name = trim(sanitizeVal(ucwords(str_replace(['.', '_', '-'], ' ', substr($email, 0, strpos($email, '@')))), 'alphanohtml'));
        }
        if ($name === '') {
            // Only the domain is left, made of letters, digits, dots and dashes
            $name = substr($email, strpos($email, '@') + 1);
        }
        $words   = preg_split('/\s+/', $name, 2);
        $contact = new Contact($db);
        $contact->firstname = count($words) > 1 ? $words[0] : '';
        $contact->lastname  = count($words) > 1 ? $words[1] : $words[0];
        $contact->email     = $email;
        $contact->socid     = max(0, $socid);
        $contact->statut    = 1;
        $contact->priv      = 0;
        $contactId          = $contact->create($user);
        if ($contactId > 0) {
            $ids[]            = (int) $contactId;
            $created[]        = (int) $contactId;
            $resolved[$value] = (int) $contactId;
        } else {
            $errors[] = $email . ' : ' . ($contact->error ?: implode(', ', $contact->errors));
        }
    }

    return array_values(array_unique(array_filter($ids)));
}

/**
 * Remove the contacts dolical_resolve_contacts() just created for an event that was refused : nothing of a refused
 * form stays in the instance
 *
 * @param  int[] $contactIds Ids from the $created argument of dolical_resolve_contacts()
 * @param  User  $user       Current user
 * @return void
 */
function dolical_delete_new_contacts(array $contactIds, User $user): void
{
    global $db;

    foreach (array_unique(array_map('intval', $contactIds)) as $contactId) {
        $contact = new Contact($db);
        if ($contactId > 0 && $contact->fetch($contactId) > 0 && $contact->delete($user) < 0) {
            dol_syslog(__FUNCTION__ . ' contact ' . $contactId . ': ' . $contact->error, LOG_WARNING);
        }
    }
}
