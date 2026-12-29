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
 * \file    js/modules/calendar.js
 * \ingroup dolical
 * \brief   Calendar of DoliCal : the native events of the selected people drawn by day (one column per
 *          person), week, team (one row per person), month and list, with drag and drop to move them in time
 *          or from a person to another. While something is dragged, the calendar scrolls near its top and its bottom
 *          and turns its pages from its sides.
 */

'use strict';

window.dolical.calendar = {};

/**
 * Height of an hour in the day and week grids, in pixels.
 *
 * @type {Number}
 */
window.dolical.calendar.HOUR_HEIGHT = 48;

/**
 * Step of the drag and drop in the grids, in minutes.
 *
 * @type {Number}
 */
window.dolical.calendar.SNAP = 15;

/**
 * How long a finger stays on an event before it may move it, in milliseconds : a shorter press is a tap or a scroll.
 *
 * @type {Number}
 */
window.dolical.calendar.HOLD_DELAY = 450;

/**
 * State of the calendar : view, displayed day, people, filters and loaded events.
 *
 * @type {Object|null}
 */
window.dolical.calendar.state = null;

/**
 * Calendar init : only on the page of the calendar.
 *
 * @returns {void}
 */
window.dolical.calendar.init = function() {
  if (!$('.dolical-app').length) {
    return;
  }

  const U      = window.dolical.util;
  const C      = window.dolical.calendar;
  const config = U.config();
  const saved  = U.load(C.stateKey()) || {};
  const known  = config.users.map(function(person) {
    return person.id;
  });

  let users = (saved.users || []).filter(function(id) {
    return known.indexOf(id) !== -1;
  });
  if (!users.length || !config.canReadAll) {
    users = [config.currentUser];
  }

  let view = saved.view || config.defaultView;
  if (['day', 'week', 'team', 'month', 'list'].indexOf(view) === -1) {
    view = 'week';
  }
  // A phone has no room for seven columns
  if (window.innerWidth < 768 && (view === 'week' || view === 'team')) {
    view = 'list';
  }

  // A shared link chooses the people and the view : ?users=1,95&view=team. Inside the page of another module, the
  // address is the one of that page : the module chooses them (dolical_print_calendar())
  let asked = {users: [], view: ''};
  if (config.embedded) {
    asked = {users: config.embed.users || [], view: config.embed.view || ''};
  } else {
    const query = new URLSearchParams(window.location.search);
    asked = {users: (query.get('users') || '').split(',').map(Number), view: query.get('view')};
  }
  const wanted = asked.users.filter(function(id) {
    return known.indexOf(id) !== -1;
  });
  if (wanted.length && config.canReadAll) {
    users = wanted;
  }
  if (['day', 'week', 'team', 'month', 'list'].indexOf(asked.view) !== -1) {
    view = asked.view;
  }

  // Opened from a mail (dolical_print_calendar()) : on the nearest date written in it, or the one asked, in a view of
  // hours where its dates show, its hour in sight
  const mailDates = C.mailDates();
  let anchor      = U.startOfDay(new Date());
  let scrollTop   = null;
  if (mailDates.length) {
    const target  = mailDates[config.mail.asked] || mailDates[0];
    const nearest = new Date(target.start * 1000);
    anchor = U.startOfDay(nearest);
    if (view !== 'day' && view !== 'week') {
      view = window.innerWidth < 768 ? 'day' : 'week';
    }
    if (target.hasTime) {
      scrollTop = Math.max(0, (nearest.getHours() - 2) * C.HOUR_HEIGHT - 12);
    }
  }

  const savedFilters = saved.filters || {};
  C.state = {
    view: view,
    anchor: anchor,
    minicalMonth: null,
    users: users,
    filters: {
      hideauto: savedFilters.hideauto !== undefined ? savedFilters.hideauto : config.hideAuto,
      // Kept by the server, not by the browser : the phone of the person follows the same choice
      hiderelaunches: config.hideRelaunches ? 1 : 0,
      status: savedFilters.status || 'all',
      types: savedFilters.types || '',
      search: ''
    },
    events: [],
    xhr: null,
    scrollTop: scrollTop,
    // The event the calendar went to (gotoEvent()) : waiting for its events, highlighted, and the note that tells why it
    // is not in sight
    pending: null,
    focus: null,
    note: null
  };
  C.usersById = {};
  config.users.forEach(function(person) {
    C.usersById[person.id] = person;
  });

  C.syncSidebar();
  U.applyColors($('.dolical-sidebar'));
  C.fitHeight();
  C.event();
  if (config.focus) {
    // Opened on an event (dolicalindex.php?event=) : its date, its card once its events are there
    C.gotoEvent(config.focus, config.focus.options);
  } else {
    C.render();
    C.load();
  }

  // An event that cannot be found has no date : the card tries it, as it always did
  if (config.openEvent > 0 && !config.focus) {
    window.dolical.eventcard.open(config.openEvent, null);
  }
  if (config.openCreate && config.canCreate) {
    window.dolical.eventform.open(config.createParams);
  }

  // The agenda of a team changes while it is open : refresh it quietly
  setInterval(function() {
    if (document.visibilityState === 'visible' && !C.drag && !C.select && !$('#dolical-event-modal, #dolical-ask-modal').hasClass('modal-active')) {
      C.load(true);
    }
  }, 120000);
};

/**
 * Calendar events.
 *
 * @returns {void}
 */
window.dolical.calendar.event = function() {
  const C = window.dolical.calendar;

  $(document).on('click', '.dolical-toolbar [data-nav]', C.navigate);
  $(document).on('click', '.dolical-toolbar [data-view]', C.changeView);
  $(document).on('click', '.dolical-sidebar-toggle', C.toggleSidebar);
  $(document).on('click', '.dolical-app [data-action="create"]', C.createFromButton);

  $(document).on('change', '.dolical-picker__check', C.pickFromList);
  $(document).on('input', '.dolical-picker__search', C.searchPeople);
  $(document).on('click', '.dolical-picker [data-pick]', C.pickShortcut);
  $(document).on('change', '.dolical-picker__group', C.pickGroup);
  // The sticky side bar is a layer of its own, under the calendar : the colors open from the page itself
  $('.dolical-colorpop').appendTo(document.body);
  $(document).on('click', '.dolical-picker__paint', C.openColors);
  $(document).on('click', '.dolical-colorpop__swatch', function() {
    C.saveColor(this.getAttribute('data-pick-color'));
  });
  $(document).on('change', '.dolical-colorpop__input', function() {
    C.saveColor(this.value);
  });
  $(document).on('click', '.dolical-colorpop__reset', function() {
    C.saveColor('');
  });
  // The colors close on a click beside them, on Escape and when the list scrolls away
  $(document).on('click', function(event) {
    if (!$(event.target).closest('.dolical-colorpop, .dolical-picker__paint').length) {
      C.closeColors();
    }
  });
  $(document).on('keydown', function(event) {
    if (event.key === 'Escape') {
      C.closeColors();
    }
  });
  $('.dolical-picker__list').on('scroll', C.closeColors);
  $('.dolical-sidebar__scroll').on('scroll', function() {
    C.closeColors();
    $(this).toggleClass('is-scrolled', this.scrollTop > 0);
  });
  $(document).on('change', '.dolical-filter', C.changeFilter);
  $(document).on('input', '.dolical-filter[data-filter="search"]', C.changeSearch);

  $(document).on('click', '.dolical-minical [data-minical-day]', C.minicalPick);
  $(document).on('click', '.dolical-minical [data-minical-nav]', C.minicalNavigate);

  // The highlight of an event ends at the next click in the calendar, whatever that click does (gotoEvent())
  document.querySelector('.dolical-calendar').addEventListener('click', C.endFocus, true);
  $(document).on('click', '.dolical-gotonote [data-goto-show]', C.showGotoAgenda);
  $(document).on('click', '.dolical-gotonote [data-goto-close]', C.hideNote);
  $(document).on('click', '.dolical-calendar [data-goto]', C.gotoDay);
  $(document).on('click', '.dolical-calendar .dolical-event', C.clickEvent);
  // A date of the mail the calendar is opened from, above the calendar or in its grid
  $(document).on('click', '.dolical-maildates [data-maildate], .dolical-calendar [data-maildate]', C.planMailDate);
  $(document).on('click', '.dolical-calendar .ra-tg__col, .dolical-calendar .ra-tg__allday-col, .dolical-calendar .ra-month__cell, .dolical-calendar .ra-team__cell', C.clickEmpty);
  $(document).on('pointerdown', '.dolical-calendar .dolical-event.is-editable', C.dragStart);
  $(document).on('pointerdown', '.dolical-calendar .ra-tg__col, .dolical-calendar .ra-tg__allday-col, .dolical-calendar .ra-month__cell', C.selectStart);
  // A finger held on an event moves it : the page must not scroll under it, and lifting it must not end in a click.
  // Listeners that may cancel (passive: false), on the document as the browser asks them before the gesture starts.
  document.addEventListener('touchmove', function(event) {
    if (C.drag && C.drag.held && event.cancelable) {
      event.preventDefault();
    }
  }, {passive: false});
  document.addEventListener('touchend', function(event) {
    if (C.touchUsed && event.cancelable) {
      event.preventDefault();
    }
    C.touchUsed = false;
  }, {passive: false});

  $(document).on('keydown', C.keyboard);
  // Inside the page of another module, the keys belong to that page until the calendar is used (util.keysForCalendar)
  if (window.dolical.util.config().embedded) {
    $(document).on('pointerdown', function(event) {
      window.dolical.util.calendarInUse = $(event.target).closest('.dolical-app, .dolical-popover, .dolical-modal, .dolical-contextmenu').length > 0;
    });
  }
  $(document).on('dolical:changed', function(event, id) {
    C.load();
    // The other windows of the browser are told : another calendar reloads, the page of a module follows
    window.dolical.util.broadcast('changed', {id: id || 0});
  });
  // A change made in another window reloads this calendar, unless the user is busy in it
  const channel = window.dolical.util.channel();
  if (channel) {
    channel.addEventListener('message', function(message) {
      if (message.data && message.data.type === 'changed' && !C.drag && !C.select && !$('#dolical-event-modal, #dolical-ask-modal').hasClass('modal-active')) {
        C.load(true);
      }
    });
  }

  // An element dragged from the page or from another window (calendar.DROP_TYPE)
  const dropCells = '.dolical-calendar .ra-tg__col, .dolical-calendar .ra-tg__allday-col, .dolical-calendar .ra-month__cell, .dolical-calendar .ra-team__cell';
  $(document).on('dragover', dropCells, C.dropOver);
  $(document).on('dragleave', dropCells, C.dropLeave);
  $(document).on('drop', dropCells, C.drop);
  // Where it is, even over the heads or the hours : the calendar scrolls and turns its pages under it (calendar.edgeTick())
  $(document).on('dragover', function(event) {
    if (C.carriesDrop(event) && window.dolical.util.config().canCreate) {
      C.edgeFollow(event.originalEvent.clientX, event.originalEvent.clientY, 'drop');
    }
  });
  $(document).on('drop dragend', function() {
    if (C.edge && C.edge.source === 'drop') {
      C.edgeStop();
    }
  });

  let resizeTimer = null;
  $(window).on('resize', function() {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function() {
      C.fitHeight();
      C.render();
    }, 150);
  });
};

/*
 * State and loading
 */

/**
 * Remember the view, the people and the filters for the next visit.
 *
 * @returns {void}
 */
window.dolical.calendar.persist = function() {
  const state = window.dolical.calendar.state;
  window.dolical.util.save(window.dolical.calendar.stateKey(), {
    view: state.view,
    users: state.users,
    filters: {hideauto: state.filters.hideauto, status: state.filters.status, types: state.filters.types}
  });
};

/**
 * Key of the choices kept by the browser : the calendar inside the page of another module keeps its own, the page of
 * DoliCal keeps its choices.
 *
 * @returns {String}
 */
window.dolical.calendar.stateKey = function() {
  return window.dolical.util.config().embedded ? 'embedded.state' : 'state';
};

/**
 * Period displayed by the current view.
 *
 * @returns {{start: Date, end: Date, days: Date[]}}
 */
window.dolical.calendar.range = function() {
  const U      = window.dolical.util;
  const state  = window.dolical.calendar.state;
  const config = U.config();
  let start;
  let length;

  switch (state.view) {
    case 'day':
      start  = U.startOfDay(state.anchor);
      length = 1;
      break;
    case 'month':
      start  = U.startOfWeek(new Date(state.anchor.getFullYear(), state.anchor.getMonth(), 1));
      length = 42;
      break;
    case 'list':
      start  = U.startOfWeek(state.anchor);
      length = 14;
      break;
    default:
      start  = U.startOfWeek(state.anchor);
      length = 7;
  }

  const days = [];
  for (let i = 0; i < length; i++) {
    const day = U.addDays(start, i);
    // Weekends hidden in the grids, never in the day view nor in the list
    if (!config.showWeekends && ['week', 'team', 'month'].indexOf(state.view) !== -1 && (day.getDay() === 0 || day.getDay() === 6)) {
      continue;
    }
    days.push(day);
  }

  return {start: start, end: U.addDays(start, length), days: days};
};

/**
 * Load the events of the period for the selected people, then draw them.
 *
 * @param   {Boolean} quiet Without the loader, for the periodic refresh
 * @returns {void}
 */
window.dolical.calendar.load = function(quiet) {
  const U      = window.dolical.util;
  const C      = window.dolical.calendar;
  const state  = C.state;
  const config = U.config();

  if (state.xhr) {
    state.xhr.abort();
  }
  if (!state.users.length) {
    state.events = [];
    C.render();
    return;
  }

  const range = C.range();
  if (!quiet) {
    $('.dolical-app').addClass('is-loading');
  }

  state.xhr = $.getJSON(config.urls.events, {
    start: Math.floor(range.start.getTime() / 1000),
    end: Math.floor(range.end.getTime() / 1000),
    users: state.users.join(','),
    hideauto: state.filters.hideauto ? 1 : 0,
    hiderelaunches: state.filters.hiderelaunches ? 1 : 0,
    status: state.filters.status,
    types: state.filters.types,
    search: state.filters.search
  }).done(function(response) {
    if (!response || !response.success) {
      C.dropPending();
      U.toast(U.t('loadError'), 'error');
      return;
    }
    state.events = response.events.map(C.normalize);
    C.render();
    if (state.pending) {
      C.settleFocus();
    }
    $(document).trigger('dolical:loaded');
  }).fail(function(xhr, status) {
    if (status !== 'abort') {
      C.dropPending();
      U.toast(U.t('loadError'), 'error');
    }
  }).always(function() {
    $('.dolical-app').removeClass('is-loading');
  });
};

/**
 * Event of the endpoint turned into dates the calendar can work with.
 *
 * @param   {Object} event Event of ajax/events.php
 * @returns {Object}
 */
window.dolical.calendar.normalize = function(event) {
  event.s = new Date(event.start * 1000);
  event.e = new Date(Math.max(event.end, event.start) * 1000);
  // Several days, all day or not, read better as a band than as a column cut in pieces
  event.band = event.allDay || (event.e - event.s) >= 86400000;
  return event;
};

/**
 * Loaded event by its id.
 *
 * @param   {Number} id Id of the event
 * @returns {Object|undefined}
 */
window.dolical.calendar.findEvent = function(id) {
  return window.dolical.calendar.state.events.find(function(event) {
    return event.id === id;
  });
};

/**
 * Whether an event is on a day.
 *
 * @param   {Object} event Event
 * @param   {Date}   day   Midnight of the day
 * @returns {Boolean}
 */
window.dolical.calendar.onDay = function(event, day) {
  const next = window.dolical.util.addDays(day, 1);
  if (event.s.getTime() === event.e.getTime()) {
    return event.s >= day && event.s < next;
  }
  return event.s < next && event.e > day;
};

/**
 * Events of a day, for one person or for all the selected people, the bands first then by hour.
 *
 * @param   {Date}   day    Midnight of the day
 * @param   {Number} userId Person, 0 for everyone selected
 * @returns {Object[]}
 */
window.dolical.calendar.eventsOf = function(day, userId) {
  const C = window.dolical.calendar;
  return C.state.events.filter(function(event) {
    return C.onDay(event, day) && (!userId || event.userIds.indexOf(userId) !== -1);
  }).sort(function(a, b) {
    return (b.band - a.band) || (a.s - b.s) || (a.id - b.id);
  });
};

/**
 * Color of an event : the person of the column, else the first selected person taking part, the owner first.
 *
 * @param   {Object} event  Event
 * @param   {Number} userId Person of the column, 0 when the column is not one person
 * @returns {String}
 */
window.dolical.calendar.colorOf = function(event, userId) {
  const C = window.dolical.calendar;
  if (userId && C.usersById[userId]) {
    return C.usersById[userId].color;
  }
  const people = [event.ownerId].concat(event.userIds);
  for (let i = 0; i < people.length; i++) {
    if (C.state.users.indexOf(people[i]) !== -1 && C.usersById[people[i]]) {
      return C.usersById[people[i]].color;
    }
  }
  return '#63acc9';
};

/*
 * Rendering
 */

/**
 * Draw the toolbar, the mini calendar and the current view.
 *
 * @returns {void}
 */
window.dolical.calendar.render = function() {
  const C = window.dolical.calendar;
  if (!C.state) {
    return;
  }

  const $calendar = $('.dolical-calendar');
  const $scroll   = $calendar.find('.ra-tg__scroll');
  if ($scroll.length) {
    C.state.scrollTop = $scroll.scrollTop();
  }
  if (C.drag && C.drag.active) {
    C.dragKeep();
  }

  // A change of period, view or people ends what went with the event the calendar went to
  const signature = C.signature();
  if (C.state.focus && C.state.focus.signature !== signature) {
    C.endFocus();
  }
  if (C.state.note && C.state.note.signature !== signature) {
    C.hideNote();
  }

  C.renderToolbar();
  C.renderMinical();
  C.markMailDates();

  if (!C.state.users.length) {
    $calendar.html('<div class="ra-empty"><i class="far fa-user-circle"></i><span>' + window.dolical.util.esc(window.dolical.util.t('noPeople')) + '</span></div>');
    return;
  }

  switch (C.state.view) {
    case 'day':
      C.renderDay($calendar);
      break;
    case 'team':
      C.renderTeam($calendar);
      break;
    case 'month':
      C.renderMonth($calendar);
      break;
    case 'list':
      C.renderList($calendar);
      break;
    default:
      C.renderWeek($calendar);
  }

  C.markFocus();

  // Drawn again while an event is dragged, a page turned (edgeTurn()) or its events loaded : it follows the pointer
  if (C.drag && C.drag.active) {
    C.dragRedrawn();
  }
};

/**
 * Title of the period and selected view.
 *
 * @returns {void}
 */
window.dolical.calendar.renderToolbar = function() {
  const U     = window.dolical.util;
  const C     = window.dolical.calendar;
  const state = C.state;
  const range = C.range();
  let title;

  if (state.view === 'day') {
    title = U.format(state.anchor, {weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'});
  } else if (state.view === 'month') {
    title = U.format(state.anchor, {month: 'long', year: 'numeric'});
  } else {
    const last = U.addDays(range.end, -1);
    title = U.format(range.start, {day: 'numeric', month: 'short'}) + ' – ' + U.format(last, {day: 'numeric', month: 'short', year: 'numeric'});
    if (state.view !== 'list') {
      title += ' · ' + U.t('week') + ' ' + U.isoWeek(range.start);
    }
  }

  // Capital on the first letter only : "Octobre 2026", but "26 oct. – 1 nov."
  $('.dolical-toolbar__period').text(title.charAt(0).toUpperCase() + title.slice(1));
  $('.dolical-toolbar [data-view]').each(function() {
    $(this).toggleClass('dolical-btn--on', $(this).attr('data-view') === state.view);
  });
  $('.dolical-picker__count').text(state.users.length);
};

/**
 * Mini calendar of the side bar, the displayed period highlighted.
 *
 * @returns {void}
 */
window.dolical.calendar.renderMinical = function() {
  const U     = window.dolical.util;
  const C     = window.dolical.calendar;
  const state = C.state;
  const month = state.minicalMonth || new Date(state.anchor.getFullYear(), state.anchor.getMonth(), 1);
  const first = U.startOfWeek(month);
  const range = C.range();
  const today = U.startOfDay(new Date());

  let html = '<div class="ra-minical__head">';
  html += '<button type="button" class="dolical-icon-btn" data-minical-nav="-1"><i class="fas fa-chevron-left"></i></button>';
  html += '<span class="ra-minical__title">' + U.esc(U.format(month, {month: 'long', year: 'numeric'})) + '</span>';
  html += '<button type="button" class="dolical-icon-btn" data-minical-nav="1"><i class="fas fa-chevron-right"></i></button>';
  html += '</div><div class="ra-minical__grid">';
  for (let i = 0; i < 7; i++) {
    html += '<span class="ra-minical__dow">' + U.esc(U.format(U.addDays(first, i), {weekday: 'narrow'})) + '</span>';
  }
  for (let i = 0; i < 42; i++) {
    const day     = U.addDays(first, i);
    const classes = ['ra-minical__day'];
    if (day.getMonth() !== month.getMonth()) {
      classes.push('is-outside');
    }
    if (U.sameDay(day, today)) {
      classes.push('is-today');
    }
    if (day >= range.start && day < range.end && state.view !== 'month') {
      classes.push('is-selected');
    }
    html += '<button type="button" class="' + classes.join(' ') + '" data-minical-day="' + U.dayKey(day) + '">' + day.getDate() + '</button>';
  }
  html += '</div>';

  $('.dolical-minical').html(html);
};

/**
 * Head of a column of the grids : day of the week and number, a link to the day.
 *
 * @param   {Date} day Day
 * @returns {String}
 */
window.dolical.calendar.dayHead = function(day) {
  const U = window.dolical.util;
  return '<button type="button" class="ra-dayhead" data-goto="' + U.dayKey(day) + '">'
    + '<span class="ra-dayhead__dow">' + U.esc(U.format(day, {weekday: 'short'})) + '</span>'
    + '<span class="ra-dayhead__num">' + day.getDate() + '</span></button>';
};

/**
 * Head of a column of a person, or of a team agenda (negative key) : its avatar shows a group.
 *
 * @param   {Number} userId Person, or key of a team agenda
 * @returns {String}
 */
window.dolical.calendar.personHead = function(userId) {
  const U      = window.dolical.util;
  const person = window.dolical.calendar.usersById[userId] || {name: '#' + userId, initials: '?', color: '#94a3b8'};
  const avatar = person.team ? '<i class="fas fa-users"></i>' : U.esc(person.initials);
  return '<span class="ra-personhead' + (person.team ? ' is-team' : '') + '"><span class="dolical-avatar dolical-avatar--small" style="--ra-color:' + person.color + '">' + avatar + '</span>'
    + '<span class="ra-personhead__name">' + U.esc(person.name) + '</span></span>';
};

/**
 * Week view : the seven days side by side, every selected person in the same grid.
 *
 * @param   {jQuery} $calendar Container
 * @returns {void}
 */
window.dolical.calendar.renderWeek = function($calendar) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  const columns = C.range().days.map(function(day) {
    return {day: day, user: 0, head: C.dayHead(day), today: U.sameDay(day, new Date())};
  });
  C.renderGrid($calendar, columns, 'week');
};

/**
 * Day view : one column per selected person, the agendas side by side.
 *
 * @param   {jQuery} $calendar Container
 * @returns {void}
 */
window.dolical.calendar.renderDay = function($calendar) {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const day   = U.startOfDay(C.state.anchor);
  const today = U.sameDay(day, new Date());
  let columns;

  if (C.state.users.length > 1) {
    columns = C.state.users.map(function(userId) {
      return {day: day, user: userId, head: C.personHead(userId), today: today};
    });
  } else {
    columns = [{day: day, user: C.state.users[0], head: C.dayHead(day), today: today}];
  }
  C.renderGrid($calendar, columns, 'day');
};

/**
 * Grid of hours with a column per day or per person.
 *
 * @param   {jQuery}   $calendar Container
 * @param   {Object[]} columns   [{day, user, head, today}]
 * @param   {String}   mode      'week' or 'day'
 * @returns {void}
 */
window.dolical.calendar.renderGrid = function($calendar, columns, mode) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const H      = C.HOUR_HEIGHT;
  const now    = new Date();

  let head   = '<div class="ra-tg__head"><div class="ra-tg__gutter"></div>';
  let allday = '<div class="ra-tg__allday"><div class="ra-tg__gutter">' + U.esc(U.t('allDay')) + '</div>';
  let body   = '<div class="ra-tg__hours">';
  for (let hour = 0; hour < 24; hour++) {
    body += '<span class="ra-tg__hour">' + (hour ? U.time(new Date(2000, 0, 1, hour)) : '') + '</span>';
  }
  body += '</div>';

  columns.forEach(function(column) {
    const userId  = mode === 'day' ? column.user : 0;
    const events  = C.eventsOf(column.day, userId);
    const weekend = column.day.getDay() === 0 || column.day.getDay() === 6;
    const key     = U.dayKey(column.day);

    head += '<div class="ra-tg__colhead' + (column.today ? ' is-today' : '') + '">' + column.head + '</div>';

    allday += '<div class="ra-tg__allday-col ra-droppable" data-date="' + key + '" data-user="' + userId + '">';
    C.drawingsOf(events.filter(function(event) {
      return event.band;
    }), userId).forEach(function(drawing) {
      allday += C.chipHtml(drawing.event, drawing.user, false);
    });
    allday += C.mailDatesHtml(column, mode, true) + '</div>';

    body += '<div class="ra-tg__col' + (column.today ? ' is-today' : '') + (weekend ? ' is-weekend' : '') + '" data-date="' + key + '" data-user="' + userId + '">';
    body += '<div class="ra-tg__off" style="--ra-top:0px;--ra-height:' + (config.dayStart * H) + 'px"></div>';
    body += '<div class="ra-tg__off" style="--ra-top:' + (config.dayEnd * H) + 'px;--ra-height:' + ((24 - config.dayEnd) * H) + 'px"></div>';
    C.layout(C.drawingsOf(events.filter(function(event) {
      return !event.band;
    }), userId), column.day).forEach(function(item) {
      body += C.blockHtml(item, item.user);
    });
    body += C.mailDatesHtml(column, mode, false);
    if (column.today) {
      body += '<div class="ra-tg__now" style="--ra-top:' + ((now.getHours() * 60 + now.getMinutes()) * H / 60) + 'px"></div>';
    }
    body += '</div>';
  });

  head   += '</div>';
  allday += '</div>';

  // Heads in the scrolling box, sticky : they stay aligned with the columns, scroll bar or not
  const html = '<div class="ra-tg ra-tg--' + mode + '" style="--ra-cols:' + columns.length + '"><div class="ra-tg__scroll">'
    + '<div class="ra-tg__sticky">' + head + allday + '</div><div class="ra-tg__body">' + body + '</div></div></div>';
  $calendar.html(html);

  // Open on the working hours, or on the current hour when it is later, and keep the place on a refresh
  const $scroll = $calendar.find('.ra-tg__scroll');
  if (C.state.scrollTop !== null) {
    $scroll.scrollTop(C.state.scrollTop);
  } else {
    const showsToday = columns.some(function(column) {
      return column.today;
    });
    const hour = showsToday ? Math.max(config.dayStart, Math.min(now.getHours() - 1, config.dayEnd - 4)) : config.dayStart;
    // A few pixels above the hour : its label sits on the line and must not hide under the sticky heads
    $scroll.scrollTop(Math.max(0, hour * H - 12));
    C.state.scrollTop = $scroll.scrollTop();
  }
};

/**
 * Minute of the day of a date, from the start of a day : 0 before it, 1440 after it.
 *
 * @param   {Date} date Date
 * @param   {Date} day  Midnight of the day
 * @returns {Number}
 */
window.dolical.calendar.minuteOf = function(date, day) {
  const U = window.dolical.util;
  if (date < day) {
    return 0;
  }
  if (!U.sameDay(date, day)) {
    return 1440;
  }
  // From the clock, not from a difference of timestamps : a change of summer time would shift the grid by an hour
  return date.getHours() * 60 + date.getMinutes();
};

/**
 * What a column draws : each event once, or in a week of several people, a meeting once for each of them taking part
 * (the ones who declined left out), side by side in their colors, as the agendas of Nextcloud or Google show it.
 *
 * @param   {Object[]} events Events of the column
 * @param   {Number}   userId Person of the column, 0 when the column is a day
 * @returns {Object[]}        [{event, user}], user being the person whose agenda the drawing stands for
 */
window.dolical.calendar.drawingsOf = function(events, userId) {
  const C        = window.dolical.calendar;
  const drawings = [];
  events.forEach(function(event) {
    const people = userId || C.state.users.length < 2 ? [] : [event.ownerId].concat(event.userIds).filter(function(id, index, all) {
      return all.indexOf(id) === index && C.state.users.indexOf(id) !== -1 && C.answerOf(event, id) !== -1;
    });
    if (people.length < 2) {
      drawings.push({event: event, user: userId});
      return;
    }
    people.forEach(function(id) {
      drawings.push({event: event, user: id});
    });
  });
  return drawings;
};

/**
 * Place the events of a day column : overlapping events share the width in lanes.
 *
 * @param   {Object[]} drawings Drawings of the column, not bands, from drawingsOf()
 * @param   {Date}     day      Midnight of the day
 * @returns {Object[]}          [{event, user, top, bottom, lane, lanes}] in minutes
 */
window.dolical.calendar.layout = function(drawings, day) {
  const C     = window.dolical.calendar;
  const items = drawings.map(function(drawing) {
    const event  = drawing.event;
    const top    = C.minuteOf(event.s, day);
    const bottom = Math.max(C.minuteOf(event.e, day), top + 15);
    return {event: event, user: drawing.user, top: top, bottom: Math.min(bottom, 1440)};
  }).sort(function(a, b) {
    return (a.top - b.top) || (b.bottom - a.bottom);
  });

  const placed  = [];
  let cluster   = [];
  let clusterEnd = -1;
  const flush = function() {
    const lanes = [];
    cluster.forEach(function(item) {
      let lane = lanes.findIndex(function(end) {
        return end <= item.top;
      });
      if (lane === -1) {
        lane = lanes.length;
        lanes.push(item.bottom);
      } else {
        lanes[lane] = item.bottom;
      }
      item.lane = lane;
    });
    cluster.forEach(function(item) {
      item.lanes = lanes.length;
      placed.push(item);
    });
    cluster = [];
  };

  items.forEach(function(item) {
    if (cluster.length && item.top >= clusterEnd) {
      flush();
      clusterEnd = -1;
    }
    cluster.push(item);
    clusterEnd = Math.max(clusterEnd, item.bottom);
  });
  if (cluster.length) {
    flush();
  }

  return placed;
};

/**
 * Dots of the other selected people taking part in an event.
 *
 * @param   {Object}  event   Event
 * @param   {Number}  userId  Person already shown by the color
 * @param   {Boolean} noTally Without the count of the answers, shown elsewhere
 * @returns {String}
 */
window.dolical.calendar.peopleDots = function(event, userId, noTally) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  let html = '';
  event.userIds.forEach(function(id) {
    if (id !== userId && C.state.users.indexOf(id) !== -1 && C.usersById[id]) {
      html += '<span class="ra-dot" style="--ra-color:' + C.usersById[id].color + '" title="' + U.esc(C.usersById[id].name) + '"></span>';
    }
  });
  if (event.contacts > 0) {
    html += '<span class="ra-contacts" title="' + U.esc(U.t('contacts', event.contacts)) + '"><i class="far fa-address-book"></i>' + event.contacts + '</span>';
  }
  if (!noTally) {
    html += window.dolical.calendar.tallyHtml(event);
  }
  return html ? '<span class="ra-people">' + html + '</span>' : '';
};

/**
 * Count of the answers of the guests : accepted, maybe, declined, waiting.
 *
 * @param   {Object} event Event
 * @returns {String}
 */
window.dolical.calendar.tallyHtml = function(event) {
  const U     = window.dolical.util;
  const tally = event.tally || {};
  const parts = [
    ['yes', 'fas fa-check', 'answerYes'],
    ['maybe', 'fas fa-question', 'answerMaybe'],
    ['no', 'fas fa-times', 'answerNo'],
    ['pending', 'far fa-clock', 'answerPending']
  ];
  let html = '';
  parts.forEach(function(part) {
    if (tally[part[0]] > 0) {
      html += '<span class="ra-tally__' + part[0] + '" title="' + U.esc(U.t(part[2])) + '"><i class="' + part[1] + '"></i>' + tally[part[0]] + '</span>';
    }
  });
  return html ? '<span class="ra-tally">' + html + '</span>' : '';
};

/**
 * Answer of a person to an event : 1 accepted, 2 maybe, -1 declined, 0 none. The organizer goes.
 *
 * @param   {Object} event  Event
 * @param   {Number} userId Person
 * @returns {Number|null}   Null when no person is given
 */
window.dolical.calendar.answerOf = function(event, userId) {
  if (!userId) {
    return null;
  }
  if (userId === event.ownerId) {
    return 1;
  }
  const answer = (event.answers || {})[userId];
  return answer === undefined ? 0 : answer;
};

/**
 * Classes shared by every drawing of an event, the answer of the person of the column included.
 *
 * @param   {Object} event  Event
 * @param   {Number} userId Person whose agenda shows the event, the first selected one when 0
 * @returns {String}
 */
window.dolical.calendar.stateClasses = function(event, userId) {
  const answer = window.dolical.calendar.answerOf(event, userId || window.dolical.calendar.firstSelectedOf(event));
  let classes  = '';
  if (answer === -1) {
    classes += ' is-declined';
  } else if (answer === 2) {
    classes += ' is-tentative';
  }
  if (event.percent === 100) {
    classes += ' is-done';
  } else if (event.percent >= 0 && event.e < new Date()) {
    classes += ' is-late';
  }
  if (!event.busy) {
    classes += ' is-free';
  }
  if (event.auto) {
    classes += ' is-auto';
  }
  if (event.editable) {
    classes += ' is-editable';
  }
  if (event.toConfirm) {
    classes += ' is-to-confirm';
  }
  // A private event of someone else : its slot only, it does not open
  if (event.masked) {
    classes += ' is-masked';
  }
  // The classes given by the other modules (hook completeDolicalEvents), the plain names only
  String(event.cssClass || '').split(/\s+/).forEach(function(name) {
    if (/^[A-Za-z0-9_-]+$/.test(name)) {
      classes += ' ' + name;
    }
  });
  return classes;
};

/**
 * Event placed in a column of hours.
 *
 * @param   {Object} item   Placed event, from layout()
 * @param   {Number} userId Person of the column, 0 when the column is a day
 * @returns {String}
 */
window.dolical.calendar.blockHtml = function(item, userId) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const event  = item.event;
  const H      = C.HOUR_HEIGHT;
  const top    = item.top * H / 60;
  const height = (item.bottom - item.top) * H / 60;
  const width  = 100 / item.lanes;
  const color  = C.colorOf(event, userId);
  const short  = height < 40;
  // A quarter of an hour has room for one small line : its start, then its name
  const tiny   = height < 18;
  const sub    = [event.socName, event.project, event.location].filter(Boolean).join(' · ');

  let html = '<div class="dolical-event ra-block' + C.stateClasses(event, userId) + (short ? ' is-short' : '') + (tiny ? ' is-tiny' : '') + '" data-id="' + event.id + '" data-user="' + userId + '" data-kind="timed"'
    + ' style="--ra-top:' + top + 'px;--ra-height:' + height + 'px;--ra-left:' + (item.lane * width) + '%;--ra-width:' + width + '%;--ra-color:' + color + '"'
    + ' title="' + U.esc(U.time(event.s) + ' – ' + U.time(event.e) + ' ' + event.label + (event.masked ? ' · ' + U.t('privateOther') : '')) + '">';
  // The answers by the hours, always seen : at the foot, a title on two lines hid them on a meeting of an hour
  const signs = C.tallyHtml(event) + C.flagsHtml(event);
  html += '<div class="ra-block__head"><i class="' + U.esc(event.typeIcon) + '"></i><span class="ra-block__time">' + U.esc(U.time(event.s) + (tiny ? '' : ' – ' + U.time(event.e))) + '</span>'
    + (signs ? '<span class="ra-block__signs">' + signs + '</span>' : '') + '</div>';
  html += '<div class="ra-block__label">' + U.esc(event.label || U.t('untitled')) + '</div>';
  if (!short && sub) {
    html += '<div class="ra-block__sub">' + U.esc(sub) + '</div>';
  }
  if (!short) {
    html += C.peopleDots(event, userId || C.firstSelectedOf(event), true);
  }
  if (event.editable) {
    html += '<div class="ra-block__resize"></div>';
  }
  html += '</div>';
  return html;
};

/**
 * First selected person taking part in an event, the one whose color it wears.
 *
 * @param   {Object} event Event
 * @returns {Number}
 */
window.dolical.calendar.firstSelectedOf = function(event) {
  const state  = window.dolical.calendar.state;
  const people = [event.ownerId].concat(event.userIds);
  for (let i = 0; i < people.length; i++) {
    if (state.users.indexOf(people[i]) !== -1) {
      return people[i];
    }
  }
  return 0;
};

/**
 * Event as a line : bands of the grids, cells of the month and of the team.
 *
 * @param   {Object}  event    Event
 * @param   {Number}  userId   Person of the cell, 0 when the cell is not one person
 * @param   {Boolean} withTime Whether to show the hour of a timed event
 * @returns {String}
 */
window.dolical.calendar.chipHtml = function(event, userId, withTime) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  let html = '<div class="dolical-event ra-chip' + (event.band ? ' is-band' : '') + C.stateClasses(event, userId) + '" data-id="' + event.id + '" data-user="' + userId + '" data-kind="chip"'
    + ' style="--ra-color:' + C.colorOf(event, userId) + '" title="' + U.esc(event.label + (event.masked ? ' · ' + U.t('privateOther') : '')) + '">';
  if (withTime && !event.allDay) {
    html += '<span class="ra-chip__time">' + U.esc(U.time(event.s)) + '</span>';
  }
  html += '<span class="ra-chip__label">' + U.esc(event.label || U.t('untitled')) + '</span>' + C.flagsHtml(event) + '</div>';
  return html;
};

/**
 * Small signs of an event : part of a series, written up.
 *
 * @param   {Object} event Event
 * @returns {String}
 */
window.dolical.calendar.flagsHtml = function(event) {
  const U  = window.dolical.util;
  let html = '';
  if (event.toConfirm) {
    html += '<i class="far fa-question-circle ra-flag ra-flag--confirm" title="' + U.esc(U.t('toConfirm')) + '"></i>';
  }
  // Private : a lock on the ones of the user ; the ones of the others already wear it as their type
  if (event.private && !event.masked) {
    html += '<i class="fas fa-lock ra-flag" title="' + U.esc(U.t('private')) + '"></i>';
  }
  if (event.recurring) {
    html += '<i class="fas fa-redo-alt ra-flag" title="' + U.esc(U.t('repeating')) + '"></i>';
  }
  if (event.report) {
    html += '<i class="far fa-file-alt ra-flag" title="' + U.esc(U.t('hasReport')) + '"></i>';
  }
  return html ? '<span class="ra-flags">' + html + '</span>' : '';
};

/**
 * Team view : one row per selected person, the seven days in columns.
 *
 * @param   {jQuery} $calendar Container
 * @returns {void}
 */
window.dolical.calendar.renderTeam = function($calendar) {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const days  = C.range().days;
  const today = new Date();

  let html = '<div class="ra-team" style="--ra-cols:' + days.length + '"><div class="ra-team__corner"></div>';
  days.forEach(function(day) {
    html += '<div class="ra-team__head' + (U.sameDay(day, today) ? ' is-today' : '') + '">' + C.dayHead(day) + '</div>';
  });
  C.state.users.forEach(function(userId) {
    html += '<div class="ra-team__person">' + C.personHead(userId) + '</div>';
    days.forEach(function(day) {
      html += '<div class="ra-team__cell ra-droppable' + (U.sameDay(day, today) ? ' is-today' : '') + '" data-date="' + U.dayKey(day) + '" data-user="' + userId + '">';
      C.eventsOf(day, userId).forEach(function(event) {
        html += C.chipHtml(event, userId, true);
      });
      html += '</div>';
    });
  });
  html += '</div>';

  $calendar.html(html);
};

/**
 * Month view : six weeks, a few events per day (setup of the module) and a link to the rest.
 *
 * @param   {jQuery} $calendar Container
 * @returns {void}
 */
window.dolical.calendar.renderMonth = function($calendar) {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const days  = C.range().days;
  const month = C.state.anchor.getMonth();
  const today = new Date();
  const max   = U.config().monthMaxEvents;
  const cols  = days.length / 6;

  let html = '<div class="ra-month" style="--ra-cols:' + cols + '">';
  days.slice(0, cols).forEach(function(day) {
    html += '<div class="ra-month__dow">' + U.esc(U.format(day, {weekday: 'long'})) + '</div>';
  });
  days.forEach(function(day) {
    const events  = C.eventsOf(day, 0);
    const classes = ['ra-month__cell', 'ra-droppable'];
    if (day.getMonth() !== month) {
      classes.push('is-outside');
    }
    if (U.sameDay(day, today)) {
      classes.push('is-today');
    }
    html += '<div class="' + classes.join(' ') + '" data-date="' + U.dayKey(day) + '" data-user="0">';
    html += '<button type="button" class="ra-month__day" data-goto="' + U.dayKey(day) + '">' + day.getDate() + '</button>';
    events.slice(0, max).forEach(function(event) {
      html += C.chipHtml(event, 0, true);
    });
    if (events.length > max) {
      html += '<button type="button" class="ra-month__more" data-goto="' + U.dayKey(day) + '">' + U.esc(U.t('more', events.length - max)) + '</button>';
    }
    html += '</div>';
  });
  html += '</div>';

  $calendar.html(html);
};

/**
 * List view : the events of two weeks, day by day.
 *
 * @param   {jQuery} $calendar Container
 * @returns {void}
 */
window.dolical.calendar.renderList = function($calendar) {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const today = new Date();
  let html    = '<div class="ra-list">';
  let empty   = true;

  C.range().days.forEach(function(day) {
    const events = C.eventsOf(day, 0);
    if (!events.length) {
      return;
    }
    empty = false;
    html += '<div class="ra-list__day' + (U.sameDay(day, today) ? ' is-today' : '') + '">';
    html += '<button type="button" class="ra-list__date" data-goto="' + U.dayKey(day) + '"><span class="ra-list__num">' + day.getDate() + '</span>'
      + '<span class="ra-list__dateinfo"><span class="ra-list__dow">' + U.esc(U.format(day, {weekday: 'long'})) + '</span>'
      + '<span class="ra-list__month">' + U.esc(U.format(day, {month: 'short', year: 'numeric'})) + '</span></span></button>';
    html += '<div class="ra-list__rows">';
    events.forEach(function(event) {
      const starts = U.sameDay(event.s, day);
      const ends   = U.sameDay(event.e, day);
      // Over several days : the hour where it starts, the hour where it ends, all day in between
      let when = U.t('allDay');
      if (!event.allDay && starts && ends) {
        when = U.time(event.s) + ' – ' + U.time(event.e);
      } else if (!event.allDay && starts) {
        when = U.time(event.s) + ' →';
      } else if (!event.allDay && ends) {
        when = '→ ' + U.time(event.e);
      }
      const sub  = [event.socName, event.project, event.location].filter(Boolean).join(' · ');
      html += '<div class="dolical-event ra-list__row' + C.stateClasses(event) + '" data-id="' + event.id + '" data-user="0" data-kind="list" style="--ra-color:' + C.colorOf(event, 0) + '">';
      html += '<span class="ra-list__time">' + U.esc(when) + '</span><span class="ra-list__bar"></span>';
      html += '<span class="ra-list__main"><span class="ra-list__label"><i class="' + U.esc(event.typeIcon) + '"></i>' + U.esc(event.label || U.t('untitled')) + '</span>';
      if (sub) {
        html += '<span class="ra-list__sub">' + U.esc(sub) + '</span>';
      }
      html += '</span>' + C.peopleDots(event, 0) + '</div>';
    });
    html += '</div></div>';
  });

  if (empty) {
    html += '<div class="ra-empty"><i class="far fa-calendar"></i><span>' + U.esc(U.t('noEvent')) + '</span></div>';
  }
  html += '</div>';

  $calendar.html(html);
};

/*
 * Navigation and people
 */

/**
 * Previous, next, today, refresh.
 *
 * @returns {void}
 */
window.dolical.calendar.navigate = function() {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const state = C.state;
  const nav   = $(this).attr('data-nav');

  if (nav === 'refresh') {
    C.load();
    return;
  }
  if (nav === 'today') {
    state.anchor = U.startOfDay(new Date());
  } else {
    const step = nav === 'prev' ? -1 : 1;
    if (state.view === 'month') {
      state.anchor = new Date(state.anchor.getFullYear(), state.anchor.getMonth() + step, 1);
    } else {
      state.anchor = U.addDays(state.anchor, step * ({day: 1, list: 14}[state.view] || 7));
    }
  }
  state.minicalMonth = null;
  state.scrollTop    = null;
  C.render();
  C.load();
};

/**
 * Switch to another view.
 *
 * @returns {void}
 */
window.dolical.calendar.changeView = function() {
  const C = window.dolical.calendar;
  C.state.view      = $(this).attr('data-view');
  C.state.scrollTop = null;
  C.persist();
  C.render();
  C.load();
};

/**
 * Go to the day view of a day.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.calendar.gotoDay = function(event) {
  const C = window.dolical.calendar;
  event.stopPropagation();
  C.state.anchor    = window.dolical.util.fromDayKey($(this).attr('data-goto'));
  C.state.view      = 'day';
  C.state.scrollTop = null;
  C.persist();
  C.render();
  C.load();
};

/**
 * Pick a day in the mini calendar.
 *
 * @returns {void}
 */
window.dolical.calendar.minicalPick = function() {
  const C = window.dolical.calendar;
  C.state.anchor       = window.dolical.util.fromDayKey($(this).attr('data-minical-day'));
  C.state.minicalMonth = null;
  C.state.scrollTop    = null;
  $('.dolical-app').removeClass('is-sidebar-open');
  C.render();
  C.load();
};

/**
 * Browse the months of the mini calendar without changing the period.
 *
 * @returns {void}
 */
window.dolical.calendar.minicalNavigate = function() {
  const C     = window.dolical.calendar;
  const shown = C.state.minicalMonth || new Date(C.state.anchor.getFullYear(), C.state.anchor.getMonth(), 1);
  C.state.minicalMonth = new Date(shown.getFullYear(), shown.getMonth() + parseInt($(this).attr('data-minical-nav'), 10), 1);
  C.renderMinical();
};

/**
 * The application takes the height of the screen under what is above it (the menus of Dolibarr, or nothing in a
 * window or a frame) : the page does not scroll, the side bar and the calendar scroll on their own (css, large screen).
 *
 * @returns {void}
 */
window.dolical.calendar.fitHeight = function() {
  const app = document.querySelector('.dolical-app');
  // Inside the page of another module, the module chose the height (--dolical-height)
  if (app && !window.dolical.util.config().embedded) {
    app.style.setProperty('--dolical-top', Math.max(0, Math.round(app.getBoundingClientRect().top + window.scrollY)) + 'px');
  }
};

/**
 * Show or hide the side bar on a small screen.
 *
 * @returns {void}
 */
window.dolical.calendar.toggleSidebar = function() {
  $('.dolical-app').toggleClass('is-sidebar-open');
};

/**
 * Check the boxes of the selected people.
 *
 * @returns {void}
 */
window.dolical.calendar.syncSidebar = function() {
  const state = window.dolical.calendar.state;
  $('.dolical-picker__check').each(function() {
    this.checked = state.users.indexOf(parseInt(this.value, 10)) !== -1;
  });
  $('.dolical-filter[data-filter="hideauto"]').prop('checked', !!state.filters.hideauto);
  $('.dolical-filter[data-filter="hiderelaunches"]').prop('checked', !!state.filters.hiderelaunches);
  $('.dolical-filter[data-filter="status"]').val(state.filters.status);
  $('.dolical-filter[data-filter="types"]').val(state.filters.types);
};

/**
 * Open the colors of a person, beside the palette of his line : the choice is the current user's only.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.calendar.openColors = function(event) {
  const C      = window.dolical.calendar;
  const $btn   = $(this);
  const $pop   = $('.dolical-colorpop');
  const person = C.usersById[parseInt($btn.attr('data-person'), 10)];
  event.preventDefault();
  event.stopPropagation();
  if (!person) {
    return;
  }
  if ($pop.hasClass('is-open') && $pop.attr('data-person') === String(person.id)) {
    C.closeColors();
    return;
  }

  $('.dolical-picker__paint.is-active').removeClass('is-active');
  $btn.addClass('is-active');
  $pop.attr('data-person', person.id);
  $pop.find('.dolical-colorpop__name').text(person.name);
  $pop.find('.dolical-colorpop__swatch').each(function() {
    $(this).toggleClass('is-current', this.getAttribute('data-pick-color') === person.color);
  });
  $pop.find('.dolical-colorpop__input').val(person.color);
  $pop.find('.dolical-colorpop__reset').toggle(person.color !== person.baseColor);
  window.dolical.util.applyColors($pop);

  // Beside the button, inside the window
  const rect = this.getBoundingClientRect();
  $pop.addClass('is-open');
  const width  = $pop.outerWidth();
  const height = $pop.outerHeight();
  const left   = Math.min(rect.right + 8, window.innerWidth - width - 8);
  const top    = Math.max(8, Math.min(rect.top - 10, window.innerHeight - height - 8));
  $pop.css({left: Math.max(8, left), top: top});
};

/**
 * Close the colors.
 *
 * @returns {void}
 */
window.dolical.calendar.closeColors = function() {
  $('.dolical-colorpop').removeClass('is-open').removeAttr('data-person');
  $('.dolical-picker__paint.is-active').removeClass('is-active');
};

/**
 * Keep the color chosen for a person : the calendar takes it at once, the server keeps it for the current user.
 *
 * @param   {String} color Hexadecimal color with #, empty to go back to the one everybody sees
 * @returns {void}
 */
window.dolical.calendar.saveColor = function(color) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const $pop   = $('.dolical-colorpop');
  const person = C.usersById[parseInt($pop.attr('data-person'), 10)];
  if (!person) {
    return;
  }
  C.closeColors();
  U.post({action: 'color', person: person.id, color: color}).done(function(response) {
    if (!response.success) {
      U.toast(response.error || U.t('error'), 'error');
      return;
    }
    person.color = response.color;
    $('.dolical-picker__check[value="' + person.id + '"]').siblings('.dolical-picker__swatch').attr('data-color', person.color).each(function() {
      this.style.setProperty('--ra-color', person.color);
    });
    C.render();
  }).fail(function(xhr) {
    U.toast(U.xhrError(xhr), 'error');
  });
};

/**
 * Selected people changed : keep the order of the list, the current user first.
 *
 * @returns {void}
 */
window.dolical.calendar.setUsers = function(users) {
  const C      = window.dolical.calendar;
  const config = window.dolical.util.config();
  const order  = config.users.map(function(person) {
    return person.id;
  });
  C.state.users = order.filter(function(id) {
    return users.indexOf(id) !== -1;
  });
  C.syncSidebar();
  C.persist();
  C.render();
  C.load();
};

/**
 * A box of the list of people was clicked.
 *
 * @returns {void}
 */
window.dolical.calendar.pickFromList = function() {
  const users = [];
  $('.dolical-picker__check:checked').each(function() {
    users.push(parseInt(this.value, 10));
  });
  window.dolical.calendar.setUsers(users);
};

/**
 * Only me, or nobody.
 *
 * @returns {void}
 */
window.dolical.calendar.pickShortcut = function() {
  const config = window.dolical.util.config();
  window.dolical.calendar.setUsers($(this).attr('data-pick') === 'me' ? [config.currentUser] : []);
};

/**
 * Add the members of a group to the selected people.
 *
 * @returns {void}
 */
window.dolical.calendar.pickGroup = function() {
  const C       = window.dolical.calendar;
  const groupId = parseInt($(this).val(), 10);
  const group   = window.dolical.util.config().groups.find(function(item) {
    return item.id === groupId;
  });
  $(this).val('');
  if (group) {
    C.setUsers(C.state.users.concat(group.members));
  }
};

/**
 * Filter the list of people by name.
 *
 * @returns {void}
 */
window.dolical.calendar.searchPeople = function() {
  const search = $(this).val().toLowerCase().trim();
  $('.dolical-picker__item').each(function() {
    $(this).toggleClass('is-hidden', search !== '' && $(this).attr('data-name').indexOf(search) === -1);
  });
};

/**
 * Filters of the side bar.
 *
 * @returns {void}
 */
window.dolical.calendar.changeFilter = function() {
  const C      = window.dolical.calendar;
  const filter = $(this).attr('data-filter');
  if (filter === 'search') {
    return;
  }
  if (filter === 'hiderelaunches') {
    C.saveRelaunches(this.checked ? 1 : 0);
    return;
  }
  C.state.filters[filter] = filter === 'hideauto' ? (this.checked ? 1 : 0) : $(this).val();
  C.persist();
  C.load();
};

/**
 * Hide or show again the relaunches of ReedCRM : the calendar at once, the server keeps the choice for the current user
 * and his synchronized phone. A choice the server did not keep is undone.
 *
 * @param   {Number} hide 1 to hide them, 0 to show them
 * @returns {void}
 */
window.dolical.calendar.saveRelaunches = function(hide) {
  const C    = window.dolical.calendar;
  const U    = window.dolical.util;
  const undo = function(message) {
    U.toast(message, 'error');
    C.state.filters.hiderelaunches = hide ? 0 : 1;
    C.syncSidebar();
    C.load();
  };
  C.state.filters.hiderelaunches = hide;
  C.load();
  U.post({action: 'hiderelaunches', hide: hide}).done(function(response) {
    if (!response.success) {
      undo(response.error || U.t('error'));
    }
  }).fail(function(xhr) {
    undo(U.xhrError(xhr));
  });
};

/**
 * Search in the events, once the typing pauses.
 *
 * @returns {void}
 */
window.dolical.calendar.changeSearch = function() {
  const C     = window.dolical.calendar;
  const value = $(this).val().trim();
  clearTimeout(C.searchTimer);
  C.searchTimer = setTimeout(function() {
    C.state.filters.search = value;
    C.load();
  }, 300);
};

/**
 * Keyboard shortcuts outside the fields : arrows to browse, T for today.
 *
 * @param   {KeyboardEvent} event Key
 * @returns {void}
 */
window.dolical.calendar.keyboard = function(event) {
  // Not while a window is open : the form, a question, the list of the shortcuts
  if (!window.dolical.util.keysForCalendar() || event.ctrlKey || event.metaKey || event.altKey || $(event.target).is('input, textarea, select, [contenteditable]') || $('.dolical-modal.modal-active').length) {
    return;
  }
  const map = {ArrowLeft: 'prev', ArrowRight: 'next', t: 'today', T: 'today'};
  if (map[event.key]) {
    $('.dolical-toolbar [data-nav="' + map[event.key] + '"]').trigger('click');
  }
};

/*
 * Clicks : open, create
 */

/**
 * Open the card of a clicked event.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.calendar.clickEvent = function(event) {
  event.stopPropagation();
  if (window.dolical.calendar.justDragged) {
    return;
  }
  // A private event of someone else has no card : the click closes the one open, if any
  const calendarEvent = window.dolical.calendar.findEvent(parseInt($(this).attr('data-id'), 10));
  if (calendarEvent && calendarEvent.masked) {
    if (window.dolical.eventcard.isOpen()) {
      window.dolical.eventcard.close();
    }
    return;
  }
  window.dolical.eventcard.open(parseInt($(this).attr('data-id'), 10), this);
};

/**
 * Create an event where an empty place of the calendar was clicked.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.calendar.clickEmpty = function(event) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const $cell  = $(this);

  if (!config.canCreate || C.justDragged || $(event.target).closest('.dolical-event, [data-goto], [data-maildate]').length) {
    return;
  }
  // An open card is closed by this click, not replaced by a form ; the press of the click may have closed it already
  if (window.dolical.eventcard.isOpen() || window.dolical.eventcard.closedByPress()) {
    window.dolical.eventcard.close();
    return;
  }

  window.dolical.eventform.open(C.slotOf($cell, event.pageY, 30));
};

/**
 * Dates and person of a cell : in a column of hours, the time under the pointer ; the band of the whole days ; a day of
 * the month or of the team, at 9:00. The person is the one of the column, else the one shown, else the user.
 *
 * @param   {jQuery} $cell Cell
 * @param   {Number} pageY Pointer
 * @param   {Number} step  Minutes the time is rounded down to
 * @returns {Object}       {user, start, end, allday}, as eventform.open() takes them
 */
window.dolical.calendar.slotOf = function($cell, pageY, step) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const day    = U.fromDayKey($cell.attr('data-date'));
  const userId = parseInt($cell.attr('data-user'), 10) || 0;
  const params = {user: userId || (C.state.users.length === 1 ? C.state.users[0] : config.currentUser)};

  if ($cell.hasClass('ra-tg__allday-col')) {
    params.allday = 1;
    params.start  = Math.floor(day.getTime() / 1000);
    params.end    = Math.floor(U.addDays(day, 1).getTime() / 1000) - 1;
  } else {
    let minutes = 9 * 60;
    if ($cell.hasClass('ra-tg__col')) {
      minutes = Math.max(0, Math.min(1440 - step, Math.floor((pageY - $cell.offset().top) * 60 / C.HOUR_HEIGHT / step) * step));
    }
    const start  = new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, minutes);
    params.start = Math.floor(start.getTime() / 1000);
    params.end   = params.start + config.defaultDuration * 60;
  }
  return params;
};

/*
 * Drop from elsewhere : an element dragged from the page or from another window of the browser
 */

/**
 * Type of the data an element dragged into the calendar carries : an object in JSON, see the README.
 */
window.dolical.calendar.DROP_TYPE = 'application/x-dolical-event';

/**
 * Whether what is dragged is an element for the calendar : its type only, the data are read at the drop.
 *
 * @param   {Event} event Drag
 * @returns {Boolean}
 */
window.dolical.calendar.carriesDrop = function(event) {
  const transfer = event.originalEvent && event.originalEvent.dataTransfer;
  return !!transfer && Array.prototype.indexOf.call(transfer.types || [], window.dolical.calendar.DROP_TYPE) !== -1;
};

/**
 * Duration of the element dragged, known before the drop : the browser shows only the types of the data while they
 * pass, so the element may add the type application/x-dolical-duration-<minutes>. Else the default duration.
 *
 * @param   {DataTransfer} transfer Data dragged
 * @returns {Number}                Minutes
 */
window.dolical.calendar.dragDuration = function(transfer) {
  const types = Array.prototype.slice.call(transfer.types || []);
  for (let i = 0; i < types.length; i++) {
    const match = /^application\/x-dolical-duration-(\d{1,4})$/.exec(types[i]);
    if (match && parseInt(match[1], 10) > 0) {
      return parseInt(match[1], 10);
    }
  }
  return window.dolical.util.config().defaultDuration;
};

/**
 * An element passes over a cell, the drop allowed : in a column of hours, the slot under the pointer drawn as the
 * selection of a new event (ra-select) ; a day is lit.
 *
 * @param   {Event} event Drag
 * @returns {void}
 */
window.dolical.calendar.dropOver = function(event) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  if (!C.carriesDrop(event) || !U.config().canCreate) {
    return;
  }
  event.preventDefault();
  const transfer = event.originalEvent.dataTransfer;
  transfer.dropEffect = 'copy';
  C.dropClear(this);

  const $cell = $(this);
  if (!$cell.hasClass('ra-tg__col')) {
    $cell.addClass('is-drop-target');
    return;
  }
  const from = C.selectMinute(this, event.originalEvent.clientY);
  const to   = Math.min(1440, from + C.dragDuration(transfer));
  const day  = U.fromDayKey($cell.attr('data-date'));
  let $ghost = $cell.children('.ra-select.is-drop');
  if (!$ghost.length) {
    $ghost = $('<div class="ra-select is-drop"><span class="ra-select__time"></span></div>').appendTo($cell);
  }
  $ghost[0].style.setProperty('--ra-top', (from * C.HOUR_HEIGHT / 60) + 'px');
  $ghost[0].style.setProperty('--ra-height', ((to - from) * C.HOUR_HEIGHT / 60) + 'px');
  $ghost.find('.ra-select__time').text(U.time(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, from)) + ' – ' + U.time(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, to)));

  // The pointer and the image dragged cover the slot : its hours in the column of the hours, its day (or its person)
  // in the head, where they cannot hide them
  const $grid = $cell.closest('.ra-tg');
  let $mark   = $grid.find('.ra-tg__hours > .ra-drop-mark');
  if (!$mark.length) {
    $mark = $('<div class="ra-drop-mark"></div>').appendTo($grid.find('.ra-tg__hours'));
  }
  $mark[0].style.setProperty('--ra-top', (from * C.HOUR_HEIGHT / 60) + 'px');
  $mark[0].style.setProperty('--ra-height', ((to - from) * C.HOUR_HEIGHT / 60) + 'px');
  $mark.text(U.time(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, from)));
  $grid.find('.ra-tg__colhead').removeClass('is-drop-day').eq($cell.parent().children('.ra-tg__col').index($cell)).addClass('is-drop-day');
};

/**
 * Clear what shows the element passing : the lit day, the slot drawn ; but in the cell still under it.
 *
 * @param   {Element|null} keep Cell under the element
 * @returns {void}
 */
window.dolical.calendar.dropClear = function(keep) {
  $('.dolical-calendar .is-drop-target').not(keep).removeClass('is-drop-target');
  $('.dolical-calendar .ra-select.is-drop').filter(function() {
    return this.parentNode !== keep;
  }).remove();
  // The marks of the hours and of the day follow the element from a column of hours to the next one
  if (!keep || !$(keep).hasClass('ra-tg__col')) {
    $('.dolical-calendar .ra-drop-mark').remove();
    $('.dolical-calendar .ra-tg__colhead.is-drop-day').removeClass('is-drop-day');
  }
};

/**
 * The element leaves the cell : going over an event inside it is not leaving it.
 *
 * @param   {Event} event Drag
 * @returns {void}
 */
window.dolical.calendar.dropLeave = function(event) {
  const to = event.originalEvent.relatedTarget;
  if (!this.contains(to)) {
    $(this).removeClass('is-drop-target').children('.ra-select.is-drop').remove();
    // Out of the columns of hours : the marks of the hours and of the day go too
    if (!$(to).closest('.dolical-calendar .ra-tg__col').length) {
      window.dolical.calendar.dropClear(null);
    }
  }
};

/**
 * An element dropped on a cell : the form of a new event, at the time and for the person of the cell, filled with what
 * the element brings. dolical:drop lets the other modules change it first, or refuse the drop (preventDefault()) : the
 * page of the element is then told, as for a form closed.
 *
 * @param   {Event} event Drop
 * @returns {void}
 */
window.dolical.calendar.drop = function(event) {
  const C = window.dolical.calendar;
  if (!C.carriesDrop(event) || !window.dolical.util.config().canCreate) {
    return;
  }
  event.preventDefault();
  C.dropClear(null);

  let item = null;
  try {
    item = JSON.parse(event.originalEvent.dataTransfer.getData(C.DROP_TYPE));
  } catch (error) {
    item = null;
  }
  if (!item || typeof item !== 'object' || Array.isArray(item)) {
    return;
  }

  const params   = C.slotOf($(this), event.originalEvent.pageY, C.SNAP);
  const duration = parseInt(item.duration, 10);
  if (!params.allday && duration > 0) {
    params.end = params.start + duration * 60;
  }
  ['label', 'type_code', 'socid', 'projectid', 'location', 'note'].forEach(function(name) {
    if (item[name] !== undefined && item[name] !== null && item[name] !== '') {
      params[name] = item[name];
    }
  });
  // Lists : ids of the colleagues and of the contacts, documents as element:id
  [['users', 'users'], ['contactids', 'contactids'], ['elements', 'elements']].forEach(function(names) {
    if (Array.isArray(item[names[0]]) && item[names[0]].length) {
      params[names[1]] = item[names[0]].join(',');
    }
  });
  if (item.extra !== undefined) {
    params.extra = JSON.stringify(item.extra);
  }

  const dropEvent = $.Event('dolical:drop');
  $(document).trigger(dropEvent, [params, item]);
  if (dropEvent.isDefaultPrevented()) {
    $(document).trigger('dolical:dropcancelled', [0, item]);
    window.dolical.util.broadcast('dropcancelled', {id: 0, item: item});
    return;
  }
  window.dolical.eventform.openDropped(params, item);
};

/**
 * Press on an empty place and drag to choose the dates of a new event : down a column of hours for a time, across the
 * days of the month or of the all day band for several days. A press without moving stays a click (clickEmpty).
 * Mouse only : on a touch screen the gesture scrolls the page.
 *
 * @param   {PointerEvent} event Pointer
 * @returns {void}
 */
window.dolical.calendar.selectStart = function(event) {
  const C      = window.dolical.calendar;
  const config = window.dolical.util.config();
  if (event.button !== 0 || event.pointerType !== 'mouse' || !config.canCreate || C.drag || $(event.target).closest('.dolical-event, [data-goto], button, a').length) {
    return;
  }
  const $cell = $(this);
  C.select = {
    $cell: $cell,
    timed: $cell.hasClass('ra-tg__col'),
    user: parseInt($cell.attr('data-user'), 10) || 0,
    startX: event.clientX,
    startY: event.clientY,
    anchor: $cell.hasClass('ra-tg__col') ? C.selectMinute($cell[0], event.clientY) : $cell.attr('data-date'),
    from: null,
    to: null,
    active: false,
    $ghost: null
  };
  $(document).on('pointermove.dolicalselect', C.selectMove).on('pointerup.dolicalselect pointercancel.dolicalselect', C.selectEnd);
};

/**
 * Minute of the day under the pointer in a column of hours, on the grid of the drag and drop.
 *
 * @param   {Element} column Column of a day
 * @param   {Number}  clientY Pointer
 * @returns {Number}
 */
window.dolical.calendar.selectMinute = function(column, clientY) {
  const C       = window.dolical.calendar;
  const minutes = (clientY - column.getBoundingClientRect().top) * 60 / C.HOUR_HEIGHT;
  return Math.max(0, Math.min(1440 - C.SNAP, Math.floor(minutes / C.SNAP) * C.SNAP));
};

/**
 * Follow the pointer : the hours chosen in the column, or the days between the first one and the one under the pointer.
 *
 * @param   {PointerEvent} event Pointer
 * @returns {void}
 */
window.dolical.calendar.selectMove = function(event) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const select = C.select;
  if (!select) {
    return;
  }
  if (!select.active) {
    if (Math.abs(event.clientX - select.startX) + Math.abs(event.clientY - select.startY) < 5) {
      return;
    }
    select.active = true;
    $('body').addClass('dolical-is-selecting');
    window.dolical.eventcard.close();
    if (select.timed) {
      select.$ghost = $('<div class="ra-select"><span class="ra-select__time"></span></div>').appendTo(select.$cell);
    }
  }
  event.preventDefault();
  C.edgeFollow(event.clientX, event.clientY, 'select');

  if (select.timed) {
    const minute = C.selectMinute(select.$cell[0], event.clientY);
    select.from  = Math.min(select.anchor, minute);
    select.to    = Math.max(select.anchor, minute) + C.SNAP;
    const day    = U.fromDayKey(select.$cell.attr('data-date'));
    select.$ghost[0].style.setProperty('--ra-top', (select.from * C.HOUR_HEIGHT / 60) + 'px');
    select.$ghost[0].style.setProperty('--ra-height', ((select.to - select.from) * C.HOUR_HEIGHT / 60) + 'px');
    select.$ghost.find('.ra-select__time').text(U.time(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, select.from)) + ' – ' + U.time(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, select.to)));
    return;
  }

  // Days : the cell under the pointer, of the same kind as the first one
  const $under = $(document.elementFromPoint(event.clientX, event.clientY)).closest(select.$cell.hasClass('ra-month__cell') ? '.ra-month__cell' : '.ra-tg__allday-col');
  if (!$under.length) {
    return;
  }
  const key   = $under.attr('data-date');
  select.from = key < select.anchor ? key : select.anchor;
  select.to   = key < select.anchor ? select.anchor : key;
  select.$cell.parent().children('[data-date]').each(function() {
    const day = this.getAttribute('data-date');
    $(this).toggleClass('is-selecting', day >= select.from && day <= select.to);
  });
};

/**
 * Release : the form of a new event opens on the dates chosen.
 *
 * @returns {void}
 */
window.dolical.calendar.selectEnd = function() {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const select = C.select;

  $(document).off('.dolicalselect');
  C.select = null;
  C.edgeStop();
  $('body').removeClass('dolical-is-selecting');
  $('.dolical-calendar .is-selecting').removeClass('is-selecting');
  if (!select || !select.active) {
    return;
  }
  if (select.$ghost) {
    select.$ghost.remove();
  }
  // The click that ends the gesture must not open a second form
  C.justDragged = true;
  setTimeout(function() {
    C.justDragged = false;
  }, 80);
  if (select.from === null) {
    return;
  }

  const params = {user: select.user || (C.state.users.length === 1 ? C.state.users[0] : config.currentUser)};
  if (select.timed) {
    const day    = U.fromDayKey(select.$cell.attr('data-date'));
    params.start = Math.floor(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, select.from).getTime() / 1000);
    params.end   = Math.floor(new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, select.to).getTime() / 1000);
  } else {
    params.allday = 1;
    params.start  = Math.floor(U.fromDayKey(select.from).getTime() / 1000);
    params.end    = Math.floor(U.addDays(U.fromDayKey(select.to), 1).getTime() / 1000) - 1;
  }
  window.dolical.eventform.open(params);
};

/**
 * The button "New event".
 *
 * @returns {void}
 */
window.dolical.calendar.createFromButton = function() {
  const C      = window.dolical.calendar;
  const config = window.dolical.util.config();
  const params = {user: C.state.users.length === 1 ? C.state.users[0] : config.currentUser};
  // Created on the displayed day when it is not today, at the next round hour
  const today = window.dolical.util.startOfDay(new Date());
  if (C.state.view === 'day' && C.state.anchor.getTime() !== today.getTime()) {
    params.start = Math.floor(C.state.anchor.getTime() / 1000) + 9 * 3600;
  }
  window.dolical.eventform.open(params);
};

/*
 * Dates of the mail the calendar is opened from (dolical_print_calendar(), its token inboxctx)
 */

/**
 * Dates written in the mail, the nearest first : none without a mail.
 *
 * @returns {Object[]} [{start, end, hasTime, excerpt}], timestamps in seconds
 */
window.dolical.calendar.mailDates = function() {
  const mail = window.dolical.util.config().mail;
  return mail && Array.isArray(mail.dates) ? mail.dates : [];
};

/**
 * The dates of the mail in the band above the calendar : those of the days shown are framed, so that the band says
 * where the calendar is (a click on one of them, the arrows, the small calendar).
 *
 * @returns {void}
 */
window.dolical.calendar.markMailDates = function() {
  const C     = window.dolical.calendar;
  const dates = C.mailDates();
  if (!dates.length) {
    return;
  }
  const range = C.range();
  $('.dolical-maildates [data-maildate]').each(function() {
    const date  = dates[parseInt($(this).attr('data-maildate'), 10)];
    const shown = !!date && new Date(date.start * 1000) >= range.start && new Date(date.start * 1000) < range.end;
    $(this).toggleClass('is-shown', shown).attr('aria-current', shown ? 'date' : null);
  });
};

/**
 * The dates of the mail on a column of the grid : a band behind the events for a date with its hours (what is already
 * there stays readable over it), a chip in the band of the whole days for a day alone. In the day view of several
 * people, in the column of the user only : the meeting is his.
 *
 * @param   {Object}  column {day, user}
 * @param   {String}  mode   'week' or 'day'
 * @param   {Boolean} allday The band of the whole days, else the column of hours
 * @returns {String}
 */
window.dolical.calendar.mailDatesHtml = function(column, mode, allday) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const dates  = C.mailDates();
  if (!dates.length || !config.canCreate || (mode === 'day' && C.state.users.length > 1 && column.user !== config.currentUser)) {
    return '';
  }

  let html = '';
  dates.forEach(function(date, index) {
    const start = new Date(date.start * 1000);
    if (!U.sameDay(start, column.day) || !!date.hasTime === allday) {
      return;
    }
    const title = U.esc(U.t('mailDatePlan'));
    if (allday) {
      html += '<button type="button" class="dolical-maildate dolical-maildate--day" data-maildate="' + index + '" title="' + title + '">'
        + '<i class="far fa-envelope-open"></i>' + U.esc(U.t('mailDate')) + '</button>';
      return;
    }
    const from = C.minuteOf(start, column.day);
    const to   = Math.max(from + 15, C.minuteOf(new Date(date.end * 1000), column.day));
    html += '<button type="button" class="dolical-maildate" data-maildate="' + index + '" title="' + title + '"'
      + ' style="--ra-top:' + (from * C.HOUR_HEIGHT / 60) + 'px;--ra-height:' + ((to - from) * C.HOUR_HEIGHT / 60) + 'px">'
      + '<span class="dolical-maildate__label"><i class="far fa-envelope-open"></i>' + U.esc(U.t('mailDate')) + '</span>'
      + '<span class="dolical-maildate__time">' + U.esc(U.time(start) + ' – ' + U.time(new Date(date.end * 1000))) + '</span></button>';
  });
  return html;
};

/**
 * A date of the mail clicked : the calendar goes to its day and the form of a new event opens on it, for the user,
 * filled from the mail (eventform.open()). A day written without hours starts at 9:00.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.calendar.planMailDate = function(event) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const config = U.config();
  const date   = C.mailDates()[parseInt($(this).attr('data-maildate'), 10)];

  event.stopPropagation();
  if (!date || !config.canCreate || C.justDragged) {
    return;
  }

  const day   = U.startOfDay(new Date(date.start * 1000));
  const range = C.range();
  if (day < range.start || day >= range.end) {
    C.state.anchor       = day;
    C.state.minicalMonth = null;
    C.render();
    C.load();
  }
  // Its hour in sight, behind the form (render() keeps the place of the page before)
  if (date.hasTime) {
    C.state.scrollTop = Math.max(0, (new Date(date.start * 1000).getHours() - 2) * C.HOUR_HEIGHT - 12);
    $('.dolical-calendar .ra-tg__scroll').scrollTop(C.state.scrollTop);
  }

  const params = {user: config.currentUser, start: date.start, end: date.end};
  if (!date.hasTime) {
    params.start = Math.floor(day.getTime() / 1000) + 9 * 3600;
    params.end   = params.start + 60 * config.defaultDuration;
  }
  window.dolical.eventform.open(params);
};

/*
 * Go to an event (dolicalindex.php?event=, and the lists that lead to an event)
 */

/**
 * What the period shown is : the view, its first day and the people. A change of it ends the highlight of an event and
 * its note.
 *
 * @returns {String}
 */
window.dolical.calendar.signature = function() {
  const C = window.dolical.calendar;
  return C.state.view + '|' + C.range().start.getTime() + '|' + C.state.users.join(',');
};

/**
 * Bring the calendar to an event : the period that holds its start, in the view and with the people already shown, its
 * hour in sight in the views of hours. Once the events of the period are there, its card opens, anchored on its
 * block, and the other events fade ; when the event is in the agenda of someone who is not shown, or hidden by a
 * filter, a note says it. The date is not kept by the browser, nor the view and the people.
 *
 * @param   {Object}  focus   The event : {id, start (timestamp), hasTime, agendas: [{id (user, team agenda < 0), name}]}
 * @param   {Object}  options {card: open its card (true by default), highlight: fade the other events until the next
 *                            click, a change of period, view or people (false by default)}
 * @returns {void}
 */
window.dolical.calendar.gotoEvent = function(focus, options) {
  const C     = window.dolical.calendar;
  const U     = window.dolical.util;
  const state = C.state;
  const start = new Date(focus.start * 1000);

  C.endFocus();
  C.hideNote();
  state.anchor       = U.startOfDay(start);
  state.minicalMonth = null;
  state.scrollTop    = null;
  // Its hour in sight, as the dates of a mail : render() keeps the place of the page before, so the page is put there
  if (focus.hasTime && (state.view === 'day' || state.view === 'week')) {
    state.scrollTop = Math.max(0, (start.getHours() - 2) * C.HOUR_HEIGHT - 12);
    $('.dolical-calendar .ra-tg__scroll').scrollTop(state.scrollTop);
  }
  state.pending = {focus: focus, options: $.extend({card: true, highlight: false}, options || {}), signature: C.signature()};
  C.render();
  C.load();
};

/**
 * The events of the period the calendar went to are there : say where the event is, highlight it, open its card.
 *
 * @returns {void}
 */
window.dolical.calendar.settleFocus = function() {
  const C       = window.dolical.calendar;
  const U       = window.dolical.util;
  const state   = C.state;
  const pending = state.pending;

  state.pending = null;
  // The person went elsewhere meanwhile
  if (!pending || pending.signature !== C.signature()) {
    return;
  }

  const focus   = pending.focus;
  const options = pending.options;
  const agendas = focus.agendas || [];
  const shown   = agendas.filter(function(agenda) {
    return state.users.indexOf(agenda.id) !== -1;
  });

  // In no agenda that is shown : the note, with the button when an agenda the user may show holds it, or the plain
  // word that no agenda he may show does. The card opens right away, centered, as it always did ; the button brings it
  // onto the block
  if (!shown.length) {
    const showable = agendas.find(function(agenda) {
      return !!C.usersById[agenda.id];
    }) || null;
    if (!agendas.length) {
      C.showNote(U.t('gotoNowhere'), null, null, focus.id);
    } else {
      const names = agendas.map(function(agenda) {
        return agenda.name;
      }).join(', ');
      C.showNote(U.t(agendas.length > 1 ? 'gotoHiddenMany' : 'gotoHidden').replace('%NAME%', names), showable, pending, focus.id);
    }
    if (options.card) {
      window.dolical.eventcard.open(focus.id, null);
    }
    return;
  }

  state.focus = {id: focus.id, highlight: !!options.highlight, signature: C.signature()};
  C.markFocus();

  const drawn = $('.dolical-calendar .dolical-event[data-id="' + focus.id + '"]').get(0) || null;
  if (drawn && state.view === 'list') {
    drawn.scrollIntoView({block: 'center'});
  }
  if (!drawn) {
    C.explainHidden(focus.id, focus);
  }
  if (options.card) {
    window.dolical.eventcard.open(focus.id, drawn);
  }
};

/**
 * The events of the period could not be loaded : the event the calendar went to is not waited for any more, which a later
 * refresh would otherwise settle by itself. Its card still opens, centered, as it did before, and says its own error.
 *
 * @returns {void}
 */
window.dolical.calendar.dropPending = function() {
  const pending = window.dolical.calendar.state.pending;
  window.dolical.calendar.state.pending = null;
  if (pending && pending.options.card) {
    window.dolical.eventcard.open(pending.focus.id, null);
  }
};

/**
 * An event of a shown agenda that is not drawn : a filter may hide it. Said only when the events of the period, asked
 * again without any filter, hold it. Behind "+N" in the month it is loaded, so it is no filter : markFocus() marks the "+N".
 *
 * @param   {Number} id    Id of the event
 * @param   {Object} focus The event, as gotoEvent() got it
 * @returns {void}
 */
window.dolical.calendar.explainHidden = function(id, focus) {
  const C       = window.dolical.calendar;
  const U       = window.dolical.util;
  const state   = C.state;
  const filters = state.filters;
  const weekday = new Date(focus.start * 1000).getDay();

  // A Saturday or a Sunday of a view that hides the weekends (the setting of the module)
  if (!U.config().showWeekends && ['week', 'team', 'month'].indexOf(state.view) !== -1 && (weekday === 0 || weekday === 6)) {
    C.showNote(U.t('gotoWeekend'), null, null, focus.id);
    return;
  }

  if (C.findEvent(id) || !(filters.hideauto || filters.hiderelaunches || filters.status !== 'all' || filters.types || filters.search)) {
    return;
  }

  const range     = C.range();
  const signature = C.signature();
  $.getJSON(U.config().urls.events, {
    start: Math.floor(range.start.getTime() / 1000),
    end: Math.floor(range.end.getTime() / 1000),
    users: state.users.join(','),
    hideauto: 0,
    hiderelaunches: 0,
    status: 'all',
    types: '',
    search: ''
  }).done(function(response) {
    const found = response && response.success && response.events.some(function(event) {
      return event.id === id;
    });
    if (found && state.focus && state.focus.id === id && C.signature() === signature) {
      C.showNote(U.t('gotoFilter'), null, null, id);
    }
  });
};

/**
 * Mark the event the calendar went to : every block of it stays as it is, the others fade when it is highlighted. In the
 * month, an event behind "+N" is not drawn : the "+N" of its days is marked.
 *
 * @returns {void}
 */
window.dolical.calendar.markFocus = function() {
  const C         = window.dolical.calendar;
  const U         = window.dolical.util;
  const state     = C.state;
  const $calendar = $('.dolical-calendar');

  $calendar.removeClass('has-goto').find('.is-goto').removeClass('is-goto');
  // The note that says why the event is not in sight goes once it is (a filter taken off, an agenda ticked by hand)
  if (state.note && state.note.eventId && $calendar.find('.dolical-event[data-id="' + state.note.eventId + '"]').length) {
    C.hideNote();
  }
  if (!state.focus) {
    return;
  }

  const $mine = $calendar.find('.dolical-event[data-id="' + state.focus.id + '"]');
  $mine.addClass('is-goto');
  // Nothing to set apart when the event is not drawn : everything would fade
  $calendar.toggleClass('has-goto', state.focus.highlight && $mine.length > 0);
  if ($mine.length || state.view !== 'month') {
    return;
  }

  const event = C.findEvent(state.focus.id);
  if (!event) {
    return;
  }
  C.range().days.forEach(function(day) {
    if (C.onDay(event, day) && C.eventsOf(day, 0).indexOf(event) >= U.config().monthMaxEvents) {
      $calendar.find('.ra-month__cell[data-date="' + U.dayKey(day) + '"] .ra-month__more').addClass('is-goto');
    }
  });
};

/**
 * End the highlight of the event the calendar went to : at the next click in the calendar, a change of period, view or
 * people.
 *
 * @returns {void}
 */
window.dolical.calendar.endFocus = function() {
  const C = window.dolical.calendar;
  if (!C.state) {
    return;
  }
  C.state.focus   = null;
  C.state.pending = null;
  $('.dolical-calendar').removeClass('has-goto').find('.is-goto').removeClass('is-goto');
};

/**
 * Tell above the calendar why the event is not in sight.
 *
 * @param   {String}      text     Message
 * @param   {Object|null} showable Agenda the user may show : {id, name}, null for none
 * @param   {Object|null} pending  What to do once the agenda is shown, null for nothing
 * @param   {Number}      eventId  The event the note is about : the note goes once it is drawn
 * @returns {void}
 */
window.dolical.calendar.showNote = function(text, showable, pending, eventId) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  let html = '<span class="dolical-gotonote__text">' + U.esc(text) + '</span>';
  if (showable) {
    html += '<button type="button" class="dolical-btn dolical-btn--small dolical-btn--primary" data-goto-show="' + showable.id + '">'
      + '<i class="far fa-eye"></i>' + U.esc(U.t('gotoShow').replace('%NAME%', showable.name)) + '</button>';
  }
  html += '<button type="button" class="dolical-gotonote__close" data-goto-close aria-label="' + U.esc(U.t('gotoClose')) + '">&times;</button>';

  $('.dolical-gotonote').html(html).prop('hidden', false);
  C.state.note = {signature: C.signature(), pending: pending, eventId: eventId};
};

/**
 * Remove the note above the calendar.
 *
 * @returns {void}
 */
window.dolical.calendar.hideNote = function() {
  $('.dolical-gotonote').prop('hidden', true).empty();
  window.dolical.calendar.state.note = null;
};

/**
 * The button of the note : show the agenda like a tick in the list of people (kept by the browser), then go on with the
 * event as it was asked : highlighted, its card open.
 *
 * @returns {void}
 */
window.dolical.calendar.showGotoAgenda = function() {
  const C       = window.dolical.calendar;
  const state   = C.state;
  const id      = parseInt($(this).attr('data-goto-show'), 10);
  const pending = state.note ? state.note.pending : null;

  C.hideNote();
  if (!pending) {
    return;
  }
  C.setUsers(state.users.concat([id]));
  state.pending = {focus: pending.focus, options: pending.options, signature: C.signature()};
};

/*
 * Drag and drop
 */

/**
 * Start to drag an event, or to stretch it by its bottom edge. With a finger, after a long press only (dragHold()) :
 * before, the gesture scrolls the page or taps the event.
 *
 * @param   {PointerEvent} event Pointer
 * @returns {void}
 */
window.dolical.calendar.dragStart = function(event) {
  const C     = window.dolical.calendar;
  const touch = event.pointerType !== 'mouse';
  // A second finger while one holds an event : the first one keeps it
  if (event.button !== 0 || (touch && C.drag && C.drag.touch)) {
    return;
  }
  const $element = $(this);
  const calendarEvent = C.findEvent(parseInt($element.attr('data-id'), 10));
  if (!calendarEvent || !calendarEvent.editable || $element.attr('data-kind') === 'list') {
    return;
  }

  const kind = $element.attr('data-kind');
  let grab   = 0;
  if (kind === 'timed') {
    const column = $element.closest('.ra-tg__col');
    const day    = window.dolical.util.fromDayKey(column.attr('data-date'));
    grab = (event.clientY - column[0].getBoundingClientRect().top) * 60 / C.HOUR_HEIGHT - C.minuteOf(calendarEvent.s, day);
  }

  // The person of the column or of the cell : in a week, a drawing stands for someone in a column of everybody, and
  // moving it in time must not take the event away from that person
  const fromUser = parseInt($element.parent().closest('[data-user]').attr('data-user'), 10) || 0;

  C.drag = {
    event: calendarEvent,
    $element: $element,
    kind: kind,
    resize: $(event.target).closest('.ra-block__resize').length > 0,
    startX: event.clientX,
    startY: event.clientY,
    grab: grab,
    fromUser: fromUser,
    toUser: fromUser,
    start: calendarEvent.s,
    end: calendarEvent.e,
    active: false,
    $ghost: null,
    $target: null,
    $keep: null,
    pointerId: event.pointerId,
    touch: touch,
    held: false,
    timer: null
  };

  if (touch) {
    C.drag.timer = setTimeout(C.dragHold, C.HOLD_DELAY);
  } else {
    event.preventDefault();
  }
  $(document).off('.dolicaldrag').on('pointermove.dolicaldrag', C.dragMove).on('pointerup.dolicaldrag pointercancel.dolicaldrag', C.dragEnd);
};

/**
 * A finger stayed on an event : the event is lifted, it now follows the finger, and the page no longer scrolls.
 * Also called by the long press menu of the phone (shortcuts.eventMenu()), which may come first.
 *
 * @returns {void}
 */
window.dolical.calendar.dragHold = function() {
  const drag = window.dolical.calendar.drag;
  if (!drag || !drag.touch || drag.held) {
    return;
  }
  clearTimeout(drag.timer);
  drag.held = true;
  drag.$element.addClass('is-held');
  if (navigator.vibrate) {
    navigator.vibrate(15);
  }
};

/**
 * Forget a press on an event that did not become a drag.
 *
 * @returns {void}
 */
window.dolical.calendar.dragCancel = function() {
  const C    = window.dolical.calendar;
  const drag = C.drag;
  $(document).off('.dolicaldrag');
  C.drag = null;
  C.edgeStop();
  if (drag) {
    clearTimeout(drag.timer);
    drag.$element.removeClass('is-held');
    if (drag.$keep) {
      drag.$keep.remove();
    }
  }
};

/**
 * Follow the pointer.
 *
 * @param   {PointerEvent} event Pointer
 * @returns {void}
 */
window.dolical.calendar.dragMove = function(event) {
  const C    = window.dolical.calendar;
  const U    = window.dolical.util;
  const drag = C.drag;
  if (!drag || event.pointerId !== drag.pointerId) {
    return;
  }
  // A finger that moves before the long press scrolls the page : not a drag
  if (drag.touch && !drag.held) {
    if (Math.abs(event.clientX - drag.startX) + Math.abs(event.clientY - drag.startY) > 10) {
      C.dragCancel();
    }
    return;
  }

  if (!drag.active) {
    if (Math.abs(event.clientX - drag.startX) + Math.abs(event.clientY - drag.startY) < 5) {
      return;
    }
    drag.active = true;
    drag.$element.addClass('is-dragging');
    $('body').addClass('dolical-is-dragging');
    window.dolical.eventcard.close();
    if (drag.kind === 'chip') {
      drag.$ghost = drag.$element.clone().addClass('ra-ghost').appendTo('body');
    }
  }
  // Stretched, an event stays on its day : the calendar scrolls, its pages do not turn
  C.edgeFollow(event.clientX, event.clientY, drag.resize ? 'stretch' : 'move');

  const duration = drag.event.e - drag.event.s;
  const snap     = function(minutes) {
    return Math.round(minutes / C.SNAP) * C.SNAP;
  };

  if (drag.kind === 'timed' && drag.resize) {
    const column = drag.$element.closest('.ra-tg__col');
    const day    = U.fromDayKey(column.attr('data-date'));
    const top    = C.minuteOf(drag.event.s, day);
    const bottom = Math.min(1440, Math.max(top + C.SNAP, snap((event.clientY - column[0].getBoundingClientRect().top) * 60 / C.HOUR_HEIGHT)));
    drag.end = new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, bottom);
    drag.$element[0].style.setProperty('--ra-height', ((bottom - top) * C.HOUR_HEIGHT / 60) + 'px');
    drag.$element.find('.ra-block__time').text(U.time(drag.event.s) + ' – ' + U.time(drag.end));
    return;
  }

  if (drag.kind === 'timed') {
    let column = null;
    $('.dolical-calendar .ra-tg__col').each(function() {
      const rect = this.getBoundingClientRect();
      if (event.clientX >= rect.left && event.clientX < rect.right) {
        column = this;
      }
    });
    if (!column) {
      return;
    }
    const rect    = column.getBoundingClientRect();
    const day     = U.fromDayKey(column.getAttribute('data-date'));
    const minutes = Math.max(0, Math.min(1440 - C.SNAP, snap((event.clientY - rect.top) * 60 / C.HOUR_HEIGHT - drag.grab)));
    drag.start  = new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, minutes);
    drag.end    = new Date(drag.start.getTime() + duration);
    drag.toUser = parseInt(column.getAttribute('data-user'), 10) || 0;
    if (drag.$element.parent()[0] !== column) {
      drag.$element.appendTo(column);
    }
    drag.$element.addClass('is-moving');
    drag.$element[0].style.setProperty('--ra-top', (minutes * C.HOUR_HEIGHT / 60) + 'px');
    drag.$element.find('.ra-block__time').text(U.time(drag.start) + ' – ' + U.time(drag.end));
    return;
  }

  // Chips : a ghost follows the pointer, the cell under it is the target
  drag.$ghost.css({left: event.clientX + 8, top: event.clientY + 8});
  drag.$ghost.hide();
  const below = document.elementFromPoint(event.clientX, event.clientY);
  drag.$ghost.show();
  const $target = $(below).closest('.dolical-calendar .ra-droppable');
  $('.ra-droppable.is-drop-target').removeClass('is-drop-target');
  drag.$target = $target.length ? $target.addClass('is-drop-target') : null;
};

/**
 * Drop : send the new place of the event.
 *
 * @returns {void}
 */
window.dolical.calendar.dragEnd = function(event) {
  const C    = window.dolical.calendar;
  const U    = window.dolical.util;
  const drag = C.drag;
  // Another finger lifted : the one holding the event goes on
  if (drag && event && event.pointerId !== drag.pointerId) {
    return;
  }

  C.dragCancel();
  $('body').removeClass('dolical-is-dragging');
  if (drag && drag.held) {
    // The touch that held the event ends without the click or the mouse events of a tap (touchend listener of init())
    C.touchUsed = true;
    setTimeout(function() {
      C.touchUsed = false;
    }, 600);
  }
  if (!drag || !drag.active) {
    // Held then lifted without moving : the menu of the event, as the right click of a mouse
    if (drag && drag.held && event && event.type === 'pointerup') {
      drag.$element.trigger($.Event('contextmenu', {clientX: event.clientX, clientY: event.clientY}));
    }
    return;
  }

  // The click that ends a drag must not open the card
  C.justDragged = true;
  setTimeout(function() {
    C.justDragged = false;
  }, 80);

  if (drag.$ghost) {
    drag.$ghost.remove();
  }
  $('.ra-droppable.is-drop-target').removeClass('is-drop-target');

  if (drag.kind === 'chip') {
    if (!drag.$target) {
      C.render();
      return;
    }
    const day = U.fromDayKey(drag.$target.attr('data-date'));
    const shift = Math.round((day - U.startOfDay(drag.event.s)) / 86400000);
    drag.start  = U.addDays(drag.event.s, shift);
    drag.end    = U.addDays(drag.event.e, shift);
    drag.toUser = parseInt(drag.$target.attr('data-user'), 10) || 0;
  }

  const unchanged = drag.start.getTime() === drag.event.s.getTime() && drag.end.getTime() === drag.event.e.getTime() && drag.toUser === drag.fromUser;
  if (unchanged) {
    C.render();
    return;
  }

  // Drawn at once at its new place, put back by the reload if the server refuses
  const moved = drag.event;
  moved.s = drag.start;
  moved.e = drag.end;
  if (drag.toUser && drag.fromUser && drag.toUser !== drag.fromUser) {
    moved.userIds = moved.userIds.filter(function(id) {
      return id !== drag.fromUser;
    }).concat([drag.toUser]);
    if (moved.ownerId === drag.fromUser) {
      moved.ownerId = drag.toUser;
    }
  }
  // Dropped on another page (edgeTurn()) : the events loaded there do not have it yet
  const index = C.state.events.findIndex(function(loaded) {
    return loaded.id === moved.id;
  });
  if (index === -1) {
    C.state.events.push(moved);
  } else {
    C.state.events[index] = moved;
  }
  C.render();

  const send = function(fields) {
    let asking = false;
    U.post($.extend({
      action: 'move',
      id: moved.id,
      start: Math.floor(drag.start.getTime() / 1000),
      end: Math.floor(drag.end.getTime() / 1000),
      allday: moved.allDay ? 1 : 0,
      from_user: drag.fromUser,
      to_user: drag.toUser
    }, fields)).done(function(response) {
      // People answered for the date it leaves : nothing moved yet, the user says whether to tell them
      if (response && response.guests) {
        asking = true;
        U.askGuests(response.guests, function(notify) {
          send({notify: notify ? 1 : 0});
        }, function() {
          C.load(true);
        });
        return;
      }
      if (response && response.success) {
        // A date of a series moves alone : the others stay where they are
        const parts = [U.t(response.occurrence ? 'movedOccurrence' : 'moved')];
        if (response.sent > 0) {
          parts.push(U.t('invitationsSent', response.sent));
        }
        const warnings = response.warnings || [];
        U.toast(parts.concat(warnings).join(' · '), warnings.length ? 'error' : '');
      } else {
        U.toast((response && response.error) || U.t('error'), 'error');
      }
    }).fail(function(xhr) {
      U.toast(U.xhrError(xhr), 'error');
    }).always(function() {
      if (!asking) {
        C.load(true);
      }
    });
  };
  send({ask: 1});
};

/**
 * The calendar is about to be drawn again during a drag : the event a finger holds stays in the document, out of sight.
 * Once it left the document, its touches no longer reach the listener of event() that stops the page from scrolling :
 * the browser takes the gesture back (pointercancel), and the event drops where the finger was. Not an event that is
 * stretched, which needs its column.
 *
 * @returns {void}
 */
window.dolical.calendar.dragKeep = function() {
  const drag = window.dolical.calendar.drag;
  if (!drag.touch || drag.resize) {
    return;
  }
  if (!drag.$keep) {
    drag.$keep = $('<div class="dolical-drag-keep" aria-hidden="true" hidden></div>').appendTo('body');
  }
  drag.$keep.append(drag.$element);
};

/**
 * The calendar drawn again during a drag : its new copy of the dragged event looks like the one left behind (a chip
 * fades, a block that moves is not drawn twice), then the event goes under the pointer in the new drawing.
 *
 * @returns {void}
 */
window.dolical.calendar.dragRedrawn = function() {
  const C    = window.dolical.calendar;
  const drag = C.drag;
  $('.dolical-calendar .dolical-event[data-id="' + drag.event.id + '"]').not(drag.$element).filter(function() {
    return (parseInt($(this).parent().closest('[data-user]').attr('data-user'), 10) || 0) === drag.fromUser;
  }).addClass(drag.kind === 'chip' ? 'is-dragging' : 'is-drag-copy');
  if (C.edge) {
    C.dragMove({pointerId: drag.pointerId, clientX: C.edge.x, clientY: C.edge.y});
  }
};

/*
 * Edges of the calendar during a drag : it scrolls near its top and its bottom, and a bar on each side turns to the
 * page before or after when the pointer stays on it (setup : DOLICAL_DRAG_PAGE_DELAY)
 */

/**
 * Height of the band, at the top and at the bottom of the calendar, where a drag scrolls it, in pixels.
 *
 * @type {Number}
 */
window.dolical.calendar.EDGE_ZONE = 48;

/**
 * Fastest scroll of a drag at the top or the bottom of the calendar, in pixels per frame.
 *
 * @type {Number}
 */
window.dolical.calendar.EDGE_SPEED = 16;

/**
 * Width of the bars that turn the pages, in pixels (css : .dolical-edge).
 *
 * @type {Number}
 */
window.dolical.calendar.EDGE_BAR = 40;

/**
 * How long an element dragged from elsewhere is still followed once the browser stops telling where it is, in
 * milliseconds : it left the window, or was dropped outside of it. A pointer that does not move is told again every
 * 350 ms or so, up to 550 ms (HTML standard), often much more often.
 *
 * @type {Number}
 */
window.dolical.calendar.EDGE_DROP_TIMEOUT = 1000;

/**
 * Drag followed at the edges : pointer, kind of drag, bar under the pointer and since when, next frame.
 *
 * @type {Object|null}
 */
window.dolical.calendar.edge = null;

/**
 * Follow the pointer of a drag. An element from elsewhere comes from the page around the calendar : nothing scrolls or
 * turns until it has been well inside the calendar, away from the bars and the bands it passes over to come in.
 *
 * @param   {Number} clientX Pointer
 * @param   {Number} clientY Pointer
 * @param   {String} source  'move' (an event of the calendar), 'stretch' (its bottom edge), 'select' (the dates of a
 *                           new event) or 'drop' (an element from elsewhere) : 'move' and 'drop' turn the pages
 * @returns {void}
 */
window.dolical.calendar.edgeFollow = function(clientX, clientY, source) {
  const C = window.dolical.calendar;
  if (!C.edge) {
    C.edge = {side: 0, since: 0, frame: 0, entered: source !== 'drop', key: ''};
  }
  C.edge.x      = clientX;
  C.edge.y      = clientY;
  C.edge.source = source;
  C.edge.seen   = performance.now();
  if (!C.edge.frame) {
    C.edge.frame = window.requestAnimationFrame(C.edgeTick);
  }
};

/**
 * The drag is over : the bars go away, the calendar stops scrolling.
 *
 * @returns {void}
 */
window.dolical.calendar.edgeStop = function() {
  const C = window.dolical.calendar;
  if (C.edge && C.edge.frame > 0) {
    window.cancelAnimationFrame(C.edge.frame);
  }
  C.edge = null;
  $('.dolical-edge').removeClass('is-on is-armed is-flash').find('.dolical-edge__fill').css('height', '');
  $('.dolical-edge-scroll').removeClass('is-on');
};

/**
 * Visible part of the calendar, under its sticky heads : where a drag scrolls it and where the bars stand.
 *
 * @returns {Object|null} {top, bottom, left, right, inner}, inner being where the days start (after the hours or the
 *                        people), null when no view is drawn
 */
window.dolical.calendar.edgeBox = function() {
  const calendar = document.querySelector('.dolical-calendar');
  if (!calendar || !calendar.querySelector('[data-date]')) {
    return null;
  }
  const rect = calendar.getBoundingClientRect();
  const box  = {
    top: Math.max(rect.top, 0),
    bottom: Math.min(rect.bottom, window.innerHeight),
    left: rect.left,
    right: rect.right,
    inner: rect.left
  };
  const head = calendar.querySelector('.ra-tg__sticky, .ra-team__corner');
  if (head) {
    box.top = Math.max(box.top, head.getBoundingClientRect().bottom);
  }
  const gutter = calendar.querySelector('.ra-tg__head > .ra-tg__gutter, .ra-team__corner');
  if (gutter) {
    box.inner = gutter.getBoundingClientRect().right;
  }
  // Not over the scroll bar of the box that scrolls
  const scroller = calendar.querySelector('.ra-tg__scroll, .ra-team') || calendar;
  box.right -= scroller.offsetWidth - scroller.clientWidth;
  return box.bottom - box.top > 2 * window.dolical.calendar.EDGE_ZONE ? box : null;
};

/**
 * Scroll what can scroll under the pointer : the hours or the people, then the calendar, then the page when the
 * calendar goes past the window.
 *
 * @param   {Number}  step Pixels, up when negative
 * @returns {Boolean}      Whether something scrolled
 */
window.dolical.calendar.edgeScroll = function(step) {
  const calendar = document.querySelector('.dolical-calendar');
  const boxes    = [calendar.querySelector('.ra-tg__scroll, .ra-team'), calendar];
  for (let i = 0; i < boxes.length; i++) {
    if (boxes[i]) {
      const before = boxes[i].scrollTop;
      boxes[i].scrollTop = before + step;
      if (boxes[i].scrollTop !== before) {
        return true;
      }
    }
  }
  const rect = calendar.getBoundingClientRect();
  if ((step > 0 && rect.bottom > window.innerHeight) || (step < 0 && rect.top < 0)) {
    const before = window.scrollY;
    window.scrollBy(0, step);
    return window.scrollY !== before;
  }
  return false;
};

/**
 * Each frame of a drag : scroll near the top or the bottom, faster closer to the edge ; count the time on a bar and
 * turn the page when it is over, again and again while the pointer stays there.
 *
 * @param   {Number} now Time of the frame
 * @returns {void}
 */
window.dolical.calendar.edgeTick = function(now) {
  const C    = window.dolical.calendar;
  const edge = C.edge;
  if (!edge) {
    return;
  }
  // Busy : a drag that this frame follows does not ask for another one
  edge.frame = -1;

  const alive = {
    move: C.drag && C.drag.active,
    stretch: C.drag && C.drag.active,
    select: C.select && C.select.active,
    drop: performance.now() - edge.seen < C.EDGE_DROP_TIMEOUT
  }[edge.source];
  if (!alive) {
    C.edgeStop();
    return;
  }

  const box   = C.edgeBox();
  const pages = edge.source === 'move' || edge.source === 'drop';
  let step    = 0;
  let side    = 0;
  if (box) {
    const zone = C.EDGE_ZONE;
    if (!edge.entered && edge.x > box.inner + C.EDGE_BAR && edge.x < box.right - C.EDGE_BAR && edge.y > box.top + zone && edge.y < box.bottom - zone) {
      edge.entered = true;
    }
    if (edge.entered && edge.x >= box.left && edge.x <= box.right) {
      if (edge.y < box.top + zone && edge.y >= box.top - zone) {
        step = -C.EDGE_SPEED * Math.min(1, (box.top + zone - edge.y) / zone);
      } else if (edge.y > box.bottom - zone && edge.y <= box.bottom + zone) {
        step = C.EDGE_SPEED * Math.min(1, (edge.y - box.bottom + zone) / zone);
      }
    }
    if (pages && edge.entered && edge.y >= box.top && edge.y <= box.bottom) {
      if (edge.x >= box.inner && edge.x < box.inner + C.EDGE_BAR) {
        side = -1;
      } else if (edge.x > box.right - C.EDGE_BAR && edge.x <= box.right) {
        side = 1;
      }
    }
  }

  // The event, the dates or the cell under the pointer follow what scrolled under it. The browser does it for an
  // element from elsewhere, telling again where it is (dropOver())
  const scrolled = step !== 0 && C.edgeScroll(Math.round(step) || Math.sign(step));
  if (scrolled && C.drag && (edge.source === 'move' || edge.source === 'stretch')) {
    C.dragMove({pointerId: C.drag.pointerId, clientX: edge.x, clientY: edge.y});
  } else if (scrolled && C.select) {
    C.selectMove({clientX: edge.x, clientY: edge.y, preventDefault: function() {}});
  }

  if (side !== edge.side) {
    edge.side  = side;
    edge.since = now;
  }
  const delay = window.dolical.util.config().dragPageDelay;
  C.edgeDraw(box, pages && edge.entered, scrolled ? Math.sign(step) : 0, side, side ? (now - edge.since) / delay : 0);
  if (side && now - edge.since >= delay) {
    edge.since = now;
    C.edgeTurn(side);
  }

  if (C.edge === edge) {
    edge.frame = window.requestAnimationFrame(C.edgeTick);
  }
};

/**
 * Draw the bars and the scrolling bands over the calendar : made the first time, then moved with it.
 *
 * @param   {Object|null} box      Visible part of the calendar (edgeBox())
 * @param   {Boolean}     bars     Whether the bars show
 * @param   {Number}      scroll   Scrolling up (-1), down (1) or not (0)
 * @param   {Number}      side     Bar under the pointer : before (-1), after (1) or none (0)
 * @param   {Number}      progress Part of the delay spent on that bar
 * @returns {void}
 */
window.dolical.calendar.edgeDraw = function(box, bars, scroll, side, progress) {
  const C = window.dolical.calendar;
  const U = window.dolical.util;
  if (!$('.dolical-edge').length) {
    let html = '';
    [['prev', 'left'], ['next', 'right']].forEach(function(names) {
      html += '<div class="dolical-edge dolical-edge--' + names[0] + '" aria-hidden="true"><span class="dolical-edge__fill"></span>'
        + '<i class="fas fa-chevron-' + names[1] + '"></i><span class="dolical-edge__label"><span class="dolical-edge__what"></span>'
        + '<span class="dolical-edge__target"></span></span></div>';
    });
    [['up', 'up'], ['down', 'down']].forEach(function(names) {
      html += '<div class="dolical-edge-scroll dolical-edge-scroll--' + names[0] + '" aria-hidden="true"><i class="fas fa-chevron-' + names[1] + '"></i></div>';
    });
    $('body').append(html);
  }

  const $prev = $('.dolical-edge--prev');
  const $next = $('.dolical-edge--next');
  const $up   = $('.dolical-edge-scroll--up');
  const $down = $('.dolical-edge-scroll--down');
  if (!box) {
    $('.dolical-edge, .dolical-edge-scroll').removeClass('is-on');
    return;
  }

  // The words change with the view and the page only
  const key = C.state.view + C.state.anchor.getTime();
  if (bars && C.edge.key !== key) {
    C.edge.key = key;
    const period = {day: 'Day', month: 'Month'}[C.state.view] || 'Week';
    $prev.find('.dolical-edge__what').text(U.t('edgePrevious' + period));
    $prev.find('.dolical-edge__target').text(' · ' + C.edgeTitle(-1));
    $next.find('.dolical-edge__what').text(U.t('edgeNext' + period));
    $next.find('.dolical-edge__target').text(' · ' + C.edgeTitle(1));
  }
  $prev.toggleClass('is-on', bars).toggleClass('is-armed', side === -1).css({top: box.top, height: box.bottom - box.top, left: box.inner});
  $next.toggleClass('is-on', bars).toggleClass('is-armed', side === 1).css({top: box.top, height: box.bottom - box.top, left: box.right - C.EDGE_BAR});
  $prev.find('.dolical-edge__fill').css('height', side === -1 ? Math.min(100, progress * 100) + '%' : '');
  $next.find('.dolical-edge__fill').css('height', side === 1 ? Math.min(100, progress * 100) + '%' : '');
  $up.toggleClass('is-on', scroll < 0).css({top: box.top, left: box.left, width: box.right - box.left});
  $down.toggleClass('is-on', scroll > 0).css({top: box.bottom - 40, left: box.left, width: box.right - box.left});
};

/**
 * First day of the page before or after the displayed one.
 *
 * @param   {Number} direction -1 before, 1 after
 * @returns {Date}
 */
window.dolical.calendar.edgeAnchor = function(direction) {
  const C      = window.dolical.calendar;
  const anchor = C.state.anchor;
  if (C.state.view === 'month') {
    return new Date(anchor.getFullYear(), anchor.getMonth() + direction, 1);
  }
  return window.dolical.util.addDays(anchor, direction * (C.state.view === 'day' ? 1 : 7));
};

/**
 * Short title of the page before or after the displayed one, for its bar.
 *
 * @param   {Number} direction -1 before, 1 after
 * @returns {String}
 */
window.dolical.calendar.edgeTitle = function(direction) {
  const C      = window.dolical.calendar;
  const U      = window.dolical.util;
  const anchor = C.edgeAnchor(direction);
  if (C.state.view === 'month') {
    return U.format(anchor, {month: 'long', year: 'numeric'});
  }
  if (C.state.view === 'day') {
    return U.format(anchor, {weekday: 'short', day: 'numeric', month: 'short'});
  }
  // Short enough for the height of a bar : « 21 – 27 déc. », the month twice only when it changes
  const start = U.startOfWeek(anchor);
  const last  = U.addDays(start, U.config().showWeekends ? 6 : 4);
  const first = start.getMonth() === last.getMonth() ? String(start.getDate()) : U.format(start, {day: 'numeric', month: 'short'});
  return first + ' – ' + U.format(last, {day: 'numeric', month: 'short'});
};

/**
 * Turn to the page before or after during a drag, the hours kept where they are : drawn at once, then with its events.
 *
 * @param   {Number} direction -1 before, 1 after
 * @returns {void}
 */
window.dolical.calendar.edgeTurn = function(direction) {
  const C = window.dolical.calendar;
  C.state.anchor       = C.edgeAnchor(direction);
  C.state.minicalMonth = null;
  C.render();
  C.load();
  $('.dolical-calendar').children().first().addClass('ra-turned');
  const $bar = $('.dolical-edge--' + (direction < 0 ? 'prev' : 'next')).removeClass('is-flash');
  void $bar[0].offsetWidth;
  $bar.addClass('is-flash');
};
