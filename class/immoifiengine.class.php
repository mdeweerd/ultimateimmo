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
	 * The value of a property at the end of every year of a range:
	 * the yearly points the value charts of the fiscal lot read.
	 *
	 * @param  array<int, array{date: int, value: float|int|string}> $valuations The valuation series of one property
	 * @param  int    $firstyear The first year of the range
	 * @param  int    $lastyear  The last year of the range
	 * @return array<int, float>  The value at the 31st of December of every year, indexed by year
	 */
	public static function yearlyValueSeries(array $valuations, int $firstyear, int $lastyear): array
	{
		$series = array();
		for ($year = $firstyear; $year <= $lastyear; $year++) {
			$series[$year] = self::valuationAtDate($valuations, (int) dol_mktime(23, 59, 59, 12, 31, $year));
		}
		return $series;
	}

	/**
	 * Rebase a yearly series to 100 at a reference year: the
	 * relative evolution the base-100 chart reads. A series whose
	 * reference value is not positive answers an empty series: it
	 * carries no ratio to show.
	 *
	 * @param  array<int, float> $yearly  The yearly values of one property, indexed by year
	 * @param  int    $refyear The reference year of the base 100
	 * @return array<int, float> The series rebased to 100, empty when the reference value is not positive
	 */
	public static function base100Series(array $yearly, int $refyear): array
	{
		$ref = isset($yearly[$refyear]) ? (float) $yearly[$refyear] : 0.0;
		if ($ref <= 0.0) {
			return array();
		}
		$series = array();
		foreach ($yearly as $year => $value) {
			$series[(int) $year] = (100.0 * (float) $value) / $ref;
		}
		return $series;
	}

	/**
	 * The year window the valuation charts read: the last ten
	 * civil years at most, so the charts of a record open on the
	 * recent history instead of the whole series. A series whose
	 * data ends before the window keeps its own range, the years
	 * after the window start stay (the future valuations of a
	 * record read too).
	 *
	 * @param  int $firstyear The first year of the data of the scope
	 * @param  int $lastyear  The last year of the data of the scope
	 * @param  int $now       The timestamp the current year reads from
	 * @return array{0: int, 1: int} The first and last year of the chart window
	 */
	public static function chartYearWindow(int $firstyear, int $lastyear, int $now): array
	{
		$currentyear = (int) dol_print_date($now, '%Y');
		$windowstart = $currentyear - 9;
		if ($lastyear >= $windowstart && $firstyear < $windowstart) {
			return array($windowstart, $lastyear);
		}
		return array($firstyear, $lastyear);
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
