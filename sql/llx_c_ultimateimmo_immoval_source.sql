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
-- section): the external valuation source registry, the dictionary
-- the property card reads to show the sources usable for the
-- country of the property. The family is open_data, estimate or
-- listings, the countries are comma separated ISO codes, the URL
-- builder carries the {address}, {postcode} and {city} placeholders.

CREATE TABLE llx_c_ultimateimmo_immoval_source (
   rowid integer NOT NULL AUTO_INCREMENT PRIMARY KEY,
   code varchar(50) NOT NULL,
   entity integer DEFAULT 1 NOT NULL,
   label varchar(200) NOT NULL DEFAULT '',
   family varchar(30) NOT NULL DEFAULT '',
   countries varchar(255) NOT NULL DEFAULT '',
   url_builder varchar(500) NOT NULL DEFAULT '',
   active tinyint(4) DEFAULT 1 NOT NULL,
   position integer DEFAULT 0 NOT NULL
) ENGINE=InnoDB;
