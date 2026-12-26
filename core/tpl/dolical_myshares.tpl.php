<?php
/* Copyright (C) 2026 Solauv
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
 * \file    core/tpl/dolical_myshares.tpl.php
 * \ingroup dolical
 * \brief   Page "Share my agenda" : who sees the agenda of the user, from the administration (read only) and from himself.
 *
 * Rendered by view/dolical_myshares.php (inherits its scope). Expects: $form, $levels (level => label, to show), $offered (the ones a person gives), $people (ids of
 * the people he may open his agenda to), $mine (his shares), $reaching (the shares of the administration that reach his
 * agenda), $canShare (whether his own agenda is offered to the colleagues), $mySubstitutes (the lines that name his
 * substitutes), $replacing (the lines where he replaces someone), $substitutesReady (whether their table is there), $langs.
 *
 * @var Form                         $form
 * @var Translate                    $langs
 * @var array<int, string>           $levels
 * @var array<int, string>           $offered
 * @var int[]                        $people
 * @var bool                         $canShare
 * @var array<int, array<string, mixed>> $mine
 * @var array<int, array<string, mixed>> $reaching
 * @var array<int, array<string, mixed>> $mySubstitutes
 * @var array<int, array<string, mixed>> $replacing
 * @var bool                         $substitutesReady
 */

/**
 * A form of the page : its token and its action
 *
 * @param  string $action Action
 * @param  string $class  More CSS classes
 * @return string         HTML of the opening of the form
 */
$formStart = function (string $action, string $class = ''): string {
    $html  = '<form class="dolical-shares__row ' . $class . '" method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
    $html .= '<input type="hidden" name="token" value="' . newToken() . '">';

    return $html . '<input type="hidden" name="action" value="' . $action . '">';
};

/**
 * The cell of the type of event of a share
 *
 * @param  string $code Code of its type of event, DOLICAL_ALL_TYPES for every type
 * @return string       HTML
 */
$typeCell = function (string $code) use ($langs): string {
    $idle = $code !== DOLICAL_ALL_TYPES && !getDolGlobalString('AGENDA_USE_EVENT_TYPE') ? '<br><span class="opacitymedium">' . dol_escape_htmltag($langs->trans('DoliCalShareTypeIdle')) . '</span>' : '';

    return '<span class="' . ($code === DOLICAL_ALL_TYPES ? 'opacitymedium' : '') . '">' . dol_escape_htmltag(dolical_share_type_label($code)) . '</span>' . $idle;
};

/**
 * Name of a person or a group with its icon
 *
 * @param  string $type 'user' or 'group'
 * @param  int    $id   Its id
 * @return string       HTML
 */
$named = function (string $type, int $id): string {
    $icons = ['user' => 'fas fa-user', 'group' => 'fas fa-users'];

    return '<span class="nowraponall"><i class="' . $icons[$type] . ' pictofixedwidth"></i>' . dol_escape_htmltag(dolical_share_name($type, $id)) . '</span>';
};
?>
<div class="dolical-shares">
    <div class="dolical-shares__intro">
        <h1><i class="fas fa-share-alt pictofixedwidth"></i><?php echo $langs->trans('DoliCalMyShares'); ?></h1>
        <p><?php echo $langs->trans('DoliCalMySharesIntro'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesLevels'); ?></p>
        <?php if (!dolical_share_schema_ready()) : ?>
            <p class="error"><?php echo $langs->trans('DoliCalSharesUnavailable'); ?></p>
        <?php elseif (!getDolGlobalString('AGENDA_USE_EVENT_TYPE')) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesTypeOff'); ?></p>
        <?php endif; ?>
    </div>
    <?php // Nothing to show of the shares until the column of the type is there ?>
    <?php if (dolical_share_schema_ready()) : ?>
    <div class="dolical-shares__card">
        <h2><i class="fas fa-eye pictofixedwidth"></i><?php echo $langs->trans('DoliCalMySharesWho'); ?></h2>
        <p><?php echo $langs->trans('DoliCalMySharesAdminHelp'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalMySharesAllActions'); ?></p>
        <?php if (empty($reaching)) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesNone'); ?></p>
        <?php else : ?>
            <table class="noborder centpercent dolical-shares__table">
                <tr class="liste_titre">
                    <th><?php echo $langs->trans('DoliCalSharesSource'); ?></th>
                    <th><?php echo $langs->trans('DoliCalSharesTarget'); ?></th>
                    <th><?php echo $langs->trans('DoliCalShareEventType'); ?></th>
                    <th><?php echo $langs->trans('DoliCalSharesLevel'); ?></th>
                    <th></th>
                </tr>
                <?php foreach ($reaching as $share) : ?>
                    <tr class="oddeven">
                        <td><?php echo $named($share['sourceType'], $share['source']); ?></td>
                        <td><?php echo $named($share['targetType'], $share['target']); ?></td>
                        <td><?php echo $typeCell($share['eventType']); ?></td>
                        <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                        <td class="opacitymedium"><?php echo $langs->trans('DoliCalMySharesByAdmin'); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <div class="dolical-shares__card">
        <h2><i class="fas fa-share-alt pictofixedwidth"></i><?php echo $langs->trans('DoliCalMySharesMine'); ?></h2>
        <p><?php echo $langs->trans('DoliCalMySharesMineHelp'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalMySharesHighest'); ?></p>

        <?php if (empty($mine)) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesNone'); ?></p>
        <?php else : ?>
            <table class="noborder centpercent dolical-shares__table">
                <tr class="liste_titre">
                    <th><?php echo $langs->trans('DoliCalSharesTarget'); ?></th>
                    <th><?php echo $langs->trans('DoliCalShareEventType'); ?></th>
                    <th><?php echo $langs->trans('DoliCalSharesLevel'); ?></th>
                    <th></th>
                </tr>
                <?php foreach ($mine as $share) : ?>
                    <tr class="oddeven">
                        <td><?php echo $named($share['targetType'], $share['target']); ?></td>
                        <td><?php echo $typeCell($share['eventType']); ?></td>
                        <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                        <td class="right">
                            <?php echo $formStart('removemine'); ?>
                                <input type="hidden" name="share" value="<?php echo (int) $share['id']; ?>">
                                <button type="submit" class="dolical-btn" title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if (!$canShare) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalMySharesNotEmployee'); ?></p>
        <?php else : ?>
            <?php echo $formStart('addmine', 'dolical-shares__new'); ?>
                <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSharesTarget'); ?></span>
                <?php echo $form->select_dolusers('', 'target_user', 1, null, 0, $people ?: [0], '', '0', 0, 0, '', 0, '', 'minwidth200 maxwidth300'); ?>
                <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
                <?php echo $form->select_dolgroups(0, 'target_group', 1, '', 0, '', [], '0', false, 'minwidth200'); ?>
                <?php echo $form->selectarray('type_new', dolical_share_type_options(), DOLICAL_SHARE_POST_ALL, 0, 0, 0, '', 0, 0, 0, '', 'minwidth150', 1); ?>
                <?php echo $form->selectarray('level_new', $offered, DOLICAL_LEVEL_AVAILABILITY, 0, 0, 0, '', 0, 0, 0, '', 'minwidth150', 1); ?>
                <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('Add'); ?></button>
            </form>
        <?php endif; ?>
    </div>

    <div class="dolical-shares__card">
        <h2><i class="fas fa-user-clock pictofixedwidth"></i><?php echo $langs->trans('DoliCalMySubstitutes'); ?></h2>
        <p><?php echo $langs->trans('DoliCalMySubstitutesHelp'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalSubstitutesLimits'); ?></p>

        <?php if (!$substitutesReady) : ?>
            <p class="error"><?php echo $langs->trans('DoliCalSubstitutesUnavailable'); ?></p>
        <?php else : ?>
            <?php if (empty($mySubstitutes)) : ?>
                <p class="opacitymedium"><?php echo $langs->trans('DoliCalSubstitutesNone'); ?></p>
            <?php else : ?>
                <table class="noborder centpercent dolical-shares__table">
                    <tr class="liste_titre">
                        <th><?php echo $langs->trans('DoliCalSubstituteBy'); ?></th>
                        <th><?php echo $langs->trans('DoliCalSubstitutePeriod'); ?></th>
                        <th></th>
                    </tr>
                    <?php foreach ($mySubstitutes as $substitute) : ?>
                        <tr class="oddeven">
                            <td><?php echo $named($substitute['targetType'], $substitute['target']); ?></td>
                            <td><?php echo dol_escape_htmltag(dolical_substitute_period($substitute['start'], $substitute['end'])); ?></td>
                            <?php // The ones of the administration are shown, not removed ?>
                            <?php if ($substitute['owner'] === null) : ?>
                                <td class="opacitymedium"><?php echo $langs->trans('DoliCalMySharesByAdmin'); ?></td>
                            <?php else : ?>
                                <td class="right">
                                    <?php echo $formStart('removemysubstitute'); ?>
                                        <input type="hidden" name="substitute" value="<?php echo (int) $substitute['id']; ?>">
                                        <button type="submit" class="dolical-btn" title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

            <?php if ($canShare) : ?>
                <?php echo $formStart('addmysubstitute', 'dolical-shares__new'); ?>
                    <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteBy'); ?></span>
                    <?php echo $form->select_dolusers('', 'substitute_user', 1, null, 0, $people ?: [0], '', '0', 0, 0, '', 0, '', 'minwidth200 maxwidth300'); ?>
                    <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
                    <?php echo $form->select_dolgroups(0, 'substitute_group', 1, '', 0, '', [], '0', false, 'minwidth200'); ?>
                    <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteFromLabel'); ?></span>
                    <?php echo $form->selectDate('', 'substart', 0, 0, 1, '', 1, 0); ?>
                    <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteToLabel'); ?></span>
                    <?php echo $form->selectDate('', 'subend', 0, 0, 1, '', 1, 0); ?>
                    <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('Add'); ?></button>
                </form>
            <?php endif; ?>

            <h3><?php echo $langs->trans('DoliCalIReplace'); ?></h3>
            <?php if (empty($replacing)) : ?>
                <p class="opacitymedium"><?php echo $langs->trans('DoliCalSubstitutesNone'); ?></p>
            <?php else : ?>
                <table class="noborder centpercent dolical-shares__table">
                    <tr class="liste_titre">
                        <th><?php echo $langs->trans('DoliCalSubstitutePerson'); ?></th>
                        <th><?php echo $langs->trans('DoliCalSubstitutePeriod'); ?></th>
                    </tr>
                    <?php foreach ($replacing as $substitute) : ?>
                        <tr class="oddeven">
                            <td><?php echo $named('user', $substitute['person']); ?></td>
                            <td><?php echo dol_escape_htmltag(dolical_substitute_period($substitute['start'], $substitute['end'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
