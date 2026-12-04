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
 * \file        class/immoindicators.class.php
 * \ingroup     ultimateimmo
 * \brief       Deterministic indicator engine of the fiscal lot: the gross
 *              and net yield of a value, and the TRI of the dated flows the
 *              module already records (SPECIFICATION.md, IFI and valuation
 *              section).
 */

/**
 * Indicator engine of the fiscal lot.
 *
 * Pure engine: no database, no globals, deterministic. The flows it reads are
 * the dated records the module already stores, the yields and the TRI it
 * returns are recomputed on demand, never hand-edited.
 */
class ImmoIndicators
{
	/**
	 * The gross yield of a value: the annual rent divided by the value.
	 *
	 * @param  float $annualRent The annual rent of the property
	 * @param  float $value      The value the yield is computed on
	 * @return float The gross yield, zero when the value is not positive
	 */
	public static function grossYield(float $annualRent, float $value): float
	{
		if ($value <= 0.0) {
			return 0.0;
		}
		return $annualRent / $value;
	}

	/**
	 * The net yield of a value: the net annual rent divided by the value.
	 *
	 * @param  float $netAnnualRent The annual rent net of the charges
	 * @param  float $value         The value the yield is computed on
	 * @return float The net yield, zero when the value is not positive
	 */
	public static function netYield(float $netAnnualRent, float $value): float
	{
		if ($value <= 0.0) {
			return 0.0;
		}
		return $netAnnualRent / $value;
	}

	/**
	 * The TRI of the dated flows: the yearly internal rate of return
	 * that zeroes the discounted sum, found by bisection between
	 * minus 99 percent and 1000 percent. The flows discount from their
	 * first date, a flow with no date spread has no rate.
	 *
	 * @param  array<int, array{date: int, amount: float|int|string}> $flows The dated flows, amount negative for an outflow
	 * @return float|null The yearly TRI, null when the flows never change sign or carry no date spread
	 */
	public static function irr(array $flows): ?float
	{
		if (count($flows) < 2) {
			return null;
		}

		$hasNegative = false;
		$hasPositive = false;
		$first = PHP_INT_MAX;
		$last = PHP_INT_MIN;
		foreach ($flows as $flow) {
			$amount = (float) $flow['amount'];
			$date = (int) $flow['date'];
			if ($amount < 0.0) {
				$hasNegative = true;
			}
			if ($amount > 0.0) {
				$hasPositive = true;
			}
			if ($date < $first) {
				$first = $date;
			}
			if ($date > $last) {
				$last = $date;
			}
		}
		if (!$hasNegative || !$hasPositive || $last <= $first) {
			return null;
		}

		// The discount horizon in years, a year counting 365.25 days
		// like the loan schedule of the module.
		$horizon = ($last - $first) / (365.25 * 86400);
		if ($horizon <= 0.0) {
			return null;
		}

		$npv = function (float $rate) use ($flows, $first): float {
			$sum = 0.0;
			foreach ($flows as $flow) {
				$years = ((int) $flow['date'] - $first) / (365.25 * 86400);
				$sum += (float) $flow['amount'] / pow(1.0 + $rate, $years);
			}
			return $sum;
		};

		$low = -0.99;
		$high = 10.0;
		$fnlow = $npv($low);
		$fnhigh = $npv($high);
		if ($fnlow == 0.0) {
			return $low;
		}
		if ($fnhigh == 0.0) {
			return $high;
		}
		if (($fnlow > 0.0) === ($fnhigh > 0.0)) {
			return null;
		}

		for ($i = 0; $i < 200; $i++) {
			$mid = ($low + $high) / 2.0;
			$fmid = $npv($mid);
			if (abs($fmid) < 1e-9) {
				return $mid;
			}
			if (($fmid > 0.0) === ($fnlow > 0.0)) {
				$low = $mid;
				$fnlow = $fmid;
			} else {
				$high = $mid;
				$fhigh = $fmid;
			}
		}

		return ($low + $high) / 2.0;
	}
}
