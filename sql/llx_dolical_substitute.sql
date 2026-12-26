-- Copyright (C) 2026 Solauv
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

-- Substitutes : a person (fk_user, always a person) is replaced in the agendas by a person or by the members of a group,
-- from date_start to date_end (each one optional : none is no limit, both none is permanent), the days included. What
-- the substitute gets is decided in lib/dolical_access.lib.php (#197).
-- fk_user_owner : empty for a substitute set by the administration, else the person himself (the only one he can set)
CREATE TABLE llx_dolical_substitute(
  rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity        integer DEFAULT 1 NOT NULL,
  fk_user       integer NOT NULL,
  target_type   varchar(8) NOT NULL,
  fk_target     integer NOT NULL,
  date_start    date,
  date_end      date,
  fk_user_owner integer,
  date_creation datetime NOT NULL,
  tms           timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;
