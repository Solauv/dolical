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
 * \file    core/tpl/dolical_money.tpl.php
 * \ingroup dolical
 * \brief   Hours against money : the totals, the meetings without time, then each third party and its projects.
 *
 * Rendered by view/dolical_time.php (inherits its scope). Expects: $companies (dolical_time_money()), $clients (the ones with a
 * third party), $totals, $missing
 * (dolical_time_missing()), $periods, $period, $config, $langs.
 */

$hours = function (float $seconds): string {
    return $seconds > 0 ? dolical_format_duration((int) $seconds) : '—';
};
$money = function (float $amount) use ($langs): string {
    return $amount != 0 ? price(round($amount), 0, $langs, 1, -1, 0, 'auto') : '—';
};
// Money of an hour spent : nothing to say without time or without invoice
$rate = function (array $row) use ($langs): string {
    return $row['seconds'] > 0 && $row['billed'] > 0 ? price(round($row['billed'] / ($row['seconds'] / 3600)), 0, $langs, 1, -1, 0, 'auto') : '—';
};
// The bars are drawn at the scale of the third party that took the most time
$longest = 1.15 * max(array_merge([1], array_column($clients, 'seconds')));
// An invoice without any time says nothing of what an hour brings
$timed = array_filter($clients, function (array $row): bool {
    return $row['seconds'] > 0;
});
$timed = ['seconds' => array_sum(array_column($timed, 'seconds')), 'billed' => array_sum(array_column($timed, 'billed'))];
// Work in dark, commercial time in light, a mark where the time sold ends
$bar = function (array $row) use ($longest, $hours, $langs): string {
    $work       = round(min(100, ($row['seconds'] - $row['commercial']) / $longest * 100), 2);
    $commercial = round(min(100 - $work, $row['commercial'] / $longest * 100), 2);
    $sold       = round($row['sold'] / $longest * 100, 2);
    $title      = $langs->transnoentities('DoliCalMoneyBar', $hours($row['seconds'] - $row['commercial']), $hours($row['commercial']), $hours($row['sold']));
    $html       = '<svg class="dolical-money__bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img" aria-label="' . dol_escape_htmltag($title) . '"><title>' . dol_escape_htmltag($title) . '</title>';
    $html      .= '<rect class="is-track" x="0" y="0" width="100" height="10"></rect>';
    $html      .= '<rect class="is-work" x="0" y="0" width="' . $work . '" height="10"></rect>';
    $html      .= '<rect class="is-commercial" x="' . $work . '" y="0" width="' . $commercial . '" height="10"></rect>';
    $html      .= $sold > 0 ? '<rect class="is-sold" x="' . min(99.4, $sold) . '" y="0" width="0.6" height="10"></rect>' : '';

    return $html . '</svg>';
};
// Work beyond the time sold : the commercial time was never sold, it does not count there
$over = function (array $row) use ($hours): string {
    $extra = $row['seconds'] - $row['commercial'] - $row['sold'];
    return $row['sold'] > 0 && $extra >= 60 ? ' <span class="dolical-money__over">+' . $hours($extra) . '</span>' : '';
};
?>
<div class="dolical-money dolical-sync" data-config="<?php echo dol_escape_htmltag(json_encode($config)); ?>">
    <header class="dolical-money__head">
        <h1><i class="fas fa-hourglass-half pictofixedwidth"></i><?php echo $langs->trans('DoliCalMoney'); ?></h1>
        <div class="dolical-btn-group">
            <?php foreach ($periods as $key => $label) : ?>
                <a class="dolical-btn<?php echo $key === $period ? ' dolical-btn--on' : ''; ?>" href="<?php echo dol_escape_htmltag($_SERVER['PHP_SELF'] . '?period=' . $key); ?>"><?php echo $langs->trans($label); ?></a>
            <?php endforeach; ?>
        </div>
    </header>

    <div class="dolical-money__tiles">
        <div class="dolical-money__tile">
            <span><?php echo $langs->trans('DoliCalMoneySpent'); ?></span>
            <strong><?php echo $hours($totals['seconds']); ?></strong>
            <small><?php echo $langs->trans('DoliCalMoneyCommercial', $hours($totals['commercial'])); ?></small>
        </div>
        <div class="dolical-money__tile">
            <span><?php echo $langs->trans('DoliCalMoneySold'); ?></span>
            <strong><?php echo $hours($totals['sold']); ?></strong>
            <small><?php echo $langs->trans('DoliCalMoneySoldHelp'); ?></small>
        </div>
        <div class="dolical-money__tile">
            <span><?php echo $langs->trans('DoliCalMoneyBilled'); ?></span>
            <strong><?php echo $money($totals['billed']); ?></strong>
            <small><?php echo $langs->trans('DoliCalMoneyBilledHelp'); ?></small>
        </div>
        <div class="dolical-money__tile dolical-money__tile--main">
            <span><?php echo $langs->trans('DoliCalMoneyRate'); ?></span>
            <strong><?php echo $rate($timed); ?></strong>
            <small><?php echo $langs->trans('DoliCalMoneyRateHelp'); ?></small>
        </div>
    </div>

    <?php if (!empty($missing)) : ?>
        <section class="dolical-money__missing">
            <h2><i class="far fa-clock pictofixedwidth"></i><?php echo $langs->trans('DoliCalMoneyMissing'); ?></h2>
            <ul>
                <?php foreach ($missing as $event) : ?>
                    <li>
                        <div>
                            <a href="<?php echo dol_buildpath('/dolical/dolicalindex.php', 1) . '?event=' . $event['id']; ?>"><?php echo dol_escape_htmltag($event['label']); ?></a>
                            <span class="dolical-card__muted"><?php echo dol_escape_htmltag(implode(' · ', array_filter([dol_print_date($event['start'], '%d/%m %H:%M', 'tzuserrel'), $hours($event['seconds']), $event['company'], $event['project']]))); ?></span>
                        </div>
                        <button type="button" class="dolical-btn dolical-btn--small dolical-btn--primary" data-log="<?php echo $event['id']; ?>"><?php echo $langs->trans('DoliCalTimeLogShort'); ?></button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if (empty($companies)) : ?>
        <div class="ra-empty"><i class="far fa-clock"></i><span><?php echo $langs->trans('DoliCalMoneyNone'); ?></span></div>
    <?php else : ?>
        <div class="dolical-money__scroll">
            <table class="dolical-money__table">
                <thead>
                    <tr>
                        <th><?php echo $langs->trans('DoliCalMoneyClientProject'); ?></th>
                        <th class="is-num"><?php echo $langs->trans('DoliCalMoneySpent'); ?></th>
                        <th class="dolical-money__legend">
                            <span class="is-work"><?php echo $langs->trans('DoliCalTimeWork'); ?></span>
                            <span class="is-commercial"><?php echo $langs->trans('DoliCalTimeCommercial'); ?></span>
                            <span class="is-sold"><?php echo $langs->trans('DoliCalMoneySoldMark'); ?></span>
                        </th>
                        <th class="is-num"><?php echo $langs->trans('DoliCalMoneySold'); ?></th>
                        <th class="is-num"><?php echo $langs->trans('DoliCalMoneyBilled'); ?></th>
                        <th class="is-num"><?php echo $langs->trans('DoliCalMoneyRate'); ?></th>
                    </tr>
                </thead>
                <?php foreach ($companies as $index => $company) : ?>
                    <tbody<?php echo $index === 0 ? ' class="is-open"' : ''; ?>>
                        <tr class="dolical-money__company">
                            <td>
                                <button type="button" class="dolical-icon-btn dolical-money__toggle" aria-expanded="<?php echo $index === 0 ? 'true' : 'false'; ?>" aria-label="<?php echo dol_escape_htmltag($langs->trans('Projects')); ?>"><i class="fas fa-chevron-right"></i></button>
                                <?php if ($company['id'] > 0) : ?>
                                    <a href="<?php echo DOL_URL_ROOT . '/societe/card.php?socid=' . $company['id']; ?>"><?php echo dol_escape_htmltag($company['name']); ?></a>
                                <?php else : ?>
                                    <?php echo $langs->trans('DoliCalMoneyNoClient'); ?>
                                <?php endif; ?>
                            </td>
                            <td class="is-num"><?php echo $hours($company['seconds']); ?></td>
                            <td><?php echo $bar($company); ?></td>
                            <td class="is-num"><?php echo $hours($company['sold']) . $over($company); ?></td>
                            <td class="is-num"><?php echo $money($company['billed']); ?></td>
                            <td class="is-num dolical-money__rate"><?php echo $rate($company); ?></td>
                        </tr>
                        <?php foreach ($company['projects'] as $project) : ?>
                            <tr class="dolical-money__project">
                                <td>
                                    <?php if ($project['id'] > 0) : ?>
                                        <a href="<?php echo DOL_URL_ROOT . '/projet/tasks/time.php?projectid=' . $project['id'] . '&withproject=1'; ?>"><?php echo $project['isCommercial'] ? '<i class="fas fa-handshake pictofixedwidth"></i>' : ''; ?><?php echo dol_escape_htmltag($project['ref'] . ' - ' . $project['title']); ?></a>
                                    <?php else : ?>
                                        <span class="dolical-card__muted"><?php echo $langs->trans('DoliCalMoneyNoProject'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="is-num"><?php echo $hours($project['seconds']); ?></td>
                                <td><?php echo $bar($project); ?></td>
                                <td class="is-num"><?php echo $hours($project['sold']) . $over($project); ?></td>
                                <td class="is-num"><?php echo $money($project['billed']); ?></td>
                                <td class="is-num dolical-money__rate"><?php echo $rate($project); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="dolical-toast"></div>
<div class="dolical-modal" id="dolical-report-modal">
    <div class="modal-container"></div>
</div>
<?php require __DIR__ . '/dolical_ask_modal.tpl.php'; ?>
