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
 * \file    core/tpl/dolical_booking_template.tpl.php
 * \ingroup dolical
 * \brief   Weekly template of the online booking of a person, in the frame of the calendar : its toolbar (number of
 *          slots, time zone, cancel, save) and the week the script draws the slots in (js/modules/template.js), as the
 *          template of the appointments of Nextcloud.
 *
 * Rendered by view/dolical_booking_template.php (inherits its scope). Expects: $config, $template, $title, $hasOwn,
 * $isSelf, $personId, $fromSetup, $selfUrl, $backUrl, $langs.
 */
?>
<div class="dolical-booking-template">
    <a class="dolical-booking-mine__back" href="<?php echo dol_escape_htmltag($backUrl); ?>"><i class="fas fa-arrow-left pictofixedwidth"></i><?php echo $langs->trans($isSelf ? 'DoliCalBookingBackToMine' : 'DoliCalBookingBackToPageOf'); ?></a>

    <?php if (!$hasOwn) : ?>
        <?php // Nothing saved for this person yet : the template of before, common to everybody, until he saves his own ?>
        <div class="dolical-sync__notice dolical-sync__notice--info">
            <i class="fas fa-info-circle"></i>
            <span><?php echo $langs->trans('DoliCalBookingTemplateInherited'); ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" class="dolical-template-form">
        <input type="hidden" name="token" value="<?php echo newToken(); ?>">
        <input type="hidden" name="action" value="save">
        <?php if (!$isSelf) : ?>
            <input type="hidden" name="id" value="<?php echo (int) $personId; ?>">
        <?php endif; ?>
        <?php if ($fromSetup) : ?>
            <input type="hidden" name="from" value="setup">
        <?php endif; ?>
        <input type="hidden" name="DOLICAL_BOOKING_SLOTS" value="<?php echo dol_escape_htmltag(dolical_booking_store_template($template)); ?>">

        <div class="dolical-main dolical-template-main">
            <header class="dolical-toolbar">
                <h2 class="dolical-toolbar__period"><?php echo dol_escape_htmltag($title); ?></h2>
                <span class="dolical-badge dolical-template__count"></span>
                <div class="dolical-toolbar__spacer"></div>
                <span class="dolical-template__zone" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingTimezoneHelp')); ?>"><i class="fas fa-globe-europe"></i><?php echo dol_escape_htmltag(dolical_timezone_label(dolical_booking_timezone())); ?></span>
                <a class="dolical-btn dolical-template-cancel" href="<?php echo dol_escape_htmltag($selfUrl); ?>"><?php echo $langs->trans('Cancel'); ?></a>
                <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-save"></i><?php echo $langs->trans('Save'); ?></button>
            </header>
            <p class="dolical-template__help"><i class="far fa-lightbulb"></i><span><?php echo $langs->trans('DoliCalTemplateHelp'); ?></span></p>
            <div class="dolical-template" data-config="<?php echo dol_escape_htmltag(json_encode($config)); ?>"></div>
        </div>
    </form>
</div>
<div class="dolical-toast"></div>
