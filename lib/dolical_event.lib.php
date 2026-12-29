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
 * \file    lib/dolical_event.lib.php
 * \ingroup dolical
 * \brief   Native events (llx_actioncomm) seen and written by the calendar : list of a period, detail of the
 *          card, people, documents and linked elements. Nothing is stored outside the native tables :
 *          participants in llx_actioncomm_resources, elements in fk_element and llx_element_element,
 *          attachments in the documents directory of the agenda.
 */

require_once DOL_DOCUMENT_ROOT . '/comm/action/class/actioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/comm/action/class/cactioncomm.class.php';
require_once DOL_DOCUMENT_ROOT . '/contact/class/contact.class.php';
// The links to the cards of the people use Form : not loaded by master.inc.php, the scheduled jobs need it
require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
require_once DOL_DOCUMENT_ROOT . '/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/images.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/date.lib.php';

require_once __DIR__ . '/dolical.lib.php';
require_once __DIR__ . '/dolical_recurrence.lib.php';
require_once __DIR__ . '/dolical_reminder.lib.php';
require_once __DIR__ . '/dolical_report.lib.php';
require_once __DIR__ . '/dolical_tentative.lib.php';
require_once __DIR__ . '/dolical_visio.lib.php';

/**
 * Where a phone keeps an event it created : the name of its file in the calendar and its identifier, kept in the
 * external reference of the native event (« dav:<file>|<uid> »)
 *
 * @param  ActionComm $event Event
 * @return array             ['uri' => string, 'uid' => string], empty strings for an event created in Dolibarr
 */
function dolical_dav_reference(ActionComm $event): array
{
    $reference = (string) $event->ref_ext;
    if (strpos($reference, 'dav:') !== 0) {
        return ['uri' => '', 'uid' => ''];
    }
    $parts = explode('|', substr($reference, 4), 2);

    return ['uri' => (string) $parts[0], 'uid' => (string) ($parts[1] ?? '')];
}

/**
 * Elements an event can be linked to, keyed by the element code used in llx_element_element. Only the
 * types whose module is enabled and that the user may read are returned
 *
 * @param  User  $user Current user
 * @return array       [element => ['label', 'picto', 'table', 'entity', 'labelfield', 'amountfield', 'amountlabel']]
 */
function dolical_get_linkable_types(User $user): array
{
    global $langs;

    $langs->loadLangs(['propal', 'orders', 'bills', 'contracts', 'interventions', 'sendings', 'supplier_proposal', 'other']);

    $catalogue = [
        'propal'            => ['module' => 'propal',            'right' => $user->hasRight('propal', 'lire'),                                                     'label' => 'Proposal',         'picto' => 'propal',           'table' => 'propal',               'entity' => 'propal',            'labelfield' => 'ref_client',   'amountfield' => 'total_ht',  'amountlabel' => 'AmountHT'],
        'commande'          => ['module' => 'order',             'right' => $user->hasRight('commande', 'lire'),                                                   'label' => 'Order',            'picto' => 'order',            'table' => 'commande',             'entity' => 'commande',          'labelfield' => 'ref_client',   'amountfield' => 'total_ht',  'amountlabel' => 'AmountHT'],
        'facture'           => ['module' => 'invoice',           'right' => $user->hasRight('facture', 'lire'),                                                    'label' => 'Invoice',          'picto' => 'bill',             'table' => 'facture',              'entity' => 'invoice',           'labelfield' => 'ref_client',   'amountfield' => 'total_ttc', 'amountlabel' => 'AmountTTC'],
        'contrat'           => ['module' => 'contract',          'right' => $user->hasRight('contrat', 'lire'),                                                    'label' => 'Contract',         'picto' => 'contract',         'table' => 'contrat',              'entity' => 'contract',          'labelfield' => 'ref_customer', 'amountfield' => '',          'amountlabel' => ''],
        'fichinter'         => ['module' => 'intervention',      'right' => $user->hasRight('ficheinter', 'lire'),                                                 'label' => 'Intervention',     'picto' => 'intervention',     'table' => 'fichinter',            'entity' => 'intervention',      'labelfield' => 'ref_client',   'amountfield' => '',          'amountlabel' => ''],
        'ticket'            => ['module' => 'ticket',            'right' => $user->hasRight('ticket', 'read'),                                                     'label' => 'Ticket',           'picto' => 'ticket',           'table' => 'ticket',               'entity' => 'ticket',            'labelfield' => 'subject',      'amountfield' => '',          'amountlabel' => ''],
        'shipping'          => ['module' => 'shipping',          'right' => $user->hasRight('expedition', 'lire'),                                                 'label' => 'Shipment',         'picto' => 'dolly',            'table' => 'expedition',           'entity' => 'expedition',        'labelfield' => 'ref_customer', 'amountfield' => '',          'amountlabel' => ''],
        'supplier_proposal' => ['module' => 'supplier_proposal', 'right' => $user->hasRight('supplier_proposal', 'lire'),                                          'label' => 'SupplierProposal', 'picto' => 'supplier_proposal', 'table' => 'supplier_proposal',    'entity' => 'supplier_proposal', 'labelfield' => '',             'amountfield' => 'total_ht',  'amountlabel' => 'AmountHT'],
        'order_supplier'    => ['module' => 'supplier_order',    'right' => $user->hasRight('fournisseur', 'commande', 'lire') || $user->hasRight('supplier_order', 'lire'),   'label' => 'SupplierOrder',    'picto' => 'supplier_order',   'table' => 'commande_fournisseur', 'entity' => 'supplier_order',    'labelfield' => 'ref_supplier', 'amountfield' => 'total_ht',  'amountlabel' => 'AmountHT'],
        'invoice_supplier'  => ['module' => 'supplier_invoice',  'right' => $user->hasRight('fournisseur', 'facture', 'lire') || $user->hasRight('supplier_invoice', 'lire'), 'label' => 'SupplierInvoice',  'picto' => 'supplier_invoice', 'table' => 'facture_fourn',        'entity' => 'supplier_invoice',  'labelfield' => 'ref_supplier', 'amountfield' => 'total_ttc', 'amountlabel' => 'AmountTTC'],
    ];

    $types = [];
    foreach ($catalogue as $element => $type) {
        if (isModEnabled($type['module']) && $type['right']) {
            $type['label']    = $langs->trans($type['label']);
            $types[$element]  = $type;
        }
    }

    return $types;
}

/**
 * Whether the user may see an object : the read right of its module, then the check its own card makes through
 * restrictedArea() (entity, third party of an external user, customers of a sales representative, private
 * project). An id coming from the browser is never loaded without it
 *
 * @param  User   $user    Current user
 * @param  string $element societe, contact, project, or a linkable element (propal, facture...)
 * @param  int    $id      Id of the object
 * @return bool
 */
function dolical_can_see_object(User $user, string $element, int $id): bool
{
    global $db;

    if ($id <= 0) {
        return false;
    }

    // Module of the object, then the arguments its card gives to restrictedArea()
    $checks = [
        'societe'           => [$user->hasRight('societe', 'lire'), 'societe', '&societe', ''],
        'contact'           => [$user->hasRight('societe', 'contact', 'lire'), 'contact', 'socpeople&societe', ''],
        'project'           => [isModEnabled('project') && $user->hasRight('projet', 'lire'), 'projet', 'projet&project', ''],
        'propal'            => [null, 'propal', '', ''],
        'commande'          => [null, 'commande', '', ''],
        'facture'           => [null, 'facture', '', ''],
        'contrat'           => [null, 'contrat', '', ''],
        'fichinter'         => [null, 'ficheinter', 'fichinter', ''],
        'ticket'            => [null, 'ticket', '', ''],
        'shipping'          => [null, 'expedition', '', ''],
        'supplier_proposal' => [null, 'supplier_proposal', '', ''],
        'order_supplier'    => [null, 'fournisseur', 'commande_fournisseur', 'commande'],
        'invoice_supplier'  => [null, 'fournisseur', 'facture_fourn', 'facture'],
    ];
    if (!isset($checks[$element])) {
        return false;
    }
    [$right, $feature, $tableAndShare, $feature2] = $checks[$element];
    // The linkable elements : their module is enabled and the user reads it
    if ($right === null) {
        $right = isset(dolical_get_linkable_types($user)[$element]);
    }
    if (!$right) {
        return false;
    }

    require_once DOL_DOCUMENT_ROOT . '/core/lib/security.lib.php';
    if (!checkUserAccessToObject($user, [$feature], $id, $tableAndShare, $feature2, 'fk_soc', 'rowid')) {
        return false;
    }

    // A private contact is seen by whoever created it only
    if ($element === 'contact') {
        $resql = $db->query('SELECT priv, fk_user_creat FROM ' . MAIN_DB_PREFIX . 'socpeople WHERE rowid = ' . ((int) $id));
        $obj   = $resql ? $db->fetch_object($resql) : null;
        if (!$obj || (!empty($obj->priv) && (int) $obj->fk_user_creat !== (int) $user->id)) {
            return false;
        }
    }

    return true;
}

/**
 * Element code of llx_element_element from the value of llx_actioncomm.elementtype : ActionComm::create()
 * renames facture, commande and contrat on the way in
 *
 * @param  string $elementType Value of llx_actioncomm.elementtype
 * @return string              Element code
 */
function dolical_element_from_actioncomm(string $elementType): string
{
    $renamed = ['invoice' => 'facture', 'order' => 'commande', 'contract' => 'contrat', 'propale' => 'propal', 'invoice_supplier' => 'invoice_supplier', 'order_supplier' => 'order_supplier'];

    return $renamed[$elementType] ?? $elementType;
}

/**
 * Value of llx_actioncomm.elementtype for an element code, as ActionComm::create() stores it. update()
 * does not rename, the value has to be given already renamed
 *
 * @param  string $element Element code
 * @return string          Value of llx_actioncomm.elementtype
 */
function dolical_element_to_actioncomm(string $element): string
{
    $renamed = ['facture' => 'invoice', 'commande' => 'order', 'contrat' => 'contract'];

    return $renamed[$element] ?? $element;
}

/**
 * Font Awesome icon of an event type, close to the pictos of ActionComm::getTypePicto()
 *
 * @param  string $typeCode  Code of the type (AC_RDV, AC_TEL...)
 * @param  string $type      Kind of the type ('system', 'systemauto'...)
 * @param  string $typePicto Picto stored in the dictionary
 * @param  string $code      Code of the event itself (AC_PROPAL_SENTBYMAIL...)
 * @return string            Font Awesome classes
 */
function dolical_type_icon(string $typeCode, string $type = '', string $typePicto = '', string $code = ''): string
{
    if (preg_match('/^fa-[a-z0-9-]+$/', $typePicto)) {
        return 'fas ' . $typePicto;
    }
    if ($typeCode === 'AC_RDV') {
        return 'fas fa-handshake';
    }
    if ($typeCode === 'AC_TEL') {
        return 'fas fa-phone-alt';
    }
    if ($typeCode === 'AC_FAX') {
        return 'fas fa-fax';
    }
    if (preg_match('/^AC_EMAIL/', $typeCode) || preg_match('/_SENTBYMAIL$/', $code)) {
        return 'fas fa-envelope';
    }
    // The interventions planned in ReedCRM before they were in DoliCal keep their own type
    if (in_array($typeCode, ['AC_INT', 'AC_REEDCRM_INTERVENTION'], true)) {
        return 'fas fa-tools';
    }
    if (preg_match('/^TICKET_MSG/', $code)) {
        return 'fas fa-comments';
    }

    return $type === 'systemauto' ? 'fas fa-cog' : 'far fa-calendar-check';
}

/**
 * Longest event the calendar shows while it lasts, in seconds (hidden setting DOLICAL_LONGEST_EVENT_DAYS, 92 days by
 * default). The searches of a period read only the events started that long before it : the date of start has an
 * index, its end has none, and without this bound a large agenda is read whole (seconds for 800 000 events)
 *
 * @return int
 */
function dolical_longest_event(): int
{
    return max(1, getDolGlobalInt('DOLICAL_LONGEST_EVENT_DAYS', 92)) * 86400;
}

/**
 * Events of a period for a set of people, ready to be drawn by the calendar
 *
 * An event belongs to a person when he owns it or is one of the users assigned to it, as in the native
 * agenda, and to a team agenda when it was put in it. The events of the other people and of the team agendas are
 * only given to a user allowed to read them. A private event he neither owns, wrote nor takes part in comes as a busy
 * slot only (dolical_masked_event()).
 *
 * The other modules, by the context 'dolicalcalendar' : printFieldListFrom and printFieldListWhere add to the query
 * (table actioncomm as a), as in the agenda of Dolibarr ; completeDolicalEvents gets the events by reference, keyed by
 * their id, to complete them (cssClass : CSS classes of the event in the calendar). What they add to a private event
 * of someone else is left out after them.
 *
 * @param  User                 $user    Current user
 * @param  int                  $start   Start of the period, timestamp included
 * @param  int                  $end     End of the period, timestamp excluded
 * @param  int[]                $userIds Agendas displayed : people, and team agendas by their key (negative)
 * @param  array<string, mixed> $filters ['hideauto' => bool, 'hiderelaunches' => bool, 'status' => 'all'|'todo'|'done', 'types' => codes, 'socid' => int, 'projectid' => int, 'search' => string]
 * @param  array<string, mixed> $page    A page of the events nearest to a date instead of a period (dolical_search_events()) : ['direction' =>
 *                                       'upcoming' (ends at or after 'from', nearest first) or 'past' (started before it and not upcoming : over, or
 *                                       started more than the longest event ago and still going ; most recent first), 'from', 'limit', 'offset',
 *                                       'exclude' => agendas the events must not be in] ; 'rows' comes back with the rows read, before a hook takes
 *                                       events out of them. $start and $end are then unused
 * @return array                         List of events ; 'userIds' holds the people and the keys of the team agendas of each one
 */
function dolical_fetch_events(User $user, int $start, int $end, array $userIds, array $filters = [], array &$page = []): array
{
    global $db, $hookmanager;

    if (!dolical_can_read_all($user)) {
        $userIds = [(int) $user->id];
    }
    $keys      = array_values(array_filter(array_map('intval', $userIds)));
    $userIds   = array_values(array_filter($keys, function ($key) {
        return $key > 0;
    }));
    $agendaIds = array_values(array_intersect(array_map('dolical_agenda_from_key', array_diff($keys, $userIds)), array_keys(dolical_team_agenda_rows())));
    if ((empty($userIds) && empty($agendaIds)) || (empty($page) && $end <= $start)) {
        return [];
    }
    $hookParameters = ['start' => $start, 'end' => $end, 'userIds' => $userIds, 'agendaIds' => $agendaIds, 'filters' => $filters];
    if (!empty($page)) {
        // No period then : start and end are both the date the page is read from, 'page' tells the direction
        $hookParameters['start'] = $hookParameters['end'] = (int) $page['from'];
        $hookParameters['page']  = ['direction' => (string) $page['direction'], 'from' => (int) $page['from']];
    }

    $sql  = 'SELECT a.id, a.label, a.datep, a.datep2, a.fulldayevent, a.percent, a.location, a.code, a.transparency,';
    $sql .= ' a.fk_user_action, a.fk_user_author, a.fk_soc, a.fk_project, a.recurid, a.visibility,';
    $sql .= ' ca.code as type_code, ca.libelle as type_label, ca.color as type_color, ca.type as type_type, ca.picto as type_picto,';
    $sql .= ' s.nom as socname, p.ref as project_ref';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as ca ON ca.id = a.fk_action';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = a.fk_soc';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'projet as p ON p.rowid = a.fk_project';
    // The tables of the other modules
    $hookmanager->executeHooks('printFieldListFrom', $hookParameters);
    $sql .= $hookmanager->resPrint;
    $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
    if (empty($page)) {
        // Overlaps the period : starts before its end, ends (or starts, without end) after its start
        $sql .= " AND a.datep < '" . $db->idate($end) . "'";
        $sql .= " AND COALESCE(a.datep2, a.datep) >= '" . $db->idate($start) . "'";
        // Started at most the longest event before : a range on the index of datep, else the whole history is read
        $sql .= " AND a.datep >= '" . $db->idate($start - dolical_longest_event()) . "'";
    } elseif ($page['direction'] === 'past') {
        // Started before the date, and not one of the upcoming ones : over, or started more than the longest event ago and
        // still going (neither of the two directions would show it else). The range on datep is the one of the index
        $sql .= " AND a.datep < '" . $db->idate((int) $page['from']) . "'";
        $sql .= " AND (COALESCE(a.datep2, a.datep) < '" . $db->idate((int) $page['from']) . "' OR a.datep < '" . $db->idate((int) $page['from'] - dolical_longest_event()) . "')";
        if (!empty($page['window'])) {
            // Over no earlier than the window : its start is within the window and the longest event before it
            $sql .= " AND COALESCE(a.datep2, a.datep) >= '" . $db->idate((int) $page['from'] - (int) $page['window']) . "'";
            $sql .= " AND a.datep >= '" . $db->idate((int) $page['from'] - (int) $page['window'] - dolical_longest_event()) . "'";
        }
    } else {
        $sql .= " AND COALESCE(a.datep2, a.datep) >= '" . $db->idate((int) $page['from']) . "'";
        $sql .= " AND a.datep >= '" . $db->idate((int) $page['from'] - dolical_longest_event()) . "'";
        if (!empty($page['window'])) {
            // Starts before the end of the window
            $sql .= " AND a.datep < '" . $db->idate((int) $page['from'] + (int) $page['window']) . "'";
        }
    }
    // Owned by one of the people, or one of them assigned, or in one of the team agendas
    $sql .= ' AND ' . dolical_agendas_sql($userIds, $agendaIds);
    // An event that is in one of the agendas left out is not in this page, even through another agenda
    if (!empty($page['exclude'])) {
        // NULL-safe : an event without owner (a team agenda one) gives NULL, which NOT would keep as NULL and drop
        $sql .= ' AND NOT COALESCE(' . dolical_agendas_sql(...dolical_split_agenda_keys((array) $page['exclude'])) . ', 0)';
    }
    if ($user->socid > 0) {
        $sql .= ' AND a.fk_soc = ' . ((int) $user->socid);
    }
    if (!empty($filters['hideauto'])) {
        $sql .= " AND (ca.type IS NULL OR ca.type <> 'systemauto')";
        // An event without duration is a trace too (note or e-mail recorded on a document, signature, relaunch), even
        // of a manual type : it takes no time in the agenda. The reminders and the all-day events stay.
        $sql .= " AND (a.fulldayevent = 1 OR ca.code = 'AC_DOLICAL_TODO' OR a.datep2 > a.datep)";
    }
    // The relaunches the todo board of ReedCRM puts in the free slots, hidden by the person (dolical_hides_relaunches())
    if (!empty($filters['hiderelaunches']) && dolical_relaunches_hideable()) {
        $sql .= ' AND ' . dolical_not_relaunch_sql();
    }
    if (($filters['status'] ?? 'all') === 'todo') {
        $sql .= ' AND a.percent >= 0 AND a.percent < 100';
    } elseif (($filters['status'] ?? 'all') === 'done') {
        $sql .= ' AND a.percent = 100';
    }
    if (!empty($filters['types'])) {
        $codes = array_map(function ($code) use ($db) {
            return "'" . $db->escape($code) . "'";
        }, array_filter($filters['types'], function ($code) {
            return preg_match('/^[A-Z0-9_]+$/', $code);
        }));
        if (!empty($codes)) {
            $sql .= ' AND ca.code IN (' . implode(',', $codes) . ')';
        }
    }
    if (!empty($filters['socid'])) {
        $sql .= ' AND a.fk_soc = ' . ((int) $filters['socid']);
    }
    if (!empty($filters['projectid'])) {
        $sql .= ' AND a.fk_project = ' . ((int) $filters['projectid']);
    }
    if (!empty($filters['search'])) {
        $search = $db->escape($db->escapeforlike($filters['search']));
        $sql   .= " AND (a.label LIKE '%" . $search . "%' OR a.location LIKE '%" . $search . "%' OR s.nom LIKE '%" . $search . "%' OR p.ref LIKE '%" . $search . "%' OR p.title LIKE '%" . $search . "%')";
    }
    // Filtered on what a private event hides from the others (title, place, type, third party, project) : the slots
    // found would tell them what it is about
    if (!empty($filters['search']) || !empty($filters['types']) || !empty($filters['socid']) || !empty($filters['projectid'])) {
        $sql .= ' AND ' . dolical_private_visible_sql($user);
    }
    // The conditions of the other modules, that start with ' AND '
    $hookmanager->executeHooks('printFieldListWhere', $hookParameters);
    $sql .= $hookmanager->resPrint;
    if (empty($page)) {
        $sql .= ' ORDER BY a.datep ASC, a.id ASC';
        // A busy month of a whole team stays far below, the cap only protects the browser
        $sql .= $db->plimit(3000);
    } else {
        $sql .= $page['direction'] === 'past' ? ' ORDER BY a.datep DESC, a.id DESC' : ' ORDER BY a.datep ASC, a.id ASC';
        $sql .= $db->plimit(max(1, (int) $page['limit']), max(0, (int) ($page['offset'] ?? 0)));
    }

    $events = [];
    $resql  = $db->query($sql);
    if (!$resql) {
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror(), LOG_ERR);
        return [];
    }
    $page['rows'] = (int) $db->num_rows($resql);
    while ($obj = $db->fetch_object($resql)) {
        $datep  = (int) $db->jdate($obj->datep);
        $datef  = $obj->datep2 ? (int) $db->jdate($obj->datep2) : $datep;
        // Some modules store their labels HTML encoded : the browser escapes plain text, it must get plain text
        $events[(int) $obj->id] = [
            'id'        => (int) $obj->id,
            'label'     => dol_html_entity_decode((string) $obj->label, ENT_QUOTES | ENT_HTML5),
            'start'     => $datep,
            'end'       => max($datep, $datef),
            'allDay'    => !empty($obj->fulldayevent),
            'percent'   => (int) $obj->percent,
            'location'  => dol_html_entity_decode((string) $obj->location, ENT_QUOTES | ENT_HTML5),
            'busy'      => !empty($obj->transparency),
            'ownerId'   => (int) $obj->fk_user_action,
            'authorId'  => (int) $obj->fk_user_author,
            'userIds'   => $obj->fk_user_action > 0 ? [(int) $obj->fk_user_action] : [],
            'typeCode'  => (string) $obj->type_code,
            'typeLabel' => (string) $obj->type_label,
            'typeColor' => $obj->type_color ? '#' . ltrim($obj->type_color, '#') : '',
            'typeIcon'  => dolical_type_icon((string) $obj->type_code, (string) $obj->type_type, (string) $obj->type_picto, (string) $obj->code),
            'auto'      => $obj->type_type === 'systemauto',
            'socName'   => dol_html_entity_decode((string) $obj->socname, ENT_QUOTES | ENT_HTML5),
            'project'   => (string) $obj->project_ref,
            'recurring' => !empty($obj->recurid),
            'report'    => false,
            'toConfirm' => false,
            'intervention' => false,
            'interventionKept' => false,
            'private'   => in_array((string) $obj->visibility, DOLICAL_PRIVATE_VALUES, true),
        ];
    }
    $db->free($resql);

    if (empty($events)) {
        return [];
    }

    // The team agenda of an event : the calendar shows it in the column of the agenda too, as accepted. Such an event
    // has no owner, the people in it are participants, even one the agenda of Dolibarr made its owner
    foreach (dolical_events_agendas(array_keys($events)) as $id => $agendaId) {
        $key                          = dolical_agenda_key($agendaId);
        $events[$id]['ownerId']       = 0;
        $events[$id]['userIds'][]     = $key;
        $events[$id]['answers'][$key] = 1;
    }

    // Everyone assigned, with their answer, in one query : the calendar shows the event in the column of each of
    // them, struck out where it was declined, with the count of the answers of the guests
    $sql   = 'SELECT fk_actioncomm, element_type, fk_element, answer_status FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources';
    $sql  .= " WHERE element_type IN ('user', 'socpeople') AND fk_actioncomm IN (" . $db->sanitize(implode(',', array_keys($events))) . ')';
    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $id     = (int) $obj->fk_actioncomm;
            $status = (int) $obj->answer_status;
            if (!isset($events[$id]['tally'])) {
                $events[$id]['tally']   = ['yes' => 0, 'maybe' => 0, 'no' => 0, 'pending' => 0];
                // The answer of its team agenda is already there
                $events[$id]['answers'] = $events[$id]['answers'] ?? [];
            }
            if ($obj->element_type === 'user' && $obj->fk_element > 0) {
                if (!in_array((int) $obj->fk_element, $events[$id]['userIds'])) {
                    $events[$id]['userIds'][] = (int) $obj->fk_element;
                }
                $events[$id]['answers'][(int) $obj->fk_element] = $status;
                // The organizer does not answer his own invitation
                if ((int) $obj->fk_element === $events[$id]['ownerId']) {
                    continue;
                }
            } elseif ($obj->element_type === 'socpeople') {
                $events[$id]['contacts'] = ($events[$id]['contacts'] ?? 0) + 1;
            }
            $key = $status === 1 ? 'yes' : ($status === 2 ? 'maybe' : ($status === -1 ? 'no' : 'pending'));
            $events[$id]['tally'][$key]++;
        }
        $db->free($resql);
    }

    // The meetings already written up : the calendar tells them from the ones whose report is awaited
    foreach (dolical_events_with_report(array_keys($events)) as $id) {
        $events[$id]['report'] = true;
    }
    // The slots offered for a meeting, not confirmed yet
    foreach (array_keys(dolical_events_tentative(array_keys($events))) as $id) {
        $events[$id]['toConfirm'] = true;
    }
    // The blocks of the interventions : the calendar cuts them and takes them back ; an event that was there before its
    // block stays in it
    require_once __DIR__ . '/dolical_intervention.lib.php';
    foreach (dolical_events_interventions(array_keys($events)) as $id => $kept) {
        $events[$id]['intervention']     = true;
        $events[$id]['interventionKept'] = $kept;
    }

    $canEditAll = $user->hasRight('agenda', 'allactions', 'create');
    $canEditMy  = $user->hasRight('agenda', 'myactions', 'create');
    $hidden     = [];
    foreach ($events as $id => $event) {
        $owned                       = $event['ownerId'] == $user->id || $event['authorId'] == $user->id;
        $events[$id]['editable']     = $canEditAll || ($canEditMy && $owned);
        $events[$id]['contacts']     = $event['contacts'] ?? 0;
        $events[$id]['tally']        = $event['tally'] ?? ['yes' => 0, 'maybe' => 0, 'no' => 0, 'pending' => 0];
        // An object even when empty : the browser reads it as a map of the answers by user
        $events[$id]['answers']      = (object) ($event['answers'] ?? []);
        // Private, and the user neither owns, wrote nor takes part in it (its native owner stays among its people,
        // even in a team agenda)
        if ($event['private'] && $event['authorId'] != $user->id && !in_array((int) $user->id, $event['userIds'], true)) {
            $hidden[$id] = true;
        }
        unset($events[$id]['authorId']);
    }

    // The other modules complete the events, by reference
    $hookParameters['events'] = &$events;
    $hookmanager->executeHooks('completeDolicalEvents', $hookParameters);

    // The private events of the others : their slot only, whatever was added to them
    foreach (array_keys($hidden) as $id) {
        $events[$id] = dolical_masked_event($events[$id], $keys);
    }

    return array_values($events);
}

/**
 * Split agenda keys into the people and the team agendas that exist, as dolical_fetch_events() reads them
 *
 * @param  int[] $keys Keys : a person (> 0), a team agenda (< 0)
 * @return array{0: int[], 1: int[]} The people ids, the team agenda ids
 */
function dolical_split_agenda_keys(array $keys): array
{
    $keys      = array_values(array_filter(array_map('intval', $keys)));
    $people    = array_values(array_filter($keys, function ($key) {
        return $key > 0;
    }));
    $agendaIds = array_values(array_intersect(array_map('dolical_agenda_from_key', array_diff($keys, $people)), array_keys(dolical_team_agenda_rows())));

    return [$people, $agendaIds];
}

/**
 * SQL condition (table actioncomm as a) of the events that belong to agendas : owned by one of the people, or one of
 * them assigned, or put in one of the team agendas. The one condition of dolical_fetch_events() and of the page of
 * events of the search list
 *
 * @param  int[] $userIds   People
 * @param  int[] $agendaIds Team agendas
 * @return string           A condition between parentheses, never true when there is no agenda
 */
function dolical_agendas_sql(array $userIds, array $agendaIds): string
{
    global $db;

    $belongs = [];
    if (!empty($userIds)) {
        $userList  = implode(',', array_map('intval', $userIds));
        $belongs[] = 'a.fk_user_action IN (' . $db->sanitize($userList) . ')';
        $belongs[] = 'EXISTS (SELECT ar.fk_actioncomm FROM ' . MAIN_DB_PREFIX . "actioncomm_resources as ar WHERE ar.fk_actioncomm = a.id AND ar.element_type = 'user' AND ar.fk_element IN (" . $db->sanitize($userList) . '))';
    }
    if (!empty($agendaIds)) {
        $belongs[] = dolical_team_agenda_sql($agendaIds);
    }

    return empty($belongs) ? '(1 = 0)' : '(' . implode(' OR ', $belongs) . ')';
}

/**
 * Seconds before and after now the list of results of the search reads at first (setting DOLICAL_SEARCH_LIST_MONTHS, a
 * year by default, 1 to 120 months), 0 for all dates at once (setting at 0)
 *
 * @return int
 */
function dolical_search_window(): int
{
    $months = getDolGlobalInt('DOLICAL_SEARCH_LIST_MONTHS', 12);

    return $months === 0 ? 0 : (int) round(min(120, max(1, $months)) * 365.25 / 12 * 86400);
}

/**
 * The events that match a search, around now : the ones to come, the nearest first, then the ones past, the most recent
 * first, at most $limit of them. The same events, filters and access rules as the period of the calendar
 * (dolical_fetch_events() reads them), a page of the SQL at a time : the rows a hook takes out of a page are replaced by
 * the next ones, within a few pages
 *
 * @param  User  $user    Current user
 * @param  int[] $userIds Agendas searched : people, and team agendas by their key (negative)
 * @param  array<string, mixed> $filters As dolical_fetch_events(), with a 'search'
 * @param  int   $limit   Most events returned
 * @param  int[] $exclude Agendas the events must not be in (the ones already searched)
 * @param  int   $window  Seconds before and after now the events are searched in, 0 for all dates
 * @return array{events: array<int, array<string, mixed>>, more: bool} The events as dolical_fetch_events() gives them, and whether there are others
 */
function dolical_search_events(User $user, array $userIds, array $filters, int $limit, array $exclude = [], int $window = 0): array
{
    $now       = dol_now();
    $want      = $limit + 1;
    $kept      = [];
    $truncated = false;
    foreach (['upcoming', 'past'] as $direction) {
        $offset = 0;
        $pass   = 0;
        // Pages of SQL, a few at most : the rows a hook takes out of a page (completeDolicalEvents) are made up for by the
        // next one
        while (count($kept) < $want) {
            if ($pass++ >= 4) {
                // Pages still full and nothing more to show for them : there may be others
                $truncated = true;
                break;
            }
            $page  = ['direction' => $direction, 'from' => $now, 'limit' => $want, 'offset' => $offset, 'exclude' => $exclude, 'window' => $window];
            $found = dolical_fetch_events($user, 0, 0, $userIds, $filters, $page);
            foreach ($found as $event) {
                // One event once, even when two pages give it (the list moves while it is read)
                $kept[(int) $event['id']] = $kept[(int) $event['id']] ?? $event;
            }
            $offset += (int) ($page['rows'] ?? 0);
            if ((int) ($page['rows'] ?? 0) < $want) {
                break;
            }
        }
    }
    $kept = array_values($kept);

    return ['events' => array_slice($kept, 0, $limit), 'more' => $truncated || count($kept) > $limit];
}

/**
 * The result list of the search field of the calendar : the events that match, in two groups, the ones of the agendas
 * shown, then the ones of the agendas the user may display and has not ticked. Each event carries what the calendar
 * shows of it and what calendar.gotoEvent() needs : the agendas it is in that the user may display (the name of anyone
 * else never leaves), and whether it is elsewhere too
 *
 * @param  User  $user    Current user
 * @param  int[] $ticked  Agendas shown by the calendar : people, and team agendas by their key (negative)
 * @param  array<string, mixed> $filters As dolical_fetch_events(), with a 'search'
 * @param  int   $limit   Most events by group
 * @param  bool  $whole   All dates ; by default the window of the setting (a year before and after now), with 'extend' telling that all dates
 *                        could give more (a group not full and with no 'more')
 * @return array<string, array{events: array<int, array<string, mixed>>, more: bool}> 'shown' and 'others' : the rows and whether there are more
 */
function dolical_search_results(User $user, array $ticked, array $filters, int $limit = 20, bool $whole = false): array
{
    $displayable = [];
    foreach (array_merge(array_values(dolical_get_calendar_users($user)), array_values(dolical_team_agendas($user))) as $agenda) {
        $displayable[(int) $agenda['id']] = (string) $agenda['name'];
    }
    $ticked = array_values(array_intersect(array_map('intval', $ticked), array_keys($displayable)));
    $others = array_values(array_diff(array_keys($displayable), $ticked));

    $groups = [];
    foreach (['shown' => [$ticked, []], 'others' => [$others, $ticked]] as $name => [$keys, $exclude]) {
        $found = empty($keys) || trim((string) ($filters['search'] ?? '')) === '' ? ['events' => [], 'more' => false] : dolical_search_events($user, $keys, $filters, $limit, $exclude, $whole ? 0 : dolical_search_window());
        $rows  = [];
        foreach ($found['events'] as $event) {
            $agendas   = [];
            $elsewhere = false;
            foreach (array_unique(array_filter(array_map('intval', array_merge([(int) $event['ownerId']], $event['userIds'])))) as $key) {
                if (isset($displayable[$key])) {
                    $agendas[] = ['id' => $key, 'name' => $displayable[$key]];
                } else {
                    $elsewhere = true;
                }
            }
            $rows[] = [
                'id'        => (int) $event['id'],
                'label'     => $event['label'],
                'start'     => (int) $event['start'],
                'past'      => (int) $event['end'] < dol_now(),
                'allDay'    => !empty($event['allDay']),
                'socName'   => $event['socName'],
                'typeIcon'  => $event['typeIcon'],
                'agendas'   => $agendas,
                'elsewhere' => $elsewhere,
            ];
        }
        $groups[$name] = ['events' => $rows, 'more' => $found['more'], 'extend' => !$whole && dolical_search_window() > 0 && !empty($keys) && !$found['more'] && count($rows) < $limit];
    }

    return $groups;
}

/**
 * Colleagues already taken during a slot : their events that overlap it, the automatic ones, the declined
 * ones and the all day events marked free left out
 *
 * @param  User  $user      Current user
 * @param  int   $start     Start of the slot
 * @param  int   $end       End of the slot
 * @param  int[] $userIds   People invited
 * @param  int   $excludeId Event being edited, not a conflict with itself
 * @return array            [['userId', 'name', 'label', 'start', 'end', 'allDay']]
 */
function dolical_find_conflicts(User $user, int $start, int $end, array $userIds, int $excludeId = 0): array
{
    global $db, $langs;

    $canReadAll = dolical_can_read_all($user);
    // People only : a team agenda (negative key) is never taken
    $userIds    = array_values(array_filter(array_map('intval', $userIds), function ($userId) {
        return $userId > 0;
    }));
    if (!$canReadAll) {
        $userIds = array_values(array_intersect($userIds, [(int) $user->id]));
    }
    if (empty($userIds) || $end <= $start) {
        return [];
    }

    $sql  = 'SELECT a.id, a.label, a.datep, a.datep2, a.fulldayevent, r.fk_element as user_id';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'actioncomm as a';
    $sql .= ' INNER JOIN ' . MAIN_DB_PREFIX . "actioncomm_resources as r ON r.fk_actioncomm = a.id AND r.element_type = 'user'";
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as ca ON ca.id = a.fk_action';
    $sql .= ' WHERE a.entity IN (' . getEntity('agenda') . ')';
    $sql .= ' AND r.fk_element IN (' . $db->sanitize(implode(',', $userIds)) . ')';
    $sql .= ' AND a.id <> ' . ((int) $excludeId);
    $sql .= " AND a.datep < '" . $db->idate($end) . "' AND COALESCE(a.datep2, a.datep) > '" . $db->idate($start) . "'";
    $sql .= " AND a.datep >= '" . $db->idate($start - dolical_longest_event()) . "'";
    $sql .= " AND (ca.type IS NULL OR ca.type <> 'systemauto')";
    $sql .= ' AND COALESCE(r.answer_status, 0) <> -1';
    // A day of remote work marked free does not take the slot, a fair marked busy does
    $sql .= ' AND (a.fulldayevent = 0 OR a.transparency = 1)';
    $sql .= ' ORDER BY a.datep ASC';
    $sql .= $db->plimit(20);

    $names     = array_column(dolical_get_calendar_users($user), 'name', 'id');
    $conflicts = [];
    $rows      = [];
    $resql     = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $rows[] = $obj;
        }
        $db->free($resql);
    }
    // A private event of someone else takes the slot without its title : the form says « busy »
    $hidden = array_flip(dolical_hidden_events($user, array_column($rows, 'id')));
    foreach ($rows as $obj) {
        $datep       = (int) $db->jdate($obj->datep);
        $conflicts[] = [
            'userId' => (int) $obj->user_id,
            'name'   => $names[(int) $obj->user_id] ?? ('#' . $obj->user_id),
            'label'  => isset($hidden[(int) $obj->id]) ? '' : dol_html_entity_decode((string) $obj->label, ENT_QUOTES | ENT_HTML5),
            'start'  => $datep,
            'end'    => $obj->datep2 ? (int) $db->jdate($obj->datep2) : $datep,
            'allDay' => !empty($obj->fulldayevent),
        ];
    }

    return $conflicts;
}

/**
 * Load an event with everything the calendar needs, or null when it does not exist or may not be read. An event of a
 * team agenda comes without owner (dolical_event_load_agenda())
 *
 * @param  int             $id   Id of the event
 * @param  User            $user Current user
 * @return ActionComm|null
 */
function dolical_load_event(int $id, User $user): ?ActionComm
{
    global $db;

    $event = new ActionComm($db);
    if ($id <= 0 || $event->fetch($id) <= 0) {
        return null;
    }
    if (!in_array((int) $event->entity, array_map('intval', explode(',', getEntity('agenda'))))) {
        return null;
    }
    dolical_event_load_agenda($event);

    return dolical_can_read_event($user, $event) ? $event : null;
}

/**
 * Elements linked to an event : the native one (fk_element) first, then the links of llx_element_element
 *
 * @param  ActionComm $event Event
 * @return array             ['element:id' => ['element', 'id', 'primary' => bool, 'linkid' => rowid of llx_element_element]]
 */
function dolical_get_event_links(ActionComm $event): array
{
    global $db;

    $links = [];
    if ($event->fk_element > 0 && !empty($event->elementtype)) {
        $element = dolical_element_from_actioncomm($event->elementtype);
        $links[$element . ':' . ((int) $event->fk_element)] = ['element' => $element, 'id' => (int) $event->fk_element, 'primary' => true, 'linkid' => 0];
    }

    $sql  = 'SELECT rowid, fk_source, sourcetype, fk_target, targettype FROM ' . MAIN_DB_PREFIX . 'element_element';
    $sql .= ' WHERE (fk_target = ' . ((int) $event->id) . " AND targettype = 'action')";
    $sql .= ' OR (fk_source = ' . ((int) $event->id) . " AND sourcetype = 'action')";
    $sql .= ' ORDER BY rowid';

    $resql = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $isTarget = ($obj->targettype === 'action' && (int) $obj->fk_target === (int) $event->id);
            $element  = $isTarget ? $obj->sourcetype : $obj->targettype;
            $id       = (int) ($isTarget ? $obj->fk_source : $obj->fk_target);
            $key      = $element . ':' . $id;
            if (!isset($links[$key])) {
                $links[$key] = ['element' => $element, 'id' => $id, 'primary' => false, 'linkid' => (int) $obj->rowid];
            }
        }
        $db->free($resql);
    }

    return $links;
}

/**
 * Load the linked elements the user may read, described for the card and the form
 *
 * @param  ActionComm $event Event
 * @param  User       $user  Current user
 * @return array             ['element:id' => description from dolical_describe_object()]
 */
function dolical_get_linked_objects(ActionComm $event, User $user): array
{
    $types   = dolical_get_linkable_types($user);
    $objects = [];
    foreach (dolical_get_event_links($event) as $key => $link) {
        // A link to an element of a disabled module, of a forbidden type or that the user may not see is kept in
        // base, only not shown
        if (!isset($types[$link['element']]) || !dolical_can_see_object($user, $link['element'], (int) $link['id'])) {
            continue;
        }
        $object = fetchObjectByElement($link['id'], $link['element']);
        if (!is_object($object) || empty($object->id)) {
            continue;
        }
        $objects[$key]            = dolical_describe_object($object, $link['element'], $types[$link['element']]);
        $objects[$key]['primary'] = $link['primary'];
    }

    return $objects;
}

/**
 * Description of a commercial document for the card : reference, amount, status, and for an invoice
 * whether it is paid
 *
 * @param  CommonObject $object  Loaded object
 * @param  string       $element Element code
 * @param  array        $type    Entry of dolical_get_linkable_types()
 * @return array
 */
function dolical_describe_object(CommonObject $object, string $element, array $type): array
{
    global $conf, $langs;

    $amountField = $type['amountfield'];
    $amount      = ($amountField !== '' && isset($object->$amountField)) ? (float) $object->$amountField : null;
    $labelField  = $type['labelfield'];

    // The status of an invoice depends on what is already paid : without it, an unpaid invoice reads « started ».
    // Counted as the card of the invoice counts it (dol_banner_tab()) : payments, credit notes and deposits used
    $status = '';
    if (method_exists($object, 'getLibStatut')) {
        if (($element === 'facture' || $element === 'invoice_supplier') && method_exists($object, 'getSommePaiement')) {
            $alreadyPaid = (float) $object->getSommePaiement(0);
            $alreadyPaid += method_exists($object, 'getSumCreditNotesUsed') ? (float) $object->getSumCreditNotesUsed(0) : 0;
            $alreadyPaid += method_exists($object, 'getSumDepositsUsed') ? (float) $object->getSumDepositsUsed(0) : 0;
            $status       = $object->getLibStatut(5, $alreadyPaid);
        } else {
            $status = $object->getLibStatut(5);
        }
    }

    $description = [
        'key'         => $element . ':' . $object->id,
        'element'     => $element,
        'id'          => (int) $object->id,
        'ref'         => (string) $object->ref,
        'typeLabel'   => $type['label'],
        'picto'       => $type['picto'],
        'nomUrl'      => $object->getNomUrl(1),
        'status'      => $status,
        'amount'      => $amount,
        'amountText'  => $amount !== null ? price($amount, 0, $langs, 1, -1, -1, $conf->currency) . ' ' . $langs->trans($type['amountlabel']) : '',
        'extra'       => ($labelField !== '' && !empty($object->$labelField)) ? (string) $object->$labelField : '',
        'socid'       => (int) ($object->socid ?? 0),
        'paid'        => null,
        'remain'      => null,
        'late'        => false,
    ];

    // The question asked of an event linked to an invoice : is it paid
    if ($element === 'facture' || $element === 'invoice_supplier') {
        $description['paid']   = !empty($object->paye) || !empty($object->paid);
        $description['remain'] = method_exists($object, 'getRemainToPay') ? (float) $object->getRemainToPay() : null;
        $description['late']   = !$description['paid'] && method_exists($object, 'hasDelay') && $object->hasDelay();
    }

    return $description;
}

/**
 * Billing of what the event is about : linked invoices, invoices of the linked proposals and orders, and
 * failing that the invoices and proposals of its project. Answers "is the invoice OK" at a glance
 *
 * @param  ActionComm $event   Event
 * @param  array      $objects Linked elements, from dolical_get_linked_objects()
 * @param  User       $user    Current user
 * @return array               ['state' => 'paid'|'unpaid'|'late'|'signed'|'pending'|'none', 'label', 'invoices' => [...], 'proposals' => [...], 'remain', 'total']
 */
function dolical_get_billing_summary(ActionComm $event, array $objects, User $user): array
{
    global $conf, $db, $langs;

    $types     = dolical_get_linkable_types($user);
    $invoices  = [];
    $proposals = [];

    foreach ($objects as $key => $object) {
        if ($object['element'] === 'facture') {
            $invoices[$key] = $object;
        } elseif ($object['element'] === 'propal') {
            $proposals[$key] = $object;
        }
    }

    // Invoices made from the linked proposals and orders
    if (isset($types['facture'])) {
        foreach ($objects as $object) {
            if (!in_array($object['element'], ['propal', 'commande'])) {
                continue;
            }
            $sql  = 'SELECT fk_source, sourcetype, fk_target, targettype FROM ' . MAIN_DB_PREFIX . 'element_element';
            $sql .= ' WHERE (fk_source = ' . ((int) $object['id']) . " AND sourcetype = '" . $db->escape($object['element']) . "' AND targettype = 'facture')";
            $sql .= ' OR (fk_target = ' . ((int) $object['id']) . " AND targettype = '" . $db->escape($object['element']) . "' AND sourcetype = 'facture')";
            $resql = $db->query($sql);
            if (!$resql) {
                continue;
            }
            while ($obj = $db->fetch_object($resql)) {
                $invoiceId = (int) ($obj->targettype === 'facture' ? $obj->fk_target : $obj->fk_source);
                if (isset($invoices['facture:' . $invoiceId]) || !dolical_can_see_object($user, 'facture', $invoiceId)) {
                    continue;
                }
                $invoice = fetchObjectByElement($invoiceId, 'facture');
                if (is_object($invoice) && $invoice->id > 0) {
                    $invoices['facture:' . $invoiceId] = dolical_describe_object($invoice, 'facture', $types['facture']);
                }
            }
            $db->free($resql);
        }
    }

    // Nothing linked directly : the project tells what was proposed and billed for it
    $fromProject = false;
    if (empty($invoices) && empty($proposals) && $event->fk_project > 0) {
        $fromProject = true;
        foreach (['facture' => 'fk_projet', 'propal' => 'fk_projet'] as $element => $field) {
            if (!isset($types[$element])) {
                continue;
            }
            $sql  = 'SELECT rowid FROM ' . MAIN_DB_PREFIX . $types[$element]['table'];
            $sql .= ' WHERE ' . $field . ' = ' . ((int) $event->fk_project);
            $sql .= ' AND entity IN (' . getEntity($types[$element]['entity']) . ')';
            $sql .= ' AND fk_statut > 0';
            $sql .= ' ORDER BY rowid DESC';
            $sql .= $db->plimit(6);
            $resql = $db->query($sql);
            if (!$resql) {
                continue;
            }
            while ($obj = $db->fetch_object($resql)) {
                if (!dolical_can_see_object($user, $element, (int) $obj->rowid)) {
                    continue;
                }
                $object = fetchObjectByElement((int) $obj->rowid, $element);
                if (is_object($object) && $object->id > 0) {
                    $description = dolical_describe_object($object, $element, $types[$element]);
                    if ($element === 'facture') {
                        $invoices[$description['key']] = $description;
                    } else {
                        $proposals[$description['key']] = $description;
                    }
                }
            }
            $db->free($resql);
        }
    }

    $summary = ['state' => 'none', 'label' => '', 'invoices' => array_values($invoices), 'proposals' => array_values($proposals), 'remain' => 0.0, 'total' => 0.0, 'fromProject' => $fromProject];

    if (!empty($invoices)) {
        $late = false;
        foreach ($invoices as $invoice) {
            $summary['total']  += (float) $invoice['amount'];
            $summary['remain'] += max(0, (float) $invoice['remain']);
            $late               = $late || $invoice['late'];
        }
        $remainText = price($summary['remain'], 0, $langs, 1, -1, -1, $conf->currency);
        if ($summary['remain'] < 0.01) {
            $summary['state'] = 'paid';
            $summary['label'] = $langs->trans('DoliCalBillingPaid');
        } elseif ($late) {
            $summary['state'] = 'late';
            $summary['label'] = $langs->trans('DoliCalBillingLate', $remainText);
        } else {
            $summary['state'] = 'unpaid';
            $summary['label'] = $langs->trans('DoliCalBillingUnpaid', $remainText);
        }
    } elseif (!empty($proposals)) {
        // Propal statuses : 2 signed, 4 billed
        $signed = false;
        foreach ($proposals as $proposal) {
            $object = fetchObjectByElement($proposal['id'], 'propal', '', 1);
            $signed = $signed || (is_object($object) && in_array((int) $object->status, [2, 4]));
        }
        $summary['state'] = $signed ? 'signed' : 'pending';
        $summary['label'] = $langs->trans($signed ? 'DoliCalBillingSignedNotBilled' : 'DoliCalBillingProposalPending');
    }

    return $summary;
}

/**
 * Users and contacts taking part in the event, the owner first
 *
 * @param  ActionComm $event Event, resources loaded
 * @return array             ['people' => [...], 'confirmed' => int, 'pending' => int, 'declined' => int, 'emails' => [...]]
 */
function dolical_get_event_participants(ActionComm $event): array
{
    global $db, $langs;

    $people = [];
    $emails = [];

    // An event of a team agenda has no owner : its people are all guests, however the event was loaded
    $ownerId = dolical_event_owner_id($event);
    $userIds = array_keys($event->userassigned);
    if ($ownerId > 0 && !in_array($ownerId, $userIds)) {
        array_unshift($userIds, $ownerId);
    }
    foreach ($userIds as $userId) {
        $tmpUser = new User($db);
        if ((int) $userId <= 0 || $tmpUser->fetch((int) $userId) <= 0) {
            continue;
        }
        $isOwner = ((int) $userId === $ownerId);
        $status  = (int) ($event->userassigned[$userId]['answer_status'] ?? 0);
        // The organizer does not answer his own invitation
        if ($isOwner && $status === 0) {
            $status = 1;
        }
        $name     = $tmpUser->getFullName($langs);
        $people[] = [
            'kind'     => 'user',
            'id'       => (int) $tmpUser->id,
            'name'     => $name,
            'initials' => dolical_initials($name),
            'color'    => dolical_user_color((int) $tmpUser->id, (string) $tmpUser->color),
            'email'    => (string) $tmpUser->email,
            'phone'    => (string) ($tmpUser->user_mobile ?: $tmpUser->office_phone),
            'company'  => '',
            'nomUrl'   => $tmpUser->getNomUrl(-1, '', 0, 0, 24, 0, '', 'valignmiddle'),
            'owner'    => $isOwner,
            'status'   => $status,
            'busy'     => !empty($event->userassigned[$userId]['transparency']),
        ];
        if (!empty($tmpUser->email)) {
            $emails[] = $tmpUser->email;
        }
    }

    $contactIds = array_keys($event->socpeopleassigned);
    if ($event->contact_id > 0 && !in_array($event->contact_id, $contactIds)) {
        array_unshift($contactIds, $event->contact_id);
    }
    $companies = [];
    foreach ($contactIds as $contactId) {
        $contact = new Contact($db);
        if ($contact->fetch((int) $contactId) <= 0) {
            continue;
        }
        if ($contact->socid > 0 && !isset($companies[$contact->socid])) {
            $company = new Societe($db);
            $companies[$contact->socid] = $company->fetch($contact->socid) > 0 ? $company->name : '';
        }
        $name     = $contact->getFullName($langs);
        $people[] = [
            'kind'     => 'contact',
            'id'       => (int) $contact->id,
            'name'     => $name,
            'initials' => dolical_initials($name),
            'color'    => '#94a3b8',
            'email'    => (string) $contact->email,
            'phone'    => (string) ($contact->phone_mobile ?: $contact->phone_pro),
            'company'  => $contact->socid > 0 ? $companies[$contact->socid] : '',
            'nomUrl'   => $contact->getNomUrl(1, '', 0, '', 0, 0, 'valignmiddle'),
            'owner'    => false,
            'status'   => (int) ($event->socpeopleassigned[$contactId]['answer_status'] ?? 0),
            'busy'     => false,
        ];
        if (!empty($contact->email)) {
            $emails[] = $contact->email;
        }
    }

    $counts = ['confirmed' => 0, 'pending' => 0, 'declined' => 0];
    foreach ($people as $person) {
        if ($person['status'] > 0) {
            $counts['confirmed']++;
        } elseif ($person['status'] < 0) {
            $counts['declined']++;
        } else {
            $counts['pending']++;
        }
    }

    return array_merge(['people' => $people, 'emails' => array_values(array_unique($emails))], $counts);
}

/**
 * The participants as the card shows them : the email and the phones of a contact for whoever may read the contact,
 * the ones of a user for whoever may read the users, as on their native cards. The address stays known to the server
 * under 'address', for the invitations, and is never printed
 *
 * @param  array $participants From dolical_get_event_participants()
 * @param  User  $user         Current user
 * @return array               Same, 'email' and 'phone' emptied where the user may not read them, 'emails' as well
 */
function dolical_mask_participants(array $participants, User $user): array
{
    $readUsers = (bool) $user->hasRight('user', 'user', 'lire');
    $emails    = [];
    foreach ($participants['people'] as $index => $person) {
        $visible = $person['kind'] === 'user'
            ? ($readUsers || $person['id'] === (int) $user->id)
            : dolical_can_see_object($user, 'contact', (int) $person['id']);

        $participants['people'][$index]['address'] = $person['email'];
        if (!$visible) {
            $participants['people'][$index]['email'] = '';
            $participants['people'][$index]['phone'] = '';
        } elseif ($person['email'] !== '') {
            $emails[] = $person['email'];
        }
    }
    $participants['emails'] = array_values(array_unique($emails));

    return $participants;
}

/**
 * Directory of the documents of an event, the one the native card uses
 *
 * @param  ActionComm $event Event
 * @return string
 */
function dolical_get_event_dir(ActionComm $event): string
{
    global $conf;

    $entity = !empty($event->entity) ? (int) $event->entity : (int) $conf->entity;
    $root   = $conf->agenda->multidir_output[$entity] ?? $conf->agenda->dir_output;

    return $root . '/' . ((int) $event->id);
}

/**
 * Remove the documents of an event and their lines of the ECM index
 *
 * The index is cleaned by directory, not file by file : dol_delete_file() looks every file up by its name, which
 * fails on an accented name when the table is still in latin1 while the connection speaks utf8
 *
 * @param  ActionComm $event Event
 * @return void
 */
function dolical_delete_event_dir(ActionComm $event): void
{
    global $db;

    $dir = dolical_get_event_dir($event);
    if (!is_dir($dir)) {
        return;
    }

    $relativeDir = trim(preg_replace('/^' . preg_quote(DOL_DATA_ROOT, '/') . '/', '', $dir), '/\\');
    $db->query('DELETE FROM ' . MAIN_DB_PREFIX . "ecm_files WHERE filepath = '" . $db->escape($relativeDir) . "'");

    $count = 0;
    dol_delete_dir_recursive($dir, 0, 0, 0, $count, 0);
}

/**
 * Attachments of an event
 *
 * @param  ActionComm $event Event
 * @return array             [['name', 'size', 'date', 'url', 'preview', 'icon', 'image' => bool]]
 */
function dolical_get_event_files(ActionComm $event): array
{
    $entity = !empty($event->entity) ? (int) $event->entity : 1;
    $files  = [];
    // Mode 1 : the size is only read on demand
    foreach (dol_dir_list(dolical_get_event_dir($event), 'files', 0, '', '(\.meta|_preview.*\.png)$', 'date', SORT_DESC, 1) as $file) {
        $relative = ((int) $event->id) . '/' . $file['name'];
        $isImage  = image_format_supported($file['name']) >= 0;
        $files[]  = [
            'name'    => $file['name'],
            'size'    => dol_print_size($file['size'], 1, 1),
            'date'    => dol_print_date($file['date'], 'dayhour', 'tzuserrel'),
            'url'     => DOL_URL_ROOT . '/document.php?modulepart=actions&attachment=0&file=' . urlencode($relative) . '&entity=' . $entity,
            'preview' => $isImage ? DOL_URL_ROOT . '/viewimage.php?modulepart=actions&file=' . urlencode($relative) . '&entity=' . $entity : '',
            'icon'    => img_mime($file['name'], '', 'pictofixedwidth'),
            'image'   => $isImage,
        ];
    }

    return $files;
}

/**
 * Everything the card of an event shows
 *
 * @param  ActionComm $event Event, resources loaded
 * @param  User       $user  Current user
 * @return array
 */
function dolical_get_event_card(ActionComm $event, User $user): array
{
    global $db, $langs;

    require_once __DIR__ . '/dolical_intervention.lib.php';
    $langs->loadLangs(['agenda', 'companies', 'projects', 'bills', 'propal']);

    $owner = new User($db);
    if ($event->userownerid > 0) {
        $owner->fetch($event->userownerid);
    }
    // The agenda the event is in : its owner's, or its team agenda
    $agendaId = dolical_event_agenda((int) $event->id);
    $agenda   = ['id' => (int) $owner->id, 'name' => $owner->id > 0 ? $owner->getFullName($langs) : '', 'color' => dolical_user_color((int) $owner->id, (string) $owner->color), 'team' => false];
    if ($agendaId > 0) {
        $agendaKey = dolical_agenda_key($agendaId);
        $agenda    = ['id' => $agendaKey, 'name' => dolical_team_agenda_name($agendaId), 'color' => dolical_user_color($agendaKey, dolical_team_agenda_rows()[$agendaId]['color'] ?? ''), 'team' => true];
    }

    $interventions = dolical_events_interventions([(int) $event->id]);

    $card = [
        'id'        => (int) $event->id,
        'label'     => (string) $event->label,
        'owner'     => $agenda,
        'typeLabel' => $event->getTypeLabel(),
        'typeIcon'  => dolical_type_icon((string) $event->type_code, (string) $event->type, (string) $event->type_picto, (string) $event->code),
        'typeColor' => $event->type_color ? '#' . ltrim($event->type_color, '#') : '',
        'status'    => $event->getLibStatut(4),
        'percent'   => (int) $event->percentage,
        'location'  => (string) $event->location,
        'visio'     => dolical_get_visio($event),
        'note'      => trim((string) $event->note_private) !== '' ? dolPrintHTML($event->note_private) : '',
        'private'   => dolical_event_private((int) $event->id),
        'canEdit'   => dolical_can_edit_event($user, $event),
        'canDelete' => dolical_can_delete_event($user, $event),
        'isMine'    => isset($event->userassigned[$user->id]) || $event->userownerid == $user->id,
        'myStatus'  => (int) ($event->userassigned[$user->id]['answer_status'] ?? 0),
        'nativeUrl' => DOL_URL_ROOT . '/comm/action/card.php?id=' . ((int) $event->id),
        'intervention' => !empty($interventions),
        'interventionKept' => in_array(true, $interventions, true),
    ];

    // Dates : one line when the event fits in a day, two otherwise
    $start   = (int) $event->datep;
    $end     = $event->datef ? (int) $event->datef : $start;
    $sameDay = dol_print_date($start, '%Y%m%d', 'tzuserrel') === dol_print_date($end, '%Y%m%d', 'tzuserrel');
    if ($event->fulldayevent) {
        $card['dateLines'] = $sameDay
            ? [dol_print_date($start, 'daytext', 'tzuserrel'), $langs->trans('DoliCalAllDay')]
            : [dol_print_date($start, 'daytext', 'tzuserrel') . ' → ' . dol_print_date($end, 'daytext', 'tzuserrel'), $langs->trans('DoliCalAllDay')];
    } elseif ($sameDay) {
        $card['dateLines'] = [dol_print_date($start, 'daytext', 'tzuserrel'), dol_print_date($start, 'hour', 'tzuserrel') . ' – ' . dol_print_date($end, 'hour', 'tzuserrel')];
    } else {
        $card['dateLines'] = [dol_print_date($start, 'dayhourtext', 'tzuserrel'), dol_print_date($end, 'dayhourtext', 'tzuserrel')];
    }
    $card['duration'] = (!$event->fulldayevent && $sameDay && $end > $start) ? dolical_format_duration($end - $start) : '';
    $card['isPast']   = $end < dol_now() && $event->percentage >= 0 && $event->percentage < 100;

    // Repetition, the reminder of the user, and the report once the meeting is over
    $card['recurrence'] = !empty($event->recurid) ? dolical_recurrence_label((string) $event->recurrule, $start, !empty($event->recurdateend) ? (int) $event->recurdateend : 0) : '';
    $card['seriesSize'] = !empty($event->recurid) ? count(dolical_series_occurrences($event)) : 0;
    $card['reminder']   = dolical_reminder_label(dolical_get_reminders($event, (int) $user->id));
    $card['report']     = dolical_get_report($event);
    $card['reportDue']  = dolical_report_due($event, $user);
    $card['canReport']  = dolical_can_report($user, $event);
    // Its time on the projects, once it is over
    require_once __DIR__ . '/dolical_time.lib.php';
    $card['time'] = dolical_time_card($event, $user);
    // A slot offered with others : the ones kept are confirmed from the card, the others are removed
    $card['toConfirm'] = dolical_get_tentative($event) !== '';
    $card['slots']     = [];
    foreach ($card['toConfirm'] ? dolical_tentative_slots($event) : [] as $slot) {
        $slotLabel = dol_print_date($slot['start'], '%a %d %b', 'tzuserrel');
        if (strpos((string) $langs->defaultlang, 'fr') === 0) {
            $slotLabel = dol_strtolower($slotLabel);
        }
        if (!$slot['fullday']) {
            $slotLabel .= ' · ' . dol_print_date($slot['start'], 'hour', 'tzuserrel') . ' – ' . dol_print_date($slot['end'], 'hour', 'tzuserrel');
        }
        // Its dates as the inputs of the window take them : they can be changed when it is confirmed
        $card['slots'][] = [
            'id'      => $slot['id'],
            'label'   => $slotLabel,
            'current' => $slot['id'] === (int) $event->id,
            'start'   => dol_print_date($slot['start'], '%Y-%m-%dT%H:%M', 'tzuserrel'),
            'end'     => dol_print_date($slot['end'], '%Y-%m-%dT%H:%M', 'tzuserrel'),
            'fullday' => $slot['fullday'],
        ];
    }
    $card['otherSlots'] = max(0, count($card['slots']) - 1);

    // Third party and project : their name as on the native card, their details for whoever may see them
    $card['thirdparty'] = null;
    if ($event->socid > 0) {
        $thirdparty = new Societe($db);
        if ($thirdparty->fetch($event->socid) > 0) {
            $seen               = dolical_can_see_object($user, 'societe', (int) $event->socid);
            $card['thirdparty'] = [
                'nomUrl' => $thirdparty->getNomUrl(0, '', 0, 0, -1, 0, '', 'valignmiddle'),
                'town'   => $seen ? trim($thirdparty->zip . ' ' . $thirdparty->town) : '',
                'phone'  => $seen ? (string) $thirdparty->phone : '',
                'email'  => $seen ? (string) $thirdparty->email : '',
            ];
        }
    }
    $card['project'] = null;
    if ($event->fk_project > 0 && isModEnabled('project')) {
        require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
        $project = new Project($db);
        if ($project->fetch($event->fk_project) > 0) {
            $seen            = dolical_can_see_object($user, 'project', (int) $event->fk_project);
            $card['project'] = [
                'nomUrl'  => $project->getNomUrl(0, '', 1),
                'status'  => $project->getLibStatut(5),
                'amount'  => $seen && $project->opp_amount > 0 ? price($project->opp_amount, 0, $langs, 1, -1, -1, 'auto') : '',
                'percent' => $seen && $project->opp_percent !== '' && $project->opp_percent !== null ? round((float) $project->opp_percent) . ' %' : '',
            ];
        }
    }

    $card['participants'] = dolical_mask_participants(dolical_get_event_participants($event), $user);
    $card['objects']      = dolical_get_linked_objects($event, $user);
    $card['billing']      = dolical_get_billing_summary($event, $card['objects'], $user);
    $card['files']        = dolical_get_event_files($event);

    // Email thread of an event born from a sent or received email
    $card['email'] = null;
    if (!empty($event->email_from) || !empty($event->email_to)) {
        $card['email'] = ['subject' => (string) $event->email_subject, 'from' => (string) $event->email_from, 'to' => (string) $event->email_to];
    }

    // Tags of the event
    $card['tags'] = [];
    if (isModEnabled('category')) {
        require_once DOL_DOCUMENT_ROOT . '/categories/class/categorie.class.php';
        $category   = new Categorie($db);
        $categories = $category->containing($event->id, Categorie::TYPE_ACTIONCOMM);
        if (is_array($categories)) {
            foreach ($categories as $tag) {
                $card['tags'][] = ['label' => $tag->label, 'color' => $tag->color ? '#' . ltrim($tag->color, '#') : ''];
            }
        }
    }

    // Who created and changed it
    $author = new User($db);
    $card['meta'] = [];
    if ($event->authorid > 0 && $author->fetch($event->authorid) > 0) {
        $card['meta'][] = $langs->trans('DoliCalCreatedBy', $author->getFullName($langs), dol_print_date($event->datec, 'dayhour', 'tzuserrel'));
    }
    if ($event->usermodid > 0 && !empty($event->datem) && $event->datem != $event->datec) {
        $modifier = new User($db);
        if ($modifier->fetch($event->usermodid) > 0) {
            $card['meta'][] = $langs->trans('DoliCalModifiedBy', $modifier->getFullName($langs), dol_print_date($event->datem, 'dayhour', 'tzuserrel'));
        }
    }

    return $card;
}

/**
 * Search the documents an event can be linked to, grouped by type for select2
 *
 * @param  User   $user   Current user
 * @param  string $search Searched text, on the reference, the customer reference and the third party
 * @param  int    $socid  Third party of the event, its documents come first
 * @return array          [['text' => type label, 'children' => [['id' => 'element:id', 'text' => ...]]]]
 */
function dolical_search_elements(User $user, string $search, int $socid = 0): array
{
    global $conf, $db, $langs;

    $search = trim($search);
    if ($search === '' && $socid <= 0) {
        return [];
    }

    $groups = [];
    foreach (dolical_get_linkable_types($user) as $element => $type) {
        $fields  = 't.rowid, t.ref, s.nom as socname';
        $fields .= $type['labelfield'] !== '' ? ', t.' . $type['labelfield'] . ' as extra' : ", '' as extra";
        $fields .= $type['amountfield'] !== '' ? ', t.' . $type['amountfield'] . ' as amount' : ', NULL as amount';

        $sql  = 'SELECT ' . $fields;
        $sql .= ' FROM ' . MAIN_DB_PREFIX . $type['table'] . ' as t';
        $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = t.fk_soc';
        $sql .= ' WHERE t.entity IN (' . getEntity($type['entity']) . ')';
        if ($search !== '') {
            $like = $db->escape($db->escapeforlike($search));
            $sql .= " AND (t.ref LIKE '%" . $like . "%' OR s.nom LIKE '%" . $like . "%'";
            $sql .= $type['labelfield'] !== '' ? ' OR t.' . $type['labelfield'] . " LIKE '%" . $like . "%'" : '';
            $sql .= ')';
        } else {
            $sql .= ' AND t.fk_soc = ' . ((int) $socid);
        }
        if ($user->socid > 0) {
            $sql .= ' AND t.fk_soc = ' . ((int) $user->socid);
        }
        // Same restriction as the native lists for a user limited to his own customers
        if (!$user->hasRight('societe', 'client', 'voir')) {
            $sql .= ' AND EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux as sc WHERE sc.fk_soc = t.fk_soc AND sc.fk_user = ' . ((int) $user->id) . ')';
        }
        $sql .= ' ORDER BY ' . ($socid > 0 ? '(t.fk_soc = ' . ((int) $socid) . ') DESC, ' : '') . 't.rowid DESC';
        $sql .= $db->plimit(8);

        $resql = $db->query($sql);
        if (!$resql) {
            continue;
        }
        $children = [];
        while ($obj = $db->fetch_object($resql)) {
            $text = $obj->ref;
            if (!empty($obj->extra)) {
                $text .= ' · ' . $obj->extra;
            }
            if (!empty($obj->socname)) {
                $text .= ' — ' . $obj->socname;
            }
            if ($obj->amount !== null && $type['amountfield'] !== '') {
                $text .= ' (' . price((float) $obj->amount, 0, $langs, 1, -1, -1, $conf->currency) . ')';
            }
            $children[] = ['id' => $element . ':' . ((int) $obj->rowid), 'text' => $text];
        }
        $db->free($resql);

        if (!empty($children)) {
            $groups[] = ['text' => $type['label'], 'children' => $children];
        }
    }

    return $groups;
}

/**
 * Search the contacts that can take part in an event
 *
 * @param  User   $user   Current user
 * @param  string $search Searched text, on the name, the email and the third party
 * @param  int    $socid  Third party of the event, its contacts come first
 * @return array          [['id', 'text']]
 */
function dolical_search_contacts(User $user, string $search, int $socid = 0): array
{
    global $db, $langs;

    $search = trim($search);
    if (!$user->hasRight('societe', 'contact', 'lire') || ($search === '' && $socid <= 0)) {
        return [];
    }

    $sql  = 'SELECT sp.rowid, sp.lastname, sp.firstname, sp.email, sp.fk_soc, s.nom as socname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'socpeople as sp';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = sp.fk_soc';
    $sql .= ' WHERE sp.entity IN (' . getEntity('contact') . ')';
    $sql .= ' AND sp.statut = 1';
    $sql .= ' AND (sp.priv = 0 OR sp.fk_user_creat = ' . ((int) $user->id) . ')';
    if ($search !== '') {
        $like = $db->escape($db->escapeforlike($search));
        $sql .= " AND (sp.lastname LIKE '%" . $like . "%' OR sp.firstname LIKE '%" . $like . "%' OR sp.email LIKE '%" . $like . "%' OR s.nom LIKE '%" . $like . "%'";
        $sql .= " OR CONCAT(sp.firstname, ' ', sp.lastname) LIKE '%" . $like . "%')";
    } else {
        $sql .= ' AND sp.fk_soc = ' . ((int) $socid);
    }
    if ($user->socid > 0) {
        $sql .= ' AND sp.fk_soc = ' . ((int) $user->socid);
    }
    // Same restriction as the native lists for a user limited to his own customers : a contact without third party stays
    if (!$user->hasRight('societe', 'client', 'voir')) {
        $sql .= ' AND (sp.fk_soc IS NULL OR sp.fk_soc = 0 OR EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux as sc WHERE sc.fk_soc = sp.fk_soc AND sc.fk_user = ' . ((int) $user->id) . '))';
    }
    $sql .= ' ORDER BY ' . ($socid > 0 ? '(sp.fk_soc = ' . ((int) $socid) . ') DESC, ' : '') . 'sp.lastname, sp.firstname';
    $sql .= $db->plimit(25);

    $results = [];
    $resql   = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $text = dolGetFirstLastname($obj->firstname, $obj->lastname);
            if (!empty($obj->socname)) {
                $text .= ' — ' . $obj->socname;
            }
            if (!empty($obj->email)) {
                $text .= ' <' . $obj->email . '>';
            }
            $result = ['id' => (int) $obj->rowid, 'text' => $text];
            // The third party of the contact fills the one of the event when it is still empty
            if ($obj->fk_soc > 0 && !empty($obj->socname) && $user->hasRight('societe', 'lire')) {
                $result['socid']   = (int) $obj->fk_soc;
                $result['socname'] = $obj->socname;
            }
            $results[] = $result;
        }
        $db->free($resql);
    }

    return $results;
}

/**
 * Search the third parties an event can be about
 *
 * @param  User   $user   Current user
 * @param  string $search Searched text, on the name, the alias and the customer code
 * @return array          [['id', 'text']]
 */
function dolical_search_thirdparties(User $user, string $search): array
{
    global $db;

    $search = trim($search);
    if ($search === '' || !$user->hasRight('societe', 'lire')) {
        return [];
    }

    $like = $db->escape($db->escapeforlike($search));
    $sql  = 'SELECT s.rowid, s.nom, s.name_alias, s.town';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'societe as s';
    $sql .= ' WHERE s.entity IN (' . getEntity('societe') . ')';
    $sql .= ' AND s.status = 1';
    $sql .= " AND (s.nom LIKE '%" . $like . "%' OR s.name_alias LIKE '%" . $like . "%' OR s.code_client LIKE '%" . $like . "%' OR s.code_fournisseur LIKE '%" . $like . "%')";
    // Same restriction as the native lists for a user limited to his own customers
    if (!$user->hasRight('societe', 'client', 'voir')) {
        $sql .= ' AND EXISTS (SELECT sc.fk_soc FROM ' . MAIN_DB_PREFIX . 'societe_commerciaux as sc WHERE sc.fk_soc = s.rowid AND sc.fk_user = ' . ((int) $user->id) . ')';
    }
    if ($user->socid > 0) {
        $sql .= ' AND s.rowid = ' . ((int) $user->socid);
    }
    $sql .= ' ORDER BY s.nom';
    $sql .= $db->plimit(25);

    $results = [];
    $resql   = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $text = $obj->nom;
            if (!empty($obj->name_alias)) {
                $text .= ' (' . $obj->name_alias . ')';
            }
            if (!empty($obj->town)) {
                $text .= ' — ' . $obj->town;
            }
            $results[] = ['id' => (int) $obj->rowid, 'text' => $text];
        }
        $db->free($resql);
    }

    return $results;
}

/**
 * Search the projects an event can belong to, among the ones the user may see
 *
 * @param  User   $user   Current user
 * @param  string $search Searched text, on the reference and the title
 * @param  int    $socid  Third party of the event, its projects come first
 * @return array          [['id', 'text']]
 */
function dolical_search_projects(User $user, string $search, int $socid = 0): array
{
    global $db;

    $search = trim($search);
    if (!isModEnabled('project') || !$user->hasRight('projet', 'lire') || ($search === '' && $socid <= 0)) {
        return [];
    }

    require_once DOL_DOCUMENT_ROOT . '/projet/class/project.class.php';
    $project    = new Project($db);
    $authorized = $project->getProjectsAuthorizedForUser($user, 0, 1);

    $sql  = 'SELECT p.rowid, p.ref, p.title, s.nom as socname';
    $sql .= ' FROM ' . MAIN_DB_PREFIX . 'projet as p';
    $sql .= ' LEFT JOIN ' . MAIN_DB_PREFIX . 'societe as s ON s.rowid = p.fk_soc';
    $sql .= ' WHERE p.entity IN (' . getEntity('project') . ')';
    $sql .= ' AND p.fk_statut IN (0, 1)';
    $sql .= ' AND p.rowid IN (' . $db->sanitize($authorized !== '' ? $authorized : '0') . ')';
    if ($search !== '') {
        $like = $db->escape($db->escapeforlike($search));
        $sql .= " AND (p.ref LIKE '%" . $like . "%' OR p.title LIKE '%" . $like . "%' OR s.nom LIKE '%" . $like . "%')";
    } else {
        $sql .= ' AND p.fk_soc = ' . ((int) $socid);
    }
    $sql .= ' ORDER BY ' . ($socid > 0 ? '(p.fk_soc = ' . ((int) $socid) . ') DESC, ' : '') . 'p.rowid DESC';
    $sql .= $db->plimit(25);

    $results = [];
    $resql   = $db->query($sql);
    if ($resql) {
        while ($obj = $db->fetch_object($resql)) {
            $text = $obj->ref . ' · ' . $obj->title;
            if (!empty($obj->socname)) {
                $text .= ' — ' . $obj->socname;
            }
            $results[] = ['id' => (int) $obj->rowid, 'text' => $text];
        }
        $db->free($resql);
    }

    return $results;
}

/**
 * Whether the third party and the project chosen for an event may be given to it : ones the user may see, or the
 * ones the event already has. Checked before anything is written, the contacts typed in the form included
 *
 * @param  ActionComm $event     Event, new or loaded
 * @param  int        $socid     Third party chosen, 0 for none
 * @param  int        $projectId Project chosen, 0 for none
 * @param  User       $user      Current user
 * @return bool
 */
function dolical_can_link_event(ActionComm $event, int $socid, int $projectId, User $user): bool
{
    if ($socid > 0 && $socid !== (int) $event->socid && !dolical_can_see_object($user, 'societe', $socid)) {
        return false;
    }

    return !($projectId > 0 && $projectId !== (int) $event->fk_project && !dolical_can_see_object($user, 'project', $projectId));
}

/**
 * Write back the answers of the contacts of an event just updated : ActionComm::update() writes the contacts again
 * without them, the answers of the users alone are kept
 *
 * @param  ActionComm $event Event updated, its contacts as they were loaded
 * @return bool
 */
function dolical_restore_contact_answers(ActionComm $event): bool
{
    global $db;

    $done = true;
    foreach ($event->socpeopleassigned as $contactId => $contact) {
        if (is_array($contact) && !empty($contact['answer_status'])) {
            $sql  = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm_resources SET answer_status = ' . ((int) $contact['answer_status']);
            $sql .= ' WHERE fk_actioncomm = ' . ((int) $event->id) . " AND element_type = 'socpeople' AND fk_element = " . ((int) $contactId);
            $done = $db->query($sql) && $done;
        }
    }

    return $done;
}

/**
 * Create or update an event from the form of the calendar, with its people and its linked elements
 *
 * @param  ActionComm $event Event, new or loaded with its resources
 * @param  array      $data  Values of the form, already read with GETPOST
 * @param  User       $user  Current user
 * @return int               Id of the event, < 0 on error ($event->error is set)
 */
function dolical_save_event(ActionComm $event, array $data, User $user): int
{
    global $db, $langs;

    $isNew = empty($event->id);
    if (!$isNew) {
        $event->oldcopy = clone $event;
    }

    // Whoever writes the event (form, phone, series), its text is read as the form reads it : no HTML in the title
    // nor the place, and no line break, they end in mail subjects and iCalendar lines
    $label    = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', sanitizeVal((string) $data['label'], 'alphanohtml')));
    $location = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', sanitizeVal((string) $data['location'], 'alphanohtml')));

    if ($label === '') {
        $event->error = $langs->trans('ErrorFieldRequired', $langs->transnoentities('Title'));
        return -1;
    }
    if (empty($data['start'])) {
        $event->error = $langs->trans('ErrorFieldRequired', $langs->transnoentities('DateStart'));
        return -1;
    }
    // The video call link, when the form has it : an address of the web, or nothing
    $hasVisio = array_key_exists('visio', $data) && dolical_visio_available();
    $visio    = $hasVisio ? dolical_visio_clean((string) $data['visio']) : '';
    if ($hasVisio && $visio === '' && trim((string) $data['visio']) !== '') {
        $event->error = $langs->trans('DoliCalVisioInvalid');
        return -1;
    }

    // Type : the dictionary when the agenda uses it, the generic "Other" otherwise
    $typeCode = 'AC_OTH';
    if (getDolGlobalString('AGENDA_USE_EVENT_TYPE')) {
        $types = dolical_get_event_types();
        if (isset($types[$data['type_code']])) {
            $typeCode = $data['type_code'];
        } elseif (!$isNew && !empty($event->type_code)) {
            $typeCode = $event->type_code;
        }
    }
    // An automatic event keeps its type, the form never offers it
    if ($isNew || $event->type !== 'systemauto') {
        $cactioncomm = new CActionComm($db);
        if ($cactioncomm->fetch($typeCode) > 0) {
            $event->type_id   = $cactioncomm->id;
            $event->type_code = $cactioncomm->code;
        }
    }

    // A third party or a project chosen for the event must be one the user may see ; the ones already there stay
    $socid     = max(0, (int) $data['socid']);
    $projectId = max(0, (int) $data['project_id']);
    if (!dolical_can_link_event($event, $socid, $projectId, $user)) {
        $event->error = $langs->trans('NotEnoughPermissions');
        return -1;
    }

    $event->label        = dol_trunc($label, 255, 'right', 'UTF-8', 1);
    $event->fulldayevent = !empty($data['fullday']) ? 1 : 0;
    $event->datep        = (int) $data['start'];
    $event->datef        = max((int) $data['start'], (int) ($data['end'] ?: $data['start']));
    // The native field holds 128 characters : more is refused by a strict database, cut by the others
    $event->location     = dol_trunc($location, 128, 'right', 'UTF-8', 1);
    $event->percentage   = max(-1, min(100, (int) $data['percent']));
    $event->transparency = !empty($data['busy']) ? 1 : 0;
    $event->socid        = $socid;
    $event->fk_project   = $projectId;
    if ($isNew || !empty($data['note_changed'])) {
        $event->note_private = sanitizeVal((string) $data['note'], 'restricthtml');
    }
    // A new event planned from a mail keeps the Message-ID of the mail : the mail application finds it back
    if ($isNew && !empty($data['email_msgid'])) {
        $event->email_msgid = (string) $data['email_msgid'];
    }

    // The agenda : a person, its owner, or a team agenda (negative key), which leaves the event without owner
    $currentAgenda = $isNew ? 0 : dolical_event_agenda((int) $event->id);
    $agendaId      = 0;
    $ownerKey      = (int) $data['owner_id'];
    if (!$user->hasRight('agenda', 'allactions', 'create')) {
        // Without the right on the events of others, an event stays mine, or in its team agenda
        $agendaId = $currentAgenda;
        $ownerId  = $agendaId > 0 ? 0 : (int) ($isNew ? $user->id : ($event->userownerid ?: $user->id));
    } elseif ($ownerKey < 0 && isset(dolical_team_agenda_rows()[dolical_agenda_from_key($ownerKey)])) {
        $agendaId = dolical_agenda_from_key($ownerKey);
        $ownerId  = 0;
    } else {
        $ownerId = $ownerKey > 0 && dolical_filter_active_users([$ownerKey]) ? $ownerKey : (int) $user->id;
    }

    // People : the owner first, the answers already given are kept
    $previousUsers       = $event->userassigned;
    $event->userownerid  = $ownerId;
    $event->userassigned = [];
    foreach (array_merge([$ownerId], dolical_filter_active_users((array) $data['user_ids'])) as $userId) {
        if ($userId <= 0 || isset($event->userassigned[$userId])) {
            continue;
        }
        $event->userassigned[$userId] = [
            'id'            => $userId,
            'mandatory'     => (int) ($previousUsers[$userId]['mandatory'] ?? 0),
            'answer_status' => (int) ($previousUsers[$userId]['answer_status'] ?? 0),
            'transparency'  => $userId === $ownerId ? $event->transparency : (int) ($previousUsers[$userId]['transparency'] ?? $event->transparency),
        ];
    }

    // Contacts : the ones already invited stay, a new one must be a contact the user may see
    $previousContacts         = $event->socpeopleassigned;
    $event->socpeopleassigned = [];
    $contactIds               = array_values(array_filter(array_map('intval', (array) $data['contact_ids']), function ($contactId) use ($previousContacts, $user) {
        return $contactId > 0 && (isset($previousContacts[$contactId]) || dolical_can_see_object($user, 'contact', $contactId));
    }));
    foreach ($contactIds as $contactId) {
        $event->socpeopleassigned[$contactId] = ['id' => $contactId, 'mandatory' => 0, 'transparency' => 0, 'answer_status' => (int) ($previousContacts[$contactId]['answer_status'] ?? 0)];
    }
    $event->contact_id = !empty($contactIds) ? $contactIds[0] : 0;
    // A contact always belongs to a third party : without one chosen, the event takes the third party of the first contact
    if ($event->socid <= 0 && $event->contact_id > 0) {
        $contact = new Contact($db);
        if ($contact->fetch($event->contact_id) > 0 && $contact->socid > 0) {
            $event->socid = (int) $contact->socid;
        }
    }

    // Linked elements : the native link (fk_element) stays the first one, the others go to llx_element_element
    $types    = dolical_get_linkable_types($user);
    $wanted   = [];
    $existing = $isNew ? [] : dolical_get_event_links($event);
    foreach ((array) $data['elements'] as $value) {
        if (!preg_match('/^([a-z_]+):(\d+)$/', (string) $value, $matches) || !isset($types[$matches[1]]) || $matches[2] <= 0) {
            continue;
        }
        $key = $matches[1] . ':' . $matches[2];
        // A new link must point to a document the user may see
        if (!isset($existing[$key]) && !dolical_can_see_object($user, $matches[1], (int) $matches[2])) {
            continue;
        }
        $wanted[$key] = ['element' => $matches[1], 'id' => (int) $matches[2]];
    }
    $primaryKey   = '';
    $clearPrimary = false;
    foreach ($existing as $key => $link) {
        if ($link['primary']) {
            $primaryKey = $key;
            // An element of a type the user cannot see is not in the form, it must not be lost
            if (!isset($wanted[$key]) && isset($types[$link['element']])) {
                $clearPrimary = true;
                $primaryKey   = '';
            }
        }
    }
    if ($primaryKey === '' && !empty($wanted)) {
        $primaryKey         = array_key_first($wanted);
        $event->fk_element  = $wanted[$primaryKey]['id'];
        $event->elementtype = dolical_element_to_actioncomm($wanted[$primaryKey]['element']);
        $clearPrimary       = false;
    }

    $db->begin();

    $result = $isNew ? $event->create($user) : $event->update($user);
    if ($result <= 0) {
        $db->rollback();
        if (empty($event->error) && !empty($event->errors)) {
            $event->error = implode(', ', $event->errors);
        }
        return -1;
    }

    $error = 0;
    if ($clearPrimary) {
        $sql = 'UPDATE ' . MAIN_DB_PREFIX . 'actioncomm SET fk_element = NULL, elementtype = NULL WHERE id = ' . ((int) $event->id);
        $error += $db->query($sql) ? 0 : 1;
    }
    // An event without owner nor participant : ActionComm::create() puts a user 0 in the assigned ones, never saved
    unset($event->userassigned[0]);
    // Into its team agenda, or out of the one it was in
    if ($agendaId !== $currentAgenda) {
        $error += dolical_set_event_agenda((int) $event->id, $agendaId) > 0 ? 0 : 1;
    }

    $error += dolical_restore_contact_answers($event) ? 0 : 1;

    foreach ($existing as $key => $link) {
        if (!$link['primary'] && !isset($wanted[$key]) && isset($types[$link['element']])) {
            $error += $event->deleteObjectLinked(null, '', null, '', $link['linkid']) > 0 ? 0 : 1;
        }
    }
    foreach ($wanted as $key => $link) {
        if ($key !== $primaryKey && !isset($existing[$key])) {
            $error += $event->add_object_linked($link['element'], $link['id']) > 0 ? 0 : 1;
        }
    }

    // Its own column, written alone : update() would write back the other extra fields as the object holds them
    if ($hasVisio) {
        $error += dolical_set_visio($event, $visio, $user) > 0 ? 0 : 1;
    }
    // To confirm : the key of the slots offered together, '' once confirmed ; untouched when the form has no box for it
    if (array_key_exists('tentative', $data) && dolical_tentative_available()) {
        $error += dolical_set_tentative($event, (string) $data['tentative'], $user) > 0 ? 0 : 1;
    }
    // Private : the others see a busy slot only ; untouched when the form has no box for it
    if (array_key_exists('private', $data)) {
        $error += dolical_set_private((int) $event->id, !empty($data['private'])) ? 0 : 1;
    }

    if ($error) {
        // The database tells the log, not the browser
        dol_syslog(__FUNCTION__ . ' ' . $db->lasterror() . ' ' . $event->error, LOG_ERR);
        $db->rollback();
        $event->error = $langs->trans('Error');
        return -1;
    }

    $db->commit();

    return (int) $event->id;
}

/**
 * Move an event in time, and from an agenda to another when it is dropped in the column of someone else : a person,
 * or a team agenda (negative key). Put in a team agenda, the event has no owner ; taken out of it, the person of the
 * column owns it
 *
 * @param  ActionComm $event    Event, resources loaded (dolical_load_event())
 * @param  int        $start    New start
 * @param  int        $end      New end
 * @param  bool       $allDay   Whether the event now lasts all day
 * @param  int        $fromUser Agenda whose column the event left, 0 when unchanged
 * @param  int        $toUser   Agenda whose column the event reached, 0 when unchanged
 * @param  User       $user     Current user
 * @return int                  > 0 when done
 */
function dolical_move_event(ActionComm $event, int $start, int $end, bool $allDay, int $fromUser, int $toUser, User $user): int
{
    global $db, $langs;

    $agendaId  = dolical_event_agenda((int) $event->id);
    $agendaKey = $agendaId > 0 ? dolical_agenda_key($agendaId) : (int) $event->userownerid;
    $switch    = $fromUser !== 0 && $toUser !== 0 && $fromUser !== $toUser;

    // Without the right on the events of others, an event stays in its agenda, as in the form : its owner's, or its
    // team agenda, and none is written in a team agenda
    if ($switch && ($fromUser === $agendaKey || $fromUser < 0 || $toUser < 0) && !$user->hasRight('agenda', 'allactions', 'create')) {
        $event->error = $langs->trans('NotEnoughPermissions');
        return -1;
    }

    $event->oldcopy      = clone $event;
    $event->datep        = $start;
    $event->datef        = max($start, $end);
    $event->fulldayevent = $allDay ? 1 : 0;

    $newAgenda = $agendaId;
    if ($switch) {
        $assigned = [];
        foreach ($event->userassigned as $userId => $values) {
            $values = is_array($values) ? $values : ['id' => $values];
            if ((int) $userId === $fromUser) {
                // Gone to a team agenda : the person leaves the event
                if ($toUser < 0) {
                    continue;
                }
                $values['id']            = $toUser;
                $values['answer_status'] = 0;
                $userId                  = $toUser;
            }
            $assigned[(int) $userId] = $values;
        }
        if ($toUser < 0) {
            // Into a team agenda, the only one of the event : it has no owner any more
            $newAgenda          = dolical_agenda_from_key($toUser);
            $event->userownerid = 0;
        } else {
            if ($fromUser < 0 && dolical_agenda_from_key($fromUser) === $agendaId) {
                // Out of its team agenda : the person of the column owns it
                $newAgenda          = 0;
                $event->userownerid = $toUser;
            } elseif ((int) $event->userownerid === $fromUser) {
                $event->userownerid = $toUser;
            }
            if (!isset($assigned[$toUser])) {
                $assigned[$toUser] = ['id' => $toUser, 'transparency' => $event->transparency];
            }
        }
        if ($event->userownerid > 0 && !isset($assigned[$event->userownerid])) {
            $assigned = [$event->userownerid => ['id' => $event->userownerid]] + $assigned;
        }
        $event->userassigned = $assigned;
    }

    $db->begin();
    $result = $event->update($user);
    if ($result > 0 && $newAgenda !== $agendaId && dolical_set_event_agenda((int) $event->id, $newAgenda) <= 0) {
        $result = -1;
    }
    if ($result > 0 && !dolical_restore_contact_answers($event)) {
        $result = -1;
    }
    if ($result > 0) {
        $db->commit();
    } else {
        $db->rollback();
    }

    return $result;
}

/**
 * Views of the calendar and the key of their label
 *
 * @return array<string,string>
 */
function dolical_calendar_views(): array
{
    return ['day' => 'DoliCalViewDay', 'week' => 'DoliCalViewWeek', 'team' => 'DoliCalViewTeam', 'month' => 'DoliCalViewMonth', 'list' => 'DoliCalViewList'];
}

/**
 * Everything the JavaScript of the calendar, of the card and of the form needs, in one data attribute : no inline
 * script. Used by the calendar page and by the page of one event (view/dolical_event.php)
 *
 * @param  User       $user           Current user
 * @param  array      $calendarUsers  People the user may show (dolical_get_calendar_users)
 * @param  array      $calendarGroups Their groups (dolical_get_calendar_groups)
 * @param  array|null $embed          Calendar inside the page of another module (dolical_print_calendar()) : ['height',
 *                                    'view', 'users'] ; null for the pages of DoliCal
 * @return array
 */
function dolical_calendar_config(User $user, array $calendarUsers, array $calendarGroups, ?array $embed = null): array
{
    global $langs;

    $defaultView = getDolGlobalString('DOLICAL_DEFAULT_VIEW', 'week');
    $views       = dolical_calendar_views();
    // The address is the one of the page of another module : its parameters are not for the calendar
    $fromRequest = $embed === null;

    // The interventions to plan : on the page of the calendar, not inside the page of another module
    require_once __DIR__ . '/dolical_intervention.lib.php';
    $interventions = $fromRequest && dolical_intervention_available($user) && dolical_can_create($user);

    // Everything the JavaScript needs travels in one data attribute : no inline script
    $config = [
        'urls' => [
            'interventions' => dol_buildpath('/dolical/ajax/interventions.php', 1),
            'calendar' => dol_buildpath('/dolical/dolicalindex.php', 1),
            'events' => dol_buildpath('/dolical/ajax/events.php', 1),
            'event'  => dol_buildpath('/dolical/ajax/event.php', 1),
            'search' => dol_buildpath('/dolical/ajax/search.php', 1),
        ],
        // The endpoints keep the token of the session (NOTOKENRENEWAL) : the one to send them is the current one
        'token'           => currentToken(),
        'currentUser'     => (int) $user->id,
        'canReadAll'      => dolical_can_read_all($user),
        'canCreate'       => dolical_can_create($user),
        'defaultView'     => isset($views[$defaultView]) ? $defaultView : 'week',
        'dayStart'        => min(23, max(0, getDolGlobalInt('DOLICAL_DAY_START_HOUR', 8))),
        'dayEnd'          => min(24, max(1, getDolGlobalInt('DOLICAL_DAY_END_HOUR', 19))),
        'showWeekends'    => getDolGlobalInt('DOLICAL_SHOW_WEEKENDS', 1),
        'monthMaxEvents'  => min(20, max(1, getDolGlobalInt('DOLICAL_MONTH_MAX_EVENTS', 3))),
        'dragPageDelay'   => min(5000, max(500, getDolGlobalInt('DOLICAL_DRAG_PAGE_DELAY', 1500))),
        'hideAuto'        => getDolGlobalInt('DOLICAL_HIDE_AUTO_EVENTS', 1),
        // The relaunches of ReedCRM : the choice of the person, kept by the server since his phone follows it
        'relaunches'      => dolical_relaunches_hideable(),
        'hideRelaunches'  => dolical_hides_relaunches($user),
        'defaultDuration' => max(5, getDolGlobalInt('DOLICAL_DEFAULT_DURATION', 60)),
        'locale'          => str_replace('_', '-', $langs->defaultlang),
        // The people, then the team agendas under their negative key
        'users'           => array_merge(array_values($calendarUsers), array_values(dolical_team_agendas($user))),
        'groups'          => $calendarGroups,
        'openEvent'       => $fromRequest ? GETPOSTINT('event') : 0,
        // Where to go to show the event of the address (dolical_print_calendar()), null without one
        'focus'           => null,
        'openCreate'      => $fromRequest && GETPOST('action', 'aZ09') === 'create',
        'createParams'    => [
            'socid'      => $fromRequest ? GETPOSTINT('socid') : 0,
            'projectid'  => $fromRequest ? GETPOSTINT('projectid') : 0,
            'contactids' => $fromRequest ? GETPOST('contactids', 'intcomma') : '',
            'elements'   => $fromRequest ? GETPOST('elements', 'alphanohtml') : '',
        ],
        'embedded'        => !$fromRequest,
        'embed'           => $embed,
        // The line of a proposal whose block is to place, and whether it goes in the agenda of someone else
        'planLine'        => $interventions ? GETPOSTINT('plan') : 0,
        'planForOthers'   => $interventions && dolical_can_read_all($user) && $user->hasRight('agenda', 'allactions', 'create'),
        'i18n' => [
            'today'          => $langs->transnoentities('Today'),
            'allDay'         => $langs->transnoentities('DoliCalAllDay'),
            'noEvent'        => $langs->transnoentities('DoliCalNoEvent'),
            'noPeople'       => $langs->transnoentities('DoliCalNoPeopleSelected'),
            'more'           => $langs->transnoentities('DoliCalMoreEvents', '%COUNT%'),
            'week'           => $langs->transnoentities('DoliCalWeekShort'),
            'edgePreviousDay'   => $langs->transnoentities('DoliCalEdgePreviousDay'),
            'edgeNextDay'       => $langs->transnoentities('DoliCalEdgeNextDay'),
            'edgePreviousWeek'  => $langs->transnoentities('DoliCalEdgePreviousWeek'),
            'edgeNextWeek'      => $langs->transnoentities('DoliCalEdgeNextWeek'),
            'edgePreviousMonth' => $langs->transnoentities('DoliCalEdgePreviousMonth'),
            'edgeNextMonth'     => $langs->transnoentities('DoliCalEdgeNextMonth'),
            'confirmDelete'  => $langs->transnoentities('DoliCalConfirmDelete'),
            'confirmSlot'    => $langs->transnoentities('DoliCalConfirmSlotAsk', '%COUNT%'),
            'confirmSlotTitle' => $langs->transnoentities('DoliCalConfirmSlot'),
            'confirmSlotsTitle' => $langs->transnoentities('DoliCalConfirmSlots'),
            'confirmSlotsText' => $langs->transnoentities('DoliCalConfirmSlotsText'),
            'confirmSlotsButton' => $langs->transnoentities('DoliCalConfirmSlotsButton'),
            'slotsConfirmed' => $langs->transnoentities('DoliCalSlotsConfirmed', '%COUNT%'),
            'deleteEventTitle' => $langs->transnoentities('DoliCalDeleteEventTitle'),
            'deleteEvent'    => $langs->transnoentities('Delete'),
            'deleteFileTitle' => $langs->transnoentities('DoliCalDeleteFileTitle'),
            'deleteFile'     => $langs->transnoentities('Delete'),
            'toConfirm'      => $langs->transnoentities('DoliCalToConfirm'),
            'private'        => $langs->transnoentities('DoliCalPrivate'),
            'privateOther'   => $langs->transnoentities('DoliCalPrivateOther'),
            // A date written in the mail the calendar is opened from
            'mailDate'       => $langs->transnoentities('DoliCalMailDateProposed'),
            'mailDatePlan'   => $langs->transnoentities('DoliCalMailDatePlan'),
            // The menu of a right click on the calendar
            'menuOpen'       => $langs->transnoentities('DoliCalMenuOpen'),
            'menuEdit'       => $langs->transnoentities('Modify'),
            'menuDuplicate'  => $langs->transnoentities('DoliCalDuplicate'),
            'menuDone'       => $langs->transnoentities('DoliCalMarkDone'),
            'menuReopen'     => $langs->transnoentities('DoliCalReopen'),
            'menuCopyLink'   => $langs->transnoentities('DoliCalCopyLink'),
            'menuDelete'     => $langs->transnoentities('Delete'),
            'menuNewHere'    => $langs->transnoentities('DoliCalMenuNewHere'),
            'menuShowDay'    => $langs->transnoentities('DoliCalMenuShowDay'),
            'keyDelete'      => $langs->transnoentities('DoliCalKeyDelete'),
            'slotConfirmed'  => $langs->transnoentities('DoliCalSlotConfirmed'),
            'slotsRemoved'   => $langs->transnoentities('DoliCalSlotsRemoved', '%COUNT%'),
            'slotsCreated'   => $langs->transnoentities('DoliCalSlotsCreated', '%COUNT%'),
            'removeDate'     => $langs->transnoentities('DoliCalRemoveDate'),
            'confirmFile'    => $langs->transnoentities('DoliCalConfirmDeleteFile'),
            'copied'         => $langs->transnoentities('DoliCalCopied'),
            'saved'          => $langs->transnoentities('DoliCalSaved'),
            'error'          => $langs->transnoentities('Error'),
            'loadError'      => $langs->transnoentities('DoliCalLoadError'),
            'labelRequired'  => $langs->transnoentities('ErrorFieldRequired', $langs->transnoentities('Title')),
            'datesInvalid'   => $langs->transnoentities('DoliCalDatesInvalid'),
            'filesSelected'  => $langs->transnoentities('DoliCalFilesSelected', '%COUNT%'),
            'untitled'       => $langs->transnoentities('DoliCalUntitled'),
            'searching'      => $langs->transnoentities('DoliCalSearching'),
            'noResults'      => $langs->transnoentities('NoResults'),
            'inputTooShort'  => $langs->transnoentities('DoliCalTypeToSearch'),
            'contacts'       => $langs->transnoentities('DoliCalContactsCount', '%COUNT%'),
            'moved'          => $langs->transnoentities('DoliCalMoved'),
            'cannotEdit'     => $langs->transnoentities('DoliCalCannotEdit'),
            'tooMany'        => $langs->transnoentities('DoliCalTooManyPeople'),
            'invitationsSent' => $langs->transnoentities('DoliCalInvitationsSent', '%COUNT%'),
            'cancelledSent'   => $langs->transnoentities('DoliCalCancellationsSent', '%COUNT%'),
            'remindersSent'   => $langs->transnoentities('DoliCalRemindersSent', '%COUNT%'),
            'confirmDeleteInvited' => $langs->transnoentities('DoliCalConfirmDeleteInvited', '%COUNT%'),
            'busyWarning'     => $langs->transnoentities('DoliCalBusyWarning'),
            'busyOther'       => $langs->transnoentities('DoliCalBusyOther'),
            'answerYes'       => $langs->transnoentities('DoliCalAnswerAccepted'),
            'answerMaybe'     => $langs->transnoentities('DoliCalAnswerTentative'),
            'answerNo'        => $langs->transnoentities('DoliCalAnswerDeclined'),
            'answerPending'   => $langs->transnoentities('DoliCalAnswerPending'),
            // Repetition : the choices are worded again from the day chosen
            'repeatNone'           => $langs->transnoentities('DoliCalRepeatNone'),
            'repeatDaily'          => $langs->transnoentities('DoliCalRepeatDaily'),
            'repeatWeekdays'       => $langs->transnoentities('DoliCalRepeatWeekdays'),
            'repeatWeekly'         => $langs->transnoentities('DoliCalRepeatWeekly', '%DAY%'),
            'repeatBiweekly'       => $langs->transnoentities('DoliCalRepeatBiweekly', '%DAY%'),
            'repeatMonthlyDay'     => $langs->transnoentities('DoliCalRepeatMonthlyDay', '%DATE%'),
            'repeatMonthlyWeekday' => $langs->transnoentities('DoliCalRepeatMonthlyWeekday', '%NTH%', '%DAY%'),
            'repeatYearly'         => $langs->transnoentities('DoliCalRepeatYearly', '%DATE%'),
            'nth1'                 => $langs->transnoentities('DoliCalNth1'),
            'nth2'                 => $langs->transnoentities('DoliCalNth2'),
            'nth3'                 => $langs->transnoentities('DoliCalNth3'),
            'nth4'                 => $langs->transnoentities('DoliCalNth4'),
            'nthLast'              => $langs->transnoentities('DoliCalNthLast'),
            'repeating'            => $langs->transnoentities('DoliCalRepeating'),
            'occurrencesCreated'   => $langs->transnoentities('DoliCalOccurrencesCreated', '%COUNT%'),
            'occurrencesTruncated' => $langs->transnoentities('DoliCalOccurrencesTruncated', '%COUNT%'),
            'movedOccurrence'      => $langs->transnoentities('DoliCalMovedOccurrence'),
            // The date changes while people answered for the other one (js : util.askGuests)
            'moveGuestsTitle'      => $langs->transnoentities('DoliCalMoveGuestsTitle'),
            'moveGuestsText'       => $langs->transnoentities('DoliCalMoveGuestsText'),
            'moveGuestsTitleSent'  => $langs->transnoentities('DoliCalMoveGuestsTitleSent'),
            'moveGuestsTextSent'   => $langs->transnoentities('DoliCalMoveGuestsTextSent'),
            'moveGuestsNoEmail'    => $langs->transnoentities('DoliCalMoveGuestsNoEmail'),
            'moveGuestsSend'       => $langs->transnoentities('DoliCalMoveGuestsSend'),
            'moveGuestsSilent'     => $langs->transnoentities('DoliCalMoveGuestsSilent'),
            'moveGuestsAnyway'     => $langs->transnoentities('DoliCalMoveGuestsAnyway'),
            'deletedOccurrences'   => $langs->transnoentities('DoliCalDeletedOccurrences', '%COUNT%'),
            'untilInvalid'         => $langs->transnoentities('DoliCalRepeatUntilInvalid'),
            // Reminders and reports
            'notifBlocked'         => $langs->transnoentities('DoliCalReminderBlocked'),
            'reportSaved'          => $langs->transnoentities('DoliCalReportSaved'),
            'reportLeaveTitle'     => $langs->transnoentities('DoliCalReportLeaveTitle'),
            'reportLeaveText'      => $langs->transnoentities('DoliCalReportLeaveText'),
            'reportLeaveConfirm'   => $langs->transnoentities('DoliCalReportLeaveConfirm'),
            'reportNudgeText'      => $langs->transnoentities('DoliCalReportNudgeText', '%LABEL%'),
            'hasReport'            => $langs->transnoentities('DoliCalReport'),
            // Interventions to plan
            'planPlan'             => $langs->transnoentities('DoliCalPlanIntervention'),
            'planPlanned'          => $langs->transnoentities('DoliCalInterventionPlanned'),
            'planPlaced'          => $langs->transnoentities('DoliCalPlanPlaced', '%WHEN%'),
            'planMoved'           => $langs->transnoentities('DoliCalPlanMoved', '%WHEN%'),
            'planClash'           => $langs->transnoentities('DoliCalPlanClash', '%NAME%', '%EVENT%', '%HOURS%'),
            'planPastTitle'       => $langs->transnoentities('DoliCalPlanPastTitle'),
            'planPast'            => $langs->transnoentities('DoliCalPlanPast'),
            'planAnyway'          => $langs->transnoentities('DoliCalPlanAnyway'),
            'planCutAt'           => $langs->transnoentities('DoliCalPlanCutAt', '%HOUR%'),
            'planHelp'             => $langs->transnoentities('DoliCalPlanDrag'),
            'planCut'              => $langs->transnoentities('DoliCalPlanCutSeveral'),
            'planCutInto'          => $langs->transnoentities('DoliCalPlanCutInto'),
            'planFor'              => $langs->transnoentities('DoliCalPlanFor'),
            'planAddPerson'        => $langs->transnoentities('DoliCalPlanAddPerson'),
            'planAgenda'           => $langs->transnoentities('DoliCalPlanAgenda'),
            'planClickPlaced'      => $langs->transnoentities('DoliCalPlanClickPlaced'),
            'planToPlan'          => $langs->transnoentities('DoliCalPlanToPlan'),
            'planHelpChoose'      => $langs->transnoentities('DoliCalPlanDragChoose'),
            'planPlacedList'       => $langs->transnoentities('DoliCalPlanPlacedList'),
            'planCutClick'         => $langs->transnoentities('DoliCalPlanCutClick'),
            'planCutDone'          => $langs->transnoentities('DoliCalPlanCutDone'),
            'planTooLong'          => $langs->transnoentities('DoliCalPlanTooLong', '%DURATION%'),
            'planBusy'             => $langs->transnoentities('DoliCalPlanBusy'),
            'planJoin'             => $langs->transnoentities('DoliCalPlanJoin'),
            'planAllDone'          => $langs->transnoentities('DoliCalPlanAllDone'),
            'planNone'             => $langs->transnoentities('DoliCalPlanNone'),
            'planCutTwo'           => $langs->transnoentities('DoliCalPlanCutTwo'),
            'planCutHere'          => $langs->transnoentities('DoliCalPlanCutHere', '%HOUR%'),
            'planUnplace'          => $langs->transnoentities('DoliCalPlanUnplace'),
            'planUnplaceText'      => $langs->transnoentities('DoliCalPlanUnplaceText'),
            'planUnplaced'         => $langs->transnoentities('DoliCalPlanUnplaced'),
            'planRemove'           => $langs->transnoentities('DoliCalPlanRemove'),
            'planFitText'          => $langs->transnoentities('DoliCalPlanFitText', '%LABEL%', '%DURATION%'),
            'planFitHere'          => $langs->transnoentities('DoliCalPlanFitHere'),
            'planFitKeep'          => $langs->transnoentities('DoliCalPlanFitKeep', '%HOURS%'),
            'planFitLeft'          => $langs->transnoentities('DoliCalPlanFitLeft', '%DURATION%'),
            'planFitStretch'       => $langs->transnoentities('DoliCalPlanFitStretch', '%HOUR%'),
            'planFitWhole'         => $langs->transnoentities('DoliCalPlanFitWhole', '%DURATION%'),
            'planFitOther'         => $langs->transnoentities('DoliCalPlanFitOther', '%NAME%', '%CUSTOMER%'),
            'planFitted'           => $langs->transnoentities('DoliCalPlanFitted', '%WHEN%'),
            'planRelease'          => $langs->transnoentities('DoliCalPlanRelease'),
            'planReleaseText'      => $langs->transnoentities('DoliCalPlanReleaseText'),
            'planReleased'         => $langs->transnoentities('DoliCalPlanReleased'),
            // The calendar goes to an event (calendar.gotoEvent())
            'gotoHidden'           => $langs->transnoentities('DoliCalGotoHidden', '%NAME%'),
            'gotoHiddenMany'       => $langs->transnoentities('DoliCalGotoHiddenMany', '%NAME%'),
            'gotoShow'             => $langs->transnoentities('DoliCalGotoShow', '%NAME%'),
            'gotoFilter'           => $langs->transnoentities('DoliCalGotoFilter'),
            'gotoNowhere'          => $langs->transnoentities('DoliCalGotoNowhere'),
            'gotoWeekend'          => $langs->transnoentities('DoliCalGotoWeekend'),
            'gotoClose'            => $langs->transnoentities('Close'),
            // Page of one event
            'deleted'              => $langs->transnoentities('RecordDeleted'),
            'unsavedChanges'       => $langs->transnoentities('DoliCalUnsavedChanges'),
        ],
    ];

    // The list of results under the search field, a setting of the module : nothing of it travels when it is off
    if ($fromRequest && getDolGlobalInt('DOLICAL_SEARCH_LIST') === 1) {
        $config['searchList']           = true;
        $config['urls']['eventSearch']  = dol_buildpath('/dolical/ajax/eventsearch.php', 1);
        $config['i18n']['searchLoading'] = $langs->transnoentities('DoliCalSearchLoading');
        $config['i18n']['searchShown']   = $langs->transnoentities('DoliCalSearchShown');
        $config['i18n']['searchOthers']  = $langs->transnoentities('DoliCalSearchOthers');
        $config['i18n']['searchMore']    = $langs->transnoentities('DoliCalSearchMore');
        $config['i18n']['searchWide']    = $langs->transnoentities('DoliCalSearchWide');
        $config['i18n']['searchWideRun'] = $langs->transnoentities('DoliCalSearchWideRun');
        $config['i18n']['searchNone']    = $langs->transnoentities('DoliCalSearchNone');
        $config['i18n']['searchResults'] = $langs->transnoentities('DoliCalSearchResults');
    }

    return $config;
}

/**
 * Agendas an event is drawn in by the calendar, as dolical_fetch_events() puts it in a column : the person who owns it
 * as stored (an event of a team agenda comes without owner from dolical_load_event()), the people assigned, its team
 * agenda
 *
 * @param  int $eventId Event
 * @return int[]        Keys of the agendas : a person, a team agenda below zero
 */
function dolical_event_agenda_keys(int $eventId): array
{
    global $db;

    // The team agenda first : it is where the event is organized, its people only take part
    $keys     = [];
    $agendaId = dolical_event_agenda($eventId);
    if ($agendaId > 0 && dolical_team_agenda_name($agendaId) !== '') {
        $keys[] = dolical_agenda_key($agendaId);
    }
    $resql = $db->query('SELECT fk_user_action FROM ' . MAIN_DB_PREFIX . 'actioncomm WHERE id = ' . $eventId);
    if ($resql && ($obj = $db->fetch_object($resql)) && $obj->fk_user_action > 0) {
        $keys[] = (int) $obj->fk_user_action;
    }
    $resql = $db->query('SELECT fk_element FROM ' . MAIN_DB_PREFIX . 'actioncomm_resources WHERE fk_actioncomm = ' . $eventId . " AND element_type = 'user' AND fk_element > 0 ORDER BY rowid");
    while ($resql && ($obj = $db->fetch_object($resql))) {
        $keys[] = (int) $obj->fk_element;
    }

    return array_values(array_unique($keys));
}

/**
 * Whether the modules let the card of an event be shown : the hook doActions of the context dolicalevent, asked with
 * the view 'card' as ajax/event.php asks it before it answers, and refusing by a negative answer. A positive answer
 * (the module answers alone there) and what it returns are of no use here. Asked from a HookManager of its own : the
 * contexts of the page that calls are left as they are
 *
 * @param  ActionComm       $event Event
 * @param  HookManager|null $hooks The hooks to ask, those of the context dolicalevent when null
 * @return bool
 */
function dolical_event_card_allowed(ActionComm $event, ?HookManager $hooks = null): bool
{
    global $db;

    if ($hooks === null) {
        $hooks = new HookManager($db);
        $hooks->initHooks(['dolicalevent']);
    }
    $parameters = ['id' => (int) $event->id, 'view' => 'card'];
    $action     = '';

    return $hooks->executeHooks('doActions', $parameters, $event, $action) >= 0;
}

/**
 * Where the calendar goes to show an event (dolicalindex.php?event=) : its date, its hour and the agendas it is drawn
 * in. Nothing when the event cannot be loaded (it does not exist, or the user may not read it : the two look alike), so
 * that the page tells nothing of it ; the same goes for an event a module refuses to show as a card. Of its agendas, only the ones the user may display are named : the name of anyone
 * else never reaches the page, the page only learns that the event is elsewhere too
 *
 * @param  User                $user        Current user
 * @param  int                 $id          Id of the event, from the address
 * @param  array<int, string>  $displayable Agendas the user may display, by key : the people and the team agendas he sees
 * @param  bool                $card        Whether to open its card once the calendar is there
 * @param  bool                $highlight   Whether to fade the other events until the next click
 * @param  HookManager|null    $hooks       The hooks that may refuse the card (dolical_event_card_allowed()), null for the modules'
 * @return array{id: int, start: int, hasTime: bool, agendas: array<int, array{id: int, name: string}>, elsewhere: bool, options: array{card: bool, highlight: bool}}|null
 *                                          The id of an agenda is its key in the calendar : a person, a team agenda below zero
 */
function dolical_calendar_focus(User $user, int $id, array $displayable, bool $card = true, bool $highlight = false, ?HookManager $hooks = null): ?array
{
    $event = $id > 0 ? dolical_load_event($id, $user) : null;
    // The same two gates as the card (ajax/event.php) : the user may read it, and no module refuses it
    if ($event === null || empty($event->datep) || !dolical_event_card_allowed($event, $hooks)) {
        return null;
    }

    $agendas   = [];
    $elsewhere = false;
    foreach (dolical_event_agenda_keys((int) $event->id) as $key) {
        if (isset($displayable[$key])) {
            $agendas[] = ['id' => $key, 'name' => (string) $displayable[$key]];
        } else {
            $elsewhere = true;
        }
    }

    return [
        'id'        => (int) $event->id,
        'start'     => (int) $event->datep,
        'hasTime'   => empty($event->fulldayevent),
        'agendas'   => $agendas,
        'elsewhere' => $elsewhere,
        'options'   => ['card' => $card, 'highlight' => $highlight],
    ];
}

/**
 * The calendar : side bar, toolbar and grid, with the shells of the card and of the form. Printed by the page of
 * DoliCal, or inside the page of another module in place of a frame : that page loads dolical_calendar_assets() in
 * llxHeader() first. Nothing is printed for a user who may not read the calendar
 *
 * @param  User       $user    Current user
 * @param  array|null $options Inside the page of another module : ['height' => CSS height, 80vh by default, 'view' =>
 *                             day|week|team|month|list, 'users' => ids of the people shown, the team agendas by
 *                             their negative key]. Null for the page of DoliCal
 * @return bool                Whether the calendar was printed
 */
function dolical_print_calendar(User $user, ?array $options = null): bool
{
    global $langs;

    if (!isModEnabled('dolical') || !$user->hasRight('dolical', 'read') || !$user->hasRight('agenda', 'myactions', 'read') || $user->socid > 0) {
        return false;
    }

    // The side bar links to the page of the person for the meetings booked online
    require_once __DIR__ . '/dolical_booking.lib.php';
    $langs->loadLangs(['dolical@dolical', 'agenda', 'companies']);

    $views = dolical_calendar_views();
    $embed = null;
    if ($options !== null) {
        $height = (string) ($options['height'] ?? '');
        $view   = (string) ($options['view'] ?? '');
        $embed  = [
            // A plain length only : it goes in a style attribute
            'height' => preg_match('/^\d{1,4}(\.\d{1,2})?(px|vh|dvh|em|rem)$/', $height) ? $height : '80vh',
            'view'   => isset($views[$view]) ? $view : '',
            'users'  => array_values(array_filter(array_map('intval', (array) ($options['users'] ?? [])))),
        ];
    }

    $calendarUsers  = dolical_get_calendar_users($user);
    $calendarGroups = dolical_get_calendar_groups($user, $calendarUsers);
    $teamAgendas    = dolical_team_agendas($user);
    $eventTypes     = dolical_get_event_types();
    $calendarConfig = dolical_calendar_config($user, $calendarUsers, $calendarGroups, $embed);

    // Opened from a mail of a mail application (its token inboxctx, js/dolical_inbox.js) : the events created here are
    // for this mail, and the calendar opens on the nearest date written in it
    $calendarConfig['mail'] = null;
    $mailToken = $options === null ? GETPOST('inboxctx', 'alpha') : '';
    if ($mailToken !== '' && dolical_can_create($user)) {
        require_once __DIR__ . '/dolical_maildates.lib.php';
        $calendarConfig['mail'] = dolical_calendar_mail($mailToken, $user, GETPOSTINT('maildate'));
    }

    // Opened on an event (dolicalindex.php?event=, with card=0 to keep its card closed and highlight=1 to fade the other
    // events) : the calendar goes to its date. Not inside the page of another module, and not from a mail : the dates
    // of the mail are the ones the calendar opens on
    if ($options === null && GETPOSTINT('event') > 0 && empty($calendarConfig['mail']['dates'])) {
        $displayable = [];
        foreach (array_merge($calendarUsers, $teamAgendas) as $agenda) {
            $displayable[(int) $agenda['id']] = (string) $agenda['name'];
        }
        $calendarConfig['focus'] = dolical_calendar_focus($user, GETPOSTINT('event'), $displayable, GETPOST('card', 'alpha') !== '0', GETPOST('highlight', 'alpha') === '1');
    }

    require __DIR__ . '/../core/tpl/dolical_calendar.tpl.php';

    return true;
}

/**
 * Meetings with a third party, for the block of a mail application : the next one, the last one, and whether the
 * report of the last one is awaited from the user. Only the events the user may read, no automatic event nor record
 * of a mail
 *
 * @param  int  $socid Third party
 * @param  User $user  Current user
 * @return array       ['next' => ActionComm|null, 'last' => ActionComm|null, 'reportDue' => bool]
 */
function dolical_thirdparty_meetings(int $socid, User $user): array
{
    global $db;

    require_once __DIR__ . '/dolical_report.lib.php';

    $found = ['next' => null, 'last' => null, 'reportDue' => false];
    if ($socid <= 0) {
        return $found;
    }
    $now  = $db->idate(dol_now());
    $base = 'SELECT a.id FROM ' . MAIN_DB_PREFIX . 'actioncomm as a LEFT JOIN ' . MAIN_DB_PREFIX . 'c_actioncomm as c ON c.id = a.fk_action';
    $base .= ' WHERE a.fk_soc = ' . ((int) $socid) . ' AND a.entity IN (' . getEntity('agenda') . ')';
    $base .= " AND (c.type IS NULL OR c.type <> 'systemauto') AND a.code NOT IN ('AC_EMAIL', 'AC_EMAIL_IN', 'AC_FAX', 'AC_OTH_AUTO')";
    $queries = [
        'next' => $base . " AND a.datep >= '" . $now . "' AND a.percent < 100 ORDER BY a.datep ASC",
        'last' => $base . " AND a.datep < '" . $now . "' ORDER BY a.datep DESC",
    ];
    foreach ($queries as $key => $sql) {
        // The first one the user may read among the nearest ones
        $resql = $db->query($sql . $db->plimit(10));
        while ($resql && $found[$key] === null && ($obj = $db->fetch_object($resql))) {
            $found[$key] = dolical_load_event((int) $obj->id, $user);
        }
    }
    if ($found['last'] !== null) {
        $found['reportDue'] = dolical_report_due($found['last'], $user) && dolical_can_report($user, $found['last']);
    }

    return $found;
}
