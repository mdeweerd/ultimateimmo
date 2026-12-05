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
 * \file        class/fiscal/immofiscaljustification.class.php
 * \ingroup     ultimateimmo
 * \brief       Justification lines of the declaration reports
 *              (SPECIFICATION.md, part 2, the year-profile
 *              reports): every figure of a report reads its source
 *              pieces line by line, so the report page and the
 *              exports carry the trace a fiscal control asks for.
 */

/**
 * Justification reader of the fiscalite part 2.
 *
 * The reader never computes: every line cites a stored piece of the
 * part 1 (a receipt, a charge line, a loan instalment, a SCPI IFU or
 * a platform statement) with its reference, its property, its date,
 * its amount and the url of its card. The report rows carry the source keys that feed
 * them and the blocks assemble both into the justification of every
 * case of a form, the module documents the figures, it never files
 * and never decides.
 */
class ImmoFiscalJustification
{
	/**
	 * @var DoliDB Database handler
	 */
	private $db;

	/**
	 * Constructor
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct(DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * The direction a source reads in the debit and credit detail
	 * of a case: the collected figures (the rents, the SCPI
	 * quote-part of foncier, the platform collections) read as a
	 * credit of the lessor, every charge (a cost line, a loan
	 * interest, the deductible SCPI interest, a platform commission
	 * or stay tax) reads as a debit. A case cites sources of one
	 * direction, so the running total of its detail closes on the
	 * amount of the case.
	 *
	 * @param  string $source The source key of a report row
	 * @return bool   True when the source reads as a credit
	 */
	public static function sourceIsCredit(string $source): bool
	{
		return $source === 'rents' || $source === 'scpi_foncier' || $source === 'meuble_collected';
	}

	/**
	 * The note key a source justifies itself with, the page and the
	 * exports translating the key.
	 *
	 * @param  string $source The source key of a report row
	 * @return string The note key, empty when the source is unknown
	 */
	public static function noteKeyForSource(string $source): string
	{
		if ($source === 'rents') {
			return 'ImmoFiscalJustRents';
		}
		if ($source === 'loan_interest') {
			return 'ImmoFiscalJustLoans';
		}
		if ($source === 'scpi_foncier' || $source === 'scpi_interest') {
			return 'ImmoFiscalJustScpi';
		}
		if (substr($source, 0, 7) === 'meuble_') {
			return 'ImmoFiscalJustMeuble';
		}
		if ($source === 'forfait') {
			return 'ImmoFiscalJustForfait';
		}
		if ($source === 'ifi') {
			return 'ImmoFiscalJustIfi';
		}
		if (substr($source, 0, 9) === 'category:') {
			return 'ImmoFiscalJustCosts';
		}
		return '';
	}

	/**
	 * The note key of a computed row: the label key of the row tells
	 * what it closes, the computation itself carries the
	 * justification.
	 *
	 * @param  string $labelkey The label key of the row
	 * @return string The note key, empty when unknown
	 */
	private static function fallbackJustKey(string $labelkey): string
	{
		$map = array(
			'ImmoFiscalTotalCharges' => 'ImmoFiscalJustTotal',
			'ImmoFiscalResult' => 'ImmoFiscalJustResult',
			'ImmoFiscalDeficitImputable' => 'ImmoFiscalJustDeficit',
			'ImmoFiscalDeficitReportable' => 'ImmoFiscalJustDeficit',
			'ImmoIfiPropertyPart' => 'ImmoFiscalJustIfi',
			'ImmoIfiScpiPart' => 'ImmoFiscalJustIfi',
			'ImmoIfiDebtPart' => 'ImmoFiscalJustIfi',
			'ImmoIfiTaxableBase' => 'ImmoFiscalJustIfi',
			'ImmoFiscalIfiSeuil' => 'ImmoFiscalJustIfi'
		);
		return array_key_exists($labelkey, $map) ? (string) $map[$labelkey] : '';
	}

	/**
	 * The detail lines of the figures of a year and an owner: every
	 * line a stored piece with its reference, its property, its date,
	 * its amount and the url of its card, keyed by the source the
	 * report rows cite.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @param  int                  $ownerId The owner the figures belong to
	 * @param  int                  $year    The fiscal year
	 * @return array<string, array<int, array{typekey: string, ref: string, label: string, property: string, date: string, amount: float, url: string, source: string, credit: bool}>> The lines per source
	 */
	public function details(array $profile, int $ownerId, int $year): array
	{
		$start = sprintf('%04d-01-01', $year);
		$end = sprintf('%04d-01-01', $year + 1);

		$lines = array();

		// The receipts of the year: the piece of every rent, the
		// module never invents a reference.
		$sql = "SELECT r.rowid AS rowid, r.ref AS ref, r.label AS label, p.ref AS propertyref, r.date_echeance AS piecedate, r.total_amount AS amount";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt as r";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p ON r.fk_property = p.rowid";
		$sql .= " WHERE r.fk_owner = " . (int) $ownerId;
		$sql .= " AND r.date_echeance >= '" . $this->db->escape($start) . "' AND r.date_echeance < '" . $this->db->escape($end) . "'";
		$sql .= " ORDER BY p.position, p.ref, r.date_echeance, r.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$lines['rents'][] = array(
					'typekey' => 'ImmoFiscalPieceReceipt',
					'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
					'label' => (string) ($obj->label !== null ? $obj->label : ''),
					'property' => (string) ($obj->propertyref !== null ? $obj->propertyref : ''),
					'date' => substr((string) ($obj->piecedate !== null ? $obj->piecedate : ''), 0, 10),
					'amount' => (float) ($obj->amount !== null ? $obj->amount : 0),
					'url' => dol_buildpath('/ultimateimmo/receipt/immoreceipt_card.php', 1) . '?id=' . (int) $obj->rowid,
					'source' => 'rents',
					'credit' => self::sourceIsCredit('rents')
				);
			}
			$this->db->free($resql);
		}

		// The charge lines of the year through the cost type binding
		// of the profile, keyed by the category they feed.
		/** @var mixed $costtypes */
		$costtypes = $profile['cost_types'] ?? null;
		$sql = "SELECT c.rowid AS rowid, c.ref AS ref, c.label AS label, t.ref AS costtype, p.ref AS propertyref, c.date_start AS piecedate, c.amount AS amount";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost as c";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type as t ON c.fk_cost_type = t.rowid";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p ON c.fk_property = p.rowid";
		$sql .= " WHERE c.fk_owner = " . (int) $ownerId;
		$sql .= " AND c.date_start >= '" . $this->db->escape($start) . "' AND c.date_start < '" . $this->db->escape($end) . "'";
		$sql .= " ORDER BY p.position, p.ref, c.date_start, c.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$costref = (string) ($obj->costtype !== null ? $obj->costtype : '');
				if (is_array($costtypes) && array_key_exists($costref, $costtypes)) {
					/** @var mixed $category */
					$category = $costtypes[$costref];
					if (is_string($category)) {
						$lines['category:' . $category][] = array(
							'typekey' => 'ImmoFiscalPieceCost',
							'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
							'label' => (string) ($obj->label !== null ? $obj->label : ''),
							'property' => (string) ($obj->propertyref !== null ? $obj->propertyref : ''),
							'date' => substr((string) ($obj->piecedate !== null ? $obj->piecedate : ''), 0, 10),
							'amount' => (float) ($obj->amount !== null ? $obj->amount : 0),
							'url' => dol_buildpath('/ultimateimmo/cost/immocost_card.php', 1) . '?id=' . (int) $obj->rowid,
							'source' => 'category:' . $category,
							'credit' => self::sourceIsCredit('category:' . $category)
						);
					}
				}
			}
			$this->db->free($resql);
		}

		// The loan instalments of the year from the stored schedule,
		// the interests the figures read, never recomputed.
		$sql = "SELECT l.rowid AS loanrowid, s.ref AS ref, l.label AS label, p.ref AS propertyref, s.date_payment AS piecedate, s.interest AS amount";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule as s";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoloan as l ON s.fk_loan = l.rowid";
		$sql .= " LEFT JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p ON l.fk_property = p.rowid";
		$sql .= " WHERE l.fk_owner = " . (int) $ownerId;
		$sql .= " AND s.date_payment >= '" . $this->db->escape($start) . "' AND s.date_payment < '" . $this->db->escape($end) . "'";
		$sql .= " ORDER BY p.position, p.ref, s.date_payment, s.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$lines['loan_interest'][] = array(
					'typekey' => 'ImmoFiscalPieceLoan',
					'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
					'label' => (string) ($obj->label !== null ? $obj->label : ''),
					'property' => (string) ($obj->propertyref !== null ? $obj->propertyref : ''),
					'date' => substr((string) ($obj->piecedate !== null ? $obj->piecedate : ''), 0, 10),
					'amount' => (float) ($obj->amount !== null ? $obj->amount : 0),
					'url' => dol_buildpath('/ultimateimmo/loan/immoloan_card.php', 1) . '?id=' . (int) $obj->loanrowid,
					'source' => 'loan_interest',
					'credit' => self::sourceIsCredit('loan_interest')
				);
			}
			$this->db->free($resql);
		}

		// The SCPI IFU of the year: the quote-parts the societe de
		// gestion declares, the module records them as data.
		$sql = "SELECT s.rowid AS scpirowid, i.ref AS ref, i.label AS label, s.ref AS scpiref, i.foncier_amount AS foncier, i.deductible_interest AS interest";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi_ifu as i";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi as s ON i.fk_scpi = s.rowid";
		$sql .= " WHERE s.fk_owner = " . (int) $ownerId;
		$sql .= " AND i.ifu_year = " . (int) $year;
		$sql .= " ORDER BY s.ref, i.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$scpiref = (string) ($obj->scpiref !== null ? $obj->scpiref : '');
				$lines['scpi_foncier'][] = array(
					'typekey' => 'ImmoFiscalPieceScpi',
					'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
					'label' => (string) ($obj->label !== null ? $obj->label : ''),
					'property' => $scpiref,
					'date' => (string) $year,
					'amount' => (float) ($obj->foncier !== null ? $obj->foncier : 0),
					'url' => dol_buildpath('/ultimateimmo/scpi/immoscpi_card.php', 1) . '?id=' . (int) $obj->scpirowid,
					'source' => 'scpi_foncier',
					'credit' => self::sourceIsCredit('scpi_foncier')
				);
				$lines['scpi_interest'][] = array(
					'typekey' => 'ImmoFiscalPieceScpi',
					'ref' => (string) ($obj->ref !== null ? $obj->ref : ''),
					'label' => (string) ($obj->label !== null ? $obj->label : ''),
					'property' => $scpiref,
					'date' => (string) $year,
					'amount' => (float) ($obj->interest !== null ? $obj->interest : 0),
					'url' => dol_buildpath('/ultimateimmo/scpi/immoscpi_card.php', 1) . '?id=' . (int) $obj->scpirowid,
					'source' => 'scpi_interest',
					'credit' => self::sourceIsCredit('scpi_interest')
				);
			}
			$this->db->free($resql);
		}

		// The platform statements of the civil year, the furnished
		// figures the reports read.
		$sql = "SELECT st.rowid AS rowid, st.ref AS ref, st.label AS label, st.platform AS platform, st.amount_collected AS collected, st.amount_commission AS commission, st.amount_taxe_sejour AS sejour";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immomeuble_statement as st";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorent as r ON st.fk_rent = r.rowid";
		$sql .= " WHERE r.fk_owner = " . (int) $ownerId;
		$sql .= " AND st.statement_year = " . (int) $year;
		$sql .= " ORDER BY st.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$statementref = (string) ($obj->ref !== null ? $obj->ref : '');
				$statementlabel = (string) ($obj->label !== null ? $obj->label : '');
				$statementplatform = (string) ($obj->platform !== null ? $obj->platform : '');
				$lines['meuble_collected'][] = array(
					'typekey' => 'ImmoFiscalPieceMeuble',
					'ref' => $statementref,
					'label' => $statementlabel,
					'property' => $statementplatform,
					'date' => (string) $year,
					'amount' => (float) ($obj->collected !== null ? $obj->collected : 0),
					'url' => dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_card.php', 1) . '?id=' . (int) $obj->rowid,
					'source' => 'meuble_collected',
					'credit' => self::sourceIsCredit('meuble_collected')
				);
				$lines['meuble_commission'][] = array(
					'typekey' => 'ImmoFiscalPieceMeuble',
					'ref' => $statementref,
					'label' => $statementlabel,
					'property' => $statementplatform,
					'date' => (string) $year,
					'amount' => (float) ($obj->commission !== null ? $obj->commission : 0),
					'url' => dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_card.php', 1) . '?id=' . (int) $obj->rowid,
					'source' => 'meuble_commission',
					'credit' => self::sourceIsCredit('meuble_commission')
				);
				$lines['meuble_taxe_sejour'][] = array(
					'typekey' => 'ImmoFiscalPieceMeuble',
					'ref' => $statementref,
					'label' => $statementlabel,
					'property' => $statementplatform,
					'date' => (string) $year,
					'amount' => (float) ($obj->sejour !== null ? $obj->sejour : 0),
					'url' => dol_buildpath('/ultimateimmo/meuble/immo_meuble_statement_card.php', 1) . '?id=' . (int) $obj->rowid,
					'source' => 'meuble_taxe_sejour',
					'credit' => self::sourceIsCredit('meuble_taxe_sejour')
				);
			}
			$this->db->free($resql);
		}

		return $lines;
	}

	/**
	 * The justification blocks of the rows of a report: every block a
	 * case of the form with its amount, its rowkey and its
	 * composition terms, the note keys that justify it and the
	 * pieces that feed it, the pieces carrying their references,
	 * their source and their debit or credit direction.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @param  array<int, array<string, mixed>> $rows The rows of the open form, every row carrying its rowkey and the computed rows their composition terms
	 * @param  int                  $ownerId The owner the figures belong to
	 * @param  int                  $year    The fiscal year
	 * @return array<int, array{case: string, form: string, labelkey: string, label: string, amount: float, rowkey: string, computes: array<int, array{sign: int, key: string}>, notekeys: array<int, string>, pieces: array<int, array{typekey: string, ref: string, label: string, property: string, date: string, amount: float, url: string, source: string, credit: bool}>}> The blocks
	 */
	public function blocks(array $profile, array $rows, int $ownerId, int $year): array
	{
		$details = $this->details($profile, $ownerId, $year);
		$blocks = array();
		foreach ($rows as $row) {
			$sources = array();
			/** @var array<int, mixed> $rowsources */
			$rowsources = is_array($row['sources']) ? $row['sources'] : array();
			foreach ($rowsources as $source) {
				$sources[] = (string) $source;
			}
			$notekeys = array();
			$pieces = array();
			foreach ($sources as $source) {
				$notekey = self::noteKeyForSource($source);
				if ($notekey !== '' && !in_array($notekey, $notekeys, true)) {
					$notekeys[] = $notekey;
				}
				// The forfait justifies itself through the rate of
				// the profile and the IFI through the stored
				// snapshot: neither cites a piece line.
				if ($source === 'forfait' || $source === 'ifi') {
					continue;
				}
				if (array_key_exists($source, $details)) {
					foreach ($details[$source] as $line) {
						$pieces[] = $line;
					}
				}
			}
			if (count($notekeys) === 0) {
				$fallback = self::fallbackJustKey((string) $row['labelkey']);
				if ($fallback !== '') {
					$notekeys[] = $fallback;
				}
			}
			/** @var array<int, array{sign: int, key: string}> $computes */
			$computes = is_array($row['computes']) ? $row['computes'] : array();
			$blocks[] = array(
				'case' => trim((string) $row['form'] . ' ' . (string) $row['box']),
				'form' => (string) $row['form'],
				'labelkey' => (string) $row['labelkey'],
				'label' => (string) $row['label'],
				'amount' => (float) $row['amount'],
				'rowkey' => (string) $row['rowkey'],
				'computes' => $computes,
				'notekeys' => $notekeys,
				'pieces' => $pieces
			);
		}
		return $blocks;
	}
}
