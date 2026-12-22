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
 * \file    js/dolical_inbox.js
 * \ingroup dolical
 * \brief   Script of DoliCal inside a mail application (module_parts 'inboxjs'), without jQuery :
 *          - a line above the text of a mail that offers a meeting (ajax/mailline.php) : a click on a date plans it, the
 *            line then offers to confirm by mail, to change it or to cancel ;
 *          - « Open the whole agenda » of its agenda panel, and « Other » of the line, open the calendar of DoliCal in a
 *            window of the application, on a date of the mail open (dolical_print_calendar()).
 */
(function() {
  'use strict';

  const script = document.currentScript ? document.currentScript.src : '';
  const tools  = window.Dolibarr && window.Dolibarr.tools ? window.Dolibarr.tools.inbox : null;
  if (!tools || typeof window.Dolibarr.on !== 'function') {
    return;
  }

  /** Folders whose mails offer no meeting to the user */
  const SKIPPED = ['sent', 'drafts', 'junk', 'trash'];
  /** Time a line read is kept : the mail is drawn again each time something changes on it */
  const KEEP_MS = 120000;

  /** Lines read, by mail : {at, data} */
  const known = new Map();
  /** Events planned from this page : they may be cancelled in one click, an older one is changed in its form */
  const planned = new Set();
  /** Mails on screen : {mail, body} */
  let shown = [];

  /**
   * The agenda the mail application gives to the user : DoliCal only when its hook inboxAgendaProvider gave it (rights
   * of the user checked there), else the application keeps its own behaviour.
   *
   * @returns {Object|null} {label, urls}
   */
  function provider() {
    const agenda = typeof tools.ctxJson === 'function' ? tools.ctxJson('INBOX_AGENDA_JSON', {}) : {};
    const found  = agenda && agenda.provider ? agenda.provider : null;
    return found && found.source === 'dolical' && found.urls && found.urls.openAll ? found : null;
  }

  /**
   * What the application recognized on a mail (third party, contact, documents) : known for the mail open only.
   *
   * @param   {Number} id Mail
   * @returns {Object}
   */
  function context(id) {
    const open = typeof tools.mailContext === 'function' ? tools.mailContext() : null;
    return open && +open.id === +id ? open : {id: id};
  }

  /**
   * The events changed : the agenda panel and the lines on screen are read again.
   *
   * @param   {Number} [id]   Mail whose line is known already
   * @param   {Object} [data] Its line
   * @returns {void}
   */
  function refresh(id, data) {
    if (tools.agenda && typeof tools.agenda.refresh === 'function') {
      tools.agenda.refresh();
    }
    known.clear();
    if (id && data) {
      known.set(id, {at: Date.now(), data: data});
    }
    shown.filter(item => item.body.isConnected).forEach(item => show(item.mail, item.body));
  }

  /*
   * Windows
   */

  /**
   * A page of DoliCal in a window of the application.
   *
   * @param   {String} key     Kind of window
   * @param   {String} address Address
   * @param   {String} title   Title
   * @returns {void}
   */
  function openWindow(key, address, title) {
    if (!tools.openPageWindow({key: key, url: address, title: title, onClose: () => refresh()})) {
      window.open(address, '_blank', 'noopener');
    }
  }

  /**
   * The calendar, for a mail : on its nearest date, or on the one given. Without a mail, on today.
   *
   * @param   {Object|null} mail  Mail (context())
   * @param   {Number}      start Date of the mail, 0 for the nearest one
   * @returns {void}
   */
  function openCalendar(mail, start) {
    const calendar = provider();
    // {ctx} : a token of one use of the mail, read by the page in PHP ; the others : what the application recognized
    // on the mail. Without a mail, they are emptied.
    const url = calendar.urls.openAll + (calendar.urls.openAll.indexOf('?') === -1 ? '?' : '&')
      + 'inboxctx={ctx}&socid={socid}&contactids={contactids}&projectid={projectid}&elements={elements}'
      + (start ? '&maildate=' + start : '');
    tools.moduleUrlCtx(url, mail, {}).then(address => openWindow('dolical-calendar', address, calendar.label || ''));
  }

  window.Dolibarr.on('inbox:agenda:action', function(ctx) {
    if (!ctx || ctx.action !== 'openAll' || !provider() || typeof tools.openPageWindow !== 'function' || typeof tools.moduleUrlCtx !== 'function') {
      return;
    }
    ctx.handled = true;
    openCalendar(ctx.mail || null, 0);
  });

  /*
   * Line above a mail
   */

  if (!script || !['post', 'html', 'raw', 'ic', 'toast', 'token', 'openPageWindow', 'moduleUrlCtx'].every(name => typeof tools[name] === 'function')) {
    return;
  }
  const {html, raw, ic} = tools;

  /**
   * Call an endpoint of DoliCal.
   *
   * @param   {String}      name   File of ajax/
   * @param   {Object}      values Values
   * @param   {Boolean}     change True to change something (POST with the token of the session), else a reading
   * @returns {Promise<Object>}    Answer, rejected with the message of the server
   */
  async function call(name, values, change) {
    const url = new URL('../ajax/' + name, script);
    url.search = change ? '' : new URLSearchParams(values).toString();
    const options = {credentials: 'same-origin'};
    if (change) {
      options.method = 'POST';
      options.body   = new URLSearchParams(Object.assign({token: tools.token()}, values));
    }
    const response = await fetch(url, options);
    // The login page when the session is over : not JSON
    const answer = await response.json().catch(() => null);
    if (!answer || !answer.success) {
      throw new Error((answer && answer.error) || '');
    }
    return answer;
  }

  /**
   * Token of one use of a mail, '' when the application gives none (protected mailbox).
   *
   * @param   {Number} id Mail
   * @returns {Promise<String>}
   */
  async function mailToken(id) {
    return (await tools.post('mail', 'context', {id: +id})).token || '';
  }

  /**
   * The line of a mail, read when it is not known : silent when it cannot be, the mail is read without it.
   *
   * @param   {Object}  mail Mail
   * @param   {Element} body Text of the mail on screen
   * @returns {Promise<void>}
   */
  async function show(mail, body) {
    const kept = known.get(mail.id);
    if (kept && Date.now() - kept.at < KEEP_MS) {
      draw(mail, body, kept.data);
      return;
    }
    try {
      const token = await mailToken(mail.id);
      if (token === '') {
        return;
      }
      const data = await call('mailline.php', {inboxctx: token}, false);
      known.set(mail.id, {at: Date.now(), data: data});
      if (body.isConnected) {
        draw(mail, body, data);
      }
    } catch (error) {
      // The mail is read without it, rather than with a line that may be wrong
      console.warn('DoliCal: line of the mail not read', error);
      if (body.isConnected) {
        draw(mail, body, {planned: null, dates: []});
      }
    }
  }

  /**
   * Draw the line above the text of a mail, nothing without a date nor a meeting.
   *
   * @param   {Object}  mail Mail
   * @param   {Element} body Text of the mail on screen
   * @param   {Object}  data Answer of ajax/mailline.php
   * @returns {void}
   */
  function draw(mail, body, data) {
    const previous = body.parentElement ? body.parentElement.querySelector(':scope > .dolical-mailline') : null;
    const hadFocus = !!previous && previous.contains(document.activeElement);
    if (previous) {
      previous.remove();
    }
    if (!data.planned && !data.dates.length) {
      return;
    }

    const line = document.createElement('div');
    line.className = 'ibx-readbanners dolical-mailline';
    line.innerHTML = data.planned ? plannedHtml(data) : datesHtml(data);
    body.before(line);
    line.addEventListener('click', event => {
      const button = event.target.closest('button[data-do]');
      if (button && !line.classList.contains('is-working')) {
        run(button.dataset.do, mail, body, data, line, +button.dataset.start || 0);
      }
    });
    // The button clicked is gone : the keyboard goes on from the line
    if (hadFocus) {
      line.querySelector('button').focus();
    }
  }

  function datesHtml(data) {
    return html`<div class="ibx-banner ibx-banner--info" role="group" aria-label="${data.texts.title}">${raw(ic('agenda'))}
      <b class="dolical-mailline__title">${data.texts.title}</b>
      ${data.dates.map(date => html`<button type="button" class="ibx-btn ibx-btn--sm dolical-mailline__date" data-do="${date.hasTime ? 'plan' : 'open'}" data-start="${date.start}" title="${date.title}">${date.label}${date.state && html` <span class="dolical-mailline__state${date.busy ? ' is-busy' : ''}">${date.state}</span>`}</button>`)}
      <button type="button" class="ibx-btn ibx-btn--sm ibx-btn--ghost" data-do="open" aria-haspopup="dialog">${data.texts.other}</button></div>`;
  }

  function plannedHtml(data) {
    const event   = data.planned;
    const buttons = [];
    if (tools.ctx && tools.ctx('INBOX_CAN_SEND', false) && typeof tools.compose === 'function') {
      buttons.push(html`<button type="button" class="ibx-btn ibx-btn--sm ibx-btn--primary" data-do="reply">${data.texts.confirm}</button>`);
    }
    if (event.canEdit) {
      buttons.push(html`<button type="button" class="ibx-btn ibx-btn--sm" data-do="edit" aria-haspopup="dialog">${data.texts.edit}</button>`);
    }
    if (event.canDelete && planned.has(event.id)) {
      buttons.push(html`<button type="button" class="ibx-btn ibx-btn--sm ibx-btn--ghost" data-do="cancel">${data.texts.cancel}</button>`);
    }
    return html`<div class="ibx-banner dolical-mailline__done" role="status">${raw(ic('check'))}
      <span class="dolical-mailline__when" title="${event.title}"><b>${data.texts.planned}</b><span>${event.label}</span></span>${buttons}</div>`;
  }

  /**
   * A button of the line.
   *
   * @param   {String}  what  plan, open, reply, edit or cancel
   * @param   {Object}  mail  Mail
   * @param   {Element} body  Text of the mail on screen
   * @param   {Object}  data  Answer of ajax/mailline.php
   * @param   {Element} line  Line
   * @param   {Number}  start Date of the button
   * @returns {Promise<void>}
   */
  async function run(what, mail, body, data, line, start) {
    if (what === 'open') {
      openCalendar(context(mail.id), start);
      return;
    }
    if (what === 'reply') {
      tools.compose({mode: 'reply', mail: mail.id, html: data.planned.reply});
      return;
    }
    if (what === 'edit') {
      const url = String(provider().urls.open).split('{id}').join(data.planned.id) + '&action=edit';
      openWindow('dolical-event', url, data.planned.title);
      return;
    }

    line.classList.add('is-working');
    line.setAttribute('aria-busy', 'true');
    try {
      if (what === 'plan') {
        const open   = context(mail.id);
        const answer = await call('mailline.php', {
          action: 'plan',
          inboxctx: await mailToken(mail.id),
          start: start,
          socid: open.thirdparty ? open.thirdparty.id : 0,
          projectid: open.project ? open.project.id : 0,
          contactids: open.contact ? open.contact.id : '',
          elements: (open.elements || []).map(element => element.type + ':' + element.id).join(',')
        }, true);
        if (answer.planned) {
          planned.add(answer.planned.id);
        }
        refresh(mail.id, answer);
      } else {
        await call('event.php', {action: 'delete', id: data.planned.id, scope: 'one'}, true);
        planned.delete(data.planned.id);
        tools.toast(data.texts.cancelled);
        refresh();
      }
    } catch (error) {
      line.classList.remove('is-working');
      line.removeAttribute('aria-busy');
      tools.toast(error.message || data.texts.error, {error: true});
    }
  }

  // Each mail drawn, alone or in a conversation : the application calls it with the mail and its place on screen. An
  // invitation has its own card there, a newsletter is no meeting.
  const before = tools.bindMailExtras;
  tools.bindMailExtras = function(mail, root) {
    if (typeof before === 'function') {
      before(mail, root);
    }
    const body = root ? root.querySelector('.ibx-readbody') : null;
    if (!body || !mail || !provider() || mail.invite || mail.unsubscribe || SKIPPED.includes(mail.folder_role)) {
      return;
    }
    shown = shown.filter(item => item.body.isConnected);
    shown.push({mail: mail, body: body});
    show(mail, body);
  };
})();
