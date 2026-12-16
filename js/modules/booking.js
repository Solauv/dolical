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
 * \file    js/modules/booking.js
 * \ingroup dolical
 * \brief   Page of a person for the online booking : the lines of his types of appointment.
 */

'use strict';

window.dolical.booking = {};

/**
 * Lines added since the page is open : each has its own name for its editor.
 *
 * @type {number}
 */
window.dolical.booking.added = 0;

/**
 * Booking page init.
 *
 * @returns {void}
 */
window.dolical.booking.init = function() {
  if (!$('.dolical-booking-types').length) {
    return;
  }
  // Before the editors are made, the ones of the lines added later too
  if (window.CKEDITOR) {
    window.CKEDITOR.on('instanceCreated', window.dolical.booking.setNameEditor);
  }
  $(document).on('click', '.dolical-booking-types__add', window.dolical.booking.addType);
  $(document).on('click', '.dolical-booking-types__remove', window.dolical.booking.removeType);
  $(document).on('change', '.dolical-booking-types__length input', window.dolical.booking.fixLength);
  $(document).on('change', '.dolical-booking-types__visio input', window.dolical.booking.setVisio);
  window.dolical.booking.toggleAdd();
};

/**
 * The editor of the name of a type : one line, with the formatting a name may have. The name is a title, in bold on the
 * page of the customers : in bold in the editor too, without a button for it.
 *
 * @param   {Object} event Event of CKEditor
 * @returns {void}
 */
window.dolical.booking.setNameEditor = function(event) {
  const editor = event.editor;
  const $name  = $(document.getElementById(editor.name)).closest('.dolical-booking-types__name');
  if (!$name.length) {
    return;
  }
  editor.on('configLoaded', function() {
    editor.config.toolbar             = [['FontSize', 'TextColor', 'Italic', 'Underline', 'Strike', 'RemoveFormat']];
    editor.config.allowedContent      = 'strong b em i u s strike; span{color,font-size}';
    editor.config.extraAllowedContent = '';
    editor.config.editorplaceholder   = $name.attr('data-placeholder');
    editor.config.title               = $name.attr('data-title');
    // A line just added is ready to be named
    editor.config.startupFocus        = editor.name.indexOf('[new') !== -1;
  });
  editor.on('contentDom', function() {
    editor.editable().setStyles({margin: '9px 10px', 'font-weight': '600', 'line-height': '1.5'});
    window.dolical.booking.fitNameEditor(editor);
  });
  editor.on('change', function() {
    window.dolical.booking.fitNameEditor(editor);
  });
  editor.on('key', function(key) {
    // Enter, with Shift or not : a name stays on one line
    if (key.data.keyCode === 13 || key.data.keyCode === window.CKEDITOR.SHIFT + 13) {
      key.cancel();
    }
  });
};

/**
 * As high as the name : a long one, or one written big, is never cut.
 *
 * @param   {Object} editor Editor of the name
 * @returns {void}
 */
window.dolical.booking.fitNameEditor = function(editor) {
  const body = editor.editable() && editor.editable().$;
  if (body && editor.ui.space('contents')) {
    editor.ui.space('contents').setStyle('height', Math.max(38, body.offsetHeight + 18) + 'px');
  }
};

/**
 * A line more, ready to be named.
 *
 * @returns {void}
 */
window.dolical.booking.addType = function() {
  const $types = $(this).closest('.dolical-booking-types');
  window.dolical.booking.added++;
  // The model holds the script of its editor : run once the line is on the page
  $types.find('.dolical-booking-types__list').append($types.find('.dolical-booking-types__model').html().replaceAll('__LINE__', 'new' + window.dolical.booking.added));
  $types.find('.dolical-booking-types__list .dolical-booking-types__line').last().find('input[type="text"]').trigger('focus');
  window.dolical.booking.toggleAdd();
};

/**
 * A line less, its editor with it : gone for the customers once the form is saved.
 *
 * @returns {void}
 */
window.dolical.booking.removeType = function() {
  const $line = $(this).closest('.dolical-booking-types__line');
  $line.find('textarea').each(function() {
    if (window.CKEDITOR && window.CKEDITOR.instances[this.id]) {
      window.CKEDITOR.instances[this.id].destroy(true);
    }
  });
  $line.remove();
  window.dolical.booking.toggleAdd();
};

/**
 * No line more than the page may hold.
 *
 * @returns {void}
 */
window.dolical.booking.toggleAdd = function() {
  const $types = $('.dolical-booking-types');
  $types.find('.dolical-booking-types__add').toggle($types.find('.dolical-booking-types__list .dolical-booking-types__line').length < Number($types.attr('data-max')));
};

/**
 * Whether the appointments of a type have the video call link : kept in the hidden field of its line.
 *
 * @returns {void}
 */
window.dolical.booking.setVisio = function() {
  $(this).closest('.dolical-booking-types__line').find('input[name="DOLICAL_BOOKING_TYPE_VISIO[]"]').val(this.checked ? 1 : 0);
};

/**
 * The length of a type stays from 5 minutes to 8 hours.
 *
 * @returns {void}
 */
window.dolical.booking.fixLength = function() {
  const $inputs = $(this).closest('.dolical-booking-types__length').find('input');
  const typed   = 60 * (parseInt($inputs.eq(0).val(), 10) || 0) + (parseInt($inputs.eq(1).val(), 10) || 0);
  const length  = Math.min(480, Math.max(5, typed));
  $inputs.eq(0).val(Math.floor(length / 60));
  $inputs.eq(1).val(length % 60);
};
