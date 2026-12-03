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
 * \file        class/immofiscalrepartition.class.php
 * \ingroup     ultimateimmo
 * \brief       Pure repartition engine of the fiscal lot
 *              (SPECIFICATION.md, Fiscalite section): the split of a
 *              syndic call of funds over the owners from the tantiemes,
 *              and the split of the taxe fonciere avis over a tenancy.
 *              The class reads no database and stores nothing: the
 *              pages prepare the inputs from the stored objects and
 *              the engine only computes, the way the stored tables of
 *              the loan and the amortissement registers are data.
 */

/**
 * The repartition engine of the fiscal lot.
 *
 * The rules come from the Fiscalite section of the specification:
 * only the TEOM line of the avis is recoverable from the residential
 * tenant, the frais de gestion of the avis never are, the taxe
 * fonciere itself reaches a tenant only through the convention clause
 * of a commercial bail recorded on the lease, and every recoverable
 * amount carries the prorata temporis of the entry and exit dates of
 * the tenant over the civil year.
 */
class ImmoFiscalRepartition
{
	/**
	 * @var string The avis line category of the TEOM, recoverable
	 *             from the residential tenant
	 */
	public const CATEG_TEOM = 'teom';

	/**
	 * @var string The avis line category of the taxe fonciere
	 *             itself, recoverable only through the convention
	 *             clause of a commercial bail
	 */
	public const CATEG_FONCIERE = 'fonciere';

	/**
	 * @var string The avis line category of the frais de gestion,
	 *             never recoverable
	 */
	public const CATEG_GESTION = 'gestion';

	/**
	 * Split an amount over weights, the tantiemes of the copropriete
	 * lots of a syndic call of funds.
	 *
	 * The shares are rounded to the cent with the largest remainder
	 * rule: the sum of the shares is always exactly the total, the
	 * cents the floor drops go to the weights with the largest lost
	 * fraction, ties keep the order the weights were given.
	 *
	 * @param  float                 $total   Amount to split, not negative
	 * @param  array<string, int>    $weights Key => positive tantieme count, at least one
	 * @return array<string, float>           Key => share of the total
	 * @throws InvalidArgumentException When the total is negative or a weight is not a positive integer
	 */
	public static function splitByTantiemes(float $total, array $weights)
	{
		if ($total < 0.0) {
			throw new InvalidArgumentException('The total to split must not be negative');
		}
		$sum = 0;
		foreach ($weights as $k => $w) {
			if (!is_int($w) || $w <= 0) {
				throw new InvalidArgumentException('The tantieme of key ' . (string) $k . ' must be a positive integer');
			}
			$sum += $w;
		}
		if ($sum <= 0) {
			throw new InvalidArgumentException('The split needs at least one positive tantieme');
		}

		$totalcents = (int) round($total * 100.0);
		$cents = array();
		$fractions = array();
		$allocated = 0;
		foreach ($weights as $k => $w) {
			$exact = $total * $w / $sum;
			$c = (int) floor($exact * 100.0);
			$cents[$k] = $c;
			$fractions[$k] = $exact * 100.0 - (float) $c;
			$allocated += $c;
		}

		// Largest lost fraction first; the sort is stable, equal
		// fractions keep the order the weights were given in.
		$order = array_keys($weights);
		usort($order, function (string $a, string $b) use ($fractions): int {
			if ($fractions[$a] > $fractions[$b]) {
				return -1;
			}
			if ($fractions[$a] < $fractions[$b]) {
				return 1;
			}
			return 0;
		});

		$left = $totalcents - $allocated;
		$nb = count($order);
		$i = 0;
		while ($left > 0) {
			$cents[$order[$i % $nb]] += 1;
			$i++;
			$left--;
		}

		$shares = array();
		foreach ($cents as $k => $c) {
			$shares[$k] = $c / 100.0;
		}
		return $shares;
	}

	/**
	 * Map the ref of a seeded cost type onto an avis line category.
	 *
	 * COSTTYPE004 is the TEOM of the cost type dictionary,
	 * COSTTYPE011 the taxe fonciere, COSTTYPE006 the administration
	 * and management fees the frais de gestion of the avis belong
	 * to. Any other ref plays no role in the split.
	 *
	 * @param  string      $ref The ref of the cost type of a charge line
	 * @return string|null      The category constant, null when the ref plays no role
	 */
	public static function refToCategory(string $ref): ?string
	{
		if ($ref === 'COSTTYPE004') {
			return self::CATEG_TEOM;
		}
		if ($ref === 'COSTTYPE011') {
			return self::CATEG_FONCIERE;
		}
		if ($ref === 'COSTTYPE006') {
			return self::CATEG_GESTION;
		}
		return null;
	}

	/**
	 * Timestamp of a date the engine works with.
	 *
	 * @param  string $date The date, YYYY-MM-DD
	 * @return int          The timestamp at midnight
	 * @throws InvalidArgumentException When the date is not a valid date
	 */
	private static function toTimestamp(string $date): int
	{
		$ts = strtotime($date . ' 00:00:00');
		if ($ts === false) {
			throw new InvalidArgumentException('The date "' . $date . '" is not a valid date');
		}
		return $ts;
	}

	/**
	 * Recoverable part of the taxe fonciere avis for one tenancy of a
	 * civil year.
	 *
	 * The rules of the specification: the TEOM line is recoverable
	 * from the residential tenant only, the frais de gestion of the
	 * avis never are, and the taxe fonciere itself reaches a tenant
	 * only through the convention clause of a commercial bail. Every
	 * recoverable line carries the prorata temporis of the tenancy:
	 * the days of the overlap with the civil year, both ends
	 * included, over the length of that year. The tenancy dates are
	 * clamped to the year, a missing end date runs to the 31st of
	 * December, and the shares are rounded to the cent per line.
	 *
	 * @param  array<int, array{category: string, amount: float}> $lines   The avis lines
	 * @param  array{start: string, end: string|null, commercial: bool, clause: bool} $tenancy The tenancy of the year
	 * @param  int   $year    The civil year of the split
	 * @return array{recoverable: float, days: int, lines: array<int, float>} The recoverable total, the days of the tenancy inside the year and the share per line
	 * @throws InvalidArgumentException When a date is not a valid date
	 */
	public static function recoverableFromTenant(array $lines, array $tenancy, int $year)
	{
		$yearstart = self::toTimestamp($year . '-01-01');
		$yearend = self::toTimestamp($year . '-12-31');
		$yeardays = (int) round(($yearend - $yearstart) / 86400) + 1;

		$start = self::toTimestamp($tenancy['start']);
		$end = ($tenancy['end'] === null || $tenancy['end'] === '' ? $yearend : self::toTimestamp($tenancy['end']));
		if ($start < $yearstart) {
			$start = $yearstart;
		}
		if ($end > $yearend) {
			$end = $yearend;
		}
		$days = ($end >= $start ? (int) round(($end - $start) / 86400) + 1 : 0);

		$commercial = ($tenancy['commercial'] === true);
		$clause = ($tenancy['clause'] === true);

		$perline = array();
		$recoverable = 0.0;
		foreach ($lines as $i => $line) {
			$share = 0.0;
			if ($days > 0) {
				if ($line['category'] === self::CATEG_TEOM && !$commercial) {
					$share = (float) $line['amount'];
				}
				if ($line['category'] === self::CATEG_FONCIERE && $commercial && $clause) {
					$share = (float) $line['amount'];
				}
			}
			$share = round($share * $days / $yeardays, 2);
			$perline[$i] = $share;
			$recoverable += $share;
		}

		return array('recoverable' => round($recoverable, 2), 'days' => $days, 'lines' => $perline);
	}

	/**
	 * Split the taxes, the provisions and the charges of a civil year
	 * between the seller and the buyer of a property transfer.
	 *
	 * The convention of the specification: the seller holds the
	 * property from the 1st of January up to the day before the
	 * settlement date, the buyer holds it from the settlement date to
	 * the 31st of December, both ends included, so the two shares of
	 * a line always sum back to the exact amount: the seller share
	 * is rounded to the cent, the buyer share takes what is left.
	 *
	 * @param  array<int, array{amount: float, ref?: string, label?: string}> $lines The yearly amounts to split, the cost lines of the property carry their ref and label
	 * @param  string                          $date  The settlement date, YYYY-MM-DD
	 * @param  int                             $year  The civil year of the split
	 * @return array{seller: float, buyer: float, seller_days: int, buyer_days: int, lines: array<int, array{seller: float, buyer: float}>}
	 * @throws InvalidArgumentException When the date is invalid or outside the year, or an amount is negative
	 */
	public static function splitAtTransfer(array $lines, string $date, int $year)
	{
		$yearstart = self::toTimestamp($year . '-01-01');
		$yearend = self::toTimestamp($year . '-12-31');
		$yeardays = (int) round(($yearend - $yearstart) / 86400) + 1;

		$settlement = self::toTimestamp($date);
		if ($settlement < $yearstart || $settlement > $yearend) {
			throw new InvalidArgumentException('The settlement date ' . $date . ' is outside the year ' . (string) $year);
		}

		// The seller holds up to the day before the deed, the buyer
		// from the deed date: a transfer on the 1st of January gives
		// the seller nothing, one on the 31st of December leaves the
		// buyer the single last day.
		$sellerdays = (int) round(($settlement - $yearstart) / 86400);
		$buyerdays = $yeardays - $sellerdays;

		$perline = array();
		$seller = 0.0;
		$buyer = 0.0;
		foreach ($lines as $i => $line) {
			$amount = (float) $line['amount'];
			if ($amount < 0.0) {
				throw new InvalidArgumentException('The amount to split must not be negative');
				}
			$amount = round($amount, 2);
			$sellershare = round($amount * $sellerdays / $yeardays, 2);
			$buyershare = round($amount - $sellershare, 2);
			$perline[$i] = array('seller' => $sellershare, 'buyer' => $buyershare);
			$seller += $sellershare;
			$buyer += $buyershare;
		}

		return array('seller' => round($seller, 2), 'buyer' => round($buyer, 2), 'seller_days' => $sellerdays, 'buyer_days' => $buyerdays, 'lines' => $perline);
	}
}
