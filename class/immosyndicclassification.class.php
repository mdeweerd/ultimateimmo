<?php
/* Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License as
 * published by the Free Software Foundation, either version 3 of the
 * License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see https://www.gnu.org/licenses/.
 */

/**
 * \file        class/immosyndicclassification.class.php
 * \ingroup     ultimateimmo
 * \brief       Deterministic classification engine of the fiscal lot: reads a
 *              syndic line designation, proposes the default definitive
 *              classification, compares it with the classification carried by
 *              the syndic invoice and builds the error report of a call.
 */

/**
 * Classification of the syndic lines of the fiscal lot.
 *
 * Pure engine: no database, no globals, deterministic. The classification of
 * the module stays a proposal until a human validates it, the AI backend of
 * the later steps only proposes too.
 */
class ImmoSyndicClassification
{
	/**
	 * Definitive classification charged to the bailleur.
	 */
	const CLASS_BAILLEUR = 'bailleur';

	/**
	 * Definitive classification charged to the locataire.
	 */
	const CLASS_LOCATAIRE = 'locataire';

	/**
	 * Keywords of the designations charged to the locataire.
	 */
	const KW_LOCATAIRE = array(
		'teom', 'ordure', 'enlevement', 'ascenseur', 'eau', 'chauffage',
		'energie', 'electricite', 'entretien', 'maintenance', 'provision'
	);

	/**
	 * Keywords of the designations charged to the bailleur.
	 */
	const KW_BAILLEUR = array(
		'travaux', 'ravalement', 'toiture', 'honoraires', 'gestion',
		'administration', 'assurance', 'pno', 'taxe fonciere', 'diagnostic',
		'fonds', 'legal', 'avocat', 'contentieux'
	);

	/**
	 * Normalize a designation for the keyword search: lowercase, ASCII,
	 * collapsed spaces, trimmed.
	 *
	 * @param  string $label Designation to normalize
	 * @return string        Normalized designation, '' when the input is empty
	 */
	public static function normalize($label)
	{
		$s = trim((string) $label);
		if ($s === '') {
			return '';
		}
		if (function_exists('mb_strtolower')) {
			$s = mb_strtolower($s, 'UTF-8');
		} else {
			$s = strtolower($s);
		}
		if (function_exists('iconv')) {
			$ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
			if (is_string($ascii) && $ascii !== '') {
				$s = $ascii;
			}
		}
		$s = str_replace(array('\'', '`', '~', '"'), ' ', $s);
		$s = preg_replace('/[^a-z0-9]+/', ' ', $s);
		if (!is_string($s)) {
			return '';
		}
		$s = trim((string) preg_replace('/\s+/', ' ', $s));
		return $s;
	}

	/**
	 * Read the side of a normalized designation from the keyword tables.
	 *
	 * @param  string $label Designation already normalized
	 * @return string|null   self::CLASS_LOCATAIRE or self::CLASS_BAILLEUR, null when no keyword matches
	 */
	public static function labelSide($label)
	{
		$s = self::normalize($label);
		if ($s === '') {
			return null;
		}
		foreach (self::KW_LOCATAIRE as $kw) {
			if (strpos($s, $kw) !== false) {
				return self::CLASS_LOCATAIRE;
			}
		}
		foreach (self::KW_BAILLEUR as $kw) {
			if (strpos($s, $kw) !== false) {
				return self::CLASS_BAILLEUR;
			}
		}
		return null;
	}

	/**
	 * Propose the default definitive classification of a designation. The
	 * bailleur side is the safe default of an unknown designation.
	 *
	 * @param  string $label Designation of the syndic line
	 * @return string        self::CLASS_LOCATAIRE or self::CLASS_BAILLEUR
	 */
	public static function proposeDefaultClass($label)
	{
		$side = self::labelSide($label);
		return ($side === null) ? self::CLASS_BAILLEUR : $side;
	}

	/**
	 * Read the side of the classification carried by the syndic invoice.
	 *
	 * @param  string $syndicClass Classification read on the syndic invoice
	 * @return string|null        self::CLASS_LOCATAIRE or self::CLASS_BAILLEUR, null when the text says nothing
	 */
	public static function syndicClassSide($syndicClass)
	{
		$s = self::normalize($syndicClass);
		if ($s === '') {
			return null;
		}
		foreach (array('non recuperable', 'non recuper', 'irrecuperable', 'non refacturable', 'charge proprietaire') as $kw) {
			if (strpos($s, $kw) !== false) {
				return self::CLASS_BAILLEUR;
			}
		}
		foreach (array('locativ', 'locataire', 'recuperable', 'recuper', 'tenant', 'charge locataire') as $kw) {
			if (strpos($s, $kw) !== false) {
				return self::CLASS_LOCATAIRE;
			}
		}
		foreach (array('bailleur', 'proprio', 'owner', 'landlord') as $kw) {
			if (strpos($s, $kw) !== false) {
				return self::CLASS_BAILLEUR;
			}
		}
		return null;
	}

	/**
	 * Build the error report of a call: each line keeps its amounts and its
	 * two classifications, the report lists the lines that need a human
	 * decision and the reconciliation against the invoiced total.
	 *
	 * @param  array<int, array{label:string,amount:float,syndic_class?:string,module_class?:string,validated?:bool|int}> $lines           Lines of the call
	 * @param  float                                                                                                       $amountInvoiced   Total invoiced by the syndic, 0 when not known
	 * @return array<int, string>                                                                                          Error messages, empty array when the call is clean
	 */
	public static function errors(array $lines, $amountInvoiced = 0.0)
	{
		$errors = array();
		$total = 0.0;
		$seen = array();
		foreach ($lines as $i => $line) {
			$label = isset($line['label']) ? (string) $line['label'] : '';
			$amount = isset($line['amount']) ? (float) $line['amount'] : 0.0;
			$syndicClass = isset($line['syndic_class']) ? (string) $line['syndic_class'] : '';
			$moduleClass = isset($line['module_class']) ? (string) $line['module_class'] : '';
			$idx = $i + 1;

			if ($label === '') {
				$errors[] = 'Line ' . $idx . ': empty designation';
			}
			if ($amount <= 0.0) {
				$errors[] = 'Line ' . $idx . ': amount must be positive';
			}
			$key = self::normalize($label) . '|' . sprintf('%.4f', $amount);
			if (array_key_exists($key, $seen)) {
				$errors[] = 'Line ' . $idx . ': duplicate designation and amount, already seen at line ' . $seen[$key];
			} else {
				$seen[$key] = $idx;
			}

			$sideLabel = self::labelSide($label);
			if ($syndicClass !== '') {
				$sideSyndic = self::syndicClassSide($syndicClass);
				if ($sideSyndic !== null && $sideLabel !== null && $sideSyndic !== $sideLabel) {
					$errors[] = 'Line ' . $idx . ': syndic classification (' . $syndicClass . ') conflicts with the designation';
				}
			}
			if ($moduleClass !== '' && $moduleClass !== self::CLASS_BAILLEUR && $moduleClass !== self::CLASS_LOCATAIRE) {
				$errors[] = 'Line ' . $idx . ': unknown definitive classification ' . $moduleClass;
			}
			$total += $amount;
		}

		$amountInvoiced = (float) $amountInvoiced;
		if ($amountInvoiced > 0.0 && count($lines) > 0) {
			if (abs($total - $amountInvoiced) > 0.005) {
				$errors[] = 'Reconciliation: stored total ' . sprintf('%.2f', $total) . ' differs from the invoiced total ' . sprintf('%.2f', $amountInvoiced);
			}
		}
		if (count($lines) === 0) {
			$errors[] = 'Reconciliation: the call carries no line';
		}

		return $errors;
	}
}
