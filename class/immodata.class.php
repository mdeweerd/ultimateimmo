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
 * \file        class/immodata.class.php
 * \ingroup     ultimateimmo
 * \brief       Data transfer of the module (SPECIFICATION.md): the
 *              export of every record of the module into a JSON
 *              file and the import that replaces the module data of
 *              the target environment with the content of a file, so
 *              a test case reproduces on another instance and the
 *              data of one environment transfers to another. The
 *              anonymized export blanks the personal columns of the
 *              rows, the references, the amounts, the dates and the
 *              categories stay, so the declarations of an anonymized
 *              file read exactly like the ones of the source.
 */

/**
 * Data transfer of the module.
 *
 * The transfer never invents nor repairs anything: the export reads
 * the rows as they are stored, the import writes them back with
 * their rowids, so the references between the records survive the
 * transfer. The import replaces every row of the covered tables, so
 * the target environment must be dedicated to it; the caller owns
 * the transaction around the call, a failure rolls back to the data
 * of before. The entity column of every restored row reads the
 * entity of the target environment, so the data opens there
 * whatever the entity id of the source was.
 */
class ImmoData
{
	/**
	 * The format marker of the export files, the import refuses
	 * every file that does not carry it.
	 */
	public const FORMAT = 'ultimateimmo-data-1';

	/**
	 * The covered tables in the write order of the import, the
	 * parents before the children, without the table prefix. The
	 * dictionaries come first: the records reference them by rowid.
	 */
	public const TABLES = array(
		'c_ultimateimmo_builtdate',
		'c_ultimateimmo_diagnostic',
		'c_ultimateimmo_immocompteur_type',
		'c_ultimateimmo_immoproperty_type',
		'c_ultimateimmo_immoreceipt_status',
		'c_ultimateimmo_immorent_type',
		'c_ultimateimmo_immoval_source',
		'c_ultimateimmo_juridique',
		'c_ultimateimmo_owner_fiscal_class',
		'c_ultimateimmo_target',
		'ultimateimmo_immoowner_type',
		'ultimateimmo_immoowner_type_extrafields',
		'ultimateimmo_immoowner',
		'ultimateimmo_immoowner_extrafields',
		'ultimateimmo_immorenter_type',
		'ultimateimmo_immorenter_type_extrafields',
		'ultimateimmo_immorenter',
		'ultimateimmo_immorenter_extrafields',
		'ultimateimmo_building',
		'ultimateimmo_building_extrafields',
		'ultimateimmo_immoproperty',
		'ultimateimmo_immoproperty_extrafields',
		'ultimateimmo_immocoprolot',
		'ultimateimmo_immocompteur',
		'ultimateimmo_immocompteur_extrafields',
		'ultimateimmo_immocompteur_cost',
		'ultimateimmo_immoindice',
		'ultimateimmo_immospreadzone',
		'ultimateimmo_immospreadzone_extrafields',
		'ultimateimmo_immorent',
		'ultimateimmo_immorent_extrafields',
		'ultimateimmo_immoreceipt',
		'ultimateimmo_immoreceipt_extrafields',
		'ultimateimmo_immopayment',
		'ultimateimmo_immopayment_extrafields',
		'ultimateimmo_payment_receipt',
		'ultimateimmo_immocost_type',
		'ultimateimmo_immocost_type_extrafields',
		'ultimateimmo_immocost',
		'ultimateimmo_immocost_extrafields',
		'ultimateimmo_immocost_detail',
		'ultimateimmo_immoloan',
		'ultimateimmo_immoloan_schedule',
		'ultimateimmo_immoproperty_amort',
		'ultimateimmo_immoproperty_amort_line',
		'ultimateimmo_immoproperty_transfer',
		'ultimateimmo_immosyndiccall',
		'ultimateimmo_immosyndiccall_line',
		'ultimateimmo_immomeuble_statement',
		'ultimateimmo_immomeuble_statement_line',
		'ultimateimmo_immoscpi',
		'ultimateimmo_immoscpi_ifu',
		'ultimateimmo_immoscpi_cession',
		'ultimateimmo_diagnostic',
		'ultimateimmo_immovaluation',
		'ultimateimmo_immoifi'
	);

	/**
	 * The personal columns the anonymized export blanks wherever
	 * they sit, the fiscal reading of the rows never touches them.
	 */
	private const ANON_EMPTY = array(
		'firstname',
		'societe',
		'address',
		'zip',
		'town',
		'email',
		'phone',
		'phone_mobile',
		'photo',
		'check_transmitter',
		'chequebank',
		'note_public',
		'note_private'
	);

	/**
	 * The personal columns the anonymized export nulls wherever
	 * they sit.
	 */
	private const ANON_NULL = array('birth');

	/**
	 * The anonymized form of a row: the personal columns blank, the
	 * family name a stable pseudonym of the record (the record keeps
	 * one name across the exports, the links between the rows stay
	 * intact because they read the rowids), everything else stays.
	 *
	 * @param  array<string, mixed> $row     The exported row, the columns keyed by name
	 * @param  int                  $pseudoid The identifier the pseudonym builds on (the rowid, the fk_object of an extrafields row)
	 * @return array<string, mixed>           The anonymized row
	 */
	public static function anonymizeRow(array $row, int $pseudoid): array
	{
		foreach (self::ANON_EMPTY as $column) {
			if (array_key_exists($column, $row)) {
				$row[$column] = '';
			}
		}
		foreach (self::ANON_NULL as $column) {
			if (array_key_exists($column, $row)) {
				$row[$column] = null;
			}
		}
		if (array_key_exists('lastname', $row)) {
			$row['lastname'] = 'Anonyme-' . $pseudoid;
		}
		return $row;
	}

	/**
	 * The export of every covered table: the rows as they are
	 * stored, ordered by rowid so the file reads deterministically
	 * (an extrafields table orders by nothing, its key is the object
	 * it hangs on), the personal columns blank when the export
	 * anonymizes.
	 *
	 * @param  DoliDB $db        The database handler of the source
	 * @param  int    $entity    The entity the export records
	 * @param  bool   $anonymize True when the personal columns blank
	 * @return array{format: string, generated: string, anonymized: bool, entity: int, tables: array<int, array{name: string, rows: array<int, array<string, string|null>>}>} The export data
	 */
	public static function exportData(DoliDB $db, int $entity, bool $anonymize): array
	{
		$tables = array();
		foreach (self::TABLES as $table) {
			$sql = "SELECT * FROM " . MAIN_DB_PREFIX . $table;
			if (substr($table, -12) !== '_extrafields') {
				$sql .= " ORDER BY rowid";
			}
			$rows = array();
			$resql = $db->query($sql);
			if ($resql) {
				while ($obj = $db->fetch_object($resql)) {
					/** @var array<string, mixed> $row */
					$row = array();
					/** @var array<string, mixed> $properties */
					$properties = (array) $obj;
					foreach ($properties as $column => $value) {
						if ($value === null) {
							$row[(string) $column] = null;
						} else {
							$row[(string) $column] = (string) $value;
						}
					}
					if ($anonymize) {
						$pseudoid = 0;
						if (array_key_exists('rowid', $row) && is_numeric($row['rowid'])) {
							$pseudoid = (int) $row['rowid'];
						} elseif (array_key_exists('fk_object', $row) && is_numeric($row['fk_object'])) {
							$pseudoid = (int) $row['fk_object'];
						}
						$row = self::anonymizeRow($row, $pseudoid);
					}
					$rows[] = $row;
				}
				$db->free($resql);
			}
			$tables[] = array('name' => $table, 'rows' => $rows);
		}
		return array(
			'format' => self::FORMAT,
			'generated' => date('c'),
			'anonymized' => $anonymize,
			'entity' => $entity,
			'tables' => $tables
		);
	}

	/**
	 * The import of an export file: every covered table loses its
	 * rows, then the rows of the file come back with their rowids,
	 * the entity column reading the entity of the target. The caller
	 * owns the transaction: a negative return rolls the data back
	 * to the state of before. The function validates the whole file
	 * before writing its first row.
	 *
	 * @param  DoliDB  $db     The database handler of the target
	 * @param  int     $entity The entity the restored rows read
	 * @param  string  $json   The content of an export file
	 * @param  string  $error  The error message of a failure, empty on success
	 * @return int             The number of imported rows, -1 on failure
	 */
	public static function importData(DoliDB $db, int $entity, string $json, string &$error): int
	{
		$error = '';
		/** @var mixed $decoded */
		$decoded = json_decode($json, true);
		if (!is_array($decoded) || !array_key_exists('format', $decoded) || (string) $decoded['format'] !== self::FORMAT
			|| !array_key_exists('tables', $decoded) || !is_array($decoded['tables'])) {
			$error = 'ImmoDataErrorFormat';
			return -1;
		}
		$tabledata = array();
		foreach ($decoded['tables'] as $entry) {
			if (!is_array($entry) || !array_key_exists('name', $entry) || !is_string($db->sanitize($entry['name']))
				|| !in_array($db->sanitize($entry['name']), self::TABLES, true)
				|| !array_key_exists('rows', $entry) || !is_array($entry['rows'])) {
				$error = 'ImmoDataErrorFormat';
				return -1;
			}
			$rows = array();
			foreach ($entry['rows'] as $row) {
				if (!is_array($row)) {
					$error = 'ImmoDataErrorFormat';
					return -1;
				}
				$clean = array();
				foreach ($row as $column => $value) {
					if (!is_string($column) || preg_match('/^[a-z0-9_]+$/', $column) !== 1) {
						$error = 'ImmoDataErrorFormat';
						return -1;
					}
					if ($value !== null && !is_string($value) && !is_int($value) && !is_float($value)) {
						$error = 'ImmoDataErrorFormat';
						return -1;
					}
					$clean[$column] = $value === null ? null : (string) $value;
				}
				$rows[] = $clean;
			}
			$tabledata[] = array('name' => $db->sanitize($entry['name']), 'rows' => $rows);
		}

		// The write: the children leave first, the parents come back
		// first, the foreign keys stay quiet during the swap.
		$db->query("SET FOREIGN_KEY_CHECKS=0");
		$failed = false;
		foreach (array_reverse(self::TABLES) as $table) {
			if (!$db->query("DELETE FROM " . MAIN_DB_PREFIX . $table)) {
				$failed = true;
				break;
			}
		}
		$total = 0;
		if (!$failed) {
			foreach ($tabledata as $entry) {
				foreach ($entry['rows'] as $row) {
					if (array_key_exists('entity', $row)) {
						$row['entity'] = (string) $entity;
					}
					$columns = array();
					$sanitized_values = array();
					foreach ($row as $column => $value) {
						$columns[] = '`' . $column . '`';
						if ($value === null) {
							$sanitized_values[] = 'NULL';
						} else {
							$sanitized_values[] = "'" . $db->escape($value) . "'";
						}
					}
					$sql = "INSERT INTO " . MAIN_DB_PREFIX . $db->sanitize($entry['name']) . " (" . join(', ', $columns) . ") VALUES (" . join(', ', $sanitized_values) . ")";
					if (!$db->query($sql)) {
						$failed = true;
						break 2;
					}
					$total++;
				}
			}
		}
		$db->query("SET FOREIGN_KEY_CHECKS=1");
		if ($failed) {
			$error = (string) $db->lasterror();
			return -1;
		}
		return $total;
	}
}
