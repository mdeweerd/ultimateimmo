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
 * \file        amort/immoproperty_amort_table.php
 * \ingroup     ultimateimmo
 * \brief       Stored table of an amortissement register of the
 *              fiscal lot (SPECIFICATION.md, Fiscalite section):
 *              the lines are data, one per year of the engagement,
 *              editable line by line, and the fiscal pages render
 *              them as data. The table is stored, never recomputed:
 *              the reports read what is here, the generation of
 *              ImmoPropertyAmort rewrites the table only when the
 *              user runs it.
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__ . '/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT . '/core/class/html.form.class.php';
dol_include_once('/ultimateimmo/class/immoproperty_amort.class.php');
dol_include_once('/ultimateimmo/class/immoproperty_amort_line.class.php');
dol_include_once('/ultimateimmo/lib/ultimateimmo_immoproperty_amort.lib.php');

// Load translation files required by the page
$langs->loadLangs(array("ultimateimmo@ultimateimmo"));

// Get parameters
$id = GETPOSTINT('id');
$lineid = GETPOSTINT('lineid');
$action = GETPOST('action', 'aZ09');

$object = new ImmoPropertyAmort($db);

$permissiontoread = $user->rights->ultimateimmo->amort->read;
$permissiontoadd = $user->rights->ultimateimmo->amort->write;
if (empty($permissiontoread)) {
	accessforbidden();
}

if ($id > 0) {
	$result = $object->fetch($id);
	if ($result <= 0) {
		setEventMessages($object->error, $object->errors, 'errors');
		$id = 0;
	}
}


/*
 * Actions
 */

// The edit of a line: the stored table is data, the correction of a
// line is an update of the line object, never a recomputation.
if ($action == 'updateline' && $permissiontoadd && $lineid > 0) {
	$line = new ImmoPropertyAmortLine($db);
	if ($line->fetch($lineid) > 0 && $line->fk_property_amort == $object->id) {
		$line->opening_base = GETPOSTFLOAT('opening_base');
		$line->deduction = GETPOSTFLOAT('deduction');
		$line->closing_base = GETPOSTFLOAT('closing_base');
		$result = $line->update($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordSaved"), null, 'mesgs');
		} else {
			setEventMessages($line->error, $line->errors, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	}
	$action = '';
}

if ($action == 'deleteline' && $permissiontoadd && $lineid > 0) {
	$line = new ImmoPropertyAmortLine($db);
	if ($line->fetch($lineid) > 0 && $line->fk_property_amort == $object->id) {
		$result = $line->delete($user);
		if ($result > 0) {
			setEventMessages($langs->trans("RecordDeleted"), null, 'mesgs');
		} else {
			setEventMessages($line->error, $line->errors, 'errors');
		}
	} else {
		setEventMessages($langs->trans("ErrorRecordNotFound"), null, 'errors');
	}
	$action = '';
}


/*
 * View
 */

$form = new Form($db);

$title = $langs->trans("ImmoPropertyAmortTable") . ' - ' . $object->ref;
llxHeader('', $title);

$head = immopropertyamortPrepareHead($object);
print dol_get_fiche_head($head, 'table', $langs->trans("ImmoPropertyAmort"), -1, $object->picto);

$table = new ImmoPropertyAmortLine($db);
$lines = $table->fetchAllFromAmort($object->id);

$totdeduction = 0.0;
foreach ($lines as $line) {
	$totdeduction += (float) $line->deduction;
}

print '<div class="div-table-responsive">';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre">';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortYear") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortOpeningBase") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortDeduction") . '</td>';
print '<td class="right">' . $langs->trans("ImmoPropertyAmortClosingBase") . '</td>';
print '<td></td>';
print '</tr>';

foreach ($lines as $line) {
	print '<tr class="oddeven">';
	if ($action == 'editline' && $lineid == $line->id) {
		// One line at a time: the stored table is edited in place,
		// the way the core edits the lines of its objects.
		print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">';
		print '<input type="hidden" name="token" value="' . newToken() . '">';
		print '<input type="hidden" name="action" value="updateline">';
		print '<input type="hidden" name="lineid" value="' . $line->id . '">';
		print '<td class="right">' . (int) $line->period_year . '</td>';
		print '<td class="right"><input type="text" name="opening_base" class="width75 right" value="' . price2num($line->opening_base) . '"></td>';
		print '<td class="right"><input type="text" name="deduction" class="width75 right" value="' . price2num($line->deduction) . '"></td>';
		print '<td class="right"><input type="text" name="closing_base" class="width75 right" value="' . price2num($line->closing_base) . '"></td>';
		print '<td class="right"><input type="submit" class="button small" value="' . $langs->trans("Save") . '">';
		print ' <a class="butAction" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '">' . $langs->trans("Cancel") . '</a>';
		print '</td>';
		print '</form>';
	} else {
		print '<td class="right">' . (int) $line->period_year . '</td>';
		print '<td class="right">' . price($line->opening_base) . '</td>';
		print '<td class="right">' . price($line->deduction) . '</td>';
		print '<td class="right">' . price($line->closing_base) . '</td>';
		print '<td class="right">';
		if ($permissiontoadd) {
			print '<a class="editfielda" href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=editline&amp;token=' . newToken() . '">' . img_edit() . '</a> ';
			print '<a href="' . $_SERVER["PHP_SELF"] . '?id=' . $object->id . '&amp;lineid=' . $line->id . '&amp;action=deleteline&amp;token=' . newToken() . '">' . img_delete() . '</a>';
		}
		print '</td>';
	}
	print '</tr>';
}

print '<tr class="liste_total">';
print '<td class="right">' . $langs->trans("Total") . '</td>';
print '<td></td>';
print '<td class="right">' . price($totdeduction) . '</td>';
print '<td colspan="2"></td>';
print '</tr>';

print '</table>';
print '</div>';

print dol_get_fiche_end();

// End of page
llxFooter();
$db->close();
