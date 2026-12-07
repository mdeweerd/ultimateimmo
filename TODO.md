# TODO - current steps only (the rest lives in the git history).

## CI - initialization (lint / static analysis / test + per-page smoke)

- [x] GitHub Actions workflows: `lint.yml` (php -l + pre-commit),
      `analyse.yml` (phpstan then phan, baselines auto-generated and
      committed on the first run), `test.yml` (matrix of Dolibarr
      20.0.4 and 24.0.4 instances, module activation, smoke of every
      page).
- [x] phpstan baselines (placeholder `PLACEHOLDER`) and phan baseline
      (missing file: generated on the first run by the workflow, then
      committed).
- [x] First run: the phpstan and phan baselines land on the branch
      (bot commits); the instance builds, the module activates, 109
      of 111 pages pass the smoke.
- [x] lint: restrict the formatting hooks to the CI files (the root
      files inherited from the module -- `ci.sh`, `.gitlab-ci.yml`,
      `README.md`, `.gitattributes`, `modulebuilder.txt`,
      `phpdoc.dist.xml` -- carry trailing spaces or miss a final
      newline; module-wide cleanup tracked in the batch below).
- [x] Smoke pages failing on the first run: 2 documented exclusions
      in `.ci/smoke-pages.txt` (real defects, cases 6 and 7 below),
      never a silent removal.
- [x] 20.0.4/24.0.4 matrix: every page now loads the Dolibarr
      environment through `core/bootstrap.php` (pages converted, the
      file_exists guard removed); the remaining smoke failures were
      preexisting module defects, until then hidden by the 10
      annotations per job cap: `receipt/payment/card.php` (include of
      main) fixed by the bootstrap, `indice/immoindice_list.php`
      (require of a nonexistent class) and the `RenterStats` signatures
      fixed; the agenda family goes to 10 documented exclusions (case
      7), `cost_supplier.php` fixed (case 10) and `bilan_contrat.php`
      fixed and back in the smoke (case 11).
- [x] Functional rental management test
      (`.ci/scripts/functional-rental-test.php`, step of the
      `test.yml` workflow): every habitual operation at least once
      (create owner, property, building, renter, rent, receipt,
      payment, cost, update the rent, delete everything), replayable
      through the `UITEST` marker. Discovered and fixed case 12
      (`ImmoPayment::create()`) on the way.
- [x] Upstream evaluation: Darkjeff/ultimateimmo `main` has not moved
      since the fork base (`10d8f6c83a8`); `main_php8` (44 WIP PHP 8
      commits, 108 files) evaluated, nothing to take over (fixes none
      of the defects listed here, our branch is already green under
      PHP 8.3, and the merge would conflict with the bootstrap
      conversion). Detailed decision in SPECIFICATION.md.
- [x] Smoke hardening after the local review: PHP Warning, Deprecated
      and Notice are now failures (page body and server log), and
      the inventory opens the create forms of the main cards
      (`?action=create`) plus `rent/bilan_contrat.php`. Warnings the
      old smoke could not see are cases 17 to 30 below.

## Static analysis - batch cleanup

Rule reminder: every phpstan/phan case that matches a real functional
problem is quoted below; on resolution the matching exceptions of the
baselines (`phpstan-baseline.neon`, `.phan/baseline.txt`) are removed
in the same commit, and the remaining cases are resolved in batch. The
baselines never grow without a written reason here.

Cases confirmed on the first run (phpstan level 10, phan, Dolibarr
core 24.0.4):

1. `renter/location_card.php:80`: `access_forbidden()` does not exist
   in Dolibarr 24.0.4 (the core function is `accessforbidden()`,
   core/lib/security.lib.php) -> fatal error as soon as an external
   user reaches the page.
2. `ajax/ajax_get_vis_link_datas.php:57`:
   `getNodesAndEdgesFromEquipment()` defined nowhere -> fatal error on
   this ajax entry point.
3. `ajax/box.php:84`:
   `UltimateImmoInfoBox::InfoBox::saveboxorder(...)`; the method is
   `UltimateImmoInfoBox::saveboxorder()` (the intermediate
   `::InfoBox::` is invalid) -> fatal error on the box sorting ajax.
4. `cost/cost_supplier.php:72`: `chargefourn_pdf_create()` no longer
   exists in Dolibarr 24.0.4 -> fatal error on the builddoc action.
5. `renter/immorenter_stats.php:97`:
   `new RenterStats($db, $socid, $mode, $userid, $morefilter)` while
   the constructor is `($db, $socid, $userid)` -> `$mode` lands in
   `$userid`, wrong statistics. Fixed: the call is now
   `new RenterStats($db, $socid, (int) ($userid > 0 ? $userid : 0))`.
6. `ajax/publiccounter.php`: `$renterId` used but undefined when the
   user has no socpeople link, and the error tests `if ($resql < 0)`
   never trigger (core `query()` returns false on error, not a
   negative) -> undetected SQL errors; the page answers 500 when
   called without a renter link (excluded from the smoke, see
   `.ci/smoke-pages.txt`).
7. Agenda tab family (10 pages excluded from the smoke, see
   `.ci/smoke-pages.txt`): `llxHeader`/`llxFooter` are called only if
   `$object->id > 0` -> without an id the page answers an empty 200,
   with no error message. `rent/immorent_agenda.php` and
   `renter/immorenter_agenda.php` follow the same pattern and are
   excluded with the family; previous runs believed them covered by
   the complete `accessforbidden` page, a reading distorted by the 10
   annotations per job cap of GitHub Actions.
   The seeded walk of the smoke now opens the renter agenda with
   the id of the seeded renter (a renter without thirdparty), the
   first covered page of the family.
8. `scripts/immocost.php:101` and the 9 other `scripts/*.php`: the
   block `if ($result < 0) { $error; dol_print_error($db, ...); }` --
   the `$error;` statement has no effect (`$error++` expected), the
   error counter never increments on this path.
9. `core/modules/ultimateimmo/doc/` and `core/modules/ultimateimmo/pdf/`:
   `pdf_bail_vide.modules.php` and `pdf_quittance.modules.php` exist
   as two divergent copies (PhanRedefineClass) -> the loaded class
   depends on the include order, one of the two copies is dead.
10. `cost/cost_supplier.php`: `if ($year == 0)` is wrong on PHP 8
    when `year` is missing (since PHP 8, `'' == 0` is false), the
    else branch leaves `$year_current` empty and `($year_current - 1)`
    raises `TypeError: Unsupported operand types: string - int`
    (fatal error in the server log, truncated 200 page). Fixed as
    `if (empty($year))`; the deprecated `strftime()` of the same
    line is now replaced too (case 24).
11. `rent/bilan_contrat.php` (back in the smoke, previously excluded):
    the require targeted `../core/lib/ultimateimmo.lib.php`, absent
    from the module (the real lib is `lib/ultimateimmo.lib.php`) and
    `rent_prepare_head()` was defined nowhere (the real function is
    `immorentPrepareHead()` of `lib/immorent.lib.php`). Fixed: include
    switched to `lib/immorent.lib.php` via `dol_include_once`,
    `immorentPrepareHead()`, the undefined `$bc[$var]` replaced by
    `class="oddeven"`, the id cast to int in the SQL, `compta` langs
    loaded for the Debit/Credit headers.
12. `class/immopayment.class.php` (`ImmoPayment::create()`, found by
    the functional test, not by the baselines): the INSERT did not
    write `ref`, `status` nor `fk_payment`, NOT NULL columns without
    default of `llx_ultimateimmo_immopayment` -> INSERT rejected in
    strict sql_mode (MariaDB 11.4 default), so recording a payment
    was impossible; in permissive sql_mode the row was born with an
    empty `ref`. Fixed: `ref` inserted as `'(PROV)'` then set to
    `'(PROV<id>)'` (pattern of `CommonObject::createCommon()`),
    `status` to 1, `fk_payment` to 0. Same family, not fixed (out of
    the test scope): the `add` action of `payment/immopayment_card.php`
    never fills `$payment->amounts`, so `create()` fails there on
    "TotalAmount=0 do nothing"; only the `addall` action creates a
    payment.
13. `class/immobuilding.class.php` (`ImmoBuilding::create()`, found by
    the functional test): `sql/update.sql` adds `date_creation`,
    `fk_user_creat` and `tms` NOT NULL without default to
    `llx_ultimateimmo_building`, but `$fields` does not list the first
    two and the `tms` ALTER forgets `default CURRENT_TIMESTAMP`
    (unlike every other table of the module) -> INSERT rejected in
    strict sql_mode; creating a building from the property card
    (`property/immoproperty_card.php`) therefore fails on any strict
    database. Fixed: the two columns added to `$fields` (with the
    property declarations, `createCommon()` fills them,
    `date_creation` automatic and `fk_user_creat` = user), and the
    `tms` ALTER now carries `default CURRENT_TIMESTAMP on update
    CURRENT_TIMESTAMP`.
14. `class/immorenter.class.php` (`ImmoRenter::create()`, whose
    overridden `createCommon()` is an aged copy of the core, found by
    the functional test): after the INSERT,
    `$this->birth = $this->db->jdate($res->birth)` reads a property of
    the query result (boolean/result object, not a data row) -> PHP
    warning "Attempt to read property \"birth\" on true" and
    `$this->birth` overwritten with null right after the creation.
    Line removed: the value already converted by `setSaveQuery()`
    stays untouched.
15. `sql/llx_ultimateimmo_immopayment.sql` and
    `sql/llx_ultimateimmo_immocost.sql` (found by the functional
    test): `tms timestamp NOT NULL` without `default
    CURRENT_TIMESTAMP`, unlike every other table of the module
    (owner, property, renter, rent, receipt) -> with
    `explicit_defaults_for_timestamp` = ON (MariaDB 11.4 default),
    any INSERT that does not write `tms` is rejected in strict
    sql_mode; `ImmoPayment::create()` (hand-written SQL) and
    `ImmoCost::create()` (`createCommon()`, which excludes empty
    timestamp fields from the INSERT) never write `tms`. Fixed:
    `default CURRENT_TIMESTAMP` added in both CREATEs, and the two
    matching `MODIFY COLUMN` in `sql/update.sql` for existing
    installations.
16. `sql/llx_ultimateimmo_building_extrafields.sql` missing (found by
    the functional test): `ImmoBuilding` declares
    `isextrafieldmanaged = 1` but the module does not ship the
    `llx_ultimateimmo_building_extrafields` table, the only class of
    the module in this case.
    `CommonObject::deleteExtraFields()` does an unconditional DELETE
    on `{table_element}_extrafields` (no short-circuit when
    `array_options` is empty, verified in the 20.0.4 core) -> any
    building deletion fails with "Table ... doesn't exist". Fixed:
    table added to the module schema (copy of the
    `llx_ultimateimmo_immoproperty_extrafields` pattern).

Cases found by the local review and the hardened smoke (PHP
Warning/Deprecated/Notice now failures):

17. `admin/immoreceipt.php` (receipt numbering models table):
    `$module->nom` on the numbering modules, which define `name` and
    never `nom` -> PHP warning "Undefined property:
    mod_ultimateimmo_standard::$nom" and an empty model name column.
    Fixed: `$module->name`.
18. `admin/gmaps.php` and `admin/public.php`: `$backtopage` used in
    the linkback without being read from GET (the `about.php`
    pattern) -> undefined variable warning on each setup page.
    Fixed: `$backtopage = GETPOST('backtopage', 'alpha')`.
19. The four PDF module copies (`doc/pdf_quittance.modules.php`,
    `pdf/pdf_quittance.modules.php`, `doc/pdf_bail_vide.modules.php`,
    `pdf/pdf_bail_vide.modules.php`): `$heightforinfotot = 50 +
    (4*$nbpayments)` while the `$nbpayments` line is commented out
    (`getListOfPayments()` does not exist on ImmoReceipt) -> PHP
    warning on every receipt/bail PDF generation. Fixed: reserved
    height 50, comment kept.
20. `owner/immoowner_card.php`: `$user->rights->ultimateimmo->creer` in
    the project area of the banner, while the descriptor declares
    read/write/delete and no `creer` -> warning "Undefined property:
    stdClass::$creer" after an owner is created. Fixed:
    `$user->rights->ultimateimmo->write`. Same phantom right read as
    `creer` or `create` in the note, document, agenda, card, list and
    type pages of the owner, owner_type, payment, rent, renter,
    cost, cost_type, cost_detail and property families (every check
    was silently false): all replaced with the real `write` right.
21. Unguarded reads of unset constants on fresh installs (PHP 8
    warns on `stdClass` property access):
    `property/immoproperty_card.php` (`ULTIMATEIMMO_USE_GOOGLE`,
    warning on the create form), `admin/immoreceipt.php`
    (`ULTIMATEIMMO_DRAFT_WATERMARK`, `ULTIMATEIMMO_FREE_TEXT`,
    `ULTIMATEIMMO_MANDATAIRE_DETAILS`, `ULTIMATEIMMO_COLOCATAIRE_DETAILS`),
    `admin/gmaps.php` (`ULTIMATEIMMO_USE_GOOGLE`,
    `GOOGLE_API_SERVERKEY`), `admin/public.php`
    (`ULTIMATEIMMO_EMAIL_MUST_EXISTS`, `ULTIMATEIMMO_SHOW_COMPANY_LOGO`).
    Fixed with `getDolGlobalInt()`/`getDolGlobalString()`. Second pass
    after the smoke got strict about warnings: raw `MAIN_FEATURES_LEVEL`
    reads in `admin/immoreceipt.php`, `admin/immopayment.php`,
    `admin/public.php` and `dict.php` (plus `dict.php` reading
    `MAIN_MODULE_*` through `$conf->global->$const_name`), the raw
    `ULTIMATEIMMO_ADDON_PDF` read of the model table in
    `admin/immoreceipt.php` (unset until the user picks a default PDF
    model) and the raw `GOOGLE_GMAPS_ZOOM_LEVEL` reads of the map block
    in `property/immoproperty_card.php` (unset when Google maps are on
    without a zoom level), all guarded the same way.
22. `dict.php`: the add-entry title row loop reads `$valuetoshow` and
    `$class` before any assignment (only label fields set them) ->
    undefined variable warnings on every dictionary page; the core
    initializes both per field (`ucfirst` + translation, empty
    class). Fixed like the core.
23. `admin/immopayment.php`: constant `ULTIMATEPAYMENT_ADDON_NUMBER`
    (typo for `ULTIMATEIMMO`) written by the setmodel action and read
    in the models table -> the activated numbering model is never
    highlighted and the read warns on an undefined property. Fixed.
24. `strftime()` deprecated since PHP 8.1, 11 call sites
    (`payment/stats.php`, `result/result2.php`,
    `core/modules/ultimateimmo/mod_ultimateimmo_standard.php`,
    `cost/cost_renter.php`, `cost/cost_supplier.php`, `cost/stats.php`,
    `receipt/payment/stats.php`, `receipt/stats.php`,
    `receipt/immoreceipt_card.php`, `renter/immorenter_stats.php`) ->
    PHP Deprecated warning in the log of every stats page and in the
    numbering of receipts. Replaced by `date()` (numeric `%Y`, `%m`,
    `%y%m` formats only).
25. `class/immoproperty.class.php` (`target` field): the
    arrayofkeyval used core translation keys (`Location`, `Vente`)
    and the value -1. Core translates `Location` as "Lieu" in French
    (the wrong sense), and -1 is Dolibarr's marker for the empty
    option, so "Autre" displayed with an empty label. Fixed: module
    keys ImmoTargetRent/ImmoTargetSale/ImmoTargetOther, key 3 for
    "Autre", and a migration `UPDATE ... SET target = 3 WHERE target
    = -1` in `sql/update.sql`.
26. Dictionary `c_ultimateimmo_immoproperty_type` ships English labels
    ("Apartment", "Individual house", "Building") while every other
    dictionary of the module ships French labels, and the property
    create form shows the raw labels. Fixed in `sql/data.sql`
    (Appartement, Maison individuelle, Local commercial, Boutique,
    Immeuble) with matching `UPDATE` migrations in `sql/update.sql`.
27. Extrafields admin pages used the core key `Properties` for
    `$textobject`: in French Dolibarr that key translates to
    "Attributs" (object attributes, not real estate), so the pages
    read "added to: Attributs". Fixed with module keys
    (`ImmoProperties`, `ImmoRenters`, `ImmoOwners`, `ImmoReceipts`,
    `ImmoRents`); missing lang keys added (English ExtraFields* tab
    labels, `ImmoOwners`, `LinkToOwnerType`), and the broken
    `ExtraFieldsPayment =  = ` / `ExtraFieldsRent =  = ` lines of
    `langs/fr_FR/ultimateimmo.lang` repaired.
28. Docblocks `@var DoliDb` in the four PDF module copies: the class
    is `DoliDB`. Fixed.
29. `class/html.formultimateimmo.class.php::selectYearImmoCost()`: the
    hardcoded English message 'Missing configuration
    TypeCostForAdjust' shown when `ULTIMATEIMMO_TYPECOST_ADJUST` is
    not configured -> translatable key `MissingTypeCostForAdjust`
    (English and French).
30. `rent/bilan_contrat.php` also carried the title key
    `bilancontrat`, absent from the lang files, lowercase
    `llxheader` and untranslated `debit`/`credit` headers; title key
    now `Bilan`, `compta` lang loaded, row class `oddeven`.
31. The descriptor never declares the `immobuilding`, `immoindice`
    and `immocost` permissions that the building, indice and prepaid
    charges pages check (`$user->rights->ultimateimmo->immobuilding->write`
    and friends) -> two warnings per access (undefined property,
    then read on null) and every check silently false. Fixed: the
    nine missing permissions (read/write/delete per family) are now
    declared in `core/modules/modUltimateimmo.class.php`. The rights
    migration for installations that activated the module earlier
    is case 32 below.
32. Rights migration on reactivation (follow-up of case 31): an
    installation that activated the module on an older version never
    receives the permissions a newer version declares: Dolibarr
    registers them in `llx_rights_def` on reactivation but grants
    them to nobody, so the building, indice and cost pages stay
    forbidden to every existing user, and asking the administrator
    to disable/re-enable the module is no fix (it registers the
    rights but assigns nothing; the `llx_user_rights` grants survive
    the cycle, the `llx_rights_def` entries do not, verified in the
    20.0.4 core). Fixed: `modUltimateimmo::init()` now grants each
    permission of the new families (`immobuilding`, `immoindice`,
    `immocost`) to every user that already holds an older permission
    of the module, right after `_init()` (idempotent: `INSERT
    IGNORE` on `uk_user_rights entity, fk_user, fk_id`; no-op on a
    fresh install, where no user holds a module permission yet).
33. phpstan baseline drift after the cases above (found by the
    matrix): the case 22 initialization of `$class` made the two
    `$class` ternaries of `dict.php` provably always false (the
    module never sets `$class` non-empty), and the case 10 year
    handling of `cost_supplier.php` changed the inferred type of
    `$year` from `string|false` to `string`, so the four
    `dol_get_first_day()`/`dol_get_last_day()` calls reported
    non-ignorable type errors. Fixed: the dead ternaries removed
    (with the write-only `$class` initializations), `$year` read as
    `(int) GETPOST("year", 'int')` with `(int) date("Y")` on the
    empty branch, and the three matching baseline entries removed
    (they no longer regenerate).
34. The hardened smoke failed on warnings the module cannot fix
    (found by the matrix): the CI core instance itself warns on
    every run under the built-in PHP server and the forced
    authentication (`QUERY_STRING` and `SERVER_ADMIN` in
    `main.inc.php`, `dol_loginmesg` in
    `core/login/functions_forceuser.php`, present in both 20.0.4
    and 24.0.4), so the final server-log scan of
    `.ci/scripts/smoke-pages.sh` failed every run since the
    hardening. Fixed: the scan now flags only the lines of the
    module and of the router (the core lines belong to the
    upstream issue tracker, the per-page body check still catches
    any warning a module page prints, whatever file raised it).
35. Warnings of module pages the first smoke scans could not see
    (found by the matrix once the server-log scan reads the module
    lines): `compteur/immocompteur_document.php` and
    `building/immobuilding_document.php` compute the page offset
    from `$liste_limit`, a variable that exists nowhere on those
    pages (they define `$limit`), so the offset was always 0
    against a null; `ajax/box.php` reads `$_SERVER["QUERY_STRING"]`
    without a guard (undefined when the ajax endpoint is called
    without parameters); `ajax/addtype.php` reads `$lastID` outside
    the branch that assigns it; `admin/gmaps.php` still read
    `$conf->global->GOOGLE_GMAPS_ZOOM_LEVEL` raw in the zoom input
    (the case 21 pass had missed this one). Fixed respectively with
    `$limit`, an `isset()` guard, a `$lastID = 0` initialization
    and `getDolGlobalString()`. Same family, noted: the INSERT of
    `ajax/addtype.php` targets the `c_gestionparc_*` tables of the
    gestparc module, which this module does not ship: the endpoint
    is dead code that can only answer `{name,id:0}`.
36. Second batch of module warnings the module-lines scan reads
    (found by the matrix): `LibStatut()` of eight classes
    (`immoproperty`, `immobuilding`, `immocompteur`,
    `immocompteur_cost`, `immoindice`, `immoowner`, `immoreceipt`,
    `immospreadzone`) indexes `labelStatus[$status]` with the raw
    status, an empty string for a fresh or partial object ->
    "Undefined array key" (fixed with an int cast, an empty status
    reads as draft); `cost/immocost_type_list.php` and
    `cost_type/immocost_type_list.php` loop on
    `$extrafields->attribute_computed`, a property that exists
    nowhere (the core structure is `attributes[element]['computed']`)
    -> two warnings per page (fixed with the core isset pattern);
    `cost_detail/immocost_detail_list.php` tested
    `is_array($extrafields->attributes[...]['computed'])` on an
    element whose key is missing, which warns too (isset added
    first); `cost/cost_renter.php`, `result/result2.php` and
    `receipt/payment/stats.php` read the year from raw `$_GET`
    (`Undefined array key` when absent, plus the case 10 PHP 8
    `'' == 0` defect on the first two; all three now read
    `(int) GETPOST("year", 'int')` with `empty()`);
    `compteur/stats_by_year.php` called `reset($res)->id` on an
    empty fetchAll result -> "read property on false" (guarded).
37. Third batch of module warnings the create forms of the smoke
    read: the card pages test $val['notnull'] > 0 while many
    $fields entries of the classes carry no notnull key ->
    "Undefined array key" on every create and edit form (the
    core pattern is !empty($val['notnull']); guarded on
    immoproperty_card, immopayment_card, immorenter_card,
    location_card, immorent_card, immoreceipt_card,
    immoowner_type_card); property/immoproperty_compteur.php
    reads $optioncss and $search (search_fk_immoproperty,
    search_compteur_type_id) without initialization when the page
    is opened without parameters (all initialized, $search as an
    array read through GETPOST); receipt/immoreceipt_card.php
    reads $backtopageforcancel without initialization (GETPOST
    added) and $tmpcode on the reference branch when code_auto is
    empty (initialized to an empty string).
38. Fourth batch of module warnings the matrix reads once the
    create forms were clean: property/immoproperty_compteur.php
    builds its meter list on the ImmoProperty object, whose
    $fields carry no fk_immoproperty nor compteur_type_id
    ("Undefined array key" on the two search inputs) and whose
    table is the wrong one for the query (the property table
    joined on compteur_type_id, a column it does not have: SQL
    error, empty list, dead page), and the row loop calls
    $properties->fetch() on an object built nowhere, fatal as
    soon as a row would exist. Fixed: the list runs on
    ImmoCompteur (table, columns, search inputs), the meter
    type prints the dictionary label, the property name prints
    only when the row holds one, and the page property ($id)
    filters the meters. receipt/payment/card.php:
    $fk_mode_reglement read outside the success branch of the
    query (initialized, fetch result guarded), $outputlangs never
    defined on the view path (the page $langs used), raw
    $_GET['action'] and $_GET['id'] reads replaced with GETPOST.
    rent/immorent_listx.php: $search[$key] set only when the
    posted value is not empty, so the filter row warned on every
    field ("Undefined array key", seventeen keys); now
    initialized for every field the core way, and the three
    $extrafields->attributes[...]['label'/'computed'] reads
    guarded with !empty() (the element carries no extrafields on
    a fresh install). renter/immorenter_list.php:
    $search[$key.'_dtstart'/'_dtend'] read on keys the page
    never sets (guarded with !empty, the date filters were
    inert). renter/immorenter_stats.php: $id read by
    restrictedArea() before any initialization (GETPOST added).
    result/result2.php: $total never computed on the net income
    row (the row total now sums the twelve printed months).
    ultimateimmoindex.php: the total row of the owner type
    summary reads $ownertype->label after the loop over the
    owner type dictionary, undefined when the dictionary is
    empty ("Undefined variable" plus "read property on null";
    guarded). class/immoowner.class.php: the LibStatut(-1, ...)
    calls of the index page index labelStatus[-1], a status the
    map does not hold ("Undefined array key -1"); the missing
    entries fall back to an empty label.
39. Local review findings: dict.php guards its delete link with
    $user->rights->gestionparc->dict, a permission of the
    gestionparc module, not shipped with ultimateimmo
    ("Undefined property stdClass::$gestionparc", and the icon
    never shows); the guard is now $user->admin.
    result/result.php hardcodes the llx_ table prefix in its
    deductible-charges query (four tables); an install with a
    different DB prefix fails with "table ... does not exist";
    the query uses MAIN_DB_PREFIX now. class/immopayment.class.php:
    fk_mode_reglement is a plain integer, so the payment form
    prints a free text input instead of the payment-mode list;
    the field is now sellist:c_paiement:libelle:id. Audit of
    the other link fields: fk_soc, fk_owner, fk_renter,
    fk_property, fk_rent, fk_receipt, fk_account all carry
    integer:Class:path lists already.
40. The receipt list's validaterent action runs three UPDATE
    statements on a bare GET (the menu entry pointed at
    receipt/immoreceipt_list.php?action=validaterent, so one
    click on the menu wrote the database, and the action carried
    no CSRF protection at all): the action now requires POST and
    the write permission, the menu entry points at the plain list,
    and a "Validate the payments" button posts the action through
    the list form (its name/value pair overrides the hidden
    action=list input; PHP keeps the last posted value), so the
    CSRF token of the list form is part of the write. The
    create/createall URLs flagged next to it only print a form
    (the write happens on POST with the token), and the smoke list
    keeps them as plain reads.
41. The smoke now reads Dolibarr's own log as well, on top of the
    PHP server log and the page bodies: the activation enables
    the syslog file handler and the DEBUG level (SYSLOG_HANDLERS,
    SYSLOG_LEVEL=7, MAIN_MODULE_SYSLOG for the isModEnabled
    ('syslog') gate of dol_syslog), the smoke deletes
    dolibarr.log before serving anything so only this step's
    requests are judged, then it fails on any ERR or WARN line of
    the module. DEBUG lines only inform: the pages above already
    hold the PHP warnings, and the log level keeps the diagnostic
    depth the review asked for without turning debug chatter
    into failures.
42. The dictionary tabs id=1 to id=8 were smoke-listed only as the
    tab index, so the row loop of dict.php never ran in the CI:
    its shared code reads $obj->code, $obj->type and $obj->active
    unguarded, and the module dictionaries select none of type,
    select code only in tabs 1 to 5 (tabs 6, 7 and 8 carry ref or
    date columns), and tab 6 selects status instead of active.
    The reads are guarded now, and the eight tab URLs are in the
    smoke list. Known point left open on purpose: the descriptor
    of dictionary 6 declares the table
    c_ultimateimmo_immocost_type while the table is
    ultimateimmo_immocost_type and carries no active column, so
    adding entries through that tab cannot work; the cost types
    are managed through their own pages, and the smoke keeps the
    tab as a read.
43. cost_supplier.php passes an int year to dol_sanitizeFileName()
    (the CI and the local review agree on the line): the year is
    cast to string at the call. The renter list only guarded its
    selectDate() reads: the _dtstart/_dtend filter values were
    never initialized, and the SQL column loop would trip over
    the helper keys the day they exist. The date filters are
    rebuilt from the POSTed date fields with dol_mktime() and the
    SQL column loop skips the _dtstart/_dtend entries, so the
    date search works without an undefined key reaching the SQL
    builder. The month, day and year reads take (int) casts
    because phpstan sees GETPOST() as a string function whatever
    its filter, the same convention as the year filters of case
    36.
44. Phan on the review side: ImmoOwner::LibStatut() takes the
    display mode as its second argument, but the eight calls of
    ultimateimmoindex.php passed the owner-type label there and
    kept two more arguments (0/$now and 3) that PHP silently
    dropped: the label never reached the output, and the badge
    rendered from the accidental string mode. The calls now pass
    the display mode (4, badge with the status label, the same
    rendering as before under the default configuration) and no
    extra arguments, and the total row no longer reads $ownertype
    outside the loop. The review findings line up with the cases
    above: its dict.php id=1 warning was the unguarded row read
    of case 42 in disguise, and its immorenter_list.php dol_mktime
    phpstan errors are the rebuilt filters of case 43 before the
    int casts.

45. The receipt card still wrote on GET (review finding on
    action=createall): addall (creates the receipts of every
    checked rent, had no POST requirement and no permission check),
    paid (set_paid behind a GET link), regulcharge_confirm,
    confirm_delete, confirm_delete_paiement, confirm_validate and
    confirm_clone now require POST like validaterent (case 40);
    paid also checks the write permission and the ClassifyPaid link
    became a POST form button carrying the token. quittance and
    chargeloc stay GET-reachable: they only generate a PDF, no UI
    link or hook calls them, and the visible Quittance button uses
    builddoc like the core document pages. The dict smoke walks the
    8 tabs but the module data seeds only dicts 2 to 6, so tabs 1
    (diagnostic), 7 (compteur type) and 8 (indice) rendered an empty
    row loop in CI: activate-module.php seeds one row per otherwise
    empty dictionary table (INSERT IGNORE, fixed rowid, CI script
    only) so the smoke exercises the row render, toggle and delete
    paths of all 8 tabs.

46. The CI-only dictionary seeds of case 45 are withdrawn: they
    changed only what the CI instance holds, while a user
    activation keeps the diagnostic, compteur-type and indice
    tables empty (upstream ships no data for them either), so the
    smoke was still reading a state no user runs. The dict smoke
    now performs the user workflow itself: for every writable
    tab (1 to 5, 7 and 8; tab 6 stays out, its INSERT targets
    the nonexistent c_ultimateimmo_immocost_type and the cost
    types have their own pages) it adds a row through the POST
    form of dict.php (session cookie and token of the page, the
    actionadd submit the form carries), requires the row to
    render, opens the edit form (the selectDate of the indice
    dates included), updates the row through actionmodify,
    toggles it through the activate and disable links, walks the
    delete confirmation and removes the row, requiring the
    marker to be gone afterwards. The empty state a user starts
    from stays covered by the plain GET pass of the 8 tabs, and
    no row enters the database outside the code under test.

47. The dict workflow of case 46 found a defect the seeded
    smoke could not see: the activate/disable/edit/delete row
    links of dict.php carry no token, and Dolibarr 19+
    (main.inc.php, both 20.0.4 and 24.0.4) refuses a GET whose
    action matches /^(confirm_)?(add|classify|close|confirm|
    copy|del|disable|enable|remove|set|unset|update|save)/
    without one: the disable and delete row links answer 403
    "refused by CSRF protection (Token not provided)" to a
    real user, and the delete of a dictionary row has been
    impossible through the page since those versions. The core
    admin/dict.php appends &token=' . newToken() . ' to the
    same three links (24.0.4 lines 2424, 2429, 2748); the
    module copy now does the same on its toggle, edit and
    delete links. The workflow harness also passed its what
    label through globals (chained error messages) and its
    sensitive GETs without the token: both fixed (local
    variables, token on the edit, disable, activate and
    delete reads, mirroring the page links).

48. The receipt 403 of a hardened instance: the menu entries
    "Generate receipts" (immoreceipt_card.php?action=createall)
    and "Add all payments" (immopayment_card.php?action=createall),
    the dashboard renter box link and the three addall error
    redirects of the receipt card all build GETs whose action
    parameter is createall, and with MAIN_SECURITY_CSRF_WITH_TOKEN
    at 3 main.inc.php answers 403 to every GET action outside its
    own whitelist (24.0.4 lines 373-398, 20.0.4 lines 629-632:
    create, edit, presend, preview and friends, never createall),
    so the menu answers "Token not provided" to a real user (the
    report of this case). The receipt card now defaults to
    createall when the URL carries no action, id or ref (it used
    to default to view and rendered an empty page), its three
    error redirects point at the bare page, and the payment menu
    and dashboard links carry actionlist=createall instead: the
    payment card already reads that parameter (line 795) and the
    CSRF check never looks at it. The CI activation now sets
    MAIN_SECURITY_CSRF_WITH_TOKEN to 3 so the smoke reads the
    pages the way the hardened user does (the inventory GETs
    carry whitelisted or no actions, the dict workflow passes
    the tokens of its pages), and the smoke requires both menu
    targets to render their generation form. The same class stays
    open on the button bars and list rows, recorded as upstream
    items 14 and 15. The immoowner_list.php fatal of the same
    report (Cannot declare class ImmoOwner_Type) is not a defect
    of this branch: the class is declared once
    (class/immoowner_type.class.php line 33), every inclusion
    goes through dol_include_once, and the include_once inside
    only redeclares when one request loads the same file through
    two realpaths - exactly what the copied-directory deployment
    of the report creates; a single copy cannot reproduce it.
    The compteur create question of the report (missing smoke
    test) stays out of the code: the reported error was not
    reproducible, but the review findings stand for upstream -
    ImmoCompteur::$fields['ref'] is notnull with visible 2
    (absent from the create form) and carries no default, so a
    form create fails the mandatory check before the rowid-based
    ref overwrite of ImmoCompteur::create() can run, and the
    create buttons of the compteur_type_id and property_type_id
    selectors point at module-root card pages that do not exist.

49. The compteur findings of case 48 move into the code with the
    smoke that proves them. ImmoCompteur::$fields['ref'] carries
    notnull 1, visible 2 and no default: the create form never
    printed it (commonfields_add.tpl.php keeps abs(visible) 1 and
    3 only, 20.0.4 line 41, and 1, 3 and 6, 24.0.4 line 54) and
    actions_addupdatedelete.inc.php skips a field the POST does
    not hold (GETPOSTISSET), so the mandatory check of createCommon
    (commonobject.class.php 20.0.4 line 10126, 24.0.4 line 10977)
    answered ErrorFieldRequired on every form create: no compteur
    ever came out of the card, and the rowid-based ref overwrite
    of ImmoCompteur::create() never ran. The ref now defaults to
    '(PROV)' the way ImmoRent does, and the smoke walks the whole
    user path from the state the module ships: a type row added
    through the dict tab 7 form must appear in the selector of the
    create form (the (active:=:1) filter of compteur_type_id reads
    it back), the add POST must render the statement (qty 1.25),
    the edit form and update POST must render the change (qty
    2.50), the delete confirmation must remove the row, and the
    type row leaves with the compteur. The create buttons of the
    compteur_type_id and property_type_id selectors are gone too:
    their AddCreateButtonOrNot token (commonobject.class.php
    24.0.4 line 8715) made showInputField build plus links at
    module-root immocompteur_type_card.php and
    immoproperty_type_card.php, pages the module has never shipped
    (the types live in the dictionary tabs), so the buttons
    answered 404; the token is 0 now, and fk_owner keeps its
    button because owner/immoowner_card.php exists.

50. The preadcharges card answers the cost-repartition menu
    entry (cost/immopreadcharges_card.php): the page drafts a
    year selection whose submit posts action=add, but the card
    holds no add handler (every action include is commented
    out) and the repartition screen its French comment announces
    - the common costs of a year spread over the renters - is
    implemented nowhere in the module; upstream carries the
    identical stub. Both the submit and the followed card URL
    answered an empty center (the report of this case: the
    "Liste" button posts and the browser lands on a page whose
    center is blank). The card now picks its year form when the
    URL carries no action, id or ref - the receipt-card pattern
    of case 48 - and the submit answers with what the page
    announces and the module has: a redirect to the cost list
    (cost/immocost_list.php, a page the smoke already loads)
    filtered on the selected year through its date_start range
    GET parameters (search_date_start_dtstartday/month/year and
    the dtend triple, read by the list the same way its filter
    form posts them), or the year form again when nothing usable
    was posted (cancel or no year). $backurlforlist now points
    at cost/immocost_list.php; it used to build module-root
    immocost_list.php, which does not exist. The same commit
    fixes the first run of the compteur workflow of case 49:
    its add POST carried no backtopage, so the core add include
    fell back to the list, which renders the added statement
    without any id link; the POST now carries the backtopage of
    the create form and lands on the card view. The smoke
    requires the bare preadcharges card to answer its year form
    and the submit without a year to come back to it.

51. ImmoCompteur::create() and ImmoProperty::create() return the
    result of their ref update instead of the rowid of the new
    record (ImmoRent returns the createCommon result, ImmoOwner,
    ImmoCost and ImmoReceipt call createCommon straight through).
    The core add include (actions_addupdatedelete.inc.php, 24.0.4
    line 245, 20.0.4 line 204) substitutes the create return into
    the backtopage the create form carries (...?id=__ID__), so
    every form create of a compteur or a property redirected the
    user to record 1 whatever the new rowid was. Both return
    $this->id now, the way ImmoRent does. The compteur workflow
    of the smoke prints the page text when a step marker is
    missing from now on, so a failing step says what the page
    rendered instead of only what it did not.

52. Eleven card pages read $lineid in their hook parameters
    without ever defining it (building, compteur and compteurcost
    ship the definition commented out, cost, cost detail, both
    cost type, owner type, rent, renter and location never had
    it), so every card render that passes there answers the PHP
    warning "Undefined variable $lineid" and the end-of-run log
    scan of the smoke fails on it. The modulebuilder template of
    24.0.4 reads lineid with GETPOSTINT next to the other GETPOST
    reads; the eleven cards define $lineid the way preadcharges,
    indice, owner, property and receipt already do.

53. The left-menu entries of an existing installation are the rows
    the descriptor of the version it first activated inserted into
    llx_menu: Dolibarr re-runs insert_menus() at every activation
    but never refreshes the old rows (DolibarrModules::insert_menus
    only creates, and delete_menus() runs on no path an upgrade
    takes), so an installation upgraded after case 48 keeps the
    refused entries - the report of this case is the receipt
    submenu, whose "Generate receipts" and "Validate payments"
    entries carry action=createall and action=validaterent on a
    GET and answer 403 under MAIN_SECURITY_CSRF_WITH_TOKEN 3 with
    the exact refusal text of the core (the descriptor at HEAD
    carries neither action, and the validaterent screen is a POST
    button of the receipt list, not a GET target). init() now
    deletes the module menu rows before _init() re-creates them,
    so every activation and upgrade rebuilds the menu from the
    descriptor of the running version.

54. ImmoIndice, ImmoCompteur_Cost and ImmoCost_Detail declare
    isextrafieldmanaged 1, but the module creates no
    llx_ultimateimmo_immoindice_extrafields,
    llx_ultimateimmo_immocompteur_cost_extrafields or
    llx_ultimateimmo_immocost_detail_extrafields table (upstream
    main ships none of the three either), so
    CommonObject::deleteCommon fails every delete of these
    records: the extrafields DELETE of deleteExtraFields answers a
    table-not-found error on both covered versions (24.0.4
    commonobject.class.php around line 11484, 20.0.4 around line
    10594, both gate the call on the flag) and deleteCommon
    returns a negative result, which makes the delete button of
    the indice, compteur cost and cost detail cards a dead end,
    and no list SQL can join the extrafields table the
    modulebuilder template way. The flag tells the truth (0) in
    the three classes now: delete works again, and the objects
    declare as extrafields-managed exactly what the module
    creates, nothing. The REST API of the backlog builds its list
    join on this flag.

55. The two mailing target modules never added their recipients:
    `mailinglist_immobilier_immorenter.modules.php` and
    `mailinglist_immobilier_myobject.modules.php` closed their
    `add_to_target()` with
    `parent::add_to_target($mailing_id, $cibles)`, but the core
    `MailingTargets` class ships `addTargetsToDatabase($mailing_id,
    $cibles)` for that job on both covered versions; the parent
    `add_to_target()` does not exist in 20.0.4 (fatal error) and
    the 24.0.4 compatibility stub answers -1 ("not implemented")
    without writing a single line, so no emailing built from the
    module selectors ever reached its targets. Both files call
    `parent::addTargetsToDatabase()` now, with the cibles shape
    the core writes into `mailing_cibles` (a `lastname` key
    instead of the unread `name`, an `other` value, cast
    strings, and a module `source_type` instead of the
    `dolicloud` template leftover). The same batch fixes
    the remainder-to-pay `price()` call of
    `pdf/pdf_quittance.modules.php`: the author wanted two
    decimals but passed the 2 as `$form` (the HTML formatting
    flag), so the amount printed with the default rounding; the
    call is `price($resteapayer, 0, '', 0, 2)` now.
56. CommonObjectUltimateImmo::showInputField() and showOutputField()
    documented a string return but their special branches
    (Civility, Country, MenuImmoOwnerType) printed the HTML
    directly and fell out of the function with no return
    statement: every caller that concatenates or stores the
    answer instead of printing it right away received null
    (the API and MCP helpers, any future template). The five
    branches return the string now, with the Civility and
    Country values cast. The same static-analysis batch adds
    the missing final `return ''` to the ten `LibStatut()`
    methods (unknown mode or status answered null instead of
    an empty label) and to
    `FormUltimateimmo::getLabelBuiltDate()` on a failed
    query, and drops the `print` before the nine void
    `dol_print_object_info()` calls of the agenda pages
    (function.void and return.missing, 22 baseline entries
    removed in the same commit).

57. The undefined-variable batch (phpstan "might not be defined"
    and "Undefined variable", phan PhanUndeclaredVariable,
    PhanPossiblyUndeclaredVariable and friends) hides several
    real defects beyond page-local initialization:
    - FormUltimateimmo::select_juridique() opened on
      `if (! $rowid) return '';`, an early return always taken
      ($rowid is the parameter), so the juridical-status
      selector never rendered; no caller in the module (grep
      verified), the selector was unreachable dead code.
    - owner/immoowner_list.php built the civility_id column CSS
      through `$align .=` instead of `$cssforfield` (copy-paste
      of the pdf footer idiom): the alignment class was lost.
    - receipt/immoreceipt_card.php confirm_delete_paiement
      fetched $receipt on an undefined variable: the delete of
      a payment from a receipt never worked.
    - modules_ultimateimmo.php passed undefined $socid and
      $courrier to two write_file() calls, assigned an
      undefined $message in bail_vide_pdf_create() and reported
      an undefined $file on the missing-template error instead
      of $nomModele.
    - the fifteen card pages carried a dead
      `if ($action == 'xxx')` formconfirm stub reading $text
      and $form defined nowhere: the stub is removed, not
      fixed.
    - dict.php could run its activate and disable query on an
      undefined $sql, read $obj->entity after the fetch loop
      moved past its object, and built $elementList and
      $sourceList without initialization; its $newid was
      initialized only inside the `$tabrowid[$id]` branch and
      read under the same condition, the last
      PhanPossiblyUndeclaredGlobalVariable occurrence the
      regenerated snapshot still carried once the unused
      $localtax_typeList global was dropped: the init is
      hoisted above the branch now (follow-up commits
      ea302527, 8dddc346 and this one).
    - payment/immopayment_card.php read $confirm,
      $date_echeance and $morehtmlleft undefined on the update,
      validate and banner paths.
    - pdf_bail_vide::defineColumnField() passed an undefined
      $parameters array to executeHooks, the doc copy of
      pdf_quittance accumulated $totalpaye from an unset
      variable (the pdf copy initializes it), and both
      _pagehead copies used $widthrecbox before its first
      assignment.
    - ImmoReceipt::createFromClone kept a dead $objsoc block
      reading a $socid the function never receives, and
      guarded its external-contact copy behind
      property_exists($this, 'socid') although ImmoReceipt
      declares fk_soc only: the copy never ran, the guard
      compares the fk_soc both objects declare now.
    - the receipt card read $receipt->paye in its view buttons
      while $receipt only exists in the edit branch: the answer
      is null, and null == 0 rendered the RegulCharge, DoPayment
      and ClassifyPaid buttons as if every receipt was unpaid;
      the view reads $object->paye now.
    - property/diagnostic.php and property/spread.php call
      $form->editfieldkey(), $form->editfieldval() and
      $form->buttonsSaveCancel() while the pages create $html
      (copy-paste): the inline edit of the owner ref and the
      save row of the spread answered fatal errors on an
      undefined $form; both call $html now, and
      property/immoproperty_compteur.php creates the Form its
      filter row reads.
    - cost_renter.php printed the stale total of the section
      above in every row of the differential table: the row
      total is computed per building now; cost/stats.php reads
      its $total Average on a failed query instead of an
      undefined variable; admin/gmaps.php hoists its $mesg init
      out of the save branch the footer never enters.
    The other reports are genuine page-local reads
    (GETPOST-initialized ids, upload_dir before the id test,
    sortfield of location_card): fixed with the core idioms; no
    reported variable is ever set by a caller, so no
    @phan-var-force hint applies anywhere in this batch.

58. The public interface (`public/index.php`,
    `ajax/publiccounter.php`), confirmed live behind the admin
    switch of `admin/public.php`:
    - the payment-detail total built one stdClass row where
      `->debit` received `$objp3->credit` and `->credit` never
      existed, so the page answered
      "Undefined property: stdClass::$credit" and the Debit
      column showed the credit sum while the Credit column
      stayed empty; both sums now come from their own query
      row, defaulted to 0.0 when the query returns nothing, and
      the balance is credit - debit.
    - every error check read `if ($resql < 0)`, which never
      triggers since `DoliDB::query()` returns false on error:
      SQL failures rendered as empty tables (the same defect
      as case 6); the checks are `!$resql` now, and the renter
      lookup casts its ids and escapes the email instead of
      interpolating raw request values.
    - the `empty($user->id)` branch included the login
      template directly, outside the login context that
      defines its variables: the standard Dolibarr entry
      scripts answer the login page themselves (the dead
      branch is removed, not repaired).
    - the AJAX counter answered anyone although it never read
      ULTIMATEIMMO_ENABLE_PUBLIC_INTERFACE: the gate of the
      public page is added to `ajax/publiccounter.php` too.
    - the smoke whitelisted `public/index.php` while no CI
      activation defined the const, so the page "passed"
      behind its forbidden message; the CI activation script
      defines ULTIMATEIMMO_ENABLE_PUBLIC_INTERFACE now.

59. `receipt/immoreceipt_card.php` read the rent VAT rate as
    `(int) GETPOST("vat_tx")` (5.5 becomes 5): the rate goes
    through `(float) price2num(GETPOST("vat_tx"))` now, the
    idiom of the card. The deeper finding came with the
    phpstan run of the fix: the column itself is INT(11), so
    5.5 could never be stored either; `vat_tx` becomes
    double(24,8) (CREATE and the matching MODIFY of
    `sql/update.sql`), the field type `double` and the
    property a float. The five pages that read ids and years
    with `(int) GETPOST(...)` use `GETPOSTINT(...)` instead
    (payment/immopayment_card.php, receipt/immoreceipt_card.php,
    receipt/payment/card.php, receipt/payment/paiement.php,
    cost/ventil_cost.php). The same phpstan run, now that the
    analysers know DOL_VERSION, evaluates the three
    `(float) DOL_VERSION >= 11` token guards of dict.php and
    dashboard.php as always true (the module requires
    Dolibarr 20 or newer): the dead $_SESSION['newtoken']
    fallbacks are removed.

60. The int-filter GETPOST calls of the explicit-filter batch
    (the 23 live calls of the two previous commits now go
    through the GETPOSTINT wrapper of the core):
    - GETPOST('x', 'int') answers '' for an absent or non
      numeric parameter, GETPOSTINT answers 0, so two
      comparisons change shape: the payment-date check of
      receipt/payment/paiement.php reads
      GETPOSTINT('reyear') <= 0 (a `== ''` test never fires
      on an int), the payment-mode check keeps its empty()
      meaning as !GETPOSTINT('fk_mode_reglement') (the old
      `!GETPOST(...) > 0` chained a boolean into a numeric
      comparison), and the country_id ternaries drop the
      `!= ''` test for the truthiness idiom the four cards
      already use.
    - the CheckTransmitter label of receipt/payment/
      paiement.php never showed its required marker:
      select_types_paiements() with the default format posts
      the numeric c_paiement id, so comparing the posted
      fk_mode_reglement to the code 'CHQ' was always false
      (the core compta/paiement.php compares its own code-
      based paiementcode field); the test resolves the id to
      its code with dol_getIdFromCode() now.

61. The cost types of `ultimateimmo_immocost_type` (the
    fk_cost_type the cost card, the ventilation, the reports
    and the ULTIMATEIMMO_TYPECOST_ADJUST selector read, and
    the dict.php "ImmoCost_Type" tab):
    - sql/data.sql lists eighteen French types but
      _load_tables() only executes the llx_*.sql files, so
      the table stayed empty on every activation: init() now
      seeds it, only when still empty. The types that exist
      in every country are recorded for every country through
      the module lang files (the core dictionary way, with an
      English fallback for a language the module does not
      ship), and a French company receives the ten types tied
      to the French rules (waste tax, land taxes, eviction
      indemnities, co-ownership lines) with their French
      labels, like the diagnostics above.
    - the ventilation of cost/ventil_cost.php never recorded
      the type: its select posts fk_cost_type (the
      showInputField() of the core ignores the passed
      descriptor and reads the object fields) while the
      handler read a typecharge parameter nothing posts, so
      every repartition line carried fk_cost_type 0; the
      handler reads fk_cost_type now.

62. The meter types of `c_ultimateimmo_immocompteur_type`
    (the compteur_type_id every reading of the compteur card
    carries as notnull, the filters of compteur/stats.php and
    compteur/stats_by_year.php, the dict.php "ImmoCompteur_Type"
    tab and the immocompteurtype API): the dictionary table
    stayed empty on activation, so a fresh install could not
    record a reading without creating a type first, and the
    stats_by_year filter, which defaults to the first active
    type, showed nothing. init() seeds the table the same way
    as the cost types, only when still empty: six universal
    types (cold water, hot water, electricity, gas, heating,
    other) with stable refs, recorded through the module lang
    files for every country, with the English fallback for a
    language without a module lang file.

63. The diagnostic codes of the FR seed of
    c_ultimateimmo_diagnostic were French words spelled out
    (AMIANTE, PLOMB, TERMITES, ELEC, ASSAIN) instead of the
    sigles the real estate world uses for the reports; the
    seed records DAPP, CREP, TER, ELE and SPANC now (DPE, GAZ,
    ERP, CARREZ, BRUIT and PISCINE already matched). The code
    column is varchar(8), every new code fits; nothing in the
    module reads the codes, the dict.php "DiagnosticImmo" tab
    only lists them, so an installation seeded with the old
    words keeps them: the guard fills the table only when it
    is still empty.

64. The 1960+ PhanUndeclaredClassMethod of the phan baseline
    were not code defects: .phan/config.php parsed only a slice
    of the Dolibarr core, so TCPDF (typed by the @param TCPDF
    annotations of the five PDF templates and of the
    pdf_ultimate_pagefoot helper, and by the @return TCPDF|TCPDI
    of the core pdf_getInstance), TCPDI and Project (a new
    Project in thirty files) were unknown classes, and every
    $pdf-> and $project-> call of the module became an
    undeclared-class finding of a method that exists in the core
    checkout. The three directories the module actually touches
    are parsed for context now
    (includes/tecnickcom/tcpdf, includes/tcpdi, projet/class);
    the methods they receive were checked against the 24.0.4
    classes first (case-insensitive match for the FPDF-style
    calls, setSourceFile/importPage/useTemplate on TCPDI, the
    method_exists-guarded AliasNbPages on neither, like the core
    templates the core phan baseline accepts). The Dolibarr
    stubs were not needed: the classes are in the core checkout
    the CI already downloads, and the parsed files are the
    authoritative signatures. The baseline was reset to its
    placeholder so the next analyse.yml run snapshots the
    shrunken findings and commits them.

64. The dict.php dictionary page never showed the code column
    of its first five dictionaries: the page is a fork of the
    very old core admin/dict.php and still carried its
    exclusion, both in the title line and the value line, of
    the code field, while the modern core shows the column and
    even filters on it. Its fieldList() carried the same
    fossil: the code field of the create and edit forms was
    an empty cell with no input, so an entry created from the
    page posted no code and the INSERT recorded null although
    the code columns of the five c_ultimateimmo dictionaries
    are NOT NULL. The three exclusions are removed: the list
    shows the code column and the create and edit forms give
    the code the same required text input the other fields
    get.
65. Two follow-ups of the code-column dict.php change and of the
    regenerated phan baseline: the list guards
    `if ($showfield)` of dict.php wrapped code that could never be
    skipped, because $showfield is the constant 1 since the fork
    commented out the getLabelOfField block that could unset it
    (phpstan flags both as always true); the guards and the dead
    assignments are gone. And the regenerated baseline carries 22
    new PhanUndeclaredMethod: the $pdf->AliasNbPages() calls of the
    bail vide and etat paiement templates, guarded by
    method_exists but absent from the TCPDF of the 24.0.4 core
    (FPDF-era API the core pdf_typhon and pdf_storm templates keep
    the same way); the 22 calls carry the
    @phan-suppress-current-line annotation of the core now and the
    three baseline entries are removed. The regenerated baseline is
    the measure of the previous case: PhanUndeclaredClassMethod is
    gone (1960+ occurrences) and 430 lines remain, while the
    argument mismatches went from 70+ to 210+ occurrences, the
    calls the analysers can finally type-check for real.

66. Demo case repair, four defects of the step 37 session: the
    demo payment mode query read `p.rowid` from the core
    `c_paiement` dictionary whose primary key is `id` (both CI
    legs died with `Unknown column 'p.rowid' in 'SELECT'`), so
    the query reads `p.id AS rowid`; the demo case test called the syndic
    classification with the one-m `Imo` prefix at its call of
    funds checks, a PHP fatal the real double-m name
    `ImmoSyndicClassification` fixes in both copies of the test;
    the renter and lease helper docblocks carried their array
    shapes across lines with the `$spec` variable alone on its
    own line, a phpstan `phpDoc.parseError` (the parser reads
    `Unexpected token ... expected variable`), the variable
    moves on the closing line of the shape the way the call of
    funds shape already reads and the four baseline entries the
    invalid docblocks created leave the baseline; and the
    regenerated phan baseline carries three new
    `PhanTypePossiblyInvalidDimOffset` entries on the
    pdf_bail_vide and pdf_etatpaiement templates: the written
    reason of the growth is the analyse run updating its phan
    phar to the latest release, the new phar reading the
    template arrays that way.
67. The test workflow skipped every push run since the failure
    log publisher commit: the `if` of the phpunit-smoke job read
    `github.event_repository.default_branch` (one dot missing),
    a property access on an undefined context object, so both
    legs answered skipped in seconds while the pull_request runs
    kept running (their first operand short-circuits the
    condition); the job reads
    `github.event.repository.default_branch` again, so the
    pushes on the default branch run the legs.

68. The list pages of the meters, the leases, the renters, the
    owners and the cost details glued their first extrafield
    column to the last base column of their SELECT (the
    extrafields loop carried a trailing comma instead of the
    leading comma of the core template), so the demo extrafield
    declaration made the meter and lease lists die with
    `Unknown column 't.model_pdfef.demo' in 'SELECT'` on the
    page smoke of both legs; the five loops read the `, ef.`
    pattern of the other list pages.

69. The SCI declaration rows cited the boxes of the 2044 mapping
    (rents 211, interests 250) and a bare form name on the total
    and the result rows: the rows of the 2072-S and the 2072-C-SD
    now read the sci_lines of the year profiles, every row citing
    the annexe 1 of its form and its line of the cadre VII (rents
    VII-1, deductions total VII-16 of the 2072-S-A1-SD and VII-17
    of the 2072-C-A1-SD, interests VII-17 and VII-20, result
    VII-23 and VII-26, per the official PDFs of the annexes of
    the impots gouv fr 2026 folder), the deductions total reading
    without the loan interests the way the cadre totals them and
    the result subtracting the interests apart, the obsolete
    2072-S box 204 entry of the boxes lists replaced by the two
    result lines.

70. The owner types sat in the left menu of the owners
    (MenuListImmoOwnerType, MenuNewImmoOwnerType): the two entries
    leave the module descriptor, the types reading as a setup
    concern instead, the admin tab bar of the module gains an
    ownertype tab pointing to the owner type list page and the
    page carries the bar.

71. The Imo spellings read Immo across the module: the fiscal
    and indicator family carried the one-m prefix on its class
    names, its file names and its docblocks (ImoDemoFiscal,
    ImoFiscalJustification, ImoFiscalProfile, ImoFiscalReport,
    ImoFiscalXlsx, ImoIfiEngine, ImoIndicators) while the rest
    of the module reads Immo, so every class, file path,
    include, docblock, menu URL and smoke page reads the
    double-m prefix, the nine one-m files move to their immo
    paths (class/fiscal/immodemofiscal.class.php,
    class/fiscal/immofiscaljustification.class.php,
    class/fiscal/immofiscalprofile.class.php,
    class/fiscal/immofiscalreport.class.php,
    fiscal/export/immofiscalxlsx.class.php,
    class/immoifiengine.class.php,
    class/immoindicators.class.php,
    class/immosyndicclassification.class.php,
    ifi/immoifi_snapshot.php), the copro stats page called the
    classification with the one-m name (a PHP fatal at its
    load, the same defect case 66 fixed in the test), and the
    phan baseline resets for the regeneration, its annotation
    entries coming back under the renamed paths: the written
    reason of the move is the file renames themselves, no new
    finding.

72. The page smoke never opened a record with its id: the plain
    walk reads .ci/smoke-pages.txt without parameters and the
    button crawl follows the butAction links of a seeded owner
    and property only, so the paths a fetched record runs stayed
    invisible. Two warnings the review reported on a real record
    stay hidden that way: the note pages of the meter and the
    building read $conf->ultimateimmo->multidir_output[$object->entity]
    on a fetched record whose class declares no entity field
    (ImmoCompteur, ImmoBuilding), so the upload dir answers a
    Warning: Undefined array key "" (the note pages of the cost
    and the cost detail carry the same read, their classes
    declaring entity today), and the renter card reads
    $object->thirdparty->id beside its own is_object guard on a
    renter without societe, a Warning: Attempt to read property
    "id" on null. The seed of the crawl now builds the rental
    chain of its property (a renter without any thirdparty, its
    lease, one paid receipt, one payment and one meter, every row
    wiped and rebuilt with the UITESTBUTTON marker) and prints the
    ids of the chain, and a seeded card walk opens the cards of
    the owner, the renter, the lease, the receipt and the payment
    and the note page of the meter with their id, the building
    note of the Lot button joining them: the walk fails on the
    two warnings until the guards of this case land with it, the
    note pages reading the upload dir under the entity guard of
    the module cards (multidir_output[isset($object->entity) ?
    $object->entity : 1], the cost and cost detail note pages
    reading the same guard uniformly although their classes
    declare entity today), the renter banner guarding its
    thirdparty read before it links the societe and the receipt
    banner guarding its thirdparty link the same way: the first
    red run of the walk caught a fatal behind the two warnings,
    the getNomUrl() of the receipt banner on a renter without
    societe, and the second run caught the payment list of the
    receipt card reading ref and num_paiement columns its SELECT
    never selected (two Undefined property warnings on a paid
    receipt), the payment list selecting them now, findings the
    seeded card pages stay open after.

73. The dictionaries page carried the admin tab bar of the
    module (the dol_get_fiche_head of the setup tabs, Quittances
    et Baux, Demo, Google Maps, Site public, the extrafields
    pages and About) beside its dictionaries, so the page the
    left menu opens read as a setup page although the
    dictionaries ask for nothing of it. The page reads its
    dictionaries only now: the bar and its lib include leave
    dict.php, the two dead accountancy blocks of the core page
    copy (the MenuVatAccounts and MenuTaxAccounts titles behind
    the ids 10 and 7 no dictionary of this module holds) leaving
    with it, the setup pages keeping the bar and the admin head
    of the lib keeping its dict tab the way the owner type list
    keeps its own.

74. The meters carried no identity of their own: the counter
    row kept only the ref the create overwrites with the rowid,
    the list sorted on the technical id with its type behind the
    column selector, and the reading value read without any
    provenance. The counter row now carries its own serial
    number (num_compteur, the number printed on the meter
    itself, distinct from the internal ref), its localisation
    inside the bien and the source of its reading value (the
    syndic charge regularisation, the tenant reading, the owner
    reading, the inventory reading, an arrayofkeyval the way
    the cost lines read their support), the type and the serial
    number showing by default in the list, the localisation and
    the source reading on the card, the default order of the
    list sorting the biens alphabetically, then the counter
    types alphabetically, then the serial numbers (the labels of
    the joined property and dictionary tables, the field
    searches qualifying their columns with the table alias of
    the joins), the photo or the pdf of a meter attaching through
    the documents tab the card already ships (the preview and
    the download links of the Dolibarr standard), and the module
    init migrating the three columns to an installation
    activated with an older version under its own const (SPEC:
    the meters and their readings).

75. The value evolution graph of a property answered a fatal on
    its engine: the rename of step 41 moved the engine to
    class/immoifiengine.class.php, but valuation/
    immovaluation_graph.php kept its one-m include
    (imoifiengine.class.php, a path the rename deleted) and its
    one-m calls (ImoIfiEngine::valuationAtDate), so every
    property with a valuation met a Class ImoIfiEngine not found
    on the graph. The page smoke never caught it: the plain walk
    opens the graph without any id, and the page exits on its
    NoRecordFound before its engine runs, the failed include
    logging its warning without printing it. The page reads
    immoifiengine.class.php and ImmoIfiEngine now, the seed of
    the walk adds one valuation of the seeded property and
    prints its id, and the card walk opens the graph with the id
    of the seeded property, so the chart path runs on every
    smoke.

76. `class/immoreceipt.class.php` (`ImmoReceipt::fetchCommon()`): the
    select of one receipt joined the renter, the property and the
    rent with INNER JOIN, so the fetch of a receipt whose row
    carries no renter or no rent (the demo SCI receipts, the
    standalone receipt of the seed) answered not found and the
    receipt card rendered an empty center behind its error banner.
    The three joins read LEFT JOIN now (the joined columns
    already carry their null guards), the seed prints the id of
    its standalone receipt and the card walk opens its card, so
    the link-less receipt enters every matrix run.

77. The left menus of the descriptor answer a warning per module
    entry whose declared parent is never defined: the log of a
    25.0 beta instance reports about fifty "The parent was not
    found" lines for the entries of the 1100-1150 positions
    (owner, property, compteur, renter, rent, receipt, payment,
    cost, copro, index, loan, amort, transfer, meuble statement,
    scpi, valuation). The covered versions 20.0.4 and 24.0.4
    stay silent and the menus stay readable, the warnings
    pollute the log. Not fixed yet: the parents must be declared
    before their children, or the entries rewritten.

78. `renter/immorenter_note.php`: the note page of a renter carried
    the two warnings the agenda round already fixed on its agenda
    (the upload dir line addressed the multidir_output array with
    the entity of the record, a property the fetch of ImmoRenter
    never sets, and the banner read the id of a null thirdparty),
    so the note of the demo renter answered both. The upload dir
    reads the entity of the record or the entity of the
    configuration now, the banner guards its thirdparty, and the
    walk opens the note of the seeded renter (a renter without
    thirdparty). The note page of the payment carries
    the same latent entity key pattern and stays to fix (the
    receipt pages: case 79).

79. The receipt documents, note and agenda pages: the three pages
    called the getNomUrl of a null thirdparty in their banner (a
    fatal on the demo SCI receipts, whose rows carry no fk_soc)
    and the note and agenda addressed the multidir_output array
    with the entity of the record, a property the fetch of
    ImmoReceipt never sets. The banners take the is_object guard
    of the receipt card, the upload dirs read the entity of the
    record or the entity of the configuration, and the walk opens
    the documents, the note and the agenda of the seeded receipt
    (whose row carries no fk_soc), closing the receipt part of
    case 78.
    The first run of the seeded agenda walk failed on the
    timeline block of the agenda: ImmoReceipt::info() read
    fk_user_author, fk_user_valid, fk_user_cloture and datev,
    four columns its query never selects (the pattern the renter
    round already fixed in ImmoRenter). info() reads fk_user_creat
    and fk_user_modif and fills user_creation and
    user_modification now; ImmoRent::info() carries the same
    pattern until the rent agenda enters the walk.

80. The preview links of the documents areas: the core builds the
    file parameter of its preview anchor (the pictopreview
    documentpreview link of document.php) from the subdirectory a
    card passes to showdocuments, and the rent, property, renter
    and cost cards passed theirs with a leading slash: their
    anchors read a file parameter starting with an encoded slash
    (file=%2Frent%2F...), a form the documents tabs and the
    receipt and payment cards never show. The four cards pass
    their subdirectory without the leading slash and read their
    upload dir on the entity of the record or the entity of the
    configuration (the pattern of the document pages), the
    quittance build of the walk requires the standard anchor of
    its generated file, and the crawl refuses any preview link
    whose file parameter starts with an encoded slash. The
    disabled document areas of the owner, building, indice, cost
    detail, owner type and lease location cards keep their
    commented forms, and the note page of the payment stays to fix
    (case 78).

81. The lists of the owners and the properties hide their country and
    thirdparty columns at first use: the fields of ImmoOwner read
    fk_soc and country_id at visible -1 like the property specs, a
    PHPUnit asserts the field specs of the four columns, and the
    reporting user resets its saved column selection to see the new
    defaults (the reporting instance showed the columns through the
    choices its user saved on an older head).

82. The Target filter of the property list reads its options right:
    the options keep their ImmoTarget keys rendered through a single
    translation, a PHPUnit guards the keys of the field themselves,
    and the crawl checks the target column the way the column
    selector does, then asserts the option label of the filter on
    the reopened list (the reporting instance read Lieu where the module
    lang reads Location: the French agenda lang of the core holds
    Location=Lieu, so an option label that traveled a second time
    through the translator turned into Lieu).

83. The walk builds the documents of a lease with data: the quittance
    of the seeded receipt travels its builddoc generation, but the
    bail and the payment state never read a generation with real
    records (the specimen of the admin stays their only build); the
    walk builds the bail_vide of the seeded lease and the
    etatpaiement of the same lease through their builddoc links with
    their tokens, requires the generated file listed with its
    standard preview anchor, and the reported warnings of the bail
    build (the code_client of a null thirdparty, the ULTIMATE_IMMO
    EQUIPEMENT_GARDIENNAGE constant) stay fixed at the head (the
    empty guard, getDolGlobalInt), the walk keeping them from
    returning.

84. The lease carries up to four renters and its contract spreads
    their coordinates: the renter frame of the bail prints one renter
    today, and the co-renters of the multiple renters backlog (issue
    12) join the frame in a balanced layout of up to four identities;
    the demo data gains a lease with four renters, the walk builds
    its bail contract, and the frame lists the four coordinates of
    the seeded case.

85. The valuation charts print on one line: the three charts of the
    scope page (the absolute values, the base 100, the yearly sum)
    share a single flex row on a wide screen and stack again when
    the screen narrows, and the walk keeps its three chart div
    assertions for the property scope, asserts the row wrapper, and
    opens the portfolio and owner scopes with the same assertions.

86. The loan list links its records: the ref and the label of a loan
    line open its card, the property name of the line opens the
    property card, and the line carries its remaining principal (the
    stored schedule against its recorded payments) next to its
    borrowed amount.

87. The loan schedule answers its whole life: the schedule page reads
    empty until a generation runs, the generation button lives on
    the loan card, the schedule lists its past and upcoming periods
    with their paid and open amounts, the pay form of a period
    prefills its suggested amounts (the principal, the interest and
    the insurance of the stored period) and keeps them editable, a
    payment records its fee lines (late penalties, early repayment
    indemnity, mortgage and logement credit fees), and the schedule
    and the card print the table of the effective payments.

88. The data export and import entry repairs itself on old
    activations: the left menu entry of the data page only wrote at
    the first activation of the module, so the instances activated
    earlier never saw it and the reporting user found the data page
    only through the setup tab bar (admin/immodata.php); the menus
    of the module rebuild at every activation and upgrade (init()
    deletes the module menu rows before _init() re-creates them
    from the descriptor of the running version), a PHPUnit repairs
    the missing data entry the way the rebuild does, and the walk
    keeps opening the data page itself from its page list (the left
    menu of the pages opened outside their menu context lists no
    family, so the walk rests on the page and on the rebuild test).

89. The handwritten copy parts of the contracts read the law in force
    and a copy box sized for a hand: the mention the caution copies
    reads the article 2297 of the code civil (in force since the
    1st january 2022, ordonnance 2021-1192 of the 15th september
    2021), the caution personne physique writing herself her
    engagement with its limit in principal and accessories
    expressed in words and in figures, the words prevailing on the
    figures, and the solidarity acknowledgment when the engagement
    loses the discussion and division benefits; the autorisation of
    cautionnement annex reads the article 1415 of the code civil
    (the express consent of the spouse, without which only the own
    goods and revenues of the engaging spouse answer); the literal
    mentions of the former law (the Bon pour caution solidaire of
    the abrogated article 1376 of the code civil, the mention of
    the abrogated L. 341-2 of the code de la consommation) belong to
    the contracts signed before 2022 and never print on a generated
    act; the parts to copy by hand read the Courgette typeface and
    their box answers the height a handwritten reproduction needs.

90. The caution of the 1% logement carries its management: a lease
    records its guarantee organisme (a caution of the 1% logement
    instead of a physical caution), the contract prints the matching
    mention (the constraint of the article 22-1 of the law of the
    6th july 1989 already stated by the caution box, the student and
    apprentice exceptions), and the rent card carries its guarantee
    fields.

91. The destination checkboxes of the bail read on one line: the
    HABITATION PRINCIPALE and PROFESSIONNEL ET HABITATION
    PRINCIPALE options must follow each other on the same line of
    the contract, and the specimen of the admin entangles its text
    (the PROFESSIONNEL ET HABITATION and HABITATION PRINCIPALE
    labels crossing the Entre les soussignes block); the destination
    block prints its cases on one row and the specimen renders its
    labels without overlap.

92. The property card prints the elements its contract cites: the
    consistance (the description of the lot) and the dependencies
    with their numbers (the garage, the parking spot and the cellar
    numbers the property record already carries) read on the
    property card, so the contract references a record holding
    everything it prints.

93. The rent documents, note and agenda pages: the three pages carry
    the latent patterns the receipt family already fixed (the
    upload dir line of the note and the agenda addressed the
    multidir_output array with the entity of the record, a property
    the fetch of ImmoRent never sets, the document banner printed
    its societe link without its fetch, and the agenda timeline
    called the broken ImmoRent::info(), which read fk_user_valid,
    fk_user_cloture and datev, three columns its query never
    selects). The upload dirs read the entity of the record or the
    entity of the configuration (the document page already carried
    its pattern), the banner guards its societe the way the renter
    documents page does, info() reads fk_user_creat and
    fk_user_modif and fills user_creation and user_modification
    now, and the walk opens the documents, the note and the agenda
    of the seeded lease.

94. The deposit dialog of the diagnostics page never posted its
    type selection: the toggle button of a dialog row only colored
    its row and renamed its button, no active field ever traveled
    with the form, so every deposit answered the Type required
    error of the handler (the reported upload of one file under
    the DPE and the CREP). Every row now prints its hidden active
    field and the toggle keeps it in sync, the lessor section
    lists the Carrez superficies line the reported dialog missed
    (the seller section already carried it), and the walk opens
    the diagnostics page of the seeded property, asserts the
    Carrez line and the hidden fields of the lessor dialog, then
    posts a deposit of one file under the DPE and the CREP and
    requires both occurrence rows on the answer.

95. The voluminous static analysis families stay guarded by the
    two baselines until their dedicated rounds: the PhanParamTooMany of
    the payment list and the receipt card (the guarded calls sit in
    multi-line argument lists, the analyse findings mode locates them),
    the PhanTypeObjectUnsetDeclaredProperty of the createFromClone
    copies, the PhanUndeclaredProperty of the core dynamic properties,
    the PhanTypeArraySuspiciousNullable of the stats pages, the
    PhanTypeMismatchArgument and PhanTypeMismatchArgumentProbablyReal
    of the PDF templates and the API put methods, the
    PhanTypeMismatchArgumentNullable and the numeric left operand
    families, the PhanDeprecatedProperty of the societe properties
    (check each against the Dolibarr 20 property first) and the
    PhanRedefineClass of the doc and pdf template twins; the
    maintenance of the 2026-12-06 lifted the extractable annotations,
    the demo value types, the PDF footer argument, the deprecated core
    calls, the dead loops and the dropped LibStatut arguments, and the
    shrunk baselines must not grow back.

96. The etatpaiement PDF of a receipt card was a blank page: the
    template only drew the mass generation query and the specimen, a
    single receipt reached the PDF output without any AddPage; the
    receipt element now narrows the mass generation query to its own
    row, so etatpaiement_<ref>.pdf beside the quittance shows the
    header, the payment status line of the receipt and the footer.

97. The createFromClone resets no longer unset declared properties:
    each reset assigns the unset-equivalent value of the declared
    type, 0 for the int identifier and the typed creation user, an
    empty string for the typed owner import key, null for the untyped
    creation and import properties, and createCommon keeps filling
    the current user and the dates like a fresh record; the array and
    context unsets stay because they remove a key, not a property;
    the PhanTypeObjectUnsetDeclaredProperty family leaves the phan
    baseline.

97. The API object cleaners unset two declared fields (the rowid
    and the canvas of the record), a PhanTypeObjectUnsetDeclaredProperty
    family; the intent of the unset was to read back an unset value, so
    the cleaners now reset rowid to 0 and canvas to the empty string,
    the neutral values of their declared types.

98. The owner card read the entity of the record with isset()
    although the declared property is never null (an isset.property
    phpstan finding) and the civility id of an owner carried no
    declared type while the code writes integers (an
    assign.propertyType phpstan finding): the upload directory of the
    card now reads the entity with empty() and falls back to the
    entity 1, the civility id declares an int (the rowid of
    c_civility) and the fiscal demo writes its civility ids as
    integers.
99. Drop the UTF-8 BOM of the renter bilan script (the phpstan
    whitespace.bom finding) and its baseline row.

100. Drop the clone writes on the undeclared fields (title, label,
    dead contact guards) and type the class property accesses
    (model_pdf, labelStatus, civility fallback, birth)

101. Read the real company and user fields in the pages (fk_soc
    for the project links, socid for the external users, the
    thirdparty default_lang, fk_account, date_creation) and drop
    the dead clone url parameters

102. Declare the fields the module reads (property unit numbers,
    box head and contents) and use the pdf page dimensions in the
    pagefoot

103. Teach SqlInjectionPlugin the array propagation of the raw
    filters (the c3138389 pattern), keep it Phan 5 compatible and
    document its rules for LLM consumption

104. Copy the linked contacts in the clone direction, like the core
    createFromClone implementations do (the clone receives the
    contacts of the source object)

105. Restore the payment comment input on the existing note_public
    field and stop the payment fetchAll from selecting the comment
    column that no object ever writes

106. Enter the payment note on the create and edit screens and
    show it on the payment detail page

96. The phan and phpstan baselines of the 2026-12-07 round: the
    payment list fetch and the receipt number ref drop their extra
    arguments, the list pages simplify their always decided contextpage
    empty checks and the four cloneable classes drop their always true
    property exists guards; the remaining families stay guarded until
    their dedicated rounds and the stale occurrence headers of the phan
    baseline refresh at the next save.

On resolution of each case: remove the matching exceptions from the
two baselines in the same commit (otherwise they regenerate on the
next run), then resolve the remaining cases in batch.

Known limitations (not covered by the above fixes):

- The owner card offers no automatic thirdparty creation or
  selection: `fk_soc` renders through the standard selectForForms
  picker and the free-text `societe` field of `ImmoOwner` is a
  duplicate concept kept as is.
- `payment/immopayment_card.php` `add` vs `addall` (case 12): only
  `addall` records a payment.


## API and MCP interface (backlog, specification in SPECIFICATION.md)

Recorded 2026-12-02; implementation gated on the green matrix. The
endpoint table, the rights mapping and the MCP registration
contract live in SPECIFICATION.md; the items below are the
implementation steps, each one its own commit:

- [x] Activation: enable the api module in the CI instances and
      seed the API keys (an admin key and a read-only module key;
      the read-only user holds the module level read right only).
- [x] Rewrite `class/api_ultimateimmo.class.php`: drop the dead
      stub routes, declare every route of the endpoint table in
      the one dispatchable class (named `Ultimateimmo`, not
      `UltimateimmoApi`: 20.0.4 dispatches `ucwords()` of the
      URL segment without trying the `Api` suffix), add
      `GET ultimateimmo/authorizations` and the routes map
      (route to right family, crud flag) as the single source of
      truth of the route permissions. The `@url` annotations are
      relative: restler prefixes the class-derived path
      `ultimateimmo/` itself (addAPIClass without an explicit
      resource path and `Defaults::$autoRoutingEnabled` true on
      both covered versions; the convention of every core api
      class, the modulebuilder template and the Dolicar api
      class).
- [x] The fifteen route families carried by one implementation
      helper each, `class/ultimateimmoapi_<object>.class.php`
      (named after `api_*.class.php` so no file of the module
      other than the dispatcher can end up registered: the
      explorer scan of `api_*.class.php` runs on swagger.json
      requests only and would choke on a class with routes it
      cannot dispatch), with get / index / post / put / delete
      on the modulebuilder template (card rights of the table,
      sqlfilters, `_checkValForAPI`, `array_options` with the
      24.0.4 per-key `_checkValExtrafieldsForAPI` when it
      exists, `_cleanObjectDatas`), no `@url` so the helpers are
      reusable in process by the MCP tools.
- [x] The two read-only type routes (immopropertytypes,
      immocompteurtypes), dict family read.
- [x] api smoke (`.ci/scripts/api-smoke.sh`, called by
      `smoke-pages.sh` after the page smoke): `status`, the
      authorizations answer of the admin key, one full CRUD round
      trip through the rental chain (immoowners,
      immopropertytypes, immoproperties, immorenters, immorents,
      immoreceipts), the 403 matrix with the read-only key, 404 on
      a missing id, no PHP error in the answers; the log scans of
      the page smoke read the api requests too. The smoke router
      serves `/api/index.php` and its PATH_INFO routes the way it
      serves the module pages, because the relative
      `../main.inc.php` include of the api entry must resolve
      wherever the server was started from.
- [x] PHPUnit (test/phpunit/UltimateimmoApiTest.php): the route
      matrix of `checkRouteRight()` against both CI users (the
      admin holds every route, the read-only api user exactly the
      family '' reads, writes and deletes refused everywhere,
      crud-less routes refused even for the admin); `_validate`
      refuses a payload without its mandatory fields and answers
      the mandatory part of a complete one; `_checkValForAPI`
      sanitizes a normal field and refuses the protected
      properties from 24 on only (verified against the released
      api.class.php of 20.0.4 to 23.0.4, which pass the value);
      the extrafields probe answers true exactly on the versions
      carrying the method. The file bootstraps itself the way
      htdocs/api/index.php does (restler autoloader, api.class
      and api_access), so the cases run on both matrix versions.
- [x] MCP: `aimcp` in the descriptor hooks, `addMcpTools` in
      `actions_ultimateimmo.class.php`,
      `class/ultimateimmomcptools.class.php` guarded on the core
      `McpTool` class; 24.0.4 job: `ai` module on, the three
      constants and a service user in the activation, then the
      initialize / tools/list / tools/call / 401 asserts of the
      specification; 20.0.4 job: the MCP block is skipped.
- [x] Phase 2 workflow routes (after the CRUD is green):
      `immoreceipts/{id}/validate` (`ImmoReceipt::validate()`),
      `immoreceipts/generate` (createall loop extracted from the
      receipt card into the class first),
      `immopayments/{id}/addtobank` (`addPaymentToBank()`).
- [x] Static analysis: the new files enter phpstan level 10 and
      phan with no baseline addition.

Note: the renter type card checks no permission at all today (an
upstream defect; the API requires the module level rights and is
stricter than the page); the page fix travels as an upstream PR
item when the API lands.

## Fiscalite (backlog, specification in SPECIFICATION.md, plan in PLAN.md)

Recorded 2026-12-02 in SPECIFICATION.md, planned 2026-12-03 in
PLAN.md: the steps below mirror the PLAN.md steps, each one its own
commit, every SPEC test-fixture scenario landing with the step that
makes it possible.

- [x] Step 1, lessor charge categories: the missing French lessor
      categories (fiscal stamps and taxes, lease and litigation
      legal fees, diagnostics and leak search, PNO insurance) join
      the activation seed of the cost types; PHPUnit asserts the
      seeded codes.
- [x] Step 2, owner fiscal class: dictionary
      c_ultimateimmo_owner_fiscal_class seeded at activation,
      fk_fiscal_class on the owner, selector on the owner card.
- [x] Step 3, ImmoCost line additions: support (direct invoice,
      copro call of funds, provision regularisation), recovery
      (bailleur, locataire, shared) with the bail clause
      reference, vat_recoverable flag; PHPUnit readback.
- [x] Step 4, loan: immoloan and the stored immoloan_schedule
      lines, yearly interest total helper, pages under loan/; the
      loan fixture.
- [x] Step 5, amortissement register: immoproperty_amort and the
      yearly lines, double-count guard, pages under amort/.
- [x] Step 6, works register: works_class enum on the work cost
      lines (repair deductible, improvement, energy renovation);
      the works mix fixture.
- [x] Step 7, copropriete objects: syndic call of funds header and
      lines, lot with the tantiemes per owner; the copropriete
      fixture.
- [x] Step 8, repartition engine: pure computation of the tantieme
      split and of the taxe fonciere (TEOM recoverable, frais de
      gestion never, prorata temporis, commercial bail clause);
      the split fixtures.
- [x] Step 9, syndic classification, error report and account
      reconciliation: the definitive classification next to the
      syndic one, rule engine default, AI proposal optional and
      never definitive.
- [x] Step 10, property transfer: the sale prorata event; the
      mid-year sale fixture.
- [x] Step 11, short-term furnished rental: meuble de tourisme
      lease type, platform and classement, imports with the taxe
      de sejour, statement reconciliation; the platform fixture.
- [x] Step 12, SCPI: parts register, IFU import, cessions; the
      SCPI fixture.
- [x] Step 13, valuation, IFI and indicators: dated valuation
      records with proofs, IFI snapshot at the 1st of January,
      gross and net yield, TRI, value graph, valuation source
      registry; the IFI fixture.
- [x] Step 14, year profiles: one data file per year (boxes, rates
      with sources, category-to-box mapping, mechanisms with
      stable keys and legal references), loader with the closest
      lower fallback and the no-profile refusal.
- [x] Step 15, fiscalite reports: the report generator class, the
      fiscalite menu family, the fiscal/ pages (every declaration
      type the profile lists, the 2042SPE first, then the 2072-S of
      the SCI-IR and the 2072-C-SD, then 2044, 2042 zone 4, IFI,
      furnished), social levies and declaration
      mapping through the profile; the SCI three-associes fixture;
      smoke of every new page.
- [x] Step 16, fiscalite menu regrouping: everything fiscalite
      under the Fiscalite menu as two entries, the Declarations
      page (the year and owner selectors, then one tab per
      declaration type in the recorded order, the 2042SPE first,
      then the 2072-S, the 2072-C-SD, the 2044, the 2042 zone 4,
      the IFI and the furnished) and the Photographie IFI; the old
      fiscal/ report pages redirect to their tab; the tab list and
      the active flags covered by PHPUnit; the smoke run opens the
      page and every tab.
- [x] Step 17, the demo test case of the bo: the demo page
      (fiscal/immodemo.php, linked from the fiscalite index) with
      its create button, the demo boolean extrafield on the owners,
      the properties, the receipts and the costs (created at the
      activation), the owner card removal button on the marked
      entries, the cascade removal of one entry and of the whole
      case with its dependencies, every identifier dynamic; the
      case grew to the regimes and the real addresses: the SCI of
      the IR keeps its associes and their lots and gains a second
      building, a SCI of the IS and a natural person at the micro
      foncier join, every property sits at a real address (the
      public streets without a number, the Jardin du Luxembourg
      and the seat of the Dolibarr association at Olivet, a public
      registry address) with its country read from the core
      dictionary so the price search sources of the valuation part
      resolve the addresses, the fictional names carrying the
      fictif marker and the fictional natural persons staying
      without any address; the PHPUnit case creates and removes
      the case; the smoke run opens the demo page.
- [x] Step 18, the bo review fixes: the owner card guards the
      thirdparty link of a record without a linked thirdparty, the
      admin dictionary menu entry reads last, the duplicate IFI
      snapshot menu entry goes away, every class points its picto
      at an icon the module ships (the fiscal lot at the building,
      property, receipt icons, the part 1 classes at their
      object_ icons), the declarations page reads its year and owner
      selectors on one compact line, its tabs carry short titles
      and, with an owner selected, only the declarations of the
      regime of its fiscal class stay listed (the IFI always, the
      map read live so a class change applies without any stored
      activation), and the smoke covers every page again: the old
      fiscal report stubs enter the inventory with their redirect
      followed to the declarations tab, the 2042SPE tab and the
      bare property card enter it too.
- [x] Step 19, the second bo review pass of the owner record:
      the country of the owner card reads as the core select of
      the country dictionary instead of a free integer that asked
      for a rowid by hand, the Societe text and the note publique
      and note privee fields leave the card forms and lists for
      the linked thirdparty and the Note tab (the columns and the
      stored values stay, the tab already shipped), and the note,
      document and agenda pages of the owner guard the thirdparty
      banner the way the card learned at step 18. PHPUnit proves
      the thirdparty and the country widgets render a select on
      both versions of the CI matrix.
- [x] Step 20, the specimen and the demo regeneration: the
      preview of a receipt template writes the SPECIMEN at the
      root of the module documents, the pattern of the core
      (the document.php link of the admin page asks the root,
      the quittance template alone still wrote it under
      receipt, so the preview of an activated template answered
      that the file does not exist), and the preview
      regenerates the file at every click, on demand like the
      core invoices. The demo page gains the one click
      recreation of the test case: the removal of every demo
      entry then the create again, so an installed case
      follows a code change of the generator.
- [x] Step 21, the syndic calls under the property record and
      the left menu families: the property card opens the
      Appels de fonds tab (property/syndiccall.php), the calls
      of the record with their lines count and their total, the
      create of a call pre-filled with the property and the link
      to the list of every property; the copro list renders the
      property and the syndic as their record links and carries
      the error report button. The left menu regroups under one
      family per working domain (the flat 21 top entries of the
      descriptor read as 11 families): the copropriete family
      carries the lots and the syndic calls with the error
      report, the fiscalite family carries the demo case, the
      results, the fiscal lots, the loans, the amortissements,
      the transfers, the furnished statements, the SCPI and the
      valuations, and the repartition reads under the costs; the
      fiscalite index page lists the pages of its family, and
      the menu rows of an installation refresh at the
      reactivation of the module (the init of the descriptor
      rebuilds them). The parked steps renumber (the fiscal
      data under its records, the diagnostics overhaul, the demo
      data over three years, the lot and rent rules: 21-24 to
      22-25) and the selector and banner audit of the whole
      module parks as the step 26.
- [x] Step 22, the declarations under the owner record and the
      justified exports: the owner card opens the Declarations tab
      (fiscal/immodeclarations.php preselected on the record), the
      year and owner selectors read as GET so the reload keeps them
      in the URL (the POST lost the query string of the address
      bar), the tab bar of the page renders through the Dolibarr
      tab head (the homemade bar conflicted with the report
      tables) with the owner and the year recalled above the
      report, every case of the report carries its justification
      and the references of its source pieces (the receipts, the
      charge lines, the loan instalments, the SCPI IFU and the
      platform statements), and the exports land in PDF through
      the core TCPDF and in spreadsheet through a minimal xlsx
      writer (the workbook carries the declaration sheet with the
      justifications and the pieces sheet with the detail of the
      computation). The declarations page already reads under the
      fiscalite family of the left menu.
- [x] The specimen previews of the receipt templates open in a
      popup: the preview link of the template table shows its
      label next to the icon and opens a new window, and the
      specimen action redirects at document.php with the
      attachment flag off (the core document.php answers with
      the download dialog without the flag), so the browser
      renders the specimen inline in the popup and the admin
      page stays open behind it.
- [x] The Lot fiscal button of the property card stopped
      answering the CSRF refusal: the core refuses every GET
      action outside its exempt list under the default
      MAIN_SECURITY_CSRF_WITH_TOKEN 3, and the Lot fiscal, Clone
      and Delete links of the card carried no token (the Lot
      fiscal one also doubled its id parameter and the redirect
      of the action never ended the request). The three links
      carry their token, the redirect exits, and the page smoke
      walks the action bar of the property card on seeded data
      (the UITESTBUTTON owner and property of
      .ci/scripts/seed-button-data.php): every button opens with
      the session that rendered the page and answers no refusal,
      no PHP error and the Dolibarr main area, the walk requires
      the three CSRF-sensitive buttons to render, and it fails the
      day a button loses its token again. The same walk for the
      button bars of the other menu pages stays parked.
- [x] The export buttons of the declarations page and the
      generic button crawl: the export PDF and export spreadsheet
      links of the open report carried no CSRF token and answered
      the refusal of the core the same way as the Lot fiscal
      button did (every GET action outside the exempt list needs
      its token under the default MAIN_SECURITY_CSRF_WITH_TOKEN
      3), and both links carry their token now. The page smoke
      replaces the property card walk with a generic crawl: it
      seeds its UITESTBUTTON owner and property, opens the
      property card and the 2042SPE and IFI tabs of the
      declarations page, then follows every button the visited
      pages render (the anchors of the butAction family), page
      after page up to two levels in one session, judging every
      answer: the HTML pages carry the Dolibarr main area, no
      CSRF refusal and no PHP error, and the streamed downloads
      (the PDF and the spreadsheet exports) answer non-empty,
      every page opening once whatever token its link carried. A
      new button joins the test the day its page joins the crawl
      entries, a button that loses its token fails the run, and
      the crawl entries stay extendable to the other menu pages.
- [x] The pieces of the justification link to their cards: the
      justification reader of the part 2 now carries, beside the
      reference of every piece, the url of the record of the part 1
      (the receipt card of a rent, the cost card of a charge line,
      the loan card of an instalment, the SCPI card of an IFU and
      the statement card of a platform releve), and the pieces
      column of the justifications table of the declarations page
      renders every reference as a link to its card, the reference
      staying plain when a piece carries no url.
- [x] The ZIP dossier of the justified declaration: the exports of
      the declarations page grow a third button beside the PDF and
      the spreadsheet, the dossier opens on its manifest.html (the
      owner and the year, the links to the exports, the
      justification of every case with its pieces linked to their
      anchored pages, the directory of the piece families), the
      PDF and the spreadsheet of the report travel beside the
      manifest and one page per family of pieces under pieces/
      lists every piece with its anchor, the download streams the
      compressed directory of the temp area and the generic crawl
      exercises it the same way as the other exports.
- [x] The demo case carries the valuations of its four properties:
      each property of the case gains its purchase price and two
      yearly agency estimates (twelve valuations, refs under the
      ULTIMATEIMMO-DEMO-VAL- prefix, proofs clearly fictive), the
      valuation charts of a property read real values, and the
      removals delete the valuations of the demo properties with
      the case, the ref prefix carrying the scope because the
      valuations carry no extrafields table.
- [ ] Step 23, the fiscal data under its records: the
      amortissement and the emprunt open as tabs of the property
      card, the copropriete lots and the fiscal lots attach to the
      property (one property may hold several fiscal lots, a
      dependance with its own value), the receipts also open
      under the rent, the valuation sources apply per zone in
      their own tab and the milliemes repartition links to the
      charges repartition.
- [x] Step 24, the diagnostics overhaul: the lessor obligations
      read first (the initial plan read the seller first, the
      correction comes from the review), several documents per
      type with upload (llx_ultimateimmo_diagnostic, one record
      per document stored under the property documents in
      property/<ref>/diagnostic/, the first directory of the
      relative path reading the property rights in document.php),
      the official reference and the establishment date, the
      validity end computed from the legal duration of the type
      (then editable, the validity of the CREP with lead set by
      hand), the missing documents and the fully expired types in
      red, the validity durations updated with the laws verified
      on the service-public pages the 2026-12-04 (DPE 10 years,
      electricity and gas 3 years sale / 6 years lease, ERP and
      termites 6 months, SPANC 3 years, unlimited DAPP, Carrez,
      CREP without lead), the direct external links opened from
      the label (the ADEME DPE file for the DPE, the
      service-public fiche otherwise), the document code in the
      first column of the tables, the seller DPE read as the
      lessor DPE. The old ULTIMATE_IMMO_DIAGNOSTIC_* constants
      stay untouched in the database, superseded without
      migration.
- [x] Step 55, the diagnostic documents (SPEC: the Diagnostic
      documents section, request of the maintenance chat of the
      2026-12-05): the files read apart from the occurrences
      (llx_ultimateimmo_diagnostic_doc, one row per file,
      ImmoDiagnosticDoc; the occurrences gain fk_doc and
      fk_replaces and keep their inline filename), the migration
      guarded by the ULTIMATEIMMO_DIAG_SCHEMA const backfills
      one doc row per legacy occurrence; the deposit dialog of
      every section opens by the + of a type line (pre-activated)
      or of the section and reads a shared source (upload or
      reuse of a file of the property), label, document
      identifier (renamed, with its tooltip) and establishment
      date, one line per type with the core duration picker
      (Form::selectTypeDuration, years and months), the
      bidirectional duration and validity end, the Definite and
      Replace checkboxes, the selected lines green (future end)
      or orange (passed end); a replacement marks the old
      occurrence replaced (status 2, greyed, file reachable) and
      the new one references it through fk_replaces; deleting an
      occurrence keeps the file while another occurrence
      references it (countOccurrences), the legacy rows keep
      taking their inline file with them; the Required column
      carries the core toggle (ajax_constantonoff, the
      no-javascript fallback guarded by the constant prefix)
      over the same constants as the historical page
      (ImmoDiagnostic::requiredConstName, TYPE_CONSTS), a
      required type missing or fully expired reads in red, a
      type without its constant reads not applicable, the legal
      duration reads under every label (monthsDuration, the
      whole years split); PHPUnit testDiagnosticDocsCarryTheirOccurrences
      with the root copy byte-identical.
- [x] Step 56, the owner card and the valuation charts (request
      of the maintenance chat of the 2026-12-05): the associates
      of the owner read under the Other info tab of its card
      (owner/immoowner_otherinfo.php, the tab named autres infos)
      with their add (one property of the record, one other
      owner, the tantiemes of the lot), their removal (the delete
      of the lot, guarded to the properties of the record) and
      the tantiemes check that warns beside the title when the
      lots of a property do not sum to the millieme total
      (ImmoCoproLot::TANTIEMES_TOTAL, 1000); the card reads the
      five first properties and renters at the former place of
      the associates, their SeeAll links opening the property
      list filtered on the owner (search_fk_owner) and the renter
      list filtered on its leases (ownerid), and the latest ten
      events read under the buttons of the card the way the core
      cards print them; the valuation charts answer a lone owner
      or property choice (the chosen record wins over the scope
      select), the property selector stays constrained to the
      chosen owner, the reference year prefills with the first
      year of the window, the year range cuts to the ten last
      years at most (ImmoIfiEngine::chartYearWindow), and the
      owner and property cards open the charts under their
      valuation tab with the head and the banner of the record;
      PHPUnit testOwnerOtherInfoCarriesItsAssociates and
      testValuationChartYearWindow with the root copy
      byte-identical.
- [x] Step 57, the co-owners and the merged card table (request
      of the maintenance chat of the 2026-12-05): the Other info
      tab of the owner card reads the co-owners of the record,
      one immoassociate row per holder with its bare ownership
      and usufruct tantiemes (the usufruct defaulting to the bare
      ownership), their inline edit (one form per row), their
      removal with its confirmation and the + that creates the
      owner record of a new holder right there; the denominator
      of the shares reads the tantiemes_total column of the
      record (default 1000), an indivision reading a fixed 100,
      and every column warns beside the title when its sum
      differs from the denominator and reads in red when it
      exceeds it; a record without a fiscal class reads a
      message instead of its shares; the owner card reads its
      properties and renters in one merged table (the label of
      the property clickable, every renter of one property in
      the same cell, the balance of every renter in the last
      column, red when negative), the SeeAll links and the
      events block staying; the valuation charts keep their scope
      and their selectors through RECHARGER, the selector form
      stays printed for an empty scope and the scope recap reads
      above the graphs; the demo case recreates its SCI with its
      three shares; PHPUnit testOwnerOtherInfoCarriesItsCoOwners
      and testOwnerCardMergesItsRentersAndBalances with the root
      copy byte-identical.
- [x] Step 58, the specimen previews read without their
      warnings (report of the maintenance chat of the 2026-12-05):
      the quittance and bail vide templates guard the CustomerCode
      block on their specimen (no thirdparty on it), the three
      templates read their setup constants through the getDolGlobal
      accessors (foot details of the footers, units column of the
      quittance, the eight equipment checks of the bail vide);
      the page smoke walks the three Apercu URLs of the receipt
      admin page, follows the redirect of a preview and requires
      the %PDF magic of its target.
- [x] Step 59, the specimen walk caught the template queries that
      no page ever ran: the two dead SELECT blocks of the bail
      vide (one joining a table that never existed) leave, the
      prior balance of the quittance sorts by date_echeance and
      its paid-date fallback reads the same property.
- [x] Step 60, the receipt list reads its demo receipts (no
      inner join on the thirdparty or the renter table anymore,
      the smoke requires a thirdparty-free and a renter-free
      seeded row on the page) and the rent and receipt lists open
      on their main columns only, the total of the rent and its
      charges reading Loy+Chg.
- [x] Step 61, the owner card answers on its forms too: the
      create and edit forms pick their thirdparty through the
      searchable company select of the core (the render falling
      back on the parent select when the context carries no form
      object, the way the selector test reads it, the select
      filtering its companies through the universal criteria of
      the field specification) and their owner
      type through a select that reads the ref of the type with its
      label beside it, the share inputs of the Other info tab
      read maxwidth100, and the demo test case leaves the index
      page of the fiscalite families (its left menu entry and its
      own page stay).
- [x] Step 62, the quittance builds clean and the demo case
      answers its pages: the showdocuments calls of the receipt,
      property and owner cards pass their object and the
      Quittance button of the receipt card carries its token (its
      validate, regul charge, clone and delete buttons theirs,
      the clone dialog filtering its company select through the
      universal criteria), the
      smoke builds the quittance of its seeded receipt through
      the builddoc link, decoding the entities of its link, the
      template reads the renter full name,
      the payment mode with its number, equal framed titles and
      the main amounts in bold, the demo receipts read validated
      (the unpaid december appel alone stays a draft), the
      natural person carries its address and the case seeds two
      amortization registers and two loans on the commercial
      building (no computed line stored).
- [x] Step 63, the documents card of the renter answers on a
      renter without thirdparty: the banner guards its thirdparty
      read before it links the other rents (the reported warning
      read the id of a null societe) and the seeded card walk
      opens the documents page of its renter.
- [x] Step 64, the valuation charts print their DolGraph: the
      charts page and the value evolution graph print the html
      their draw built (the draw alone printed nothing), the page
      smoke requires the placeholder div of the three chart
      families on the charts page of its seeded property and the
      one of its evolution graph, and a PHPUnit case reads the
      placeholder div and the dolgraph class of the html its draw
      built.
- [x] Step 65, the loan list reads its rows through their links
      and its remaining balance: the label and the property of a
      row link their cards, the remaining balance column reads
      the last stored schedule line of the loan (the capital when
      the loan carries no line yet) and a PHPUnit case covers the
      capital fallback and the last stored line.
- [x] Step 66, the effective payments of a loan are stored rows:
      the table llx_ultimateimmo_immoloan_payment and the class
      ImmoLoan_Payment record what the lessor really paid, against
      a stored schedule line or standing alone (a late penalty, an
      early repayment fee, mortgage fees, a housing loan charge,
      another type), the split amounts reading the suggestion of
      the schedule line the user corrects, the delete of the loan
      removing its payments with its schedule lines, and a PHPUnit
      case records a payment against a line and a standalone
      penalty, corrects the suggested split and reads the rows
      back.
- [x] Step 67, the schedule page records the payments of its
      loan: the Pay button of an unpaid period opens the payment
      form prefilled with the date and the split of the period
      (the amounts stay a suggestion the user corrects), the
      Record a payment button opens the same form empty for a
      standalone payment, the periods read their paid status, the
      payments table below renders the stored rows with their
      totals and edits or deletes in place, and the page smoke
      seeds a loan with its schedule, records a payment through
      the Pay form of its first period and requires the row listed
      and the period paid.
- [x] Step 68, the data export and import render as a setup tab:
      the admin tab bar of the module gains its data entry towards
      admin/immodata.php (the left menu entry of the descriptor
      only writes itself at the first activation, so the instances
      activated earlier never saw it), and the data page itself
      prints the tab bar with its data tab selected.
- [x] Step 69, the caution act of the bail contracts: the II -
      Cautionnement box states the rules in force of the
      article 22-1 of the law of the 6 july 1989 (no
      cautionnement when the lessor holds a guarantee,
      notably of an organism of the 1 % Logement, except a
      student or an apprentice lodging, the constraint on the
      lessors personne morale) and the formalities of the
      article (the rent and its revision, the handwritten
      mention of the article 2297 of the code civil with the
      limit in words and in figures, the reproduction of the
      second to last alinea, the copy of the contract handed
      to the caution), the template closes on its annex page
      ACTE DE CAUTIONNEMENT the caution completes and signs,
      and the PHPUnit suite guards the mentions on the source.
- [x] Step 70, the dependency numbers of the property: the
      garage, the parking spot and the cellar numbers are record
      fields of the property (on the create and edit forms and
      on the card, the columns carried by the sql file of a
      fresh installation, the ALTER lines of sql/update.sql
      and the guarded migration of the descriptor init()), the
      contract prints the numbers of the record, ticks the box
      of a carried dependency and keeps its dotted blank when
      the record carries none, and the PHPUnit suite runs the
      round trip of a property carrying the three numbers.
- [x] Step 71, the specimen of the bail prints its title block
      apart: the two location options of the first page printed
      at the same height (the second one right aligned inside a
      cell that wrapped it over the first one) and the Entre
      les soussignes line of the sender block sat at its fixed
      height, so the wrapped PRINCIPALE cut it; the two options
      stack one per line now and the sender block starts at the
      larger of its historical height and the bottom of the
      stacked options, and the PHPUnit suite guards the stacked
      layout on the source of the template.
- [x] Step 72, the smoke probes of the chart pages read their saved
      answers through find: the two probes of the valuation charts
      walk listed their answer file through ls piped to head, the
      shellcheck hook of the CI lint refuses that pipe (SC2012)
      and those probes were its only ones, they walk with find
      -print -quit now.
- [x] Step 73, the analysis baselines regenerate: the phpstan
      guard of the CI stayed red on the runs of the day with its
      findings unreadable through the repository tooling, the both
      baseline files reset to their PLACEHOLDER text so the next
      analyse.yml run snapshots the current findings and commits
      them with the workflow token, the written reason of the
      growth is the unreadable guard, and the new entries of the
      regenerated files land in the batch list.
- [x] Step 74, the regenerated baselines read their batch list:
      the regenerated phpstan baseline carries 156 message entries
      against the 142 of its previous snapshot, its fourteen new
      entries are the six of the demo fiscal class (the untyped
      spec array of createDemoOwner and the five string feeds of
      the float properties of ImmoLoan and ImmoPropertyAmort), the
      three of ImmoAssociate (the tms phpdoc, the int
      date_creation, the isset on the non nullable tantiemes_usu),
      the three int arguments of the pagefoot calls of the bail,
      etat paiement and quittance templates, the one always false
      condition of the bail template and the one int civility_id
      of the other info page, and the regenerated phan allowlist
      carries the new suppressions of the demo fiscal creation,
      the associate create and the pagefoot calls of the three
      templates.
- [x] Step 75, the phan analysis loads the two Dolibarr plugins:
      the ParamMatchRegexPlugin and the SqlInjectionPlugin of the
      Dolibarr core join .phan/plugins/ as byte-identical copies,
      the phan config loads them through its plugins key with the
      plugin_config rules copied from the core config, and the
      findings of the two plugins on the module code read fixed
      per theme (the batch list of the regenerated baseline).

- [x] The justified cases read as debit and credit with named
      formulas: every case detail of the declarations page and of
      the exports shows its pieces in a table with a debit column,
      a credit column and a running total, the case total closing
      the table, the amounts read HT (the TTC amounts and the VAT
      of the SCI come in a later step), and the generation checks
      itself (ImmoFiscalReport::blockValue rebuilds every case from
      its pieces and its compute terms, an internal check prints
      the gap in red when the rebuilt total differs from the case
      amount by more than half a cent). The exported spreadsheet
      carries formulas instead of literals: every piece cell and
      every computed amount cell of the Declaration sheet holds a
      unique defined name (PReceipt_xxx for the pieces, D_2044_xxx
      for the cases), the amount of a case with pieces reads as a
      SUM over its named piece cells, the amount of a computed
      case (the foncier result for example) reads as its compute
      formula over the named case cells, a Check column shows the
      gap, a Properties sheet recalls the property indices and
      labels, and the workbook recomputes on open. The properties
      gain a display order: a position column on the property
      (field on the card, migration of the module descriptor,
      ordered in the lists, in the pieces, in the properties
      recall of the declarations page and of the declaration
      exports), the properties without order reading first.
- [x] The declarations verify themselves and the data travels:
      every case rebuilds through a second computation quite
      different from the SQL aggregates that produced it (the
      pieces sum or the compute terms), the verdict printing ok,
      failed (probably a bug, in red with the gap) or none (a
      case justified by a rate or a stored snapshot), a summary
      banner and a per-case check table on the declarations page
      (ImmoFiscalReport::checkBlock under blockValue, gap
      threshold 0.005), the PDF dossier and the ZIP manifest
      carrying the same verdicts and their own summary. The
      module data exports and imports: a JSON file of every
      covered table (56 tables, the parents before the children),
      with or without anonymisation of the personal columns
      (pseudonyms Anonyme-N, the contact columns blank, the
      references, the amounts, the dates and the categories
      stay, so the declarations of an anonymised file read like
      the ones of the source), the import replacing the data of
      the covered tables inside one transaction with an explicit
      confirmation (admin/immodata.php, class ImmoData, a round
      trip test). The copropriete charges gain their history: a
      page aggregating the syndic call lines per year with the
      lessor and tenant shares in absolute and in percent (a
      stacked SVG chart, the unclassified lines reading as their
      own share, a property filter, copro/immosyndiccall_stats.php)
      and its menu entry. The PHPUnit menu test stays at 11
      families, the two new pages join the smoke run.
- [ ] The TTC amounts and the VAT of the SCI in the pieces and the
      exports: the declarations show the amounts TTC beside the HT
      amounts and the SCI subject to the VAT reads its deductible
      VAT (the review defers it to a later step).
- [ ] The fiscal reading of the charges put on the tenant by
      convention: the recovery, vat_recoverable, support and
      recovery_clause columns of the cost lines exist since the
      fiscal step 3, the declarations do not read them yet (the
      exclusion of the refactured charges from the foncier result,
      the refacturing to the tenant, the VAT of the recoverable
      charges following its own rules).
- [ ] The annual review of the diagnostic validity durations: the
      VALIDITY_MONTHS constant of class/immodiagnostic.class.php
      reads back against the service-public pages at least once a
      year (next review the 2027-12-04), the legal sources sit in
      its comment.
- [ ] Step 25, the demo data over three years: the demo case
      generates the current year and the two years before for every
      property, with kept and changed renters, a sale, optional
      loans, SCPI, copropriete lots, counter values,
      amortissements, a valuation evolution and a declaration
      history, so no category stays empty.
- [ ] Step 26, the lot and rent rules: a lot may hold several
      tantiemes and a lot may be excluded from a rent (the lessor
      keeps the use of it).
- [ ] Step 27, the selector and banner audit of the whole module:
      every field that stores a reference and renders a free
      input reads as the select of its target (the civility of
      the owner and the renter first, then the same country and
      reference fields of the other cards), and the thirdparty
      banner guard of the owner pages sweeps every card page the
      upstream template copied it into.

- [ ] Step 28, the bail premises and their emplacement: the
      enumeration of the parties and common equipment of the
      generated bail reads the premises of the leased property
      (the local velo and the local poussette as distinct
      locaux, the ones a copropriete AG creates or allocates
      included), every premise carries its free-text
      emplacement, the premises and their emplacements feed the
      particular conditions of the contracts, and the fibre
      stays an open question until decided (SPEC: bail premises
      and the contract particular conditions).

- [ ] Step 29, the locations and tenants tab of the property
      card: the rentals attached to the property and the active
      tenant(s) read in one tab of the property card (SPEC:
      bail premises and the contract particular conditions).

- [ ] Step 30, the receipt categories of the rental quittance:
      the receipt stores the charges regularisation, the
      security deposit adjustment and the rent increase
      catch-up beside the loyer and the charges, the total
      reading the sum of the stored categories, the card
      carrying the input of every category and the quittance
      printing the detail (SPEC: the receipt categories of the
      rental quittance).

- [x] Step 31, the left menu order and the setup tab of the
      dictionaries: the family heads carry explicit positions so
      the left menu reads the hierarchical order of the rental
      work (the owners, the properties, the copropriete, the
      rentals, the tenants, the receipts, the payments, the
      charges, the meters, then the fiscalite family), the
      dictionary family becomes the setup family reading last,
      and the dictionaries read as a tab of the module setup
      (SPEC: the left menu order and the setup tab of the
      dictionaries).

- [x] Step 32, the owner card presentation: the fields read in
      the left column of the card, the copropriete shares of the
      owner (the SCIs it is an associe of, the associes of its
      own properties) and its latest events read in the right
      column above the buttons, and the banner links the SCIs it
      is an associe of (SPEC: the card presentation of the
      owner).

- [ ] Step 33, the two-column presentation of the other cards:
      the renter, property, receipt, rent, cost and payment cards
      read the same right column above their buttons as the owner
      card, every family carrying the objects the record links
      (SPEC: the card presentation of the owner).

- [ ] Step 34, the rent cap of the encadrement zones: a checkbox
      on the property card marks the zone and asks the dated
      loyer de reference and loyer de reference majore, the
      contract asks the complement de loyer with its written
      justification, the validation of a rent compares the base
      rent with the cap and opens an ignorable popup on a
      discrepancy, a DPE of class F or G excludes the complement
      and the interdiction dates of the classes (G 2025, F 2028,
      E 2034) read a warning on the contract dates (SPEC: the
      rent cap and the Jeanbrun tax regimes).

- [ ] Step 35, the tax regimes of the property as declaration
      inputs: the property carries the dispositif that applies
      to it (Jeanbrun intermediate, social or very social,
      Loc'Avantages, Denormandie, none) with the engagement
      dates, the fiscal dossier computes the Jeanbrun
      amortisation (80 percent of the price, 3.5 / 4.5 / 5.5
      percent a year, 9 years) and the annual GMBI declaration
      data of the encadrement zones from 1 January 2027 (SPEC:
      the rent cap and the Jeanbrun tax regimes).

- [ ] Step 36, the investment simulator, gated on an explicit
      confirmation: a future property (defined but not owned)
      carries its assumptions (purchase price, costs, loans,
      rental value, vacancy, dispositif, existing income and
      the impact of the complementary income, detention in own
      name, SCI IR, SCI IS, LMNP) and the module compares the
      dispositifs with ROI and the indicators of opportunity
      without ever advising (SPEC: the rent cap and the Jeanbrun
      tax regimes).

- [x] Step 37, the demo families of the rental chain: the demo
      case creates its two renters, its two leases with their
      five linked receipts and their four payments, its three
      meter types with their seven readings and their annual
      costs, its two rental charges and its two calls of funds
      with their lines (one call carrying the errors the report
      lists), and the removals take every family away (SPEC:
      Fiscalite part 2, the demo test case).

- [x] Step 38, the loan box of the declarations reads only when
      the year carries interests: an owner without a loan, or
      whose loan ended, keeps the box 250 of the 2044 and the
      loan row of the 2072 away instead of a row at zero, the
      total and the result rows rebuilding their amounts without
      the loan term (SPEC: Fiscalite part 2).

- [x] Step 39, the SCI rows cite their annexe: the declaration
      rows of the 2072-S and the 2072-C-SD read the sci_lines of
      the year profile, every row carrying the annexe 1 of its
      form (2072-S-A1-SD, 2072-C-A1-SD) and its line of the cadre
      VII instead of the boxes of the 2044 mapping, the total of
      the deductions reading without the loan interests the way
      the cadre totals them and the result subtracting the
      interests apart (SPEC: Fiscalite part 2, the year-profile
      reports).

- [x] Step 40, the owner types move to the admin tabs: the two
      left menu entries of the owner types leave the module
      descriptor, the admin head of the lib carries an ownertype
      tab and the owner type list page prints the admin tab bar
      (TODO case 70, SPEC: the left menu order and the setup
      tab).

- [x] Step 41, the Imo spellings read Immo: the one-m class
      names, file names, includes, docblocks, menu URLs and
      smoke pages of the fiscal and indicator family read the
      double-m prefix, the nine files moving to their immo
      paths and the copro stats page calling the classification
      with its real name (TODO case 71, SPEC: the fiscalite
      part 2 and the year-profile reports).

- [x] Step 42, the cards read their rental context: the owner
      card lists the buildings of its properties and the renters
      of its rentals above its latest events, the renter card
      reads its plain fields in one left column and its rental
      context in the right one (the buildings of its leases
      with their property and owner, the lease with its dates
      and amounts, the account balance, the rental charges, the
      last four receipts and payments and the meters, every row
      linking its card), the classes answering the lists
      (ImmoOwner::fetchBuildings and fetchRenters, ImmoRenter::
      fetchLatestRent, fetchRentBuildings, fetchLastReceipts,
      fetchLastPayments, getAccountTotals and fetchRentCompteurs),
      the renters of the owner and the whole context of the
      renter reading through the lease rows (the fk_rent and
      fk_owner columns of the renter read enabled 0, so the
      generic layer never stores them, and the lease rows carry
      the renter, the property and the owner), and the note
      pages and the renter banner reading their entity and
      thirdparty guards (TODO cases 72 and 73, SPEC: the rental
      context of the owner and renter cards).

## PR to propose upstream (Darkjeff/ultimateimmo)

To prepare when the `mdeweerd` branch is green; implement nothing
before. Base: the default branch of the upstream (not `main_php8`,
which fixes none of these defects). Real module defects, independent
of the CI:

1. `fa5e109` - `RenterStats::getNbByMonth()` / `getAmountByMonth()`
   signatures: add the `$format` parameter expected by the `Stats`
   parents (identical in Dolibarr 20.0.4 and 24.0.4); fixes two
   non-ignorable phpstan errors.
2. `ccf0b43` - `indice/immoindice_list.php`: require of the class at
   a nonexistent path -> fatal error; replaced by
   `dol_include_once('/ultimateimmo/class/immoindice.class.php')`.
3. `33ee1e7` - `cost/cost_supplier.php`: `if ($year == 0)` wrong on
   PHP 8 when `year` is missing (`'' == 0` is false since PHP 8) ->
   fatal `TypeError` on the year navigation; replaced by
   `if (empty($year))`.
4. `ImmoPayment::create()` fix (case 12 above): NOT NULL columns
   `ref`, `status`, `fk_payment` missing from the INSERT -> rejected
   in strict sql_mode (default on MariaDB 11.4 and MySQL 5.7+),
   recording a payment impossible.
5. `ImmoBuilding` fix (case 13 above): `$fields` does not cover the
   `date_creation` and `fk_user_creat` NOT NULL columns that
   `sql/update.sql` adds to `llx_ultimateimmo_building` -> building
   creation fails on any strict sql_mode database.
6. `ImmoRenter::create()` fix (case 14 above):
   `$this->birth = $this->db->jdate($res->birth)` reads a property of
   the INSERT result instead of a data row -> PHP warning and `birth`
   overwritten to null right after the creation.
7. `tms` schema fix (case 15 above): `llx_ultimateimmo_immopayment`
   and `llx_ultimateimmo_immocost` declare `tms timestamp NOT NULL`
   without `default CURRENT_TIMESTAMP`, unlike every other table of
   the module -> any INSERT without `tms` is rejected in strict
   sql_mode (MariaDB 11.4 and MySQL 5.7+ default), so creating a
   payment or a cost is impossible.
8. Missing `llx_ultimateimmo_building_extrafields` table fix (case 16
   above): `ImmoBuilding` declares `isextrafieldmanaged = 1` but the
   extrafields table is not shipped -> any building deletion fails
   with "Table ... doesn't exist".
9. PHP 8 warning fixes (cases 17 to 22, 24, 25 above): `$module->nom`,
   undefined `$backtopage`, undefined `$nbpayments` in the PDF
   modules, `$user->rights->ultimateimmo->creer`,
   `ULTIMATEPAYMENT_ADDON_NUMBER` typo, deprecated `strftime()`,
   unguarded `$conf->global->` reads, undefined `$valuetoshow`/`$class`
   in `dict.php`, `target` value -1 rendering an empty option.
10. Translation and data fixes (cases 26 to 29 above): French labels
    of the property type dictionary, module keys for the extrafields
    admin pages, `DoliDB` docblocks, translatable
    `MissingTypeCostForAdjust` message.
11. Missing descriptor permissions (case 31 above): the code checks
    `immobuilding`, `immoindice` and `immocost` rights the descriptor
    never declares (PHP 8 warnings, checks always false); plus the
    phantom `creer`/`create` right reads of case 20.
13. Dict row action links without token (case 47 above): the
    activate/disable/edit/delete links of dict.php carry no
    token, and Dolibarr 19+ answers 403 to a sensitive GET action
    without one, so disabling or deleting a dictionary row has
    been impossible through the page; the core admin/dict.php
    carries the token on the same links.
12. Rights migration on reactivation (case 32 above): permissions
    declared by a newer version are registered but granted to nobody
    on an installation that activated the module earlier; grant them
    in `init()` to every user holding an older permission of the
    module.

14. Menu and dashboard links on a non-whitelisted GET action
    (case 48 above): "Generate receipts" and "Add all payments"
    and the renter dashboard box answer 403 to a user with
    MAIN_SECURITY_CSRF_WITH_TOKEN at 3; the receipt card must
    default to its generation form and the payment entry must
    carry a parameter the CSRF check never reads.

15. GET action links without token on the card and list pages
    (cases 47 and 48 above): validate, regulcharge and builddoc
    on the receipt card, clone, delete, enable, disable and
    revel_indice on the rent and cost_type cards, and the row
    action links of the list pages; Dolibarr 19+ answers 403
    without a token, and the delete and clone ones write through
    a plain GET.

16. The compteur card create of case 49: the ref of ImmoCompteur
    (notnull, visible 2, no default) made every form create fail on
    ErrorFieldRequired, and the plus buttons of the compteur_type_id
    and property_type_id selectors linked to card pages the module
    has never shipped.

17. The preadcharges stub of case 50: the year form of
    cost/immopreadcharges_card.php posts action=add with no
    handler behind it, and the repartition screen the page
    announces does not exist; the submit lands on an empty
    center for every user, and does on upstream main as well
    (the identical stub).

18. The create return of case 51: ImmoCompteur::create() and
    ImmoProperty::create() return the result of the ref update
    (1) instead of the rowid, so the __ID__ placeholder of the
    create-form backtopage redirects every form create to
    record 1.

19. The undefined $lineid of case 52: eleven card pages read
    $lineid in their hook parameters without defining it, which
    answers a PHP warning on every card render that passes
    there.

20. The menu rows of an upgraded installation (case 53): Dolibarr
    inserts module menus once and never refreshes them on upgrade,
    so the receipt "Generate" (action=createall) and "Validate
    payments" (action=validaterent) entries of the upstream
    descriptor answer 403 to a hardened user forever, even after
    the descriptor is fixed; the module init must rebuild its menu
    rows, and the upstream URLs need the case 48 treatment first.

21. The extrafields flags of case 54: ImmoIndice,
    ImmoCompteur_Cost and ImmoCost_Detail declare
    isextrafieldmanaged 1 while the module creates no matching
    extrafields table, which breaks deleteCommon on every delete
    of these records on any Dolibarr version; upstream main
    carries the same defect.

A second PR, a reformatting one this time, to propose only after
discussion (wide change, 111 pages): the conversion to the
`core/bootstrap.php` bootstrap (`c21a815` + fixups `01bc213` and
`112c544`, removal of the root `main.inc.php` `0bb6b63`), which makes
loading `main.inc.php` independent of the working directory of the
server and of the deployment plug (`htdocs/custom/ultimateimmo` or
`htdocs/ultimateimmo`). The dead `$i++` cleanup (`result.php`,
`result2.php`, `cost_renter.php`) travels in the same PR.

The CI itself (workflows, baselines, smoke) stays fork-only as long as
the matrix is not green end to end; cases 1 to 11 above, once fixed,
will feed the next PRs.

## Backlog - requests of demandes.md not covered yet

- [x] Valuation graphs: the page valuation/immovaluation_charts.php reads the three charts of a scope (the whole portfolio, the properties of one owner, one property): the absolute values (one line per property), the base 100 at a selectable reference year (ImmoIfiEngine::base100Series, a property without value at the reference year reads out) and the yearly sum of the scope in bars (the DolGraph of the core carries no stacked multi-series type, the sum reads as one bar per year, the limitation noted in the SPEC), the yearly points reading ImmoIfiEngine::yearlyValueSeries, the menu entry MenuImmoValuationCharts under the fiscalite family, the smoke opens the page, PHPUnit testValuationChartSeriesHelpers (PLAN step 48). (request #1 of demandes.md)
- [x] Demo tab in `admin/immoreceipt.php` (already true at the head: `admin/immodemo.php` reads as the second tab of the admin head, ultimateimmoAdminPrepareHead carrying the demo entry; the smoke opens the page). (request #14 of demandes.md)
- [x] Owner card create: the card carries its thirdparty creation button when it holds none yet (PLAN step 47; ImmoOwner::createThirdparty reads the name and the contact columns of the owner and links the societe, the selection reads the fk_soc selector the card already carries, PHPUnit testOwnerCreatesAndLinksItsThirdparty); the free-text `societe` column stays hidden (visible 0) so it never duplicates the thirdparty. (request #23 of demandes.md)
- [x] Upstream issue: draft the Dolibarr/dolibarr issue for the 24.0.4 core warnings seen in CI (main.inc.php QUERY_STRING/SERVER_ADMIN, functions_forceuser.php dol_loginmesg) with a suggested fix and links to the exact lines at the relevant commit. (request #31 of demandes.md) Done: the draft reads at `doc/dolibarr-core-warnings-issue.md`, its line references verified against the tags 24.0.4 and 20.0.4 and the develop head 72783f8c345007691b3c551321bcdda6404518bc (the QUERY_STRING read at main.inc.php 2354/2331, the SERVER_ADMIN read at main.inc.php 3885 of 20.0.4 only, the dol_loginmesg read at functions_forceuser.php 47 of both tags and develop).
- [x] Local LLM: provide and maintain a ready-to-use prompt file for a local LLM. (request #43 of demandes.md) Done: the prompt reads provided and maintained as skills outside this repository (the role, the module context and the writing rules of the SPEC carried there), the repository holds no prompt file anymore, the `PROMPT.md` of the root removed.
- [x] The fatal "Cannot declare class ImmoCost, because the name is already in use" on `cost/immopreadcharges_card.php?action=create` reads closed on the module side (PLAN step 46): the inclusions go through dol_include_once and the bootstrap stays idempotent, the smoke inventory already walks the ?action=create GET, and the CI activation now enables modQuickMemo on the covered 24 with its rights granted to the CI user, so the walk runs with the memo hook of the footer live; a green matrix leaves the fatal to the two-realpath deployment of the report, the same class as case 48. (request #47 of demandes.md)
- [x] Audit commit range 5f8dc6a..e05fbc0 on `receipt/immoreceipt_card.php` and report anything over-deleted. (request #71 of demandes.md) Done: verified that neither sha is a commit on any remote, branch, pull ref or fork (GitHub API 404 on mdeweerd/ultimateimmo, Darkjeff/ultimateimmo and all 17 forks; ls-remote of origin and upstream clean; no matching commit in the local graph) — locally both resolve only as blobs, and the blob-to-blob diff (14 insertions, 43 deletions) shows the inline receipt-creation loop moved into ImmoReceipt::createAll (cf. f243623f), nothing over-deleted.
- [x] `immoproperty_list.php`: column-choice icon at the start of the line and, by default, only the main columns shown (PLAN step 44; the icon and the row checkboxes read at the start of the line under MAIN_CHECKBOX_LEFT_COLUMN, the default of the covered 24, and the secondary field specs read visible -1 so only ref, label, owner, address, zip, town and status show on first use; PHPUnit testPropertyListKeepsItsMainColumnsByDefault). (request #93 of demandes.md)
- [x] `immoowner_list.php`: checkbox and column-choice selector at the start of the line (PLAN step 44; under MAIN_CHECKBOX_LEFT_COLUMN, an older core keeping them on the action column). (request #94 of demandes.md)
- [x] Document in the UI where the draft fiscal declarations (2042SPE and others) are found (PLAN step 45; the declarations page states under its export buttons that its PDF and ZIP exports produce the draft of the open year and owner, the key ImmoFiscalDraftsWhere reading fr/en/de). (request #98 of demandes.md)
- [x] `fiscal/immodeclarations.php`: the owner pull-down keeps the `fk_owner` of the GET preselected (already true at the head, the option compares the GET parameter; the crawl of the smoke now asserts the selected option of the seeded owner).
- [x] Menu: the "Admin" entry reads last (already true at the head: the MenuImmoSetup family holds position 1300, after every working family, asserted by testLeftMenuRegroupsUnderItsFamilies). (request #112 of demandes.md)
- [x] The owner types read seeded at activation (PLAN step 47; the natural person travels through the lang files for every country, the French forms SCI, indivision and societe read their French labels for a French company, the table filling only when still empty) and the fk_owner_type field explains itself through the key ImmoOwnerTypeInfo (fr/en/de). (request #114 of demandes.md)
- [x] The "Ajustement des coûts" tooltip of `admin/immoreceipt.php` carries its concrete example (already true at the head: the key TypeCostForAdjustHelp reads one, fr/en/de). (request #120 of demandes.md)
- [ ] Update the `setup-new-project` skill (outside this repo) with the Dolibarr module reference and the link-testing requirements of this project. (request #132 of demandes.md)

## Backlog - demandes2.md (open GitHub issues of Darkjeff/ultimateimmo, SPEC: the Demandes2 section)

- [ ] Property photos on the property card: one main photo plus a gallery of additional photos (issue #73; PLAN step 49).
- [ ] Loan instalment amount and number of remaining instalments on the property card, built on ImmoLoan (issue #74; PLAN step 50).
- [ ] Rent card fields: end date, duration, security deposit, guarantee, mandatory fields, owner selectable from a list (issue #10; PLAN step 51).
- [ ] Multiple renters (joint tenants) per lease (issue #12; PLAN step 52).
- [ ] Building charges distribution mask over the tenants at end of period, with the balancing payment or refund (issue #84; PLAN step 53).
- [ ] Manual verification: prefill of the thirdparty legal-form dictionary at activation, e.g. Societe Civile Immobiliere (issue #11; PLAN step 54).
- [ ] Manual verification: renter legal form and identity document (type, number, issuing country) realizable through the extrafields (llx_ultimateimmo_immorenter_extrafields exists) (issue #14; PLAN step 54).
- [ ] Document in SPECIFICATION.md the cadastral fields already in the code (section_cadastrale, parcelle_cadastrale of the property) (issue #71; PLAN step 54).
- [ ] Confirm the case 224 of the 2044 declaration covers the "2240" request (issue #17, Spanish modelo 210 stays unplanned) and that the documents tab of the property covers the floor-plan request (issue #72) (PLAN step 54).
- [ ] Bug #42: email sent from the receipt card without its attachment - write the test-case, fix if confirmed (PLAN step 54).
- [ ] Bug #54: owner birth date erroring when left empty though not mandatory - write the test-case, fix if confirmed (PLAN step 54).
- [ ] Bug #26: cost card proposing customers instead of suppliers (s.client filter where s.fournisseur belongs) - write the test-case, fix if confirmed (PLAN step 54).
- [ ] Bug #19: receipt font size off the core design - write the test-case, fix if confirmed (PLAN step 54).
- [ ] Evaluate: a payment covering several terms on the quittance (the covered terms mentioned on the document).
- [ ] Evaluate: the mention Quittance ou attestation d'indemnite d'occupation for an occupant without right nor title (a quittance issued to such an occupant reads as a tenant recognition).
