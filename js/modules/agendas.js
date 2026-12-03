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
 * \file    js/modules/agendas.js
 * \ingroup dolical
 * \brief   Page of the team agendas : their colors drawn, an agenda changed under its line, deleted with its events
 *          only once confirmed in a modal.
 */

'use strict';

window.dolical.agendas = {};

/**
 * Team agendas page init.
 *
 * @returns {void}
 */
window.dolical.agendas.init = function() {
  const $page = $('.dolical-agendas');
  if (!$page.length) {
    return;
  }
  window.dolical.util.applyColors($page);

  // Renamed and colored under its line : one agenda at a time, Cancel puts back what it had
  const toggleEdit = function($entry, open) {
    const $form = $entry.find('.dolical-agendas__edit');
    if (!open) {
      $form[0].reset();
    }
    $form.prop('hidden', !open);
    $entry.find('.dolical-agendas__edit-toggle').attr('aria-expanded', open ? 'true' : 'false').toggleClass('is-active', open);
    if (open) {
      $form.find('input[name=label]').trigger('focus').trigger('select');
    }
  };
  $page.on('click', '.dolical-agendas__edit-toggle', function() {
    const $entry = $(this).closest('.dolical-agendas__entry');
    const open = $entry.find('.dolical-agendas__edit').prop('hidden');
    $page.find('.dolical-agendas__edit:not([hidden])').each(function() {
      toggleEdit($(this).closest('.dolical-agendas__entry'), false);
    });
    toggleEdit($entry, open);
  });
  $page.on('click', '.dolical-agendas__edit-cancel', function() {
    toggleEdit($(this).closest('.dolical-agendas__entry'), false);
  });

  // Its events go with it : asked in a modal first, then everything stays busy until the page comes back
  const $modal = $('#dolical-agenda-delete-modal');
  $page.on('submit', '.dolical-agendas__delete', function(event) {
    if (this.getAttribute('data-confirmed') === '1') {
      return;
    }
    event.preventDefault();
    const form = this;
    $modal.removeClass('is-busy');
    $modal.find('.dolical-confirm__heading').text(form.getAttribute('data-heading'));
    $modal.find('.dolical-confirm__text').text(form.getAttribute('data-text'));
    $modal.find('.dolical-agendas__delete-confirm').prop('disabled', false).find('i').attr('class', 'fas fa-trash-alt');
    $modal.find('.dolical-agendas__delete-confirm').off('click').on('click', function() {
      $modal.addClass('is-busy');
      $(this).prop('disabled', true).find('i').attr('class', 'fas fa-spinner fa-spin');
      $(form).find('button[type=submit]').prop('disabled', true).find('i').attr('class', 'fas fa-spinner fa-spin');
      form.setAttribute('data-confirmed', '1');
      // The native submit sends the form without passing here again
      form.submit();
    });
    $modal.addClass('modal-active');
    // Cancel is the safe choice : Enter right away keeps the agenda
    $modal.find('.modal-footer .modal-close').trigger('focus');
  });
  $(document).on('keydown', function(event) {
    if (event.key === 'Escape' && $modal.hasClass('modal-active') && !$modal.hasClass('is-busy')) {
      $modal.removeClass('modal-active');
    }
  });
};
