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
 * \file    lib/dolical_mailline.lib.php
 * \ingroup dolical
 * \brief   The line DoliCal adds above the text of a mail in a mail application (js/dolical_inbox.js) : the dates written
 *          in the mail with « free » or « busy », the meeting planned on one of them in one click, then its answer.
 */

require_once __DIR__ . '/dolical_event.lib.php';
require_once __DIR__ . '/dolical_invitation.lib.php';
require_once __DIR__ . '/dolical_series.lib.php';
require_once __DIR__ . '/dolical_maildates.lib.php';

/**
 * Words of a mail that talks about a meeting : a day without hours is offered with them only, « à payer avant le 15/01 »
 * is not a meeting
 */
const DOLICAL_MAIL_MEETING_WORDS = '/rendez-vous|\brdv\b|r[ée]union|\bdispo|(?:se|nous|vous) voir\b|rencontr|\bvisite\b|\bvisio|\bappel(?:er)?\b|\bmeet|\bavailab|\bcall\b|appointment/iu';

/**
 * Dates to come of a mail, the nearest first, when it offers a meeting : a date with its hours, or a day in a mail that
 * talks about one. The mail is read in the cache of the mail application, filled when the user opened it : no reading
 * on the mail server, nothing in its journal.
 *
 * @param  array $mail Mail of the token (InboxMailContext::take())
 * @return array       See dolical_find_dates()
 */
function dolical_mail_offered_dates(array $mail): array
{
    global $db;

    $messageId = (string) ($mail['messageid'] ?? '');
    if ($messageId === '' || !dol_include_once('/inbox/class/inbox.class.php') || !class_exists('Inbox') || !method_exists('Inbox', 'cachedRaw')) {
        return [];
    }
    $resql = $db->query('SELECT email FROM ' . MAIN_DB_PREFIX . 'inbox_account WHERE rowid = ' . ((int) ($mail['account'] ?? 0)));
    $obj   = $resql ? $db->fetch_object($resql) : null;
    if (!$obj) {
        return [];
    }

    $inbox   = new Inbox($db);
    $raw     = $inbox->cachedRaw((string) $obj->email, $messageId);
    $message = $raw !== null ? $inbox->parseRaw($raw) : null;
    if (!is_object($message)) {
        return [];
    }

    $dates   = dolical_message_dates($message);
    $isTimed = in_array(true, array_column($dates, 'hasTime'), true);
    if (!$isTimed && !preg_match(DOLICAL_MAIL_MEETING_WORDS, $message->subject . ' ' . dolical_mail_last_message((string) $message->bodyText))) {
        return [];
    }
    usort($dates, function ($a, $b) {
        return $a['start'] - $b['start'];
    });

    return $dates;
}

/**
 * The next event planned from a mail (field email_msgid), when it is not over
 *
 * @param  string $messageId Message-ID of the mail
 * @param  User   $user      Current user
 * @return ActionComm|null   Event the user may read
 */
function dolical_mail_planned_event(string $messageId, User $user): ?ActionComm
{
    global $db;

    if ($messageId === '') {
        return null;
    }
    $now = dol_now();

    $sql  = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as ca ON ca.id = a.fk_action';
    $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
    // The mails recorded in the agenda carry the Message-ID too : they are automatic events
    $sql .= " AND (ca.type IS NULL OR ca.type <> 'systemauto')";
    $sql .= " AND a.datep >= '" . $db->idate($now - dolical_longest_event()) . "' AND COALESCE(a.datep2, a.datep) >= '" . $db->idate($now) . "'";
    $sql .= " AND a.email_msgid IN ('" . $db->escape($messageId) . "', '<" . $db->escape($messageId) . ">')";
    $sql .= ' ORDER BY a.datep ASC, a.id ASC';
    $sql .= $db->plimit(10);

    $ids   = [];
    $resql = $db->query($sql);
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $ids[] = (int) $obj->id;
    }
    foreach ($ids as $id) {
        $event = dolical_load_event($id, $user);
        if ($event !== null) {
            return $event;
        }
    }

    return null;
}

/**
 * A date in a few letters : « mar 22 déc. 14:30 », with its end when asked
 *
 * @param  int      $start   Start
 * @param  int|null $end     End, null to leave it out
 * @param  bool     $hasTime False for a day without hours
 * @return string
 */
function dolical_mail_date_label(int $start, ?int $end, bool $hasTime): string
{
    global $langs;

    $label = dolical_print_date($start, '%a') . ' ' . ((int) dolical_print_date($start, '%d')) . ' ' . dolical_print_date($start, '%b');
    // French writes the day and the month in small letters
    if (strpos((string) $langs->defaultlang, 'fr') === 0) {
        $label = dol_strtolower($label);
    }
    if ($hasTime) {
        $label .= ' ' . dolical_print_date($start, '%H:%M') . ($end !== null ? ' – ' . dolical_print_date($end, '%H:%M') : '');
    }

    return $label;
}

/**
 * Text of the answer that confirms the meeting, ready in the writing of the mail application : the user sends it himself
 *
 * @param  ActionComm $event Event planned
 * @return string            HTML
 */
function dolical_mail_reply(ActionComm $event): string
{
    global $langs;

    $start    = (int) $event->datep;
    $isFrench = strpos((string) $langs->defaultlang, 'fr') === 0;
    $when     = dolical_print_date($start, '%A') . ' ' . ((int) dolical_print_date($start, '%d')) . ' ' . dolical_print_date($start, '%B');
    $when     = $isFrench ? dol_strtolower($when) : $when;
    if (empty($event->fulldayevent)) {
        // 14h30 in French, 9h when round
        $minutes = dolical_print_date($start, '%M');
        $hour    = $isFrench ? ((int) dolical_print_date($start, '%H')) . 'h' . ($minutes !== '00' ? $minutes : '') : dolical_print_date($start, '%H:%M');
        $when    = $langs->transnoentities('DoliCalMailReplyWhen', $when, $hour);
    }

    return '<p>' . dol_escape_htmltag($langs->transnoentities('DoliCalMailReplyHello')) . '</p>'
        . '<p>' . dol_escape_htmltag($langs->transnoentities('DoliCalMailReplyText', $when)) . '</p>';
}

/**
 * What the line above a mail shows : the meeting already planned from it, else its dates with « free » or « busy »
 *
 * @param  array $mail Mail of the token (InboxMailContext::take())
 * @param  User  $user Current user
 * @return array       ['planned' => array|null, 'dates' => array], both empty when there is nothing to show
 */
function dolical_mail_line(array $mail, User $user): array
{
    global $langs;

    $line  = ['planned' => null, 'dates' => []];
    $event = dolical_mail_planned_event((string) ($mail['messageid'] ?? ''), $user);
    if ($event !== null) {
        $line['planned'] = [
            'id'        => (int) $event->id,
            'label'     => dolical_mail_date_label((int) $event->datep, (int) ($event->datef ?: $event->datep), empty($event->fulldayevent)),
            'title'     => dol_html_entity_decode((string) $event->label, ENT_QUOTES | ENT_HTML5),
            'canEdit'   => dolical_can_edit_event($user, $event),
            'canDelete' => dolical_can_delete_event($user, $event),
            'reply'     => dolical_mail_reply($event),
        ];
        return $line;
    }
    if (!dolical_can_create($user)) {
        return $line;
    }

    foreach (dolical_mail_offered_dates($mail) as $date) {
        $conflict = $date['hasTime'] ? (dolical_find_conflicts($user, $date['start'], $date['end'], [(int) $user->id])[0] ?? null) : null;
        $title    = [$langs->transnoentities($date['hasTime'] ? 'DoliCalMailDatePlan' : 'DoliCalMailDateChoose')];
        $state    = '';
        if ($date['hasTime']) {
            $title[] = dolical_print_date($date['start'], '%H:%M') . ' – ' . dolical_print_date($date['end'], '%H:%M');
            $state   = $langs->transnoentities('DoliCalMailFree');
        }
        if ($conflict !== null) {
            $isLater = !$conflict['allDay'] && $conflict['start'] > $date['start'];
            $state   = $isLater ? $langs->transnoentities('DoliCalMailBusyAt', dolical_print_date($conflict['start'], '%H:%M')) : $langs->transnoentities('DoliCalMailBusy');
            $title[] = trim($langs->transnoentities('DoliCalMailBusy') . ' : ' . $conflict['label'], ' :')
                . ($conflict['allDay'] ? '' : ' (' . dolical_print_date($conflict['start'], '%H:%M') . ' – ' . dolical_print_date($conflict['end'], '%H:%M') . ')');
        }
        $title[] = $date['excerpt'];

        $line['dates'][] = [
            'start'   => $date['start'],
            'hasTime' => $date['hasTime'],
            'label'   => dolical_mail_date_label($date['start'], null, $date['hasTime']),
            'busy'    => $conflict !== null,
            'state'   => $state,
            'title'   => implode("\n", $title),
        ];
    }

    return $line;
}

/**
 * Subject of a mail as the title of an event, without « Re: », « Tr: »... (js : single.cleanSubject)
 *
 * @param  string $subject Subject
 * @return string
 */
function dolical_mail_clean_subject(string $subject): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $subject) ?? '');
    do {
        $before = $text;
        $text   = preg_replace('/^(re|fw|fwd|tr|aw|wg|rif|r|i|sv|vs|antw)\s*(\[\d+\])?\s*:\s*/i', '', $text);
    } while ($text !== $before);

    return $text;
}

/**
 * Plan the meeting of a mail on one of its dates, with the values of the form of a new event : the subject as title, the
 * default type and reminder, the correspondents already known as contacts, what the mail application recognized. No
 * contact is created and nobody is written to.
 *
 * @param  array $mail  Mail of the token (InboxMailContext::take())
 * @param  int   $start Start of the date chosen, one of the dates of the mail with its hours
 * @param  array $links ['socid' => int, 'project_id' => int, 'contact_ids' => int[], 'elements' => string[]]
 * @param  User  $user  Current user, whose meeting it is
 * @return array        ['id' => int, 'error' => string]
 */
function dolical_plan_from_mail(array $mail, int $start, array $links, User $user): array
{
    global $db, $langs;

    $messageId = dolical_clean_msgid((string) ($mail['messageid'] ?? ''));
    // Clicked twice, or from two windows : the meeting is there already
    $planned = dolical_mail_planned_event($messageId, $user);
    if ($planned !== null) {
        return ['id' => (int) $planned->id, 'error' => ''];
    }

    $chosen = null;
    foreach (dolical_mail_offered_dates($mail) as $date) {
        if ($date['hasTime'] && $date['start'] === $start) {
            $chosen = $date;
        }
    }
    if ($chosen === null) {
        return ['id' => 0, 'error' => $langs->transnoentities('DoliCalMailDateGone')];
    }

    // What comes from the browser is kept only when the user may see it
    $socid      = dolical_can_see_object($user, 'societe', $links['socid']) ? $links['socid'] : 0;
    $projectId  = dolical_can_see_object($user, 'project', $links['project_id']) ? $links['project_id'] : 0;
    $contactIds = $links['contact_ids'];
    foreach ((array) ($mail['emails'] ?? []) as $email) {
        $contactIds[] = isValidEmail((string) $email) ? dolical_find_contact_by_email((string) $email, $socid, $user) : 0;
    }

    $typeCode = getDolGlobalString('AGENDA_USE_EVENT_TYPE_DEFAULT', 'AC_RDV');
    $typeCode = $typeCode !== '-1' ? $typeCode : 'AC_RDV';
    $label    = dolical_mail_clean_subject((string) ($mail['subject'] ?? ''));

    $event = new ActionComm($db);
    $saved = dolical_save_event_series($event, [
        'label'        => $label !== '' ? $label : $langs->transnoentities('DoliCalMailUntitled'),
        'type_code'    => $typeCode,
        'fullday'      => 0,
        'start'        => $chosen['start'],
        'end'          => $chosen['end'],
        'location'     => '',
        'percent'      => 0,
        'busy'         => 1,
        'owner_id'     => (int) $user->id,
        'user_ids'     => [],
        'socid'        => $socid,
        'contact_ids'  => array_values(array_unique(array_filter($contactIds))),
        'project_id'   => $projectId,
        'elements'     => $links['elements'],
        'note'         => '',
        'note_changed' => 0,
        'email_msgid'  => $messageId,
        'recurrence'   => '',
        'recur_until'  => 0,
        'recur_scope'  => 'one',
        'reminder'     => dolical_reminder_default($typeCode),
    ], $user);

    return ['id' => (int) $saved['id'], 'error' => $saved['id'] > 0 ? '' : ($saved['error'] ?: $langs->transnoentities('Error'))];
}
