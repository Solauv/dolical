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
 * \file    js/modules/time.js
 * \ingroup dolical
 * \brief   Time of the meetings : its part of the window of the report, and the page of the hours against the money.
 */

'use strict';

window.dolical.time = {};

/**
 * Time init.
 *
 * @returns {void}
 */
window.dolical.time.init = function() {
  const T = window.dolical.time;

  $(document).on('input change', '.dolical-time input, .dolical-report input[name="done"]', function() {
    T.refresh($(this).closest('.dolical-report'));
  });
  $(document).on('change', '.dolical-time__company', T.companyChosen);
  $(document).on('click', '.dolical-money__company', T.toggleCompany);
  $(document).on('click', '.dolical-money [data-log]', function() {
    window.dolical.report.open(parseInt($(this).attr('data-log'), 10), true);
  });
  // The page of the hours is drawn by the server : a time logged from it brings it again
  $(document).on('dolical:changed', function() {
    if ($('.dolical-money').length) {
      window.location.reload();
    }
  });
};

/**
 * The window of a report is drawn.
 *
 * @param   {jQuery}  $form Form of the report
 * @param   {Boolean} log   Opened to log the time : its box is ticked
 * @returns {void}
 */
window.dolical.time.opened = function($form, log) {
  const U        = window.dolical.util;
  const $company = $form.find('.dolical-time__company');
  if ($company.length && $.fn.select2) {
    $company.select2({
      width: '100%',
      dropdownParent: $('#dolical-report-modal'),
      placeholder: $company.attr('data-placeholder') || '',
      minimumInputLength: 2,
      language: {
        searching: function() {
          return U.t('searching');
        },
        noResults: function() {
          return U.t('noResults');
        },
        inputTooShort: function() {
          return U.t('inputTooShort');
        }
      },
      ajax: {
        url: U.config().urls.search,
        dataType: 'json',
        delay: 250,
        data: function(params) {
          return {type: 'thirdparty', q: params.term || ''};
        },
        processResults: function(data) {
          return {results: data.results || []};
        }
      }
    });
  }
  U.applyColors($form);
  if (log) {
    $form.find('.dolical-time [name="time"]').prop('checked', true);
  }
  window.dolical.time.refresh($form);
};

/**
 * Total of the people, and the time only when the meeting is done.
 *
 * @param   {jQuery} $form Form of the report
 * @returns {void}
 */
window.dolical.time.refresh = function($form) {
  const $time   = $form.find('.dolical-time');
  const $done   = $form.find('input[name="done"]');
  const isDone  = !$done.length || $done.is(':checked');
  const minutes = (parseInt($time.find('[name="time_hours"]').val(), 10) || 0) * 60 + (parseInt($time.find('[name="time_minutes"]').val(), 10) || 0);
  const count   = $time.find('[name="time_users[]"]:checked').length;
  const total   = minutes * count;
  const $total  = $time.find('.dolical-time__total');

  $time.toggleClass('is-hidden', !isDone);
  $time.toggleClass('is-off', !$time.find('[name="time"]').is(':checked'));
  $total.text(count > 1 && total > 0 ? ($total.attr('data-each') || '').replace('%COUNT%', count).replace('%TOTAL%', Math.floor(total / 60) + ' h' + (total % 60 ? ' ' + String(total % 60).padStart(2, '0') : '')) : '');
};

/**
 * A third party chosen for a meeting that has none : its commercial project, and the projects it has open.
 *
 * @returns {void}
 */
window.dolical.time.companyChosen = function() {
  const U     = window.dolical.util;
  const $time = $(this).closest('.dolical-time');
  const socid = parseInt($(this).val(), 10) || 0;
  if (!socid) {
    return;
  }
  $.getJSON(U.config().urls.event, {view: 'timeplaces', id: $(this).closest('.dolical-report').attr('data-id'), socid: socid}).done(function(response) {
    const $place = $time.find('[name="time_place"]').empty();
    (response.places || []).forEach(function(group) {
      const $group = $('<optgroup>').attr('label', group.label).appendTo($place);
      group.options.forEach(function(option) {
        $('<option>').val(option.value).text(option.label).prop('selected', option.selected).appendTo($group);
      });
    });
    $time.removeClass('is-without-place');
  }).fail(function(xhr) {
    U.toast(U.xhrError(xhr), 'error');
  });
};

/**
 * What goes with the report.
 *
 * @param   {jQuery} $form Form of the report
 * @returns {Object}
 */
window.dolical.time.values = function($form) {
  const $time = $form.find('.dolical-time');
  if (!$time.length || $time.hasClass('is-hidden') || !$time.find('[name="time"]').length) {
    return {};
  }
  return {
    time: $time.find('[name="time"]').is(':checked') ? 1 : 2,
    time_hours: $time.find('[name="time_hours"]').val(),
    time_minutes: $time.find('[name="time_minutes"]').val(),
    time_place: $time.find('[name="time_place"]').val() || '',
    time_users: $time.find('[name="time_users[]"]:checked').map(function() {
      return $(this).val();
    }).get().join(',')
  };
};

/**
 * Show or hide the projects of a third party.
 *
 * @param   {jQuery.Event} event Click
 * @returns {void}
 */
window.dolical.time.toggleCompany = function(event) {
  if ($(event.target).closest('a').length) {
    return;
  }
  const $body = $(this).closest('tbody');
  $body.toggleClass('is-open');
  $(this).find('.dolical-money__toggle').attr('aria-expanded', $body.hasClass('is-open') ? 'true' : 'false');
};
