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
 * \file    js/modules/searchlist.js
 * \ingroup dolical
 * \brief   List of the events that match the search field of the calendar (setting DOLICAL_SEARCH_LIST), under the
 *          field : the ones of the agendas shown, then the ones of the other agendas the user may display. A click goes
 *          to the event (calendar.gotoEvent()). The field still filters the period shown, as it always did.
 */

'use strict';

window.dolical.searchlist = {};

/**
 * Events found by the last search, by group, and the row the keyboard is on.
 *
 * @type {Object}
 */
window.dolical.searchlist.found = {groups: null, text: '', signature: '', active: -1};

/**
 * Init : only on the page of the calendar, and when the setting is on.
 *
 * @returns {void}
 */
window.dolical.searchlist.init = function() {
  if (!$('.dolical-app').length || !window.dolical.util.config().searchList || !$('.dolical-searchlist').length) {
    return;
  }
  window.dolical.searchlist.event();
};

/**
 * List events.
 *
 * @returns {void}
 */
window.dolical.searchlist.event = function() {
  const S      = window.dolical.searchlist;
  const filter = '.dolical-filter[data-filter="search"]';

  $(document).on('input', filter, S.type);
  $(document).on('keydown', filter, S.key);
  $(document).on('focus', filter, S.reopen);
  // The focus goes to something outside the field and its list : the list closes
  $(document).on('focusout', '.dolical-toolbar__search', function(event) {
    if (event.relatedTarget && !$(event.relatedTarget).closest('.dolical-toolbar__search').length) {
      S.close();
    }
  });
  $(document).on('click', '.dolical-searchlist [data-row]', S.pick);
  // A click elsewhere closes the list, a click in the field does not
  $(document).on('mousedown', function(event) {
    if (!$(event.target).closest('.dolical-toolbar__search').length) {
      S.close();
    }
  });
};

/**
 * What the list depends on besides the text : the agendas shown and the filters of the side bar.
 *
 * @returns {String}
 */
window.dolical.searchlist.signature = function() {
  const state = window.dolical.calendar.state;
  return JSON.stringify([state.users, state.filters.hideauto ? 1 : 0, state.filters.hiderelaunches ? 1 : 0, state.filters.status, state.filters.types]);
};

/**
 * Text of the search field.
 *
 * @returns {String}
 */
window.dolical.searchlist.text = function() {
  return $('.dolical-filter[data-filter="search"]').val().trim();
};

/**
 * The text of the field changed : search once the typing pauses.
 *
 * @returns {void}
 */
window.dolical.searchlist.type = function() {
  const S = window.dolical.searchlist;
  clearTimeout(S.timer);
  if (S.xhr) {
    S.xhr.abort();
  }
  if (S.text().length < 2) {
    S.found = {groups: null, text: '', signature: '', active: -1};
    S.close();
    return;
  }
  S.timer = setTimeout(function() {
    S.search(false);
  }, 300);
};

/**
 * Ask for the events that match, with the filters and the agendas of the calendar.
 *
 * @returns {void}
 */
window.dolical.searchlist.search = function(whole) {
  const S      = window.dolical.searchlist;
  const U      = window.dolical.util;
  const state  = window.dolical.calendar.state;
  const text   = S.text();
  const sign   = S.signature();

  if (text.length < 2) {
    return;
  }
  if (whole) {
    // The list stays, its button tells it is running
    $('.dolical-searchlist__wide').addClass('is-running').html('<i class="fas fa-circle-notch fa-spin"></i> ' + U.esc(U.t('searchWideRun')));
  } else {
    S.show('<div class="dolical-searchlist__empty"><i class="fas fa-circle-notch fa-spin"></i> ' + U.esc(U.t('searchLoading')) + '</div>');
  }
  S.xhr = $.getJSON(U.config().urls.eventSearch, {
    search: text,
    users: state.users.join(','),
    hideauto: state.filters.hideauto ? 1 : 0,
    hiderelaunches: state.filters.hiderelaunches ? 1 : 0,
    status: state.filters.status,
    types: state.filters.types,
    scope: whole ? 'all' : 'window'
  }).done(function(response) {
    if (!response || !response.success) {
      S.close();
      U.toast(U.t('loadError'), 'error');
      return;
    }
    // Escape, a click elsewhere or another text came meanwhile : the answer is kept for later, not shown
    S.found = {groups: response.groups, text: text, signature: sign, active: -1, whole: !!whole};
    if (S.text() === text && $(document.activeElement).closest('.dolical-toolbar__search').length) {
      S.draw();
    } else {
      S.close();
    }
  }).fail(function(xhr, status) {
    if (status !== 'abort') {
      S.close();
      U.toast(U.t('loadError'), 'error');
    }
  });
};

/**
 * Rows of the list, in the order they are drawn.
 *
 * @returns {Object[]} [{group, event}]
 */
window.dolical.searchlist.rows = function() {
  const S      = window.dolical.searchlist;
  const groups = window.dolical.searchlist.found.groups || {};
  const rows   = [];
  ['shown', 'others'].forEach(function(name) {
    ((groups[name] || {}).events || []).forEach(function(event) {
      rows.push({group: name, event: event});
    });
  });
  if (S.canExtend()) {
    rows.push({group: 'wide', wide: true});
  }
  return rows;
};

/**
 * Whether searching all dates could give more : a group is not full and has no more in the window.
 *
 * @returns {Boolean}
 */
window.dolical.searchlist.canExtend = function() {
  const groups = window.dolical.searchlist.found.groups || {};
  return !!((groups.shown || {}).extend || (groups.others || {}).extend);
};

/**
 * Draw the list of what was found.
 *
 * @returns {void}
 */
window.dolical.searchlist.draw = function() {
  const S      = window.dolical.searchlist;
  const U      = window.dolical.util;
  const C      = window.dolical.calendar;
  const groups = S.found.groups || {};
  let index    = 0;
  let html     = '';

  ['shown', 'others'].forEach(function(name) {
    const group = groups[name] || {events: [], more: false};
    if (!group.events.length) {
      return;
    }
    html += '<div class="dolical-searchlist__group">' + U.esc(U.t(name === 'shown' ? 'searchShown' : 'searchOthers')) + '</div>';
    group.events.forEach(function(event) {
      const start  = new Date(event.start * 1000);
      const when   = U.format(start, {weekday: 'short', day: 'numeric', month: 'short', year: 'numeric'}) + ' · ' + (event.allDay ? U.t('allDay') : U.time(start));
      const people = event.agendas.map(function(agenda) {
        const person = C.usersById[agenda.id];
        return '<span class="dolical-searchlist__agenda"><span class="ra-dot" style="--ra-color:' + (person ? person.color : '#94a3b8') + '"></span>' + U.esc(agenda.name) + '</span>';
      }).join('');
      html += '<button type="button" role="option" class="dolical-searchlist__row' + (event.past ? ' is-past' : '') + '" tabindex="-1" id="dolical-searchlist-row-' + index + '" data-row="' + index + '">'
        + '<span class="dolical-searchlist__when">' + U.esc(when) + '</span>'
        + '<span class="dolical-searchlist__label"><i class="' + U.esc(event.typeIcon) + '"></i>' + U.esc(event.label || U.t('untitled')) + '</span>'
        + (event.socName ? '<span class="dolical-searchlist__sub">' + U.esc(event.socName) + '</span>' : '')
        + (people ? '<span class="dolical-searchlist__agendas">' + people + '</span>' : '')
        + '</button>';
      index++;
    });
    if (group.more) {
      html += '<div class="dolical-searchlist__more">' + U.esc(U.t('searchMore')) + '</div>';
    }
  });

  if (!index) {
    html = '<div class="dolical-searchlist__empty">' + U.esc(U.t('searchNone')) + '</div>';
  }
  if (S.canExtend()) {
    html += '<button type="button" role="option" tabindex="-1" class="dolical-searchlist__wide" id="dolical-searchlist-row-' + index + '" data-row="' + index + '">'
      + '<i class="fas fa-history"></i> ' + U.esc(U.t('searchWide')) + '</button>';
  }
  S.show(html);
};

/**
 * Put content in the list and open it.
 *
 * @param   {String} html Content
 * @returns {void}
 */
window.dolical.searchlist.show = function(html) {
  $('.dolical-searchlist').html(html).prop('hidden', false).attr('aria-label', window.dolical.util.t('searchRelated'));
  $('.dolical-filter[data-filter="search"]').attr('aria-expanded', 'true');
  window.dolical.searchlist.fit();
};

/**
 * Keep the list inside the calendar and the screen : anchored to the right of the field, pushed back to the right when
 * the field is too far to the left for its width (the toolbar wrapped), and no taller than what is left under it.
 *
 * @returns {void}
 */
window.dolical.searchlist.fit = function() {
  const box = $('.dolical-searchlist')[0];
  const main = document.querySelector('.dolical-main');
  if (!box || !main) {
    return;
  }
  box.style.left = '';
  box.style.right = '';
  box.style.maxHeight = '';
  const room = main.getBoundingClientRect();
  const field = box.offsetParent.getBoundingClientRect();
  const margin = 8;
  const at = box.getBoundingClientRect();
  if (at.left < room.left + margin) {
    // From the left edge of the calendar, without going past its right edge
    box.style.right = 'auto';
    box.style.left = (room.left + margin - field.left) + 'px';
    box.style.width = Math.min(at.width, room.width - 2 * margin) + 'px';
  } else {
    box.style.width = '';
  }
  const bottom = Math.min(room.bottom, window.innerHeight) - margin;
  box.style.maxHeight = Math.max(120, bottom - box.getBoundingClientRect().top) + 'px';
};

/**
 * Close the list.
 *
 * @returns {void}
 */
window.dolical.searchlist.close = function() {
  const S = window.dolical.searchlist;
  // What is still on its way (a search waiting for the typing to pause, an answer) is not wanted any more
  clearTimeout(S.timer);
  if (S.xhr) {
    S.xhr.abort();
  }
  $('.dolical-searchlist').prop('hidden', true);
  $('.dolical-filter[data-filter="search"]').attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
  window.dolical.searchlist.found.active = -1;
};

/**
 * The field gets the focus again with what was found for its text : open the list again.
 *
 * @returns {void}
 */
window.dolical.searchlist.reopen = function() {
  const S = window.dolical.searchlist;
  if (S.found.groups && S.found.text === S.text() && S.found.signature === S.signature()) {
    S.draw();
  }
};

/**
 * Keys of the field : up and down move over the rows, Enter goes to the one chosen, Escape closes the list.
 *
 * @param   {KeyboardEvent} event Key
 * @returns {void}
 */
window.dolical.searchlist.key = function(event) {
  const S    = window.dolical.searchlist;
  const open = !$('.dolical-searchlist').prop('hidden');
  const rows = S.rows();

  if (event.key === 'Escape' && open) {
    // A field of type search empties itself on Escape : only the list closes
    event.preventDefault();
    S.close();
    return;
  }
  if (!open && event.key === 'ArrowDown') {
    event.preventDefault();
    S.reopen();
    return;
  }
  if (!open || !rows.length) {
    return;
  }
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault();
    const step = event.key === 'ArrowDown' ? 1 : -1;
    S.found.active = S.found.active === -1 ? (step === 1 ? 0 : rows.length - 1) : (S.found.active + step + rows.length) % rows.length;
    $('.dolical-searchlist [data-row]').removeClass('is-active').attr('aria-selected', 'false');
    const $row = $('#dolical-searchlist-row-' + S.found.active).addClass('is-active').attr('aria-selected', 'true');
    $('.dolical-filter[data-filter="search"]').attr('aria-activedescendant', $row.attr('id'));
    if ($row.length) {
      $row[0].scrollIntoView({block: 'nearest'});
    }
  } else if (event.key === 'Enter' && S.found.active !== -1) {
    event.preventDefault();
    S.go(rows[S.found.active]);
  }
};

/**
 * A row was clicked.
 *
 * @returns {void}
 */
window.dolical.searchlist.pick = function() {
  const S    = window.dolical.searchlist;
  const rows = S.rows();
  const row  = rows[parseInt($(this).attr('data-row'), 10)];
  if (row) {
    S.go(row);
  }
};

/**
 * Go to an event of the list : its date in the current view, the other events faded, its card open. An event of an
 * agenda that is not shown goes through the same way : the note and its button.
 *
 * @param   {Object} row Row of the list : an event, or the button that searches all dates
 * @returns {void}
 */
window.dolical.searchlist.go = function(row) {
  const event = row.event;
  if (row.wide) {
    // The same search over all dates, the list stays open
    window.dolical.searchlist.search(true);
    return;
  }
  window.dolical.searchlist.close();
  window.dolical.calendar.gotoEvent({
    id: event.id,
    start: event.start,
    hasTime: !event.allDay,
    agendas: event.agendas,
    elsewhere: event.elsewhere
  }, {card: true, highlight: true});
};
