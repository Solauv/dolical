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
 * \file    js/modules/util.js
 * \ingroup dolical
 * \brief   Helpers shared by the calendar, the card and the form : dates, escaping, colors, clipboard, toast,
 *          and the closing of the modals.
 */

'use strict';

window.dolical.util = {};

/**
 * Util init : a modal closes from its close buttons only, a click beside it would lose what was typed. The report of a
 * meeting closes on that click too, it asks first when something was typed.
 *
 * @returns {void}
 */
window.dolical.util.init = function() {
  $(document).on('click', '.dolical-modal .modal-close', function() {
    $(this).closest('.dolical-modal').removeClass('modal-active');
  });
};

/**
 * Whether the keys are for the calendar : always on the pages of DoliCal ; inside the page of another module, only once
 * the calendar is used (the last press of the pointer was on it), the keys of that page staying its own.
 *
 * @returns {Boolean}
 */
window.dolical.util.keysForCalendar = function() {
  return !window.dolical.util.config().embedded || window.dolical.util.calendarInUse === true;
};

/**
 * Channel of the windows of the browser on this site ('dolical') : the calendar tells its changes to the other windows,
 * another calendar or the page of a module whose element was dropped. Null without BroadcastChannel.
 *
 * @returns {BroadcastChannel|null}
 */
window.dolical.util.channel = function() {
  if (window.dolical.util.channelCache === undefined) {
    window.dolical.util.channelCache = typeof BroadcastChannel === 'function' ? new BroadcastChannel('dolical') : null;
  }
  return window.dolical.util.channelCache;
};

/**
 * Tell the other windows : {type, ...data}. The channel that sends does not get its own message ; every other channel
 * 'dolical' does, in another window or in this page (the one of a module whose element was dropped).
 *
 * @param   {String} type changed, dropsaved or dropcancelled
 * @param   {Object} data What goes with it
 * @returns {void}
 */
window.dolical.util.broadcast = function(type, data) {
  const channel = window.dolical.util.channel();
  if (channel) {
    channel.postMessage($.extend({type: type}, data || {}));
  }
};

/**
 * Configuration of the calendar page, read once from the data attribute of the frame.
 *
 * @returns {Object}
 */
window.dolical.util.config = function() {
  if (!window.dolical.util.configCache) {
    const raw = $('.dolical-app, .dolical-money, .dolical-sync, .dolical-single, .dolical-setup, .dolical-plan').first().attr('data-config');
    window.dolical.util.configCache = raw ? JSON.parse(raw) : {i18n: {}, urls: {}, users: [], groups: []};
  }
  return window.dolical.util.configCache;
};

/**
 * CSRF token of the page, from the header Dolibarr prints on every page : the card of a proposal has no configuration of
 * DoliCal before the window that plans the interventions brings it.
 *
 * @returns {String}
 */
window.dolical.util.token = function() {
  return $('meta[name="anti-csrf-currenttoken"]').attr('content') || '';
};

/**
 * Translated text of the calendar, with %COUNT% replaced when given.
 *
 * @param   {String} key   Key of config.i18n
 * @param   {Number} count Value of %COUNT%
 * @returns {String}
 */
window.dolical.util.t = function(key, count) {
  const text = window.dolical.util.config().i18n[key] || key;
  return count === undefined ? text : text.replace('%COUNT%', count);
};

/**
 * Escape a text for HTML.
 *
 * @param   {*} value Text
 * @returns {String}
 */
window.dolical.util.esc = function(value) {
  return String(value === null || value === undefined ? '' : value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
};

/**
 * Midnight of the day of a date.
 *
 * @param   {Date} date Date
 * @returns {Date}
 */
window.dolical.util.startOfDay = function(date) {
  return new Date(date.getFullYear(), date.getMonth(), date.getDate());
};

/**
 * Date moved by a number of days, the time of day kept even across a change of summer time.
 *
 * @param   {Date}   date Date
 * @param   {Number} days Days to add, negative to go back
 * @returns {Date}
 */
window.dolical.util.addDays = function(date, days) {
  const result = new Date(date.getTime());
  result.setDate(result.getDate() + days);
  return result;
};

/**
 * Monday of the week of a date.
 *
 * @param   {Date} date Date
 * @returns {Date}
 */
window.dolical.util.startOfWeek = function(date) {
  const day = window.dolical.util.startOfDay(date);
  return window.dolical.util.addDays(day, -((day.getDay() + 6) % 7));
};

/**
 * Whether two dates are the same day.
 *
 * @param   {Date} a First date
 * @param   {Date} b Second date
 * @returns {Boolean}
 */
window.dolical.util.sameDay = function(a, b) {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
};

/**
 * Key of a day, YYYY-MM-DD in local time.
 *
 * @param   {Date} date Date
 * @returns {String}
 */
window.dolical.util.dayKey = function(date) {
  const pad = function(value) {
    return String(value).padStart(2, '0');
  };
  return date.getFullYear() + '-' + pad(date.getMonth() + 1) + '-' + pad(date.getDate());
};

/**
 * Date of a day key, at midnight local time.
 *
 * @param   {String} key YYYY-MM-DD
 * @returns {Date}
 */
window.dolical.util.fromDayKey = function(key) {
  const parts = key.split('-').map(Number);
  return new Date(parts[0], parts[1] - 1, parts[2]);
};

/**
 * ISO number of the week of a date.
 *
 * @param   {Date} date Date
 * @returns {Number}
 */
window.dolical.util.isoWeek = function(date) {
  const target = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
  const day    = target.getUTCDay() || 7;
  target.setUTCDate(target.getUTCDate() + 4 - day);
  const yearStart = new Date(Date.UTC(target.getUTCFullYear(), 0, 1));
  return Math.ceil(((target - yearStart) / 86400000 + 1) / 7);
};

/**
 * Format a date with the locale of the user.
 *
 * @param   {Date}   date    Date
 * @param   {Object} options Options of Intl.DateTimeFormat
 * @returns {String}
 */
window.dolical.util.format = function(date, options) {
  try {
    return new Intl.DateTimeFormat(window.dolical.util.config().locale || undefined, options).format(date);
  } catch (error) {
    return date.toLocaleString();
  }
};

/**
 * Hour and minutes of a date, 09:15.
 *
 * @param   {Date} date Date
 * @returns {String}
 */
window.dolical.util.time = function(date) {
  return window.dolical.util.format(date, {hour: '2-digit', minute: '2-digit'});
};

/**
 * Turn the data-color attributes of a fragment into the CSS variable the styles use.
 *
 * @param   {jQuery|HTMLElement} root Fragment, the whole document by default
 * @returns {void}
 */
window.dolical.util.applyColors = function(root) {
  $(root || document).find('[data-color]').addBack('[data-color]').each(function() {
    const color = this.getAttribute('data-color');
    if (color && /^#[0-9a-f]{3,8}$/i.test(color)) {
      this.style.setProperty('--ra-color', color);
    }
  });
};

/**
 * Copy a text to the clipboard and tell it.
 *
 * @param   {String} text Text to copy
 * @returns {void}
 */
window.dolical.util.copy = function(text) {
  const done = function() {
    window.dolical.util.toast(window.dolical.util.t('copied'));
  };
  // Plain http, or a browser refusing the clipboard API : the old way still works
  const fallback = function() {
    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.className = 'dolical-offscreen';
    document.body.appendChild(area);
    area.select();
    try {
      document.execCommand('copy');
      done();
    } finally {
      document.body.removeChild(area);
    }
  };
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(done, fallback);
    return;
  }
  fallback();
};

/**
 * Short message at the bottom of the screen.
 *
 * @param   {String} message Message
 * @param   {String} type    '' or 'error'
 * @returns {void}
 */
window.dolical.util.toast = function(message, type) {
  const $toast = $('.dolical-toast');
  $toast.text(message).toggleClass('is-error', type === 'error').addClass('is-visible');
  clearTimeout(window.dolical.util.toastTimer);
  window.dolical.util.toastTimer = setTimeout(function() {
    $toast.removeClass('is-visible');
  }, type === 'error' ? 5000 : 2200);
};

/**
 * POST to the event endpoint, with the CSRF token.
 *
 * @param   {Object|FormData} data Fields, action included
 * @returns {jqXHR}
 */
window.dolical.util.post = function(data) {
  const config = window.dolical.util.config();
  if (data instanceof FormData) {
    data.append('token', config.token);
    return $.ajax({url: config.urls.event, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json'});
  }
  return $.ajax({url: config.urls.event, type: 'POST', data: $.extend({token: config.token}, data), dataType: 'json'});
};

/**
 * Error message of a failed request.
 *
 * @param   {jqXHR} xhr Request
 * @returns {String}
 */
window.dolical.util.xhrError = function(xhr) {
  if (xhr && xhr.responseJSON && xhr.responseJSON.error) {
    return xhr.responseJSON.error;
  }
  return window.dolical.util.t('error');
};

/**
 * Read a value saved for this browser, nothing when the storage is not available.
 *
 * @param   {String} key Key
 * @returns {*}
 */
window.dolical.util.load = function(key) {
  try {
    const value = window.localStorage.getItem('dolical.' + key);
    return value ? JSON.parse(value) : null;
  } catch (error) {
    return null;
  }
};

/**
 * Save a value for this browser, silently skipped when the storage is not available.
 *
 * @param   {String} key   Key
 * @param   {*}      value Value
 * @returns {void}
 */
window.dolical.util.save = function(key, value) {
  try {
    window.localStorage.setItem('dolical.' + key, JSON.stringify(value));
  } catch (error) {
    // Private window or blocked storage : the calendar works the same, only forgets
  }
};

/**
 * Ask before an action, in a window of the calendar (core/tpl/dolical_ask_modal.tpl.php) : its title, what it does,
 * the button that does it, red for a deletion. Escape or « Cancel » close it, Enter confirms.
 *
 * @param   {Object}   options {title, text, confirm : label of the button, danger : a deletion, icon : classes,
 *                             choices : [{value, label, checked, dates : {start, end, fullday}}] boxes to tick, their
 *                             dates to be changed when they have some,
 *                             confirmIcon : classes, people : [{name, state, label}] the ones concerned, with their answer,
 *                             alternative : {label, done} another way to do it, cancel : called when it is given up}
 * @param   {Function} done    Called once confirmed, with the values ticked when there are choices ({value, start, end}
 *                             for choices with dates)
 * @returns {void}
 */
window.dolical.util.ask = function(options, done) {
  const $modal = $('#dolical-ask-modal');
  // A page without the window : the question of the browser, rather than nothing
  if (!$modal.length) {
    if (window.confirm(options.text)) {
      done();
    } else if (options.cancel) {
      options.cancel();
    }
    return;
  }
  const danger = !!options.danger;
  $modal.find('.modal-title').text(options.title || '');
  $modal.find('.dolical-confirm__text').text(options.text || '');
  $modal.find('.dolical-confirm__icon').toggleClass('is-safe', !danger).find('i').attr('class', options.icon || (danger ? 'fas fa-trash-alt' : 'fas fa-check'));
  const $confirm = $modal.find('.dolical-ask__confirm');
  $confirm.toggleClass('dolical-btn--destructive', danger).toggleClass('dolical-btn--primary', !danger);
  $confirm.find('i').attr('class', options.confirmIcon || (danger ? 'fas fa-trash-alt' : 'fas fa-check'));
  $confirm.find('span').text(options.confirm || '');
  const $alternative = $modal.find('.dolical-ask__alternative').toggle(!!options.alternative).text(options.alternative ? options.alternative.label : '');

  // The people concerned, with the answer each one gave : as on the card of the event
  const answerIcons = {accepted: 'fas fa-check-circle', tentative: 'fas fa-question-circle', declined: 'fas fa-times-circle', pending: 'far fa-clock'};
  const $people     = $modal.find('.dolical-ask__people').empty().toggle(!!options.people);
  $modal.toggleClass('has-people', !!options.people);
  (options.people || []).forEach(function(person) {
    const $status = $('<span class="dolical-person__status"></span>').addClass('dolical-person__status--' + person.state);
    $status.append($('<i></i>').addClass(answerIcons[person.state] || answerIcons.pending), document.createTextNode(person.label));
    $people.append($('<li></li>').append($('<strong></strong>').text(person.name), $status));
  });

  // Choices to tick : the values ticked go to done(), the button waits for one at least. A choice with dates shows
  // them to be changed : its day and its hours, a change ticks it
  const U        = window.dolical.util;
  const $choices = $modal.find('.dolical-ask__choices').empty().toggle(!!options.choices);
  $modal.toggleClass('has-dates', (options.choices || []).some(function(choice) {
    return !!choice.dates;
  }));
  (options.choices || []).forEach(function(choice) {
    if (!choice.dates) {
      const $choice = $('<label class="dolical-check dolical-ask__choice"><input type="checkbox"><span></span></label>');
      $choice.find('input').val(choice.value).prop('checked', !!choice.checked);
      $choice.find('span').text(choice.label);
      $choices.append($choice);
      return;
    }
    const dates   = choice.dates;
    const $choice = $('<div class="dolical-ask__choice dolical-ask__choice--dates">'
      + '<input type="checkbox">'
      + '<span class="dolical-ask__weekday"></span>'
      + '<input type="date" class="dolical-ask__day">'
      + (dates.fullday ? '' : '<input type="time" class="dolical-ask__from" step="300"><span class="dolical-ask__dash">–</span><input type="time" class="dolical-ask__to" step="300">')
      + '</div>');
    $choice.find('input[type="checkbox"]').val(choice.value).prop('checked', !!choice.checked).attr('aria-label', choice.label);
    $choice.find('.dolical-ask__day').val(dates.start.slice(0, 10));
    $choice.find('.dolical-ask__from').val(dates.start.slice(11, 16));
    $choice.find('.dolical-ask__to').val(dates.end.slice(11, 16));
    // Days between its start and its end, kept when its day changes
    $choice.attr('data-span', Math.round((new Date(dates.end.slice(0, 10) + 'T12:00:00') - new Date(dates.start.slice(0, 10) + 'T12:00:00')) / 86400000));
    $choice.attr('data-fullday', dates.fullday ? 1 : 0);
    $choices.append($choice);
  });

  // Dates of a choice as they are typed : null when they are not dates
  const datesOf = function($choice) {
    const day = $choice.find('.dolical-ask__day').val();
    if (!day) {
      return null;
    }
    const endDay = new Date(day + 'T12:00:00');
    endDay.setDate(endDay.getDate() + (parseInt($choice.attr('data-span'), 10) || 0));
    const endKey = endDay.getFullYear() + '-' + String(endDay.getMonth() + 1).padStart(2, '0') + '-' + String(endDay.getDate()).padStart(2, '0');
    const start  = new Date(day + 'T' + ($choice.attr('data-fullday') === '1' ? '00:00:00' : ($choice.find('.dolical-ask__from').val() || '') + ':00'));
    const end    = new Date(endKey + 'T' + ($choice.attr('data-fullday') === '1' ? '23:59:59' : ($choice.find('.dolical-ask__to').val() || '') + ':00'));
    // Hours : the end after the start ; a whole day may end the day it starts
    return isNaN(start) || isNaN(end) || end < start || (end.getTime() === start.getTime() && $choice.attr('data-fullday') !== '1') ? null : {start: start, end: end};
  };
  const update = function() {
    let valid = true;
    $choices.find('.dolical-ask__choice--dates').each(function() {
      const $choice = $(this);
      const dates   = datesOf($choice);
      const day     = $choice.find('.dolical-ask__day').val();
      $choice.find('.dolical-ask__weekday').text(day ? U.format(new Date(day + 'T12:00:00'), {weekday: 'short'}) : '');
      $choice.toggleClass('is-invalid', dates === null);
      if (dates === null && $choice.find('input[type="checkbox"]').is(':checked')) {
        valid = false;
      }
    });
    $confirm.prop('disabled', !!options.choices && (!valid || !$choices.find('input[type="checkbox"]:checked').length));
  };
  $choices.off('change input').on('change input', function(event) {
    // A date changed : it is one kept
    if (!$(event.target).is('[type="checkbox"]')) {
      $(event.target).closest('.dolical-ask__choice').find('input[type="checkbox"]').prop('checked', true);
    }
    update();
  });
  update();

  const close = function() {
    $modal.removeClass('modal-active');
    $(document).off('keydown.dolicalask');
  };
  $confirm.off('click').on('click', function() {
    // The values ticked ; with their dates, as dates, when the choices have some
    const values = options.choices ? $choices.find('input[type="checkbox"]:checked').map(function() {
      const $choice = $(this).closest('.dolical-ask__choice');
      return $choice.hasClass('dolical-ask__choice--dates') ? $.extend({value: $(this).val()}, datesOf($choice)) : $(this).val();
    }).get() : undefined;
    close();
    done(values);
  });
  $alternative.off('click').on('click', function() {
    close();
    options.alternative.done();
  });
  const giveUp = function() {
    close();
    if (options.cancel) {
      options.cancel();
    }
  };
  $modal.find('.modal-close').off('click.dolicalask').on('click.dolicalask', giveUp);
  $(document).off('keydown.dolicalask').on('keydown.dolicalask', function(event) {
    if (event.key === 'Escape') {
      event.stopPropagation();
      giveUp();
    }
  });
  $modal.addClass('modal-active');
  setTimeout(function() {
    $confirm.trigger('focus');
  }, 50);
};

/**
 * The date of an event changes while people answered, or were invited, for the other one : who they are, and whether to
 * send them the new date so that they accept or decline again.
 *
 * @param   {Array}    guests People, as the server gives them : [{name, state, label, reachable}]
 * @param   {Function} done   Called with true to send them the new date, false to change it without telling them
 * @param   {Function} cancel Called when the change is given up
 * @returns {void}
 */
window.dolical.util.askGuests = function(guests, done, cancel) {
  const U         = window.dolical.util;
  const reachable = guests.some(function(guest) {
    return guest.reachable;
  });
  const answered  = guests.some(function(guest) {
    return guest.state !== 'pending';
  });
  const options   = {
    title: U.t(answered ? 'moveGuestsTitle' : 'moveGuestsTitleSent'),
    text: U.t(answered ? 'moveGuestsText' : 'moveGuestsTextSent'),
    icon: 'fas fa-exclamation-triangle',
    people: guests,
    confirm: U.t('moveGuestsSend'),
    confirmIcon: 'far fa-envelope',
    alternative: {label: U.t('moveGuestsSilent'), done: function() {
      done(false);
    }},
    cancel: cancel
  };
  // Nobody to write to : only told
  if (!reachable) {
    $.extend(options, {text: U.t('moveGuestsNoEmail'), confirm: U.t('moveGuestsAnyway'), confirmIcon: '', alternative: null});
  }
  U.ask(options, function() {
    done(reachable);
  });
};

/**
 * Ask which dates of a series a change or a deletion is for.
 *
 * @param   {String}   kind     'edit' or 'delete'
 * @param   {Boolean}  allowOne Whether « this event » is offered : a new rule is never for one date only
 * @param   {Function} done     Called with 'one', 'following' or 'all' once confirmed
 * @returns {void}
 */
window.dolical.util.chooseScope = function(kind, allowOne, done) {
  const $modal = $('#dolical-scope-modal');
  const $title = $modal.find('.dolical-scope__title');
  $title.text($title.attr('data-' + kind) || '');
  $modal.find('.dolical-scope__choice[data-scope="one"]').toggle(allowOne);
  $modal.find('input[name="dolical_scope"][value="' + (allowOne ? 'one' : 'following') + '"]').prop('checked', true);
  $modal.find('.dolical-scope__confirm').off('click').on('click', function() {
    $modal.removeClass('modal-active');
    done($modal.find('input[name="dolical_scope"]:checked').val());
  });
  $modal.addClass('modal-active');
};
