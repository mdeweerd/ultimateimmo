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
 * \file        class/immoifiengine.class.php
 * \ingroup     ultimateimmo
 * \brief       Deterministic IFI engine of the fiscal lot: reads a dated
 *              valuation series, picks the value that applies at a date,
 *              and freezes the parts of the taxable base of the 1st of
 *              January (SPECIFICATION.md, IFI and valuation section).
 */

/**
 * IFI engine of the fiscal lot.
 *
 * Pure engine: no database, no globals, deterministic. The valuation series
 * and the balances it reads are stored data, the fraction rules and the
 * abattements stay in the year profile of the later steps.
 */
class ImmoIfiEngine
{
	/**
	 * The value that applies at a date: the latest valuation record
	 * dated at or before it, zero when the series holds none.
	 *
	 * @param  array<int, array{date: int, value: float|int|string}> $valuations The valuation series of one property
	 * @param  int    $ts The date the value is read at, a Unix timestamp
	 * @return float   The value of the property at that date
	 */
	public static function valuationAtDate(array $valuations, int $ts): float
	{
		$value = 0.0;
		$best = -1;
		foreach ($valuations as $valuation) {
			$date = (int) $valuation['date'];
			if ($date <= $ts && $date >= $best) {
				$best = $date;
				$value = (float) $valuation['value'];
			}
		}
		return $value;
	}

	/**
	 * Freeze the parts of the IFI taxable base at a date: the property
	 * valuations of that date, the SCPI share values times the fraction
	 * held, minus the tracked loan balances, interests included. The
	 * base never goes below zero.
	 *
	 * @param  array<int, array<int, array{date: int, value: float|int|string}>> $properties One valuation series per property
	 * @param  array<int, array{value: float|int|string}>    $scpiHoldings The share values of the SCPI holdings
	 * @param  array<int, array{balance: float|int|string}>   $loans       The loan balances existing at that date
	 * @param  int    $ts The date of the snapshot, a Unix timestamp
	 * @param  float  $scpiFraction The immobilier fraction of the SCPI shares the owner holds
	 * @return array{property_part: float, scpi_part: float, debt_part: float, taxable_base: float} The parts of the taxable base
	 */
	public static function snapshot(array $properties, array $scpiHoldings, array $loans, int $ts, float $scpiFraction = 1.0): array
	{
		$propertyPart = 0.0;
		foreach ($properties as $series) {
			$propertyPart += self::valuationAtDate($series, $ts);
		}

		$scpiPart = 0.0;
		foreach ($scpiHoldings as $holding) {
			$scpiPart += (float) $holding['value'];
		}
		$scpiPart *= $scpiFraction;

		$debtPart = 0.0;
		foreach ($loans as $loan) {
			$debtPart += (float) $loan['balance'];
		}

		$taxableBase = $propertyPart + $scpiPart - $debtPart;
		if ($taxableBase < 0.0) {
			$taxableBase = 0.0;
		}

		return array(
			'property_part' => $propertyPart,
			'scpi_part' => $scpiPart,
			'debt_part' => $debtPart,
			'taxable_base' => $taxableBase
		);
	}
}
