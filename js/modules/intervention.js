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
 * \file    js/modules/intervention.js
 * \ingroup dolical
 * \brief   Interventions placed in the calendar : cut or taken out of it, from the card of the event or from a right click.
 *          How many are left to plan, on the button that opens their window (plan.js).
 */

'use strict';

window.dolical.intervention = {
  /**
   * Grid of the cuts, in minutes.
   *
   * @type {Number}
   */
  STEP: 15
};

/**
 * Init : the actions of the card of an event, the count of the button.
 *
 * @returns {void}
 */
window.dolical.intervention.init = function() {
  const I = window.dolical.intervention;

  $(document).on('click', '.dolical-card [data-action="cutevent"]', function() {
    $(this).closest('.dolical-card__menu-wrap').removeClass('is-open');
    I.cutEvent(window.dolical.eventcard.currentId, null);
  });
  $(document).on('click', '.dolical-card [data-action="unplace"]', function() {
    $(this).closest('.dolical-card__menu-wrap').removeClass('is-open');
    I.unplace(window.dolical.eventcard.currentId, this.getAttribute('data-kept') === '1');
  });

  if ($('.dolical-plan-open').length) {
    I.count();
    // An event moved, deleted, cut : what is left to plan may have changed
    $(document).on('dolical:changed', I.count);
  }
};

/**
 * Show how many blocks are left to plan. Quiet when the server does not answer : the calendar tells it.
 *
 * @returns {void}
 */
window.dolical.intervention.count = function() {
  $.getJSON(window.dolical.util.config().urls.interventions).done(function(response) {
    const left = (response && response.lines || []).reduce(function(total, line) {
      return total + line.blocks.length;
    }, 0);
    $('.dolical-plan-open__count').text(left || '');
  });
};

/**
 * Send a change of a block.
 *
 * @param   {Object} data Fields, action included
 * @returns {jqXHR}
 */
window.dolical.intervention.post = function(data) {
  const config = window.dolical.util.config();
  return $.ajax({url: config.urls.interventions, type: 'POST', data: $.extend({token: config.token}, data), dataType: 'json'});
};

/**
 * Time of the calendar under the pointer, where an event may be cut.
 *
 * @param   {Object}  calendarEvent Event
 * @param   {Element} element       Its drawing
 * @param   {Number}  clientY       Pointer
 * @returns {Date|null}             Null out of a column of hours, or too close to an end of the event
 */
window.dolical.intervention.cutTime = function(calendarEvent, element, clientY) {
  const I      = window.dolical.intervention;
  const C      = window.dolical.calendar;
  const column = $(element).closest('.ra-tg__col')[0];
  if (!column || $(element).attr('data-kind') !== 'timed') {
    return null;
  }
  const day     = window.dolical.util.fromDayKey(column.getAttribute('data-date'));
  const minutes = Math.round((clientY - column.getBoundingClientRect().top) * 60 / C.HOUR_HEIGHT / I.STEP) * I.STEP;
  const time    = new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, minutes);
  return time - calendarEvent.s >= I.STEP * 60000 && calendarEvent.e - time >= I.STEP * 60000 ? time : null;
};

/**
 * Cut an event in two, each one moved on its own afterwards.
 *
 * @param   {Number}    id Event
 * @param   {Date|null} at Time of the cut, null for the middle
 * @returns {void}
 */
window.dolical.intervention.cutEvent = function(id, at) {
  const I = window.dolical.intervention;
  const U = window.dolical.util;
  I.post({action: 'cutevent', id: id, at: at ? Math.floor(at.getTime() / 1000) : 0}).done(function(response) {
    if (!response.success) {
      U.toast(response.error || U.t('error'), 'error');
      return;
    }
    window.dolical.eventcard.close();
    U.toast(U.t('planCutDone'));
    $(document).trigger('dolical:changed', [id]);
  }).fail(function(xhr) {
    U.toast(U.xhrError(xhr), 'error');
  });
};

/**
 * Take an event out of the calendar : its block is to place again. Asked first, what was written on the event goes with
 * it. An event that was there before its block stays, without it.
 *
 * @param   {Number}  id   Event
 * @param   {Boolean} kept Whether the event was there before its block
 * @returns {void}
 */
window.dolical.intervention.unplace = function(id, kept) {
  const I     = window.dolical.intervention;
  const U     = window.dolical.util;
  const title = U.t(kept ? 'planRelease' : 'planUnplace');
  U.ask({title: title, text: U.t(kept ? 'planReleaseText' : 'planUnplaceText'), confirm: title, icon: 'fas fa-' + (kept ? 'unlink' : 'inbox')}, function() {
    I.post({action: 'unplace', id: id}).done(function(response) {
      if (!response.success) {
        U.toast(response.error || U.t('error'), 'error');
        return;
      }
      window.dolical.eventcard.close();
      U.toast(U.t(kept ? 'planReleased' : 'planUnplaced') + (response.cancelled > 0 ? ' · ' + U.t('cancelledSent', response.cancelled) : ''));
      $(document).trigger('dolical:changed');
    }).fail(function(xhr) {
      U.toast(U.xhrError(xhr), 'error');
    });
  });
};
