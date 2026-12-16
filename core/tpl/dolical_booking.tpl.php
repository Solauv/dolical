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
 * \file    core/tpl/dolical_booking.tpl.php
 * \ingroup dolical
 * \brief   Page of a person for the online booking : his link, then his settings, a card for each section of the
 *          appointments of Nextcloud. Same layout as the setup of the module (core/tpl/dolical_booking_setup.tpl.php).
 *
 * Rendered by view/dolical_booking.php (inherits its scope). Expects: $title, $isSelf, $fromSetup, $isOpen, $isOffered,
 * $publicUrl, $shortUrl, $types, $personId, $agendas, $slotSummary, $hasOwnTemplate, $templateUrl, $form, $user, $langs.
 */

// The lines, switches and numbers of the setup pages (lib/dolical.lib.php), with the values of the person
$setting = function (string $labelKey, string $helpHtml, string $field, string $layout = 'inline', string $depends = '') use ($langs): string {
    return dolical_setting($langs->trans($labelKey), $helpHtml, $field, $layout, $depends);
};
$switch = function (string $name, string $labelKey = '') use ($langs, $personId): string {
    return dolical_setting_switch($name, dolical_booking_switch($name, $personId), $labelKey !== '' ? $langs->trans($labelKey) : '');
};
$number = function (string $name, string $unitKey) use ($langs, $personId): string {
    [, $min, $max] = DOLICAL_BOOKING_NUMBERS[$name];
    return dolical_setting_number($name, dolical_booking_number($name, $personId), $min, $max, $langs->trans($unitKey));
};

/**
 * A text of one line
 *
 * @param  string $name           Name of the setting
 * @param  string $placeholderKey Key of translation of the example ('' for none)
 * @return string
 */
$text = function (string $name, string $placeholderKey = '') use ($langs, $personId): string {
    $max = DOLICAL_BOOKING_SETTING_TEXTS[$name] ?? DOLICAL_BOOKING_TEXTS[$name];
    return '<input type="text" name="' . $name . '" maxlength="' . $max . '" placeholder="' . dol_escape_htmltag($placeholderKey !== '' ? $langs->trans($placeholderKey) : '') . '" value="' . dol_escape_htmltag(dolical_booking_text($name, $personId)) . '">';
};

/**
 * A text of several lines : its lines kept, without keepn the escape writes them as « \n » and a save would store that
 *
 * @param  string $name           Name of the setting
 * @param  string $placeholderKey Key of translation of the example ('' for none)
 * @return string
 */
$textarea = function (string $name, string $placeholderKey = '') use ($langs, $personId): string {
    return '<textarea name="' . $name . '" rows="3" maxlength="' . DOLICAL_BOOKING_SETTING_TEXTS[$name] . '" placeholder="' . dol_escape_htmltag($placeholderKey !== '' ? $langs->trans($placeholderKey) : '') . '">' . dol_escape_htmltag(dolical_booking_text($name, $personId), 0, 1) . '</textarea>';
};

// The sections, in the order of Nextcloud : anchor, icon, title
$sections = [
    'link'      => ['fas fa-link', $isSelf ? 'DoliCalBookingMineLink' : 'DoliCalBookingLinks'],
    'planning'  => ['far fa-calendar-alt', 'DoliCalBookingSectionPlanning'],
    'contact'   => ['far fa-address-card', 'DoliCalBookingSectionContact'],
    'mails'     => ['far fa-envelope', 'DoliCalBookingSectionMails'],
    'form'      => ['fas fa-list-ul', 'DoliCalBookingSectionForm'],
    'reminders' => ['far fa-bell', 'DoliCalBookingSectionReminders'],
    'visio'     => ['fas fa-video', 'DoliCalBookingSectionVisio'],
];
// Not open, the page has no link to share ; without its extra field, an appointment has no video call link
if (!$isOpen || !$isOffered) {
    unset($sections['link']);
}
if (!dolical_visio_available()) {
    unset($sections['visio']);
}
$head = function (string $anchor) use ($sections, $langs): string {
    return dolical_setting_card_title($sections[$anchor][0], $langs->trans($sections[$anchor][1]));
};

// Back where the page was opened from : the setup of the online booking, else the calendar
$backToSetup = $fromSetup || !$isSelf;
?>
<div class="dolical-booking-mine">
    <a class="dolical-booking-mine__back" href="<?php echo dol_buildpath($backToSetup ? '/dolical/admin/booking.php' : '/dolical/dolicalindex.php', 1) . ($backToSetup ? '#dolical-setup-people' : ''); ?>"><i class="fas fa-arrow-left pictofixedwidth"></i><?php echo $langs->trans($backToSetup ? 'DoliCalBackToSetup' : 'DoliCalBackToCalendar'); ?></a>

    <div class="dolical-booking-mine__intro">
        <h1><i class="far fa-calendar-check pictofixedwidth"></i><?php echo dol_escape_htmltag($title); ?></h1>
        <p><?php echo $langs->trans($isSelf ? 'DoliCalBookingMineIntro' : 'DoliCalBookingPageOfIntro'); ?></p>
    </div>

    <?php if (!isset($sections['link'])) : ?>
        <div class="dolical-sync__notice dolical-sync__notice--warning">
            <i class="fas fa-ban"></i>
            <span>
                <?php echo $langs->trans(!$isOpen ? 'DoliCalBookingMineClosed' : 'DoliCalBookingMineNotOffered'); ?>
                <?php if ($user->admin) : ?>
                    <a href="<?php echo dol_buildpath('/dolical/admin/booking.php', 1); ?>"><?php echo $langs->trans('DoliCalSetup'); ?></a>
                <?php endif; ?>
            </span>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" class="dolical-setup" data-config="<?php echo dol_escape_htmltag(json_encode(['i18n' => ['copied' => $langs->transnoentities('DoliCalCopied')]])); ?>">
        <input type="hidden" name="token" value="<?php echo newToken(); ?>">
        <input type="hidden" name="action" value="update">
        <?php if (!$isSelf) : ?>
            <input type="hidden" name="id" value="<?php echo (int) $personId; ?>">
        <?php endif; ?>
        <?php if ($fromSetup) : ?>
            <input type="hidden" name="from" value="setup">
        <?php endif; ?>

        <nav class="dolical-setup__nav">
            <?php foreach ($sections as $anchor => [$icon, $labelKey]) : ?>
                <a href="#dolical-setup-<?php echo $anchor; ?>" data-section="<?php echo $anchor; ?>"><i class="<?php echo $icon; ?> pictofixedwidth"></i><?php echo $langs->trans($labelKey); ?></a>
            <?php endforeach; ?>
        </nav>

        <div class="dolical-setup__cards">
            <?php if (isset($sections['link'])) : ?>
                <section class="dolical-sync__card dolical-setup__card dolical-booking-mine__links" id="dolical-setup-link">
                    <?php echo $head('link'); ?>
                    <?php
                    // The short link first when Saturne makes one, the full one under it
                    $links = $shortUrl !== '' ? ['DoliCalBookingShortLink' => $shortUrl, 'DoliCalBookingFullLink' => $publicUrl] : ['Link' => $publicUrl];
                    ?>
                    <?php foreach ($links as $labelKey => $url) : ?>
                        <div class="dolical-sync__field<?php echo $labelKey === 'DoliCalBookingFullLink' ? ' dolical-sync__field--secondary' : ''; ?>">
                            <span class="dolical-sync__label"><?php echo $langs->trans($labelKey); ?></span>
                            <code class="dolical-sync__value"><?php echo dol_escape_htmltag($url); ?></code>
                            <span class="nowraponall">
                                <button type="button" class="dolical-icon-btn dolical-copy" data-copy="<?php echo dol_escape_htmltag($url); ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalCopy')); ?>"><i class="far fa-copy"></i></button>
                                <a class="dolical-icon-btn" href="<?php echo dol_escape_htmltag($url); ?>" target="_blank" rel="noopener" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingMineOpen')); ?>"><i class="fas fa-external-link-alt"></i></a>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <p class="dolical-card__muted"><?php echo $langs->trans('DoliCalBookingMineLinkHelp'); ?></p>
                </section>
            <?php endif; ?>

            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-planning">
                <?php echo $head('planning'); ?>
                <?php
                $slotsHelp   = $langs->trans('DoliCalBookingTemplateHelp') . ($hasOwnTemplate ? '' : ' ' . $langs->trans('DoliCalBookingTemplateInheritedShort'));
                $slotsField  = $slotSummary !== '' ? '<span>' . dol_escape_htmltag($slotSummary) . '</span>' : '<span class="dolical-setting__warning">' . $langs->trans('DoliCalBookingTemplateNone') . '</span>';
                $slotsField .= '<a class="dolical-btn dolical-btn--small" href="' . dol_escape_htmltag($templateUrl) . '"><i class="far fa-calendar-alt"></i>' . $langs->trans('DoliCalBookingTemplateEdit') . '</a>';
                echo $setting('DoliCalTemplate', $slotsHelp, '<div class="dolical-booking-mine__slots">' . $slotsField . '</div>', 'stacked');
                ?>
                <div class="dolical-setting dolical-setting--stacked">
                    <div class="dolical-setting__text">
                        <span class="dolical-setting__name"><?php echo $langs->trans('DoliCalBookingTypes'); ?></span>
                        <span class="dolical-setting__help"><?php echo $langs->trans('DoliCalBookingTypesHelp'); ?></span>
                    </div>
                    <div class="dolical-booking-types" data-max="<?php echo DOLICAL_BOOKING_TYPES_MAX; ?>">
                        <div class="dolical-booking-types__list">
                            <?php foreach ($types as $line) : ?>
                                <?php require __DIR__ . '/dolical_booking_type.tpl.php'; ?>
                            <?php endforeach; ?>
                        </div>
                        <template class="dolical-booking-types__model">
                            <?php $line = ['key' => '', 'label' => '', 'html' => '', 'detail' => '', 'length' => dolical_booking_duration($personId), 'visio' => true]; ?>
                            <?php require __DIR__ . '/dolical_booking_type.tpl.php'; ?>
                        </template>
                        <?php if (in_array(true, array_column($types, 'visio'), true) && dolical_visio_available() && !dolical_booking_has_visio($personId)) : ?>
                            <p class="dolical-card__muted"><?php echo $langs->trans('DoliCalBookingTypeNoVisio'); ?></p>
                        <?php endif; ?>
                        <button type="button" class="dolical-btn dolical-btn--small dolical-booking-types__add"><i class="fas fa-plus"></i><?php echo $langs->trans('DoliCalBookingTypeAdd'); ?></button>
                    </div>
                </div>
                <?php echo $setting('DoliCalBookingDuration', $langs->trans('DoliCalBookingDurationHelp'), $number('DOLICAL_BOOKING_DURATION', 'DoliCalBookingMinutes')); ?>
                <?php echo $setting('DoliCalBookingBuffers', $langs->trans('DoliCalBookingBuffersHelp'), '<span class="dolical-setting__pair"><span>' . $langs->trans('DoliCalBookingBufferBefore') . '</span>' . $number('DOLICAL_BOOKING_BUFFER_BEFORE', 'DoliCalBookingMinutes') . '<span>' . $langs->trans('DoliCalBookingBufferAfter') . '</span>' . $number('DOLICAL_BOOKING_BUFFER_AFTER', 'DoliCalBookingMinutes') . '</span>'); ?>
                <?php echo $setting('DoliCalBookingNotice', $langs->trans('DoliCalBookingNoticeHelp'), $number('DOLICAL_BOOKING_NOTICE_HOURS', 'DoliCalBookingNoticeUnit')); ?>
                <?php echo $setting('DoliCalBookingHorizon', dol_escape_htmltag($langs->transnoentities('DoliCalBookingHorizonHelp', dolical_booking_day(dolical_booking_window($personId)[1] - 1))), $number('DOLICAL_BOOKING_HORIZON_WEEKS', 'DoliCalBookingHorizonUnit')); ?>
                <?php echo $setting('DoliCalBookingPersonConflicts', $langs->trans('DoliCalBookingPersonConflictsHelp'), $form->multiselectarray('DOLICAL_BOOKING_AGENDAS', $agendas, dolical_booking_conflict_user_ids($personId), 0, 0, 'centpercent', 0, 0, '', '', $langs->trans('DoliCalBookingConflictsPlaceholder')), 'stacked'); ?>
            </section>

            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-contact">
                <?php echo $head('contact'); ?>
                <div class="dolical-setup__grid">
                    <?php echo $setting('DoliCalBookingPageTitle', $langs->trans('DoliCalBookingPageTitleHelp'), $text('DOLICAL_BOOKING_TITLE', 'DoliCalBookingPageTitleExample'), 'stacked'); ?>
                    <?php echo $setting('DoliCalBookingEmail', $langs->trans('DoliCalBookingEmailHelp'), $text('DOLICAL_BOOKING_EMAIL', 'DoliCalBookingEmailExample'), 'stacked'); ?>
                    <?php echo $setting('DoliCalBookingLocation', $langs->trans('DoliCalBookingLocationHelp'), $text('DOLICAL_BOOKING_LOCATION'), 'stacked'); ?>
                    <?php echo $setting('DoliCalBookingPhone', $langs->trans('DoliCalBookingPhoneHelp'), $text('DOLICAL_BOOKING_PHONE'), 'stacked'); ?>
                </div>
                <?php echo $setting('DoliCalBookingPhoto', $langs->trans('DoliCalBookingPhotoHelp'), $switch('DOLICAL_BOOKING_PHOTO')); ?>
                <?php // Not a label : a click in the toolbar of the editor would go to its hidden field ?>
                <?php echo $setting('DoliCalBookingIntro', $langs->trans('DoliCalBookingIntroHelp'), dolical_editor('DOLICAL_BOOKING_INTRO', dolical_booking_text('DOLICAL_BOOKING_INTRO', $personId)), 'stacked'); ?>
            </section>

            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-mails">
                <?php echo $head('mails'); ?>
                <?php echo $setting('DoliCalBookingCustomerMails', $langs->trans('DoliCalBookingCustomerMailsHelp'), '<span class="dolical-setting__pair">' . $switch('DOLICAL_BOOKING_MAIL_CONFIRM', 'DoliCalBookingMailConfirmed') . $switch('DOLICAL_BOOKING_MAIL_CANCEL', 'DoliCalBookingMailCancelled') . '</span>'); ?>
                <?php echo $setting('DoliCalBookingNotifyMe', $langs->trans('DoliCalBookingNotifyMeHelp'), '<span class="dolical-setting__pair">' . $switch('DOLICAL_BOOKING_NOTIFY_NEW', 'DoliCalBookingNotifyNew') . $switch('DOLICAL_BOOKING_NOTIFY_CANCEL', 'DoliCalBookingNotifyCancel') . '</span>'); ?>
                <div class="dolical-setup__grid">
                    <?php echo $setting('DoliCalBookingConfirmText', $langs->trans('DoliCalBookingConfirmTextHelp'), $textarea('DOLICAL_BOOKING_CONFIRM_TEXT'), 'stacked'); ?>
                    <?php echo $setting('DoliCalBookingIcsText', $langs->trans('DoliCalBookingIcsTextHelp'), $textarea('DOLICAL_BOOKING_ICS_TEXT'), 'stacked'); ?>
                </div>
                <?php // Without entities : trans() would write the <code> of the tokens as text ?>
                <p class="dolical-setup__note"><i class="fas fa-info-circle pictofixedwidth"></i><?php echo $langs->transnoentities('DoliCalBookingTextTokens', dolical_booking_tokens_html(DOLICAL_BOOKING_TEXT_TOKENS)); ?></p>
            </section>

            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-form">
                <?php echo $head('form'); ?>
                <?php echo $setting('DoliCalBookingFormTitle', $langs->trans('DoliCalBookingFormTitleHelp'), $text('DOLICAL_BOOKING_FORM_TITLE', 'DoliCalBookingFormTitleExample'), 'stacked'); ?>
                <?php
                $phoneSelect = '<select name="DOLICAL_BOOKING_PHONE_FIELD" class="dolical-select">';
                foreach (DOLICAL_BOOKING_PHONE_MODES as $mode => $labelKey) {
                    $phoneSelect .= '<option value="' . $mode . '"' . (dolical_booking_phone_field($personId) === $mode ? ' selected' : '') . '>' . $langs->trans($labelKey) . '</option>';
                }
                $phoneSelect .= '</select>';
                echo $setting('DoliCalBookingPhoneField', $langs->trans('DoliCalBookingPhoneFieldHelp'), $phoneSelect);
                ?>
                <?php echo $setting('DoliCalBookingConsent', $langs->trans('DoliCalBookingConsentHelp'), $textarea('DOLICAL_BOOKING_CONSENT', 'DoliCalBookingConsentExample'), 'stacked'); ?>
            </section>

            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-reminders">
                <?php echo $head('reminders'); ?>
                <?php
                $reminderHelp = $langs->trans('DoliCalBookingRemindersHelp');
                if (!isModEnabled('cron')) {
                    $reminderHelp .= '<br><span class="dolical-setting__warning"><i class="fas fa-exclamation-triangle pictofixedwidth"></i>' . $langs->trans('DoliCalBookingRemindersNoCron') . '</span>';
                }
                $reminderChips = '<span class="dolical-setup__chips">';
                foreach (DOLICAL_BOOKING_REMINDER_DELAYS as $delay => $labelKey) {
                    $reminderChips .= '<label class="dolical-setup__chip"><input type="checkbox" name="DOLICAL_BOOKING_REMINDERS[]" value="' . $delay . '"' . (in_array($delay, dolical_booking_reminder_delays($personId), true) ? ' checked' : '') . '><span>' . $langs->trans($labelKey) . '</span></label>';
                }
                $reminderChips .= '</span>';
                echo $setting('DoliCalBookingReminders', $reminderHelp, $reminderChips, 'stacked');
                ?>
                <?php echo $setting('DoliCalBookingReminderText', $langs->trans('DoliCalBookingReminderTextHelp'), $textarea('DOLICAL_BOOKING_REMINDER_TEXT'), 'stacked'); ?>
            </section>

            <?php if (isset($sections['visio'])) : ?>
                <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-visio">
                    <?php echo $head('visio'); ?>
                    <?php echo $setting('DoliCalBookingVisioRooms', $langs->trans('DoliCalBookingVisioRoomsHelp'), $switch('DOLICAL_BOOKING_VISIO_ROOMS')); ?>
                    <?php echo $setting('DoliCalBookingVisioServer', $langs->trans('DoliCalBookingVisioServerHelp'), $text('DOLICAL_BOOKING_VISIO_SERVER', 'DoliCalBookingVisioServerExample'), 'stacked', 'DOLICAL_BOOKING_VISIO_ROOMS'); ?>
                    <?php echo $setting('DoliCalVisio', $langs->trans('DoliCalBookingVisioHelp'), $text('DOLICAL_BOOKING_VISIO', 'DoliCalVisioPlaceholder'), 'stacked', '!DOLICAL_BOOKING_VISIO_ROOMS'); ?>
                </section>
            <?php endif; ?>
        </div>

        <div class="dolical-setup__savebar">
            <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-save"></i><?php echo $langs->trans('Save'); ?></button>
        </div>
    </form>
</div>
<div class="dolical-toast"></div>
