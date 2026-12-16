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
 * \file    core/tpl/dolical_public_booking_head.tpl.php
 * \ingroup dolical
 * \brief   Public booking page, head of its card : the title and the presentation of the page, the person to meet.
 *          Once one of several types of appointment is chosen, its name instead, with the way back to the others. The
 *          detail of the type under them.
 *
 * Rendered by the templates of the slots and of the types (inherits their scope). Expects: $person, $people, $userId,
 * $types, $type, $langs.
 */

$pageTitle = dolical_booking_text('DOLICAL_BOOKING_TITLE', $userId);
$intro     = dolical_booking_text('DOLICAL_BOOKING_INTRO', $userId);
$location  = dolical_booking_text('DOLICAL_BOOKING_LOCATION', $userId);
$phone     = dolical_booking_text('DOLICAL_BOOKING_PHONE', $userId);
$zoneLabel = $langs->transnoentities('DoliCalBookingTimezone', dolical_timezone_label(dolical_booking_timezone(), isset($weekStart) ? $weekStart->getTimestamp() : 0));

// How long it lasts : the type, else the slots of the template when they all have the same length
$lengthHtml = '';
if ($type !== null) {
    $lengthHtml = (count($types) === 1 ? dolical_booking_type_name($type) . ' · ' : '') . dol_escape_htmltag(dolical_format_duration($type['length'] * 60));
} elseif (empty($types)) {
    $lengths    = dolical_booking_template_lengths($userId);
    $lengthHtml = count($lengths) === 1 ? dol_escape_htmltag(dolical_format_duration($lengths[0] * 60)) : '';
}
?>
<?php if ($type !== null && count($types) > 1) : ?>
        <a class="dolical-booking-back" href="<?php echo dol_escape_htmltag(dolical_booking_public_url($userId, 1)); ?>"><i class="fas fa-chevron-left pictofixedwidth"></i><?php echo $langs->trans('DoliCalBookingOtherType'); ?></a>
        <div class="dolical-booking-who">
            <div>
                <div class="dolical-public-card__kicker"><?php echo dol_escape_htmltag($langs->transnoentities('DoliCalBookingWithName', $person['name'])); ?></div>
                <h1><?php echo dolical_booking_type_name($type); ?></h1>
                <div class="dolical-booking-who__meta">
                    <?php if ($lengthHtml !== '') : ?>
                        <span><i class="far fa-clock pictofixedwidth"></i><?php echo $lengthHtml; ?></span>
                    <?php endif; ?>
                    <?php if ($location !== '') : ?>
                        <span><i class="fas fa-map-marker-alt pictofixedwidth"></i><?php echo dol_escape_htmltag($location); ?></span>
                    <?php endif; ?>
                    <?php if ($phone !== '') : ?>
                        <span><i class="fas fa-phone-alt pictofixedwidth"></i><?php echo dol_escape_htmltag($phone); ?></span>
                    <?php endif; ?>
                    <span><i class="fas fa-globe-europe pictofixedwidth"></i><?php echo dol_escape_htmltag($zoneLabel); ?></span>
                </div>
            </div>
        </div>
<?php else : ?>
        <?php if (count($people) > 1 && dolical_booking_hub_enabled()) : ?>
            <a class="dolical-booking-back" href="<?php echo dol_escape_htmltag(dolical_booking_public_url(0, 1)); ?>"><i class="fas fa-chevron-left pictofixedwidth"></i><?php echo $langs->trans('DoliCalBookingOtherPerson'); ?></a>
        <?php endif; ?>

        <?php if ($pageTitle !== '') : ?>
            <h1 class="dolical-booking-title"><?php echo dol_escape_htmltag($pageTitle); ?></h1>
            <?php if ($intro !== '') : ?>
                <div class="dolical-booking-intro"><?php echo dolPrintHTML($intro); ?></div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="dolical-booking-who<?php echo $pageTitle !== '' ? ' dolical-booking-who--compact' : ''; ?>">
            <?php echo dolical_booking_avatar($person, $pageTitle === ''); ?>
            <div>
                <?php if ($pageTitle !== '') : ?>
                    <div class="dolical-booking-who__name"><?php echo str_replace('%NAME%', '<strong>' . dol_escape_htmltag($person['name']) . '</strong>', dol_escape_htmltag($langs->transnoentities('DoliCalBookingWithName', '%NAME%'))) . ($person['job'] !== '' ? ' <span class="dolical-booking-who__job">· ' . dol_escape_htmltag($person['job']) . '</span>' : ''); ?></div>
                <?php else : ?>
                    <div class="dolical-public-card__kicker"><?php echo $langs->trans('DoliCalBookingWithPerson'); ?></div>
                    <h1><?php echo dol_escape_htmltag($person['name']); ?></h1>
                <?php endif; ?>
                <div class="dolical-booking-who__meta">
                    <?php if ($lengthHtml !== '') : ?>
                        <span><i class="far fa-clock pictofixedwidth"></i><?php echo $lengthHtml; ?></span>
                    <?php endif; ?>
                    <?php if ($location !== '') : ?>
                        <span><i class="fas fa-map-marker-alt pictofixedwidth"></i><?php echo dol_escape_htmltag($location); ?></span>
                    <?php endif; ?>
                    <?php if ($phone !== '') : ?>
                        <span><i class="fas fa-phone-alt pictofixedwidth"></i><?php echo dol_escape_htmltag($phone); ?></span>
                    <?php endif; ?>
                    <span><i class="fas fa-globe-europe pictofixedwidth"></i><?php echo dol_escape_htmltag($zoneLabel); ?></span>
                </div>
            </div>
        </div>

        <?php if ($pageTitle === '' && $intro !== '') : ?>
            <div class="dolical-booking-intro"><?php echo dolPrintHTML($intro); ?></div>
        <?php endif; ?>
<?php endif; ?>
<?php if ($type !== null && $type['detail'] !== '') : ?>
        <div class="dolical-booking-intro"><?php echo dolPrintHTML($type['detail']); ?></div>
<?php endif; ?>
