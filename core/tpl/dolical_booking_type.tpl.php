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
 * \file    core/tpl/dolical_booking_type.tpl.php
 * \ingroup dolical
 * \brief   Page of a person for the online booking, line of a type of appointment : its name, how long it lasts, whether
 *          its appointments have the video call link, the button to remove it, its detail under them.
 *
 * Rendered by dolical_booking.tpl.php (inherits its scope). Expects: $line (['key', 'label', 'html', 'detail', 'length',
 * 'visio'], without key for the model of a new line), $personId, $langs.
 */

// Its line in the names of its editors, that are their ids too : __LINE__ is replaced when a line is added (booking.js)
$lineKey = $line['key'] !== '' ? $line['key'] : '__LINE__';
?>
<div class="dolical-booking-types__line">
    <input type="hidden" name="DOLICAL_BOOKING_TYPE_KEY[]" value="<?php echo dol_escape_htmltag($line['key']); ?>">
    <?php if (dolical_booking_name_editor()) : ?>
        <div class="dolical-booking-types__name" data-placeholder="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalBookingTypeExample')); ?>" data-title="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalBookingTypeLabel')); ?>">
            <?php echo dolical_editor('DOLICAL_BOOKING_TYPE_LABEL[' . $lineKey . ']', $line['html'] !== '' ? $line['html'] : dol_escape_htmltag($line['label']), 'dolibarr_details', 38); ?>
        </div>
    <?php else : ?>
        <input type="text" class="noborderfocus" name="DOLICAL_BOOKING_TYPE_LABEL[]" maxlength="<?php echo DOLICAL_BOOKING_TYPE_LABEL_MAX; ?>" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingTypeExample')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingTypeLabel')); ?>" value="<?php echo dol_escape_htmltag($line['label']); ?>">
    <?php endif; ?>
    <span class="dolical-booking-types__length">
        <label><input type="number" class="noborderfocus" name="DOLICAL_BOOKING_TYPE_HOURS[]" min="0" max="8" value="<?php echo intdiv($line['length'], 60); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Hours')); ?>">h</label>
        <label><input type="number" class="noborderfocus" name="DOLICAL_BOOKING_TYPE_MINUTES[]" min="0" max="55" step="5" value="<?php echo $line['length'] % 60; ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Minutes')); ?>">min</label>
    </span>
    <?php // The box not ticked posts nothing : the hidden field goes with its line ?>
    <input type="hidden" name="DOLICAL_BOOKING_TYPE_VISIO[]" value="<?php echo $line['visio'] ? 1 : 0; ?>">
    <?php if (dolical_visio_available()) : ?>
        <label class="dolical-switch dolical-booking-types__visio" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingTypeVisioHelp')); ?>">
            <input type="checkbox"<?php echo $line['visio'] ? ' checked' : ''; ?>>
            <span class="dolical-switch__track"></span>
            <span><i class="fas fa-video pictofixedwidth"></i><?php echo $langs->trans('DoliCalVisioShort'); ?></span>
        </label>
    <?php endif; ?>
    <button type="button" class="dolical-icon-btn dolical-booking-types__remove" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalBookingTypeRemove')); ?>"><i class="fas fa-trash"></i></button>
    <div class="dolical-booking-types__detail">
        <span class="dolical-setting__help"><?php echo $langs->trans('DoliCalBookingTypeDetail'); ?></span>
        <?php echo dolical_editor('DOLICAL_BOOKING_TYPE_DETAIL[' . $lineKey . ']', $line['detail'], 'dolibarr_details', 90); ?>
    </div>
    <?php if ($line['key'] !== '' && empty(dolical_booking_days($personId, $line['length']))) : ?>
        <p class="dolical-setting__warning"><i class="fas fa-exclamation-triangle pictofixedwidth"></i><?php echo $langs->trans('DoliCalBookingTypeTooLong'); ?></p>
    <?php endif; ?>
</div>
