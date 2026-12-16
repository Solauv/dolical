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
 * \file    js/modules/plan.js
 * \ingroup dolical
 * \brief   Window that plans the interventions, opened on the card of a proposal or over the calendar : the blocks to
 *          place on the side, the week beside them. A click on a slot places the block chosen, or it is dragged there ;
 *          placed, it is dragged elsewhere, or clicked : its card changes its date and its person, cuts it or takes it
 *          back. On an event already there, the block takes its date : no other event is made. Every gesture is saved at
 *          once.
 */

'use strict';

window.dolical.plan = {
  /**
   * Steps of the pointer and of a cut, and height of an hour at least : minutes, minutes, pixels.
   */
  SNAP: 30,
  STEP: 15,
  MIN_HOUR: 34,

  /**
   * Lines to plan, proposal opened (0 : all of them), line clicked, line of the last block placed, people the blocks are
   * placed for (agendas displayed, in the order they were chosen), the first of them and their events. lineDone : the
   * line clicked has no block left to place.
   */
  lines: [],
  focus: 0,
  line: 0,
  last: 0,
  lineDone: false,
  people: [],
  person: 0,
  events: [],

  /**
   * First day displayed, hours displayed, height of an hour in pixels.
   */
  day: null,
  from: 8,
  to: 19,
  hour: 40,

  /**
   * Block chosen, block whose cuts are proposed, event being cut, block held by the pointer.
   */
  selected: '',
  opened: '',
  cutting: 0,
  drag: null,

  /**
   * Event already in the calendar the block chosen may be placed on, once clicked : {item, block, slot}.
   */
  fitting: null,

  /**
   * Whether the calendar changed, and number of the last request of events.
   */
  changed: false,
  request: 0,

  /**
   * What is typed to find a proposal, and what the last gesture is undone by.
   */
  search: '',
  undo: null,

  /**
   * Lines planned since the window is open, block opened in its card, block to light once drawn, time before which a
   * click is the second one of a double click, whether the history of the browser has an entry for the window, and where
   * the page behind it was.
   */
  touched: [],
  carded: 0,
  lit: 0,
  quiet: 0,
  pushed: false,
  scroll: 0,

  /**
   * Time a finger stays on a block to hold it, in milliseconds.
   *
   * @type {Number}
   */
  HOLD: 350
};

/**
 * Init : the buttons that open the window.
 *
 * @returns {void}
 */
window.dolical.plan.init = function() {
  const P = window.dolical.plan;

  $(document).on('click', '.dolical-plan-line a[data-line]', function(event) {
    // A new tab asked for : the link does it
    if (event.ctrlKey || event.metaKey || event.shiftKey) {
      return;
    }
    event.preventDefault();
    P.open(parseInt(this.getAttribute('data-line'), 10) || 0, this.getAttribute('data-url'), this.href);
  });
  $(document).on('click', '.dolical-plan-open', function() {
    P.open(0);
  });
  P.event();

  const config = window.dolical.util.config();
  if (config.planLine > 0) {
    P.open(config.planLine);
  } else if (!config.urls || !config.urls.events) {
    // No calendar in this page : its configuration comes with the window
    window.dolical.util.configCache = null;
  }
};

/**
 * Events of the window.
 *
 * @returns {void}
 */
window.dolical.plan.event = function() {
  const P = window.dolical.plan;

  $(document).on('click', '.dolical-plan__close', P.close);
  $(document).on('click', '.dolical-plan [data-plan-nav]', function() {
    P.go(this.getAttribute('data-plan-nav'));
  });
  $(document).on('click', '.dolical-plan__pick', function() {
    const input = $('.dolical-plan__pickdate')[0];
    input.value = window.dolical.util.dayKey(P.day);
    if (typeof input.showPicker === 'function') {
      input.showPicker();
    } else {
      input.focus();
      input.click();
    }
  });
  $(document).on('change', '.dolical-plan__pickdate', function() {
    if (this.value) {
      P.day    = P.firstDay(window.dolical.util.fromDayKey(this.value));
      P.events = [];
      P.loadEvents();
    }
  });
  $(document).on('input', '.dolical-plan__search', function() {
    P.search = this.value.trim().toLowerCase();
    P.drawSide();
  });
  $(document).on('click', '.dolical-plan__undo', function() {
    const undo = P.undo;
    P.hideNotice();
    if (undo) {
      undo();
    }
  });
  $(document).on('change', '.dolical-plan__person', function() {
    P.setPeople(P.ordered(P.people, $(this).val()));
    window.dolical.util.save('planPeople', P.people);
    P.events = [];
    P.drawSide();
    P.loadEvents();
  });

  // The blocks to place
  $(document).on('click', '.dolical-plan__block', P.choose);
  $(document).on('click', '.dolical-plan__placed', function() {
    P.show(new Date(parseInt(this.getAttribute('data-start'), 10) * 1000), parseInt(this.getAttribute('data-event'), 10));
  });
  $(document).on('click', '.dolical-plan__event.is-own', function() {
    if (!P.cutting && Date.now() - (P.draggedAt || 0) > 300 && Date.now() > P.quiet) {
      P.openCard(parseInt(this.getAttribute('data-event'), 10));
    }
  });
  $(document).on('click', '.dolical-plan [data-plan="parts"]', function(event) {
    event.stopPropagation();
    const key = $(this).closest('.dolical-plan__block').attr('data-key');
    P.opened  = P.opened === key ? '' : key;
    P.drawSide();
  });
  $(document).on('click', '.dolical-plan [data-parts]', function(event) {
    event.stopPropagation();
    const block = P.block($(this).closest('.dolical-plan__block').attr('data-key'));
    if (block) {
      P.last   = block.line.id;
      P.opened = '';
      P.send({action: 'cut', line: block.line.id, unit: block.unit, piece: block.piece, parts: this.getAttribute('data-parts')});
    }
  });
  $(document).on('click', '.dolical-plan [data-plan="join"]', function(event) {
    event.stopPropagation();
    const block = P.block($(this).closest('.dolical-plan__block').attr('data-key'));
    if (block) {
      P.send({action: 'join', line: block.line.id, unit: block.unit});
    }
  });

  // The week
  $(document).on('pointerdown', '.dolical-plan__block, .dolical-plan__event.is-own', P.press);
  $(document).on('click', '.dolical-plan__col, .dolical-plan__event--day.is-fit', P.clickWeek);
  $(document).on('click', '.dolical-plan [data-fit]', function() {
    P.fitAction(this.getAttribute('data-fit'));
  });
  $(document).on('pointermove', '.dolical-plan__week', P.hover);
  $(document).on('pointerleave', '.dolical-plan__week', function() {
    if (!P.drag) {
      P.clearGhost();
      if (!P.fitting) {
        P.aim(null);
      }
    }
  });
  // The card of a block placed : its people first, the ones kept stay in their order
  $(document).on('change', '.dolical-plan [data-card-field="person"]', function() {
    const $card  = $('.dolical-plan__card');
    const people = P.ordered($card.data('people') || [], $(this).val());
    $card.data('people', people);
    if (!P.sameSet(people, ($(this).val() || []).map(Number))) {
      $(this).val(people.map(String)).trigger('change.select2');
    }
  });
  $(document).on('click', '.dolical-plan [data-card]', function() {
    P.cardAction(this.getAttribute('data-card'));
  });
  $(document).on('input change', '.dolical-plan [data-card-field]', function() {
    $('.dolical-plan').toggleClass('is-dirty', P.isDirty());
  });
  $(document).on('keydown', '.dolical-plan [data-card-field]', function(event) {
    if (event.key === 'Enter') {
      P.cardAction('save');
    }
  });
  $(document).on('pointerdown', '.dolical-plan', function(event) {
    if ((P.carded || P.fitting) && !$(event.target).closest('.dolical-plan__card, .dolical-plan__fit, .dolical-plan__event.is-own, .dolical-plan__placed, .dolical-plan__close, .select2-container').length) {
      P.cardAction('close');
      // This press closes the card, it places nothing
      P.quiet = Date.now() + 400;
    }
  });
  // A finger that holds a block moves it : the week must not scroll under it (a listener that may cancel)
  document.addEventListener('touchmove', function(event) {
    if (P.drag && P.drag.held && event.cancelable) {
      event.preventDefault();
    }
  }, {passive: false});
  // The button « back » of a phone closes the window, it does not leave the page
  $(window).on('popstate', function() {
    if (P.pushed) {
      P.pushed = false;
      P.close();
    }
  });

  $(document).on('keydown', function(event) {
    if (event.key !== 'Escape' || !P.isOpen() || $('#dolical-ask-modal').hasClass('modal-active') || $(event.target).closest('.select2-container').length) {
      return;
    }
    if (P.drag) {
      P.stopDrag();
    } else if (P.cutting) {
      P.stopCut();
    } else if (P.carded || P.fitting) {
      P.closeCard();
    } else {
      P.close();
    }
  });
  $(window).on('resize', function() {
    clearTimeout(P.resizing);
    P.resizing = setTimeout(function() {
      if (P.isOpen()) {
        P.drawWeek();
      }
    }, 150);
  });
};

/*
 * The window
 */

/**
 * Whether the window is open.
 *
 * @returns {Boolean}
 */
window.dolical.plan.isOpen = function() {
  return $('.dolical-plan').hasClass('modal-active');
};

/**
 * Open the window, read once by the page.
 *
 * @param   {Number} line     Line of a proposal : its blocks first, only the ones of its proposal. 0 for all of them
 * @param   {String} url      Endpoint, the one of the calendar by default
 * @param   {String} fallback Page opened when the window cannot be
 * @returns {void}
 */
window.dolical.plan.open = function(line, url, fallback) {
  const P = window.dolical.plan;
  const U = window.dolical.util;
  P.line     = line;
  P.last     = 0;
  P.selected = '';
  P.opened   = '';
  P.search   = '';
  P.changed  = false;
  P.touched  = line ? [line] : [];
  P.people   = [];
  P.person   = 0;
  if ($('.dolical-plan').length) {
    P.start();
    return;
  }
  // From Dolibarr 24, any action needs the token, a read too
  $.ajax({url: url || U.config().urls.interventions, data: {action: 'window', token: U.token()}, dataType: 'html'}).done(function(html) {
    $($.parseHTML(html)).filter('div').each(function() {
      // The calendar already has its messages and its question
      if (!(this.id && document.getElementById(this.id)) && !($(this).hasClass('dolical-toast') && $('.dolical-toast').length)) {
        document.body.appendChild(this);
      }
    });
    P.start();
  }).fail(function(xhr) {
    if (fallback) {
      window.location.href = fallback;
      return;
    }
    U.toast(U.xhrError(xhr), 'error');
  });
};

/**
 * Show the window on the current week, then read what goes in it.
 *
 * @returns {void}
 */
window.dolical.plan.start = function() {
  const P       = window.dolical.plan;
  const U       = window.dolical.util;
  const $person = $('.dolical-plan__person');
  // The people chosen last time ; before several could be, the one person
  P.setPeople(U.load('planPeople') || [U.load('planPerson')]);
  // The people as tags, searched by name as the lists of Dolibarr
  if (typeof $.fn.select2 === 'function' && !$person.hasClass('select2-hidden-accessible')) {
    $person.select2({width: '100%', dropdownParent: $('.dolical-plan .modal-container'), placeholder: $person.attr('data-placeholder')});
  }
  $('.dolical-plan__search').val('').hide();
  P.day    = P.firstDay(new Date());
  P.lines  = [];
  P.events = [];
  P.quiet  = 0;
  $('body').addClass('dolical-plan-opened');
  // On a phone a page wider than the screen widens the window with it : put away meanwhile
  if (window.matchMedia('(pointer: coarse)').matches) {
    P.scroll = window.scrollY;
    $('body').addClass('dolical-plan-alone');
  }
  $('.dolical-plan')[0].getBoundingClientRect();
  $('.dolical-plan').removeClass('is-changed').addClass('modal-active');
  $('.dolical-plan__content').html('<i class="fas fa-circle-notch fa-spin dolical-plan__wait"></i>');
  if (window.innerWidth < 992 && window.history.pushState) {
    window.history.pushState({dolicalPlan: true}, '');
    P.pushed = true;
  }
  P.drawWeek();
  P.load(true);
};

/**
 * Choose the people the blocks are placed for, whose agendas are displayed : the ones given that the user sees, else
 * himself.
 *
 * @param   {Array} ids People, or a team agenda alone
 * @returns {void}
 */
window.dolical.plan.setPeople = function(ids) {
  const P      = window.dolical.plan;
  const config = window.dolical.util.config();
  const known  = config.planForOthers ? P.ordered([], (ids || []).filter(function(id) {
    return P.name(id) !== '';
  })) : [];
  P.people = known.length ? known : [config.currentUser];
  P.person = P.people[0];
  $('.dolical-plan__person').val(P.people.map(String)).trigger('change.select2');
};

/**
 * People chosen in a list : the ones kept stay in their order, the ones added follow them. A team agenda is an agenda,
 * not a person : it is chosen alone, a person chosen with it replaces it.
 *
 * @param   {Array}      before People chosen before
 * @param   {Array|null} values Values of the list
 * @returns {Array}             The first one is the agenda of the block
 */
window.dolical.plan.ordered = function(before, values) {
  const chosen = (values || []).map(Number).filter(Boolean);
  const kept   = before.filter(function(id) {
    return chosen.indexOf(id) !== -1;
  });
  const added  = chosen.filter(function(id) {
    return before.indexOf(id) === -1;
  });
  const team   = added.find(function(id) {
    return id < 0;
  });
  if (team) {
    return [team];
  }
  const people = kept.concat(added);
  return added.length ? people.filter(function(id) {
    return id > 0;
  }) : people;
};

/**
 * Whether two lists hold the same people.
 *
 * @param   {Array} a People
 * @param   {Array} b People
 * @returns {Boolean}
 */
window.dolical.plan.sameSet = function(a, b) {
  return a.length === b.length && a.every(function(id) {
    return b.indexOf(id) !== -1;
  });
};

/**
 * Names of people, as they are said : « Paul, Marie et Léa ».
 *
 * @param   {Array} ids People, or a team agenda
 * @returns {String}    The ones the user sees
 */
window.dolical.plan.names = function(ids) {
  const P     = window.dolical.plan;
  const names = (ids || []).map(P.name).filter(Boolean);
  try {
    return new Intl.ListFormat(window.dolical.util.config().locale || undefined, {style: 'long', type: 'conjunction'}).format(names);
  } catch (error) {
    return names.join(', ');
  }
};

/**
 * Name of a person.
 *
 * @param   {Number} id Person, or a team agenda
 * @returns {String}    Empty when the user does not see this agenda
 */
window.dolical.plan.name = function(id) {
  const person = window.dolical.util.config().users.find(function(candidate) {
    return candidate.id === id;
  });
  return person ? person.name : '';
};

/**
 * Close the window : the calendar behind it shows what changed.
 *
 * @returns {void}
 */
window.dolical.plan.close = function() {
  const P = window.dolical.plan;
  // A date changed in the card, not saved yet : it is, the window closes then
  if (P.carded && P.isDirty()) {
    P.cardAction('save', P.close);
    return;
  }
  P.stopDrag();
  P.stopCut();
  P.clearGhost();
  P.hideNotice();
  P.closeCard();
  $('.dolical-plan').removeClass('modal-active');
  if (P.pushed) {
    P.pushed = false;
    window.history.back();
  }
  $('body').removeClass('dolical-plan-opened');
  if ($('body').hasClass('dolical-plan-alone')) {
    $('body').removeClass('dolical-plan-alone');
    window.scrollTo(0, P.scroll);
  }
  if (P.changed && $('.dolical-app').length) {
    $(document).trigger('dolical:changed');
  }
};

/*
 * What is read and sent
 */

/**
 * Read the blocks, then the events of the agenda.
 *
 * @param   {Boolean} first Whether the window was just opened
 * @returns {void}
 */
window.dolical.plan.load = function(first) {
  const P = window.dolical.plan;
  const U = window.dolical.util;
  $.getJSON(U.config().urls.interventions, {line: P.line, keep: P.touched.join(',')}).done(function(response) {
    if (!response.success) {
      U.toast(response.error || U.t('error'), 'error');
      return;
    }
    P.lines = response.lines;
    P.focus = response.focus;
    const line = P.lines.find(function(candidate) {
      return candidate.id === P.line;
    });
    P.lineDone = !!line && !line.blocks.length;
    if (first && P.focus) {
      // Planned in part already : the week of its next block, for the people who have the last one
      const own   = P.placed();
      const ahead = own.find(function(candidate) {
        return candidate.end * 1000 >= Date.now();
      }) || (P.blocks().length ? null : own[own.length - 1]);
      if (ahead) {
        P.day = P.firstDay(new Date(ahead.start * 1000));
      }
      if (own.length && P.names(own[own.length - 1].people)) {
        P.setPeople(own[own.length - 1].people);
      }
    }
    P.pick();
    P.drawSide();
    P.loadEvents();
    P.syncButtons();
  }).fail(function(xhr, status) {
    if (status !== 'abort') {
      U.toast(U.xhrError(xhr), 'error');
    }
  });
};

/**
 * Read the events of the agendas displayed, for the days displayed.
 *
 * @returns {void}
 */
window.dolical.plan.loadEvents = function() {
  const P       = window.dolical.plan;
  const U       = window.dolical.util;
  const request = ++P.request;
  P.drawWeek();
  $.getJSON(U.config().urls.events, {
    start: Math.floor(P.day.getTime() / 1000),
    end: Math.floor(U.addDays(P.day, P.days()).getTime() / 1000),
    users: P.people.join(','),
    hideauto: 1
  }).done(function(response) {
    if (request === P.request && response.success) {
      P.events = response.events;
      P.drawWeek();
    }
  }).fail(function(xhr, status) {
    if (request === P.request && status !== 'abort') {
      U.toast(U.xhrError(xhr), 'error');
    }
  });
};

/**
 * Send a change, then read everything again.
 *
 * @param   {Object}   data Fields, action included
 * @param   {String}   url  Endpoint, the one of the interventions by default
 * @param   {Function} done Called with the answer once it is saved
 * @returns {void}
 */
window.dolical.plan.send = function(data, url, done) {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const config = U.config();
  P.changed = true;
  P.hideNotice();
  $('.dolical-plan').addClass('is-busy');
  $.ajax({url: url || config.urls.interventions, type: 'POST', data: $.extend({token: config.token}, data), dataType: 'json'}).done(function(response) {
    if (!response.success) {
      U.toast(response.error || U.t('error'), 'error');
    } else {
      $('.dolical-plan').addClass('is-changed');
      if (done) {
        done(response);
      }
    }
  }).fail(function(xhr) {
    U.toast(U.xhrError(xhr), 'error');
  }).always(function() {
    $('.dolical-plan').removeClass('is-busy');
    // The second click of a double click is not another gesture
    P.quiet = Date.now() + 400;
    P.load(false);
  });
};

/**
 * Tell what was just done, with the way to undo it.
 *
 * @param   {String}   text What was done
 * @param   {Function} undo What undoes it
 * @returns {void}
 */
window.dolical.plan.notice = function(text, undo) {
  const P = window.dolical.plan;
  P.undo = undo;
  clearTimeout(P.noticed);
  $('.dolical-plan__notice').addClass('is-visible').find('span').text(text);
  P.noticed = setTimeout(P.hideNotice, 8000);
};

/**
 * Hide what was told.
 *
 * @returns {void}
 */
window.dolical.plan.hideNotice = function() {
  window.dolical.plan.undo = null;
  $('.dolical-plan__notice').removeClass('is-visible');
};

/**
 * A slot, as people say it : mar. 15 déc., 09:00 – 16:00.
 *
 * @param   {Date} start Start
 * @param   {Date} end   End
 * @returns {String}
 */
window.dolical.plan.when = function(start, end) {
  const U = window.dolical.util;
  return U.format(start, {weekday: 'short', day: 'numeric', month: 'short'}) + (start.getFullYear() === new Date().getFullYear() ? '' : ' ' + start.getFullYear()) + ', ' + U.time(start) + ' – ' + U.time(end);
};

/**
 * When an event is, as people say it : its hours, or the whole day ; its last day too when it lasts several.
 *
 * @param   {Object} item {start, end : seconds, allDay}
 * @returns {String}
 */
window.dolical.plan.span = function(item) {
  const P     = window.dolical.plan;
  const U     = window.dolical.util;
  const start = new Date(item.start * 1000);
  const end   = new Date(item.end * 1000);
  const day   = function(date) {
    return U.format(date, {weekday: 'short', day: 'numeric', month: 'short'});
  };
  if (U.sameDay(start, end)) {
    return item.allDay ? day(start) + ', ' + U.t('allDay').toLowerCase() : P.when(start, end);
  }
  return item.allDay ? day(start) + ' – ' + day(end) : day(start) + ' ' + U.time(start) + ' – ' + day(end) + ' ' + U.time(end);
};

/**
 * The buttons of the proposal behind the window : how many of its blocks are placed.
 *
 * @returns {void}
 */
window.dolical.plan.syncButtons = function() {
  const P = window.dolical.plan;
  const U = window.dolical.util;
  let left = 0;
  P.lines.forEach(function(line) {
    const $button = $('.dolical-plan-line a[data-line="' + line.id + '"]');
    const done    = line.placed >= line.total;
    left += line.blocks.length;
    $button.toggleClass('is-done', done);
    $button.children('i').attr('class', 'fas fa-' + (done ? 'calendar-check' : 'calendar-plus'));
    $button.find('.dolical-plan-line__label').text(U.t(done ? 'planPlanned' : 'planPlan'));
    $button.find('.dolical-plan-line__count').text(line.placed + '/' + line.total);
    const days = line.events.slice().sort(function(a, b) {
      return a.start - b.start;
    }).map(function(own) {
      return U.format(new Date(own.start * 1000), {day: '2-digit', month: '2-digit', year: 'numeric'});
    });
    const dates = days.filter(function(day, index) {
      return days.indexOf(day) === index;
    });
    $button.find('.dolical-plan-line__dates').text(dates.slice(0, 3).join(', ') + (dates.length > 3 ? '…' : ''));
  });
  $('.dolical-plan-open__count').text(left || '');
};

/*
 * The blocks
 */

/**
 * Lines displayed : the ones of the proposal the window was opened for, else all of them.
 *
 * @returns {Array}
 */
window.dolical.plan.shown = function() {
  const P = window.dolical.plan;
  return P.focus ? P.lines.filter(function(line) {
    return line.propalId === P.focus;
  }) : P.lines;
};

/**
 * Blocks to place, the same ones of a line together.
 *
 * @returns {Array} [{key, line, unit, piece, minutes, cut, count}]
 */
window.dolical.plan.blocks = function() {
  const list = [];
  window.dolical.plan.shown().forEach(function(line) {
    const groups = {};
    line.blocks.forEach(function(block) {
      // The parts of a unit that was cut stay together : they can be joined again
      const group = block.minutes + '|' + (block.cut ? block.unit : '');
      if (groups[group]) {
        groups[group].count++;
        return;
      }
      groups[group] = $.extend({key: [line.id, block.unit, block.piece].join('-'), line: line, count: 1}, block);
      list.push(groups[group]);
    });
  });
  return list;
};

/**
 * A block to place.
 *
 * @param   {String} key Key of the block
 * @returns {Object|undefined}
 */
window.dolical.plan.block = function(key) {
  return window.dolical.plan.blocks().find(function(block) {
    return block.key === key;
  });
};

/**
 * Blocks placed, the first one first.
 *
 * @returns {Array} [{id, start, end, allDay, ownerId : its agenda, people : its agenda then the others, kept : its event
 *                  was there before it, series : its event repeats, rich, editable, label}]
 */
window.dolical.plan.placed = function() {
  const list = [];
  window.dolical.plan.shown().forEach(function(line) {
    line.events.forEach(function(own) {
      list.push($.extend({label: line.label, soc: line.soc}, own));
    });
  });
  return list.sort(function(a, b) {
    return a.start - b.start;
  });
};

/**
 * A block placed.
 *
 * @param   {Number} id Event
 * @returns {Object|undefined}
 */
window.dolical.plan.own = function(id) {
  return window.dolical.plan.placed().find(function(own) {
    return own.id === id;
  });
};

/**
 * Choose the next block : the one chosen while it is there, else the next one of the same line, of the same proposal.
 * Among all the proposals, none is chosen for the user.
 *
 * @returns {void}
 */
window.dolical.plan.pick = function() {
  const P      = window.dolical.plan;
  const blocks = P.blocks();
  if (P.block(P.selected)) {
    return;
  }
  const next = blocks.find(function(block) {
    return block.line.id === (P.last || P.line);
  }) || (P.focus && (P.last || !P.lineDone) ? blocks[0] : undefined);
  P.selected = next ? next.key : '';
};

/**
 * Whether a block is longer than a day of the calendar : it has to be cut first.
 *
 * @param   {Number} minutes Length
 * @returns {Boolean}
 */
window.dolical.plan.tooLong = function(minutes) {
  const config = window.dolical.util.config();
  return minutes > Math.max(60, (config.dayEnd - config.dayStart) * 60);
};

/**
 * Length of a block, as people say it : 45 min, 7 h, 3 h 30.
 *
 * @param   {Number} minutes Minutes
 * @returns {String}
 */
window.dolical.plan.duration = function(minutes) {
  const hours = Math.floor(minutes / 60);
  const rest  = minutes % 60;
  if (!hours) {
    return rest + ' min';
  }
  return hours + ' h' + (rest ? ' ' + String(rest).padStart(2, '0') : '');
};

/**
 * Ways to cut a block in equal parts, each one held in a day.
 *
 * @param   {Number} minutes Length of the block
 * @returns {Array}          [{parts, label}]
 */
window.dolical.plan.cuts = function(minutes) {
  const P      = window.dolical.plan;
  const config = window.dolical.util.config();
  const steps  = Math.floor(minutes / P.STEP);
  const least  = Math.max(2, Math.ceil(minutes / Math.max(60, (config.dayEnd - config.dayStart) * 60)));
  const list   = [];
  for (let parts = least; parts <= Math.min(24, steps) && list.length < 3; parts++) {
    const even = minutes % (parts * P.STEP) === 0;
    list.push({parts: parts, label: parts + ' × ' + (even ? '' : '≈ ') + P.duration(even ? minutes / parts : Math.round(minutes / parts / 5) * 5)});
  }
  return list;
};

/**
 * Draw the side : the blocks to place, then the ones placed.
 *
 * @returns {void}
 */
window.dolical.plan.drawSide = function() {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const blocks = P.blocks();
  const placed = P.focus ? P.placed() : [];
  const lines  = P.shown();
  const title  = function(text, count) {
    return '<div class="dolical-plan__subtitle"><span>' + U.esc(text) + '</span><span class="dolical-badge">' + count + '</span></div>';
  };
  const tool   = function(action, icon, label) {
    return '<button type="button" class="dolical-icon-btn" data-plan="' + action + '" title="' + U.esc(label) + '" aria-label="' + U.esc(label) + '"><i class="fas fa-' + icon + '"></i></button>';
  };

  $('.dolical-plan__customer').text(P.focus && lines.length ? lines[0].soc : '');
  $('.dolical-plan__ref').text(P.focus && lines.length ? lines[0].ref : '');

  // The events already there light up only while a block waits for its place
  $('.dolical-plan').toggleClass('is-placing', !!P.selected);

  $('.dolical-plan__who label span').text(U.t(blocks.length ? 'planFor' : 'planAgenda'));
  // Many proposals : one is searched
  $('.dolical-plan__search').toggle(!P.focus && blocks.length > 6);
  const found = P.focus || !P.search ? blocks : blocks.filter(function(block) {
    return [block.line.label, block.line.soc, block.line.ref].join(' ').toLowerCase().indexOf(P.search) !== -1;
  });

  let html = '';
  if (blocks.length) {
    html += '<p class="dolical-plan__help"><i class="far fa-hand-pointer"></i><span>' + U.esc(P.help()) + '</span></p>'
      + title(U.t('planToPlan'), found.reduce(function(total, block) {
        return total + block.count;
      }, 0)) + '<div class="dolical-plan__blocks">';
    let proposal = P.focus;
    found.forEach(function(block) {
      // Among all the proposals, the blocks of each one under its customer
      if (block.line.propalId !== proposal) {
        proposal = block.line.propalId;
        html    += '<div class="dolical-plan__proposal"><strong>' + U.esc(block.line.soc) + '</strong><span>' + U.esc(block.line.ref) + '</span></div>';
      }
      const long   = P.tooLong(block.minutes);
      const active = block.key === P.selected;
      html += '<div class="dolical-plan__block' + (active ? ' is-selected' : '') + '" data-key="' + block.key + '" title="' + U.esc(block.line.label) + '">'
        + '<div class="dolical-plan__text"><strong>' + U.esc(block.line.label) + '</strong>'
        + '<span>' + (block.count > 1 ? block.count + ' × ' : '') + U.esc(P.duration(block.minutes)) + '</span>'
        + (P.focus ? '' : '<em>' + U.esc(block.line.soc) + '</em>') + '</div>'
        + (block.cut ? tool('join', 'compress-alt', U.t('planJoin')) : '')
        + (block.minutes >= 2 * P.STEP && !long ? tool('parts', 'cut', U.t('planCut')) : '');
      if (P.opened === block.key || (long && active)) {
        html += '<div class="dolical-plan__cuts"><span>' + U.esc(U.t('planCutInto')) + '</span>';
        P.cuts(block.minutes).forEach(function(cut) {
          html += '<button type="button" class="dolical-btn dolical-btn--small" data-parts="' + cut.parts + '">' + U.esc(cut.label) + '</button>';
        });
        html += '</div>';
      }
      html += '</div>';
    });
    html += (found.length ? '' : '<p class="dolical-plan__none">' + U.esc(U.t('noResults')) + '</p>') + '</div>';
  } else {
    html += '<div class="dolical-plan__done"><i class="fas fa-check"></i><strong>' + U.esc(U.t(placed.length ? 'planAllDone' : 'planNone')) + '</strong></div>';
  }
  if (placed.length) {
    html += '<div class="dolical-plan__list">' + title(U.t('planPlacedList'), placed.length);
    placed.forEach(function(own) {
      const start = new Date(own.start * 1000);
      const when  = U.format(start, {weekday: 'short'}) + ' ' + (own.allDay ? U.t('allDay').toLowerCase() : U.time(start) + ' – ' + U.time(new Date(own.end * 1000)));
      html += '<button type="button" class="dolical-plan__placed" data-event="' + own.id + '" data-start="' + own.start + '" title="' + U.esc(own.label) + '">'
        + '<span class="dolical-plan__date"><b>' + start.getDate() + '</b>' + U.esc(U.format(start, {month: 'short'})) + (start.getFullYear() === new Date().getFullYear() ? '' : ' ' + String(start.getFullYear()).slice(2)) + '</span>'
        + '<span class="dolical-plan__when"><strong>' + U.esc(own.label) + '</strong><em>' + U.esc(when) + '</em>' + (U.config().planForOthers && P.names(own.people) ? '<em>' + U.esc(P.names(own.people)) + '</em>' : '') + '</span></button>';
    });
    html += '<p class="dolical-plan__none">' + U.esc(U.t('planClickPlaced')) + '</p></div>';
  }
  $('.dolical-plan__content').html(html);
};

/**
 * What to do now, in a line.
 *
 * @returns {String}
 */
window.dolical.plan.help = function() {
  return window.dolical.util.t(window.dolical.plan.selected ? 'planHelp' : 'planHelpChoose');
};

/**
 * Click on a block : the next click in the week places it.
 *
 * @param   {Event} event Click
 * @returns {void}
 */
window.dolical.plan.choose = function(event) {
  const P = window.dolical.plan;
  if ($(event.target).closest('button').length || Date.now() - (P.draggedAt || 0) < 300) {
    return;
  }
  P.selected = this.getAttribute('data-key');
  P.drawSide();
};

/*
 * The week
 */

/**
 * Number of days displayed.
 *
 * @returns {Number}
 */
window.dolical.plan.days = function() {
  if (window.innerWidth < 768) {
    return 3;
  }
  return window.dolical.util.config().showWeekends ? 7 : 5;
};

/**
 * First day displayed to see a date : its Monday, itself on a phone.
 *
 * @param   {Date} date Date
 * @returns {Date}
 */
window.dolical.plan.firstDay = function(date) {
  const U = window.dolical.util;
  return window.dolical.plan.days() === 3 ? U.startOfDay(date) : U.startOfWeek(date);
};

/**
 * Go to the days before, after, or to today.
 *
 * @param   {String} where prev, next or today
 * @returns {void}
 */
window.dolical.plan.go = function(where) {
  const P    = window.dolical.plan;
  const step = P.days() === 3 ? 3 : 7;
  P.day = where === 'today' ? P.firstDay(new Date()) : window.dolical.util.addDays(P.day, where === 'prev' ? -step : step);
  P.events = [];
  P.loadEvents();
};

/**
 * Go to a block placed, and open its card.
 *
 * @param   {Date}   date Its start
 * @param   {Number} id   Event
 * @returns {void}
 */
window.dolical.plan.show = function(date, id) {
  const P   = window.dolical.plan;
  const U   = window.dolical.util;
  const own = P.own(id);
  P.cardAction('close');
  // Someone of the block is not displayed : its people are
  if (own && U.config().planForOthers && P.names(own.people) && own.people.some(function(person) {
    return P.people.indexOf(person) === -1;
  })) {
    P.setPeople(own.people);
    P.events = [];
    P.drawSide();
  }
  if (date < P.day || date >= U.addDays(P.day, P.days())) {
    P.day    = P.firstDay(date);
    P.events = [];
  }
  P.loadEvents();
  P.openCard(id);
};

/*
 * The card of a block placed
 */

/**
 * Open the card of a block, beside it.
 *
 * @param   {Number} id Event
 * @returns {void}
 */
window.dolical.plan.openCard = function(id) {
  const P        = window.dolical.plan;
  const U        = window.dolical.util;
  const own      = P.own(id);
  const $card    = $('.dolical-plan__card');
  const element  = document.querySelector('.dolical-plan__event.is-own[data-event="' + id + '"]');
  if (!own || (P.carded && P.carded !== id && P.isDirty())) {
    // Another card was being changed : it is saved first
    P.cardAction('save');
    return;
  }
  P.clearGhost();
  P.hideNotice();
  P.carded = id;
  const start = new Date(own.start * 1000);
  $card.find('.dolical-plan__cardtitle').text(own.label);
  $card.find('.dolical-plan__cardinfo').text([P.focus ? '' : own.soc, P.span(own), P.names(own.people)].filter(Boolean).join(', '));
  $card.find('[data-card-field="day"]').val(U.dayKey(start));
  $card.find('[data-card-field="time"]').val(String(start.getHours()).padStart(2, '0') + ':' + String(start.getMinutes()).padStart(2, '0'));
  // Someone the user does not see : the people are left as they are, he would take them out
  const $who  = $card.find('[data-card-field="person"]');
  const known = own.people.length > 0 && own.people.every(function(person) {
    return P.name(person) !== '';
  });
  if (typeof $.fn.select2 === 'function' && !$who.hasClass('select2-hidden-accessible')) {
    $who.select2({width: '100%', dropdownParent: $('.dolical-plan .modal-container'), placeholder: $who.attr('data-placeholder')});
  }
  $card.data('people', known ? own.people.slice() : []);
  $who.val(known ? own.people.map(String) : []).trigger('change.select2');
  $card.find('.dolical-plan__cardwho').toggle(known);
  $card.find('.dolical-plan__cardtime').toggle(!own.allDay);
  $card.toggleClass('is-locked', !own.editable);
  $card.find('[data-card="cut"]').toggle(!own.allDay && !own.series && own.end - own.start >= 2 * P.STEP * 60);
  $card.find('[data-card="remove"]').find('i').attr('class', 'fas fa-' + (own.kept ? 'unlink' : 'calendar-times')).end().find('span').text(U.t(own.kept ? 'planRelease' : 'planRemove'));
  $card.find('[data-card="open"]').attr('href', U.config().urls.calendar + '?event=' + id);
  $card.addClass('is-open');

  $('.dolical-plan__event.is-lit').removeClass('is-lit');
  if (element) {
    element.scrollIntoView({block: 'nearest'});
    $(element).addClass('is-lit');
  }
  P.putCard($card, element);
};

/**
 * Put a card beside its block, on the side that has room ; at the bottom of a phone (css).
 *
 * @param   {jQuery}       $card   Card, displayed
 * @param   {Element|null} element Block, null when it is not in the week
 * @returns {void}
 */
window.dolical.plan.putCard = function($card, element) {
  const box   = $('.dolical-plan .modal-container')[0].getBoundingClientRect();
  const at    = element ? element.getBoundingClientRect() : {left: box.left + box.width / 2, right: box.left + box.width / 2, top: box.top + 120};
  const width = $card.outerWidth();
  const left  = at.right + 10 + width <= box.right - 8 ? at.right + 10 : at.left - 10 - width;
  $card.css({
    left: Math.max(8, left - box.left),
    top: Math.max(8, Math.min(at.top - box.top, box.height - $card.outerHeight() - 12))
  });
};

/**
 * Close the card.
 *
 * @returns {void}
 */
window.dolical.plan.closeCard = function() {
  window.dolical.plan.carded  = 0;
  window.dolical.plan.fitting = null;
  $('.dolical-plan').removeClass('is-dirty is-fitting');
  $('.dolical-plan__card, .dolical-plan__fit').removeClass('is-open');
  $('.dolical-plan__event.is-lit').removeClass('is-lit');
  window.dolical.plan.aim(null);
};

/**
 * What the card asks for, when it is not what the block is.
 *
 * @returns {Boolean}
 */
window.dolical.plan.isDirty = function() {
  const P     = window.dolical.plan;
  const own   = P.own(P.carded);
  const $card = $('.dolical-plan__card');
  if (!own || !own.editable) {
    return false;
  }
  const start = new Date(own.start * 1000);
  const time  = String(start.getHours()).padStart(2, '0') + ':' + String(start.getMinutes()).padStart(2, '0');
  const day   = $card.find('[data-card-field="day"]').val();
  return (day !== '' && day !== window.dolical.util.dayKey(start))
    || (!own.allDay && ($card.find('[data-card-field="time"]').val() || time) !== time)
    || P.cardPeople(own) !== null;
};

/**
 * People the card asks for, when they are not the ones of the block.
 *
 * @param   {Object}     own Block
 * @returns {Array|null}     null when they are the same, or nobody is left
 */
window.dolical.plan.cardPeople = function(own) {
  const people = $('.dolical-plan__card').data('people') || [];
  return people.length && !window.dolical.plan.sameSet(people, own.people) ? people : null;
};

/**
 * A button of the card. Closed with something changed in it, it is saved : everything is, in this window.
 *
 * @param   {String}   action save, cut, remove, open or close
 * @param   {Function} done   Called once saved
 * @returns {void}
 */
window.dolical.plan.cardAction = function(action, done) {
  const P     = window.dolical.plan;
  const U     = window.dolical.util;
  const own   = P.own(P.carded);
  const $card = $('.dolical-plan__card');
  const day   = $card.find('[data-card-field="day"]').val();
  const time  = $card.find('[data-card-field="time"]').val();
  const who   = own ? P.cardPeople(own) : null;
  if (action === 'open') {
    return;
  }
  if (action === 'close' && P.isDirty()) {
    action = 'save';
  }
  if (action === 'save' && own && !day) {
    U.toast(U.t('datesInvalid'), 'error');
    return;
  }
  P.closeCard();
  P.quiet = Date.now() + 400;
  if (!own) {
    return;
  }
  if (action === 'cut') {
    P.startCut(own.id);
  } else if (action === 'remove') {
    P.remove(own.id);
  } else if (action === 'save') {
    const start = U.fromDayKey(day);
    if (!own.allDay) {
      const hour = (time || '09:00').split(':').map(Number);
      start.setHours(hour[0], hour[1]);
    }
    P.move(own, start, new Date(start.getTime() + (own.end - own.start) * 1000), who, done);
  }
};

/*
 * An event already in the calendar, for the block chosen
 */

/**
 * Whether a block may take the date of an event already in the calendar : one the user may change, that lasts, and that
 * is not an intervention yet.
 *
 * @param   {Object}  item Event of the agenda
 * @returns {Boolean}
 */
window.dolical.plan.canFit = function(item) {
  return !item.own && !!item.editable && !item.intervention && !item.auto && (item.allDay || item.end - item.start >= window.dolical.plan.STEP * 60);
};

/**
 * Event already in the calendar under an element.
 *
 * @param   {Element}        target Element
 * @returns {Object|undefined}
 */
window.dolical.plan.fitAt = function(target) {
  const id = parseInt($(target).closest('.dolical-plan__event.is-fit').attr('data-event'), 10);
  return id ? window.dolical.plan.events.find(function(item) {
    return item.id === id;
  }) : undefined;
};

/**
 * Light the event the block would be placed on.
 *
 * @param   {Object|null|undefined} item Event, none to put the light out
 * @returns {void}
 */
window.dolical.plan.aim = function(item) {
  const id = item ? String(item.id) : '';
  $('.dolical-plan__event.is-fit').each(function() {
    $(this).toggleClass('is-target', this.getAttribute('data-event') === id);
  });
};

/**
 * Open the card that places a block on an event already there : as it is, as long as the block, or beside it.
 *
 * @param   {Object}      block Block
 * @param   {Object}      item  Event
 * @param   {Object|null} slot  Slot under the pointer, for another event ; null on a whole day
 * @param   {Element}     under What was clicked in it : an event of several days has an element in each one
 * @returns {void}
 */
window.dolical.plan.openFit = function(block, item, slot, under) {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const $card  = $('.dolical-plan__fit');
  const start  = new Date(item.start * 1000);
  const length = Math.floor((item.end - item.start) / 60);
  const left   = item.allDay ? 0 : block.minutes - length;
  // A whole day holds what a day of the calendar does
  if (item.allDay && P.tooLong(block.minutes / Math.max(1, Math.round(length / 1440)))) {
    P.selected = block.key;
    P.drawSide();
    U.toast(U.t('planTooLong').replace('%DURATION%', P.duration(block.minutes)), 'error');
    return;
  }
  P.clearGhost();
  P.closeCard();
  P.hideNotice();
  P.fitting = {item: item, block: block, slot: slot};

  const other  = item.socName && block.line.soc && item.socName !== block.line.soc;
  const choice = function(name, text, more) {
    $card.find('[data-fit="' + name + '"]').find('strong').text(text).end().find('span').text(more).toggle(more !== '');
  };
  $card.find('.dolical-plan__cardtitle').text(item.label || U.t('untitled'));
  $card.find('.dolical-plan__cardinfo').text([P.span(item), P.names(item.userIds), item.socName || item.location].filter(Boolean).join(', '));
  $card.find('.dolical-plan__fittext').text(U.t('planFitText').replace('%LABEL%', block.line.label).replace('%DURATION%', P.duration(block.minutes)));
  $card.find('.dolical-plan__fitwarn').toggle(!!other).find('span').text(other ? U.t('planFitOther').replace('%NAME%', item.socName).replace('%CUSTOMER%', block.line.soc) : '');
  if (left >= P.STEP) {
    const long = P.tooLong(block.minutes);
    choice('keep', U.t('planFitKeep').replace('%HOURS%', U.time(start) + ' – ' + U.time(new Date(item.end * 1000))), U.t('planFitLeft').replace('%DURATION%', P.duration(left)));
    choice('stretch', U.t('planFitStretch').replace('%HOUR%', U.time(new Date(start.getTime() + block.minutes * 60000))), U.t('planFitWhole').replace('%DURATION%', P.duration(block.minutes)));
    $card.find('[data-fit="stretch"]').toggle(!long);
  } else {
    choice('keep', U.t('planFitHere'), '');
    $card.find('[data-fit="stretch"]').hide();
  }
  $card.find('[data-fit="apart"]').toggle(!!slot);
  $card.find('[data-fit="open"]').attr('href', U.config().urls.calendar + '?event=' + item.id);
  $card.addClass('is-open');
  $('.dolical-plan').addClass('is-fitting');

  P.aim(item);
  P.putCard($card, $(under).closest('.dolical-plan__event')[0] || null);
};

/**
 * A button of that card.
 *
 * @param   {String} action keep, stretch, apart, open or close
 * @returns {void}
 */
window.dolical.plan.fitAction = function(action) {
  const P       = window.dolical.plan;
  const fitting = P.fitting;
  if (action === 'open') {
    return;
  }
  P.closeCard();
  P.quiet = Date.now() + 400;
  if (!fitting) {
    return;
  }
  if (action === 'apart') {
    // The event it was dropped on is known, the others still ask
    P.place(fitting.block, fitting.slot, fitting.item.id);
  } else if (action === 'stretch') {
    const start = new Date(fitting.item.start * 1000);
    P.check(fitting.item.userIds, start, new Date(start.getTime() + fitting.block.minutes * 60000), fitting.item.id, function() {
      P.fit(fitting.block, fitting.item, true);
    });
  } else if (action === 'keep') {
    P.fit(fitting.block, fitting.item, false);
  }
};

/**
 * Place a block on an event already there.
 *
 * @param   {Object}  block   Block
 * @param   {Object}  item    Event
 * @param   {Boolean} stretch Whether the event is made as long as the block
 * @returns {void}
 */
window.dolical.plan.fit = function(block, item, stretch) {
  const P = window.dolical.plan;
  const U = window.dolical.util;
  P.last    = block.line.id;
  P.touched = P.touched.concat([block.line.id]);
  P.send({action: 'fit', line: block.line.id, unit: block.unit, piece: block.piece, id: item.id, stretch: stretch ? 1 : 0}, '', function(response) {
    const when = P.span(stretch ? $.extend({}, item, {end: item.start + block.minutes * 60}) : item);
    P.lit = item.id;
    P.notice(U.t('planFitted').replace('%WHEN%', when + (U.config().planForOthers && P.names(item.userIds) ? ', ' + P.names(item.userIds) : '')), function() {
      // As it was : the event without the block, with its own end, and the block whole
      P.send({action: 'unplace', id: item.id, end: stretch ? item.end : 0, rest: response.rest});
    });
  });
};

/**
 * Minutes since the midnight of a day.
 *
 * @param   {Date} date Date
 * @param   {Date} day  Midnight of the day
 * @returns {Number}    Between 0 and 1440 : what is out of the day is cut
 */
window.dolical.plan.minuteOf = function(date, day) {
  if (date <= day) {
    return 0;
  }
  return window.dolical.util.sameDay(date, day) ? date.getHours() * 60 + date.getMinutes() : 1440;
};

/**
 * What is drawn in a day : the events of the agenda, and the blocks placed whoever they are for.
 *
 * @param   {Date} day Midnight of the day
 * @returns {Array}    [{id, own, label, start, end : minutes, allDay, ...}]
 */
window.dolical.plan.items = function(day) {
  const P    = window.dolical.plan;
  const next = window.dolical.util.addDays(day, 1);
  const own  = P.placed();
  const ids  = own.map(function(item) {
    return item.id;
  });
  const others = P.events.filter(function(item) {
    return ids.indexOf(item.id) === -1;
  });
  return own.map(function(item) {
    return $.extend({own: true}, item);
  }).concat(others).filter(function(item) {
    const start = new Date(item.start * 1000);
    const end   = new Date(item.end * 1000);
    return start < next && (end > day || (end >= day && start >= day));
  }).map(function(item) {
    const start = new Date(item.start * 1000);
    const end   = new Date(item.end * 1000);
    return $.extend({}, item, {s: start, e: end, from: P.minuteOf(start, day), to: P.minuteOf(end, day), begins: start >= day, ends: end <= next});
  });
};

/**
 * Side by side what overlaps in a day.
 *
 * @param   {Array} items Items of a day, changed : lane, lanes
 * @returns {void}
 */
window.dolical.plan.lanes = function(items) {
  let cluster = [];
  let until   = -1;
  const close = function() {
    const lanes = cluster.reduce(function(most, item) {
      return Math.max(most, item.lane + 1);
    }, 1);
    cluster.forEach(function(item) {
      item.lanes = lanes;
    });
    cluster = [];
  };
  items.sort(function(a, b) {
    return a.from - b.from || b.to - a.to;
  }).forEach(function(item) {
    if (item.from >= until) {
      close();
    }
    const taken = cluster.filter(function(other) {
      return other.to > item.from;
    }).map(function(other) {
      return other.lane;
    });
    item.lane = 0;
    while (taken.indexOf(item.lane) !== -1) {
      item.lane++;
    }
    cluster.push(item);
    until = Math.max(until, item.to);
  });
  close();
};

/**
 * Draw the week.
 *
 * @returns {void}
 */
window.dolical.plan.drawWeek = function() {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const config = U.config();
  const $week  = $('.dolical-plan__week');
  const today  = new Date();
  const days   = [];
  for (let i = 0; i < P.days(); i++) {
    const date = U.addDays(P.day, i);
    days.push({date: date, items: P.items(date)});
  }
  const last = days[days.length - 1].date;
  $('.dolical-plan__period').text(U.format(P.day, {day: 'numeric', month: 'short'}) + ' – ' + U.format(last, {day: 'numeric', month: 'short', year: 'numeric'}) + (days.length > 3 ? ' · ' + U.t('week') + ' ' + U.isoWeek(P.day) : ''));
  // The agenda in the color of its person, as in the calendar ; with several, each event in the color of its own
  $('.dolical-plan')[0].style.setProperty('--plan-agenda', P.color(P.person));
  const tint = function(look) {
    return look.color ? '--plan-agenda:' + U.esc(look.color) + ';' : '';
  };

  // The hours of the calendar, more when something is out of them
  P.from = config.dayStart;
  P.to   = Math.max(config.dayStart + 1, config.dayEnd);
  days.forEach(function(day) {
    day.items.forEach(function(item) {
      if (!item.allDay) {
        P.from = item.begins ? Math.min(P.from, Math.max(item.own ? 0 : 6, Math.floor(item.from / 60))) : P.from;
        P.to   = item.ends ? Math.max(P.to, Math.min(item.own ? 24 : 22, Math.ceil(item.to / 60))) : P.to;
      }
    });
  });

  let head = '<div class="dolical-plan__days"><span class="dolical-plan__gutter"></span>';
  days.forEach(function(day) {
    head += '<div class="dolical-plan__day' + (U.sameDay(day.date, today) ? ' is-today' : '') + '"><div class="ra-dayhead"><span class="ra-dayhead__dow">' + U.esc(U.format(day.date, {weekday: 'short'})) + '</span><span class="ra-dayhead__num">' + day.date.getDate() + '</span></div>';
    day.items.forEach(function(item) {
      if (item.allDay) {
        const look = P.face(item);
        head += '<div class="dolical-plan__event dolical-plan__event--day ' + (item.own ? 'is-own' : 'is-agenda' + (P.canFit(item) ? ' is-fit' : '')) + '" data-event="' + item.id + '" title="' + U.esc([item.label, look.more].filter(Boolean).join(' – ')) + '"'
          + (tint(look) ? ' style="' + tint(look) + '"' : '') + '><span>' + U.esc(item.label || U.t('untitled')) + '</span>' + P.cue(item) + '</div>';
      }
    });
    head += '</div>';
  });
  head += '</div>';

  const top = $week.scrollTop();
  $week.css('--plan-days', days.length).html(head + '<div class="dolical-plan__hours"></div>');
  const space = $week[0].clientHeight - $week.children('.dolical-plan__days').outerHeight();
  P.hour = Math.max(P.MIN_HOUR, Math.floor((space - 2) / (P.to - P.from)));
  $week[0].style.setProperty('--plan-hour', P.hour + 'px');

  // What is out of the hours of the calendar is shaded
  const off = function(from, to) {
    return to > from ? '<div class="ra-tg__off" style="--ra-top:' + ((from - P.from) * P.hour) + 'px;--ra-height:' + ((to - from) * P.hour) + 'px"></div>' : '';
  };

  let html = '<div class="dolical-plan__gutter">';
  for (let hour = P.from; hour < P.to; hour++) {
    html += '<span>' + String(hour).padStart(2, '0') + ':00</span>';
  }
  html += '</div>';
  days.forEach(function(day) {
    const weekend = day.date.getDay() === 0 || day.date.getDay() === 6;
    const isToday = U.sameDay(day.date, today);
    html += '<div class="dolical-plan__col' + (isToday ? ' is-today' : (day.date < today ? ' is-past' : '')) + (weekend ? ' is-weekend' : '') + '" data-date="' + U.dayKey(day.date) + '">'
      + off(P.from, config.dayStart) + off(config.dayEnd, P.to);
    const timed = day.items.filter(function(item) {
      return !item.allDay && item.to > P.from * 60 && item.from < P.to * 60;
    });
    const own = timed.filter(function(item) {
      return item.own;
    });
    const others = timed.filter(function(item) {
      return !item.own;
    });
    P.lanes(own);
    P.lanes(others);
    others.concat(own).forEach(function(item) {
      // What a block covers in the agenda shows on its left
      const covers = item.own && others.some(function(other) {
        return other.from < item.to && other.to > item.from;
      });
      const start  = Math.max(item.from, P.from * 60);
      const end    = Math.min(item.to, P.to * 60);
      const height = Math.max(18, (end - start) * P.hour / 60 - 2);
      const look   = P.face(item);
      html += '<div class="ra-block dolical-plan__event ' + (item.own ? 'is-own' + (item.editable ? '' : ' is-locked') + (look.other ? ' is-other' : '') : 'is-agenda' + (P.canFit(item) ? ' is-fit' : '')) + (height < 34 ? ' is-short' : '') + '" data-event="' + item.id + '"'
        + ' style="' + tint(look) + '--ra-top:' + ((start - P.from * 60) * P.hour / 60 + 1) + 'px;--ra-height:' + height + 'px;--ra-left:calc(' + (item.lane * 100 / item.lanes) + '% + ' + (covers ? 12 : 0) + 'px);--ra-width:calc(' + (100 / item.lanes) + '% - ' + (covers ? 12 : 0) + 'px)">'
        + P.inside(item.s, item.e, look.label, look.more, height, item.own ? '' : item.typeIcon) + P.cue(item) + '</div>';
    });
    if (isToday && today.getHours() >= P.from && today.getHours() < P.to) {
      html += '<div class="ra-tg__now" style="--ra-top:' + ((today.getHours() - P.from + today.getMinutes() / 60) * P.hour) + 'px"></div>';
    }
    html += '</div>';
  });
  $week.children('.dolical-plan__hours').html(html);
  $week.scrollTop(top);

  // The block just placed or moved is shown, the one of the card stays lit
  const lit = document.querySelector('.dolical-plan__event.is-own[data-event="' + (P.lit || P.carded) + '"]');
  if (lit) {
    if (P.lit) {
      lit.scrollIntoView({block: 'nearest'});
      P.lit = 0;
    } else {
      $(lit).addClass('is-lit');
    }
  }
};

/**
 * What an event already there says under the pointer, while a block waits for its place.
 *
 * @param   {Object} item Item of the week
 * @returns {String}      HTML, empty for an event that takes no block
 */
window.dolical.plan.cue = function(item) {
  const U = window.dolical.util;
  return window.dolical.plan.canFit(item) ? '<span class="dolical-plan__cue"><i class="fas fa-thumbtack"></i>' + U.esc(U.t('planFitHere')) + '</span>' : '';
};

/**
 * Color of an agenda, as in the calendar.
 *
 * @param   {Number} id Person, or a team agenda
 * @returns {String}
 */
window.dolical.plan.color = function(id) {
  const agenda = window.dolical.util.config().users.find(function(person) {
    return person.id === id;
  });
  return agenda && agenda.color ? agenda.color : '#94a3b8';
};

/**
 * What a block of the week says : its name, then whose it is.
 *
 * @param   {Object} item   Item of the week
 * @returns {Object}        {label, more, other : a block of people not displayed, color : of its agenda, '' for the
 *                          one of the first person displayed}
 */
window.dolical.plan.face = function(item) {
  const P = window.dolical.plan;
  if (!item.own) {
    // Several agendas displayed : whose event it is, in their color
    const whose = P.people.length > 1 ? P.people.filter(function(person) {
      return (item.userIds || []).indexOf(person) !== -1;
    }) : [];
    return {label: item.label, more: [P.names(whose), item.socName || item.location].filter(Boolean).join(', '), other: false, color: whose.length ? P.color(whose[0]) : ''};
  }
  const people = item.people || [];
  const other  = P.names(people) !== '' && !people.some(function(person) {
    return P.people.indexOf(person) !== -1;
  });
  const name   = window.dolical.util.config().planForOthers ? P.names(people) : '';
  const label  = P.focus ? item.label : item.soc || item.label;
  return {
    label: label,
    more: [P.focus ? '' : item.label, name].filter(Boolean).join(', '),
    other: other,
    color: ''
  };
};

/**
 * Inside of a block of the week, as in the calendar : its hours, its name, a line more.
 *
 * @param   {Date}   start Start
 * @param   {Date}   end   End
 * @param   {String} label Name
 * @param   {String} more  Line more, '' for none
 * @param   {Number} height Height of the block : no line is cut at its foot
 * @param   {String} icon   Classes of its icon, '' for none
 * @returns {String}        HTML
 */
window.dolical.plan.inside = function(start, end, label, more, height, icon) {
  const U     = window.dolical.util;
  const room  = Math.floor((height - 20) / 16);
  const extra = more && room > 1;
  return '<div class="ra-block__head">' + (icon ? '<i class="' + U.esc(icon) + '"></i>' : '') + '<span class="ra-block__time">' + U.esc(U.time(start) + ' – ' + U.time(end)) + '</span>'
    // No line left for it : after the hours
    + (more && !extra && !icon ? '<span class="dolical-plan__more">' + U.esc(more) + '</span>' : '') + '</div>'
    + '<div class="ra-block__label" style="--plan-lines:' + Math.max(1, room - (extra ? 1 : 0)) + '">' + U.esc(label || U.t('untitled')) + '</div>'
    + (extra ? '<div class="ra-block__sub">' + U.esc(more) + '</div>' : '');
};

/**
 * Slot of the week under the pointer.
 *
 * @param   {Number}  x       Pointer
 * @param   {Number}  y       Pointer
 * @param   {Number}  minutes Length of the block
 * @param   {Number}  grip    Minutes between the top of the block and the pointer ; -1 : the block starts in the half
 *                            hour under the pointer
 * @returns {Object|null}     {column, day, start : minutes}
 */
window.dolical.plan.slotAt = function(x, y, minutes, grip) {
  const P    = window.dolical.plan;
  const week = document.querySelector('.dolical-plan__week');
  const head = document.querySelector('.dolical-plan__days');
  const box  = week.getBoundingClientRect();
  if (x < box.left || x > box.right || y < head.getBoundingClientRect().bottom || y > box.bottom) {
    return null;
  }
  const column = Array.from(document.querySelectorAll('.dolical-plan__col')).find(function(candidate) {
    const rect = candidate.getBoundingClientRect();
    return x >= rect.left && x < rect.right;
  });
  if (!column) {
    return null;
  }
  const pointed = P.from * 60 + (y - column.getBoundingClientRect().top) * 60 / P.hour;
  const start   = (grip < 0 ? Math.floor(pointed / P.SNAP) : Math.round((pointed - grip) / P.SNAP)) * P.SNAP;
  return {
    column: column,
    day: window.dolical.util.fromDayKey(column.getAttribute('data-date')),
    start: Math.max(P.from * 60, Math.min(start, P.to * 60 - minutes))
  };
};

/**
 * Date of a minute of a day.
 *
 * @param   {Date}   day    Midnight of the day
 * @param   {Number} minute Minute of the day
 * @returns {Date}
 */
window.dolical.plan.dateAt = function(day, minute) {
  return new Date(day.getFullYear(), day.getMonth(), day.getDate(), 0, minute);
};

/**
 * Show where a block would land.
 *
 * @param   {Object} slot    Slot
 * @param   {Number} minutes Length of the block
 * @param   {Number} id      Event that moves, 0 for a block to place
 * @returns {void}
 */
window.dolical.plan.drawGhost = function(slot, minutes, id) {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const start  = P.dateAt(slot.day, slot.start);
  const end    = new Date(start.getTime() + minutes * 60000);
  const held   = id ? P.own(id) : (P.drag ? P.drag.block : P.block(P.selected));
  const height = Math.max(18, minutes * P.hour / 60 - 2);
  let $ghost   = $('.dolical-plan__ghost');
  if (!$ghost.length) {
    $ghost = $('<div class="ra-block dolical-plan__ghost"></div>');
  }
  if ($ghost.parent()[0] !== slot.column) {
    $ghost.appendTo(slot.column);
  }
  const busy = P.warning(held && held.people ? held.people : P.people, start, end, id);
  $ghost.toggleClass('is-busy', !!busy).toggleClass('is-short', height < 34)
    .html(P.inside(start, end, held ? (held.line ? held.line.label : held.label) : '', busy, height, busy ? 'fas fa-exclamation-triangle' : ''));
  $ghost[0].style.cssText = '--ra-top:' + ((slot.start - P.from * 60) * P.hour / 60 + 1) + 'px;--ra-height:' + height + 'px;--ra-left:0%;--ra-width:100%';
};

/**
 * Why a slot would be a mistake, from what is displayed : one of the people is taken, or the time is over.
 *
 * @param   {Array}  people People of the block
 * @param   {Date}   start  Start
 * @param   {Date}   end    End
 * @param   {Number} id     Event that moves, 0 for a block to place
 * @returns {String}        Empty when the slot is fine
 */
window.dolical.plan.warning = function(people, start, end, id) {
  const P     = window.dolical.plan;
  const U     = window.dolical.util;
  const taken = P.items(U.startOfDay(start)).some(function(item) {
    // Their blocks, and the events of their agendas ; not what they declined
    const theirs = (item.own ? item.people : item.userIds || []).some(function(person) {
      return people.indexOf(person) !== -1 && !(item.answers && item.answers[person] === -1);
    });
    return theirs && item.id !== id && item.busy !== false && (item.allDay || (item.s < end && item.e > start));
  });
  if (taken) {
    return U.t('planBusy');
  }
  return start < new Date() ? U.t('planPastTitle') : '';
};

/**
 * Ask before a slot that would be a mistake : one of the people has something else then, in the week displayed or not,
 * or the time is over.
 *
 * @param   {Array}    people People of the block
 * @param   {Date}     start  Start
 * @param   {Date}     end    End
 * @param   {Number}   id     Event that moves, 0 for a block to place
 * @param   {Function} done   Called when the slot is fine, or wanted anyway
 * @returns {void}
 */
window.dolical.plan.check = function(people, start, end, id, done) {
  const P   = window.dolical.plan;
  const U   = window.dolical.util;
  // A team agenda is never taken
  const persons = people.filter(function(person) {
    return person > 0;
  });
  const ask = function(conflict) {
    const lines = [];
    $('.dolical-plan').removeClass('is-busy');
    if (conflict) {
      lines.push(U.t('planClash').replace('%NAME%', P.name(conflict.userId) || conflict.name).replace('%EVENT%', conflict.label || U.t('untitled'))
        .replace('%HOURS%', conflict.allDay ? U.t('allDay').toLowerCase() : P.when(new Date(conflict.start * 1000), new Date(conflict.end * 1000))));
    }
    if (start < new Date()) {
      lines.push(U.t('planPast'));
    }
    if (!lines.length) {
      done();
      return;
    }
    P.clearGhost();
    U.ask({title: U.t(conflict ? 'planBusy' : 'planPastTitle'), text: lines.join(' '), confirm: U.t('planAnyway'), icon: 'fas fa-exclamation-triangle'}, done);
  };
  if (!persons.length) {
    ask(null);
    return;
  }
  $('.dolical-plan').addClass('is-busy');
  $.getJSON(U.config().urls.interventions, {
    action: 'conflict',
    token: U.token(),
    users: persons.join(','),
    start: Math.floor(start.getTime() / 1000),
    end: Math.floor(end.getTime() / 1000),
    id: id
  }).done(function(response) {
    ask(response.conflict || null);
  }).fail(function() {
    ask(null);
  });
};

/**
 * Hide where a block would land.
 *
 * @returns {void}
 */
window.dolical.plan.clearGhost = function() {
  $('.dolical-plan__ghost').remove();
};

/**
 * The pointer over the week : the slot the block chosen would take, or the time of the cut.
 *
 * @param   {jQuery.Event} event Pointer
 * @returns {void}
 */
window.dolical.plan.hover = function(event) {
  const P = window.dolical.plan;
  if (P.cutting) {
    P.drawCut(event.clientY);
    return;
  }
  if (P.drag || event.pointerType !== 'mouse') {
    return;
  }
  const block = P.block(P.selected);
  // Over an event already there : the block would take its date
  const item  = block && !P.fitting ? P.fitAt(event.target) : undefined;
  if (!P.fitting) {
    P.aim(item);
  }
  const slot  = block && !item && !P.fitting && !P.tooLong(block.minutes) && !$(event.target).closest('.is-own').length ? P.slotAt(event.clientX, event.clientY, block.minutes, -1) : null;
  if (slot) {
    P.drawGhost(slot, block.minutes, 0);
  } else {
    P.clearGhost();
  }
};

/**
 * Click in the week : the block chosen lands there, on an event already there its card opens ; on an event being cut,
 * the cut.
 *
 * @param   {jQuery.Event} event Click
 * @returns {void}
 */
window.dolical.plan.clickWeek = function(event) {
  const P    = window.dolical.plan;
  const $own = $(event.target).closest('.is-own');
  if (Date.now() - (P.draggedAt || 0) < 300) {
    return;
  }
  if (P.cutting) {
    if (parseInt($own.attr('data-event'), 10) === P.cutting) {
      P.drawCut(event.clientY);
      P.cut();
    } else {
      P.stopCut();
    }
    return;
  }
  const block = P.block(P.selected);
  if ($own.length || Date.now() < P.quiet) {
    return;
  }
  if (!block) {
    if (P.blocks().length) {
      window.dolical.util.toast(window.dolical.util.t('planHelpChoose'));
    }
    return;
  }
  const slot = P.slotAt(event.clientX, event.clientY, block.minutes, -1);
  const item = P.fitAt(event.target);
  if (item) {
    P.openFit(block, item, slot, event.target);
  } else if (slot) {
    P.place(block, slot);
  }
};

/*
 * What the pointer does
 */

/**
 * Place a block.
 *
 * @param   {Object} block Block
 * @param   {Object} slot  Slot
 * @param   {Number} known Event the user knows is there, not asked about ; none by default
 * @returns {void}
 */
window.dolical.plan.place = function(block, slot, known) {
  const P = window.dolical.plan;
  const U = window.dolical.util;
  if (P.tooLong(block.minutes)) {
    P.selected = block.key;
    P.drawSide();
    U.toast(U.t('planTooLong').replace('%DURATION%', P.duration(block.minutes)), 'error');
    return;
  }
  if ($('.dolical-plan').hasClass('is-busy')) {
    return;
  }
  const start = P.dateAt(slot.day, slot.start);
  const end   = new Date(start.getTime() + block.minutes * 60000);
  P.check(P.people, start, end, known || 0, function() {
    P.last    = block.line.id;
    P.touched = P.touched.concat([block.line.id]);
    P.send({action: 'place', line: block.line.id, unit: block.unit, piece: block.piece, start: Math.floor(start.getTime() / 1000), end: Math.floor(end.getTime() / 1000), allday: 0, user: P.person, users: P.people.slice(1).join(',')}, '', function(response) {
      P.lit = response.id;
      P.notice(U.t('planPlaced').replace('%WHEN%', P.whenWho(start, end, P.people)), function() {
        P.send({action: 'unplace', id: response.id});
      });
    });
  });
};

/**
 * A slot and the people it is for, when it may be for others.
 *
 * @param   {Date}  start Start
 * @param   {Date}  end   End
 * @param   {Array} who   People
 * @returns {String}
 */
window.dolical.plan.whenWho = function(start, end, who) {
  const P = window.dolical.plan;
  return P.when(start, end) + (window.dolical.util.config().planForOthers && P.names(who) ? ', ' + P.names(who) : '');
};

/**
 * Move a block placed, and give it to other people.
 *
 * @param   {Object}     own   Block
 * @param   {Date}       start Start
 * @param   {Date}       end   End
 * @param   {Array|null} who   People it goes to, its agenda first ; null for the same ones
 * @param   {Function}   done  Called once it is saved
 * @returns {void}
 */
window.dolical.plan.move = function(own, start, end, who, done) {
  const P      = window.dolical.plan;
  const U      = window.dolical.util;
  const people = who || own.people;
  // A whole day stays one when it is moved from its card
  const allDay = own.allDay && end - start > 12 * 3600000 ? 1 : 0;
  const from   = Math.floor(start.getTime() / 1000);
  const to     = Math.floor(end.getTime() / 1000);
  if (from === own.start && to === own.end && !who) {
    P.drawWeek();
    return;
  }
  // Other people : the interventions change them all at once ; the same ones, the calendar moves the event
  const send = function(fields, then) {
    P.send($.extend({action: 'move', id: own.id}, who ? {} : {from_user: 0, to_user: 0}, fields), who ? '' : U.config().urls.event, then);
  };
  P.check(people, start, end, own.id, function() {
    send({start: from, end: to, allday: allDay, users: people.join(',')}, function() {
      P.lit = own.id;
      if (who) {
        P.setPeople(who);
      }
      if (start < P.day || start >= U.addDays(P.day, P.days())) {
        P.day    = P.firstDay(start);
        P.events = [];
      }
      P.notice(U.t('planMoved').replace('%WHEN%', P.whenWho(start, end, people)), function() {
        send({start: own.start, end: own.end, allday: own.allDay ? 1 : 0, users: own.people.join(',')});
      });
      if (done) {
        done();
      }
    });
  });
};

/**
 * Take a block out of the calendar. Asked first when more than its slot would be lost. An event that was there before its
 * block stays, without it.
 *
 * @param   {Number} id Event
 * @returns {void}
 */
window.dolical.plan.remove = function(id) {
  const P   = window.dolical.plan;
  const U   = window.dolical.util;
  const own = P.own(id);
  if (!own) {
    return;
  }
  if (own.rich) {
    U.ask({title: U.t('planUnplace'), text: U.t('planUnplaceText'), confirm: U.t('planUnplace'), icon: 'fas fa-inbox'}, function() {
      P.send({action: 'unplace', id: id});
    });
    return;
  }
  P.send({action: 'unplace', id: id}, '', function(response) {
    P.notice(U.t(own.kept ? 'planReleased' : 'planUnplaced'), function() {
      if (own.kept) {
        P.send({action: 'fit', line: response.line, unit: response.unit, piece: response.piece, id: id, stretch: 0});
        return;
      }
      P.send({action: 'place', line: response.line, unit: response.unit, piece: response.piece, start: own.start, end: own.end, allday: own.allDay ? 1 : 0, user: own.ownerId, users: own.people.filter(function(person) {
        return person !== own.ownerId;
      }).join(',')});
    });
  });
};

/**
 * Press on a block, to place or placed : it follows a mouse at once, a finger once it stayed on it. Before, the finger
 * scrolls the week or taps the block.
 *
 * @param   {jQuery.Event} event Pointer
 * @returns {void}
 */
window.dolical.plan.press = function(event) {
  const P     = window.dolical.plan;
  const touch = event.pointerType !== 'mouse';
  if (event.button !== 0 || P.cutting || (touch && P.drag) || $(event.target).closest('button').length || $('.dolical-plan').hasClass('is-busy')) {
    return;
  }
  const $element = $(this);
  const placed   = $element.hasClass('is-own');
  const own      = placed ? P.own(parseInt($element.attr('data-event'), 10)) : null;
  const block    = placed ? null : P.block($element.attr('data-key'));
  if ((placed && (!own || !own.editable)) || (!placed && !block)) {
    return;
  }
  P.drag = {
    mode: placed ? 'move' : 'new',
    own: own,
    block: block,
    minutes: block ? block.minutes : (own.allDay ? 60 : Math.round((own.end - own.start) / 60)),
    // Where the block is held : a new one hangs under the pointer, one placed keeps its place under it
    grip: placed && !own.allDay ? (event.clientY - this.getBoundingClientRect().top) * 60 / P.hour : 10,
    x: event.clientX,
    y: event.clientY,
    pointerId: event.pointerId,
    touch: touch,
    held: !touch,
    active: false,
    slot: null,
    element: this
  };
  if (touch) {
    P.drag.hold = setTimeout(function() {
      if (P.drag) {
        P.drag.held = true;
        $(P.drag.element).addClass('is-held');
        if (navigator.vibrate) {
          navigator.vibrate(15);
        }
      }
    }, P.HOLD);
  }
  $(document).off('.dolicalplan').on('pointermove.dolicalplan', P.follow).on('pointerup.dolicalplan', P.release).on('pointercancel.dolicalplan', P.stopDrag);
};

/**
 * Follow the pointer.
 *
 * @param   {jQuery.Event} event Pointer
 * @returns {void}
 */
window.dolical.plan.follow = function(event) {
  const P    = window.dolical.plan;
  const drag = P.drag;
  const x    = event.clientX;
  const y    = event.clientY;
  const far  = drag ? Math.abs(x - drag.x) + Math.abs(y - drag.y) : 0;
  if (!drag || event.pointerId !== drag.pointerId || (!drag.active && far < 5)) {
    return;
  }
  // A finger that moves before it holds the block scrolls the week
  if (!drag.held) {
    if (far > 10) {
      P.stopDrag();
    }
    return;
  }
  if (!drag.active) {
    drag.active = true;
    P.closeCard();
    P.hideNotice();
    $('body').addClass('dolical-plan-dragging');
    $(drag.element).addClass('is-dragged');
    drag.$clone = $('<div class="dolical-plan__clone"></div>').text((drag.own || drag.block.line).label).appendTo('body');
  }

  // Held near the top or the bottom of the hours : they scroll
  const week = document.querySelector('.dolical-plan__week');
  const box  = week.getBoundingClientRect();
  const head = document.querySelector('.dolical-plan__days').getBoundingClientRect().bottom;
  if (x > box.left && x < box.right) {
    week.scrollTop += y > box.bottom - 24 ? 12 : (y > head - 10 && y < head + 24 ? -12 : 0);
  }

  // Over an event already there, a block to place would take its date
  const under = document.elementFromPoint(x, y);
  drag.fit  = drag.block ? P.fitAt(under) : undefined;
  P.aim(drag.fit);
  drag.slot = P.tooLong(drag.minutes) && drag.block ? null : P.slotAt(x, y, drag.minutes, drag.grip);
  drag.$clone.toggle(!drag.slot || !!drag.fit).css({left: x + 10, top: y + 10});
  if (drag.slot && !drag.fit) {
    P.drawGhost(drag.slot, drag.minutes, drag.own ? drag.own.id : 0);
  } else {
    P.clearGhost();
  }

  // Held over the arrows : another week
  const nav = $(under).closest('.dolical-plan [data-plan-nav]').attr('data-plan-nav') || '';
  if (nav !== (drag.nav || '')) {
    clearInterval(drag.timer);
    drag.nav   = nav;
    drag.timer = nav ? setInterval(function() {
      P.go(nav);
    }, 700) : null;
  }
};

/**
 * Let the block held go back where it was.
 *
 * @returns {Object|null} What the pointer held
 */
window.dolical.plan.stopDrag = function() {
  const P    = window.dolical.plan;
  const drag = P.drag;
  $(document).off('.dolicalplan');
  P.drag = null;
  if (drag) {
    clearTimeout(drag.hold);
    $(drag.element).removeClass('is-held');
  }
  if (drag && drag.active) {
    clearInterval(drag.timer);
    $('.dolical-plan__clone').remove();
    $(drag.element).removeClass('is-dragged');
    $('body').removeClass('dolical-plan-dragging');
    P.clearGhost();
    P.aim(null);
    // The click that ends the gesture is not one
    P.draggedAt = Date.now();
  }
  return drag;
};

/**
 * Release : the block lands.
 *
 * @param   {jQuery.Event} event Pointer
 * @returns {void}
 */
window.dolical.plan.release = function(event) {
  const P    = window.dolical.plan;
  const drag = P.stopDrag();
  if (!drag || !drag.active) {
    return;
  }
  const under = document.elementFromPoint(event.clientX, event.clientY);
  if (drag.mode === 'new' && drag.fit) {
    P.openFit(drag.block, drag.fit, drag.slot, under);
  } else if (drag.mode === 'new') {
    // Too long : the week refuses it, the side tells how to cut it
    const slot = drag.slot || (P.tooLong(drag.minutes) ? P.slotAt(event.clientX, event.clientY, drag.minutes, 0) : null);
    if (slot) {
      P.place(drag.block, slot);
    }
  } else if (drag.slot) {
    const start = P.dateAt(drag.slot.day, drag.slot.start);
    P.move(drag.own, start, new Date(start.getTime() + drag.minutes * 60000), 0);
  } else if ($(under).closest('.dolical-plan__side').length) {
    P.remove(drag.own.id);
  }
};

/*
 * A block cut
 */

/**
 * Cut a block placed : a line follows the pointer over it, the click cuts there.
 *
 * @param   {Number} id Event
 * @returns {void}
 */
window.dolical.plan.startCut = function(id) {
  const P        = window.dolical.plan;
  const U        = window.dolical.util;
  const again    = P.cutting === id;
  const $element = $('.dolical-plan__col .dolical-plan__event[data-event="' + id + '"]');
  P.stopCut();
  P.clearGhost();
  if (again || !$element.length) {
    return;
  }
  P.cutting = id;
  $element.addClass('is-cutting').append('<span class="dolical-plan__cutline"><b></b></span>');
  const box = $element[0].getBoundingClientRect();
  P.drawCut((box.top + box.bottom) / 2);
  U.toast(U.t('planCutClick'));
};

/**
 * Draw the line of the cut.
 *
 * @param   {Number} y Pointer
 * @returns {void}
 */
window.dolical.plan.drawCut = function(y) {
  const P        = window.dolical.plan;
  const own      = P.own(P.cutting);
  const $element = $('.dolical-plan__event.is-cutting');
  if (!own || !$element.length) {
    return;
  }
  const length = (own.end - own.start) / 60;
  const held   = (y - $element[0].getBoundingClientRect().top) * 60 / P.hour;
  P.cutAt      = Math.max(P.STEP, Math.min(length - P.STEP, Math.round(held / P.STEP) * P.STEP));
  $element.find('.dolical-plan__cutline').css('top', P.cutAt * P.hour / 60).find('b')
    .text(window.dolical.util.t('planCutAt').replace('%HOUR%', window.dolical.util.time(new Date((own.start + P.cutAt * 60) * 1000))));
};

/**
 * Leave the cut.
 *
 * @returns {void}
 */
window.dolical.plan.stopCut = function() {
  window.dolical.plan.cutting = 0;
  $('.dolical-plan__event.is-cutting').removeClass('is-cutting').find('.dolical-plan__cutline').remove();
};

/**
 * Cut the block where the line is.
 *
 * @returns {void}
 */
window.dolical.plan.cut = function() {
  const P   = window.dolical.plan;
  const own = P.own(P.cutting);
  P.stopCut();
  if (own) {
    P.send({action: 'cutevent', id: own.id, at: own.start + P.cutAt * 60}, '', function(response) {
      P.notice(window.dolical.util.t('planCutDone'), function() {
        P.send({action: 'uncut', id: own.id, other: response.id});
      });
    });
  }
};
