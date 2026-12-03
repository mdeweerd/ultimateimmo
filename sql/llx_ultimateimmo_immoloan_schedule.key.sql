-- Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
--
-- This program is free software; you can redistribute it and/or modify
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
-- along with this program. If not, see <https://www.gnu.org/licenses/>.

-- BEGIN MODULEBUILDER INDEXES
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD INDEX idx_ultimateimmo_immoloan_schedule_rowid (rowid);
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD INDEX idx_ultimateimmo_immoloan_schedule_ref (ref);
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD INDEX idx_ultimateimmo_immoloan_schedule_entity (entity);
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD CONSTRAINT llx_ultimateimmo_immoloan_schedule_fk_user_creat FOREIGN KEY (fk_user_creat) REFERENCES llx_user(rowid);
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD INDEX idx_ultimateimmo_immoloan_schedule_status (status);
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD INDEX idx_ultimateimmo_immoloan_schedule_fk_loan (fk_loan);
-- END MODULEBUILDER INDEXES

-- One line per period of a loan, so the pair (fk_loan, period) is
-- unique: the schedule is a stored table, an import landing twice on
-- the same period of the same loan is an error, not a second line.
ALTER TABLE llx_ultimateimmo_immoloan_schedule ADD UNIQUE INDEX uk_ultimateimmo_immoloan_schedule_loan_period (fk_loan, period);
