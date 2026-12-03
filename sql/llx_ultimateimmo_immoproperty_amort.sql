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
-- Fiscal lot of the module (SPECIFICATION.md, Fiscalite section): the
-- amortissement register of a property, one per property, holding
-- the acquisition price net of fees, the land share, the duration of
-- the engagement, the start date, the works integrated in the base
-- with the double-count guard, and the option record.


CREATE TABLE llx_ultimateimmo_immoproperty_amort(
	-- BEGIN MODULEBUILDER FIELDS
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	ref varchar(128) NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	label varchar(255),
	fk_property integer,
	fk_owner integer,
	price_acquisition double(24,8) DEFAULT NULL,
	land_share double(24,8) DEFAULT NULL,
	duration_years integer NOT NULL,
	date_start date NOT NULL,
	integrated_amount double(24,8) DEFAULT NULL,
	double_count_guard smallint DEFAULT 0,
	option_date date,
	note_public text,
	note_private text,
	date_creation datetime NOT NULL,
	tms timestamp NOT NULL default CURRENT_TIMESTAMP,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer,
	import_key varchar(14),
	status integer NOT NULL
	-- END MODULEBUILDER FIELDS
) ENGINE=innodb;
