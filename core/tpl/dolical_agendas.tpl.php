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
 * \file    core/tpl/dolical_agendas.tpl.php
 * \ingroup dolical
 * \brief   Page of the team agendas : the new one, then each one with its events, its links and its changes.
 *
 * Rendered by view/dolical_agendas.php (inherits its scope). Expects: $agendas (dolical_team_agendas()), $counts,
 * $palette, $canManage, $canDelete, $langs, $user.
 */

/**
 * The colors of the palette as radio buttons, the one given checked
 *
 * @param  string   $inputId Prefix of the ids of the buttons
 * @param  string[] $palette Colors, #rrggbb
 * @param  string   $current Color checked, #rrggbb ; the first one when none
 * @return string            HTML
 */
$colorChoices = function (string $inputId, array $palette, string $current) use ($langs): string {
    $current = in_array($current, $palette, true) ? $current : '';
    $html    = '<div class="dolical-agendas__colors" role="radiogroup" aria-label="' . dol_escape_htmltag($langs->trans('DoliCalTeamAgendaColor')) . '">';
    foreach ($palette as $index => $color) {
        $checked = $current === $color || ($current === '' && $index === 0);
        $html   .= '<label class="dolical-agendas__color" for="' . $inputId . '-' . $index . '">';
        $html   .= '<input type="radio" id="' . $inputId . '-' . $index . '" name="color" value="' . ltrim($color, '#') . '"' . ($checked ? ' checked' : '') . '>';
        $html   .= '<span class="dolical-agendas__swatch" data-color="' . $color . '" title="' . $color . '"></span></label>';
    }

    return $html . '</div>';
};
?>
<div class="dolical-agendas">
    <div class="dolical-agendas__intro">
        <h1><i class="fas fa-users pictofixedwidth"></i><?php echo $langs->trans('DoliCalTeamAgendas'); ?></h1>
        <p><?php echo $langs->trans('DoliCalTeamAgendasIntro'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalTeamAgendasRights'); ?></p>
    </div>

    <?php if ($canManage) : ?>
        <form class="dolical-agendas__card dolical-agendas__new" method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>">
            <h2><i class="fas fa-plus pictofixedwidth"></i><?php echo $langs->trans('DoliCalTeamAgendaNew'); ?></h2>
            <input type="hidden" name="token" value="<?php echo newToken(); ?>">
            <input type="hidden" name="action" value="create">
            <div class="dolical-field">
                <label for="dolical-agenda-label"><?php echo $langs->trans('DoliCalTeamAgendaName'); ?></label>
                <input type="text" id="dolical-agenda-label" name="label" maxlength="128" required placeholder="<?php echo dol_escape_htmltag($langs->trans('DoliCalTeamAgendaNamePlaceholder')); ?>">
            </div>
            <div class="dolical-field">
                <span class="dolical-agendas__label"><?php echo $langs->trans('DoliCalTeamAgendaColor'); ?></span>
                <?php echo $colorChoices('dolical-agenda-color-new', $palette, $palette[count($agendas) % count($palette)]); ?>
            </div>
            <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('DoliCalTeamAgendaCreate'); ?></button>
        </form>
    <?php endif; ?>

    <div class="dolical-agendas__card dolical-agendas__list">
        <h2><i class="far fa-calendar-alt pictofixedwidth"></i><?php echo $langs->trans('DoliCalTeamAgendasList'); ?></h2>
        <?php if (empty($agendas)) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalTeamAgendasNone'); ?></p>
        <?php else : ?>
            <ul>
                <?php foreach ($agendas as $agenda) : ?>
                    <?php $count = (int) ($counts[$agenda['agendaId']] ?? 0); ?>
                    <?php $editId = 'dolical-agenda-edit-' . ((int) $agenda['agendaId']); ?>
                    <li class="dolical-agendas__entry">
                        <div class="dolical-agendas__summary">
                            <span class="dolical-avatar" data-color="<?php echo dol_escape_htmltag($agenda['baseColor']); ?>"><i class="fas fa-users"></i></span>
                            <div>
                                <strong><?php echo dol_escape_htmltag($agenda['name']); ?></strong>
                                <div class="opacitymedium"><?php echo dolical_events_trans('DoliCalTeamAgendaEvents', $count); ?></div>
                            </div>
                        </div>
                        <div class="dolical-agendas__actions">
                            <a class="dolical-btn" href="<?php echo dol_buildpath('/dolical/dolicalindex.php', 1) . '?users=' . $agenda['id'] . '&view=week'; ?>"><i class="far fa-calendar-alt"></i><?php echo $langs->trans('DoliCalTeamAgendaOpen'); ?></a>
                            <?php if ($canManage) : ?>
                                <a class="dolical-btn" href="<?php echo dol_buildpath('/dolical/view/dolical_import.php', 1) . '?owner=' . $agenda['id']; ?>"><i class="fas fa-file-upload"></i><?php echo $langs->trans('DoliCalTeamAgendaImport'); ?></a>
                                <button type="button" class="dolical-btn dolical-agendas__edit-toggle" aria-expanded="false" aria-controls="<?php echo $editId; ?>"><i class="fas fa-pen"></i><?php echo $langs->trans('DoliCalTeamAgendaEdit'); ?></button>
                            <?php endif; ?>
                            <?php if ($canDelete) : ?>
                                <form class="dolical-agendas__delete" method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>"
                                      data-heading="<?php echo dol_escape_htmltag($langs->transnoentities('DoliCalTeamAgendaDeleteHeading', $agenda['name'])); ?>"
                                      data-text="<?php echo dol_escape_htmltag(dolical_events_trans('DoliCalTeamAgendaDeleteText', $count, true)); ?>">
                                    <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="agenda" value="<?php echo (int) $agenda['agendaId']; ?>">
                                    <button type="submit" class="dolical-btn dolical-btn--danger"><i class="fas fa-trash-alt"></i><?php echo $langs->trans('Delete'); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <?php if ($canManage) : ?>
                            <?php // Renamed and colored in place, under its line, once Edit is clicked (js/modules/agendas.js) ?>
                            <form class="dolical-agendas__edit" id="<?php echo $editId; ?>" method="POST" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>" hidden>
                                <input type="hidden" name="token" value="<?php echo newToken(); ?>">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="agenda" value="<?php echo (int) $agenda['agendaId']; ?>">
                                <div class="dolical-field">
                                    <label for="dolical-agenda-label-<?php echo (int) $agenda['agendaId']; ?>"><?php echo $langs->trans('DoliCalTeamAgendaName'); ?></label>
                                    <input type="text" id="dolical-agenda-label-<?php echo (int) $agenda['agendaId']; ?>" name="label" maxlength="128" required value="<?php echo dol_escape_htmltag($agenda['name']); ?>">
                                </div>
                                <div class="dolical-field">
                                    <span class="dolical-agendas__label"><?php echo $langs->trans('DoliCalTeamAgendaColor'); ?></span>
                                    <?php echo $colorChoices('dolical-agenda-color-' . ((int) $agenda['agendaId']), $palette, $agenda['baseColor']); ?>
                                </div>
                                <div class="dolical-agendas__buttons">
                                    <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-save"></i><?php echo $langs->trans('Save'); ?></button>
                                    <button type="button" class="dolical-btn dolical-agendas__edit-cancel"><?php echo $langs->trans('Cancel'); ?></button>
                                </div>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <?php if ($canDelete && !empty($agendas)) : ?>
        <div class="dolical-modal dolical-confirm-modal" id="dolical-agenda-delete-modal" role="dialog" aria-modal="true" aria-labelledby="dolical-agenda-delete-title">
            <div class="modal-container">
                <div class="modal-header">
                    <h2 class="modal-title" id="dolical-agenda-delete-title"><?php echo $langs->trans('DoliCalTeamAgendaDeleteTitle'); ?></h2>
                    <div class="modal-close" title="<?php echo dol_escape_htmltag($langs->trans('Cancel')); ?>"><i class="fas fa-times"></i></div>
                </div>
                <div class="modal-content">
                    <div class="dolical-confirm">
                        <div class="dolical-confirm__icon"><i class="fas fa-trash-alt"></i></div>
                        <div class="dolical-confirm__body">
                            <p class="dolical-confirm__heading"></p>
                            <p class="dolical-confirm__text"></p>
                            <p class="dolical-confirm__warning"><i class="fas fa-exclamation-triangle"></i><span><?php echo $langs->trans('DoliCalTeamAgendaDeleteWarning'); ?></span></p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="dolical-btn modal-close"><?php echo $langs->trans('Cancel'); ?></button>
                    <button type="button" class="dolical-btn dolical-btn--destructive dolical-agendas__delete-confirm"><i class="fas fa-trash-alt"></i><?php echo $langs->trans('Delete'); ?></button>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
