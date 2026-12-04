<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file        fiscal/export/imofiscalxlsx.class.php
 * \ingroup     ultimateimmo
 * \brief       Minimal spreadsheet writer of the fiscalite
 *              exports (SPECIFICATION.md, part 2): a plain xlsx
 *              through the zip extension of PHP, no library, the
 *              declaration sheet with the justifications and the
 *              pieces sheet with the detail of the computation.
 */

/**
 * Minimal xlsx writer of the fiscalite exports.
 *
 * The writer stays dumb: the caller carries the sheets as arrays
 * of rows of scalars, a string reads as inline text and a number as
 * the numeric value of the cell. The workbook carries no style and
 * no formula, the report pages stay the single source of the
 * figures.
 */
class ImoFiscalXlsx
{
	/**
	 * The xml of a cell: a string reads as inline text, a number as
	 * the numeric value of the cell.
	 *
	 * @param  int    $col     The column index, one based
	 * @param  int    $row     The row index, one based
	 * @param  string $value   The escaped cell value
	 * @param  bool   $numeric True when the cell reads as a number
	 * @return string The cell xml
	 */
	private static function cell(int $col, int $row, string $value, bool $numeric): string
	{
		$ref = chr(64 + $col) . $row;
		if ($numeric) {
			return '<c r="' . $ref . '"><v>' . $value . '</v></c>';
		}
		return '<c r="' . $ref . '" t="inlineStr"><is><t>' . $value . '</t></is></c>';
	}

	/**
	 * Escape a text of the xml of the workbook.
	 *
	 * @param  string $value The raw text
	 * @return string The escaped text
	 */
	private static function esc(string $value): string
	{
		return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Build the bytes of a workbook: one sheet per entry, the rows
	 * arrays of scalars. The writer returns an empty string when
	 * the zip extension of PHP is off or the workbook cannot land
	 * on the temporary directory.
	 *
	 * @param  array<int, array{name: string, rows: array<int, array<int, string|int|float|null>>}> $sheets The sheets of the workbook
	 * @return string The workbook bytes, empty on failure
	 */
	public static function build(array $sheets): string
	{
		if (!class_exists('ZipArchive')) {
			return '';
		}

		$sheetxml = array();
		$overrides = '';
		$sheetrels = '';
		$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
			. ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
		$index = 0;
		foreach ($sheets as $sheet) {
			$index++;
			$name = trim(str_replace(array('&', '\'', '<', '>', '"'), '', (string) $sheet['name']));
			if ($name === '') {
				$name = 'Sheet' . $index;
			}
			$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
				. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
			$rowindex = 0;
			/** @var array<int, array<int, string|int|float|null>> $rows */
			$rows = is_array($sheet['rows']) ? $sheet['rows'] : array();
			foreach ($rows as $row) {
				$rowindex++;
				$xml .= '<row r="' . $rowindex . '">';
				$colindex = 0;
				foreach ($row as $value) {
					$colindex++;
					if (is_int($value) || is_float($value)) {
						$xml .= self::cell($colindex, $rowindex, (string) $value, true);
					} else {
						$xml .= self::cell($colindex, $rowindex, self::esc((string) $value), false);
					}
				}
				$xml .= '</row>';
			}
			$xml .= '</sheetData></worksheet>';
			$sheetxml[] = $xml;
			$workbook .= '<sheet name="' . self::esc($name) . '" sheetId="' . $index . '" r:id="rId' . $index . '"/>';
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . $index . '.xml"'
				. ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$sheetrels .= '<Relationship Id="rId' . $index . '"'
				. ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
				. ' Target="worksheets/sheet' . $index . '.xml"/>';
		}
		$workbook .= '</sheets></workbook>';

		$contenttypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml"'
			. ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. $overrides . '</Types>';

		$rootrels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1"'
			. ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
			. ' Target="xl/workbook.xml"/></Relationships>';

		$workbookrels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. $sheetrels . '</Relationships>';

		$tmpfile = tempnam(sys_get_temp_dir(), 'imofiscalxlsx');
		if ($tmpfile === false) {
			return '';
		}
		$zip = new ZipArchive();
		if ($zip->open($tmpfile, ZipArchive::OVERWRITE) !== true) {
			unlink($tmpfile);
			return '';
		}
		$zip->addFromString('[Content_Types].xml', $contenttypes);
		$zip->addFromString('_rels/.rels', $rootrels);
		$zip->addFromString('xl/workbook.xml', $workbook);
		$zip->addFromString('xl/_rels/workbook.xml.rels', $workbookrels);
		foreach ($sheetxml as $i => $xml) {
			$zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $xml);
		}
		$zip->close();

		$bytes = (string) file_get_contents($tmpfile);
		unlink($tmpfile);
		return $bytes;
	}
}
