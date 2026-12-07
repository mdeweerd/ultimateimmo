<?php
/* Copyright (C) 2017 Laurent Destailleur  <eldy@users.sourceforge.net>
 * Copyright (C) 2018-2021 Philippe GRAND 	<philippe.grand@atoo-net.com>
 * Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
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
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

/**
 *   	\file       immoowner_card.php
 *		\ingroup    ultimateimmo
 *		\brief      Page to create/edit/view immoowner
 */

// Load Dolibarr environment through the bootstrap of the module
require_once __DIR__.'/../core/bootstrap.php';

require_once DOL_DOCUMENT_ROOT.'/core/class/html.formcompany.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formfile.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formprojet.class.php';
dol_include_once('/ultimateimmo/class/immoowner.class.php');
dol_include_once('/ultimateimmo/class/immoowner_type.class.php');
dol_include_once('/ultimateimmo/lib/immoowner.lib.php');

// Load traductions files requiredby by page
$langs->loadLangs(array("ultimateimmo@ultimateimmo", "companies", "other"));

// Get parameters
$id			= GETPOSTINT('id');
$ref        = GETPOST('ref', 'alpha');
$action		= GETPOST('action', 'alpha');
$massaction = GETPOST('massaction', 'alpha');
$lineid     = GETPOSTINT('lineid');
$confirm    = GETPOST('confirm', 'alpha');
$cancel		= GETPOST('cancel', 'aZ09');
$contextpage = GETPOST('contextpage', 'aZ') ? GETPOST('contextpage', 'aZ') : 'immoownercard'; // To manage different context of search
$backtopage = GETPOST('backtopage', 'alpha');
$backtopageforcancel = GETPOST('backtopageforcancel', 'alpha');
$socid 		= GETPOSTINT('socid');

// Initialize technical objects
$object = new ImmoOwner($db);
$extrafields = new ExtraFields($db);
$diroutputmassaction = $conf->ultimateimmo->dir_output . '/temp/massgeneration/' . $user->id;
$hookmanager->initHooks(array('immoownercard', 'globalcard'));     // Note that conf->hooks_modules contains array

// Fetch optionals attributes and labels
$extrafields->fetch_name_optionals_label($object->table_element);

$search_array_options = $extrafields->getOptionalsFromPost($object->table_element, '', 'search_');

// Initialize array of search criterias
$search_all = trim(GETPOST("search_all", 'alpha'));
$search = array();
foreach ($object->fields as $key => $val) {
	if (GETPOST('search_'.$key, 'alpha')) {
		$search[$key] = GETPOST('search_'.$key, 'alpha');
	}
}

if (empty($action) && empty($id) && empty($ref)) {
	$action = 'view';
}

// Load object
include DOL_DOCUMENT_ROOT . '/core/actions_fetchobject.inc.php';  // Must be include, not include_once  // Include fetch and fetch_thirdparty but not fetch_optionals
$permissiontoread = $user->rights->ultimateimmo->read;
$permissiontoadd = $user->rights->ultimateimmo->write; // Used by the include of actions_addupdatedelete.inc.php and actions_lineupdown.inc.php
$permissiontodelete = $user->rights->ultimateimmo->delete || ($permissiontoadd && isset($object->status) && $object->status == $object::STATUS_DRAFT);
$permissionnote = $user->rights->ultimateimmo->write; // Used by the include of actions_setnotes.inc.php
$permissiondellink = $user->rights->ultimateimmo->write; // Used by the include of actions_dellink.inc.php
$upload_dir = $conf->ultimateimmo->multidir_output[empty($object->entity) ? 1 : $object->entity];

/*
 * Actions
 *
 */

$parameters = array();
$reshook = $hookmanager->executeHooks('doActions', $parameters, $object, $action);    // Note that $action and $object may have been modified by some hooks
if ($reshook < 0) {
	setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
}

if (empty($reshook)) {
	$error = 0;

	$backurlforlist = dol_buildpath('/ultimateimmo/owner/immoowner_list.php', 1);

	if (empty($backtopage) || ($cancel && empty($id))) {
		if (empty($backtopage) || ($cancel && strpos($backtopage, '__ID__'))) {
			if (empty($id) && (($action != 'add' && $action != 'create') || $cancel)) $backtopage = $backurlforlist;
			else $backtopage = dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . ($id > 0 ? $id : '__ID__');
		}
	}

	$triggermodname = 'ULTIMATEIMMO_IMMOOWNER_MODIFY'; // Name of trigger action code to execute when we modify record

	// Actions cancel, add, update or delete
	include DOL_DOCUMENT_ROOT . '/core/actions_addupdatedelete.inc.php';

	// Actions when linking object each other
	include DOL_DOCUMENT_ROOT . '/core/actions_dellink.inc.php';

	// Actions when printing a doc from card
	include DOL_DOCUMENT_ROOT . '/core/actions_printing.inc.php';

	// Action to move up and down lines of object
	//include DOL_DOCUMENT_ROOT.'/core/actions_lineupdown.inc.php';

	// Action to build doc
	include DOL_DOCUMENT_ROOT.'/core/actions_builddoc.inc.php';

	if ($action == 'set_thirdparty' && $permissiontoadd) {
		$object->setValueFrom('fk_soc', GETPOSTINT('fk_soc'), '', null, '', 'rowid', $user, 'IMMOOWNER_MODIFY');
	}
	// Action to create and link the thirdparty of the owner from
	// the card (request #23 of demandes.md): the societe reads the
	// name and the contact columns of the owner through the class
	// method, so the free-text societe column never duplicates
	// what the thirdparty already carries.
	if ($action == 'createthirdparty' && $permissiontoadd && $id > 0) {
		if ($object->fetch($id) > 0) {
			$socidcreated = $object->createThirdparty($user);
			if ($socidcreated > 0) {
				setEventMessages($langs->trans("ImmoOwnerThirdpartyCreated"), null);
			} elseif ($socidcreated == 0) {
				setEventMessages($langs->trans("ImmoOwnerThirdpartyExists"), null, 'warnings');
			} else {
				setEventMessages($object->error, $object->errors, 'errors');
			}
		}
		$action = '';
	}
	if ($action == 'classin' && $permissiontoadd) {
		$object->setProject(GETPOSTINT('projectid'));
	}

	// Actions to send emails
	$triggersendname = 'IMMOOWNER_SENTBYMAIL';
	$autocopy = 'MAIN_MAIL_AUTOCOPY_IMMOOWNER_TO';
	$trackid = 'immoowner' . $object->id;
	include DOL_DOCUMENT_ROOT . '/core/actions_sendmails.inc.php';
}

/*
 * View
 *
 * Put here all code to build page
 */

$form = new Form($db);
$formfile = new FormFile($db);
$formproject = new FormProjets($db);
$formcompany = new FormCompany($db);

llxHeader('', $langs->trans('ImmoOwner'), '');

// Part to create
if ($action == 'create') {
	if (empty($permissiontoadd)) {
		accessforbidden($langs->trans('NotEnoughPermissions'), 0, 1);
		// @phpstan-ignore deadCode.unreachable
		exit;
	}
	print load_fiche_titre($langs->trans("NewObject", $langs->transnoentitiesnoconv("ImmoOwner")), '', 'object_' . $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="add">';
	if ($backtopage) {
		print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
	}
	if ($backtopageforcancel) {
		print '<input type="hidden" name="backtopageforcancel" value="'.$backtopageforcancel.'">';
	}

	print dol_get_fiche_head(array(), '');

	// Set some default values
	//if (! GETPOSTISSET('fieldname')) $_POST['fieldname'] = 'myvalue';

	print '<table class="border centpercent tableforfieldcreate">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_add.tpl.php';

	// Other attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_add.tpl.php';

	print '</table>' . "\n";

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel("Create");

	print '</form>';
}

// Part to edit record
if (($id || $ref) && $action == 'edit') {
	print load_fiche_titre($langs->trans("ImmoOwner"), '', 'object_' . $object->picto);

	print '<form method="POST" action="' . $_SERVER["PHP_SELF"] . '">';
	print '<input type="hidden" name="token" value="' . newToken() . '">';
	print '<input type="hidden" name="action" value="update">';
	print '<input type="hidden" name="id" value="' . $object->id . '">';
	if ($backtopage) {
		print '<input type="hidden" name="backtopage" value="'.$backtopage.'">';
	}
	if ($backtopageforcancel) {
		print '<input type="hidden" name="backtopageforcancel" value="'.$backtopageforcancel.'">';
	}

	print dol_get_fiche_head();

	print '<table class="border centpercent tableforfieldedit">' . "\n";

	// Common attributes
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_edit.tpl.php';

	// Other attributes
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_edit.tpl.php';

	print '</table>';

	print dol_get_fiche_end();

	print $form->buttonsSaveCancel();

	print '</form>';
}

// Part to show record
if ($object->id > 0 && (empty($action) || ($action != 'edit' && $action != 'create'))) {
	$res = $object->fetch_optionals();

	$head = immoownerPrepareHead($object);
	print dol_get_fiche_head($head, 'card', $langs->trans("ImmoOwner"), -1, 'user');

	$formconfirm = '';

	// Confirmation to delete
	if ($action == 'delete') {
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('DeleteImmoOwner'), $langs->trans('ConfirmDeleteImmoOwner'), 'confirm_delete', '', 0, 1);
	}
	// Confirmation to delete line
	if ($action == 'deleteline') {
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id . '&lineid=' . $lineid, $langs->trans('DeleteLine'), $langs->trans('ConfirmDeleteLine'), 'confirm_deleteline', '', 0, 1);
	}
	// Clone confirmation
	if ($action == 'clone') {
		// Create an array for form
		$formquestion = array();
		$formconfirm = $form->formconfirm($_SERVER["PHP_SELF"] . '?id=' . $object->id, $langs->trans('CloneImmoOwner'), $langs->trans('ConfirmCloneImmoOwner', $object->ref), 'confirm_clone', $formquestion, 'yes', 1);
	}

	// Call Hook formConfirm
	$parameters = array('formConfirm' => $formconfirm, 'lineid' => $lineid);
	$reshook = $hookmanager->executeHooks('formConfirm', $parameters, $object, $action); // Note that $action and $object may have been modified by hook
	if (empty($reshook)) {
		$formconfirm .= $hookmanager->resPrint;
	} elseif ($reshook > 0) {
		$formconfirm = $hookmanager->resPrint;
	}

	// Print form confirm
	print $formconfirm;


	// Object card
	// ------------------------------------------------------------
	$linkback = '<a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_list.php', 1) . '?restore_lastsearch_values=1' . (!empty($socid) ? '&socid=' . $socid : '') . '">' . $langs->trans("BackToList") . '</a>';

	$soc = new Societe($db);
	if ($socid > 0)
		$res = $soc->fetch($socid);

	// The copropriete shares of the owner read in one query for
	// the banner and the tables below: the memberships (the lots
	// the owner carries on the properties of another owner, the
	// SCI of an associe the usual case) and the associes (the lots
	// the other owners carry on its own properties).
	$memberships = $object->fetchMemberships();
	if ($memberships === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$memberships = array();
	}

	$morehtmlref = '<div class="refidno">';

	// Thirdparty
	$morehtmlref .= '<br>' . $langs->trans('ThirdParty') . ' : ' . (is_object($object->thirdparty) ? $object->thirdparty->getNomUrl(1) : '');
	if (empty($conf->global->MAIN_DISABLE_OTHER_LINK) && is_object($object->thirdparty) && $object->thirdparty->id > 0) $morehtmlref .= ' (<a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_list.php', 1) . '?socid=' . $object->thirdparty->id . '&search_fk_soc=' . urlencode((string) $object->thirdparty->id) . '">' . $langs->trans("OtherProperties") . '</a>)';
	// Project
	if (!empty($conf->projet->enabled)) {
		$langs->load("projects");
		$morehtmlref .= '<br>' . $langs->trans('Project') . ' ';
		if ($user->rights->ultimateimmo->write) {
			if ($action != 'classify') {
				$morehtmlref .= '<a href="' . $_SERVER['PHP_SELF'] . '?action=classify&amp;id=' . $object->id . '">' . img_edit($langs->transnoentitiesnoconv('SetProject')) . '</a> : ';
				if ($action == 'classify') {
					//$morehtmlref.=$form->form_project($_SERVER['PHP_SELF'] . '?id=' . $object->id, $object->fk_soc, $object->fk_project, 'projectid', 0, 0, 1, 1);
					$morehtmlref .= '<form method="post" action="' . $_SERVER['PHP_SELF'] . '?id=' . $object->id . '">';
					$morehtmlref .= '<input type="hidden" name="action" value="classin">';
					$morehtmlref .= '<input type="hidden" name="token" value="' . $_SESSION['newtoken'] . '">';
					$morehtmlref .= $formproject->select_projects($object->fk_soc, $object->fk_project, 'projectid', 0, 0, 1, 0, 1, 0, 0, '', 1);
					$morehtmlref .= '<input type="submit" class="button valignmiddle" value="' . $langs->trans("Modify") . '">';
					$morehtmlref .= '</form>';
				} else {
					$morehtmlref .= $form->form_project($_SERVER['PHP_SELF'] . '?id=' . $object->id, $object->fk_soc, $object->fk_project, 'none', 0, 0, 0, 1);
				}
			}
		} else {
			if (!empty($object->fk_project)) {
				$proj = new Project($db);
				$proj->fetch($object->fk_project);
				$morehtmlref .= '<a href="' . DOL_URL_ROOT . '/projet/card.php?id=' . $object->fk_project . '" title="' . $langs->trans('ShowProject') . '">';
				$morehtmlref .= $proj->ref;
				$morehtmlref .= '</a>';
			} else {
				$morehtmlref .= '';
			}
		}
	}

	// The SCIs the owner is an associe of read in the banner:
	// one link each, the shares tables below carry the detail.
	if (count($memberships) > 0) {
		$coseen = array();
		$colinks = array();
		foreach ($memberships as $membership) {
			if (!isset($coseen[$membership['coid']])) {
				$coseen[$membership['coid']] = true;
				$colabel = $membership['coname'] !== '' ? $membership['coname'] : $membership['coref'];
				$colinks[] = '<a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . $membership['coid'] . '">' . dol_escape_htmltag($colabel) . '</a>';
			}
		}
		$morehtmlref .= '<br>' . $langs->trans('ImmoOwnerAssocieOf') . ' : ' . join(', ', $colinks);
	}
	$morehtmlref .= '</div>';

	dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);

	print '<div class="fichecenter">';
	print '<div class="fichehalfleft">';
	print '<div class="underbanner clearboth"></div>';
	print '<table class="border centpercent tableforfield">' . "\n";

	// Common attributes
	//$keyforbreak='fieldkeytoswitchonsecondcolumn';	// We change column just before this field
	//unset($object->fields['fk_project']);				// Hide field already shown in banner
	//unset($object->fields['fk_soc']);					// Hide field already shown in banner
	//$keyforbreak = 'address';
	include DOL_DOCUMENT_ROOT.'/core/tpl/commonfields_view.tpl.php';

	// Other attributes. Fields from hook formObjectOptions and Extrafields.
	include DOL_DOCUMENT_ROOT . '/core/tpl/extrafields_view.tpl.php';

	print '</table>';
	print '</div>';
	print '<div class="fichehalfright">';
	print '<div class="underbanner clearboth"></div>';

	// The copropriete memberships of the owner: the lots it
	// carries on the properties of another owner, the SCI of an
	// associe the usual case, with their links and their
	// tantiemes.
	if (count($memberships) > 0) {
		print load_fiche_titre($langs->trans('ImmoOwnerAssocieOf'), '', '');
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans('ImmoOwnerCoOwner') . '</td>';
		print '<td>' . $langs->trans('ImmoProperty') . '</td>';
		print '<td>' . $langs->trans('ImmoCoproLot') . '</td>';
		print '<td class="right">' . $langs->trans('ImmoCoproLotTantiemes') . '</td>';
		print '</tr>';
		foreach ($memberships as $membership) {
			$colabel = $membership['coname'] !== '' ? $membership['coname'] : $membership['coref'];
			print '<tr>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/owner/immoowner_card.php', 1) . '?id=' . $membership['coid'] . '">' . dol_escape_htmltag($colabel) . '</a></td>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_card.php', 1) . '?id=' . $membership['propertyid'] . '">' . dol_escape_htmltag($membership['propertyref']) . '</a></td>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/copro/immocoprolot_card.php', 1) . '?id=' . $membership['lotid'] . '">' . dol_escape_htmltag($membership['lotref']) . '</a></td>';
			print '<td class="right">' . (int) $membership['tantiemes'] . ' / ' . (int) $membership['totaltantiemes'] . '</td>';
			print '</tr>';
		}
		print '</table>';
	}

	// The properties of the owner with their renters: the five
	// first, the label opening the property card, every renter of a
	// property in the same cell on its own line with the balance of
	// its account beside it, the SeeAll links opening the property
	// list filtered on the record and the renter list filtered on
	// its leases.
	$ownerproperties = $object->fetchProperties();
	if ($ownerproperties === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$ownerproperties = array();
	}
	$propertyrenters = $object->fetchPropertyRenters();
	if ($propertyrenters === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$propertyrenters = array();
	}
	if (count($ownerproperties) > 0) {
		$morehtmlseeproperties = dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-list-alt imgforviewmode', dol_buildpath('/ultimateimmo/property/immoproperty_list.php', 1) . '?search_fk_owner=' . $object->id);
		$morehtmlseeproperties .= ' ' . dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-list-alt imgforviewmode', dol_buildpath('/ultimateimmo/renter/immorenter_list.php', 1) . '?ownerid=' . $object->id);
		print load_fiche_titre($langs->trans('ImmoOwnerPropertiesAndRenters'), $morehtmlseeproperties, '');
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans('ImmoProperty') . '</td>';
		print '<td>' . $langs->trans('Label') . '</td>';
		print '<td>' . $langs->trans('ImmoRenter') . '</td>';
		print '<td class="right">' . $langs->trans('ImmoRenterBalance') . '</td>';
		print '</tr>';
		foreach (array_slice($ownerproperties, 0, 5) as $ownerproperty) {
			$propertylabel = $ownerproperty['propertylabel'] !== '' ? $ownerproperty['propertylabel'] : $ownerproperty['propertyref'];
			$renterlinks = array();
			$renterbalances = array();
			foreach ($propertyrenters as $propertyrenter) {
				if ((int) $propertyrenter['propertyid'] !== (int) $ownerproperty['propertyid']) {
					continue;
				}
				$renterlabel = $propertyrenter['rentername'] !== '' ? $propertyrenter['rentername'] : $propertyrenter['renterref'];
				$renterlinks[] = '<a href="' . dol_buildpath('/ultimateimmo/renter/immorenter_card.php', 1) . '?id=' . $propertyrenter['renterid'] . '">' . dol_escape_htmltag($renterlabel) . '</a>';
				$renterbalance = (float) $propertyrenter['balance'];
				$renterbalancetext = price($renterbalance);
				if ($renterbalance < 0.0) {
					$renterbalancetext = '<span class="error">' . $renterbalancetext . '</span>';
				}
				$renterbalances[] = $renterbalancetext;
			}
			print '<tr>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_card.php', 1) . '?id=' . $ownerproperty['propertyid'] . '">' . dol_escape_htmltag($ownerproperty['propertyref']) . '</a></td>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_card.php', 1) . '?id=' . $ownerproperty['propertyid'] . '">' . dol_escape_htmltag($propertylabel) . '</a></td>';
			print '<td>' . (count($renterlinks) > 0 ? implode('<br>', $renterlinks) : '&nbsp;') . '</td>';
			print '<td class="right">' . (count($renterbalances) > 0 ? implode('<br>', $renterbalances) : '&nbsp;') . '</td>';
			print '</tr>';
		}
		print '</table>';
	}

	// The buildings of the owner: every building of the
	// properties it owns, with the links to the building and the
	// property cards, read above the events the way the shares
	// do.
	$ownerbuildings = $object->fetchBuildings();
	if ($ownerbuildings === -1) {
		setEventMessages($object->error, $object->errors, 'errors');
		$ownerbuildings = array();
	}
	if (count($ownerbuildings) > 0) {
		print load_fiche_titre($langs->trans('ImmoOwnerBuildings'), '', '');
		print '<table class="noborder centpercent">';
		print '<tr class="liste_titre">';
		print '<td>' . $langs->trans('Building') . '</td>';
		print '<td>' . $langs->trans('ImmoProperty') . '</td>';
		print '</tr>';
		foreach ($ownerbuildings as $ownerbuilding) {
			$buildinglabel = $ownerbuilding['buildinglabel'] !== '' ? $ownerbuilding['buildinglabel'] : '#' . $ownerbuilding['buildingid'];
			print '<tr>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/building/immobuilding_card.php', 1) . '?id=' . $ownerbuilding['buildingid'] . '">' . dol_escape_htmltag($buildinglabel) . '</a></td>';
			print '<td><a href="' . dol_buildpath('/ultimateimmo/property/immoproperty_card.php', 1) . '?id=' . $ownerbuilding['propertyid'] . '">' . dol_escape_htmltag($ownerbuilding['propertyref']) . '</a></td>';
			print '</tr>';
		}
		print '</table>';
	}

	// The renters of a record without any property of its own: the
	// leases of the owner hang on the properties of another owner,
	// the renters of its rentals read their own table then.
	if (count($ownerproperties) == 0) {
		$ownerrenters = $object->fetchRenters();
		if ($ownerrenters === -1) {
			setEventMessages($object->error, $object->errors, 'errors');
			$ownerrenters = array();
		}
		if (count($ownerrenters) > 0) {
			$morehtmlseerenters = dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-list-alt imgforviewmode', dol_buildpath('/ultimateimmo/renter/immorenter_list.php', 1) . '?ownerid=' . $object->id);
			print load_fiche_titre($langs->trans('ImmoOwnerRenters'), $morehtmlseerenters, '');
			print '<table class="noborder centpercent">';
			print '<tr class="liste_titre">';
			print '<td>' . $langs->trans('ImmoRenter') . '</td>';
			print '<td>' . $langs->trans('Ref') . '</td>';
			print '</tr>';
			foreach (array_slice($ownerrenters, 0, 5) as $ownerrenter) {
				$renterlabel = $ownerrenter['rentername'] !== '' ? $ownerrenter['rentername'] : $ownerrenter['renterref'];
				print '<tr>';
				print '<td><a href="' . dol_buildpath('/ultimateimmo/renter/immorenter_card.php', 1) . '?id=' . $ownerrenter['renterid'] . '">' . dol_escape_htmltag($renterlabel) . '</a></td>';
				print '<td>' . dol_escape_htmltag($ownerrenter['renterref']) . '</td>';
				print '</tr>';
			}
			print '</table>';
		}
	}

	print '</div>';
	print '</div>';

	print '<div class="clearboth"></div>';

	print dol_get_fiche_end();


		// Buttons for actions
	if ($action != 'presend' && $action != 'editline') {
		print '<div class="tabsAction">' . "\n";
		$parameters = array();
		$reshook = $hookmanager->executeHooks('addMoreActionsButtons', $parameters, $object, $action);    // Note that $action and $object may have been modified by hook
		if ($reshook < 0) {
			setEventMessages($hookmanager->error, $hookmanager->errors, 'errors');
		}

		if (empty($reshook)) {
			// Send
			if (empty($user->socid)) {
				print dolGetButtonAction($langs->trans('SendMail'), '', 'default', $_SERVER["PHP_SELF"].'?id='.$object->id.'&action=presend&mode=init&token='.newToken().'#formmailbeforetitle');
			}

			print dolGetButtonAction($langs->trans('Modify'), '', 'default', $_SERVER["PHP_SELF"].'?id='.$object->id.'&action=edit&token='.newToken(), '', $permissiontoadd);

			// The thirdparty of the owner reads its own creation
			// button when the card carries none yet (request #23 of
			// demandes.md).
			if ((int) $object->fk_soc <= 0 && !empty($user->rights->societe->creer)) {
				print dolGetButtonAction($langs->trans('ImmoOwnerCreateThirdparty'), '', 'default', $_SERVER["PHP_SELF"].'?id='.$object->id.'&action=createthirdparty&token='.newToken(), '', $permissiontoadd);
			}

			// Clone
			print dolGetButtonAction($langs->trans('ToClone'), '', 'default', $_SERVER['PHP_SELF'].'?id='.$object->id.(!empty($object->fk_soc)?'&socid='.$object->fk_soc:'').'&action=clone&object=immoowner&token='.newToken(), '', $permissiontoadd);

			print dolGetButtonAction($langs->trans('Delete'), '', 'delete', $_SERVER['PHP_SELF'].'?id='.$object->id.'&action=delete&token='.newToken(), '', $permissiontodelete || ($object->status == $object::STATUS_DRAFT && $permissiontoadd));

			// The demo entries of the fiscalite part 2: the demo
			// extrafield marks the records of the demo test case,
			// and activates here the removal of the record and
			// its dependencies on the demo page.
			if (!empty($object->array_options['options_demo'])) {
				print dolGetButtonAction($langs->trans('ImmoFiscalDemoDelete'), '', 'delete', dol_buildpath('/ultimateimmo/fiscal/immodemo.php', 1).'?id='.$object->id.'&action=deletedemo&token='.newToken(), '', $permissiontodelete);
			}

		}
		print '</div>' . "\n";
	}


	// Select mail models is same action as presend
	if (GETPOST('modelselected', 'alpha')) {
		$action = 'presend';
	}

	if ($action != 'presend') {
		print '<div class="fichecenter"><div class="fichehalfleft">';
		print '<a name="builddoc"></a>'; // ancre

		$includedocgeneration = 0;

		// @phpstan-ignore if.alwaysFalse
		if ($includedocgeneration) {
			$objref = dol_sanitizeFileName($object->ref);
			$relativepath = 'owner/'.$objref.'.pdf';
			$filedir = $conf->ultimateimmo->dir_output.$relativepath;
			$urlsource = $_SERVER["PHP_SELF"]."?id=".$object->id;
			$genallowed = $permissiontoread; // If you can read, you can build the PDF to read content
			$delallowed = $permissiontoadd; // If you can create/edit, you can remove a file on card
			// The object travels to showdocuments: the core lists
			// the files of the record through its table element
			// (the warning of files.lib.php on a null object).
			print $formfile->showdocuments('ultimateimmo:ImmoOwner', 'owner/'.$objref, $filedir, $urlsource, $genallowed, $delallowed, $object->model_pdf, 1, 0, 0, 28, 0, '', '', '', $langs->defaultlang, '', $object);
		}

				// Show links to link elements
		$linktoelem = $form->showLinkToObjectBlock($object, null, array('immoowner'));
		$somethingshown = $form->showLinkedObjectBlock($object, $linktoelem);


		print '</div>';

		// The latest events of the owner read under the buttons of
		// the card, the agenda entries of the record, the agenda
		// tab carrying the full list.
		print '<div class="fichehalfright">';
		print '<div class="underbanner clearboth"></div>';
		$MAXEVENT = 10;
		$morehtmlcenter = dolGetButtonTitle($langs->trans('SeeAll'), '', 'fa fa-list-alt imgforviewmode', dol_buildpath('/ultimateimmo/owner/immoowner_agenda.php', 1) . '?id=' . $object->id);
		include_once DOL_DOCUMENT_ROOT . '/core/class/html.formactions.class.php';
		$formactions = new FormActions($db);
		$somethingshown = $formactions->showactions($object, $object->element . '@' . $object->module, (is_object($object->thirdparty) ? $object->thirdparty->id : 0), 1, '', $MAXEVENT, '', $morehtmlcenter);

		print '</div></div>';
	}

	//Select mail models is same action as presend
	if (GETPOST('modelselected', 'alpha')) {
		$action = 'presend';
	}

	// Presend form
	$modelmail = 'immoowner';
	$defaulttopic = 'InformationMessage';
	$diroutput = $conf->ultimateimmo->dir_output . '/owner';
	$trackid = 'immo' . $object->id;

	include DOL_DOCUMENT_ROOT . '/core/tpl/card_presend.tpl.php';
}

// End of page
llxFooter();
$db->close();
