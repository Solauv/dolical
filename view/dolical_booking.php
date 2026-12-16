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
 * \file    view/dolical_booking.php
 * \ingroup dolical
 * \brief   Page of a person for the online booking : the link of his public page to share and its settings, in the
 *          sections of the appointments of Nextcloud (planning, contact, mails and notifications, form, reminders,
 *          video call). An administrator opens the one of a colleague with ?id=
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once __DIR__ . '/../lib/dolical_booking.lib.php';

global $conf, $db, $langs, $user;

$langs->loadLangs(['dolical@dolical', 'agenda', 'errors']);

// Security check : the calendar is for the internal users
$permissionToRead = $user->hasRight('dolical', 'read') && $user->hasRight('agenda', 'myactions', 'read');
if (!$permissionToRead || $user->socid > 0) {
    accessforbidden();
}

$action   = GETPOST('action', 'aZ09');
$personId = GETPOSTINT('id') > 0 ? GETPOSTINT('id') : (int) $user->id;
$isSelf   = $personId === (int) $user->id;

// The page of a colleague : for the administrators, who set up the booking
if (!$isSelf && !$user->admin) {
    accessforbidden();
}
$person = new User($db);
if ($person->fetch($personId) <= 0 || (int) $person->statut !== 1 || $person->socid > 0) {
    accessforbidden();
}

// Opened from the setup of the online booking : saved, it stays so, and its link goes back there
$fromSetup = GETPOST('from', 'aZ09') === 'setup';
$selfQuery = array_filter(['id' => $isSelf ? 0 : $personId, 'from' => $fromSetup ? 'setup' : '']);
$selfUrl   = $_SERVER['PHP_SELF'] . (!empty($selfQuery) ? '?' . http_build_query($selfQuery) : '');

/*
 * Actions
 */

if ($action === 'update' && dolical_valid_post()) {
    $settings = [];
    foreach (array_keys(DOLICAL_BOOKING_SWITCHES) as $name) {
        $settings[$name] = GETPOSTINT($name) ? 1 : 0;
    }
    foreach (DOLICAL_BOOKING_NUMBERS as $name => [$default, $min, $max]) {
        $settings[$name] = min($max, max($min, GETPOSTINT($name)));
    }
    $phoneField = GETPOST('DOLICAL_BOOKING_PHONE_FIELD', 'aZ09');
    $settings['DOLICAL_BOOKING_PHONE_FIELD'] = isset(DOLICAL_BOOKING_PHONE_MODES[$phoneField]) ? $phoneField : 'optional';

    // Lists : none chosen is a choice too
    $agendas = array_diff(dolical_filter_agenda_keys(GETPOST('DOLICAL_BOOKING_AGENDAS', 'array:int')), [$personId]);
    $settings['DOLICAL_BOOKING_AGENDAS']   = implode(',', $agendas);
    $reminders = array_intersect(array_keys(DOLICAL_BOOKING_REMINDER_DELAYS), array_map('intval', GETPOST('DOLICAL_BOOKING_REMINDERS', 'array:int')));
    $settings['DOLICAL_BOOKING_REMINDERS'] = implode(',', $reminders);

    // The types of appointment, in the order of the form
    $keys    = GETPOST('DOLICAL_BOOKING_TYPE_KEY', 'array:aZ09');
    // One by line, under the name of its line : HTML of the editor, cleaned of anything that runs
    $details = array_values(GETPOST('DOLICAL_BOOKING_TYPE_DETAIL', 'array:restricthtml'));
    $hours   = GETPOST('DOLICAL_BOOKING_TYPE_HOURS', 'array:int');
    $minutes = GETPOST('DOLICAL_BOOKING_TYPE_MINUTES', 'array:int');
    $visios  = GETPOST('DOLICAL_BOOKING_TYPE_VISIO', 'array:int');
    $typed   = [];
    // The names too when they come from the editor ; their text alone is the title of the events
    $hasEditor = dolical_booking_name_editor();
    $names     = array_values(GETPOST('DOLICAL_BOOKING_TYPE_LABEL', $hasEditor ? 'array:restricthtml' : 'array:nohtml'));
    foreach ($names as $index => $name) {
        $label = $hasEditor ? dolical_booking_name_text($name) : $name;
        if ($hasEditor && (dol_strlen($label) > DOLICAL_BOOKING_TYPE_LABEL_MAX || dol_strlen($name) > DOLICAL_BOOKING_TYPE_HTML_MAX)) {
            setEventMessages($langs->trans('DoliCalBookingTypeLabelTooLong', dol_trunc($label, DOLICAL_BOOKING_TYPE_LABEL_MAX), DOLICAL_BOOKING_TYPE_LABEL_MAX), null, 'warnings');
        }
        $detail = dolical_clean_html($details[$index] ?? '');
        if (dol_strlen($detail) > DOLICAL_BOOKING_TYPE_DETAIL_MAX) {
            // Cut, its HTML would be broken : said, and the one before is kept
            setEventMessages($langs->trans('DoliCalBookingTypeDetailTooLong', $label, DOLICAL_BOOKING_TYPE_DETAIL_MAX), null, 'errors');
            $detail = dolical_booking_types($personId)[$keys[$index] ?? '']['detail'] ?? '';
        }
        $typed[] = [
            'key'    => $keys[$index] ?? '',
            'label'  => $label,
            'html'   => $hasEditor ? $name : '',
            'detail' => $detail,
            'length' => 60 * (int) ($hours[$index] ?? 0) + (int) ($minutes[$index] ?? 0),
            'visio'  => (int) ($visios[$index] ?? 1),
        ];
    }
    $types = dolical_booking_clean_types($typed);
    $settings['DOLICAL_BOOKING_TYPES'] = empty($types) ? '' : (string) json_encode(array_values($types));

    // The presentation is HTML of the editor, cleaned of anything that runs ; the titles are plain text
    foreach (array_keys(DOLICAL_BOOKING_TEXTS) as $name) {
        $settings[$name] = dolical_booking_store_text($name, GETPOST($name, $name === 'DOLICAL_BOOKING_INTRO' ? 'restricthtml' : 'nohtml'));
    }
    // The other texts, plain : an address typed wrong is said and the one before is kept
    foreach (array_diff(array_keys(DOLICAL_BOOKING_SETTING_TEXTS), DOLICAL_BOOKING_COMMON_TEXTS) as $name) {
        $text = trim(GETPOST($name, 'nohtml'));
        if ($text !== '' && in_array($name, ['DOLICAL_BOOKING_VISIO', 'DOLICAL_BOOKING_VISIO_SERVER'], true)) {
            $url = dolical_clean_url($text);
            if ($url === '') {
                setEventMessages($langs->trans('DoliCalBookingUrlInvalid', $text), null, 'errors');
                continue;
            }
            $text = $url;
        }
        if ($name === 'DOLICAL_BOOKING_EMAIL' && $text !== '' && !isValidEmail($text)) {
            setEventMessages($langs->trans('DoliCalBookingEmailInvalid', $text), null, 'errors');
            continue;
        }
        $settings[$name] = dolical_booking_store_setting($name, $text);
    }
    // The section of the video call is not on the page without its extra field
    if (!dolical_visio_available()) {
        unset($settings['DOLICAL_BOOKING_VISIO_ROOMS'], $settings['DOLICAL_BOOKING_VISIO_SERVER'], $settings['DOLICAL_BOOKING_VISIO']);
    }

    if (dolical_booking_save_person_settings($person, $settings)) {
        setEventMessages($langs->trans('DoliCalBookingSettingsSaved'), null);
    } else {
        setEventMessages($langs->trans('Error'), null, 'errors');
    }
    header('Location: ' . $selfUrl);
    exit;
}

/*
 * View
 */

$isOpen    = getDolGlobalInt('DOLICAL_BOOKING') > 0;
$isOffered = in_array($personId, dolical_booking_user_ids(), true);
$publicUrl = dolical_booking_public_url($personId);
// The short link to share, when Saturne makes them : made once, only for a page that is open
$shortUrl  = $isOpen && $isOffered ? dolical_booking_short_url($personId, $user) : '';
$types     = dolical_booking_types($personId);
// The slots of his weekly template in a few words, and its page, from the setup going back there
$slotSummary    = dolical_booking_template_summary($personId);
$hasOwnTemplate = dolical_booking_has_own_template($personId);
$templateUrl    = dol_buildpath('/dolical/view/dolical_booking_template.php', 1) . (!empty($selfQuery) ? '?' . http_build_query($selfQuery) : '');
// The agendas that may take the slots of the page, the team agendas among them
$agendas = dolical_booking_conflict_candidates();
unset($agendas[$personId]);
$form    = new Form($db);

// Plain text, escaped once where it is shown : a name with accents would show its entities
$title = $isSelf ? $langs->transnoentities('DoliCalBookingMyPage') : $langs->transnoentities('DoliCalBookingPageOf', $person->getFullName($langs));

dolical_header($title, 'dolical-page', ['setup']);

require __DIR__ . '/../core/tpl/dolical_booking.tpl.php';

// End of page
llxFooter();
$db->close();
