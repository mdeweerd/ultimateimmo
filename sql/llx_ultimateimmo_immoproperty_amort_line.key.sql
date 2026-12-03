-- Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
--
-- This program is free software: you can redistribute it and/or
-- modify it under the terms of the GNU General Public License as
-- published by the Free Software Foundation, either version 3 of the
-- License, or (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.
--

-- BEGIN MODULEBUILDER INDEXES
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD INDEX idx_ultimateimmo_immoproperty_amort_line_rowid (rowid);
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD INDEX idx_ultimateimmo_immoproperty_amort_line_ref (ref);
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD INDEX idx_ultimateimmo_immoproperty_amort_line_entity (entity);
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD CONSTRAINT llx_ultimateimmo_immoproperty_amort_line_fk_user_creat FOREIGN KEY (fk_user_creat) REFERENCES llx_user(rowid);
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD INDEX idx_ultimateimmo_immoproperty_amort_line_status (status);
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD INDEX idx_ultimateimmo_immoproperty_amort_line_fk_property_amort (fk_property_amort);
-- END MODULEBUILDER INDEXES

-- One line per year of the engagement of a register, so the pair
-- (fk_property_amort, period_year) is unique: the table is a stored
-- one, an import landing twice on the same year of the same register
-- is an error, not a second line.
ALTER TABLE llx_ultimateimmo_immoproperty_amort_line ADD UNIQUE INDEX uk_ultimateimmo_immoproperty_amort_line_amort_year (fk_property_amort, period_year);
