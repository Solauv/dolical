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
 * \file    ajax/event.php
 * \ingroup dolical
 * \brief   One native event seen from the calendar : its card and its form as HTML (GET), and every change made
 *          from them as JSON (POST) : save, move, answer, progress, delete, attachments
 */

if (!defined('NOTOKENRENEWAL')) {
    define('NOTOKENRENEWAL', '1');
}
if (!defined('NOREQUIREMENU')) {
    define('NOREQUIREMENU', '1');
}

if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/lib/functions2.lib.php'; // dol_set_user_param()
require_once __DIR__ . '/../lib/dolical_event.lib.php';
require_once __DIR__ . '/../lib/dolical_invitation.lib.php';
require_once __DIR__ . '/../lib/dolical_series.lib.php';
require_once __DIR__ . '/../lib/dolical_maildates.lib.php';
require_once __DIR__ . '/../lib/dolical_time.lib.php';

global $conf, $db, $hookmanager, $langs, $user;

// commercial carries the labels of the progress of an event (StatusActionToDo...)
$langs->loadLangs(['dolical@dolical', 'agenda', 'commercial', 'companies', 'projects', 'other', 'errors']);

// What is read goes by 'view', in GET, without token : main.inc.php asks one for any GET 'action' when CSRF level 3
// is set, and a token in a URL ends up in the access logs. What changes goes by 'action', in POST, with the token
$action = GETPOST('action', 'aZ09');
$view   = GETPOST('view', 'aZ09');
$id     = GETPOSTINT('id');

/**
 * Answer the JavaScript and stop
 *
 * @param  array $payload Answer
 * @param  int   $code    HTTP code
 * @return void
 */
function dolical_json_exit(array $payload, int $code = 200): void
{
    // The messages come from trans(), encoded for HTML : the calendar shows them as text, "&eacute;" included
    if (!empty($payload['error'])) {
        $payload['error'] = dol_html_entity_decode((string) $payload['error'], ENT_QUOTES | ENT_HTML5);
    }
    if (!empty($payload['warnings'])) {
        $payload['warnings'] = array_map(function ($warning) {
            return dol_html_entity_decode((string) $warning, ENT_QUOTES | ENT_HTML5);
        }, $payload['warnings']);
    }

    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

// The calendar is for the internal users, as its pages
if (!$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read') || $user->socid > 0) {
    dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
}

$event = null;
if ($id > 0) {
    $event = dolical_load_event($id, $user);
    if ($event === null) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')], 404);
    }
}

/*
 * Other modules
 */

// The other modules reach the form, the card and the changes of an event by this context. doActions comes first, as on
// the card of the agenda of Dolibarr, for every view and action : a negative answer stops with the error of the module,
// a positive one means the module answered alone, its resArray is sent
$hookmanager->initHooks(['dolicalevent']);
$hookObject     = $event !== null ? $event : new ActionComm($db);
$hookParameters = ['id' => $id, 'view' => $view];
$reshook        = $hookmanager->executeHooks('doActions', $hookParameters, $hookObject, $action);
if ($reshook < 0) {
    $hookError = $hookmanager->error ?: implode(' ', (array) $hookmanager->errors);
    dolical_json_exit(['success' => false, 'error' => $hookError ?: $langs->trans('Error')]);
}
if ($reshook > 0) {
    dolical_json_exit(array_merge(['success' => true], (array) $hookmanager->resArray));
}

/*
 * Views : HTML fragments drawn by the templates
 */

if ($view === 'card' && $event !== null) {
    $card = dolical_get_event_card($event, $user);

    // When each one was invited, and who can still be : the organizer is not, nor a person without email. The address
    // is read where the card may not show it : the invitation goes to it all the same
    $history = dolical_invitation_history($event);
    foreach ($card['participants']['people'] as $index => $person) {
        $email = dol_strtolower($person['address']);
        $card['participants']['people'][$index]['invitedAt'] = isset($history[$email]) ? dol_print_date($history[$email], '%d/%m %H:%M', 'tzuserrel') : '';
        $card['participants']['people'][$index]['canInvite'] = $card['canEdit'] && !$person['owner'] && $person['address'] !== '' && isValidEmail($person['address']);
    }
    $card['canInviteAll'] = !empty(array_filter(array_column($card['participants']['people'], 'canInvite')));
    // Who to remind, and who would be told of a cancellation
    $card['pendingCount'] = $card['canEdit'] ? count(dolical_pending_recipients($event)) : 0;
    $card['invitedCount'] = count(dolical_invited_only(dolical_invitation_recipients($event), $history));
    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . '/../core/tpl/dolical_event_card.tpl.php';
    exit;
}

if ($view === 'form') {
    $cloneId   = GETPOSTINT('clone');
    $source    = $event;
    $mailDates = [];
    if ($event === null && $cloneId > 0) {
        $source = dolical_load_event($cloneId, $user);
    }

    if ($event !== null ? !dolical_can_edit_event($user, $event) : !dolical_can_create($user)) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
    }

    $calendarUsers = dolical_get_calendar_users($user);
    // The team agendas, offered as the agenda of the event beside the people
    $teamAgendas   = dolical_team_agendas($user);
    $eventTypes    = getDolGlobalString('AGENDA_USE_EVENT_TYPE') ? dolical_get_event_types() : [];
    $isNew         = ($event === null);
    // The agenda of the event is chosen in the form when the user plans in the agendas of others
    $canAssignAll  = dolical_access_others($user, 'plan');

    // Values of the form : the event, its clone, or what the calendar was clicked on
    if ($source !== null) {
        // Its agenda : its owner, or its team agenda (negative key) whose people are all participants
        $sourceValues = dolical_event_values($source);
        $formValues   = [
            'label'      => $source->label,
            'type_code'  => $source->type_code,
            'fullday'    => (int) $source->fulldayevent,
            'start'      => (int) $source->datep,
            'end'        => (int) ($source->datef ?: $source->datep),
            'location'   => $source->location,
            'visio'      => dolical_get_visio($source),
            'percent'    => (int) $source->percentage,
            'busy'       => (int) $source->transparency,
            'owner_id'   => $sourceValues['owner_id'],
            'user_ids'   => $sourceValues['user_ids'],
            'socid'      => (int) $source->socid,
            'project_id' => (int) $source->fk_project,
            'contacts'   => array_values(array_unique(array_merge($source->contact_id > 0 ? [(int) $source->contact_id] : [], array_map('intval', array_keys($source->socpeopleassigned))))),
            'elements'   => array_keys(dolical_get_event_links($source)),
            'note'       => (string) $source->note_private,
        ];
        // A clone is a new event : it starts as to do
        if ($isNew) {
            $formValues['percent'] = $formValues['percent'] < 0 ? -1 : 0;
        }
    } else {
        $start = GETPOSTINT('start');
        if ($start <= 0) {
            // Next round hour
            $start = (int) (ceil(dol_now() / 3600) * 3600);
        }
        $end = GETPOSTINT('end');
        if ($end <= $start) {
            $end = $start + 60 * getDolGlobalInt('DOLICAL_DEFAULT_DURATION', 60);
        }
        // The agenda of the column clicked : a person, or a team agenda
        $ownerId = GETPOSTINT('user');
        if ($ownerId === 0 || !dolical_access_can_plan($user, $ownerId) || (!isset($calendarUsers[$ownerId]) && !isset($teamAgendas[$ownerId]))) {
            $ownerId = (int) $user->id;
        }
        $formValues = [
            'label'      => '',
            'type_code'  => getDolGlobalString('AGENDA_USE_EVENT_TYPE_DEFAULT', 'AC_RDV') != '-1' ? getDolGlobalString('AGENDA_USE_EVENT_TYPE_DEFAULT', 'AC_RDV') : 'AC_RDV',
            'fullday'    => GETPOSTINT('allday') ? 1 : 0,
            'start'      => $start,
            'end'        => $end,
            'location'   => '',
            'visio'      => '',
            'percent'    => 0,
            'busy'       => 1,
            'owner_id'   => $ownerId,
            'user_ids'   => [],
            'socid'      => GETPOSTINT('socid'),
            'project_id' => GETPOSTINT('projectid'),
            'contacts'   => array_filter(array_map('intval', explode(',', GETPOST('contactids', 'intcomma')))),
            'elements'   => array_filter(explode(',', GETPOST('elements', 'alphanohtml'))),
            'note'       => '',
        ];
        // A column planned for some types only : the form starts with the first of them, the default type would be refused
        $planTypes = $ownerId !== (int) $user->id && getDolGlobalString('AGENDA_USE_EVENT_TYPE') ? dolical_access_plan_types($user, $ownerId) : null;
        if (!empty($planTypes) && !in_array($formValues['type_code'], $planTypes, true)) {
            $formValues['type_code'] = reset($planTypes);
        }
        // From a mail (sent by POST, never in an address) : its subject as title, its correspondents as contacts,
        // its Message-ID kept on the event
        $formValues['label'] = dol_trunc(trim(preg_replace('/\s+/', ' ', GETPOST('label', 'alphanohtml'))), 255, 'right', 'UTF-8', 1);
        $formValues['email_msgid'] = dolical_clean_msgid(GETPOST('email_msgid', 'alphanohtml'));
        $formValues['emails']      = array_slice(array_values(array_unique(array_filter(array_map(function ($email) {
            return dol_strtolower(trim($email));
        }, explode(',', GETPOST('emails', 'alphanohtml'))), 'isValidEmail'))), 0, 20);

        // From an element dropped into the calendar (js : calendar.drop, by POST too) : its type, its colleagues among
        // the people the user may show, its place and its description
        $typeCode = GETPOST('type_code', 'aZ09');
        if ($typeCode !== '' && isset($eventTypes[$typeCode])) {
            $formValues['type_code'] = $typeCode;
        }
        $formValues['user_ids'] = array_values(array_filter(array_unique(array_map('intval', explode(',', GETPOST('users', 'intcomma')))), function ($userId) use ($calendarUsers, $ownerId) {
            return $userId !== $ownerId && isset($calendarUsers[$userId]);
        }));
        $formValues['location'] = dol_trunc(trim(GETPOST('location', 'alphanohtml')), 255, 'right', 'UTF-8', 1);
        $formValues['note']     = GETPOST('note', 'restricthtml');

        // The dates written in the mail (module Inbox) : all of them offered under the dates of the form, the first one
        // with its hours fills them, unless the calendar gave a slot
        $mailDates = $formValues['email_msgid'] !== '' ? dolical_mail_dates($formValues['email_msgid'], $user) : [];
        if (!empty($mailDates) && GETPOSTINT('start') <= 0) {
            $withTime  = array_keys(array_filter($mailDates, function ($mailDate) {
                return $mailDate['hasTime'];
            }));
            $chosen    = $withTime[0] ?? 0;
            $mailStart = $mailDates[$chosen]['start'];
            $mailEnd   = $mailDates[$chosen]['end'];
            // A day without hours : the hours of the form on that day
            if (!$mailDates[$chosen]['hasTime']) {
                $zone      = new DateTimeZone(dolical_reference_timezone());
                $hours     = (new DateTimeImmutable('@' . $formValues['start']))->setTimezone($zone);
                $mailStart = (new DateTimeImmutable('@' . $mailStart))->setTimezone($zone)->setTime((int) $hours->format('G'), (int) $hours->format('i'))->getTimestamp();
                $mailEnd   = $mailStart + ($formValues['end'] - $formValues['start']);
            }
            $formValues['start']    = $mailStart;
            $formValues['end']      = $mailEnd;
            $formValues['fullday']  = 0;
            $formValues['mailDate'] = $chosen;
        }
    }

    // A copy goes in the agenda of the event copied only when the user plans in it, else in his own
    if ($isNew && $source !== null && $canAssignAll && !dolical_access_can_plan($user, (int) $formValues['owner_id'], (string) $formValues['type_code'])) {
        $formValues['owner_id'] = (int) $user->id;
    }

    // What comes from the browser or from a cloned event is kept only when the user may see it
    if ($event === null) {
        $formValues['socid']      = dolical_can_see_object($user, 'societe', (int) $formValues['socid']) ? (int) $formValues['socid'] : 0;
        $formValues['project_id'] = dolical_can_see_object($user, 'project', (int) $formValues['project_id']) ? (int) $formValues['project_id'] : 0;
        $formValues['contacts']   = array_values(array_filter($formValues['contacts'], function ($contactId) use ($user) {
            return dolical_can_see_object($user, 'contact', (int) $contactId);
        }));
        $formValues['elements']   = array_values(array_filter($formValues['elements'], function ($key) use ($user) {
            return preg_match('/^([a-z_]+):(\d+)$/', (string) $key, $matches) && dolical_can_see_object($user, $matches[1], (int) $matches[2]);
        }));
    }

    // To confirm : the event as it is ; a copy of a slot offered is a new event, confirmed
    $formValues['tentative'] = $event !== null && dolical_get_tentative($event) !== '';
    // Private : the event as it is, its copy too. The box is for a new event and for the people of the event
    $formValues['private'] = $source !== null && dolical_event_private((int) $source->id);
    $canPrivate            = $event === null || dolical_is_event_mine($user, $event);

    // Labels of what is already chosen, the selects only search the rest
    $selectedContacts = [];
    foreach ($formValues['contacts'] as $contactId) {
        $contact = new Contact($db);
        if ($contact->fetch($contactId) > 0) {
            $text = $contact->getFullName($langs);
            if ($contact->socid > 0 && $contact->fetch_thirdparty() > 0) {
                $text .= ' — ' . $contact->thirdparty->name;
            }
            $selectedContacts[$contactId] = $text . (!empty($contact->email) ? ' <' . $contact->email . '>' : '');
        }
    }
    // Addresses of a mail : the contact of this address when the user may see it, else a new contact proposed
    foreach ($formValues['emails'] ?? [] as $email) {
        $contactId = dolical_find_contact_by_email($email, (int) $formValues['socid'], $user);
        if ($contactId > 0 && !isset($selectedContacts[$contactId])) {
            $contact = new Contact($db);
            if ($contact->fetch($contactId) > 0) {
                $text = $contact->getFullName($langs);
                if ($contact->socid > 0 && $contact->fetch_thirdparty() > 0) {
                    $text .= ' - ' . $contact->thirdparty->name;
                }
                $selectedContacts[$contactId] = $text . ' <' . $email . '>';
            }
        } elseif ($contactId <= 0) {
            $selectedContacts['new:' . rawurlencode($email)] = $langs->transnoentities('DoliCalNewContactByEmail', $email);
        }
    }
    $selectedThirdparty = '';
    if ($formValues['socid'] > 0) {
        $thirdparty = new Societe($db);
        if ($thirdparty->fetch($formValues['socid']) > 0) {
            $selectedThirdparty = $thirdparty->name;
        }
    }
    $selectedProject = '';
    if ($formValues['project_id'] > 0 && isModEnabled('project')) {
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
        $project = new Project($db);
        if ($project->fetch($formValues['project_id']) > 0) {
            $selectedProject = $project->ref . ' · ' . $project->title;
        }
    }
    $selectedElements = [];
    $linkableTypes    = dolical_get_linkable_types($user);
    foreach ($formValues['elements'] as $key) {
        if (!preg_match('/^([a-z_]+):(\d+)$/', $key, $matches) || !isset($linkableTypes[$matches[1]])) {
            continue;
        }
        // A document of the event the user may not see stays linked, without its details
        if (!dolical_can_see_object($user, $matches[1], (int) $matches[2])) {
            $selectedElements[$key] = $linkableTypes[$matches[1]]['label'] . ' #' . ((int) $matches[2]);
            continue;
        }
        $object = fetchObjectByElement((int) $matches[2], $matches[1]);
        if (is_object($object) && $object->id > 0) {
            $description            = dolical_describe_object($object, $matches[1], $linkableTypes[$matches[1]]);
            $selectedElements[$key] = $description['typeLabel'] . ' ' . $description['ref'] . ($description['amountText'] !== '' ? ' (' . $description['amountText'] . ')' : '');
        }
    }
    $eventFiles = $event !== null ? dolical_get_event_files($event) : [];

    // Repetition : the kind of the series of the event, with its end ; a clone starts a series of its own
    $recurrenceChoices        = dolical_recurrence_choices((int) $formValues['start']);
    $formValues['recurrence'] = $source !== null ? dolical_recurrence_kind((string) $source->recurrule, (int) $source->datep) : '';
    $formValues['recurUntil'] = ($source !== null && !empty($source->recurdateend)) ? (int) $source->recurdateend : dolical_recurrence_default_until('weekly', (int) $formValues['start']);
    if ($formValues['recurrence'] === 'custom') {
        $recurrenceChoices['custom'] = dolical_recurrence_label((string) $source->recurrule, (int) $source->datep);
    }
    $seriesSize = ($event !== null && !empty($event->recurid)) ? count(dolical_series_occurrences($event)) : 0;

    // Reminder : the one of the user on this event, else the one a new event gets
    $reminderTypes = dolical_reminder_types();
    $reminder      = $source !== null ? dolical_get_reminders($source, (int) $user->id) : ['enabled' => false];
    if (!$reminder['enabled']) {
        $reminder = dolical_reminder_default((string) $formValues['type_code']);
        // An event already saved without reminder stays without : the switch is off
        if ($event !== null) {
            $reminder['enabled'] = false;
        }
    }

    // The people already invited by email : the form offers to invite the others only, and to tell these ones the
    // changes (js : eventform.renderInvites)
    $alreadyInvited = [];
    if ($event !== null) {
        foreach (dolical_invited_only(dolical_invitation_recipients($event), dolical_invitation_history($event)) as $recipient) {
            $alreadyInvited[] = $recipient['kind'] . $recipient['id'];
        }
    }

    // The data of the module whose element was dropped (js : calendar.drop), for its fields in the form (hook
    // formObjectOptions, $parameters['extra']) : the module checks them as anything sent by the browser
    $formExtra = GETPOST('extra', 'none');
    $formExtra = strlen($formExtra) <= 65536 ? json_decode($formExtra, true) : null;
    $formExtra = is_array($formExtra) ? $formExtra : [];

    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . '/../core/tpl/dolical_event_form.tpl.php';
    exit;
}

if ($view === 'report' && $event !== null) {
    // Report of a meeting : its text
    $card = dolical_get_event_card($event, $user);
    if (!$card['canReport']) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
    }
    $time = dolical_time_form($event, $user);

    header('Content-Type: text/html; charset=utf-8');
    require __DIR__ . '/../core/tpl/dolical_event_report.tpl.php';
    exit;
}

if ($view === 'timeplaces' && $event !== null) {
    // Where the time of a meeting can go, once its third party is chosen
    $socid = GETPOSTINT('socid');
    if (!dolical_time_available($user) || !dolical_can_see_object($user, 'societe', $socid)) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
    }
    dolical_json_exit(['success' => true, 'places' => dolical_time_places($user, $socid, 0, false)]);
}

if ($view === 'availability') {
    // Read only : who among the people of the form is already taken during the slot
    if (!dolical_can_create($user)) {
        dolical_json_exit(['success' => false, 'conflicts' => []], 403);
    }
    $conflicts = dolical_find_conflicts($user, GETPOSTINT('start'), GETPOSTINT('end'), array_map('intval', explode(',', GETPOST('users', 'intcomma'))), $id);
    dolical_json_exit(['success' => true, 'conflicts' => $conflicts]);
}

/*
 * Actions : JSON answers
 */

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    dolical_json_exit(['success' => false, 'error' => 'BadMethod'], 405);
}

// Every change made here requires the token of the session, whatever the setup
if (!dolical_valid_post()) {
    dolical_json_exit(['success' => false, 'error' => $langs->trans('SecurityTokenHasExpiredSoActionHasBeenCanceledPleaseRetry')], 403);
}

if ($action === 'color') {
    // The color of a person or of a team agenda in the calendar of the current user : a preference of his, the others
    // keep theirs. An empty color goes back to the one everybody sees
    $people   = dolical_get_calendar_users($user) + dolical_team_agendas($user);
    $personId = GETPOSTINT('person');
    $color    = strtolower(ltrim(GETPOST('color', 'alphanohtml'), '#'));
    if (!isset($people[$personId]) || ($color !== '' && !preg_match('/^[0-9a-f]{6}$/', $color))) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('ErrorBadValueForParameter', $color, 'color')], 400);
    }
    $colors = dolical_my_colors();
    unset($colors[$personId]);
    if ($color !== '' && '#' . $color !== $people[$personId]['baseColor']) {
        $colors[$personId] = $color;
    }
    if (dol_set_user_param($db, $conf, $user, ['DOLICAL_COLORS' => empty($colors) ? '' : json_encode($colors)]) < 0) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('Error')], 500);
    }
    dolical_json_exit(['success' => true, 'color' => isset($colors[$personId]) ? '#' . $colors[$personId] : $people[$personId]['baseColor']]);
}

if ($action === 'hiderelaunches') {
    // The relaunches of ReedCRM hidden or shown again by the current user : a preference of his, that his synchronized
    // phone follows too (dolical_hides_relaunches())
    $hide = GETPOSTINT('hide') ? 1 : 0;
    if (!dolical_relaunches_hideable()) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('ErrorBadValueForParameter', 'hiderelaunches', 'action')], 400);
    }
    if (dol_set_user_param($db, $conf, $user, ['DOLICAL_HIDE_RELAUNCHES' => $hide ? '1' : '']) < 0) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('Error')], 500);
    }
    dolical_json_exit(['success' => true, 'hide' => $hide]);
}

if ($action === 'save') {
    if ($event !== null ? !dolical_can_edit_event($user, $event) : !dolical_can_create($user)) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
    }
    if ($event === null) {
        $event = new ActionComm($db);
    }

    // The third party and the project are checked first : a refused event must leave no contact behind
    if (!dolical_can_link_event($event, max(0, GETPOSTINT('socid')), max(0, GETPOSTINT('project_id')), $user)) {
        dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
    }

    // Its date changes while people answered, or were invited, for the other one : unless they are told already, the form
    // asks whether to (js : util.askGuests), nothing is saved before. The people taken out of the event are not concerned
    $dateGuests = [];
    $newEnd     = max(GETPOSTINT('start'), GETPOSTINT('end'));
    if ($event !== null && !empty($event->id) && $newEnd > dol_now() && dolical_date_changes($event, GETPOSTINT('start'), $newEnd, GETPOSTINT('fullday') > 0)) {
        $staying    = array_merge(preg_filter('/^/', 'u', GETPOST('user_ids', 'array:int')), preg_filter('/^/', 'c', GETPOST('contact_ids', 'array:alphanohtml')));
        $dateGuests = array_intersect_key(dolical_date_guests($event, $user), array_flip($staying));
        if (!empty($dateGuests) && GETPOSTINT('ask') && !GETPOSTINT('notify')) {
            dolical_json_exit(['success' => false, 'guests' => dolical_date_guests_view($dateGuests)]);
        }
    }

    // People typed as an email become contacts, found or created ; the ones created here go again if the event is
    // refused in the end
    $contactErrors    = [];
    $createdContacts  = [];
    $resolvedContacts = [];
    $contactIds       = dolical_resolve_contacts(GETPOST('contact_ids', 'array:alphanohtml'), GETPOSTINT('socid'), $user, $contactErrors, $createdContacts, $resolvedContacts);
    if (!empty($contactErrors)) {
        dolical_delete_new_contacts($createdContacts, $user);
        dolical_json_exit(['success' => false, 'error' => implode(' ', $contactErrors)]);
    }

    // The people ticked in the form, the only ones invited : adding someone to the event never writes to him by
    // itself. A person typed as an email is ticked by the value of the field, his contact is known now
    $inviteKeys = [];
    foreach (GETPOST('invite', 'array:alphanohtml') as $value) {
        $value = (string) $value;
        if (preg_match('/^[uc]\d+$/', $value)) {
            $inviteKeys[$value] = true;
        } elseif (isset($resolvedContacts[$value])) {
            $inviteKeys['c' . $resolvedContacts[$value]] = true;
        }
    }
    $notify = GETPOSTINT('notify') > 0;

    // What the invitations compare with : when and where it took place
    $isNew         = empty($event->id);
    $previousPlace = [(int) $event->datep, (int) $event->datef, (int) $event->fulldayevent, trim((string) $event->location), dolical_get_visio($event)];
    // The people invited by email before the change : the ones removed have to be told
    $previouslyInvited = $isNew ? [] : dolical_invited_only(dolical_invitation_recipients($event), dolical_invitation_history($event));
    $previousRecurid   = (string) $event->recurid;

    $data = [
        'label'        => GETPOST('label', 'alphanohtml'),
        'type_code'    => GETPOST('type_code', 'aZ09'),
        'fullday'      => GETPOSTINT('fullday'),
        'start'        => GETPOSTINT('start'),
        'end'          => GETPOSTINT('end'),
        'location'     => GETPOST('location', 'alphanohtml'),
        'percent'      => GETPOSTINT('percent'),
        'busy'         => GETPOSTINT('busy'),
        'owner_id'     => GETPOSTINT('owner_id'),
        'user_ids'     => GETPOST('user_ids', 'array:int'),
        'socid'        => GETPOSTINT('socid'),
        'contact_ids'  => $contactIds,
        'project_id'   => GETPOSTINT('project_id'),
        'elements'     => GETPOST('elements', 'array:alphanohtml'),
        'note'         => dolical_clean_html(GETPOST('note', 'restricthtml')),
        'note_changed' => GETPOSTINT('note_changed'),
        'email_msgid'  => dolical_clean_msgid(GETPOST('email_msgid', 'alphanohtml')),
        'recurrence'   => GETPOST('recurrence', 'aZ09'),
        'recur_until'  => GETPOSTINT('recur_until'),
        'recur_scope'  => GETPOST('recur_scope', 'aZ09'),
        // Untouched when the form had no reminder part : the reminders of the event stay
        'reminder'     => GETPOSTISSET('reminder_offset') ? [
            'enabled'  => GETPOSTINT('reminder'),
            'offset'   => GETPOSTINT('reminder_offset'),
            'unit'     => GETPOST('reminder_unit', 'aZ09'),
            'types'    => GETPOST('reminder_types', 'array:aZ09'),
            'everyone' => GETPOSTINT('reminder_everyone'),
        ] : null,
    ];
    // Untouched when the form had no field for it ; kept raw, dolical_save_event() keeps an address of the web only
    if (GETPOSTISSET('visio')) {
        $data['visio'] = GETPOST('visio', 'nohtml');
    }
    // Private, when the form has the box (dolical_event_form.tpl.php) : for the dates of its series and its other dates too
    if (GETPOSTISSET('private_field') && ($isNew || dolical_is_event_mine($user, $event))) {
        $data['private'] = GETPOSTINT('private') ? 1 : 0;
    }
    // To confirm, when the form has the box : a slot keeps the key of the slots offered with it, a new one gets a key.
    // Never a series : confirming one date would remove the others
    $repeats   = $data['recurrence'] !== '' || (!$isNew && (string) $event->recurid !== '');
    $canOffer  = GETPOSTISSET('tentative_field') && dolical_tentative_available() && !$repeats;
    // One key for every date to confirm of this form : the one of the event when it has one
    $offerKey  = '';
    if ($canOffer) {
        $offerKey          = $isNew ? '' : dolical_get_tentative($event);
        $offerKey          = $offerKey !== '' ? $offerKey : dolical_tentative_new_group();
        $data['tentative'] = GETPOSTINT('tentative') ? $offerKey : '';
    }

    // The other dates of a new event : as many events, the same but for their dates (10 at most), each with its own
    // « all day » and « to confirm »
    $extraDates = [];
    if ($isNew && !$repeats) {
        $extraEnds      = GETPOST('extra_end', 'array:int');
        $extraFulldays  = GETPOST('extra_fullday', 'array:int');
        $extraTentative = GETPOST('extra_tentative', 'array:int');
        foreach (array_slice(GETPOST('extra_start', 'array:int'), 0, 10, true) as $index => $extraStart) {
            if ((int) $extraStart > 0) {
                $extraDates[] = [
                    'start'     => (int) $extraStart,
                    'end'       => max((int) $extraStart, (int) ($extraEnds[$index] ?? 0)),
                    'fullday'   => !empty($extraFulldays[$index]) ? 1 : 0,
                    'tentative' => $canOffer && !empty($extraTentative[$index]) ? $offerKey : '',
                ];
            }
        }
    }

    $saved  = dolical_save_event_series($event, $data, $user);
    $result = $saved['id'];
    if ($result <= 0) {
        dolical_delete_new_contacts($createdContacts, $user);
        dolical_json_exit(['success' => false, 'error' => $saved['error'] ?: $langs->trans('Error')]);
    }

    // The other dates : the same event on each of them, to confirm with it when it is
    $extraIds    = [];
    $extraErrors = [];
    foreach ($extraDates as $extraDate) {
        $extraData = array_merge($data, ['start' => $extraDate['start'], 'end' => $extraDate['end'], 'fullday' => $extraDate['fullday'], 'recurrence' => '']);
        // To confirm or not, line by line, when the form has the boxes
        if ($canOffer) {
            $extraData['tentative'] = $extraDate['tentative'];
        }
        $extra      = new ActionComm($db);
        $extraSaved = dolical_save_event_series($extra, $extraData, $user);
        if ($extraSaved['id'] > 0) {
            $extraIds[] = (int) $extraSaved['id'];
        } else {
            $extraErrors[] = dol_print_date($extraDate['start'], 'dayhour', 'tzuserrel') . ' : ' . ($extraSaved['error'] ?: $langs->trans('Error'));
        }
    }

    // Attachments chosen in the form go with it, into the documents of the event
    $uploadErrors = [];
    if (!empty($_FILES['files']['name'][0])) {
        $event->fetch($result);
        dol_add_file_process(dolical_get_event_dir($event), 0, 1, 'files', '', null, '', 1, $event);
        $uploadErrors = dolical_pull_event_messages();
    }

    // Mails : the people ticked are invited ; when the user chose to tell the people already invited, they get the
    // change of the date or of the place, and the ones removed get the cancellation, the event leaves their calendar
    $mail = ['sent' => 0, 'cancelled' => 0, 'errors' => []];
    if ($notify || !empty($inviteKeys)) {
        // Told of the new date, they answer again : for this date, or for the dates to come of the series changed
        if ($notify && !empty($dateGuests)) {
            $changedIds = [(int) $result];
            if (!empty($event->recurid) && $saved['scope'] !== 'one') {
                $now        = dol_now();
                $changedIds = array_unique(array_merge($changedIds, array_keys(array_filter(dolical_series_occurrences($event), function ($start) use ($now) {
                    return $start >= $now;
                }))));
            }
            dolical_reset_answers($dateGuests, $changedIds);
        }
        $event->fetch($result);
        // A series is sent once, from its first date, with its rule ; one date of it as an exception of the series
        $mailEvent   = $event;
        $mailOptions = [];
        if (!empty($event->recurid) && $saved['scope'] !== 'one') {
            $first = new ActionComm($db);
            if ($first->fetch((int) array_key_first(dolical_series_occurrences($event))) > 0) {
                $mailEvent = $first;
            }
            $mailOptions = ['series' => true];
        } elseif (!empty($event->recurid) && $previousRecurid !== '') {
            $mailOptions = ['recurrenceId' => $saved['oldStart']];
        }
        // A video call link added or changed is news too : the people invited get it, in a mail of its own when
        // nothing else changed
        $place       = [(int) $event->datep, (int) $event->datef, (int) $event->fulldayevent, trim((string) $event->location), dolical_get_visio($event, true)];
        $changed     = !$isNew && ($saved['ruleChanged'] || $previousPlace !== $place);
        $visioOnly   = $changed && !$saved['ruleChanged'] && array_slice($previousPlace, 0, 4) === array_slice($place, 0, 4) && $place[4] !== '';
        $current     = dolical_invitation_recipients($mailEvent);
        $currentKeys = array_map(function ($recipient) {
            return $recipient['kind'] . $recipient['id'];
        }, $current);
        $invitedKeys = array_map(function ($recipient) {
            return $recipient['kind'] . $recipient['id'];
        }, $previouslyInvited);
        // The people who answered in the calendar, without any mail, are told of the new date as the others
        if ($notify) {
            $invitedKeys = array_values(array_unique(array_merge($invitedKeys, array_keys($dateGuests))));
        }

        $toUpdate = $notify && $changed ? array_values(array_filter($current, function ($recipient) use ($invitedKeys) {
            return in_array($recipient['kind'] . $recipient['id'], $invitedKeys, true);
        })) : [];
        // A person already invited is not invited twice : the change, if any, is his mail
        $toInvite = array_values(array_filter($current, function ($recipient) use ($inviteKeys, $invitedKeys) {
            $key = $recipient['kind'] . $recipient['id'];
            return isset($inviteKeys[$key]) && !in_array($key, $invitedKeys, true);
        }));
        $toCancel = $notify ? array_values(array_filter($previouslyInvited, function ($recipient) use ($currentKeys) {
            return !in_array($recipient['kind'] . $recipient['id'], $currentKeys, true);
        })) : [];

        foreach (['update' => $toUpdate, 'invitation' => $toInvite, 'cancel' => $toCancel] as $mode => $recipients) {
            // The people typed in the form are written to within the hourly limits ; a cancellation only goes to
            // people already invited, it always leaves
            if ($mode !== 'cancel') {
                $recipients = dolical_throttle_recipients($mailEvent, $user, $recipients, false, $mail['errors']);
            }
            $sending           = dolical_send_invitations($mailEvent, $user, $recipients, $mode, $mode === 'update' && $visioOnly ? $mailOptions + ['visioOnly' => true] : $mailOptions);
            $mail[$mode === 'cancel' ? 'cancelled' : 'sent'] += $sending['sent'];
            $mail['errors']    = array_merge($mail['errors'], $sending['errors']);
        }

        // The other dates are invitations too, each with its own date, to the same people ticked
        foreach ($inviteKeys ? $extraIds : [] as $extraId) {
            $extraEvent = new ActionComm($db);
            if ($extraEvent->fetch($extraId) <= 0) {
                continue;
            }
            $ticked         = array_values(array_filter(dolical_invitation_recipients($extraEvent), function ($recipient) use ($inviteKeys) {
                return isset($inviteKeys[$recipient['kind'] . $recipient['id']]);
            }));
            $recipients     = dolical_throttle_recipients($extraEvent, $user, $ticked, false, $mail['errors']);
            $sending        = dolical_send_invitations($extraEvent, $user, $recipients, 'invitation');
            $mail['sent']  += $sending['sent'];
            $mail['errors'] = array_merge($mail['errors'], $sending['errors']);
        }

        // Cut in two : the dates before keep the old series, which now ends sooner
        if ($notify && $saved['oldSeriesFirst'] > 0) {
            $oldSeries = new ActionComm($db);
            if ($oldSeries->fetch($saved['oldSeriesFirst']) > 0) {
                $sending        = dolical_send_invitations($oldSeries, $user, dolical_invited_only(dolical_invitation_recipients($oldSeries), dolical_invitation_history($oldSeries)), 'update', ['series' => true]);
                $mail['errors'] = array_merge($mail['errors'], $sending['errors']);
            }
        }
    }

    dolical_json_exit([
        'success'   => true,
        'id'        => $result,
        // The dates of the series the user may not change were left as they are : he is told
        'warnings'  => array_merge(!empty($saved['refused']) ? [$langs->trans('DoliCalSeriesRefused', $saved['refused'])] : [], $extraErrors, $uploadErrors, $mail['errors']),
        // The other dates saved with it : one more event each
        'slots'     => count($extraIds),
        'toConfirm' => !empty($data['tentative']),
        'sent'      => $mail['sent'],
        'cancelled' => $mail['cancelled'],
        'created'   => $saved['created'],
        'removed'   => $saved['removed'],
        'truncated' => $saved['truncated'],
    ]);
}

if ($event === null) {
    dolical_json_exit(['success' => false, 'error' => $langs->trans('ErrorRecordNotFound')], 404);
}

switch ($action) {
    case 'move':
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $start  = GETPOSTINT('start');
        $toUser = GETPOSTINT('to_user');
        if ($start <= 0) {
            dolical_json_exit(['success' => false, 'error' => 'BadDate']);
        }
        // Dropped on the column of someone else : a person or a team agenda the user may display
        if ($toUser !== 0 && !isset((dolical_get_calendar_users($user) + dolical_team_agendas($user))[$toUser])) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $end      = max($start, GETPOSTINT('end'));
        $allDay   = GETPOSTINT('allday') > 0;
        $fromUser = GETPOSTINT('from_user');
        // People answered, or were invited, for the date it leaves : asked first (js : util.askGuests), nothing moves
        // before. The person whose column it leaves is no longer one of them ; a date already past is nobody's news
        $dateGuests = [];
        if ($end > dol_now() && dolical_date_changes($event, $start, $end, $allDay)) {
            $dateGuests = dolical_date_guests($event, $user);
            if ($toUser !== 0 && $toUser !== $fromUser) {
                unset($dateGuests['u' . $fromUser]);
            }
        }
        if (!empty($dateGuests) && GETPOSTINT('ask')) {
            dolical_json_exit(['success' => false, 'guests' => dolical_date_guests_view($dateGuests)]);
        }

        $oldStart = (int) $event->datep;
        $result   = dolical_move_event($event, $start, $end, $allDay, $fromUser, $toUser, $user);
        $mail     = ['sent' => 0, 'errors' => []];
        if ($result > 0) {
            // The reminders go with the event ; a date of a series moves alone, the series stays
            dolical_shift_reminders($event);
            // Told of the new date, they answer again
            if (GETPOSTINT('notify') && !empty($dateGuests)) {
                dolical_reset_answers($dateGuests, [(int) $event->id]);
                $event->fetch((int) $event->id);
                $recipients = array_values(array_filter(dolical_invitation_recipients($event), function ($recipient) use ($dateGuests) {
                    return isset($dateGuests[$recipient['kind'] . $recipient['id']]);
                }));
                $recipients = dolical_throttle_recipients($event, $user, $recipients, false, $mail['errors']);
                $sending    = dolical_send_invitations($event, $user, $recipients, 'update', !empty($event->recurid) ? ['recurrenceId' => $oldStart] : []);
                $mail       = ['sent' => $sending['sent'], 'errors' => array_merge($mail['errors'], $sending['errors'])];
            }
        }
        dolical_json_exit(['success' => $result > 0, 'error' => $result > 0 ? '' : $event->error, 'occurrence' => !empty($event->recurid), 'sent' => $mail['sent'], 'warnings' => $mail['errors']]);
        break;

    case 'invite':
        // Send the invitation again, to one person or to all the participants
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $kind       = GETPOST('kind', 'aZ09');
        $recipients = dolical_invitation_recipients($event, in_array($kind, ['u', 'c'], true) ? $kind : '', GETPOSTINT('person'));
        if (empty($recipients)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('DoliCalNobodyToInvite')]);
        }
        // Not twice in a row to the same person, and not in mass
        $throttled  = [];
        $recipients = dolical_throttle_recipients($event, $user, $recipients, true, $throttled);
        $mail       = dolical_send_invitations($event, $user, $recipients, 'invitation');
        dolical_json_exit(['success' => $mail['sent'] > 0, 'sent' => $mail['sent'], 'error' => implode(' ', array_merge($throttled, $mail['errors']))]);
        break;

    case 'remind':
        // Remind the people invited who have not answered yet
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $recipients = dolical_pending_recipients($event);
        if (empty($recipients)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('DoliCalNobodyToRemind')]);
        }
        $throttled  = [];
        $recipients = dolical_throttle_recipients($event, $user, $recipients, true, $throttled);
        $mail       = dolical_send_invitations($event, $user, $recipients, 'reminder');
        dolical_json_exit(['success' => $mail['sent'] > 0, 'sent' => $mail['sent'], 'error' => implode(' ', array_merge($throttled, $mail['errors']))]);
        break;

    case 'setpercent':
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $event->oldcopy    = clone $event;
        $event->percentage = max(-1, min(100, GETPOSTINT('percent')));
        $result            = $event->update($user);
        dolical_json_exit(['success' => $result > 0, 'error' => $result > 0 ? '' : $event->error]);
        break;

    case 'answer':
        // Only a person invited to the event answers, for himself
        $status = GETPOSTINT('status');
        if (!in_array($status, [-1, 0, 1, 2], true) || !(isset($event->userassigned[$user->id]) || $event->userownerid == $user->id)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $sql   = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . ((int) $status);
        $sql  .= ' WHERE fk_actioncomm = ' . ((int) $event->id) . " AND element_type = 'user' AND fk_element = " . ((int) $user->id);
        $resql = $db->query($sql);
        if ($resql && $db->affected_rows($resql) == 0 && !isset($event->userassigned[$user->id])) {
            $sql   = 'INSERT INTO ' . MAIN_DB_PREFIX . 'actioncomm_resources (fk_actioncomm, element_type, fk_element, mandatory, transparency, answer_status)';
            $sql  .= ' VALUES (' . ((int) $event->id) . ", 'user', " . ((int) $user->id) . ', 0, ' . ((int) $event->transparency) . ', ' . ((int) $status) . ')';
            $resql = $db->query($sql);
        }
        // The database tells the log, not the browser
        if (!$resql) {
            dol_syslog('DoliCal answer: ' . $db->lasterror(), LOG_ERR);
        }
        dolical_json_exit(['success' => (bool) $resql, 'error' => $resql ? '' : $langs->trans('Error')]);
        break;

    case 'delete':
        if (!dolical_can_delete_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        // This date, this one and the following, or the whole series ; the people invited by email are told, the
        // documents of the events go with them (the native deletion leaves them behind, out of reach)
        $scope   = GETPOST('scope', 'aZ09');
        $deleted = dolical_delete_event_series($event, in_array($scope, ['one', 'following', 'all'], true) ? $scope : 'one', $user);
        dolical_json_exit(['success' => $deleted['success'], 'error' => $deleted['success'] ? implode(' ', $deleted['errors']) : (implode(' ', $deleted['errors']) ?: $langs->trans('Error')), 'cancelled' => $deleted['cancelled'], 'deleted' => $deleted['deleted']]);
        break;

    case 'confirm':
        // A slot offered confirmed : the mark goes, the other slots offered with it are removed
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        // The slots kept : several may be, the others offered with them are removed
        // Their dates, changed in the window when they were confirmed
        $slotDates = [];
        $slotEnds  = GETPOST('end', 'array:int');
        foreach (GETPOST('start', 'array:int') as $slotId => $slotStart) {
            $slotDates[(int) $slotId] = [(int) $slotStart, (int) ($slotEnds[$slotId] ?? 0)];
        }
        $confirmed = dolical_confirm_event($event, $user, GETPOST('keep', 'array:int'), $slotDates);
        $warnings  = $confirmed['errors'];
        if ($confirmed['kept'] > 0) {
            $warnings[] = $langs->trans('DoliCalSlotsKept', $confirmed['kept']);
        }
        dolical_json_exit(['success' => $confirmed['success'], 'error' => implode(' ', $warnings), 'confirmed' => $confirmed['confirmed'], 'removed' => $confirmed['removed'], 'cancelled' => $confirmed['cancelled'], 'removedSelf' => $confirmed['removedSelf']]);
        break;

    case 'savereport':
        // The report of a meeting : whoever took part in it, or may change it
        if (!dolical_can_report($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $done   = GETPOSTINT('done') && dolical_can_edit_event($user, $event);
        $result = dolical_save_report($event, GETPOST('report', 'restricthtml'), $done, $user);
        $error  = $result > 0 ? '' : ($event->error ?: $langs->transnoentities('Error'));
        // Its time goes with it : 1 to log it, 2 to remove it
        if ($result > 0 && GETPOSTINT('time') > 0 && dolical_time_form($event, $user) !== null) {
            $seconds = GETPOSTINT('time') === 1 ? (max(0, GETPOSTINT('time_hours')) * 60 + max(0, GETPOSTINT('time_minutes'))) * 60 : 0;
            $userIds = array_filter(array_map('intval', explode(',', GETPOST('time_users', 'intcomma'))));
            $error   = dolical_time_save($event, GETPOST('time_place', 'alphanohtml'), $seconds, $userIds, $user);
        }
        dolical_json_exit(['success' => $error === '', 'error' => $error]);
        break;

    case 'upload':
        // Whoever writes the report of a meeting adds its photos and documents too
        if (!dolical_can_edit_event($user, $event) && !dolical_can_report($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        $result = dol_add_file_process(dolical_get_event_dir($event), 0, 1, 'files', '', null, '', 1, $event);
        $errors = dolical_pull_event_messages();
        dolical_json_exit(['success' => $result > 0, 'error' => implode(' ', $errors), 'files' => dolical_get_event_files($event)]);
        break;

    case 'deletefile':
        if (!dolical_can_edit_event($user, $event)) {
            dolical_json_exit(['success' => false, 'error' => $langs->trans('NotEnoughPermissions')], 403);
        }
        // The name must be one of the files of the event : nothing outside its directory can be reached
        $name = GETPOST('file', 'alphanohtml');
        $dir  = dolical_get_event_dir($event);
        $done = false;
        foreach (dol_dir_list($dir, 'files') as $file) {
            if ($file['name'] === $name) {
                try {
                    $done = dol_delete_file($dir . '/' . $file['name'], 0, 0, 0, $event);
                } catch (Throwable $exception) {
                    // Accented name and ECM table still in latin1 : the lookup of the index fails, the file still goes
                    dol_syslog('DoliCal deletefile ' . $exception->getMessage(), LOG_WARNING);
                    $done = dol_delete_file($dir . '/' . $file['name'], 0, 0, 0, null, false, 0);
                }
                if ($done && image_format_supported($file['name']) >= 0) {
                    dol_delete_file($dir . '/thumbs/' . getImageFileNameForSize($file['name'], '_small'), 0, 0, 0, null, false, 0);
                    dol_delete_file($dir . '/thumbs/' . getImageFileNameForSize($file['name'], '_mini'), 0, 0, 0, null, false, 0);
                }
                break;
            }
        }
        dolical_json_exit(['success' => (bool) $done, 'files' => dolical_get_event_files($event)]);
        break;
}

dolical_json_exit(['success' => false, 'error' => 'UnknownAction'], 400);

/**
 * Messages that dol_add_file_process() left in the session for the next page : the calendar shows them
 * itself, they must not pop up later on another page
 *
 * @return string[] Error and warning messages
 */
function dolical_pull_event_messages(): array
{
    $messages = [];
    foreach (['errors', 'warnings'] as $level) {
        if (!empty($_SESSION['dol_events'][$level])) {
            $messages = array_merge($messages, (array) $_SESSION['dol_events'][$level]);
        }
    }
    unset($_SESSION['dol_events']);

    // Dolibarr writes them for HTML, with entities : the calendar shows them as plain text
    return array_map(function ($message) {
        return dol_html_entity_decode(strip_tags($message), ENT_QUOTES | ENT_HTML5);
    }, $messages);
}
