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
 * \file    core/tpl/dolical_public_booking_types.tpl.php
 * \ingroup dolical
 * \brief   Public booking page, choice of the type of appointment, before the slots.
 *
 * Rendered by public/booking.php (inherits its scope). Expects: $person, $people, $userId, $types, $type, $errors,
 * $langs.
 */
?>
<div class="dolical-public-page">
    <?php if (GETPOSTINT('cancelled')) : ?>
        <div class="dolical-public-notice dolical-public-notice--ok"><i class="fas fa-check-circle"></i><?php echo $langs->trans('DoliCalBookingCancelledNotice'); ?></div>
    <?php endif; ?>
    <div class="dolical-public-card">
        <?php require __DIR__ . '/dolical_public_booking_head.tpl.php'; ?>

        <?php foreach ($errors as $error) : ?>
            <div class="dolical-public-notice dolical-public-notice--error"><i class="fas fa-exclamation-circle"></i><?php echo $error; ?></div>
        <?php endforeach; ?>

        <h2 class="dolical-booking-form-title"><?php echo $langs->trans('DoliCalBookingChooseType'); ?></h2>
        <div class="dolical-booking-people">
            <?php foreach ($types as $choice) : ?>
                <a class="dolical-booking-person" href="<?php echo dol_escape_htmltag(dolical_booking_public_url($userId, 1, $choice['key'])); ?>">
                    <div class="dolical-booking-person__text">
                        <strong class="dolical-booking-person__type"><?php echo dolical_booking_type_name($choice); ?></strong>
                        <span><i class="far fa-clock pictofixedwidth"></i><?php echo dol_escape_htmltag(dolical_format_duration($choice['length'] * 60)); ?></span>
                        <?php if ($choice['detail'] !== '') : ?>
                            <?php // The whole button is a link, that cannot hold another : the text of the ones of the detail only ?>
                            <div class="dolical-booking-intro dolical-booking-person__detail"><?php echo dolPrintHTML(preg_replace('#</?a\b[^>]*>#i', '', $choice['detail'])); ?></div>
                        <?php endif; ?>
                    </div>
                    <i class="fas fa-chevron-right dolical-booking-person__arrow"></i>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>
