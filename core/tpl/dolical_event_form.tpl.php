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
 * \file    core/tpl/dolical_event_form.tpl.php
 * \ingroup dolical
 * \brief   Form of an event : creation, edition and duplication, inside the modal of the calendar.
 *
 * Rendered by ajax/event.php (inherits its scope). Expects: $event (null for a new event), $isNew, $formValues,
 * $calendarUsers, $teamAgendas, $eventTypes, $canAssignAll, $selectedContacts, $selectedThirdparty, $selectedProject,
 * $selectedElements, $eventFiles, $recurrenceChoices, $seriesSize, $reminderTypes, $reminder, $mailDates (dates of the
 * mail the event is planned from, see dolical_find_dates()), $formExtra (data of the module whose element was dropped),
 * $alreadyInvited (keys u<id> / c<id> of the people already invited by email), $canPrivate (whether the box « Private »
 * is offered), $langs, $db, $hookmanager.
 * Dates are written in the format of the HTML date inputs, the JavaScript sends them back as timestamps.
 *
 * @var User                                       $user
 * @var array<int, array<string, mixed>>           $calendarUsers
 * @var array<int, array<string, mixed>>           $teamAgendas
 * @var bool                                       $canAssignAll
 * @var array<string, mixed>                       $formValues
 */

$untilDay      = dol_print_date($formValues['recurUntil'], '%Y-%m-%d', 'tzuserrel');
$reminderUnits = ['i' => 'DoliCalReminderMinutes', 'h' => 'DoliCalReminderHours', 'd' => 'DoliCalReminderDays', 'w' => 'DoliCalReminderWeeks'];

$startValue = dol_print_date($formValues['start'], '%Y-%m-%dT%H:%M', 'tzuserrel');
$endValue   = dol_print_date($formValues['end'], '%Y-%m-%dT%H:%M', 'tzuserrel');
$startDay   = dol_print_date($formValues['start'], '%Y-%m-%d', 'tzuserrel');
$endDay     = dol_print_date($formValues['end'], '%Y-%m-%d', 'tzuserrel');

$percentOptions = [-1 => $langs->trans('StatusNotApplicable'), 0 => $langs->trans('StatusActionToDo'), 50 => $langs->trans('StatusActionInProcess'), 100 => $langs->trans('StatusActionDone')];
if (!isset($percentOptions[$formValues['percent']])) {
    $percentOptions[$formValues['percent']] = $langs->trans('StatusActionInProcess') . ' (' . $formValues['percent'] . ' %)';
}

// Without the module of the WYSIWYG editor, the description is a plain field : it shows the text alone, not its tags
$noteEditor = isModEnabled('fckeditor');

$title = $isNew ? $langs->trans('DoliCalNewEvent') : $langs->trans('DoliCalEditEvent');
?>
<div class="modal-header">
    <h2 class="modal-title"><?php echo $title; ?></h2>
    <div class="modal-close"><i class="fas fa-times"></i></div>
</div>
<div class="modal-content">
    <form class="dolical-form" data-id="<?php echo $isNew ? 0 : (int) $event->id; ?>" data-series="<?php echo (int) $seriesSize; ?>" data-recurrence="<?php echo dol_escape_htmltag($formValues['recurrence']); ?>" data-until="<?php echo $untilDay; ?>" autocomplete="off" novalidate>
        <?php // The title typed and the close on one line : the head of the window stays hidden (its text names the window of a mail application) ?>
        <div class="dolical-form__top">
            <input type="text" name="label" class="dolical-form__label noborderfocus" maxlength="255" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalAddTitle')); ?>" value="<?php echo dol_escape_htmltag($formValues['label']); ?>">
            <button type="button" class="dolical-icon-btn modal-close dolical-form__close" title="<?php echo dol_escape_htmltag($langs->trans('Close')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Close')); ?>"><i class="fas fa-times"></i></button>
        </div>

        <div class="dolical-form__grid">
            <div class="dolical-field dolical-field--wide dolical-form__when">
                <i class="far fa-clock dolical-field__icon"></i>
                <?php // The dates of the event, then its other dates (a new event), each line with its own boxes ?>
                <div class="dolical-form__when-lines">
                    <div class="dolical-form__dates" data-chip="<?php echo isset($formValues['mailDate']) ? (int) $formValues['mailDate'] : ''; ?>">
                        <input type="datetime-local" name="start_at" class="dolical-form__time" value="<?php echo $startValue; ?>">
                        <input type="date" name="start_day" class="dolical-form__day" value="<?php echo $startDay; ?>">
                        <span class="dolical-form__arrow"><i class="fas fa-long-arrow-alt-right"></i></span>
                        <input type="datetime-local" name="end_at" class="dolical-form__time" value="<?php echo $endValue; ?>">
                        <input type="date" name="end_day" class="dolical-form__day" value="<?php echo $endDay; ?>">
                        <label class="dolical-check">
                            <input type="checkbox" name="fullday" value="1"<?php echo $formValues['fullday'] ? ' checked' : ''; ?>>
                            <span><?php echo $langs->trans('DoliCalAllDay'); ?></span>
                        </label>
                        <?php if (dolical_tentative_available() && ($isNew || empty($event->recurid))) : ?>
                            <input type="hidden" name="tentative_field" value="1">
                            <label class="dolical-check dolical-form__tentative" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalToConfirmHelp')); ?>">
                                <input type="checkbox" name="tentative" value="1"<?php echo $formValues['tentative'] ? ' checked' : ''; ?>>
                                <span><?php echo $langs->trans('DoliCalToConfirm'); ?></span>
                            </label>
                        <?php endif; ?>
                    </div>
                    <?php if ($isNew) : ?>
                        <?php // Other dates : the same event on each of them ; their lines are drawn by the script, above the button ?>
                        <div class="dolical-form__extras-list">
                            <button type="button" class="dolical-link dolical-form__add-date"><i class="fas fa-plus pictofixedwidth"></i><?php echo $langs->trans('DoliCalOtherDate'); ?></button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($mailDates)) : ?>
                <?php // The dates written in the mail the event is planned from : one click puts one in the dates above ?>
                <div class="dolical-field dolical-field--wide dolical-form__maildates">
                    <i class="far fa-envelope-open dolical-field__icon" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalMailDatesHelp')); ?>"></i>
                    <div class="dolical-form__maildates-list">
                        <span class="dolical-form__maildates-label"><?php echo $langs->trans('DoliCalMailDates'); ?></span>
                        <?php foreach ($mailDates as $index => $mailDate) : ?>
                            <?php
                            $zone      = dolical_reference_timezone();
                            $dateLabel = dolical_print_date($mailDate['start'], '%a %d %b', $zone);
                            // French writes the day and the month in small letters
                            if (strpos((string) $langs->defaultlang, 'fr') === 0) {
                                $dateLabel = dol_strtolower($dateLabel);
                            }
                            if ($mailDate['hasTime']) {
                                $dateLabel .= ' · ' . dolical_print_date($mailDate['start'], '%H:%M', $zone) . ' – ' . dolical_print_date($mailDate['end'], '%H:%M', $zone);
                            }
                            ?>
                            <button type="button" class="dolical-form__maildate<?php echo isset($formValues['mailDate']) && $formValues['mailDate'] === $index ? ' is-active' : ''; ?>" data-index="<?php echo (int) $index; ?>"
                                    data-start="<?php echo dolical_print_date($mailDate['start'], '%Y-%m-%dT%H:%M', $zone); ?>"
                                    data-end="<?php echo dolical_print_date($mailDate['end'], '%Y-%m-%dT%H:%M', $zone); ?>"
                                    data-has-time="<?php echo $mailDate['hasTime'] ? 1 : 0; ?>"
                                    title="<?php echo dol_escape_htmltag('« ' . $mailDate['excerpt'] . ' »'); ?>"><?php echo dol_escape_htmltag($dateLabel); ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="dolical-field dolical-field--wide dolical-form__repeat<?php echo $formValues['recurrence'] !== '' ? ' is-repeating' : ''; ?>">
                <i class="fas fa-redo-alt dolical-field__icon" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalRepeat')); ?>"></i>
                <div class="dolical-form__repeat-line">
                    <select name="recurrence" class="dolical-select dolical-form__recurrence" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalRepeat')); ?>">
                        <?php foreach ($recurrenceChoices as $kind => $label) : ?>
                            <option value="<?php echo dol_escape_htmltag($kind); ?>"<?php echo $kind === $formValues['recurrence'] ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label class="dolical-form__until">
                        <span><?php echo $langs->trans('DoliCalRepeatUntilLabel'); ?></span>
                        <input type="date" name="recur_until_day" value="<?php echo $untilDay; ?>">
                    </label>
                </div>
                <?php if ($seriesSize > 1) : ?>
                    <span class="dolical-field__help"><i class="fas fa-info-circle"></i> <?php echo $langs->trans('DoliCalPartOfSeries', $seriesSize); ?></span>
                <?php endif; ?>
            </div>

            <?php if (!empty($eventTypes)) : ?>
                <div class="dolical-field">
                    <label for="dolical-type"><?php echo $langs->trans('Type'); ?></label>
                    <select id="dolical-type" name="type_code" class="dolical-select">
                        <?php foreach ($eventTypes as $type) : ?>
                            <option value="<?php echo dol_escape_htmltag($type['code']); ?>"<?php echo $type['code'] === $formValues['type_code'] ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($type['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="dolical-field">
                <label for="dolical-percent"><?php echo $langs->trans('Status'); ?></label>
                <select id="dolical-percent" name="percent" class="dolical-select">
                    <?php foreach ($percentOptions as $value => $label) : ?>
                        <option value="<?php echo (int) $value; ?>"<?php echo (int) $value === (int) $formValues['percent'] ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if (!getDolGlobalString('AGENDA_DISABLE_LOCATION')) : ?>
                <div class="dolical-field dolical-field--wide">
                    <label for="dolical-location"><i class="fas fa-map-marker-alt pictofixedwidth"></i><?php echo $langs->trans('Location'); ?></label>
                    <input type="text" id="dolical-location" name="location" maxlength="255" value="<?php echo dol_escape_htmltag($formValues['location']); ?>">
                </div>
            <?php endif; ?>

            <?php if (dolical_visio_available()) : ?>
                <?php // Sent with the invitations : the people invited join from their mail ?>
                <div class="dolical-field dolical-field--wide">
                    <label for="dolical-visio"><i class="fas fa-video pictofixedwidth"></i><?php echo $langs->trans('DoliCalVisio'); ?></label>
                    <input type="text" inputmode="url" id="dolical-visio" name="visio" maxlength="<?php echo DOLICAL_VISIO_MAX; ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalVisioPlaceholder')); ?>" value="<?php echo dol_escape_htmltag($formValues['visio'] ?? ''); ?>">
                </div>
            <?php endif; ?>

            <?php // With team agendas, the field chooses the agenda of the event : a person, its organizer, or a team agenda ?>
            <?php
            $ownerKey    = (int) $formValues['owner_id'];
            // Chosen by whoever plans in the agendas of others : the one the event is in, and the ones he plans in (his own
            // among them when he may). An event in an agenda he does not plan in stays there : the list is locked on it
            $locked      = $canAssignAll && !$isNew && !dolical_access_can_plan($user, $ownerKey);
            $planable    = function (array $agenda) use ($user, $ownerKey, $canAssignAll, $locked): bool {
                if ($locked) {
                    return $agenda['id'] === $ownerKey;
                }
                return !$canAssignAll || $agenda['id'] === $ownerKey || dolical_access_can_plan($user, $agenda['id']);
            };
            $ownerPeople = array_filter($calendarUsers, $planable);
            $ownerTeams  = array_filter($teamAgendas, $planable);
            ?>
            <div class="dolical-field">
                <label for="dolical-owner"><i class="<?php echo empty($teamAgendas) ? 'fas fa-crown' : 'far fa-calendar-alt'; ?> pictofixedwidth"></i><?php echo $langs->trans(empty($teamAgendas) ? 'DoliCalOrganizer' : 'DoliCalAgenda'); ?></label>
                <select id="dolical-owner" name="owner_id" class="dolical-select"<?php echo $canAssignAll && !$locked ? '' : ' disabled'; ?>>
                    <?php if (!empty($ownerTeams)) : ?>
                        <optgroup label="<?php echo dol_escape_htmltag($langs->trans('DoliCalPeople')); ?>">
                    <?php endif; ?>
                    <?php foreach ($ownerPeople as $calendarUser) : ?>
                        <option value="<?php echo $calendarUser['id']; ?>"<?php echo $calendarUser['id'] === $ownerKey ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($calendarUser['name']); ?></option>
                    <?php endforeach; ?>
                    <?php if (!empty($ownerTeams)) : ?>
                        </optgroup>
                        <optgroup label="<?php echo dol_escape_htmltag($langs->trans('DoliCalTeamAgendas')); ?>">
                            <?php foreach ($ownerTeams as $teamAgenda) : ?>
                                <option value="<?php echo $teamAgenda['id']; ?>"<?php echo $teamAgenda['id'] === $ownerKey ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($teamAgenda['name']); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <?php if (!isset($ownerPeople[$ownerKey]) && !isset($ownerTeams[$ownerKey]) && $ownerKey !== 0) : ?>
                        <option value="<?php echo $ownerKey; ?>" selected><?php echo dol_escape_htmltag($ownerKey < 0 ? dolical_team_agenda_name(dolical_agenda_from_key($ownerKey)) : '#' . $ownerKey); ?></option>
                    <?php endif; ?>
                </select>
            </div>

            <div class="dolical-field dolical-field--check">
                <label class="dolical-check">
                    <input type="checkbox" name="busy" value="1"<?php echo $formValues['busy'] ? ' checked' : ''; ?>>
                    <span><?php echo $langs->trans('DoliCalBusy'); ?></span>
                </label>
                <?php // Offered to the people of the event only : someone else would hide it from himself ?>
                <?php if ($canPrivate) : ?>
                    <input type="hidden" name="private_field" value="1">
                    <label class="dolical-check dolical-form__private" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalPrivateHelp')); ?>">
                        <input type="checkbox" name="private" value="1"<?php echo $formValues['private'] ? ' checked' : ''; ?>>
                        <span><i class="fas fa-lock"></i> <?php echo $langs->trans('DoliCalPrivate'); ?></span>
                    </label>
                <?php endif; ?>
            </div>

            <div class="dolical-field dolical-field--wide">
                <label for="dolical-users"><i class="fas fa-user-friends pictofixedwidth"></i><?php echo $langs->trans('DoliCalInvitedUsers'); ?></label>
                <select id="dolical-users" name="user_ids[]" class="dolical-select2" multiple data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalAddPeople')); ?>">
                    <?php foreach ($calendarUsers as $calendarUser) : ?>
                        <option value="<?php echo $calendarUser['id']; ?>"<?php echo in_array($calendarUser['id'], $formValues['user_ids']) ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($calendarUser['name'] . ($calendarUser['email'] !== '' ? ' <' . $calendarUser['email'] . '>' : '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="dolical-field dolical-field--wide dolical-form__conflicts" aria-live="polite"></div>

            <div class="dolical-field">
                <label for="dolical-thirdparty"><i class="far fa-building pictofixedwidth"></i><?php echo $langs->trans('ThirdParty'); ?></label>
                <select id="dolical-thirdparty" name="socid" class="dolical-select2" data-ajax-type="thirdparty" data-allow-clear="1" data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchThirdparty')); ?>">
                    <option value=""></option>
                    <?php if ($selectedThirdparty !== '') : ?>
                        <option value="<?php echo (int) $formValues['socid']; ?>" selected><?php echo dol_escape_htmltag($selectedThirdparty); ?></option>
                    <?php endif; ?>
                </select>
            </div>

            <?php if (isModEnabled('project')) : ?>
                <div class="dolical-field">
                    <label for="dolical-project"><i class="fas fa-project-diagram pictofixedwidth"></i><?php echo $langs->trans('Project'); ?></label>
                    <select id="dolical-project" name="project_id" class="dolical-select2" data-ajax-type="project" data-allow-clear="1" data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchProject')); ?>">
                        <option value=""></option>
                        <?php if ($selectedProject !== '') : ?>
                            <option value="<?php echo (int) $formValues['project_id']; ?>" selected><?php echo dol_escape_htmltag($selectedProject); ?></option>
                        <?php endif; ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="dolical-field dolical-field--wide">
                <label for="dolical-contacts"><i class="far fa-address-book pictofixedwidth"></i><?php echo $langs->trans('DoliCalContacts'); ?></label>
                <select id="dolical-contacts" name="contact_ids[]" class="dolical-select2" data-ajax-type="contact" data-tags="email" multiple data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchContacts')); ?>" data-new-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalNewContactByEmail', '%EMAIL%')); ?>">
                    <?php foreach ($selectedContacts as $contactId => $text) : ?>
                        <option value="<?php echo dol_escape_htmltag((string) $contactId); ?>" selected><?php echo dol_escape_htmltag($text); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="dolical-field dolical-field--wide">
                <label for="dolical-elements"><i class="fas fa-link pictofixedwidth"></i><?php echo $langs->trans('DoliCalLinkedElements'); ?></label>
                <select id="dolical-elements" name="elements[]" class="dolical-select2" data-ajax-type="element" multiple data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchElements')); ?>">
                    <?php foreach ($selectedElements as $key => $text) : ?>
                        <option value="<?php echo dol_escape_htmltag($key); ?>" selected><?php echo dol_escape_htmltag($text); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="dolical-field__help"><?php echo $langs->trans('DoliCalLinkedElementsHelp'); ?></span>
            </div>

            <div class="dolical-field dolical-field--wide">
                <label for="<?php echo $noteEditor ? 'note' : 'dolical-note'; ?>"><i class="fas fa-align-left pictofixedwidth"></i><?php echo $langs->trans('Description'); ?></label>
                <?php if ($noteEditor) : ?>
                    <?php echo dolical_editor('note', $formValues['note'], 'dolibarr_details', 120); ?>
                <?php else : ?>
                    <textarea id="dolical-note" name="note" rows="4"><?php echo dol_escape_htmltag(dol_textishtml($formValues['note']) ? dol_string_nohtmltag($formValues['note'], 0) : $formValues['note'], 0, 1); ?></textarea>
                <?php endif; ?>
            </div>

            <div class="dolical-field dolical-field--wide dolical-files" data-id="<?php echo $isNew ? 0 : (int) $event->id; ?>">
                <label><i class="fas fa-paperclip pictofixedwidth"></i><?php echo $langs->trans('DoliCalAttachments'); ?></label>
                <?php if (!empty($eventFiles)) : ?>
                    <ul class="dolical-files__list">
                        <?php foreach ($eventFiles as $file) : ?>
                            <li class="dolical-file">
                                <span class="dolical-file__icon"><?php echo $file['icon']; ?></span>
                                <div class="dolical-file__body">
                                    <a class="dolical-file__name" href="<?php echo dol_escape_htmltag($file['url']); ?>" target="_blank" rel="noopener"><?php echo dol_escape_htmltag($file['name']); ?></a>
                                    <span class="dolical-card__muted"><?php echo dol_escape_htmltag($file['size']); ?></span>
                                </div>
                                <button type="button" class="dolical-icon-btn dolical-file__delete" data-file="<?php echo dol_escape_htmltag($file['name']); ?>" title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="far fa-trash-alt"></i></button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <label class="dolical-dropzone dolical-dropzone--form">
                    <input type="file" name="files[]" class="dolical-form__files" multiple>
                    <i class="fas fa-cloud-upload-alt"></i>
                    <span class="dolical-dropzone__text" data-empty="<?php echo dol_escape_htmltag($langs->trans('DoliCalDropFiles')); ?>"><?php echo $langs->trans('DoliCalDropFiles'); ?></span>
                </label>
            </div>

            <?php if (!empty($reminderTypes)) : ?>
                <div class="dolical-field dolical-field--wide dolical-form__reminder<?php echo $reminder['enabled'] ? ' is-on' : ''; ?>">
                    <label class="dolical-switch">
                        <input type="checkbox" name="reminder" value="1"<?php echo $reminder['enabled'] ? ' checked' : ''; ?>>
                        <span class="dolical-switch__track"></span>
                        <i class="far fa-bell"></i>
                        <span><?php echo $langs->trans('DoliCalReminderSwitch'); ?></span>
                    </label>
                    <div class="dolical-form__reminder-options">
                        <input type="number" name="reminder_offset" min="0" max="999" value="<?php echo (int) $reminder['offset']; ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalReminderDelay')); ?>">
                        <select name="reminder_unit" class="dolical-select">
                            <?php foreach ($reminderUnits as $unit => $labelKey) : ?>
                                <option value="<?php echo $unit; ?>"<?php echo $unit === $reminder['unit'] ? ' selected' : ''; ?>><?php echo dol_strtolower($langs->trans($labelKey)); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span><?php echo $langs->trans('DoliCalReminderBeforeBy'); ?></span>
                        <?php foreach ($reminderTypes as $type => $label) : ?>
                            <label class="dolical-check">
                                <input type="checkbox" name="reminder_types[]" value="<?php echo $type; ?>"<?php echo in_array($type, $reminder['types'], true) ? ' checked' : ''; ?>>
                                <i class="<?php echo $type === 'email' ? 'far fa-envelope' : 'far fa-window-maximize'; ?>"></i>
                                <span><?php echo dol_escape_htmltag($label); ?></span>
                            </label>
                        <?php endforeach; ?>
                        <label class="dolical-check">
                            <input type="checkbox" name="reminder_everyone" value="1"<?php echo !empty($reminder['everyone']) ? ' checked' : ''; ?>>
                            <span><?php echo $langs->trans('DoliCalReminderEveryone'); ?></span>
                        </label>
                    </div>
                    <span class="dolical-field__help dolical-form__notif-blocked"><i class="fas fa-ban"></i> <?php echo $langs->trans('DoliCalReminderBlocked'); ?></span>
                </div>
            <?php endif; ?>

            <?php // Nobody is written to without being ticked : one box for each person of the form not invited yet, none ticked (js : eventform.renderInvites) ?>
            <div class="dolical-field dolical-field--wide dolical-form__invite" data-invited="<?php echo dol_escape_htmltag(implode(',', $alreadyInvited)); ?>" hidden>
                <span class="dolical-form__invite-title"><i class="far fa-paper-plane"></i><?php echo $langs->trans('DoliCalInviteByEmail'); ?></span>
                <div class="dolical-form__invite-list" data-no-email="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalNoEmail')); ?>"></div>
                <span class="dolical-field__help"><?php echo $langs->trans('DoliCalInviteByEmailHelp'); ?></span>
            </div>

            <?php if (!empty($alreadyInvited)) : ?>
                <div class="dolical-field dolical-field--wide dolical-form__notify">
                    <?php // A switch, as the one of the reminder : both turn a sending on or off ?>
                    <label class="dolical-switch">
                        <input type="checkbox" name="notify" value="1">
                        <span class="dolical-switch__track"></span>
                        <i class="far fa-envelope"></i>
                        <span><?php echo $langs->trans('DoliCalNotifyParticipants', count($alreadyInvited)); ?></span>
                    </label>
                    <span class="dolical-field__help"><?php echo $langs->trans('DoliCalNotifyParticipantsHelp'); ?></span>
                </div>
            <?php endif; ?>

            <?php
            // The fields of the other modules, sent with the form (action 'save') : $action is 'create' or 'edit', as on
            // the card of the agenda of Dolibarr
            $hookObject = $event !== null ? $event : new ActionComm($db);
            $hookAction = $isNew ? 'create' : 'edit';
            $hookmanager->executeHooks('formObjectOptions', ['view' => 'form', 'extra' => $formExtra], $hookObject, $hookAction);
            echo $hookmanager->resPrint;
            ?>
        </div>
        <input type="hidden" name="note_changed" value="0">
        <?php if (!empty($formValues['email_msgid'])) : ?>
            <input type="hidden" name="email_msgid" value="<?php echo dol_escape_htmltag($formValues['email_msgid']); ?>">
        <?php endif; ?>
    </form>
</div>
<div class="modal-footer">
    <span class="dolical-form__error"></span>
    <button type="button" class="dolical-btn modal-close"><?php echo $langs->trans('Cancel'); ?></button>
    <button type="button" class="dolical-btn dolical-btn--primary dolical-form__submit"><i class="fas fa-check"></i><?php echo $langs->trans('Save'); ?></button>
</div>
