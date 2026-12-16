-- Copyright (C) 2026 EVARISK
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- Interventions : the blocks a service line of a proposal is planned in. One block per unit of quantity, until it is cut
-- in several ones. A line has no row for a unit nobody placed nor cut yet. fk_actioncomm is the native event of the
-- block ; without it, or once that event is deleted, the block is to place. kept is not 0 when that event was in the
-- calendar before the block : it stays in it when the block leaves it (DOLICAL_INTERVENTION_KEPT tells what it got)
CREATE TABLE llx_dolical_intervention(
  rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity        integer DEFAULT 1 NOT NULL,
  fk_propal     integer NOT NULL,
  fk_propaldet  integer NOT NULL,
  unit          integer DEFAULT 1 NOT NULL,
  duration      integer NOT NULL,
  fk_actioncomm integer,
  kept          smallint DEFAULT 0 NOT NULL,
  date_creation datetime NOT NULL,
  tms           timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer
) ENGINE=innodb;
