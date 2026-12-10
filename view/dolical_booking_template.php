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
 * \file    view/dolical_booking_template.php
 * \ingroup dolical
 * \brief   Weekly template of the online booking of a person, as the one of the appointments of Nextcloud : the slots
 *          his page offers each day of the week, placed in a week (js/modules/template.js), saved at once. Each person
 *          has his own ; an administrator opens the one of a colleague with ?id=
 */

// Load DoliCal environment
if (file_exists('../dolical.main.inc.php')) {
    require_once __DIR__ . '/../dolical.main.inc.php';
} elseif (file_exists('../../dolical.main.inc.php')) {
    require_once __DIR__ . '/../../dolical.main.inc.php';
} else {
    die('Include of dolical main fails');
}

require_once __DIR__ . '/../lib/dolical.lib.php';
require_once __DIR__ . '/../lib/dolical_booking.lib.php';

global $conf, $db, $langs, $user;

$langs->loadLangs(['dolical@dolical', 'admin', 'agenda']);

// Security check : the calendar is for the internal users, as the page of the person
$permissionToRead = $user->hasRight('dolical', 'read') && $user->hasRight('agenda', 'myactions', 'read');
if (!$permissionToRead || $user->socid > 0) {
    accessforbidden();
}

$action   = GETPOST('action', 'aZ09');
$personId = GETPOSTINT('id') > 0 ? GETPOSTINT('id') : (int) $user->id;
$isSelf   = $personId === (int) $user->id;

// The template of a colleague : for the administrators, who set up the booking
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

if ($action === 'save' && dolical_valid_post()) {
    // JSON of the page, read as numbers only and checked slot by slot
    $template = dolical_booking_clean_template(json_decode(GETPOST('DOLICAL_BOOKING_SLOTS', 'none'), true));
    if (dolical_booking_save_person_template($person, $template)) {
        setEventMessages($langs->trans('DoliCalTemplateSaved'), null);
        if (empty(array_filter($template))) {
            setEventMessages($langs->trans('DoliCalBookingTemplateEmpty'), null, 'warnings');
        }
    } else {
        setEventMessages($langs->trans('Error'), null, 'errors');
    }
    header('Location: ' . $selfUrl);
    exit;
}

/*
 * View
 */

$template = dolical_booking_template($personId);
$hasOwn   = dolical_booking_has_own_template($personId);
// Back to the page of the person, where the template is summed up : from the setup, it goes back there after
$backUrl  = dol_buildpath('/dolical/view/dolical_booking.php', 1) . (!empty($selfQuery) ? '?' . http_build_query($selfQuery) : '');
// Plain text, escaped once where it is shown : a name with accents would show its entities
$title    = $isSelf ? $langs->transnoentities('DoliCalBookingMyTemplate') : $langs->transnoentities('DoliCalBookingTemplateOf', $person->getFullName($langs));

$days = [];
foreach (range(1, 7) as $isoDay) {
    $days[$isoDay] = $langs->transnoentities('Day' . ($isoDay % 7));
}
$pageTitle = dolical_booking_text('DOLICAL_BOOKING_TITLE', $personId);
$config    = [
    'slots'    => (object) $template,
    'length'   => dolical_booking_duration($personId),
    // The hours out of the day of work greyed, as in the calendar
    'dayStart' => min(23, max(0, getDolGlobalInt('DOLICAL_DAY_START_HOUR', 8))),
    'dayEnd'   => min(24, max(1, getDolGlobalInt('DOLICAL_DAY_END_HOUR', 19))),
    // Name of the slots, as the name of the appointment of Nextcloud : the title of the page of the person
    'label'    => $pageTitle !== '' ? $pageTitle : $langs->transnoentities('DoliCalBookingTitle'),
    'days'     => (object) $days,
    'canWrite' => true,
    'i18n'     => [
        'slots'     => $langs->transnoentities('DoliCalTemplateSlots', '%s'),
        'none'      => $langs->transnoentities('DoliCalBookingDayClosed'),
        'start'     => $langs->transnoentities('DoliCalTemplateStart'),
        'end'       => $langs->transnoentities('DoliCalTemplateEnd'),
        'length'    => $langs->transnoentities('DoliCalTemplateLength'),
        'count'     => $langs->transnoentities('DoliCalTemplateCount'),
        'delete'    => $langs->transnoentities('Delete'),
        'cancel'    => $langs->transnoentities('Cancel'),
        'ok'        => $langs->transnoentities('Validate'),
        'menu'      => $langs->transnoentities('DoliCalTemplateDayMenu'),
        'addSeries' => $langs->transnoentities('DoliCalTemplateAddSeries'),
        'copyTo'    => $langs->transnoentities('DoliCalTemplateCopyTo'),
        'clearDay'  => $langs->transnoentities('DoliCalTemplateClearDay'),
        'clearAsk'  => $langs->transnoentities('DoliCalTemplateClearAsk', '%s'),
        'overlap'   => $langs->transnoentities('DoliCalTemplateOverlap'),
        'skipped'   => $langs->transnoentities('DoliCalTemplateSkipped', '%s'),
        'badTime'   => $langs->transnoentities('DoliCalTemplateBadTime'),
        'unsaved'   => $langs->transnoentities('DoliCalTemplateUnsaved'),
        'edit'      => $langs->transnoentities('DoliCalTemplateEditSlot'),
    ],
];

$js = [dolical_asset('js/dolical.js'), dolical_asset('js/modules/util.js'), dolical_asset('js/modules/template.js')];
llxHeader('', $title, '', '', 0, 0, $js, [dolical_asset('css/dolical.css')], '', 'dolical-page');

require __DIR__ . '/../core/tpl/dolical_booking_template.tpl.php';

llxFooter();
$db->close();
