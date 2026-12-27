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
 * \file    class/dolicalcaldavbackend.class.php
 * \ingroup dolical
 * \brief   Agendas of DoliCal for the CalDAV server of SabreDAV : the agenda of the person, and the ones of the
 *          colleagues he chose among the agendas he sees (the right to read the events of everyone, or an agenda shared
 *          to him), written where he plans as in the calendar, else read only. What the phone gets of each event is what
 *          the calendar shows him : in full, a busy slot, or nothing.
 *          Each agenda has its list of reminders beside it (VTODO), with the same rights. Every object is a native
 *          event. The id of an agenda is the id of its person, the one of a list of reminders its opposite. The team
 *          agendas he chose come after them, with the rights of the agendas of the colleagues and no list of
 *          reminders : their id is team-<id of the team agenda>.
 */

require_once __DIR__ . '/../lib/dolical_caldav.lib.php';

/**
 * Class DoliCalCalDavBackend
 */
class DoliCalCalDavBackend extends \Sabre\CalDAV\Backend\AbstractBackend
{
    /**
     * @var User Person synchronizing.
     */
    private $user;

    /**
     * @var array Objects of each agenda, built once per request : the tag of the agenda, its list and its objects
     *            all read the same build.
     */
    private $cache = [];

    /**
     * Constructor
     *
     * @param User $user Person synchronizing, authenticated
     */
    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * Agendas of a person
     *
     * @param  string $principalUri Principal, principals/<login>
     * @return array
     */
    public function getCalendarsForUser($principalUri)
    {
        global $db, $langs;

        if ($principalUri !== 'principals/' . $this->user->login) {
            return [];
        }

        $calendars = [];
        $people    = dolical_caldav_calendar_users($this->user);
        foreach ($people as $order => $userId) {
            $owner = new User($db);
            if ($owner->fetch($userId) <= 0) {
                continue;
            }
            $mine        = $userId === (int) $this->user->id;
            $color       = strtoupper(dolical_user_color($userId, (string) $owner->color)) . 'FF';
            // The reminders of the person, in their own list : the reminders application of the phone finds it and
            // makes none of its own, refused here. The ones of the colleagues only when asked for
            if (dolical_caldav_reminders_listed($this->user, $userId)) {
                $calendars[] = [
                    'id'                                                                 => -$userId,
                    'uri'                                                                => $mine ? 'reminders' : 'reminders-' . $userId,
                    'principaluri'                                                       => $principalUri,
                    '{DAV:}displayname'                                                  => $langs->transnoentities('DoliCalCalDavRemindersOf', $owner->getFullName($langs)),
                    '{http://apple.com/ns/ical/}calendar-color'                          => $color,
                    '{http://apple.com/ns/ical/}calendar-order'                          => count($people) + count(dolical_caldav_calendar_teams($this->user)) + $order + 1,
                    '{' . \Sabre\CalDAV\Plugin::NS_CALENDARSERVER . '}getctag'           => $this->ctag(-$userId),
                    '{' . \Sabre\CalDAV\Plugin::NS_CALDAV . '}supported-calendar-component-set' => new \Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet(['VTODO']),
                    '{http://sabredav.org/ns}read-only'                                  => !dolical_caldav_may_create($this->user, $userId, DOLICAL_TODO_TYPE),
                ];
            }
            $calendars[] = [
                'id'                                                                 => $userId,
                'uri'                                                                => $mine ? 'agenda' : 'agenda-' . $userId,
                'principaluri'                                                       => $principalUri,
                '{DAV:}displayname'                                                  => $langs->transnoentities('DoliCalCalDavCalendarOf', $owner->getFullName($langs)),
                '{http://apple.com/ns/ical/}calendar-color'                          => $color,
                '{http://apple.com/ns/ical/}calendar-order'                          => $order + 1,
                '{' . \Sabre\CalDAV\Plugin::NS_CALENDARSERVER . '}getctag'           => $this->ctag($userId),
                '{' . \Sabre\CalDAV\Plugin::NS_CALDAV . '}supported-calendar-component-set' => new \Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet(['VEVENT']),
                '{' . \Sabre\CalDAV\Plugin::NS_CALDAV . '}calendar-timezone'         => null,
                '{http://sabredav.org/ns}read-only'                                  => !dolical_caldav_writable($this->user, $userId),
            ];
        }

        // The team agendas chosen, after the agendas of the people : events only, no list of reminders
        $rows = dolical_team_agenda_rows();
        foreach (dolical_caldav_calendar_teams($this->user) as $order => $agendaId) {
            $key         = dolical_agenda_key($agendaId);
            $calendars[] = [
                'id'                                                                 => 'team-' . $agendaId,
                'uri'                                                                => 'team-' . $agendaId,
                'principaluri'                                                       => $principalUri,
                '{DAV:}displayname'                                                  => $rows[$agendaId]['label'],
                '{http://apple.com/ns/ical/}calendar-color'                          => strtoupper(dolical_user_color($key, $rows[$agendaId]['color'])) . 'FF',
                '{http://apple.com/ns/ical/}calendar-order'                          => count($people) + $order + 1,
                '{' . \Sabre\CalDAV\Plugin::NS_CALENDARSERVER . '}getctag'           => $this->ctag('team-' . $agendaId),
                '{' . \Sabre\CalDAV\Plugin::NS_CALDAV . '}supported-calendar-component-set' => new \Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet(['VEVENT']),
                '{http://sabredav.org/ns}read-only'                                  => !dolical_caldav_writable($this->user, $key),
            ];
        }

        return array_map(function ($calendar) {
            return array_filter($calendar, function ($value) {
                return $value !== null;
            });
        }, $calendars);
    }

    /**
     * Team agenda an agenda of the phone stands for
     *
     * @param  mixed $calendarId Agenda : team-<id> for a team agenda
     * @return int               Id of the team agenda, 0 for the agenda or the reminders of a person
     */
    private function teamOf($calendarId): int
    {
        return is_string($calendarId) && preg_match('/^team-(\d+)$/', $calendarId, $matches) ? (int) $matches[1] : 0;
    }

    /**
     * Key of the agenda among the agendas of DoliCal : the person, or the opposite of the id of the team agenda
     *
     * @param  mixed $calendarId Agenda of the phone
     * @return int
     */
    private function agendaKey($calendarId): int
    {
        $teamId = $this->teamOf($calendarId);

        return $teamId > 0 ? dolical_agenda_key($teamId) : abs((int) $calendarId);
    }

    /**
     * Objects of an agenda or of a list of reminders, built once per request
     *
     * @param  int|string $calendarId Person whose agenda it is, the opposite for his reminders, team-<id> for a team
     *                                agenda
     * @return array                  [uri => object]
     */
    private function objects($calendarId): array
    {
        $teamId = $this->teamOf($calendarId);
        if ($teamId > 0) {
            if (!in_array($teamId, dolical_caldav_calendar_teams($this->user), true)) {
                return [];
            }
            if (!isset($this->cache[$calendarId])) {
                $this->cache[$calendarId] = dolical_caldav_objects($this->user, dolical_agenda_key($teamId));
            }

            return $this->cache[$calendarId];
        }

        $calendarId = (int) $calendarId;
        if (!in_array(abs($calendarId), dolical_caldav_calendar_users($this->user), true)) {
            return [];
        }
        // The list of reminders of a colleague, not asked for : nothing, even by its direct address
        if ($calendarId < 0 && !dolical_caldav_reminders_listed($this->user, -$calendarId)) {
            return [];
        }
        if (!isset($this->cache[$calendarId])) {
            $this->cache[$calendarId] = $calendarId < 0 ? dolical_caldav_todo_objects($this->user, -$calendarId) : dolical_caldav_objects($this->user, $calendarId);
        }

        return $this->cache[$calendarId];
    }

    /**
     * Tag of an agenda : changes as soon as one of its objects does, or is served under another name
     *
     * @param  int    $calendarId Agenda
     * @return string
     */
    private function ctag($calendarId): string
    {
        $objects = $this->objects($calendarId);
        // What the shares give on another agenda is part of the tag : a level, a type or the right to plan that changes
        // is noticed, even when no event did. Nothing is added without a share, the tag stays the one of the events
        $access = $this->isMine($calendarId) ? '' : dolical_caldav_access_tag($this->user, $this->agendaKey($calendarId));

        return md5(implode(',', array_keys($objects)) . '|' . implode(',', array_column($objects, 'etag')) . ($access !== '' ? '|' . $access : ''));
    }

    /**
     * The agendas are the ones of the people : none is made from a phone
     *
     * @param  string $principalUri Principal
     * @param  string $calendarUri  Name of the agenda
     * @param  array  $properties   Properties
     * @return void
     * @throws \Sabre\DAV\Exception\Forbidden
     */
    public function createCalendar($principalUri, $calendarUri, array $properties)
    {
        throw new \Sabre\DAV\Exception\Forbidden('The agendas follow the people of Dolibarr');
    }

    /**
     * Name and color set on the phone : accepted, kept on the phone only
     *
     * @param  mixed                 $calendarId Agenda
     * @param  \Sabre\DAV\PropPatch $propPatch  Changes
     * @return void
     */
    public function updateCalendar($calendarId, \Sabre\DAV\PropPatch $propPatch)
    {
        $propPatch->handleRemaining(function () {
            return true;
        });
    }

    /**
     * The agendas are the ones of the people : none is deleted from a phone
     *
     * @param  mixed $calendarId Agenda
     * @return void
     * @throws \Sabre\DAV\Exception\Forbidden
     */
    public function deleteCalendar($calendarId)
    {
        throw new \Sabre\DAV\Exception\Forbidden('The agendas follow the people of Dolibarr');
    }

    /**
     * Objects of an agenda, their data included
     *
     * @param  mixed $calendarId Agenda
     * @return array
     */
    public function getCalendarObjects($calendarId)
    {
        return array_values($this->objects($calendarId));
    }

    /**
     * One object of an agenda
     *
     * @param  mixed  $calendarId Agenda
     * @param  string $objectUri  File name
     * @return array|null
     */
    public function getCalendarObject($calendarId, $objectUri)
    {
        return $this->objects($calendarId)[$objectUri] ?? null;
    }

    /**
     * Event of the agenda of the person behind a file name, loaded
     *
     * @param  mixed  $calendarId Agenda
     * @param  string $objectUri  File name
     * @return array              [ActionComm, served data]
     * @throws \Sabre\DAV\Exception\NotFound
     */
    private function load($calendarId, $objectUri): array
    {
        global $db;

        $object = $this->getCalendarObject($calendarId, $objectUri);
        $event  = new ActionComm($db);
        if ($object === null || $event->fetch((int) $object['event']) <= 0) {
            throw new \Sabre\DAV\Exception\NotFound('No such event');
        }
        // A busy slot of an agenda seen as availabilities : no write goes through it
        if (!empty($object['masked'])) {
            throw new \Sabre\DAV\Exception\Forbidden('A busy slot is neither changed nor deleted');
        }
        // An event of a team agenda has no owner, whatever ActionComm::fetch() guessed
        dolical_event_load_agenda($event);

        return [$event, $object['calendardata']];
    }

    /**
     * The agenda of the person and his list of reminders take changes, and the ones of the colleagues and the team
     * agendas he gets when he may change the events of everyone
     *
     * @param  mixed $calendarId Agenda, or list of reminders
     * @return User              Person whose agenda it is ; the person synchronizing for a team agenda
     * @throws \Sabre\DAV\Exception\Forbidden
     */
    private function checkWritable($calendarId): User
    {
        global $db;

        $teamId = $this->teamOf($calendarId);
        if ($teamId > 0) {
            if (!in_array($teamId, dolical_caldav_calendar_teams($this->user), true) || !dolical_caldav_writable($this->user, dolical_agenda_key($teamId))) {
                throw new \Sabre\DAV\Exception\Forbidden('This agenda is read only');
            }

            return $this->user;
        }

        $ownerId = abs((int) $calendarId);
        $listed  = (int) $calendarId < 0 ? dolical_caldav_reminders_listed($this->user, $ownerId) : in_array($ownerId, dolical_caldav_calendar_users($this->user), true);
        // A list of reminders takes the events of the type of the reminders : planned for that type, where a share
        // limits the agenda to some types
        $writable = (int) $calendarId < 0 ? dolical_caldav_may_create($this->user, $ownerId, DOLICAL_TODO_TYPE) : dolical_caldav_writable($this->user, $ownerId);
        if (!$listed || !$writable) {
            throw new \Sabre\DAV\Exception\Forbidden('This agenda is read only');
        }
        if ($ownerId === (int) $this->user->id) {
            return $this->user;
        }
        $owner = new User($db);
        if ($owner->fetch($ownerId) <= 0) {
            throw new \Sabre\DAV\Exception\Forbidden('This agenda is read only');
        }

        return $owner;
    }

    /**
     * Whether an agenda, or a list of reminders, is the one of the person synchronizing
     *
     * @param  mixed $calendarId Agenda, or list of reminders
     * @return bool
     */
    private function isMine($calendarId): bool
    {
        return $this->teamOf($calendarId) === 0 && abs((int) $calendarId) === (int) $this->user->id;
    }

    /**
     * Object an event is served as in an agenda
     *
     * @param  mixed  $calendarId Agenda
     * @param  int    $eventId    Event
     * @return string             iCalendar object, empty when the agenda does not show it
     */
    private function servedData($calendarId, int $eventId): string
    {
        foreach ($this->objects($calendarId) as $object) {
            if ((int) $object['event'] === $eventId) {
                return (string) $object['calendardata'];
            }
        }

        return '';
    }

    /**
     * Whether an identifier is the one of a busy slot of an agenda seen as availabilities, in one of the agendas of the
     * person : a copy of the slot is no event to write, it would be given the identifier of an event he does not see
     *
     * @param  string $uid Identifier given by the phone
     * @return bool
     */
    private function isSlotUid(string $uid): bool
    {
        if ($uid === '' || dolical_access_all($this->user, 'read')) {
            return false;
        }
        $calendars = array_merge(dolical_caldav_calendar_users($this->user), array_map(function ($id) {
            return 'team-' . $id;
        }, dolical_caldav_calendar_teams($this->user)));
        foreach ($calendars as $calendarId) {
            foreach ($this->objects($calendarId) as $object) {
                if (!empty($object['masked']) && preg_match('/^UID:(.*?)\r?$/m', (string) $object['calendardata'], $matches) && trim($matches[1]) === $uid) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Event created on the phone
     *
     * @param  mixed  $calendarId   Agenda
     * @param  string $objectUri    File name
     * @param  string $calendarData iCalendar object
     * @return null                 No tag : the phone reads the event back as Dolibarr stored it
     * @throws \Sabre\DAV\Exception
     */
    public function createCalendarObject($calendarId, $objectUri, $calendarData)
    {
        global $db;

        $owner = $this->checkWritable($calendarId);
        $mine  = $this->isMine($calendarId);
        if (!dolical_can_create($this->user)) {
            throw new \Sabre\DAV\Exception\Forbidden('Not allowed to create events');
        }
        // dolical-<id>.ics names the events made in Dolibarr, and a "|" would cut the reference stored in ref_ext
        $reserved = (bool) preg_match('/^dolical-\d+\.ics$/', (string) $objectUri);
        if (preg_match('/[|\x00-\x1F\x7F]/', (string) $objectUri) || ($reserved && (int) $calendarId < 0)) {
            throw new \Sabre\DAV\Exception\Forbidden('Reserved file name');
        }
        if ((int) $calendarId < 0) {
            // A reminder : an event of the type of the reminders in the list of the person. In the list of a colleague,
            // the alert of the phone is not his : none is set for him
            $read = dolical_caldav_read_todo($calendarData);
            if (!$mine) {
                $read['alarm'] = null;
            }
            $event          = new ActionComm($db);
            $event->ref_ext = dol_trunc('dav:' . $objectUri . '|' . $read['uid'], 255, 'right', 'UTF-8', 1);
            if (dolical_caldav_save_todo($event, $read, null, $owner, $this->user) <= 0) {
                throw new \Sabre\DAV\Exception('The reminder could not be saved');
            }
            $this->cache = [];

            return null;
        }

        $read = dolical_caldav_read($calendarData, (string) $this->user->email);
        // The person of this agenda, or the team agenda (negative key)
        $teamId   = $this->teamOf($calendarId);
        $agendaId = $teamId > 0 ? dolical_agenda_key($teamId) : (int) $owner->id;
        // In the agenda of someone else the event is written with the type the server gives it : planned there for that
        // type, where a share limits the agenda to some types
        if (!dolical_caldav_may_create($this->user, $agendaId, dolical_caldav_type())) {
            throw new \Sabre\DAV\Exception\Forbidden('This agenda is not planned for this type of event');
        }
        if ($this->isSlotUid($read['uid'])) {
            throw new \Sabre\DAV\Exception\Forbidden('A busy slot is not copied');
        }
        // An event Dolibarr has already, under the identifier the phone gave it : moved from another agenda of the
        // phone, which removes it there next. The person of this agenda takes part in it instead of a copy, the
        // documents, links and report stay with it
        $known = dolical_caldav_known_event($this->user, $read['uid']);
        $name  = $known !== null ? dolical_caldav_uri((int) $known->id, (string) $known->ref_ext) : '';
        // The name of an event made in Dolibarr comes back with that event only : moved from another agenda as it is
        if ($reserved && $objectUri !== $name) {
            throw new \Sabre\DAV\Exception\Forbidden('Reserved file name');
        }
        if ($known !== null) {
            // Put in the agenda of someone else : planned there for the type of the event
            if (!dolical_caldav_may_create($this->user, $agendaId, (string) $known->type_code)) {
                throw new \Sabre\DAV\Exception\Forbidden('This agenda is not planned for this type of event');
            }
            if (dolical_caldav_join($this->user, $known, $agendaId) <= 0) {
                throw new \Sabre\DAV\Exception('The event could not be saved');
            }
            dolical_caldav_remember_move($this->user, (int) $known->id, $agendaId);
            // The phone reads the event back under the name it gave it, or it takes it out of the agenda : the one
            // of the event in Dolibarr when it gave another one (a new name for a move, or the copy that another
            // calendar of the phone had from an invitation or from a file imported)
            dolical_caldav_set_name($this->user, $agendaId, (int) $known->id, $objectUri === $name ? '' : (string) $objectUri);
            $this->cache = [];
            // What the phone changed on the way (time, title...), against the event as this agenda now shows it
            $served = $this->servedData($calendarId, (int) $known->id);
            $event  = new ActionComm($db);
            if ($served !== '' && $event->fetch((int) $known->id) > 0) {
                dolical_event_load_agenda($event);
                if (dolical_caldav_update($this->user, $event, $served, $read, $mine) <= 0) {
                    throw new \Sabre\DAV\Exception('The event could not be saved');
                }
            }
            $this->cache = [];

            return null;
        }

        // In the agenda of a colleague, the alarm of the phone is not his : none is set for him
        if (!$mine) {
            $read['alarm'] = null;
        }
        if (dolical_caldav_create($this->user, $objectUri, $read, $owner, 0, null, $teamId) <= 0) {
            throw new \Sabre\DAV\Exception('The event could not be saved');
        }
        $this->cache = [];

        return null;
    }

    /**
     * Event changed on the phone : moved, renamed, answered, its alarm changed
     *
     * @param  mixed  $calendarId   Agenda
     * @param  string $objectUri    File name
     * @param  string $calendarData iCalendar object
     * @return null                 No tag : the phone reads the event back as Dolibarr stored it
     * @throws \Sabre\DAV\Exception
     */
    public function updateCalendarObject($calendarId, $objectUri, $calendarData)
    {
        $owner            = $this->checkWritable($calendarId);
        $mine             = $this->isMine($calendarId);
        [$event, $served] = $this->load($calendarId, $objectUri);
        if ((int) $calendarId < 0) {
            // A reminder ticked, renamed, given a due date : only what the phone changed
            if (!dolical_can_edit_event($this->user, $event)) {
                throw new \Sabre\DAV\Exception\Forbidden('Not allowed to change this reminder');
            }
            $read   = dolical_caldav_read_todo($calendarData);
            $before = dolical_caldav_read_todo($served);
            if (!$mine) {
                // The alert of a colleague stays his, moved with the due date
                $read['alarm'] = $before['alarm'];
            }
            if (dolical_caldav_save_todo($event, $read, $before, $owner, $this->user) <= 0) {
                throw new \Sabre\DAV\Exception('The reminder could not be saved');
            }
            $this->cache = [];

            return null;
        }
        $read = dolical_caldav_read($calendarData, (string) $this->user->email);
        // The title, the dates... of an event he may not change : refused as a whole (his answer too), the phone says
        // so instead of losing the change at the next synchronization
        if (dolical_caldav_forbidden_change($this->user, $event, $served, $read)) {
            throw new \Sabre\DAV\Exception\Forbidden('Not allowed to change this event, only to answer it');
        }
        if (dolical_caldav_update($this->user, $event, $served, $read, $mine) <= 0) {
            throw new \Sabre\DAV\Exception('The event could not be saved');
        }
        $this->cache = [];

        return null;
    }

    /**
     * Event removed from the phone
     *
     * @param  mixed  $calendarId Agenda
     * @param  string $objectUri  File name
     * @return void
     * @throws \Sabre\DAV\Exception
     */
    public function deleteCalendarObject($calendarId, $objectUri)
    {
        $this->checkWritable($calendarId);
        [$event] = $this->load($calendarId, $objectUri);

        // Put in another agenda just before : the phone moved it, the person (or the team agenda) of this agenda only
        // leaves it
        $leaverId = $this->agendaKey($calendarId);
        $isAgenda = $this->teamOf($calendarId) > 0 || (int) $calendarId > 0;
        $movedTo  = $isAgenda ? dolical_caldav_moved_to($this->user, (int) $event->id) : 0;
        if ($movedTo !== 0 && $movedTo !== $leaverId) {
            if (dolical_caldav_leave($this->user, $event, $leaverId, $movedTo) <= 0) {
                throw new \Sabre\DAV\Exception('The event could not be moved');
            }
            dolical_caldav_remember_move($this->user, (int) $event->id, 0);
            dolical_caldav_set_name($this->user, $leaverId, (int) $event->id, '');
            $this->cache = [];

            return;
        }

        // In the agenda of a colleague, deleted by whoever may, as in the calendar : nobody answers in his place
        if (!$this->isMine($calendarId) && !dolical_can_delete_event($this->user, $event)) {
            throw new \Sabre\DAV\Exception\Forbidden('Not allowed to delete this event');
        }
        if (!dolical_caldav_delete($this->user, $event, $this->isMine($calendarId))) {
            throw new \Sabre\DAV\Exception('The event could not be deleted');
        }
        if ($isAgenda) {
            dolical_caldav_set_name($this->user, $leaverId, (int) $event->id, '');
        }
        $this->cache = [];
    }
}
