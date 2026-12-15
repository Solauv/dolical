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
-- Time spent logged for a meeting, one line per user : the time follows the meeting, and is never logged twice

CREATE TABLE llx_dolical_event_time(
  rowid           integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity          integer DEFAULT 1 NOT NULL,
  fk_actioncomm   integer NOT NULL,
  fk_user         integer NOT NULL,
  fk_element_time integer NOT NULL,
  event_start     datetime NOT NULL,
  event_duration  integer DEFAULT 0 NOT NULL,
  date_creation   datetime NOT NULL,
  tms             timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
