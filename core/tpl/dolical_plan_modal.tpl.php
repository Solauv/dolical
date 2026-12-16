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
 * \file    core/tpl/dolical_plan_modal.tpl.php
 * \ingroup dolical
 * \brief   Window that plans the interventions : the blocks to place on the side, the week beside them. Opened from a
 *          service line of a proposal, or from the calendar. Filled by js/modules/plan.js.
 *
 * Rendered by ajax/interventions.php (inherits its scope). Expects: $calendarConfig, $langs.
 */
?>
<div class="dolical-modal dolical-plan" data-config="<?php echo dol_escape_htmltag(json_encode($calendarConfig)); ?>">
    <div class="modal-container" role="dialog" aria-modal="true" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanIntervention')); ?>">
        <aside class="dolical-plan__side">
            <div class="dolical-plan__title">
                <strong><?php echo $langs->trans('DoliCalPlanIntervention'); ?></strong>
                <span class="dolical-plan__customer"></span>
                <span class="dolical-plan__ref"></span>
            </div>
            <?php // Who carries out the blocks comes first : one person or several at once, they go in their agendas ?>
            <?php if ($calendarConfig['planForOthers'] && count($calendarConfig['users']) > 1) : ?>
                <div class="dolical-plan__who">
                    <label for="dolical-plan-person"><i class="dolical-plan__swatch"></i><span><?php echo $langs->trans('DoliCalPlanFor'); ?></span></label>
                    <select class="dolical-select dolical-plan__person" id="dolical-plan-person" multiple data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanAddPerson')); ?>">
                        <?php foreach ($calendarConfig['users'] as $person) : ?>
                            <option value="<?php echo (int) $person['id']; ?>"><?php echo dol_escape_htmltag($person['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <input type="search" class="dolical-plan__search" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanSearch')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanSearch')); ?>">
            <div class="dolical-plan__content"></div>
            <?php // Nothing to save : told, with a way out that people look for ?>
            <div class="dolical-plan__end">
                <span><i class="fas fa-check"></i><?php echo $langs->trans('DoliCalPlanSaved'); ?></span>
                <button type="button" class="dolical-btn dolical-btn--primary dolical-plan__close"><?php echo $langs->trans('DoliCalPlanFinish'); ?></button>
            </div>
        </aside>
        <section class="dolical-plan__main">
            <header class="dolical-plan__bar">
                <button type="button" class="dolical-btn dolical-plan__today" data-plan-nav="today"><?php echo $langs->trans('Today'); ?></button>
                <div class="dolical-btn-group">
                    <button type="button" class="dolical-btn dolical-btn--icon" data-plan-nav="prev" title="<?php echo dol_escape_htmltag($langs->trans('Previous')); ?>"><i class="fas fa-chevron-left"></i></button>
                    <button type="button" class="dolical-btn dolical-btn--icon" data-plan-nav="next" title="<?php echo dol_escape_htmltag($langs->trans('Next')); ?>"><i class="fas fa-chevron-right"></i></button>
                </div>
                <div class="dolical-plan__goto">
                    <button type="button" class="dolical-plan__pick" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanGoDate')); ?>"><span class="dolical-plan__period"></span><i class="fas fa-chevron-down"></i></button>
                    <input type="date" class="dolical-plan__pickdate" tabindex="-1" aria-hidden="true">
                </div>
            </header>
            <div class="dolical-plan__week"></div>
            <div class="dolical-plan__notice" role="status"><span></span><button type="button" class="dolical-plan__undo"><?php echo $langs->trans('Cancel'); ?></button></div>
        </section>
        <?php // A block placed, once clicked : when, who, cut or taken back ?>
        <div class="dolical-plan__card" role="dialog" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanCard')); ?>">
            <div class="dolical-plan__cardhead">
                <div>
                    <strong class="dolical-plan__cardtitle"></strong>
                    <span class="dolical-plan__cardinfo"></span>
                </div>
                <button type="button" class="dolical-icon-btn" data-card="close" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>"><i class="fas fa-times"></i></button>
            </div>
            <div class="dolical-plan__cardfields">
                <label><span><?php echo $langs->trans('Date'); ?></span><input type="date" data-card-field="day"></label>
                <label class="dolical-plan__cardtime"><span><?php echo $langs->trans('Hour'); ?></span><input type="time" step="900" data-card-field="time"></label>
                <?php if ($calendarConfig['planForOthers'] && count($calendarConfig['users']) > 1) : ?>
                    <label class="dolical-plan__cardwho"><span><?php echo $langs->trans('DoliCalPlanFor'); ?></span>
                        <select data-card-field="person" multiple data-placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanAddPerson')); ?>">
                            <?php foreach ($calendarConfig['users'] as $person) : ?>
                                <option value="<?php echo (int) $person['id']; ?>"><?php echo dol_escape_htmltag($person['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <button type="button" class="dolical-btn dolical-btn--primary" data-card="save"><?php echo $langs->trans('Save'); ?></button>
            </div>
            <div class="dolical-plan__cardactions">
                <button type="button" data-card="cut"><i class="fas fa-cut"></i><?php echo $langs->trans('DoliCalPlanCutTwo'); ?></button>
                <button type="button" data-card="remove"><i class="fas fa-calendar-times"></i><span><?php echo $langs->trans('DoliCalPlanRemove'); ?></span></button>
                <a data-card="open" target="_blank" rel="noopener"><i class="far fa-calendar-alt"></i><?php echo $langs->trans('DoliCalPlanOpenEvent'); ?></a>
            </div>
        </div>
        <?php // An event already in the calendar, once the block chosen is put on it : the block takes its date ?>
        <div class="dolical-plan__fit" role="dialog" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalPlanFitTitle')); ?>">
            <div class="dolical-plan__cardhead">
                <div>
                    <strong class="dolical-plan__cardtitle"></strong>
                    <span class="dolical-plan__cardinfo"></span>
                </div>
                <button type="button" class="dolical-icon-btn" data-fit="close" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>"><i class="fas fa-times"></i></button>
            </div>
            <div class="dolical-plan__fitbody">
                <p class="dolical-plan__fittext"></p>
                <p class="dolical-plan__fitwarn"><i class="fas fa-exclamation-triangle"></i><span></span></p>
                <button type="button" class="dolical-btn dolical-btn--primary" data-fit="keep"><strong></strong><span></span></button>
                <button type="button" class="dolical-btn" data-fit="stretch"><strong></strong><span></span></button>
            </div>
            <div class="dolical-plan__cardactions">
                <button type="button" data-fit="apart"><i class="fas fa-calendar-plus"></i><?php echo $langs->trans('DoliCalPlanFitApart'); ?></button>
                <a data-fit="open" target="_blank" rel="noopener"><i class="far fa-calendar-alt"></i><?php echo $langs->trans('DoliCalPlanOpenEvent'); ?></a>
            </div>
        </div>
        <button type="button" class="dolical-icon-btn dolical-plan__close dolical-plan__cross" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalClose')); ?>"><i class="fas fa-times"></i></button>
    </div>
</div>
<div class="dolical-toast"></div>
<?php require __DIR__ . '/dolical_ask_modal.tpl.php'; ?>
