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
 * \file    core/tpl/dolical_time_form.tpl.php
 * \ingroup dolical
 * \brief   Time of a meeting, in the window of its report : how long, on what, for whom.
 *
 * Rendered by core/tpl/dolical_event_report.tpl.php (inherits its scope). Expects: $time from dolical_time_form(), $langs.
 */
?>
<div class="dolical-time<?php echo empty($time['places']) ? ' is-without-place' : ''; ?><?php echo $time['checked'] ? '' : ' is-off'; ?>">
    <?php if ($time['billed']) : ?>
        <span class="dolical-card__muted"><i class="fas fa-lock pictofixedwidth"></i><?php echo $langs->trans('DoliCalTimeBilledLocked'); ?></span>
    <?php else : ?>
        <label class="dolical-check dolical-time__switch">
            <input type="checkbox" name="time" value="1"<?php echo $time['checked'] ? ' checked' : ''; ?>>
            <strong><?php echo $langs->trans('DoliCalTimeLog'); ?></strong>
        </label>
        <div class="dolical-time__body">
            <div class="dolical-time__line">
                <label class="dolical-time__label" for="dolical-time-hours"><?php echo $langs->trans('Duration'); ?></label>
                <div class="dolical-time__duration">
                    <input type="number" id="dolical-time-hours" name="time_hours" min="0" max="99" value="<?php echo (int) $time['hours']; ?>"> h
                    <input type="number" name="time_minutes" min="0" max="59" step="5" value="<?php echo (int) $time['minutes']; ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Minutes')); ?>"> min
                    <span class="dolical-card__muted dolical-time__total" data-each="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalTimeTotal', '%COUNT%', '%TOTAL%')); ?>"></span>
                </div>
            </div>
            <div class="dolical-time__line dolical-time__line--company">
                <span class="dolical-time__label"><?php echo $langs->trans('DoliCalTimeClient'); ?></span>
                <select name="time_socid" class="dolical-time__company" data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalTimeChooseClient')); ?>"><option value=""></option></select>
            </div>
            <div class="dolical-time__line dolical-time__line--place">
                <label class="dolical-time__label" for="dolical-time-place"><?php echo $langs->trans('DoliCalTimeOn'); ?></label>
                <select id="dolical-time-place" name="time_place" class="dolical-select">
                    <?php foreach ($time['places'] as $group) : ?>
                        <optgroup label="<?php echo dol_escape_htmltag($group['label']); ?>">
                            <?php foreach ($group['options'] as $option) : ?>
                                <option value="<?php echo dol_escape_htmltag($option['value']); ?>"<?php echo $option['selected'] ? ' selected' : ''; ?>><?php echo dol_escape_htmltag($option['label']); ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (count($time['people']) > 1) : ?>
                <div class="dolical-time__line">
                    <span class="dolical-time__label"><?php echo $langs->trans('DoliCalTimeFor'); ?></span>
                    <div class="dolical-time__people">
                        <?php foreach ($time['people'] as $person) : ?>
                            <label class="dolical-time__person"<?php echo $person['billed'] ? ' title="' . dol_escape_htmltag($langs->trans('DoliCalTimeBilledLocked')) . '"' : ($person['locked'] ? ' title="' . dol_escape_htmltag($langs->trans('DoliCalTimeNotYours')) . '"' : ''); ?>>
                                <input type="checkbox" name="time_users[]" value="<?php echo (int) $person['id']; ?>"<?php echo $person['checked'] ? ' checked' : ''; ?><?php echo $person['billed'] || $person['locked'] ? ' disabled' : ''; ?>>
                                <span class="dolical-avatar dolical-avatar--small" data-color="<?php echo dol_escape_htmltag($person['color']); ?>"><?php echo dol_escape_htmltag($person['initials']); ?></span>
                                <?php echo dol_escape_htmltag($person['name']); ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php else : ?>
                <?php foreach ($time['people'] as $person) : ?>
                    <input type="checkbox" name="time_users[]" value="<?php echo (int) $person['id']; ?>" checked hidden>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
