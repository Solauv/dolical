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
 * \file    core/tpl/dolical_booking_setup.tpl.php
 * \ingroup dolical
 * \brief   Setup of the online booking : a card for each section, the sections listed on the side, the save button
 *          always in sight. The settings of each person are on his page (core/tpl/dolical_booking.tpl.php).
 *
 * Rendered by admin/booking.php (inherits its scope). Expects: $switches, $numbers, $form, $peopleRows,
 * $links, $permissionToWrite, $langs.
 */

// The lines, switches and numbers of the setup pages (lib/dolical.lib.php), from keys of translation and constants
$setting = function (string $labelKey, string $helpHtml, string $field, string $layout = 'inline', string $depends = '') use ($langs): string {
    return dolical_setting($langs->trans($labelKey), $helpHtml, $field, $layout, $depends);
};
$switch = function (string $constName, string $labelKey = '') use ($langs, $switches): string {
    return dolical_setting_switch($constName, (bool) getDolGlobalInt($constName, $switches[$constName] ?? 0), $labelKey !== '' ? $langs->trans($labelKey) : '');
};
$number = function (string $constName, string $unitKey = '') use ($langs, $numbers): string {
    [$default, $min, $max] = $numbers[$constName];
    return dolical_setting_number($constName, getDolGlobalInt($constName, $default), $min, $max, $unitKey !== '' ? $langs->trans($unitKey) : '');
};

/**
 * A text of one line
 *
 * @param  string $constName      Constant
 * @param  string $placeholderKey Key of translation of the example ('' for none)
 * @return string
 */
$text = function (string $constName, string $placeholderKey = '') use ($langs): string {
    return '<input type="text" name="' . $constName . '" maxlength="' . DOLICAL_BOOKING_SETTING_TEXTS[$constName] . '" placeholder="' . dol_escape_htmltag($placeholderKey !== '' ? $langs->trans($placeholderKey) : '') . '" value="' . dol_escape_htmltag(dolical_booking_text($constName)) . '">';
};

/**
 * A text of several lines : its lines kept, without keepn the escape writes them as « \n » and a save would store that
 *
 * @param  string $constName      Constant
 * @param  string $placeholderKey Key of translation of the example ('' for none)
 * @return string
 */
$textarea = function (string $constName, string $placeholderKey = '') use ($langs): string {
    return '<textarea name="' . $constName . '" rows="3" maxlength="' . DOLICAL_BOOKING_SETTING_TEXTS[$constName] . '" placeholder="' . dol_escape_htmltag($placeholderKey !== '' ? $langs->trans($placeholderKey) : '') . '">' . dol_escape_htmltag(dolical_booking_text($constName), 0, 1) . '</textarea>';
};

// The sections : anchor, icon, title
$sections = [
    'people'   => ['fas fa-users', 'DoliCalBookingSectionPeople'],
    'security' => ['fas fa-shield-alt', 'DoliCalBookingSectionSecurity'],
    'advanced' => ['fas fa-sliders-h', 'DoliCalBookingSectionAdvanced'],
];
if (!empty($links)) {
    $sections['links'] = ['fas fa-link', 'DoliCalBookingLinks'];
}

$head = function (string $anchor) use ($sections, $langs): string {
    return dolical_setting_card_title($sections[$anchor][0], $langs->trans($sections[$anchor][1]));
};
?>
<form method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" class="dolical-setup" data-config="<?php echo dol_escape_htmltag(json_encode(['i18n' => ['copied' => $langs->transnoentities('DoliCalCopied')]])); ?>">
    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
    <input type="hidden" name="action" value="update">

    <nav class="dolical-setup__nav">
        <?php foreach ($sections as $anchor => [$icon, $labelKey]) : ?>
            <a href="#dolical-setup-<?php echo $anchor; ?>" data-section="<?php echo $anchor; ?>"><i class="<?php echo $icon; ?> pictofixedwidth"></i><?php echo $langs->trans($labelKey); ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="dolical-setup__cards">
        <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-people">
            <?php echo $head('people'); ?>
            <?php echo $setting('DoliCalBookingEnable', $langs->trans('DoliCalBookingEnableHelp'), $switch('DOLICAL_BOOKING')); ?>
            <?php echo $setting('DoliCalBookingPeople', $langs->trans('DoliCalBookingPeopleHelp'), $form->multiselectarray('DOLICAL_BOOKING_USERS', dolical_booking_candidates(), dolical_booking_user_ids(), 0, 0, 'centpercent', 0, 0, '', '', $langs->trans('DoliCalBookingPeoplePlaceholder')), 'stacked'); ?>
            <?php
            // Each person sets his own page : one line each, the people chosen above
            $personRows = '';
            foreach ($peopleRows as $row) {
                $personRows .= '<div class="dolical-setting__person"><span class="dolical-setting__value">' . dol_escape_htmltag($row['name']) . '</span>';
                $personRows .= $row['summary'] !== '' ? '<span>' . dol_escape_htmltag($row['summary']) . '</span>' : '<span class="dolical-setting__warning">' . $langs->trans('DoliCalBookingTemplateNone') . '</span>';
                $personRows .= $row['edit'] !== '' ? '<a class="dolical-btn dolical-btn--small" href="' . dol_escape_htmltag($row['edit']) . '"><i class="fas fa-pen"></i>' . $langs->trans('DoliCalBookingPersonEdit') . '</a>' : '';
                $personRows .= '</div>';
            }
            if ($personRows === '') {
                $personRows = '<span class="dolical-setting__help">' . $langs->trans('DoliCalBookingTemplateNoPeople') . '</span>';
            }
            echo $setting('DoliCalBookingPersonSettings', $langs->trans('DoliCalBookingPersonSettingsHelp'), '<div class="dolical-setting__people">' . $personRows . '</div>', 'stacked');
            ?>
        </section>

        <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-security">
            <?php echo $head('security'); ?>
            <?php echo $setting('DoliCalBookingCaptcha', $langs->trans('DoliCalBookingCaptchaHelp'), $switch('DOLICAL_BOOKING_CAPTCHA')); ?>
            <?php echo $setting('DoliCalBookingMaxPerEmail', $langs->trans('DoliCalBookingMaxPerEmailHelp'), $number('DOLICAL_BOOKING_MAX_PER_EMAIL')); ?>
            <?php echo $setting('DoliCalBookingMaxPerIp', $langs->trans('DoliCalBookingMaxPerIpHelp'), $number('DOLICAL_BOOKING_MAX_PER_IP')); ?>
            <?php echo $setting('DoliCalBookingBlocked', $langs->trans('DoliCalBookingBlockedHelp'), $textarea('DOLICAL_BOOKING_BLOCKED', 'DoliCalBookingBlockedExample'), 'stacked'); ?>
        </section>

        <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-advanced">
            <?php echo $head('advanced'); ?>
            <div class="dolical-setup__grid">
                <?php echo $setting('DoliCalBookingEventLabelModel', $langs->trans('DoliCalBookingEventLabelModelHelp'), $text('DOLICAL_BOOKING_EVENT_LABEL', 'DoliCalBookingEventLabelModelExample'), 'stacked'); ?>
                <?php echo $setting('DoliCalBookingRedirect', $langs->trans('DoliCalBookingRedirectHelp'), $text('DOLICAL_BOOKING_REDIRECT_URL', 'DoliCalBookingRedirectExample'), 'stacked'); ?>
            </div>
            <?php echo $setting('DoliCalBookingTimezoneLabel', $langs->trans('DoliCalBookingTimezoneHelp'), '<span class="dolical-setting__value">' . dol_escape_htmltag(dolical_timezone_label(dolical_booking_timezone())) . '</span><a class="dolical-btn dolical-btn--small" href="' . dol_buildpath('/dolical/admin/setup.php', 1) . '">' . $langs->trans('DoliCalBookingTimezoneLink') . '</a>'); ?>
            <?php if ($permissionToWrite) : ?>
                <?php
                // The template of each mail, opened in the editor of Dolibarr : made from the mail when there is none. The
                // buttons belong to the form under this one, a form cannot hold another
                $templateButtons = '';
                foreach (['dolical_booking' => 'DoliCalBookingMailConfirmed', 'dolical_booking_reminder' => 'DoliCalBookingMailReminder'] as $templateType => $templateLabel) {
                    $templateButtons .= '<button type="submit" form="dolical-mailtemplate-form" name="type" value="' . $templateType . '" class="dolical-btn"><i class="far fa-edit"></i>' . $langs->trans($templateLabel) . '</button>';
                }
                ?>
                <?php echo $setting('DoliCalBookingMailTemplates', $langs->trans('DoliCalBookingMailTemplatesHelp'), '<span class="dolical-setting__pair">' . $templateButtons . '</span>'); ?>
                <?php // Without entities : trans() would write the <code> of the tokens as text ?>
                <p class="dolical-setup__note"><i class="fas fa-info-circle pictofixedwidth"></i><?php echo $langs->transnoentities('DoliCalBookingMailTemplatesTokens', dolical_booking_tokens_html(DOLICAL_BOOKING_TEXT_TOKENS), dolical_booking_tokens_html(DOLICAL_BOOKING_TEMPLATE_TOKENS)); ?></p>
            <?php endif; ?>
        </section>

        <?php if (!empty($links)) : ?>
            <section class="dolical-sync__card dolical-setup__card" id="dolical-setup-links">
                <?php echo $head('links'); ?>
                <p class="dolical-card__muted"><?php echo $langs->trans('DoliCalBookingLinksHelp'); ?></p>
                <?php foreach ($links as $link) : ?>
                    <div class="dolical-sync__field">
                        <span class="dolical-sync__label"><?php echo dol_escape_htmltag($link['name']); ?></span>
                        <code class="dolical-sync__value"><?php echo dol_escape_htmltag($link['url']); ?></code>
                        <span class="nowraponall">
                            <button type="button" class="dolical-icon-btn dolical-copy" data-copy="<?php echo dol_escape_htmltag($link['url']); ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalCopy')); ?>"><i class="far fa-copy"></i></button>
                            <a class="dolical-icon-btn" href="<?php echo dol_escape_htmltag($link['url']); ?>" target="_blank" rel="noopener" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingMineOpen')); ?>"><i class="fas fa-external-link-alt"></i></a>
                            <?php if ($link['slots'] !== '') : ?>
                                <a class="dolical-icon-btn" href="<?php echo dol_escape_htmltag($link['slots']); ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingEditSlots')); ?>"><i class="far fa-calendar-alt"></i></a>
                            <?php endif; ?>
                            <?php if ($link['edit'] !== '') : ?>
                                <a class="dolical-icon-btn" href="<?php echo dol_escape_htmltag($link['edit']); ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingPersonEdit')); ?>"><i class="fas fa-pen"></i></a>
                            <?php endif; ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>

    <?php if ($permissionToWrite) : ?>
        <div class="dolical-setup__savebar">
            <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-save"></i><?php echo $langs->trans('Save'); ?></button>
        </div>
    <?php endif; ?>
</form>
<?php if ($permissionToWrite) : ?>
    <form method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" id="dolical-mailtemplate-form">
        <input type="hidden" name="token" value="<?php echo newToken(); ?>">
        <input type="hidden" name="action" value="mailtemplate">
    </form>
<?php endif; ?>
<div class="dolical-toast"></div>
