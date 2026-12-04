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
 * \file        class/fiscal/immofiscalprofile.class.php
 * \ingroup     ultimateimmo
 * \brief       Loader of the year profiles of the fiscal lot: reads
 *              one data file per year under class/fiscal/profiles/,
 *              resolves the exact year, falls back to the closest
 *              lower profile with a warning flag and refuses to load
 *              without any profile (SPECIFICATION.md, part 2, the
 *              year-profile reports).
 */

/**
 * Year-profile loader of the fiscal lot.
 *
 * Pure loader: no database, no globals, deterministic. The annual
 * amendment is data, a mechanism runs for a year only when the
 * profile of that year lists its stable key, so adding or sunsetting
 * a mechanism is a profile change that never touches the past
 * years. A missing year falls back to the closest lower profile
 * with a warning flag the pages show as a banner, and without any
 * profile the loader returns null rather than inventing boxes.
 */
class ImmoFiscalProfile
{
	/**
	 * The directory of the profile files, overridable for the tests.
	 *
	 * @param  string|null $dir The directory to read, the shipped profiles when null
	 * @return string      The directory the loader reads
	 */
	private static function profilesDir(?string $dir): string
	{
		return $dir !== null ? $dir : __DIR__ . '/profiles';
	}

	/**
	 * The years a profile file exists for, sorted ascending.
	 *
	 * @param  string|null   $dir The directory to read, the shipped profiles when null
	 * @return array<int, int>   The profile years
	 */
	public static function availableYears(?string $dir = null): array
	{
		$dir = self::profilesDir($dir);
		$years = array();
		if (!is_dir($dir)) {
			return $years;
		}
		$items = scandir($dir);
		if (!is_array($items)) {
			return $years;
		}
		foreach ($items as $item) {
			if (preg_match('/^profile_([0-9]{4})\.php$/', $item, $matches) === 1) {
				$years[] = (int) $matches[1];
			}
		}
		sort($years);
		return $years;
	}

	/**
	 * Load the profile of a year: the exact year when its file
	 * exists, the closest lower profile with the fallback flag
	 * when it does not, and null when no profile at or below the
	 * year exists: the caller then refuses to render rather than
	 * inventing boxes.
	 *
	 * @param  int                    $year The requested fiscal year
	 * @param  string|null            $dir  The directory to read, the shipped profiles when null
	 * @return array<string, mixed>|null The profile carrying requested_year, effective_year and fallback
	 */
	public static function load(int $year, ?string $dir = null): ?array
	{
		$effective = null;
		foreach (self::availableYears($dir) as $candidate) {
			if ($candidate <= $year) {
				$effective = $candidate;
			}
		}
		if ($effective === null) {
			return null;
		}
		$file = self::profilesDir($dir) . '/profile_' . $effective . '.php';
		if (!is_file($file)) {
			return null;
		}
		/** @var mixed $data */
		$data = include $file;
		if (!is_array($data)) {
			return null;
		}
		/** @var array<string, mixed> $data */
		$data['requested_year'] = $year;
		$data['effective_year'] = $effective;
		$data['fallback'] = ($effective !== $year);
		return $data;
	}

	/**
	 * Whether the profile of the year lists the stable key of a
	 * mechanism: a mechanism runs for a year only when this
	 * returns true.
	 *
	 * @param  array<string, mixed> $profile The loaded profile
	 * @param  string              $key     The stable key of the mechanism
	 * @return bool                True when the mechanism runs for the year of the profile
	 */
	public static function mechanismActive(array $profile, string $key): bool
	{
		/** @var mixed $mechanisms */
		$mechanisms = $profile['mechanisms'] ?? null;
		if (!is_array($mechanisms)) {
			return false;
		}
		return array_key_exists($key, $mechanisms);
	}

	/**
	 * The mechanism entry the profile lists for a stable key: its
	 * legal reference and its parameters.
	 *
	 * @param  array<string, mixed>       $profile The loaded profile
	 * @param  string                     $key     The stable key of the mechanism
	 * @return array<string, mixed>|null  The mechanism entry, null when the year does not list it
	 */
	public static function mechanism(array $profile, string $key): ?array
	{
		/** @var mixed $mechanisms */
		$mechanisms = $profile['mechanisms'] ?? null;
		if (!is_array($mechanisms) || !array_key_exists($key, $mechanisms)) {
			return null;
		}
		/** @var mixed $entry */
		$entry = $mechanisms[$key];
		if (!is_array($entry)) {
			return null;
		}
		/** @var array<string, mixed> $entry */
		return $entry;
	}

	/**
	 * A rate of the profile: the numeric value, null when the
	 * profile does not record the rate.
	 *
	 * @param  array<string, mixed> $profile The loaded profile
	 * @param  string              $key     The rate key
	 * @return float|null          The rate value, null when unknown
	 */
	public static function rate(array $profile, string $key): ?float
	{
		/** @var mixed $rates */
		$rates = $profile['rates'] ?? null;
		if (!is_array($rates) || !array_key_exists($key, $rates)) {
			return null;
		}
		/** @var mixed $entry */
		$entry = $rates[$key];
		if (is_array($entry)) {
			if (!array_key_exists('value', $entry)) {
				return null;
			}
			/** @var mixed $value */
			$value = $entry['value'];
			return is_int($value) || is_float($value) ? (float) $value : null;
		}
		return is_int($entry) || is_float($entry) ? (float) $entry : null;
	}

	/**
	 * The source reference of a rate of the profile: every rate
	 * carries the text it comes from.
	 *
	 * @param  array<string, mixed> $profile The loaded profile
	 * @param  string              $key     The rate key
	 * @return string|null         The source reference, null when unknown
	 */
	public static function rateSource(array $profile, string $key): ?string
	{
		/** @var mixed $rates */
		$rates = $profile['rates'] ?? null;
		if (!is_array($rates) || !array_key_exists($key, $rates)) {
			return null;
		}
		/** @var mixed $entry */
		$entry = $rates[$key];
		if (is_array($entry) && array_key_exists('source', $entry) && is_string($entry['source'])) {
			return $entry['source'];
		}
		return null;
	}

	/**
	 * The declaration box a charge category feeds for the year of
	 * the profile: the binding lives in the profile so a
	 * reclassification year stays a data change.
	 *
	 * @param  array<string, mixed>      $profile  The loaded profile
	 * @param  string                    $category The category key
	 * @return array<string, mixed>|null The box entry (form, box, label), null when the profile maps no box
	 */
	public static function boxForCategory(array $profile, string $category): ?array
	{
		/** @var mixed $mapping */
		$mapping = $profile['mapping'] ?? null;
		if (!is_array($mapping) || !array_key_exists($category, $mapping)) {
			return null;
		}
		/** @var mixed $entry */
		$entry = $mapping[$category];
		if (!is_array($entry)) {
			return null;
		}
		if (!array_key_exists('form', $entry) || !is_string($entry['form'])) {
			return null;
		}
		if (!array_key_exists('box', $entry) || !is_string($entry['box'])) {
			return null;
		}
		/** @var array<string, mixed> $entry */
		return $entry;
	}

	/**
	 * The line of the cadre VII of the annexe 1 of a SCI form the
	 * profile records: the annexe the rows cite, the box and the
	 * label of the line, null when the profile records no SCI
	 * line. The data lives in the profile (the sci_lines section),
	 * so an amendment of a form stays a data change.
	 *
	 * @param  array<string, mixed> $profile The loaded profile
	 * @param  string              $form    The SCI declaration form (2072-S, 2072-C-SD)
	 * @param  string              $rowkey  The row key (rents, total_charges, loan_interest, result)
	 * @return array{form: string, box: string, label: string}|null The annexe, box and label of the line, null when unknown
	 */
	public static function sciLine(array $profile, string $form, string $rowkey): ?array
	{
		/** @var mixed $scilines */
		$scilines = $profile['sci_lines'] ?? null;
		if (!is_array($scilines) || !array_key_exists($form, $scilines)) {
			return null;
		}
		/** @var mixed $lines */
		$lines = $scilines[$form];
		if (!is_array($lines) || !array_key_exists($rowkey, $lines)) {
			return null;
		}
		/** @var mixed $line */
		$line = $lines[$rowkey];
		if (!is_array($line) || !array_key_exists('box', $line) || !is_string($line['box'])) {
			return null;
		}
		/** @var mixed $label */
		$label = array_key_exists('label', $line) ? $line['label'] : '';
		$annexe = (array_key_exists('annexe', $lines) && is_string($lines['annexe']) ? $lines['annexe'] : $form);
		return array('form' => $annexe, 'box' => $line['box'], 'label' => (is_string($label) ? $label : ''));
	}
}
