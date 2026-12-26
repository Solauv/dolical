<?php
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
 * \file    core/triggers/interface_99_modDoliCal_DoliCalTriggers.class.php
 * \ingroup dolical
 * \brief   The interventions follow the service lines they come from : a line deleted, or whose quantity goes down, takes
 *          out of the calendar the blocks it does not ask for any more.
 */

require_once DOL_DOCUMENT_ROOT . '/core/triggers/dolibarrtriggers.class.php';

/**
 * Class of triggers for module DoliCal
 */
class InterfaceDoliCalTriggers extends DolibarrTriggers
{
    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        parent::__construct($db);

        $this->family      = 'Eoxia';
        $this->description = 'DoliCal triggers';
        $this->version     = self::VERSIONS['prod'];
        $this->picto       = 'dolical_color@dolical';
    }

    /**
     * Function called when a Dolibarr business event is done
     *
     * @param  string       $action Event action code
     * @param  CommonObject $object Object
     * @param  User         $user   User that does the action
     * @param  Translate    $langs  Langs
     * @param  Conf         $conf   Conf
     * @return int                  0 : nothing to tell, the business event goes on whatever happens here
     */
    public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf): int
    {
        // The agendas shared to a person or a group that is deleted are no longer shared, and nobody replaces or is replaced by it
        if (isModEnabled('dolical') && in_array($action, ['USER_DELETE', 'USERGROUP_DELETE'], true) && (int) $object->id > 0) {
            require_once __DIR__ . '/../../lib/dolical.lib.php';
            dolical_share_delete_party($action === 'USER_DELETE' ? 'user' : 'group', (int) $object->id);
            dolical_substitute_delete_party($action === 'USER_DELETE' ? 'user' : 'group', (int) $object->id);
            return 0;
        }

        // The time of a meeting follows it, whoever changes it : the calendar, a phone, the native card
        if (isModEnabled('dolical') && isModEnabled('project') && in_array($action, ['ACTION_MODIFY', 'ACTION_DELETE'], true) && (int) $object->id > 0) {
            require_once __DIR__ . '/../../lib/dolical_time.lib.php';
            if ($action === 'ACTION_DELETE') {
                dolical_time_forget((int) $object->id, $user);
            } else {
                dolical_time_follow($object, $user);
            }
            return 0;
        }

        if (!isModEnabled('dolical') || !in_array($action, ['LINEPROPAL_DELETE', 'LINEPROPAL_MODIFY', 'PROPAL_DELETE'], true)) {
            return 0;
        }

        require_once __DIR__ . '/../../lib/dolical_intervention.lib.php';
        if ((int) $object->id <= 0) {
            return 0;
        }

        switch ($action) {
            case 'LINEPROPAL_DELETE':
                dolical_intervention_forget('i.fk_propaldet = ' . ((int) $object->id), $user);
                break;
            case 'LINEPROPAL_MODIFY':
                dolical_intervention_forget('i.fk_propaldet = ' . ((int) $object->id) . ' AND i.unit > ' . dolical_intervention_units((float) $object->qty), $user);
                break;
            case 'PROPAL_DELETE':
                dolical_intervention_forget('i.fk_propal = ' . ((int) $object->id), $user);
                break;
        }

        return 0;
    }
}
