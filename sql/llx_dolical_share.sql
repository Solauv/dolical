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

-- Agendas shared to people : the agendas of a person, of the members of a group or of a team agenda are seen by a
-- person or by the members of a group, at a level (1 : availabilities, 2 : detail, 3 : detail and planning, from the
-- administration only). A share to a group follows its
-- members of the moment.
-- role : empty for a simple share ; member, lead or planner for the screen of a team (the source is then its group)
-- event_type : empty for every type of event, else the code of the one type (c_actioncomm) the level is for
-- fk_user_owner : empty for a share set by the administration, else the person who opened his own agenda
CREATE TABLE llx_dolical_share(
  rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity        integer DEFAULT 1 NOT NULL,
  source_type   varchar(8) NOT NULL,
  fk_source     integer NOT NULL,
  target_type   varchar(8) NOT NULL,
  fk_target     integer NOT NULL,
  level         smallint NOT NULL,
  event_type    varchar(50) DEFAULT '' NOT NULL,
  role          varchar(8),
  fk_user_owner integer,
  date_creation datetime NOT NULL,
  tms           timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  fk_user_creat integer,
  fk_user_modif integer
) ENGINE=innodb;
