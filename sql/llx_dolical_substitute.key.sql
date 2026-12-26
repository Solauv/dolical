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

-- The substitutes of a person or of a group are read at each request ; a null date or owner is not compared by the unique
-- key (the code checks before writing). Run each time the module is enabled : the errors of a key already there are
-- ignored by Dolibarr
ALTER TABLE llx_dolical_substitute ADD UNIQUE INDEX uk_dolical_substitute (entity, fk_user, target_type, fk_target, date_start, date_end, fk_user_owner);
ALTER TABLE llx_dolical_substitute ADD INDEX idx_dolical_substitute_target (entity, target_type, fk_target);
