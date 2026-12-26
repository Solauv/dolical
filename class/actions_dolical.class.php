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
 * \brief   Hooks of DoliCal : a button on the cards of Dolibarr to plan an event already linked to them, the private
 *          events of the others kept out of the agenda of Dolibarr, and the events seen in full through the shared
 *          agendas, open to the user there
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
     * What the monthly, weekly and daily calendars of Dolibarr had for their filters before the first hook of their
     * query took them off, to give back before the last one
     *
     * @var array<string, mixed>|null
     */
    private ?array $calendarFilters = null;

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
     * Button "Create an event" on the cards : the form opens with the third party, the project, the contact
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
        if ($context === '' || empty($object->id) || !isModEnabled('dolical') || !getDolGlobalInt('DOLICAL_PLAN_BUTTON_ON_CARDS', 1)
            || !$user->hasRight('dolical', 'read')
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

        // The cards print the buttons inline and ignore resPrint for this hook. The interventions of a proposal are planned
        // from the button of their line only (objectLineView_ProductSupplier) : a second one here told nothing more
        print dolGetButtonAction('', $langs->trans('DoliCalPlanEvent'), 'default', $url, 'dolical-plan-event', 1, ['attr' => ['title' => $langs->trans('DoliCalPlanEventHelp')]]);

        return 0;
    }

    /**
     * Style and scripts of the window that plans the interventions, on the card of a proposal
     *
     * @param  array $parameters Hook metadatas (context, etc...)
     * @return int               0
     */
    public function addHtmlHeader(array $parameters): int
    {
        global $user;

        if (!in_array('propalcard', explode(':', $parameters['context']), true) || !isModEnabled('dolical')) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical_intervention.lib.php';
        if (!dolical_intervention_available($user)) {
            return 0;
        }

        $this->resprints = '<link rel="stylesheet" type="text/css" href="' . dol_buildpath(dolical_asset('css/dolical.css'), 1) . '">' . "\n";
        foreach (['js/dolical.js', 'js/modules/util.js', 'js/modules/plan.js'] as $script) {
            $this->resprints .= '<script nonce="' . getNonce() . '" src="' . dol_buildpath(dolical_asset($script), 1) . '"></script>' . "\n";
        }

        return 0;
    }

    /**
     * Interventions of a proposal, read once : each line of its card asks, and its buttons
     *
     * @param  int   $propalId Proposal
     * @return array           See dolical_intervention_of_proposal()
     */
    private function interventionsOf(int $propalId): array
    {
        static $states = [];

        if (!isset($states[$propalId])) {
            $states[$propalId] = dolical_intervention_of_proposal($propalId);
        }

        return $states[$propalId];
    }

    /**
     * Button "Plan the intervention" under the service lines of a proposal : a window opens with the block of the line and
     * the calendar to place it in (js/modules/plan.js). Only the services the setup plans
     *
     * @param  array        $parameters Hook metadatas (context, line, etc...)
     * @param  CommonObject $object     Current object
     * @param  string|null  $action     Current action
     * @return int                      0 : the native block of the supplier is still displayed
     */
    public function objectLineView_ProductSupplier(array $parameters, $object, ?string $action): int
    {
        global $langs, $user;

        $line = $parameters['line'] ?? null;
        if (!is_object($object) || ($object->element ?? '') !== 'propal' || !is_object($line) || (int) $line->product_type !== 1) {
            return 0;
        }

        require_once __DIR__ . '/../lib/dolical_intervention.lib.php';
        if (!dolical_intervention_available($user)) {
            return 0;
        }

        $state = $this->interventionsOf((int) $object->id)[(int) $line->id] ?? null;
        if ($state === null || $state['total'] <= 0) {
            return 0;
        }

        $langs->load('dolical@dolical');

        $done  = $state['placed'] >= $state['total'];
        $title = $langs->trans('DoliCalPlanInterventionHelp');
        $dates = '';
        if (!empty($state['events'])) {
            static $names = null;
            if ($names === null) {
                $names = array_column(dolical_get_calendar_users($user), 'name', 'id');
            }
            $title = implode('<br>', array_map(function ($event) use ($names) {
                $who = array_filter(array_map(function ($personId) use ($names) {
                    return $names[$personId] ?? '';
                }, $event['people']));
                return dol_print_date($event['start'], 'dayhour', 'tzuserrel') . (!empty($who) ? ' - ' . implode(', ', $who) : '');
            }, $state['events']));
            $days  = array_values(array_unique(array_map(function ($event) {
                return dol_print_date($event['start'], 'day', 'tzuserrel');
            }, $state['events'])));
            $dates = implode(', ', array_slice($days, 0, 3)) . (count($days) > 3 ? '…' : '');
        }
        $dates = '<span class="dolical-plan-line__dates">' . $dates . '</span>';
        if (!dolical_can_create($user)) {
            if ($state['placed'] > 0) {
                $this->resprints = '<div class="dolical-plan-line"><span class="classfortooltip' . ($done ? ' is-done' : '') . '" title="' . dol_escape_htmltag($title) . '"><i class="fas fa-calendar-check"></i>' . $langs->trans('DoliCalInterventionPlanned')
                    . '<span class="dolical-plan-line__count">' . $state['placed'] . '/' . $state['total'] . '</span>' . $dates . '</span></div>';
            }
            return 0;
        }

        // The link still works without the script : the same window, over the calendar
        $this->resprints = '<div class="dolical-plan-line"><a class="classfortooltip' . ($done ? ' is-done' : '') . '" href="' . dol_escape_htmltag(dol_buildpath('/dolical/dolicalindex.php', 1) . '?plan=' . ((int) $line->id)) . '" title="' . dol_escape_htmltag($title) . '" data-line="' . ((int) $line->id) . '" data-url="' . dol_escape_htmltag(dol_buildpath('/dolical/ajax/interventions.php', 1)) . '">'
            . '<i class="fas fa-' . ($done ? 'calendar-check' : 'calendar-plus') . '"></i><span class="dolical-plan-line__label">' . $langs->trans($done ? 'DoliCalInterventionPlanned' : 'DoliCalPlanIntervention') . '</span>'
            . '<span class="dolical-plan-line__count">' . $state['placed'] . '/' . $state['total'] . '</span>' . $dates . '</a></div>';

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

    /**
     * The card of an event and its information tab : refused for a private event of someone else, and opened, for
     * reading, to whoever sees the event in full through an agenda shared to him. The files tab is left to the core,
     * and so is any page where another module also answers to this check
     *
     * @param  array<string, mixed> $parameters Hook metadatas (features, object or objectid, tableandshare, etc...)
     * @return int                              1 when the event is opened by a share (the core then does no other test,
     *                                          the ones it makes were done here), else 0 ; a refusal is given by
     *                                          results['result'] = 0
     */
    public function restrictedArea(array $parameters): int
    {
        global $user;

        $features = (string) ($parameters['originalfeatures'] ?? $parameters['features'] ?? '');
        if ($features !== 'agenda' || strpos((string) ($parameters['tableandshare'] ?? ''), 'actioncomm') !== 0 || !isModEnabled('dolical')) {
            return 0;
        }
        // The card gives the event, loaded with its people ; its tabs give its id, which must be one number
        $event = $parameters['object'] ?? null;
        if (!($event instanceof ActionComm)) {
            $raw = $parameters['objectid'] ?? 0;
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                return 0;
            }
            $id = (int) $raw;
            if ($id <= 0) {
                return 0;
            }
            require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
            $event = new ActionComm($this->db);
            if ($event->fetch($id) <= 0) {
                return 0;
            }
        }

        require_once __DIR__ . '/../lib/dolical.lib.php';
        if (dolical_is_hidden_from($user, $event)) {
            $this->results = ['result' => 0];

            return 0;
        }

        // The tab of the files is left to the core : its download page has no hook, so the files would be listed to be
        // refused
        if (preg_match('#/comm/action/document\.php$#', (string) ($_SERVER['SCRIPT_NAME'] ?? ''))) {
            return 0;
        }
        // Returning 1 replaces what the other modules have answered : a refusal of theirs would be lost, whether they run
        // before or after this one. Alone with such a hook, this module may open the card
        if (!$this->isAloneOnRestrictedArea()) {
            return 0;
        }

        return dolical_core_may_open($user, $event, $parameters) ? 1 : 0;
    }

    /**
     * Whether no other module has a restrictedArea hook in the contexts of the page. If one has, it is named in the
     * log : the events shared are then not opened, for no refusal of that module to be lost
     *
     * @return bool
     */
    private function isAloneOnRestrictedArea(): bool
    {
        global $hookmanager;

        $others = [];
        if (is_object($hookmanager) && is_array($hookmanager->hooksSorted)) {
            foreach ($hookmanager->hooksSorted as $modules) {
                foreach ($modules as $key => $instance) {
                    if (is_object($instance) && $instance !== $this && method_exists($instance, 'restrictedArea')) {
                        $others[preg_replace('/^\d+:/', '', (string) $key)] = true;
                    }
                }
            }
        } else {
            $others['unknown'] = true;
        }
        if ($others !== []) {
            dol_syslog(__METHOD__ . ' the shared events are not opened in the agenda of Dolibarr : restrictedArea also hooked by ' . implode(', ', array_keys($others)), LOG_INFO);
        }

        return $others === [];
    }

    /**
     * Whether an object of a calendar is an event of the table of the events : not a birthday, a holiday or an event of
     * an external calendar, which borrow the class
     *
     * @param  mixed $event Object of the calendar
     * @return bool
     */
    private function isNativeEvent($event): bool
    {
        return $event instanceof ActionComm && is_numeric($event->id) && !in_array((string) $event->type, ['birthdate', 'holiday', 'icalevent'], true);
    }

    /**
     * The list of the events of Dolibarr leaves out the private events of the others : it shows their title. And it
     * adds the events seen in full through the agendas shared
     *
     * @param  array<string, mixed> $parameters Hook metadatas (context, etc...)
     * @param  CommonObject         $object     Current object
     * @param  string|null          $action     Current action
     * @return int                              0
     */
    public function printFieldListWhere(array $parameters, $object, ?string $action): int
    {
        global $user, $filter, $filtert, $usergroup;

        if (!in_array('agendalist', explode(':', $parameters['context']), true) || !isModEnabled('dolical')) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        $sql = ' AND ' . dolical_private_visible_sql($user);

        // The core restricts the list to the events of the user, in the lines that follow this hook : the page took
        // his id as the person asked for, and it is that condition that is replaced by this one, when the user has an
        // agenda shared in full
        if ($filter !== 'mine' && (string) $filtert === (string) $user->id && dolical_core_widens($user)) {
            $visible = dolical_core_visible_sql($user, true);
            if ($visible !== '') {
                $filtert   = '-1';
                $usergroup = 0;
                $sql       = ' AND ' . $visible;
            }
        }
        $this->resprints = $sql;

        return 0;
    }

    /**
     * The tab « Events » of the third parties, contacts, projects and documents leaves out the private events of the
     * others (core/lib/company.lib.php, show_actions_done()), and shows the ones seen in full through the agendas
     * shared. The core keeps the events of the user alone, by a condition it writes after the filters : this one is
     * written again the same way, found in the query, and replaced by a wider one, with the restriction of the core to
     * the third parties of the user. Found nowhere, the query stays as it is
     *
     * @param  array<string, mixed> $parameters Hook metadatas (context, sql, etc...)
     * @return int                              0
     */
    public function showActionsDoneListWhere(array $parameters): int
    {
        global $user;

        if (!in_array('agendadao', explode(':', $parameters['context']), true) || !isModEnabled('dolical')) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';

        if (isset($parameters['sql']) && is_string($parameters['sql']) && dolical_core_widens($user)) {
            $shared = dolical_core_detail_sql($user);
            $own    = natural_search('a.fk_user_action', (string) $user->id, 1);
            $at     = $own === '' ? false : strrpos($parameters['sql'], $own);
            if ($shared !== '' && $at !== false) {
                // The condition of the core without its ' AND ' : the owner, as before, or a way in more
                $inner             = preg_replace('/^\s*AND\s+/', '', $own);
                $shared            = '(' . $shared . dolical_core_thirdparty_sql($user) . ')';
                $parameters['sql'] = substr($parameters['sql'], 0, $at) . ' AND ((' . $inner . ') OR ' . $shared . ')' . substr($parameters['sql'], $at + strlen($own));
            }
        }
        $this->resprints = ' AND ' . dolical_private_visible_sql($user);

        return 0;
    }

    /**
     * The name of an event of the agenda of Dolibarr is a link only for the events of the user (or all of them, with the
     * right to read the others). One that the user opens through the agendas shared to him gets its link, for the same
     * checks as the card (dolical_core_may_open, reading), and only where the card is opened (no other module with a
     * restrictedArea hook). Birthdays, holidays and events of external calendars are never linked. Nothing else changes.
     * The page must have started a hook of this module (the list, the calendars, the tabs Events) : the manager runs the
     * hooks of every context it knows
     *
     * @param  array<string, mixed> $parameters Hook metadatas (id, getnomurl, by reference)
     * @param  CommonObject         $object     Current object
     * @param  string|null          $action     Current action
     * @return int                              0
     */
    public function getNomUrl(array $parameters, $object, ?string $action): int
    {
        global $user;
        static $memo = [];
        static $enabled = null;

        if (!isset($parameters['getnomurl']) || !is_string($parameters['getnomurl']) || strpos($parameters['getnomurl'], '<a ') !== false
            || !$this->isNativeEvent($object) || empty($object->id) || !isModEnabled('dolical')) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        // Nothing is shared to the user : nothing to read from the database
        if ($enabled === null) {
            $enabled = dolical_core_widens($user) && dolical_core_detail_sql($user) !== '' && $this->isAloneOnRestrictedArea();
        }
        if (!$enabled) {
            return 0;
        }
        $id = (int) $object->id;
        if (!isset($memo[$id])) {
            $event     = new ActionComm($this->db);
            $memo[$id] = $event->fetch($id) > 0 && dolical_core_may_open($user, $event, ['object' => $event, 'mode' => 'read']);
        }
        if ($memo[$id]) {
            // The same address as the core writes, in the same place
            $parameters['getnomurl'] = '<a href="' . dol_escape_htmltag(DOL_URL_ROOT . '/comm/action/card.php?id=' . $id) . '">' . $parameters['getnomurl'] . '</a>';
        }

        return 0;
    }

    /**
     * The block of the generated files of the card of an event lists files that the core does not let a person download
     * when the event is opened by a share (the download page has no hook), and offers to generate one : it is left out
     * for the events of the others that the user does not read by his own rights
     *
     * @param  array<string, mixed> $parameters Hook metadatas (modulepart, modulesubdir, etc...)
     * @return int                              1 to replace the block by nothing, else 0
     */
    public function showDocuments(array $parameters): int
    {
        global $user, $object;

        if ((string) ($parameters['modulepart'] ?? '') !== 'actions' || !($object instanceof ActionComm) || !isModEnabled('dolical')) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        if ((string) $object->id !== (string) ($parameters['modulesubdir'] ?? '') || !dolical_core_widens($user) || dolical_is_event_mine($user, $object)) {
            return 0;
        }
        $this->resprints = '';

        return 1;
    }

    /**
     * The monthly, weekly and daily calendars of Dolibarr (comm/action/index.php) keep the events of the user alone : the
     * page takes his id as the person asked for, and writes the condition in the query between this hook and the next
     * one (printFieldListFrom). A user with an agenda shared in full has this condition replaced, there, by a wider one :
     * here the person asked for is taken off, there it is given back with the new condition
     *
     * The calendar per user (peruser.php) and the one per type (pertype.php) are left as they are : the first draws a
     * column for each person that a query of its own chooses, without any hook ; the second has no hook where a
     * condition can be written
     *
     * @param  array<string, mixed> $parameters Hook metadatas (context, etc...)
     * @param  CommonObject         $object     Current object
     * @param  string|null          $action     Current action
     * @return int                              0
     */
    public function printFieldListSelect(array $parameters, $object, ?string $action): int
    {
        global $user, $filter, $filtert, $usergroup;

        $this->calendarFilters = null;
        if (!$this->isMonthlyCalendar($parameters) || $filter === 'mine' || (string) $filtert !== (string) $user->id) {
            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        if (!dolical_core_widens($user) || dolical_core_visible_sql($user, false) === '') {
            return 0;
        }
        $this->calendarFilters = ['filtert' => $filtert, 'usergroup' => $usergroup];
        $filtert               = '-1';
        $usergroup             = 0;

        return 0;
    }

    /**
     * The conditions of the user on the events of the calendars of Dolibarr, written as a join on the table of the
     * types, which the query already holds once for each event : the join can only keep the events that satisfy it
     *
     * @param  array<string, mixed> $parameters Hook metadatas (context, etc...)
     * @param  CommonObject         $object     Current object
     * @param  string|null          $action     Current action
     * @return int                              0
     */
    public function printFieldListFrom(array $parameters, $object, ?string $action): int
    {
        global $user, $filtert, $usergroup, $sql;

        // Taken off by the hook before this one : given back, the page reads them again further
        if ($this->calendarFilters === null || !$this->isMonthlyCalendar($parameters)) {
            return 0;
        }
        $filtert               = $this->calendarFilters['filtert'];
        $usergroup             = $this->calendarFilters['usergroup'];
        $this->calendarFilters = null;

        // The join is written on the table of the events, which must be the last one of the query : with a table of
        // resources after it, or any other change of the page, the core is left to decide
        if (!is_string($sql) || preg_match('/' . preg_quote(MAIN_DB_PREFIX, '/') . 'actioncomm as a\s*$/', $sql) !== 1) {
            dol_syslog(__METHOD__ . ' the query of the calendar does not end with the table of the events : not widened', LOG_INFO);

            return 0;
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        $visible = dolical_core_visible_sql($user, false);
        if ($visible !== '') {
            $this->resprints = ' INNER JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as dolical_core ON dolical_core.id = a.fk_action AND ' . $visible;
        }

        return 0;
    }

    /**
     * Whether the hook is called by the monthly, weekly or daily calendar of Dolibarr
     *
     * @param  array<string, mixed> $parameters Hook metadatas (context, etc...)
     * @return bool
     */
    private function isMonthlyCalendar(array $parameters): bool
    {
        return isModEnabled('dolical') && in_array('agenda', explode(':', (string) ($parameters['context'] ?? '')), true)
            && preg_match('#/comm/action/index\.php$#', (string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 1;
    }

    /**
     * The calendars of Dolibarr (month, week, day, per user) leave out the private events of the others. Their query has
     * no hook for its conditions : the events are taken out of the ones the page read ($eventarray), the birthdays,
     * holidays and events of external calendars staying as they are
     *
     * @param  array        $parameters Hook metadatas (context, etc...)
     * @param  CommonObject $object     Current object
     * @param  string|null  $action     Current action
     * @return int                      0
     */
    public function getCalendarEvents(array $parameters, $object, ?string $action): int
    {
        global $eventarray, $user;

        if (!in_array('agenda', explode(':', $parameters['context']), true) || !isModEnabled('dolical') || empty($eventarray) || !is_array($eventarray)) {
            return 0;
        }

        $isNative = function ($event): bool {
            return $this->isNativeEvent($event);
        };
        $ids = [];
        foreach ($eventarray as $events) {
            foreach ((array) $events as $event) {
                if ($isNative($event)) {
                    $ids[(int) $event->id] = true;
                }
            }
        }
        require_once __DIR__ . '/../lib/dolical.lib.php';
        $hidden = array_flip(dolical_hidden_events($user, array_keys($ids)));
        if (empty($hidden)) {
            return 0;
        }

        foreach ($eventarray as $day => $events) {
            $kept = array_values(array_filter((array) $events, function ($event) use ($isNative, $hidden): bool {
                return !$isNative($event) || !isset($hidden[(int) $event->id]);
            }));
            if (empty($kept)) {
                unset($eventarray[$day]);
            } else {
                $eventarray[$day] = $kept;
            }
        }

        return 0;
    }
}
