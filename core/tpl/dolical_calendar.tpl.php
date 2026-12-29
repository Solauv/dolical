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
 * \file    core/tpl/dolical_calendar.tpl.php
 * \ingroup dolical
 * \brief   Frame of the calendar : people and filters on the side, toolbar and grid, card and form shells.
 *
 * Rendered by dolical_print_calendar() (inherits its scope). Expects: $calendarConfig, $calendarUsers,
 * $calendarGroups, $teamAgendas, $eventTypes, $views, $langs, $user.
 * The grid itself is drawn by js/modules/calendar.js from the events of ajax/events.php.
 */
?>
<?php // Inside the page of another module : the height it chose, instead of the height of the screen ?>
<div class="dolical-app<?php echo $calendarConfig['embedded'] ? ' is-embedded' : ''; ?>"<?php echo $calendarConfig['embedded'] ? ' style="--dolical-height: ' . dol_escape_htmltag($calendarConfig['embed']['height']) . '"' : ''; ?> data-config="<?php echo dol_escape_htmltag(json_encode($calendarConfig)); ?>">
    <aside class="dolical-sidebar">
        <?php if ($calendarConfig['canCreate']) : ?>
            <button type="button" class="dolical-btn dolical-btn--primary dolical-btn--create" data-action="create" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalNewEvent') . ' (N)'); ?>"><i class="fas fa-plus"></i><?php echo $langs->trans('DoliCalNewEvent'); ?></button>
        <?php endif; ?>

        <?php // Everything under the new event button scrolls on its own : the page keeps the height of the screen ?>
        <div class="dolical-sidebar__scroll">
            <div class="dolical-minical"></div>

            <div class="dolical-sidebar__block dolical-picker">
                <div class="dolical-sidebar__title">
                    <span><i class="fas fa-users pictofixedwidth"></i><?php echo $langs->trans('DoliCalCalendars'); ?></span>
                    <span class="dolical-badge dolical-picker__count">0</span>
                </div>
                <?php if (count($calendarUsers) > 1) : ?>
                    <input type="search" class="dolical-picker__search" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchPerson')); ?>">
                    <div class="dolical-picker__shortcuts">
                        <button type="button" class="dolical-link" data-pick="me"><?php echo $langs->trans('DoliCalOnlyMe'); ?></button>
                        <button type="button" class="dolical-link" data-pick="none"><?php echo $langs->trans('DoliCalNobody'); ?></button>
                        <?php if (!empty($calendarGroups)) : ?>
                            <select class="dolical-picker__group">
                                <option value=""><?php echo $langs->trans('DoliCalAddGroup'); ?></option>
                                <?php foreach ($calendarGroups as $group) : ?>
                                    <option value="<?php echo $group['id']; ?>"><?php echo dol_escape_htmltag($group['name'] . ' (' . count($group['members']) . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php // The team agendas first, few and above a list of people that may be long : checked, colored and searched the same way ?>
                <?php $showTeams = !empty($teamAgendas) || dolical_can_manage_team_agendas($user); ?>
                <?php if ($showTeams) : ?>
                    <div class="dolical-picker__subtitle">
                        <span><?php echo $langs->trans('DoliCalTeamAgendas'); ?></span>
                        <?php if (dolical_can_manage_team_agendas($user)) : ?>
                            <a class="dolical-picker__manage" href="<?php echo dol_buildpath('/dolical/view/dolical_agendas.php', 1); ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalTeamAgendasManage')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalTeamAgendasManage')); ?>"><i class="fas fa-cog"></i></a>
                        <?php endif; ?>
                    </div>
                    <ul class="dolical-picker__list dolical-picker__list--teams">
                        <?php foreach ($teamAgendas as $teamAgenda) : ?>
                            <li class="dolical-picker__item" data-name="<?php echo dol_escape_htmltag(dol_strtolower($teamAgenda['name'])); ?>">
                                <label>
                                    <input type="checkbox" class="dolical-picker__check" value="<?php echo $teamAgenda['id']; ?>">
                                    <span class="dolical-picker__swatch" data-color="<?php echo dol_escape_htmltag($teamAgenda['color']); ?>"></span>
                                    <span class="dolical-picker__name"><?php echo dol_escape_htmltag($teamAgenda['name']); ?></span>
                                </label>
                                <button type="button" class="dolical-picker__paint" data-person="<?php echo $teamAgenda['id']; ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalColorChange')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalColorChange') . ' : ' . $teamAgenda['name']); ?>"><i class="fas fa-palette"></i></button>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (empty($teamAgendas)) : ?>
                        <a class="dolical-link dolical-picker__new-team" href="<?php echo dol_buildpath('/dolical/view/dolical_agendas.php', 1); ?>"><i class="fas fa-plus pictofixedwidth"></i><?php echo $langs->trans('DoliCalTeamAgendaNew'); ?></a>
                    <?php endif; ?>
                    <div class="dolical-picker__subtitle"><span><?php echo $langs->trans('DoliCalPeople'); ?></span></div>
                <?php endif; ?>
                <ul class="dolical-picker__list">
                    <?php foreach ($calendarUsers as $calendarUser) : ?>
                        <li class="dolical-picker__item" data-name="<?php echo dol_escape_htmltag(dol_strtolower($calendarUser['name'] . ' ' . $calendarUser['login'])); ?>">
                            <label>
                                <input type="checkbox" class="dolical-picker__check" value="<?php echo $calendarUser['id']; ?>">
                                <span class="dolical-picker__swatch" data-color="<?php echo dol_escape_htmltag($calendarUser['color']); ?>"></span>
                                <span class="dolical-picker__name"><?php echo dol_escape_htmltag($calendarUser['name']); ?><?php echo $calendarUser['id'] === (int) $user->id ? ' <span class="dolical-card__muted">(' . $langs->trans('DoliCalMe') . ')</span>' : ''; ?></span>
                            </label>
                            <button type="button" class="dolical-picker__paint" data-person="<?php echo $calendarUser['id']; ?>" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalColorChange')); ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalColorChange') . ' : ' . $calendarUser['name']); ?>"><i class="fas fa-palette"></i></button>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div class="dolical-colorpop" role="dialog" aria-label="<?php echo dol_escape_htmltag($langs->trans('DoliCalColorChange')); ?>">
                    <div class="dolical-colorpop__name"></div>
                    <div class="dolical-colorpop__swatches">
                        <?php foreach (dolical_palette() as $paletteColor) : ?>
                            <button type="button" class="dolical-colorpop__swatch" data-color="<?php echo $paletteColor; ?>" data-pick-color="<?php echo $paletteColor; ?>" aria-label="<?php echo $paletteColor; ?>"></button>
                        <?php endforeach; ?>
                    </div>
                    <label class="dolical-colorpop__other">
                        <input type="color" class="dolical-colorpop__input" value="#63acc9">
                        <span><?php echo $langs->trans('DoliCalColorOther'); ?></span>
                    </label>
                    <button type="button" class="dolical-link dolical-colorpop__reset"><?php echo $langs->trans('DoliCalColorReset'); ?></button>
                    <p class="dolical-colorpop__help"><?php echo $langs->trans('DoliCalColorOnlyYou'); ?></p>
                </div>
            </div>

            <div class="dolical-sidebar__block dolical-filters">
                <div class="dolical-sidebar__title"><span><i class="fas fa-filter pictofixedwidth"></i><?php echo $langs->trans('Filters'); ?></span></div>
                <label class="dolical-check">
                    <input type="checkbox" class="dolical-filter" data-filter="hideauto" value="1"<?php echo $calendarConfig['hideAuto'] ? ' checked' : ''; ?>>
                    <span><?php echo $langs->trans('DoliCalHideAutoEvents'); ?></span>
                </label>
                <?php // Kept by the server, not by the browser : the synchronized phone follows the same choice ?>
                <?php if ($calendarConfig['relaunches']) : ?>
                    <label class="dolical-check" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalHideRelaunchesHelp')); ?>">
                        <input type="checkbox" class="dolical-filter" data-filter="hiderelaunches" value="1"<?php echo $calendarConfig['hideRelaunches'] ? ' checked' : ''; ?>>
                        <span><?php echo $langs->trans('DoliCalHideRelaunches'); ?></span>
                    </label>
                <?php endif; ?>
                <select class="dolical-filter dolical-select" data-filter="status">
                    <option value="all"><?php echo $langs->trans('DoliCalAllStatuses'); ?></option>
                    <option value="todo"><?php echo $langs->trans('DoliCalOnlyTodo'); ?></option>
                    <option value="done"><?php echo $langs->trans('DoliCalOnlyDone'); ?></option>
                </select>
                <?php if (getDolGlobalString('AGENDA_USE_EVENT_TYPE') && !empty($eventTypes)) : ?>
                    <select class="dolical-filter dolical-select" data-filter="types">
                        <option value=""><?php echo $langs->trans('DoliCalAllTypes'); ?></option>
                        <?php foreach ($eventTypes as $type) : ?>
                            <option value="<?php echo dol_escape_htmltag($type['code']); ?>"><?php echo dol_escape_htmltag($type['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <?php
            // The other pages of the module : the left menu that leads to them is hidden on the calendar
            $sidebarLinks = [];
            if (getDolGlobalInt('DOLICAL_CALDAV', 1)) {
                $sidebarLinks[] = ['url' => '/dolical/view/dolical_sync.php', 'icon' => 'fa-mobile-alt', 'label' => 'DoliCalSyncPhone'];
            }
            if (dolical_can_create($user)) {
                $sidebarLinks[] = ['url' => '/dolical/view/dolical_import.php', 'icon' => 'fa-file-upload', 'label' => 'DoliCalImport'];
            }
            if (getDolGlobalInt('DOLICAL_BOOKING') && in_array((int) $user->id, dolical_booking_user_ids(), true)) {
                $sidebarLinks[] = ['url' => '/dolical/view/dolical_booking.php', 'icon' => 'fa-calendar-check', 'label' => 'DoliCalBookingMyPage'];
            }
            if (!$calendarConfig['embedded'] && ($user->admin || $user->hasRight('dolical', 'adminpage', 'read'))) {
                $sidebarLinks[] = ['url' => '/dolical/admin/setup.php', 'icon' => 'fa-cog', 'label' => 'DoliCalSetup'];
            }
            ?>
            <?php if (!empty($sidebarLinks)) : ?>
                <nav class="dolical-sidebar__block dolical-sidebar__links">
                    <?php foreach ($sidebarLinks as $sidebarLink) : ?>
                        <a class="dolical-sidebar__link" href="<?php echo dol_buildpath($sidebarLink['url'], 1); ?>"><i class="fas <?php echo $sidebarLink['icon']; ?>"></i><?php echo $langs->trans($sidebarLink['label']); ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </div>
    </aside>

    <section class="dolical-main">
        <header class="dolical-toolbar">
            <button type="button" class="dolical-btn dolical-btn--icon dolical-sidebar-toggle" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalCalendars')); ?>"><i class="fas fa-bars"></i></button>
            <button type="button" class="dolical-btn" data-nav="today" title="<?php echo dol_escape_htmltag($langs->trans('Today') . ' (T)'); ?>"><?php echo $langs->trans('Today'); ?></button>
            <div class="dolical-btn-group">
                <button type="button" class="dolical-btn dolical-btn--icon" data-nav="prev" title="<?php echo dol_escape_htmltag($langs->trans('Previous') . ' (←)'); ?>"><i class="fas fa-chevron-left"></i></button>
                <button type="button" class="dolical-btn dolical-btn--icon" data-nav="next" title="<?php echo dol_escape_htmltag($langs->trans('Next') . ' (→)'); ?>"><i class="fas fa-chevron-right"></i></button>
            </div>
            <h2 class="dolical-toolbar__period"></h2>
            <div class="dolical-toolbar__spacer"></div>
            <div class="dolical-toolbar__search">
                <i class="fas fa-search"></i>
                <input type="search" class="dolical-filter" data-filter="search" placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalSearchEvents')); ?>"<?php echo !empty($calendarConfig['searchList']) ? ' autocomplete="off" role="combobox" aria-expanded="false" aria-controls="dolical-searchlist"' : ''; ?>>
                <?php if (!empty($calendarConfig['searchList'])) : ?>
                    <?php // The events that match, under the field (js/modules/searchlist.js) ?>
                    <div class="dolical-searchlist" id="dolical-searchlist" role="listbox" hidden></div>
                <?php endif; ?>
            </div>
            <div class="dolical-btn-group dolical-views">
                <?php $viewKey = 0; ?>
                <?php foreach ($views as $view => $labelKey) : ?>
                    <button type="button" class="dolical-btn" data-view="<?php echo $view; ?>" title="<?php echo dol_escape_htmltag($langs->trans($labelKey) . ' (' . (++$viewKey) . ')'); ?>"><?php echo $langs->trans($labelKey); ?></button>
                <?php endforeach; ?>
            </div>
            <button type="button" class="dolical-btn dolical-btn--icon" data-nav="refresh" title="<?php echo dol_escape_htmltag($langs->trans('Refresh') . ' (R)'); ?>"><i class="fas fa-sync-alt"></i></button>
            <button type="button" class="dolical-btn dolical-btn--icon" data-action="shortcuts" title="<?php echo dol_escape_htmltag($langs->trans('DoliCalShortcuts') . ' (?)'); ?>"><i class="far fa-keyboard"></i></button>
            <?php if (getDolGlobalInt('DOLICAL_CALDAV', 1)) : ?>
                <?php // The side bar is folded on a phone, its link with it : the page to set the phone up stays in sight ?>
                <a class="dolical-btn dolical-toolbar__sync" href="<?php echo dol_buildpath('/dolical/view/dolical_sync.php', 1); ?>"><i class="fas fa-mobile-alt"></i><?php echo $langs->trans('DoliCalSyncPhone'); ?></a>
            <?php endif; ?>
        </header>
        <?php if (!empty($calendarConfig['mail'])) : ?>
            <?php // Opened from a mail (dolical_print_calendar()) : its dates, the nearest first ; a click plans the meeting on one ?>
            <div class="dolical-maildates">
                <i class="far fa-envelope-open dolical-maildates__icon"></i>
                <?php if ($calendarConfig['mail']['subject'] !== '') : ?>
                    <span class="dolical-maildates__subject" title="<?php echo dol_escape_htmltag($calendarConfig['mail']['subject']); ?>"><?php echo dol_escape_htmltag($calendarConfig['mail']['subject']); ?></span>
                <?php endif; ?>
                <?php if (!empty($calendarConfig['mail']['dates'])) : ?>
                    <span class="dolical-maildates__label"><?php echo $langs->trans('DoliCalMailDates'); ?></span>
                    <?php $zone = dolical_reference_timezone(); ?>
                    <?php foreach ($calendarConfig['mail']['dates'] as $index => $mailDate) : ?>
                        <?php
                        $dateLabel = dolical_print_date($mailDate['start'], '%a %d %b', $zone);
                        // French writes the day and the month in small letters
                        if (strpos((string) $langs->defaultlang, 'fr') === 0) {
                            $dateLabel = dol_strtolower($dateLabel);
                        }
                        if ($mailDate['hasTime']) {
                            $dateLabel .= ' · ' . dolical_print_date($mailDate['start'], '%H:%M', $zone) . ' – ' . dolical_print_date($mailDate['end'], '%H:%M', $zone);
                        }
                        ?>
                        <button type="button" class="dolical-maildates__date<?php echo $index === $calendarConfig['mail']['asked'] ? ' is-shown' : ''; ?>" data-maildate="<?php echo (int) $index; ?>" title="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalMailDatePlan') . "\n" . $mailDate['excerpt'], 0, 1); ?>">
                            <i class="far fa-calendar-plus"></i><?php echo dol_escape_htmltag($dateLabel); ?>
                        </button>
                    <?php endforeach; ?>
                <?php else : ?>
                    <span class="dolical-maildates__none"><?php echo $langs->trans('DoliCalMailNoDate'); ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php // The calendar went to an event that is not in sight : what hides it (calendar.gotoEvent()) ?>
        <div class="dolical-gotonote" role="status" hidden></div>
        <div class="dolical-calendar"></div>
        <div class="dolical-loader"><i class="fas fa-circle-notch fa-spin"></i></div>
    </section>
</div>

<div class="dolical-popover"></div>
<div class="dolical-toast"></div>

<div class="dolical-nudge" role="status">
    <i class="far fa-comment-dots dolical-nudge__icon"></i>
    <div class="dolical-nudge__body">
        <strong class="dolical-nudge__title"><?php echo $langs->trans('DoliCalReportNudgeTitle'); ?></strong>
        <span class="dolical-nudge__text"></span>
        <div class="dolical-nudge__actions">
            <button type="button" class="dolical-btn dolical-btn--small dolical-btn--primary" data-nudge="write"><i class="fas fa-pen"></i><?php echo $langs->trans('DoliCalReportWrite'); ?></button>
            <button type="button" class="dolical-link" data-nudge="later"><?php echo $langs->trans('DoliCalLater'); ?></button>
        </div>
    </div>
</div>

<div class="dolical-modal" id="dolical-event-modal">
    <div class="modal-container"></div>
</div>

<div class="dolical-modal" id="dolical-report-modal">
    <div class="modal-container"></div>
</div>

<?php require __DIR__ . '/dolical_scope_modal.tpl.php'; ?>
<?php require __DIR__ . '/dolical_ask_modal.tpl.php'; ?>
<?php require __DIR__ . '/dolical_keys_modal.tpl.php'; ?>
