-- Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
--
-- This program is free software; you can redistribute it and/or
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
-- along with this program. If not, see https://www.gnu.org/licenses/.
--
-- Fiscal lot of the module (SPECIFICATION.md, Fiscalite section):
-- the indexes of the annual platform statement table.

-- BEGIN MODULEBUILDER INDEXES
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_rowid (rowid);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_ref (ref);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_entity (entity);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD CONSTRAINT llx_ultimateimmo_immomeuble_statement_fk_user_creat FOREIGN KEY (fk_user_creat) REFERENCES llx_user(rowid);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_status (status);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_fk_rent (fk_rent);
ALTER TABLE llx_ultimateimmo_immomeuble_statement ADD INDEX idx_ultimateimmo_immomeuble_statement_statement_year (statement_year);
-- END MODULEBUILDER INDEXES
