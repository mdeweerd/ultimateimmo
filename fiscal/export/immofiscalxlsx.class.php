<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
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
 * \file        fiscal/export/immofiscalxlsx.class.php
 * \ingroup     ultimateimmo
 * \brief       Minimal spreadsheet writer of the fiscalite
 *              exports (SPECIFICATION.md, part 2): a plain xlsx
 *              through the zip extension of PHP, no library, the
 *              declaration sheet with the justifications, the
 *              pieces sheet with the detail of the computation and
 *              the directory of the biens, the cells of the
 *              amounts carrying a defined name and the computed
 *              cells a formula over the named cells.
 */

/**
 * Minimal xlsx writer of the fiscalite exports.
 *
 * The writer stays dumb: the caller carries the sheets as arrays of
 * rows, a scalar cell reads as inline text or the numeric value of
 * the cell, an array cell carries a formula over the named cells
 * and the optional defined name of the cell itself. The defined
 * names land in the workbook, the full recalculation on load
 * makes every formula read its value at open. The workbook carries
 * no style, the report pages stay the single source of the
 * figures.
 */
class ImmoFiscalXlsx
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
	 * The xml of a formula cell: the formula without its leading
	 * equal sign, the reader of the workbook recalculating every
	 * formula at open through the calcPr of the workbook.
	 *
	 * @param  int    $col     The column index, one based
	 * @param  int    $row     The row index, one based
	 * @param  string $formula The escaped formula, without the leading equal sign
	 * @return string The cell xml
	 */
	private static function formulaCell(int $col, int $row, string $formula): string
	{
		$ref = chr(64 + $col) . $row;
		return '<c r="' . $ref . '"><f>' . $formula . '</f></c>';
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
	 * The safe form of a defined name: the letters, the digits and
	 * the underscores of the raw name, a name starting with a digit
	 * read with the N prefix so it never collides with a cell
	 * reference.
	 *
	 * @param  string $name The raw name
	 * @return string The safe name, empty when nothing remains
	 */
	private static function safeName(string $name): string
	{
		$safe = preg_replace('/[^A-Za-z0-9_]/', '', $name);
		if ($safe === null || $safe === '' || !preg_match('/^[A-Za-z_]/', $safe)) {
			return $safe === null || $safe === '' ? '' : 'N' . $safe;
		}
		return $safe;
	}

	/**
	 * Build the bytes of a workbook: one sheet per entry, the rows
	 * arrays of scalars or of cell descriptors (a formula over the
	 * named cells with f, the value with v and the defined name of
	 * the cell with name). The writer returns an empty string when
	 * the zip extension of PHP is off or the workbook cannot land
	 * on the temporary directory.
	 *
	 * @param  array<int, array{name: string, rows: array<int, array<int, string|int|float|null|array{f?: string, v?: string|int|float|null, name?: string}>>}> $sheets The sheets of the workbook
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
		$definednames = array();
		$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
			. ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
		$index = 0;
		foreach ($sheets as $sheet) {
			$index++;
			// The sheet name keeps its accents: the workbook reads
			// UTF-8, only the characters a sheet name forbids leave
			// and the name closes at the 31 characters of the format.
			$name = trim(str_replace(array('&', '\'', '<', '>', '"', '[', ']', ':', '*', '?', '/', '\\'), '', (string) $sheet['name']));
			$name = mb_substr($name, 0, 31, 'UTF-8');
			if ($name === '') {
				$name = 'Sheet' . $index;
			}
			$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
				. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
			$rowindex = 0;
			/** @var array<int, array<int, string|int|float|null|array{f?: string, v?: string|int|float|null, name?: string}>> $rows */
			$rows = is_array($sheet['rows']) ? $sheet['rows'] : array();
			foreach ($rows as $row) {
				$rowindex++;
				$xml .= '<row r="' . $rowindex . '">';
				$colindex = 0;
				foreach ($row as $value) {
					$colindex++;
					$formula = '';
					$cellname = '';
					$numeric = false;
					$cellvalue = '';
					if (is_array($value)) {
						if (array_key_exists('f', $value) && is_string($value['f']) && $value['f'] !== '') {
							// The formula travels with its equal sign on
							// the caller side for readability, the cell
							// stores it without.
							$formula = self::esc(preg_replace('/^=/', '', $value['f']) ?? '');
						}
						/** @var string|int|float|null $rawvalue */
						$rawvalue = array_key_exists('v', $value) ? $value['v'] : null;
						if (is_int($rawvalue) || is_float($rawvalue)) {
							$numeric = true;
							$cellvalue = (string) $rawvalue;
						} else {
							$cellvalue = self::esc((string) $rawvalue);
						}
						if (array_key_exists('name', $value) && is_string($value['name'])) {
							$cellname = self::safeName($value['name']);
						}
					} elseif (is_int($value) || is_float($value)) {
						$numeric = true;
						$cellvalue = (string) $value;
					} else {
						$cellvalue = self::esc((string) $value);
					}
					if ($formula !== '') {
						$xml .= self::formulaCell($colindex, $rowindex, $formula);
					} else {
						$xml .= self::cell($colindex, $rowindex, $cellvalue, $numeric);
					}
					if ($cellname !== '') {
						// The reference quotes its sheet name: the translated
						// names carry accents the readers accept inside the
						// quotes.
						$definednames[$cellname] = "'" . str_replace("'", "''", $name) . "'!$" . chr(64 + $colindex) . '$' . $rowindex;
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
		$workbook .= '</sheets>';
		if (count($definednames) > 0) {
			$workbook .= '<definedNames>';
			foreach ($definednames as $definedname => $definedref) {
				$workbook .= '<definedName name="' . self::esc($definedname) . '">' . $definedref . '</definedName>';
			}
			$workbook .= '</definedNames>';
		}
		// The full recalculation at open: the formula cells carry no
		// cached value, the reader of the workbook computes them at
		// load so the formulas stay readable and alive.
		$workbook .= '<calcPr calcId="171027" fullCalcOnLoad="1"/>';
		$workbook .= '</workbook>';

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

		$tmpfile = tempnam(sys_get_temp_dir(), 'immofiscalxlsx');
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
