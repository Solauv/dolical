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
 * \file    core/tpl/dolical_shares.tpl.php
 * \ingroup dolical
 * \brief   Page of the shares of the agendas : the screen of a team, then the other shares.
 *
 * Rendered by view/dolical_shares.php (inherits its scope). Expects: $form, $levels (level => label), $teamAgendas
 * (id => name), $people (ids of the people a share may be about), $groupId (the team chosen, 0 for none), $team ('member', 'lead' and 'planner' => lists of shares, each
 * with its 'level' and its 'eventType' : one line by type of event),
 * $shares (the simple ones), $own (the agendas opened by their owners), $substitutes (every substitute),
 * $substitutesReady (whether their table is there), $langs.
 *
 * @var Form                         $form
 * @var Translate                    $langs
 * @var array<int, string>           $levels
 * @var array<int, string>           $teamAgendas
 * @var int[]                        $people
 * @var int                          $groupId
 * @var array<string, mixed>         $team
 * @var array<int, array<string, mixed>> $shares
 * @var array<int, array<string, mixed>> $own
 * @var array<int, array<string, mixed>> $substitutes
 * @var bool                         $substitutesReady
 */

/**
 * A form of the page : its token, its action and the team it is about
 *
 * @param  string $action  Action
 * @param  string $class   More CSS classes
 * @return string          HTML of the opening of the form
 */
$formStart = function (string $action, string $class = '') use ($groupId): string {
    $html  = '<form class="dolical-shares__row ' . $class . '" method="POST" action="' . dol_escape_htmltag($_SERVER['PHP_SELF']) . '">';
    $html .= '<input type="hidden" name="token" value="' . newToken() . '">';
    $html .= '<input type="hidden" name="action" value="' . $action . '">';

    return $html . ($groupId > 0 ? '<input type="hidden" name="group" value="' . $groupId . '">' : '');
};

/**
 * The selector of a level
 *
 * @param  int    $selected Level selected
 * @param  bool   $none     Whether "none" is offered
 * @param  string $name     Name and id of the selector, unique in the page : level_ then the role
 * @return string           HTML
 */
$levelSelect = function (int $selected, bool $none, string $name) use ($form, $levels): string {
    return $form->selectarray($name, $none ? $levels : array_diff_key($levels, [DOLICAL_LEVEL_NONE => '']), $selected, 0, 0, 0, '', 0, 0, 0, '', 'minwidth150', 1);
};

/**
 * The selector of the type of event a share is for : every type, or one
 *
 * @param  string $name Name and id of the selector, unique in the page : type_ then the role
 * @return string       HTML
 */
$typeSelect = function (string $name) use ($form): string {
    return $form->selectarray($name, dolical_share_type_options(), DOLICAL_SHARE_POST_ALL, 0, 0, 0, '', 0, 0, 0, '', 'minwidth150', 1);
};

/**
 * The cell of the type of a share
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
 * @param  string $type 'user', 'group' or 'agenda'
 * @param  int    $id   Its id
 * @return string       HTML
 */
$named = function (string $type, int $id): string {
    $icons = ['user' => 'fas fa-user', 'group' => 'fas fa-users', 'agenda' => 'far fa-calendar-alt'];

    return '<span class="nowraponall"><i class="' . $icons[$type] . ' pictofixedwidth"></i>' . dol_escape_htmltag(dolical_share_name($type, $id)) . '</span>';
};

/**
 * The button that removes a share
 *
 * @param  string $action Action
 * @param  int    $id     The share
 * @return string         HTML
 */
$removeButton = function (string $action, int $id) use ($formStart, $langs): string {
    return $formStart($action) . '<input type="hidden" name="share" value="' . $id . '"><button type="submit" class="dolical-btn" title="' . dol_escape_htmltag($langs->trans('Delete')) . '"><i class="fas fa-trash"></i></button></form>';
};

/**
 * The selector of a group
 *
 * @param  string $name     Name and id of the selector
 * @param  int    $selected Group selected, 0 for none
 * @return string           HTML
 */
$groupSelect = function (string $name, int $selected) use ($form): string {
    return $form->select_dolgroups($selected, $name, 1, '', 0, '', [], '0', false, 'minwidth200');
};

/**
 * The selector of a person : the employees active and internal only
 *
 * @param  string $name Name and id of the selector
 * @return string       HTML
 */
$userSelect  = function (string $name) use ($form, $people): string {
    return $form->select_dolusers('', $name, 1, null, 0, $people ?: [0], '', '0', 0, 0, '', 0, '', 'minwidth200 maxwidth300');
};
?>
<div class="dolical-shares">
    <div class="dolical-shares__intro">
        <h1><i class="fas fa-share-alt pictofixedwidth"></i><?php echo $langs->trans('DoliCalShares'); ?></h1>
        <p><?php echo $langs->trans('DoliCalSharesIntro'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesLevels'); ?></p>
        <?php if (!dolical_share_schema_ready()) : ?>
            <p class="error"><?php echo $langs->trans('DoliCalSharesEnable'); ?></p>
        <?php elseif (!getDolGlobalString('AGENDA_USE_EVENT_TYPE')) : ?>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesTypeOff'); ?></p>
        <?php endif; ?>
    </div>
    <?php // Nothing to show of the shares until the column of the type is there ?>
    <?php if (dolical_share_schema_ready()) : ?>
    <div class="dolical-shares__card">
        <h2><i class="fas fa-users pictofixedwidth"></i><?php echo $langs->trans('DoliCalSharesTeams'); ?></h2>
        <p><?php echo $langs->trans('DoliCalSharesTeamsHelp'); ?></p>

        <?php // Choosing a team changes nothing : a plain page address ?>
        <form class="dolical-shares__row" method="GET" action="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF']); ?>">
            <label for="group"><?php echo $langs->trans('DoliCalSharesTeam'); ?></label>
            <?php echo $groupSelect('group', $groupId); ?>
            <button type="submit" class="dolical-btn"><i class="fas fa-check"></i><?php echo $langs->trans('DoliCalSharesChoose'); ?></button>
        </form>

        <?php if ($groupId > 0) : ?>
            <h3><?php echo $langs->trans('DoliCalSharesMembers'); ?></h3>
            <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesMembersHelp'); ?></p>
            <?php if (empty($team['member'])) : ?>
                <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesNone'); ?></p>
            <?php else : ?>
                <table class="noborder centpercent dolical-shares__table">
                    <?php foreach ($team['member'] as $share) : ?>
                        <tr class="oddeven">
                            <td><?php echo $typeCell($share['eventType']); ?></td>
                            <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                            <td class="right"><?php echo $removeButton('removeteam', $share['id']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>
            <?php echo $formStart('setmember'); ?>
                <label for="type_member"><?php echo $langs->trans('DoliCalShareEventType'); ?></label>
                <?php echo $typeSelect('type_member'); ?>
                <label for="level_member"><?php echo $langs->trans('DoliCalSharesLevel'); ?></label>
                <?php echo $levelSelect(DOLICAL_LEVEL_AVAILABILITY, true, 'level_member'); ?>
                <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-save"></i><?php echo $langs->trans('Save'); ?></button>
            </form>

            <?php foreach (['lead' => 'DoliCalSharesLeads', 'planner' => 'DoliCalSharesPlanners'] as $role => $titleKey) : ?>
                <h3><?php echo $langs->trans($titleKey); ?></h3>
                <p class="opacitymedium"><?php echo $langs->trans($titleKey . 'Help'); ?></p>
                <?php if (empty($team[$role])) : ?>
                    <p class="opacitymedium"><?php echo $langs->trans('DoliCalSharesNone'); ?></p>
                <?php else : ?>
                    <table class="noborder centpercent dolical-shares__table">
                        <?php foreach ($team[$role] as $share) : ?>
                            <tr class="oddeven">
                                <td><?php echo $named($share['targetType'], $share['target']); ?></td>
                                <td><?php echo $typeCell($share['eventType']); ?></td>
                                <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                                <td class="right"><?php echo $removeButton('removeteam', $share['id']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
                <?php echo $formStart($role === 'lead' ? 'setlead' : 'setplanner'); ?>
                    <?php echo $userSelect($role . '_user'); ?>
                    <?php if ($role === 'planner') : ?>
                        <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
                        <?php echo $groupSelect('planner_group', 0); ?>
                    <?php endif; ?>
                    <?php echo $typeSelect('type_' . $role); ?>
                    <?php echo $levelSelect($role === 'planner' ? DOLICAL_LEVEL_PLAN : DOLICAL_LEVEL_DETAIL, false, 'level_' . $role); ?>
                    <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('Add'); ?></button>
                </form>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="dolical-shares__card">
        <h2><i class="fas fa-share-alt pictofixedwidth"></i><?php echo $langs->trans('DoliCalSharesOthers'); ?></h2>
        <p><?php echo $langs->trans('DoliCalSharesOthersHelp'); ?></p>

        <?php if (empty($shares)) : ?>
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
                <?php foreach ($shares as $share) : ?>
                    <tr class="oddeven">
                        <td><?php echo $named($share['sourceType'], $share['source']); ?></td>
                        <td><?php echo $named($share['targetType'], $share['target']); ?></td>
                        <td><?php echo $typeCell($share['eventType']); ?></td>
                        <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                        <td class="right"><?php echo $removeButton($share['role'] === null ? 'removeshare' : 'removeorphan', $share['id']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php echo $formStart('addshare', 'dolical-shares__new'); ?>
            <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSharesSource'); ?></span>
            <?php echo $userSelect('source_user'); ?>
            <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
            <?php echo $groupSelect('source_group', 0); ?>
            <?php if (!empty($teamAgendas)) : ?>
                <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
                <?php echo $form->selectarray('source_agenda', $teamAgendas, 0, $langs->trans('DoliCalSharesTeamAgenda'), 0, 0, '', 0, 0, 0, '', 'minwidth200', 1); ?>
            <?php endif; ?>
            <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSharesTarget'); ?></span>
            <?php echo $userSelect('target_user'); ?>
            <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
            <?php echo $groupSelect('target_group', 0); ?>
            <?php echo $typeSelect('type_new'); ?>
            <?php echo $levelSelect(DOLICAL_LEVEL_AVAILABILITY, false, 'level_new'); ?>
            <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('Add'); ?></button>
        </form>
    </div>

    <div class="dolical-shares__card">
        <h2><i class="fas fa-user-friends pictofixedwidth"></i><?php echo $langs->trans('DoliCalSharesOwn'); ?></h2>
        <p><?php echo $langs->trans('DoliCalSharesOwnHelp'); ?></p>

        <?php if (empty($own)) : ?>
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
                <?php foreach ($own as $share) : ?>
                    <tr class="oddeven">
                        <td><?php echo $named('user', $share['source']); ?></td>
                        <td><?php echo $named($share['targetType'], $share['target']); ?></td>
                        <td><?php echo $typeCell($share['eventType']); ?></td>
                        <td><?php echo dol_escape_htmltag($levels[$share['level']] ?? ''); ?></td>
                        <td class="right"><?php echo $removeButton('removeown', $share['id']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <div class="dolical-shares__card">
        <h2><i class="fas fa-user-clock pictofixedwidth"></i><?php echo $langs->trans('DoliCalSubstitutes'); ?></h2>
        <p><?php echo $langs->trans('DoliCalSubstitutesHelp'); ?></p>
        <p class="opacitymedium"><?php echo $langs->trans('DoliCalSubstitutesLimits'); ?></p>

        <?php if (!$substitutesReady) : ?>
            <p class="error"><?php echo $langs->trans('DoliCalSubstitutesUnavailable'); ?></p>
        <?php else : ?>
            <?php if (empty($substitutes)) : ?>
                <p class="opacitymedium"><?php echo $langs->trans('DoliCalSubstitutesNone'); ?></p>
            <?php else : ?>
                <table class="noborder centpercent dolical-shares__table">
                    <tr class="liste_titre">
                        <th><?php echo $langs->trans('DoliCalSubstitutePerson'); ?></th>
                        <th><?php echo $langs->trans('DoliCalSubstituteBy'); ?></th>
                        <th><?php echo $langs->trans('DoliCalSubstitutePeriod'); ?></th>
                        <th><?php echo $langs->trans('DoliCalSubstituteSetBy'); ?></th>
                        <th></th>
                    </tr>
                    <?php foreach ($substitutes as $substitute) : ?>
                        <tr class="oddeven">
                            <td><?php echo $named('user', $substitute['person']); ?></td>
                            <td><?php echo $named($substitute['targetType'], $substitute['target']); ?></td>
                            <td><?php echo dol_escape_htmltag(dolical_substitute_period($substitute['start'], $substitute['end'])); ?></td>
                            <td class="opacitymedium"><?php echo $langs->trans($substitute['owner'] === null ? 'DoliCalSubstituteByAdmin' : 'DoliCalSubstituteByHerself'); ?></td>
                            <td class="right">
                                <?php echo $formStart('removesubstitute'); ?>
                                    <input type="hidden" name="substitute" value="<?php echo (int) $substitute['id']; ?>">
                                    <button type="submit" class="dolical-btn" title="<?php echo dol_escape_htmltag($langs->trans('Delete')); ?>"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
            <?php endif; ?>

            <?php echo $formStart('addsubstitute', 'dolical-shares__new'); ?>
                <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstitutePerson'); ?></span>
                <?php echo $userSelect('substitute_person'); ?>
                <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteBy'); ?></span>
                <?php echo $userSelect('substitute_user'); ?>
                <span class="opacitymedium"><?php echo $langs->trans('DoliCalSharesOr'); ?></span>
                <?php echo $groupSelect('substitute_group', 0); ?>
                <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteFromLabel'); ?></span>
                <?php echo $form->selectDate('', 'substart', 0, 0, 1, '', 1, 0); ?>
                <span class="dolical-shares__label"><?php echo $langs->trans('DoliCalSubstituteToLabel'); ?></span>
                <?php echo $form->selectDate('', 'subend', 0, 0, 1, '', 1, 0); ?>
                <button type="submit" class="dolical-btn dolical-btn--primary"><i class="fas fa-plus"></i><?php echo $langs->trans('Add'); ?></button>
            </form>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
