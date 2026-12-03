<?php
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
 * \file    class/actions_dolical.class.php
 * \ingroup dolical
 * \brief   Hooks of DoliCal : a button on the cards of Dolibarr to plan an event already linked to them
 */

/**
 * Class ActionsDoliCal
 */
class ActionsDoliCal
{
    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var string Error code (or message)
     */
    public string $error = '';

    /**
     * @var array Errors
     */
    public array $errors = [];

    /**
     * @var array Hook results. Propagated to $hookmanager->resArray for later reuse
     */
    public array $results = [];

    /**
     * @var string|null String displayed by executeHook() immediately after return
     */
    public ?string $resprints;

    /**
     * Element of each card, as the calendar links it, by context of hook
     *
     * @var array
     */
    private const CARD_ELEMENTS = [
        'propalcard'            => 'propal',
        'ordercard'             => 'commande',
        'invoicecard'           => 'facture',
        'contractcard'          => 'contrat',
        'interventioncard'      => 'fichinter',
        'ticketcard'            => 'ticket',
        'expeditioncard'        => 'shipping',
        'supplier_proposalcard' => 'supplier_proposal',
        'ordersuppliercard'     => 'order_supplier',
        'invoicesuppliercard'   => 'invoice_supplier',
        'thirdpartycard'        => '',
        'thirdpartycomm'        => '',
        'projectcard'           => '',
        'contactcard'           => '',
    ];

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Types of the email templates of the module, so that the administrator can write them in the setup of the
     * email templates : invitation, change of an event, answer received by the organizer
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0 < on error, 0 on success, 1 to replace standard code
     */
    public function emailElementlist(array $parameters): int
    {
        global $langs;

        if (strpos($parameters['context'], 'emailtemplates') === false || !isModEnabled('dolical')) {
            return 0;
        }

        $langs->load('dolical@dolical');

        $picto         = img_picto('', 'dolical_color@dolical', 'class="pictofixedwidth"');
        $this->results = [
            'dolical_invitation' => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateInvitation')),
            'dolical_update'     => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateUpdate')),
            'dolical_reminder'   => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateReminder')),
            'dolical_cancel'     => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateCancel')),
            'dolical_answer'     => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateAnswer')),
            'dolical_booking'    => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateBooking')),
            'dolical_booking_reminder' => $picto . dol_escape_htmltag($langs->trans('DoliCalTemplateBookingReminder')),
        ];

        return 0;
    }

    /**
     * Button "Plan in DoliCal" on the cards : the form opens with the third party, the project, the contact
     * and the document of the card already filled in
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     Current object
     * @param  string|null  $action     Current action
     * @return int                      0 < on error, 0 on success, 1 to replace standard code
     */
    public function addMoreActionsButtons(array $parameters, $object, ?string $action): int
    {
        global $langs, $user;

        $contexts = explode(':', $parameters['context']);
        $context  = '';
        foreach ($contexts as $candidate) {
            if (array_key_exists($candidate, self::CARD_ELEMENTS)) {
                $context = $candidate;
                break;
            }
        }
        if ($context === '' || empty($object->id) || !isModEnabled('dolical') || !$user->hasRight('dolical', 'read')
            || !($user->hasRight('agenda', 'myactions', 'create') || $user->hasRight('agenda', 'allactions', 'create'))) {
            return 0;
        }

        $langs->load('dolical@dolical');

        $params = ['action' => 'create'];
        if (in_array($context, ['thirdpartycard', 'thirdpartycomm'])) {
            $params['socid'] = $object->id;
        } elseif ($context === 'contactcard') {
            $params['contactids'] = $object->id;
            $params['socid']      = $object->socid;
        } elseif ($context === 'projectcard') {
            $params['projectid'] = $object->id;
            $params['socid']     = $object->socid;
        } else {
            $params['elements'] = self::CARD_ELEMENTS[$context] . ':' . $object->id;
            $params['socid']    = $object->socid ?? 0;
            $params['projectid'] = $object->fk_project ?? 0;
        }
        $url = dol_buildpath('/dolical/dolicalindex.php', 1) . '?' . http_build_query(array_filter($params));

        // The cards print the buttons inline and ignore resPrint for this hook
        print dolGetButtonAction('', '<i class="far fa-calendar-plus pictofixedwidth"></i>' . $langs->trans('DoliCalPlanEvent'), 'default', $url, 'dolical-plan-event');

        return 0;
    }

    /**
     * Agenda panel of a mail application (context « inbox ») : its clicks open the pages of DoliCal in its windows.
     * The application fills the markers {id}, {socid}, {contactids}, {projectid} and {elements} (type:id separated by
     * commas, the format of the calendar) from the event clicked or the mail open
     *
     * @param  array $parameters ['user' => User]
     * @return int               0
     */
    public function inboxAgendaProvider(array $parameters): int
    {
        global $langs;

        $user = $parameters['user'] ?? null;
        if (!($user instanceof User) || !isModEnabled('dolical') || $user->socid > 0
            || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolical.lib.php';
        $langs->load('dolical@dolical');

        // Pages in a window : without the menus of Dolibarr
        $hide  = 'dol_hide_topmenu=1&dol_hide_leftmenu=1';
        $event = dol_buildpath('/dolical/view/dolical_event.php', 1);
        $urls  = [
            'open'    => $event . '?id={id}&' . $hide,
            'openAll' => dol_buildpath('/dolical/dolicalindex.php', 1) . '?' . $hide,
        ];
        if (dolical_can_create($user)) {
            // {ctx} : a token of the mail open, read once by the page (subject, correspondents, Message-ID)
            $urls['create'] = $event . '?action=create&socid={socid}&contactids={contactids}&projectid={projectid}&elements={elements}&inboxctx={ctx}&' . $hide;
        }

        $this->results['provider'] = ['label' => $langs->trans('DoliCalCalendar'), 'source' => 'dolical', 'urls' => $urls];

        return 0;
    }

    /**
     * Actions of a mail in a mail application (hook inboxMailActions, context inbox) : « Plan a meeting » opens the
     * page of one event, filled from the mail. The mail application fills the markers : {socid}, {contactids},
     * {projectid}, {elements} with what it recognized, and {ctx}, a token the page reads once to get the subject, the
     * correspondents and the Message-ID of the mail. An older application gives them instead after the « # »
     * ({subject}, {emails}, {messageid}), a part that the browser never sends to the server.
     * A mail application that announces « agenda_create » opens this same page from its own « Create > Event » : the
     * action would be a second button for the same thing, it is left out.
     *
     * @param  array $parameters Hook parameters (mail, account, message_id, from, subject, capabilities)
     * @return int               0
     */
    public function inboxMailActions(array $parameters): int
    {
        global $langs, $user;

        if (in_array('agenda_create', (array) ($parameters['capabilities'] ?? []), true)) {
            return 0;
        }
        if (!($user instanceof User) || !isModEnabled('dolical') || $user->socid > 0
            || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolical.lib.php';
        if (!dolical_can_create($user)) {
            return 0;
        }
        $langs->load('dolical@dolical');

        $url = dol_buildpath('/dolical/view/dolical_event.php', 1) . '?action=create&socid={socid}&contactids={contactids}&projectid={projectid}&elements={elements}&inboxctx={ctx}'
            . '&dol_hide_topmenu=1&dol_hide_leftmenu=1#subject={subject}&emails={emails}&messageid={messageid}';

        $this->results['actions'][] = ['label' => $langs->trans('DoliCalPlanMeeting'), 'icon' => 'event-new', 'window' => true, 'url' => $url];

        return 0;
    }

    /**
     * Blocks of a mail in a mail application (hook inboxMailPanels, context inbox) : « Meetings » with the third party
     * of the mail, the next one, the last one and a report awaited. Declared only when there is one : an empty block
     * would only fill the panel. Its summary is read afterwards (ajax/meetings.php).
     * A mail application that announces « widgets » gets the widget of inboxWidgets() instead, in the place of the block.
     *
     * @param  array $parameters Hook parameters (mail, socid recognized, 0 when none or not readable, capabilities)
     * @return int               0
     */
    public function inboxMailPanels(array $parameters): int
    {
        global $langs, $user;

        if (in_array('widgets', (array) ($parameters['capabilities'] ?? []), true)) {
            return 0;
        }
        $socid = (int) ($parameters['socid'] ?? 0);
        if ($socid <= 0 || !($user instanceof User) || !isModEnabled('dolical') || $user->socid > 0
            || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolical_event.lib.php';
        $meetings = dolical_thirdparty_meetings($socid, $user);
        if ($meetings['next'] === null && $meetings['last'] === null) {
            return 0;
        }
        $langs->load('dolical@dolical');

        $this->results['panels'][] = [
            'id'    => 'dolical_meetings',
            'title' => $langs->trans('DoliCalMeetingsPanel'),
            'icon'  => 'agenda',
            'url'   => dol_buildpath('/dolical/ajax/meetings.php', 1) . '?socid=' . $socid,
        ];

        return 0;
    }

    /**
     * Widgets of the panel of a mail in a mail application (hook inboxWidgets, context inbox) : « Meetings » with the
     * third party of the mail, drawn by the application with its template « action » (lines and a button). It takes
     * the place of the block of inboxMailPanels() in the layouts that hold it. Read for each mail (ajax/meetings.php),
     * left out when the mail has no third party or no meeting with it.
     *
     * @param  array $parameters Hook parameters (user, capabilities, templates)
     * @return int               0
     */
    public function inboxWidgets(array $parameters): int
    {
        global $langs, $user;

        if (!($user instanceof User) || !isModEnabled('dolical') || $user->socid > 0
            || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read')) {
            return 0;
        }
        $langs->load('dolical@dolical');

        $this->results['widgets'][] = [
            'source'   => 'dolical',
            'id'       => 'meetings',
            'template' => 'action',
            'title'    => $langs->trans('DoliCalMeetingsPanel'),
            'icon'     => 'agenda',
            'auto'     => true,
            'replaces' => 'panel:dolical_meetings',
            'rights'   => [['dolical', 'read'], ['agenda', 'myactions', 'read']],
            'url'      => dol_buildpath('/dolical/ajax/meetings.php', 1) . '?format=widget&socid={socid}',
            'preview'  => [
                'title'   => $langs->trans('DoliCalMeetingsPanel'),
                'rows'    => [
                    ['label' => $langs->trans('DoliCalMeetingsNextShort'), 'value' => dol_print_date(dol_now() + 7 * 86400, '%a %d/%m', 'tzuserrel')],
                    ['label' => $langs->trans('DoliCalMeetingsLastShort'), 'value' => dol_print_date(dol_now() - 14 * 86400, '%a %d/%m', 'tzuserrel')],
                ],
                'actions' => [['label' => $langs->trans('DoliCalMeetingsWriteReport'), 'icon' => 'edit']],
            ],
        ];

        return 0;
    }

    /**
     * An invitation read in a mail application (hook inboxInviteEvent, context inbox) that DoliCal sent itself : the
     * user is already in the event, the application must not add it twice. Mode « find » gives the event, mode
     * « answer » records the answer of the user as the link of the invitation does (native answer_status, trace,
     * organizer told).
     *
     * @param  array $parameters Hook parameters (mode, user, uid, organizer ; event and partstat for « answer »)
     * @return int               0
     */
    public function inboxInviteEvent(array $parameters): int
    {
        global $db, $langs;

        $user = $parameters['user'] ?? null;
        if (!($user instanceof User) || !isModEnabled('dolical') || $user->socid > 0
            || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read')) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolical_event.lib.php';
        require_once __DIR__ . '/../lib/dolical_invitation.lib.php';

        $event = dolical_event_from_uid((string) ($parameters['uid'] ?? ''), $user);
        if ($event === null) {
            return 0;
        }
        // Sent by the organizer of this event : another Dolibarr may number its events the same way
        $organizer = dol_strtolower(trim((string) ($parameters['organizer'] ?? '')));
        if ($organizer !== '') {
            // Its owner, or the person who created an event of a team agenda
            $owner = new User($db);
            if ($owner->fetch(dolical_event_organizer_id($event)) <= 0 || dol_strtolower(trim((string) $owner->email)) !== $organizer) {
                return 0;
            }
        }
        $attendee = isset($event->userassigned[$user->id]) && (int) $event->userownerid !== (int) $user->id;
        $statuses = [1 => 'ACCEPTED', 2 => 'TENTATIVE', -1 => 'DECLINED'];

        if (($parameters['mode'] ?? '') === 'answer') {
            $status = array_search((string) ($parameters['partstat'] ?? ''), $statuses, true);
            if ($status === false || !$attendee || (int) ($parameters['event'] ?? 0) !== (int) $event->id) {
                return 0;
            }
            $this->results['answered'] = dolical_record_answer($event, 'u', (int) $user->id, (int) $status, $user->getFullName($langs));

            return 0;
        }

        $this->results['event'] = [
            'id'       => (int) $event->id,
            'attendee' => $attendee,
            'partstat' => $statuses[(int) ($event->userassigned[$user->id]['answer_status'] ?? 0)] ?? '',
            'url'      => dol_buildpath('/dolical/view/dolical_event.php', 1) . '?id=' . ((int) $event->id) . '&dol_hide_topmenu=1&dol_hide_leftmenu=1',
        ];

        return 0;
    }
}
