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

-- Fiscal lot of the module (SPECIFICATION.md, IFI and valuation
-- section): the indexes of the valuation records table.

-- BEGIN MODULEBUILDER INDEXES
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_rowid (rowid);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_ref (ref);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_entity (entity);
ALTER TABLE llx_ultimateimmo_immovaluation ADD CONSTRAINT llx_ultimateimmo_immovaluation_fk_user_creat FOREIGN KEY (fk_user_creat) REFERENCES llx_user(rowid);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_status (status);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_fk_property (fk_property);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_valuation_date (valuation_date);
ALTER TABLE llx_ultimateimmo_immovaluation ADD INDEX idx_ultimateimmo_immovaluation_method (method);
-- END MODULEBUILDER INDEXES
