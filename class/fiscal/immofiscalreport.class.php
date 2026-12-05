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
 * \file        class/fiscal/immofiscalreport.class.php
 * \ingroup     ultimateimmo
 * \brief       Report generator of the fiscalite menu: takes a year
 *              and an owner, assembles the figures from the part 1
 *              data through the year profile and feeds the read-only
 *              report pages under fiscal/ (SPECIFICATION.md, part 2,
 *              the fiscalite menu and the year-profile reports).
 */

/**
 * Report generator of the fiscalite part 2.
 *
 * The pages under fiscal/ are read-only derived data: the sources
 * stay the cards and the lists of the part 1. Every figure cites the
 * form and the box it feeds, the boxes and the rates live in the
 * year profile, and the module documents the figures, it never
 * files and never decides.
 */
class ImmoFiscalReport
{
	/**
	 * The verdict of an internal check: the second computation of
	 * the case closes on the declared amount (ok) or it does not
	 * (failed, probably a bug), the cases justifying themselves
	 * through a rate or a stored snapshot carrying no second
	 * computation (none).
	 */
	public const CHECK_OK = 'ok';
	public const CHECK_FAILED = 'failed';
	public const CHECK_NONE = 'none';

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
	 * Read a float of a figures array: the pure helpers stay safe
	 * against a missing or mistyped key.
	 *
	 * @param  array<string, mixed> $figures The figures of a year and owner
	 * @param  string               $key     The figure key
	 * @return float                The figure value, zero when absent
	 */
	private static function f(array $figures, string $key): float
	{
		if (!array_key_exists($key, $figures)) {
			return 0.0;
		}
		/** @var mixed $value */
		$value = $figures[$key];
		return is_int($value) || is_float($value) ? (float) $value : 0.0;
	}

	/**
	 * Read a category sum of a figures array.
	 *
	 * @param  array<string, mixed> $figures  The figures of a year and owner
	 * @param  string               $category The category key
	 * @return float                The category sum, zero when absent
	 */
	private static function category(array $figures, string $category): float
	{
		/** @var mixed $categories */
		$categories = $figures['categories'] ?? null;
		if (!is_array($categories) || !array_key_exists($category, $categories)) {
			return 0.0;
		}
		/** @var mixed $value */
		$value = $categories[$category];
		return is_int($value) || is_float($value) ? (float) $value : 0.0;
	}

	/**
	 * The foncier result of the year through the profile: the rents
	 * and the SCPI quote-parts (when the profile activates the IFU
	 * report) minus the charges of the categories, the frais de
	 * gestion forfait per rented local and the stored loan
	 * interests.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @param  array<string, mixed> $figures  The figures of a year and owner
	 * @return float                The foncier result, negative when a deficit
	 */
	public static function reelResult(array $profile, array $figures): float
	{
		$result = self::f($figures, 'rents');
		if (ImmoFiscalProfile::mechanismActive($profile, 'scpi_ifu_report')) {
			$result += self::f($figures, 'scpi_foncier') - self::f($figures, 'scpi_interest');
		}
		$result -= self::f($figures, 'loan_interest');
		$result -= self::f($figures, 'frais_gestion_forfait');
		$result -= self::category($figures, 'management_fees');
		$result -= self::category($figures, 'legal');
		$result -= self::category($figures, 'diagnostics');
		$result -= self::category($figures, 'pno_insurance');
		$result -= self::category($figures, 'taxe_fonciere');
		$result -= self::category($figures, 'teom');
		$result -= self::category($figures, 'works');
		return $result;
	}

	/**
	 * The composition terms of the foncier result of a form: the
	 * rents row and the total charges row of the same form when the
	 * form carries them (the 2044 and the 2072), the figures
	 * themselves otherwise (the 2042 reads no detail row), the SCPI
	 * quote-parts joining through their figure keys when the
	 * profile activates the IFU report. The terms rebuild the
	 * amount of the result exactly the way reelResult computes it.
	 * The 2072 forms carry their extra terms: their total charges
	 * row reads without the loan interests, so the interests join
	 * the result through their figure key.
	 *
	 * @param  array<string, mixed> $profile      The loaded year profile
	 * @param  string              $rentsrowkey  The rowkey of the rents row of the form, empty when the form carries none
	 * @param  string              $chargesrowkey The rowkey of the total charges row of the form, empty when the form carries none
	 * @param  array<int, array{sign: int, key: string}> $extracomputes The terms read between the charges and the SCPI quote-parts
	 * @return array<int, array{sign: int, key: string}> The composition terms
	 */
	private static function resultComputes(array $profile, string $rentsrowkey, string $chargesrowkey, array $extracomputes = array()): array
	{
		$computes = array();
		if ($rentsrowkey !== '') {
			$computes[] = array('sign' => 1, 'key' => $rentsrowkey);
		} else {
			$computes[] = array('sign' => 1, 'key' => 'figure:rents');
		}
		$chargekeys = array(
			'figure:loan_interest',
			'figure:frais_gestion_forfait',
			'cat:management_fees',
			'cat:legal',
			'cat:diagnostics',
			'cat:pno_insurance',
			'cat:taxe_fonciere',
			'cat:teom',
			'cat:works'
		);
		if ($chargesrowkey !== '') {
			$computes[] = array('sign' => -1, 'key' => $chargesrowkey);
		} else {
			foreach ($chargekeys as $chargekey) {
				$computes[] = array('sign' => -1, 'key' => $chargekey);
			}
		}
		foreach ($extracomputes as $extracompute) {
			$computes[] = $extracompute;
		}
		if (ImmoFiscalProfile::mechanismActive($profile, 'scpi_ifu_report')) {
			$computes[] = array('sign' => 1, 'key' => 'figure:scpi_foncier');
			$computes[] = array('sign' => -1, 'key' => 'figure:scpi_interest');
		}
		return $computes;
	}

	/**
	 * The value the composition terms of a block rebuild: a term
	 * citing the rowkey of a row of the same report reads the
	 * amount of that row, a figure: term reads the figure of the
	 * year and a cat: term the category sum, the terms never
	 * recomputing anything the report did not already record.
	 *
	 * @param  array<int, array{sign: int, key: string}> $computes  The composition terms of a computed row
	 * @param  array<string, mixed>                      $figures   The figures of a year and owner
	 * @param  array<string, float>                       $rowamounts The amounts of the rows of the same report keyed by their rowkey
	 * @return float                                     The rebuilt value of the terms
	 */
	public static function computeTerms(array $computes, array $figures, array $rowamounts): float
	{
		$value = 0.0;
		foreach ($computes as $term) {
			$key = (string) $term['key'];
			$sign = (int) $term['sign'] >= 0 ? 1 : -1;
			if (array_key_exists($key, $rowamounts)) {
				$value += $sign * (float) $rowamounts[$key];
			} elseif (strpos($key, 'figure:') === 0) {
				$value += $sign * self::f($figures, substr($key, 7));
			} elseif (strpos($key, 'cat:') === 0) {
				$value += $sign * self::category($figures, substr($key, 4));
			}
		}
		return $value;
	}

	/**
	 * The value a justification block rebuilds from its own detail:
	 * the sum of its pieces when the case cites pieces, the sum of
	 * its composition terms when the case computes itself, null
	 * when the case justifies itself through a rate or a stored
	 * snapshot. The caller compares the value with the amount of
	 * the case, the gap of more than half a cent reading as a
	 * failed internal check.
	 *
	 * @param  array<string, mixed> $block      A justification block of the report
	 * @param  array<string, mixed> $figures    The figures of a year and owner
	 * @param  array<string, float> $rowamounts The amounts of the rows of the same report keyed by their rowkey
	 * @return float|null            The rebuilt value of the block, null when the block carries no detail
	 */
	public static function blockValue(array $block, array $figures, array $rowamounts): ?float
	{
		/** @var array<int, array<string, mixed>> $pieces */
		$pieces = is_array($block['pieces']) ? $block['pieces'] : array();
		if (count($pieces) > 0) {
			$sum = 0.0;
			foreach ($pieces as $piece) {
				$sum += (float) $piece['amount'];
			}
			return $sum;
		}
		/** @var array<int, array{sign: int, key: string}> $computes */
		$computes = is_array($block['computes']) ? $block['computes'] : array();
		if (count($computes) > 0) {
			return self::computeTerms($computes, $figures, $rowamounts);
		}
		return null;
	}

	/**
	 * The internal check of a justification block: the value the
	 * second computation rebuilds (the piece detail of the case or
	 * its composition terms, a path quite different from the SQL
	 * aggregates that produced the declared amount) against the
	 * declared amount, the verdict reading ok, failed (probably a
	 * bug) or none when the case justifies itself through a rate or
	 * a stored snapshot and carries no second computation.
	 *
	 * @param  array<string, mixed> $block      A justification block of the report
	 * @param  array<string, mixed> $figures    The figures of a year and owner
	 * @param  array<string, float> $rowamounts The amounts of the rows of the same report keyed by their rowkey
	 * @return array{state: string, value: float|null, gap: float}  The verdict, the rebuilt value and its gap with the declared amount
	 */
	public static function checkBlock(array $block, array $figures, array $rowamounts): array
	{
		$value = self::blockValue($block, $figures, $rowamounts);
		if ($value === null) {
			return array('state' => self::CHECK_NONE, 'value' => null, 'gap' => 0.0);
		}
		$gap = $value - (float) $block['amount'];
		return array(
			'state' => (abs($gap) < 0.005 ? self::CHECK_OK : self::CHECK_FAILED),
			'value' => $value,
			'gap' => $gap
		);
	}

	/**
	 * The rows of a declaration form: every row carries the form
	 * and the box it feeds, its label from the profile mapping, its
	 * computed amount, an optional note key the page translates,
	 * the source keys the justification of the row reads, a rowkey
	 * naming the row in the exports and, on a computed row, the
	 * composition terms that rebuild its amount (a term citing the
	 * rowkey of another row of the same form or a figure through
	 * its figure: or cat: key), so the exports rebuild the amount
	 * from the cells instead of printing a literal. The loan
	 * interest row reads only when the year carries interests: an
	 * owner without a loan, or whose loan ended, carries no box
	 * at zero.
	 *
	 * @param  array<string, mixed>  $profile The loaded year profile
	 * @param  array<string, mixed>  $figures The figures of a year and owner
	 * @param  string                $form    The declaration form (2044, 2042, 2042SPE, 2072-S, 2072-C-SD)
	 * @return array<int, array<string, mixed>> The rows of the form
	 */
	public static function formRows(array $profile, array $figures, string $form): array
	{
		$rows = array();
		$rents = self::f($figures, 'rents');
		$result = self::reelResult($profile, $figures);
		$deficit = $result < 0.0 ? -$result : 0.0;
		$imputable = 0.0;
		$reportable = 0.0;
		if ($deficit > 0.0) {
			$cap = ImmoFiscalProfile::rate($profile, 'deficit_imputable_ceiling');
			$imputable = $cap !== null ? min($deficit, $cap) : $deficit;
			$reportable = $deficit - $imputable;
		}

		// A row of the form, the profile mapping carrying the label
		// and the box, a note key translated by the page and the
		// source keys the justification of the row reads.
		$mappingRow = function (string $rowkey, string $category, float $amount, string $notekey = '', array $sources = array()) use (&$rows, $profile, $form) {
			$box = ImmoFiscalProfile::boxForCategory($profile, $category);
			$rows[] = array(
				'form' => ($box !== null ? $box['form'] : $form),
				'box' => ($box !== null ? $box['box'] : ''),
				'label' => ($box !== null && array_key_exists('label', $box) && is_string($box['label']) ? $box['label'] : $category),
				'labelkey' => '',
				'amount' => $amount,
				'notekey' => $notekey,
				'sources' => $sources,
				'rowkey' => $rowkey,
				'computes' => array()
			);
			return $box;
		};

		if ($form === '2044') {
			$mappingRow('rents', 'rents', $rents, '', array('rents'));
			$mappingRow('management_fees', 'management_fees', self::category($figures, 'management_fees') + self::category($figures, 'legal') + self::category($figures, 'diagnostics'), '', array('category:management_fees', 'category:legal', 'category:diagnostics'));
			$mappingRow('pno_insurance', 'pno_insurance', self::category($figures, 'pno_insurance'), '', array('category:pno_insurance'));
			$mappingRow('taxe_fonciere', 'taxe_fonciere', self::category($figures, 'taxe_fonciere') + self::category($figures, 'teom'), '', array('category:taxe_fonciere', 'category:teom'));
			$mappingRow('frais_gestion_forfait', 'frais_gestion_forfait', self::f($figures, 'frais_gestion_forfait'), 'ImmoFiscalForfaitPerLocal', array('forfait'));
			if (self::f($figures, 'loan_interest') != 0.0) {
				$mappingRow('loan_interest', 'loan_interest', self::f($figures, 'loan_interest'), 'ImmoFiscalInterestSchedule', array('loan_interest'));
			}
			$mappingRow('works', 'works', self::category($figures, 'works'), '', array('category:works'));
			$totalcharges = self::f($figures, 'loan_interest') + self::f($figures, 'frais_gestion_forfait')
				+ self::category($figures, 'management_fees') + self::category($figures, 'legal') + self::category($figures, 'diagnostics')
				+ self::category($figures, 'pno_insurance') + self::category($figures, 'taxe_fonciere')
				+ self::category($figures, 'teom') + self::category($figures, 'works');
			$rows[] = array(
				'form' => '2044', 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalTotalCharges', 'amount' => $totalcharges, 'notekey' => '', 'sources' => array(),
				'rowkey' => 'totalcharges',
				'computes' => array(
					array('sign' => 1, 'key' => 'loan_interest'),
					array('sign' => 1, 'key' => 'frais_gestion_forfait'),
					array('sign' => 1, 'key' => 'management_fees'),
					array('sign' => 1, 'key' => 'pno_insurance'),
					array('sign' => 1, 'key' => 'taxe_fonciere'),
					array('sign' => 1, 'key' => 'works')
				)
			);
			if ($imputable > 0.0) {
				$rows[] = array('form' => '2044', 'box' => '470', 'label' => '', 'labelkey' => 'ImmoFiscalDeficitImputable', 'amount' => -$imputable, 'notekey' => 'ImmoFiscalDeficitCapNote', 'sources' => array(), 'rowkey' => 'deficit_imputable', 'computes' => array());
			}
			if ($reportable > 0.0) {
				$rows[] = array('form' => '2044', 'box' => '4BC', 'label' => '', 'labelkey' => 'ImmoFiscalDeficitReportable', 'amount' => -$reportable, 'notekey' => '', 'sources' => array(), 'rowkey' => 'deficit_reportable', 'computes' => array());
			}
			if ($result > 0.0) {
				$rows[] = array(
					'form' => '2044', 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalResult', 'amount' => $result, 'notekey' => '', 'sources' => array(),
					'rowkey' => 'result',
					'computes' => self::resultComputes($profile, 'rents', 'totalcharges')
				);
			}
			return $rows;
		}

		if ($form === '2042' || $form === '2042SPE') {
			$notekey = '';
			if (ImmoFiscalProfile::mechanismActive($profile, 'scpi_ifu_report') && (self::f($figures, 'scpi_foncier') - self::f($figures, 'scpi_interest')) != 0.0) {
				$notekey = 'ImmoFiscalScpiNote';
			}
			if ($result > 0.0) {
				$rows[] = array(
					'form' => $form, 'box' => '4BA', 'label' => '', 'labelkey' => 'ImmoFiscalResult', 'amount' => $result, 'notekey' => $notekey, 'sources' => array(),
					'rowkey' => 'result',
					'computes' => self::resultComputes($profile, '', '')
				);
			}
			if ($imputable > 0.0) {
				$rows[] = array('form' => $form, 'box' => '4BB', 'label' => '', 'labelkey' => 'ImmoFiscalDeficitImputable', 'amount' => -$imputable, 'notekey' => 'ImmoFiscalDeficitCapNote', 'sources' => array(), 'rowkey' => 'deficit_imputable', 'computes' => array());
			}
			if ($reportable > 0.0) {
				$rows[] = array('form' => $form, 'box' => '4BC', 'label' => '', 'labelkey' => 'ImmoFiscalDeficitReportable', 'amount' => -$reportable, 'notekey' => '', 'sources' => array(), 'rowkey' => 'deficit_reportable', 'computes' => array());
			}
			if (ImmoFiscalProfile::mechanismActive($profile, 'micro_foncier') && $rents > 0.0) {
				$rows[] = array('form' => $form, 'box' => '4BE', 'label' => '', 'labelkey' => 'ImmoFiscalRents', 'amount' => $rents, 'notekey' => 'ImmoFiscalMicroFoncierNote', 'sources' => array('rents'), 'rowkey' => 'micro_foncier', 'computes' => array());
			}
			return $rows;
		}

		// The SCI forms: the annexe 1 of each declaration carries
		// the cadre VII that determines the revenus fonciers of
		// the societe, every row citing the annexe and the line
		// of the cadre it reads through the sci_lines of the
		// year profile, not the boxes of the 2044 mapping of the
		// natural persons. The total of the deductions reads
		// without the loan interests: the cadre totals them
		// apart, the interests carry their own line and the
		// result subtracts them separately, the way the cadre
		// computes its result line.
		if ($form === '2072-S' || $form === '2072-C-SD') {
			$rentsbox = ImmoFiscalProfile::sciLine($profile, $form, 'rents');
			$rows[] = array(
				'form' => ($rentsbox !== null ? $rentsbox['form'] : $form),
				'box' => ($rentsbox !== null ? $rentsbox['box'] : ''),
				'label' => ($rentsbox !== null && $rentsbox['label'] !== '' ? $rentsbox['label'] : 'Recettes brutes (loyers)'),
				'labelkey' => '',
				'amount' => $rents,
				'notekey' => '',
				'sources' => array('rents'),
				'rowkey' => 'rents',
				'computes' => array()
			);
			$totalcharges = self::f($figures, 'frais_gestion_forfait')
				+ self::category($figures, 'management_fees') + self::category($figures, 'legal') + self::category($figures, 'diagnostics')
				+ self::category($figures, 'pno_insurance') + self::category($figures, 'taxe_fonciere')
				+ self::category($figures, 'teom') + self::category($figures, 'works');
			$chargesbox = ImmoFiscalProfile::sciLine($profile, $form, 'total_charges');
			$rows[] = array(
				'form' => ($chargesbox !== null ? $chargesbox['form'] : $form),
				'box' => ($chargesbox !== null ? $chargesbox['box'] : ''),
				'label' => '',
				'labelkey' => 'ImmoFiscalTotalCharges',
				'amount' => $totalcharges,
				'notekey' => '',
				'sources' => array(),
				'rowkey' => 'totalcharges',
				'computes' => array(
					array('sign' => 1, 'key' => 'figure:frais_gestion_forfait'),
					array('sign' => 1, 'key' => 'cat:management_fees'),
					array('sign' => 1, 'key' => 'cat:legal'),
					array('sign' => 1, 'key' => 'cat:diagnostics'),
					array('sign' => 1, 'key' => 'cat:pno_insurance'),
					array('sign' => 1, 'key' => 'cat:taxe_fonciere'),
					array('sign' => 1, 'key' => 'cat:teom'),
					array('sign' => 1, 'key' => 'cat:works')
				)
			);
			if (self::f($figures, 'loan_interest') != 0.0) {
				$loanbox = ImmoFiscalProfile::sciLine($profile, $form, 'loan_interest');
				$rows[] = array(
					'form' => ($loanbox !== null ? $loanbox['form'] : $form),
					'box' => ($loanbox !== null ? $loanbox['box'] : ''),
					'label' => ($loanbox !== null && $loanbox['label'] !== '' ? $loanbox['label'] : 'Interets d emprunts'),
					'labelkey' => '',
					'amount' => self::f($figures, 'loan_interest'),
					'notekey' => 'ImmoFiscalInterestSchedule',
					'sources' => array('loan_interest'),
					'rowkey' => 'loan_interest',
					'computes' => array()
				);
			}
			$resultbox = ImmoFiscalProfile::sciLine($profile, $form, 'result');
			$rows[] = array(
				'form' => ($resultbox !== null ? $resultbox['form'] : $form),
				'box' => ($resultbox !== null ? $resultbox['box'] : ''),
				'label' => '',
				'labelkey' => 'ImmoFiscalResult',
				'amount' => $result,
				'notekey' => '',
				'sources' => array(),
				'rowkey' => 'result',
				'computes' => self::resultComputes($profile, 'rents', 'totalcharges', array(array('sign' => -1, 'key' => 'figure:loan_interest')))
			);
			return $rows;
		}

		return $rows;
	}

	/**
	 * The rows of a declaration tab of the declarations page: the
	 * foncier tabs through formRows, the IFI tab through the stored
	 * snapshot and the furnished tab through the meuble figures, so
	 * the page and the exports read the same rows.
	 *
	 * @param  array<string, mixed> $profile  The loaded year profile
	 * @param  array<string, mixed> $figures  The figures of a year and owner
	 * @param  string               $tabkey   The declaration tab key
	 * @param  object|null          $snapshot The stored IFI snapshot of the owner and year, the IFI tab only
	 * @return array<int, array<string, mixed>> The rows of the tab
	 */
	public static function tabRows(array $profile, array $figures, string $tabkey, ?object $snapshot = null): array
	{
		if ($tabkey === 'IFI') {
			if ($snapshot === null) {
				return array();
			}
			$rows = array();
			$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiPropertyPart', 'amount' => (float) ($snapshot->property_part !== null ? $snapshot->property_part : 0), 'notekey' => '', 'sources' => array('ifi'), 'rowkey' => 'ifi_property', 'computes' => array());
			$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiScpiPart', 'amount' => (float) ($snapshot->scpi_part !== null ? $snapshot->scpi_part : 0), 'notekey' => '', 'sources' => array('ifi'), 'rowkey' => 'ifi_scpi', 'computes' => array());
			$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiDebtPart', 'amount' => (float) ($snapshot->debt_part !== null ? $snapshot->debt_part : 0), 'notekey' => '', 'sources' => array('ifi'), 'rowkey' => 'ifi_debt', 'computes' => array());
			$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoIfiTaxableBase', 'amount' => (float) ($snapshot->taxable_base !== null ? $snapshot->taxable_base : 0), 'notekey' => '', 'sources' => array('ifi'), 'rowkey' => 'ifi_taxable_base', 'computes' => array());
			$seuil = ImmoFiscalProfile::rate($profile, 'ifi_seuil');
			if ($seuil !== null) {
				$rows[] = array('form' => '2725', 'box' => '', 'label' => '', 'labelkey' => 'ImmoFiscalIfiSeuil', 'amount' => $seuil, 'notekey' => '', 'sources' => array('ifi'), 'rowkey' => 'ifi_seuil', 'computes' => array());
			}
			return $rows;
		}

		if ($tabkey === 'MEUBLE') {
			$lmnpbox = ImmoFiscalProfile::boxForCategory($profile, 'lmnp_micro');
			$form = ($lmnpbox !== null ? $lmnpbox['form'] : '2042-C');
			$box = '';
			if ($lmnpbox !== null && is_string($lmnpbox['box'])) {
				$box = $lmnpbox['box'];
			}
			$rows = array();
			$rows[] = array('form' => $form, 'box' => $box, 'label' => '', 'labelkey' => 'ImmoFiscalCollected', 'amount' => self::f($figures, 'meuble_collected'), 'notekey' => '', 'sources' => array('meuble_collected'), 'rowkey' => 'meuble_collected', 'computes' => array());
			$rows[] = array('form' => $form, 'box' => $box, 'label' => '', 'labelkey' => 'ImmoFiscalCommission', 'amount' => self::f($figures, 'meuble_commission'), 'notekey' => '', 'sources' => array('meuble_commission'), 'rowkey' => 'meuble_commission', 'computes' => array());
			$rows[] = array('form' => $form, 'box' => $box, 'label' => '', 'labelkey' => 'ImmoFiscalTaxeSejour', 'amount' => self::f($figures, 'meuble_taxe_sejour'), 'notekey' => '', 'sources' => array('meuble_taxe_sejour'), 'rowkey' => 'meuble_taxe_sejour', 'computes' => array());
			return $rows;
		}

		$formmap = array('2042SPE' => '2042SPE', '2072S' => '2072-S', '2072CSD' => '2072-C-SD', '2044' => '2044', '2042' => '2042');
		if (array_key_exists($tabkey, $formmap)) {
			$tabkey = (string) $formmap[$tabkey];
		}
		return self::formRows($profile, $figures, $tabkey);
	}

	/**
	 * The social levies on a positive foncier result from the
	 * profile rates: the total, the deductible CSG share and the
	 * net result after the levies. The module reads the rates, it
	 * never decides.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @param  float               $base    The positive foncier result the levies apply on
	 * @return array<string, float>|null  The levies figures, null when the profile records no rate
	 */
	public static function socialLevies(array $profile, float $base): ?array
	{
		$totalrate = ImmoFiscalProfile::rate($profile, 'prelevements_sociaux');
		$csgrate = ImmoFiscalProfile::rate($profile, 'csg_deductible');
		if ($totalrate === null) {
			return null;
		}
		$total = $base * $totalrate;
		$deductible = $csgrate !== null ? $base * $csgrate : 0.0;
		return array(
			'total' => $total,
			'csg_deductible' => $deductible,
			'net' => $base - $total
		);
	}

	/**
	 * Split an amount over the associes from their tantiemes, the
	 * shares rounded to the cent with the largest remainder rule so
	 * the sum always equals the amount exactly.
	 *
	 * @param  array<int, array{name: string, tantiemes: int}> $associes The associes with their tantiemes
	 * @param  float                                            $amount  The amount to split, negative allowed
	 * @return array<int, array{name: string, fraction: float, amount: float}> The quote-parts
	 */
	public static function quoteParts(array $associes, float $amount): array
	{
		$out = array();
		$totaltantiemes = 0;
		foreach ($associes as $associe) {
			$totaltantiemes += (int) $associe['tantiemes'];
		}
		if ($totaltantiemes <= 0) {
			foreach ($associes as $associe) {
				$out[] = array('name' => (string) $associe['name'], 'fraction' => 0.0, 'amount' => 0.0);
			}
			return $out;
		}
		$cents = (int) round($amount * 100);
		$sign = $cents < 0 ? -1 : 1;
		$abs = abs($cents);
		$remainders = array();
		/** @var array<int, int> $floors */
		$floors = array();
		$allocated = 0;
		foreach ($associes as $index => $associe) {
			$tantiemes = (int) $associe['tantiemes'];
			$exact = $abs * $tantiemes / $totaltantiemes;
			$floor = (int) floor($exact);
			$floors[$index] = $floor;
			$allocated += $floor;
			$remainders[$index] = $exact - $floor;
		}
		$missing = $abs - $allocated;
		arsort($remainders);
		foreach (array_keys($remainders) as $i => $index) {
			if ($i < $missing) {
				// The largest remainders carry the missing cents,
				// one each on the floor of their absolute share,
				// the sign applied once at the end so the
				// quote-parts sum back to the amount exactly.
				$floors[$index] += 1;
			}
		}
		foreach ($associes as $index => $associe) {
			$tantiemes = (int) $associe['tantiemes'];
			$out[] = array(
				'name' => (string) $associe['name'],
				'fraction' => $tantiemes / $totaltantiemes,
				'amount' => ($sign * $floors[$index]) / 100.0
			);
		}
		return $out;
	}

	/**
	 * The associes of an owner: the owners of the copropriete lots
	 * of its properties with their tantiemes, the SCI quote-parts
	 * read from there.
	 *
	 * @param  int $ownerId The owner (the SCI) the associes belong to
	 * @return array<int, array{name: string, tantiemes: int}> The associes
	 */
	public function associes(int $ownerId): array
	{
		$associes = array();
		$sql = "SELECT TRIM(CONCAT_WS(' ', o.firstname, o.lastname)) AS name, SUM(l.tantiemes) AS tantiemes";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocoprolot as l";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoproperty as p ON l.fk_property = p.rowid";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoowner as o ON l.fk_owner = o.rowid";
		$sql .= " WHERE p.fk_owner = " . (int) $ownerId;
		$sql .= " GROUP BY o.rowid, o.firstname, o.lastname";
		$sql .= " ORDER BY o.lastname, o.firstname";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				$associes[] = array(
					'name' => ((string) ($obj->name !== null ? $obj->name : '')),
					'tantiemes' => (int) ($obj->tantiemes !== null ? $obj->tantiemes : 0)
				);
			}
			$this->db->free($resql);
		}
		return $associes;
	}

	/**
	 * The figures of a year and an owner from the part 1 data: the
	 * rents of the year, the charge sums per category through the
	 * cost-type binding of the profile, the frais de gestion
	 * forfait per rented local, the stored loan interests, the SCPI
	 * quote-parts of the IFU and the furnished statements.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @param  int                  $ownerId The owner the figures belong to
	 * @param  int                  $year    The fiscal year
	 * @return array<string, mixed>          The figures
	 */
	public function figures(array $profile, int $ownerId, int $year): array
	{
		$start = sprintf('%04d-01-01', $year);
		$end = sprintf('%04d-01-01', $year + 1);

		$figures = array(
			'rents' => 0.0,
			'rented_properties' => 0,
			'categories' => array(),
			'loan_interest' => 0.0,
			'scpi_foncier' => 0.0,
			'scpi_interest' => 0.0,
			'meuble_collected' => 0.0,
			'meuble_commission' => 0.0,
			'meuble_taxe_sejour' => 0.0,
			'frais_gestion_forfait' => 0.0
		);

		// The rents of the year and the rented locals.
		$sql = "SELECT COUNT(DISTINCT r.fk_property) AS nprop, SUM(r.total_amount) AS rents";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoreceipt as r";
		$sql .= " WHERE r.fk_owner = " . (int) $ownerId;
		$sql .= " AND r.date_echeance >= '" . $this->db->escape($start) . "' AND r.date_echeance < '" . $this->db->escape($end) . "'";
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$figures['rents'] = (float) ($obj->rents !== null ? $obj->rents : 0);
				$figures['rented_properties'] = (int) ($obj->nprop !== null ? $obj->nprop : 0);
			}
			$this->db->free($resql);
		}

		// The charge sums per cost type, the profile carrying the
		// cost-type-to-category binding.
		/** @var mixed $costtypes */
		$costtypes = $profile['cost_types'] ?? null;
		$sql = "SELECT t.ref AS costref, SUM(c.amount) AS total";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immocost as c";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immocost_type as t ON c.fk_cost_type = t.rowid";
		$sql .= " WHERE c.fk_owner = " . (int) $ownerId;
		$sql .= " AND c.date_start >= '" . $this->db->escape($start) . "' AND c.date_start < '" . $this->db->escape($end) . "'";
		$sql .= " GROUP BY t.ref";
		$resql = $this->db->query($sql);
		if ($resql) {
			while ($obj = $this->db->fetch_object($resql)) {
				if (is_array($costtypes) && array_key_exists((string) $obj->costref, $costtypes)) {
					/** @var mixed $category */
					$category = $costtypes[(string) $obj->costref];
					if (is_string($category)) {
						/** @var array<string, float> $categories */
						$categories = $figures['categories'];
						$current = array_key_exists($category, $categories) ? $categories[$category] : 0.0;
						$categories[$category] = (float) ($current + (float) ($obj->total !== null ? $obj->total : 0));
						$figures['categories'] = $categories;
					}
				}
			}
			$this->db->free($resql);
		}

		// The loan interests of the year from the stored schedule,
		// never recomputed.
		$sql = "SELECT SUM(s.interest) AS interest";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoloan_schedule as s";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoloan as l ON s.fk_loan = l.rowid";
		$sql .= " WHERE l.fk_owner = " . (int) $ownerId;
		$sql .= " AND s.date_payment >= '" . $this->db->escape($start) . "' AND s.date_payment < '" . $this->db->escape($end) . "'";
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$figures['loan_interest'] = (float) ($obj->interest !== null ? $obj->interest : 0);
			}
			$this->db->free($resql);
		}

		// The SCPI quote-parts of the IFU, per SCPI of the owner.
		$sql = "SELECT SUM(i.foncier_amount) AS foncier, SUM(i.deductible_interest) AS interest";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi_ifu as i";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immoscpi as s ON i.fk_scpi = s.rowid";
		$sql .= " WHERE s.fk_owner = " . (int) $ownerId;
		$sql .= " AND i.ifu_year = " . (int) $year;
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$figures['scpi_foncier'] = (float) ($obj->foncier !== null ? $obj->foncier : 0);
				$figures['scpi_interest'] = (float) ($obj->interest !== null ? $obj->interest : 0);
			}
			$this->db->free($resql);
		}

		// The furnished statements of the year.
		$sql = "SELECT SUM(st.amount_collected) AS collected, SUM(st.amount_commission) AS commission, SUM(st.amount_taxe_sejour) AS sejour";
		$sql .= " FROM " . MAIN_DB_PREFIX . "ultimateimmo_immomeuble_statement as st";
		$sql .= " INNER JOIN " . MAIN_DB_PREFIX . "ultimateimmo_immorent as r ON st.fk_rent = r.rowid";
		$sql .= " WHERE r.fk_owner = " . (int) $ownerId;
		$sql .= " AND st.statement_year = " . (int) $year;
		$resql = $this->db->query($sql);
		if ($resql) {
			$obj = $this->db->fetch_object($resql);
			if ($obj) {
				$figures['meuble_collected'] = (float) ($obj->collected !== null ? $obj->collected : 0);
				$figures['meuble_commission'] = (float) ($obj->commission !== null ? $obj->commission : 0);
				$figures['meuble_taxe_sejour'] = (float) ($obj->sejour !== null ? $obj->sejour : 0);
			}
			$this->db->free($resql);
		}

		// The frais de gestion forfait of the art. 31 CGI, one per
		// rented local, the rate of the profile.
		$forfait = ImmoFiscalProfile::rate($profile, 'frais_gestion_forfait');
		if ($forfait !== null && (int) $figures['rented_properties'] > 0) {
			$figures['frais_gestion_forfait'] = $forfait * (int) $figures['rented_properties'];
		}

		return $figures;
	}

	/**
	 * The declaration forms of a year as ordered tabs: the forms the
	 * part 2 covers in the recorded build order, the 2042SPE of the
	 * non-resident lessors first. A tab the profile of the year does
	 * not activate (the IFI, the furnished) stays listed with its
	 * active flag down, the page carrying the inactive message in
	 * its body rather than hiding the tab.
	 *
	 * @param  array<string, mixed> $profile The loaded year profile
	 * @return array<int, array{key: string, form: string, titlekey: string, active: bool}> The ordered tabs
	 */
	public static function declarationForms(array $profile): array
	{
		$tabs = array();
		$tabs[] = array('key' => '2042SPE', 'form' => '2042SPE', 'titlekey' => 'ImmoFiscalTitle2042SPE', 'active' => true);
		$tabs[] = array('key' => '2072S', 'form' => '2072-S', 'titlekey' => 'ImmoFiscalTitle2072S', 'active' => true);
		$tabs[] = array('key' => '2072CSD', 'form' => '2072-C-SD', 'titlekey' => 'ImmoFiscalTitle2072CSD', 'active' => true);
		$tabs[] = array('key' => '2044', 'form' => '2044', 'titlekey' => 'ImmoFiscalTitle2044', 'active' => true);
		$tabs[] = array('key' => '2042', 'form' => '2042', 'titlekey' => 'ImmoFiscalTitle2042Zone4', 'active' => true);
		$tabs[] = array('key' => 'IFI', 'form' => '', 'titlekey' => 'ImmoFiscalTitleIFI', 'active' => ImmoFiscalProfile::mechanismActive($profile, 'ifi_annual'));
		$tabs[] = array('key' => 'MEUBLE', 'form' => '', 'titlekey' => 'ImmoFiscalTitleMeuble', 'active' => ImmoFiscalProfile::mechanismActive($profile, 'amortissement_lmnp') || ImmoFiscalProfile::mechanismActive($profile, 'meuble_tourisme_classe_micro'));
		return $tabs;
	}
}
