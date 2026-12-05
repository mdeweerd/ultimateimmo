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

-- The diagnostic occurrences of a property, one row per
-- diagnostic of one type (SPECIFICATION.md, diagnostics
-- section): the file itself lives in
-- llx_ultimateimmo_diagnostic_doc and the occurrences reference it
-- through fk_doc, so one file serves several types, and fk_replaces
-- names the occurrence a newer one replaces.

CREATE TABLE llx_ultimateimmo_diagnostic (
	-- BEGIN MODULEBUILDER FIELDS
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	ref varchar(128) NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_property integer NOT NULL,
	type_code varchar(16) NOT NULL,
	doc_ref varchar(80),
	date_establishment date,
	validity_end date,
	filename varchar(255),
	fk_doc integer,
	fk_replaces integer,
	date_creation datetime NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP NOT NULL,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer,
	import_key varchar(14),
	status integer DEFAULT 1 NOT NULL
	-- END MODULEBUILDER FIELDS
) ENGINE=innodb;
