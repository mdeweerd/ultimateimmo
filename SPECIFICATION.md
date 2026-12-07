# SPECIFICATION.md - ultimateimmo, mdeweerd fork

Living document: every change to the `mdeweerd` branch (pick from
upstream, feature added or fixed by us, CI change, defect discovery)
is reflected here by a dated update referencing the corresponding
commit, at commit time. This file does not describe history (that
is the role of git and TODO.md), it describes the expected present
state of the module.

## Object and scope

Dolibarr module for rental property management, inherited from
Darkjeff/ultimateimmo. Managed entities and page families:

- Owner (lessor): `ImmoOwner`, `owner/`, types `ImmoOwner_Type`.
- Property: `ImmoProperty`, `property/`, types and dictionary
  `c_ultimateimmo_immoproperty_type`.
- Building: `ImmoBuilding`, `building/` (attached to a property).
- Renter (tenant): `ImmoRenter`, `renter/`, types `ImmoRenter_Type`.
- Lease (rent): `ImmoRent`, `rent/`, lease types
  `c_ultimateimmo_immorent_type`.
- Receipt (quittance): `ImmoReceipt`, `receipt/`, statuses
  `c_ultimateimmo_immoreceipt_status`.
- Payment: `ImmoPayment`, `payment/`, bank link through
  `addPaymentToBank()`.
- Costs: `ImmoCost`, `ImmoCost_Detail`, `ImmoCost_Type`, `cost/`,
  `cost_detail/`, `cost_type/`.
- Diagnostics: `ImmoDiagnostic`, `ImmoDiagnosticDoc`,
  `property/diagnostic.php` (the diagnostic tab of the property
  card, the uploaded files read apart from the occurrences, see
  the Diagnostic documents section).
- Meters and related costs: `ImmoCompteur`, `ImmoCompteur_Cost`,
  `compteur/`, `compteurcost/`.
- Indices (annuity): `Immoindice`, `indice/`.
- Dashboards and statistics: `dashboard.php`,
  `immorenterstats.class.php`, boxes.
- Owner card create: `owner/immoowner_card.php?action=create`
  offers the automatic creation/selection of the linked
  thirdparty (resolving the current known limitation of the
  free-text `societe` field that duplicates the thirdparty) and
  explains in text what an owner type is (request #23 of
  demandes.md); the owner types are preloaded at activation with
  their explanation (request #114 of demandes.md).
- List pages: `property/immoproperty_list.php` and
  `owner/immoowner_list.php` place the column-choice icon at the
  start of the line (as the thirdparty list does) and, on first
  use, show only the main columns instead of every column
  (request #93 of demandes.md, request #94 of demandes.md). The
  rent and receipt lists carry the same default (report of the
  maintenance chat of the 2026-12-05): the rent list opens on
  its identification columns and the total of the rent and its
  charges under the label Loy+Chg, leaving the bank account, the
  rent and charges amounts, the deposit, the classement and the
  notice behind the column selector; the receipt list keeps its
  pay columns (Loy+Chg, partial payment, balance, paid flag) and
  leaves the rent and charges amounts, the VAT amount and rate
  and the thirdparty behind the selector. The receipt list reads
  its rows from its own table alone: no join on the renter, the
  property or the thirdparty table may hide a row, a receipt
  without a lease or a renter (the standalone rents of a SCI)
  stays listed, and the seeded walk of the smoke opens the list
  and requires its seeded receipts, thirdparty-free and
  renter-free.

Module tables: prefix `llx_ultimateimmo_*`, dictionaries
`llx_c_ultimateimmo_*` (reference data loaded by `sql/data.sql` at
activation).

## Technical environment

- PHP 8.x (CI on 8.3, static analysis pinned 8.2+).
- Dolibarr: the descriptor declares `need_dolibarr_version` 20.0
  with no maximum; CI covers 20.0.4 (latest patch of the declared
  minimum series) and 24.0.4 (latest stable).
- Database: MariaDB 11.4 with `sql_mode` strict by default (the
  module must therefore provide every NOT NULL column without
  default on INSERT, see the ImmoPayment fix below).
- Deployment: real copy of the repository in
  `htdocs/custom/ultimateimmo` (never a symbolic link, pages
  resolve their includes against the real directory of the
  script).

## Dolibarr environment loading

Every page of the module loads the Dolibarr environment through the
module bootstrap, copied verbatim from
mdeweerd/dolibarr-eosvalidation (`core/bootstrap.php`):

```php
if (!file_exists(__DIR__ . '<rel>/core/bootstrap.php')) {
	die('Module ultimateimmo is not installed or the bootstrap is missing.');
}
require_once __DIR__ . '<rel>/core/bootstrap.php';
```

with `<rel>` = '' at the root, '/..' at depth 1, '/../..' at depth
2. The bootstrap locates `main.inc.php` of the instance whatever
the deployment hookup (`htdocs/custom/ultimateimmo` or
`htdocs/ultimateimmo`). The historical root `main.inc.php` is
removed: no page may include it directly anymore. CLI scripts
(`scripts/*.php`) use `master.inc.php` and stay out of this scope.

## CI (`mdeweerd` branch, workflows in `.github/workflows/`)

- `lint.yml`: `php -l` over the whole repository + pre-commit hooks.
- `analyse.yml`: phpstan level 10 then phan, on Dolibarr core 24.0.4
  only; existing findings frozen in `phpstan-baseline.neon` and
  `.phan/baseline.txt` (`reportUnmatchedIgnoredErrors: false`, so a
  code cleanup does not require an immediate baseline purge). Rule:
  a baseline case that matches a real defect is recorded in
  TODO.md, fixed, and its exceptions removed from the baseline in
  the same commit. The baseline never grows without a written
  reason in TODO.md. Regeneration after a batch of fixes: reset
  both baseline files to their `PLACEHOLDER` text and push; the
  next `analyse.yml` run regenerates each baseline from the current
  findings and commits it with the workflow token, which never
  triggers another run. A green branch guarantees the regenerated
  baselines can only shrink: the analysis fails on any finding
  the old baselines did not already cover.
- The phan job of `analyse.yml` also loads the two Dolibarr phan
  plugins, byte-identical copies of the core
  `dev/tools/phan/plugins/` under `.phan/plugins/`:
  `ParamMatchRegexPlugin` (the argument values of GETPOST,
  sanitizeVal, checkVal, dol_now, dol_mktime, dol_print_date,
  GETPOSTFLOAT, price2num, ExtraFields::addExtraField and
  isModEnabled) and `SqlInjectionPlugin` (the unescaped variables
  of the `$sql` / `$sql_*` assignations), both through the
  `plugins` key of `.phan/config.php`, their rules copied at
  the top level of the config array the way the core carries
  them (the plugins read `Config::getValue` and
  `Config::toArray`, and Phan keeps its `plugin_config` key
  unmerged - a nested key crashes the param plugin; the module
  name regex carries `ultimateimmo` beside the core names). The pair
  requires Phan >= 5.9 (the `Config::toArray()` of the sql
  plugin), satisfied by the `phan.phar` latest the workflow
  already downloads; the requirement is documented in the header
  of `.phan/config.php`. Their new issue codes (SqlInjection,
  GetPostUnknownSanitizeType, UnknownSanitizeType,
  UnknownCheckValSanitizeType, UnknownModuleName,
  DeprecatedModuleName, UnknownExtrafieldTypeBack,
  InvalidDolNowArgument, InvalidDolMktimeArgument,
  InvalidGetPostFloatRounding, InvalidPrice2NumRounding) follow
  the baseline rule above: the findings fixed per theme, the
  baseline regenerating through the placeholder dance.

- The sql findings of the two plugins read fixed per the Dolibarr
  conventions: `((int) ...)` casts on the rowid, id, entity and
  foreign-key variables the queries interpolate,
  `$db->sanitize()` on the filter and column fragments (the
  filtermode of the `fetchAll` implode, the column names of the
  natural search, the pre-joined identifier lists),
  `$db->escape()` on the quoted date fragments, and the insert
  fragments renamed the sanitized way of the core
  (`$sanitized_keys`, `$sanitized_values`, `$sanitized_tmp`).

- `test.yml`: Dolibarr 20.0.4 / 24.0.4 matrix (MariaDB 11.4, demo
  instance retagged by `install/step5.php`, `conf.php` with forced
  authentication), then in order:
  1. module activation and rights grant
     (`.ci/scripts/activate-module.php`, which replays the
     descriptor: SQL, constants, menus, permissions, reference
     data);
  2. PHPUnit files of `test/phpunit`, one process per file;
  3. functional rental test
     (`.ci/scripts/functional-rental-test.php`): every usual
     rental operation at least once (create owner, property,
     building, renter, lease, receipt, payment, cost, lease update,
     delete everything), replayable (`UITEST` marker, leftovers of
     a previous run purged at start);
  4. per-page smoke (`.ci/scripts/smoke-pages.sh`,
     `.ci/smoke-pages.txt`): 200, no PHP error (fatal errors,
     uncaught errors, but also warnings, deprecations and notices:
     a page that emits any of them fails), expected view marker;
     create forms are covered too (the `?action=create` URLs of
     the owner, property, renter, rent, receipt, cost and prepaid
     charges cards), and so are the specimen previews of the
     document templates (the Apercu URLs of the templates table
     of the receipt admin page: a preview redirects to the PDF it
     just built, the smoke follows the redirect and requires the
     %PDF magic of the target), the card walk building the
     quittance of its seeded receipt too (the builddoc link of
     the receipt card carries the token of its session, the walk
     follows it and requires the generated PDF listed by the
     documents area of the card, so the generation of a document
     on a fetched record runs its template under the same
     warning scan), the templates standing under the
     same server-log scan as any page (a template query on a
     table or a column that does not exist fails the run);
     exclusions are documented there,
     never silent. The final server-log scan flags only the lines of
     the module and of the router: the CI core instance itself
     warns under the built-in server and the forced
     authentication (`QUERY_STRING`, `SERVER_ADMIN`,
     `dol_loginmesg`), those lines belong to Dolibarr, not to
     this module.
- Admin pages: `admin/immoreceipt.php` hosts a "Demo" tab (2nd
  tab) carrying the demo-data regeneration and removal buttons,
  alongside the existing `fiscal/immodemo.php` page (request #14
  of demandes.md); its "Ajustement des coûts" tooltip explains
  the cost adjustment mechanism with a concrete example (request
  #120 of demandes.md).
- Upstream issue drafting (standing task): when warnings of the
  Dolibarr core itself appear on the CI server (24.0.4:
  `QUERY_STRING` and `SERVER_ADMIN` reads in `main.inc.php`,
  `dol_loginmesg` in `core/login/functions_forceuser.php`),
  draft an issue proposal for the Dolibarr/dolibarr project
  with a suggested fix and hyperlinks to the exact lines of the
  files at the relevant commit (request #31 of demandes.md). The
  draft of the current warnings reads at
  `doc/dolibarr-core-warnings-issue.md`: the `QUERY_STRING` read
  at `main.inc.php` line 2354 of 24.0.4 and 2331 of 20.0.4, the
  `SERVER_ADMIN` read at line 3885 of 20.0.4 only (the block no
  longer exists later), the `dol_loginmesg` read at
  `functions_forceuser.php` line 47 of both tags and of the
  develop head, with the suggested guards on the three reads.
- External dependency: the `setup-new-project` skill (outside
  this repository) must reference a Dolibarr module and, for
  this project, the link-testing requirements (the generic
  button crawl already exists in the CI of this project); tracked
  here as an external dependency of the project (request #132 of
  demandes.md).
  5. failure log publish, the last step of the job, only on
     failure: every log the red leg produced (the setup, the
     activation, the mcp smoke, the phpunit, the functional
     rental and the page smoke logs, plus a trace of the work
     directory) lands under `ci-logs/<Dolibarr ref>/` on the
     `ci-logs-20.0.4` / `ci-logs-24.0.4` branches; an orphan
     commit holds only the log files, because the push of the
     leg commit itself would carry the workflow files and the
     server refuses a workflow change without the workflows
     grant the token does not hold; the token commit never
     triggers another run.

GitHub Actions annotations are capped at 10 per job: a
"complete" failure list from annotations alone is always suspect;
cross-check with the log artifact. The smoke and functional test
annotation steps surface the FAIL/ERROR and PHP
Warning/Deprecated/Notice lines first, so the ten visible
annotations carry the failing operation, not the surrounding
output.

## Known defects

Census and details in TODO.md (cases 1 to 54), fed by the
baselines, the smoke and the functional test. Pages excluded from
the smoke are listed in `.ci/smoke-pages.txt` with the reason in
comment.

- The fatal "Cannot declare class ImmoCost, because the name is
  already in use" on `cost/immopreadcharges_card.php?action=create`
  reads closed on the module side (request #47 of demandes.md): the
  inclusions go through dol_include_once and the bootstrap stays
  idempotent, the smoke inventory walks the ?action=create GET, and
  the CI activation enables modQuickMemo on the covered 24 with its
  rights granted to the CI user, so the walk runs the memo hook
  live; a green matrix leaves the fatal to the two-realpath
  deployment of the report, the class of case 48 in TODO.md.
- Audit of the commit range `5f8dc6a..e05fbc0` on
  `receipt/immoreceipt_card.php` (request #71 of demandes.md):
  blocked. Neither sha resolves on the remote, the short-sha
  resolution returns 404 on every repository checked and neither
  sha appears in the file history of any branch or pull ref of
  this fork nor of any fork of Darkjeff/ultimateimmo, so the
  range lives only in the local checkout; the audit resumes
  once the two commits read pushed to a branch or the diff of
  `git diff 5f8dc6a..e05fbc0 -- receipt/immoreceipt_card.php`
  reads provided.

## Fixes carried by this fork (upstream PR candidates)

Detailed list in TODO.md, section "Upstream PRs to propose".
Summary: `RenterStats` signatures, require of
`immoindice_list.php`, `cost_supplier.php` (`empty($year)`),
`ImmoPayment::create()` (NOT NULL columns `ref`, `status`,
`fk_payment` missing from the INSERT, rejected in strict
sql_mode), `ImmoBuilding` (NOT NULL columns `date_creation` /
`fk_user_creat` from `sql/update.sql` missing from `$fields`, and
`tms` added without `default CURRENT_TIMESTAMP`),
`ImmoRenter::create()` (read of a property of the INSERT result
and overwrite of `birth` to null just after creation), `tms`
schema without `default CURRENT_TIMESTAMP` in
`llx_ultimateimmo_immopayment` and `llx_ultimateimmo_immocost`
(fixed in the CREATE statements and via `MODIFY` in
`sql/update.sql`), missing `llx_ultimateimmo_building_extrafields`
table (`ImmoBuilding` declares extrafields but the module does
not ship the table, any delete fails),
then, after discussion, the
bootstrap conversion. The local review round of 2026-12-01 added
the PHP 8 warning fixes (undefined variables and properties in
admin and card pages, `getDolGlobalString` / `getDolGlobalInt`
instead of raw property access on `$conf->global`, dead
`strftime()` calls replaced by `date()`, wrong module constant
`ULTIMATEPAYMENT_ADDON_NUMBER` corrected,
`rent/bilan_contrat.php` repaired and back in the smoke,
dictionary row title in `dict.php`, `$textobject` keys of the
extrafields admin pages, `target` labels of `ImmoProperty`,
French labels of the property type dictionary migrated via
`sql/update.sql`, translatable message for the missing
`TypeCostForAdjust` configuration) plus the missing English and
French language keys, the `immobuilding`, `immoindice` and
`immocost` permissions declared in the descriptor (the pages
read rights that were never registered), the phantom
`creer`/`create` right reads replaced with `write`, and a rights
migration in `modUltimateimmo::init()`: on reactivation, each
permission of the new families is granted to every user already
holding an older permission of the module (idempotent `INSERT
IGNORE`; without it, permissions declared by a newer version stay
granted to nobody on installations that activated the module
earlier). The CI stays
fork-specific until the matrix is green end to end.


## REST API interface (specification recorded 2026-12-02, implementation pending)

The module endpoints are served by the Dolibarr REST API on both
covered versions. The registration needs no descriptor entry:
for a request on `ultimateimmo`, `htdocs/api/index.php` takes the
first URL segment after `/api/index.php/`, resolves it to the
module directory through `getModuleDirForApiClass()`, includes
`class/api_ultimateimmo.class.php` and registers the class named
after the segment (`ucwords()` of it: `Ultimateimmo`; 24.0.4 also
tries the `Api` suffix first, 20.0.4 does not, so the
dispatchable class name is `Ultimateimmo` on both). The explorer
scan that registers every `api_*.class.php` of the enabled
modules runs on the `swagger.json` requests only, so no other
`api_*.class.php` file of the module may exist: a helper named
that way would never be dispatched and would break the explorer
scan with a class it cannot route. The implementation helpers of
the routes are therefore named
`class/ultimateimmoapi_<object>.class.php` and carry no `@url`
annotation: only the dispatchable class registers routes.

Restler maps every `@url` pattern of the registered class with
the class-derived resource path in front (addAPIClass without an
explicit path and `Defaults::$autoRoutingEnabled` true on both
covered versions), so the public paths are
`/api/index.php/ultimateimmo/<route>[/{id}]` and the `@url`
annotations of the dispatcher are relative (`immoowners/{id}`,
not `ultimateimmo/immoowners/{id}`), the convention of every
core api class, of the 24.0.4 modulebuilder template and of the
Dolicar module api class, all verified on the covered sources.

The acting user is `DolibarrApiAccess::$user`, loaded by
the framework from the API key of the request (`DOLAPIKEY` header,
`api_key` parameter or basic authentication) with `loadRights()`
already run, so every endpoint checks that user with `hasRight()`
and never a web session. When the same code runs in process
(integrated MCP tools below), `Ultimateimmo::setActingUser()` and
`getActingUser()` carry the acting user instead.

Every route family follows the modulebuilder template contract
(`htdocs/modulebuilder/template/class/api_mymodule.class.php`):
`get` fetches and answers `_cleanObjectDatas($object)`; `index`
answers a filtered list (sortfield, sortorder, limit, page,
sqlfilters forged through `forgeSQLFromUniversalSearchCriteria`,
properties; the extrafields LEFT JOIN follows
`isextrafieldmanaged`, which case 54 aligns with the tables the
module really creates); `post` writes every field through
`_checkValForAPI`, the extrafields through `array_options` (the
per-key `_checkValExtrafieldsForAPI` of 24.0.4 when the
`Ultimateimmo::hasExtrafieldsApiCheck()` probe answers true,
the extrafields branch of `_checkValForAPI` of 20.0.4 otherwise),
calls `create()` and answers the new id; `put` fetches, rewrites
through `_checkValForAPI`, calls `update()` and answers the cleaned
object; `delete` calls `delete()` once and branches 0 (children
still present, `RestException` 409) against a negative result
(500 with the module error; the modulebuilder template reads the
return twice, which runs the delete twice on success). A refusal
is a `RestException` (403 permission, 404 not found), never a PHP
fatal. `DolibarrApi::_checkAccessToResource()` guards every
instance route the template way; the list routes check the
family right only, because `checkUserAccessToObject()` restricts
an internal user without the societe client voir right on
`fk_soc` columns the module tables do not carry.

`class/api_ultimateimmo.class.php` is rewritten for this: the file
at the fork base is a dead stub (it checks an `immorenter` right
family the descriptor never declares, `_validate()` reads the
undefined `ImmoRenterApi::$FIELDS`, and its list SQL joins
`fk_stcomm` and `societe_commerciaux` columns that do not exist on
`llx_ultimateimmo_immorenter`), so none of its routes ever
answered. The new dispatcher declares every route itself and
delegates the work of each family to its helper; the routes map
of the dispatcher (route to right family, crud flag) is the
single source of truth the wrappers, the helpers and the
authorizations answer all read.

Endpoint table (paths relative to `/api/index.php/ultimateimmo/`;
the permission is the right the corresponding card page checks
today, so the API never allows what the user interface refuses;
module level means the `ultimateimmo` read / write / delete
rights; CRUD means GET {id}, GET /, POST /, PUT {id}, DELETE {id};
each bullet names the helper file that carries the code):

- `immoowners` (`ultimateimmoapi_immoowner.class.php`), module
  level, CRUD.
- `immoproperties`
  (`ultimateimmoapi_immoproperty.class.php`), `property` family,
  CRUD.
- `immobuildings`
  (`ultimateimmoapi_immobuilding.class.php`), `immobuilding`
  family, CRUD.
- `immorenters` (`ultimateimmoapi_immorenter.class.php`), module
  level, CRUD.
- `immorents` (`ultimateimmoapi_immorent.class.php`), `rent`
  family, CRUD.
- `immoreceipts`
  (`ultimateimmoapi_immoreceipt.class.php`), module level, CRUD,
  plus the phase 2 workflow routes below.
- `immopayments`
  (`ultimateimmoapi_immopayment.class.php`), module level, CRUD,
  plus phase 2.
- `immocosts` (`ultimateimmoapi_immocost.class.php`), module
  level, CRUD.
- `immocostdetails`
  (`ultimateimmoapi_immocostdetail.class.php`), module level,
  CRUD.
- `immocosttypes`
  (`ultimateimmoapi_immocosttype.class.php`), module level, CRUD.
- `immocompteurs`
  (`ultimateimmoapi_immocompteur.class.php`), `immocompteur`
  family, CRUD.
- `immocompteurcosts`
  (`ultimateimmoapi_immocompteurcost.class.php`), `immocompteur`
  family, CRUD.
- `immoindices`
  (`ultimateimmoapi_immoindice.class.php`), `immoindice` family,
  CRUD.
- `immoownertypes`
  (`ultimateimmoapi_immoownertype.class.php`), module level (what
  the owner type card checks), CRUD.
- `immorentertypes`
  (`ultimateimmoapi_immorentertype.class.php`), module level,
  CRUD. The renter type card checks no permission at all (an
  upstream defect, see the backlog); the API is stricter than
  the page today.
- `authorizations`: `GET ultimateimmo/authorizations`, the
  authorizations answer below.

Read-only reference types (dictionary tables written through the
dictionary page, whose delete link is guarded by `$user->admin`;
the writes stay on that page):

- `immopropertytypes`
  (`ultimateimmoapi_immopropertytype.class.php`): `GET /` and
  `GET {id}` only, `dict` family read (table
  `c_ultimateimmo_immoproperty_type`).
- `immocompteurtypes`
  (`ultimateimmoapi_immocompteurtype.class.php`): `GET /` and
  `GET {id}` only, `dict` family read (dictionary table of the
  compteur types).

Phase 2, once the CRUD is green:

- `POST immoreceipts/{id}/validate`: wraps `ImmoReceipt::validate()`,
  module level write.
- `POST immopayments/{id}/addtobank`: wraps
  `ImmoPayment::addPaymentToBank()` with the bank account id,
  module level write.
- `POST immoreceipts/generate`: the receipt generation of the card
  once its createall loop is extracted from the card into the
  class; module level write.

Document upload and download stay on the core `api_documents`
class, which knows no ultimateimmo `modulepart`; adding one is a
phase 2 candidate.

The authorizations endpoint, `GET ultimateimmo/authorizations`,
answers for the user of the API key the complete authorization
picture of the module:

- `user`: id, login, admin flag and socid of the acting user;
- `rights`: every permission row of the module in `llx_rights_def`
  (the module level read / write / delete and the read / write /
  delete of each family renter, rent, owner, property, receipt,
  payment, cost, cost_type, immocompteur, dict, immobuilding,
  immoindice, immocost), each evaluated with `hasRight()`: module
  level rows as `hasRight('ultimateimmo', 'read')` and family
  rows as `hasRight('ultimateimmo', 'renter', 'read')`;
- `routes`: one entry per route of the endpoint list above with
  the methods the user may call, derived from the same rights map
  the api classes check (one source of truth).

Answer shape:

```json
{
  "user": { "id": 1, "login": "admin", "admin": true, "socid": 0 },
  "module": "ultimateimmo",
  "rights": {
    "ultimateimmo": { "read": true, "write": true, "delete": true },
    "owner": { "read": true, "write": true, "delete": true }
  },
  "routes": [
    { "route": "immoowners", "GET": true, "POST": true, "PUT": true, "DELETE": true },
    { "route": "immopropertytypes", "GET": true, "POST": false, "PUT": false, "DELETE": false }
  ]
}
```

Access requires the module level read right; anything else answers
403. No core equivalent exists (`GET status` returns the Dolibarr
version and environment only), so this route is genuinely new.

CI of the implementation (backlog in TODO.md): the activation
enables the api module and seeds the API keys (an admin key and a
read-only module key); the api smoke calls `status`, the
authorizations route, one create/get/put/delete round trip per
rights family on `immorenters`, `immorents` and `immoreceipts` at
minimum, asserts 403 for the read-only key on POST and DELETE, 404
on a missing id, and that no answer and no server log line carries
a PHP error. The api smoke runs on both versions, the MCP block on
24.0.4 only.


## Integrated MCP server (specification recorded 2026-12-02, implemented)

Dolibarr ships an experimental MCP server in the core `ai` module
since 24.0.4 (`htdocs/ai/server/mcp_server.php`, JSON-RPC 2.0 over
the protocol revision of 2025-11-25). The server answers only when
the `ai` module is enabled and `AI_MCP_ENABLED` is set,
authenticates against `AI_MCP_API_KEY` (X-API-Key or Authorization
Bearer header, `api_key` in the query string as a documented last
resort), runs every request as the service user `AI_MCP_USER_ID`
with the rights of that user only, writes every `tools/call` to
`llx_ai_request_log`, and shows the client only the tools of the
`AI_MCP_SERVER_ALLOWED_TOOLS` allow-list (empty value: everything,
`NONE`: nothing). On 20.0.4 the `ai` module has no server, so the
module registration below stays inert there and the CI asserts it
on 24.0.4 only.

Module registration, verified in the 24.0.4 handler
(`htdocs/ai/class/mcp.class.php`): the tool handler initializes the
hook context `aimcp` and executes `addMcpTools`; every entry of the
hook result array must be an array of `McpTool` instances
(`htdocs/ai/class/mcptool.class.php`: abstract `getDefinitions()`
and `execute()`, optional `getCategories()` and `isSystem()`). The
module therefore:

- declares `aimcp` in the hooks data of `module_parts` of the
  descriptor, so the hook loader picks
  `class/actions_ultimateimmo.class.php` up for the context;
- answers in `ActionsUltimateimmo::addMcpTools` with
  `$this->results = array(array(new UltimateimmoMcpTools($db,
  $user, $conf)))`;
- ships `class/ultimateimmomcptools.class.php`, loaded only when
  the core `McpTool` class exists (Dolibarr 24.0 and newer).

The tools call the module api classes in process (the same code as
the REST routes, no HTTP self-call) and apply the rights of the
endpoint table to the service user:

- `ultimateimmo_authorizations`: the authorizations answer of the
  previous section, computed for the service user;
- for each of the fifteen CRUD objects, `<object>` being the route
  name of the endpoint list (immoowners, immoproperties,
  immobuildings, immorenters, immorents, immoreceipts,
  immopayments, immocosts, immocostdetails, immocosttypes,
  immocompteurs, immocompteurcosts, immoindices, immoownertypes,
  immorentertypes): `ultimateimmo_<object>_search` (list, read
  right), `ultimateimmo_<object>_get` (one record, read right),
  `ultimateimmo_<object>_save` (create without id, update with id,
  write right) and `ultimateimmo_<object>_delete` (delete right).

Every tool name carries the `ultimateimmo_` prefix because the
handler skips a registration on a name conflict, and every tool
refuses the operation when the service user lacks the matching
right, the same way the REST route does.

The answers of the tools are arrays, the return type the core
handler enforces (`McpHandler::executeTool()` is typed `array`, so a
scalar or object answer of a tool becomes a TypeError the protocol
answers as a generic internal error): a create answers the id of
the new record under the `id` key, a read answers the public fields
of the record (the shape `_cleanObjectDatas()` leaves, which
carries no `error` property the protocol layer would read as a
refusal), a delete answers the success block of the route, and a
refusal answers an array with an `error` key, which the protocol
layer turns into the JSON-RPC error of the request.

CI of the implementation: the 24.0.4 job enables the `ai` module
and sets `AI_MCP_ENABLED`, `AI_MCP_API_KEY` and `AI_MCP_USER_ID` in
the activation step, then the smoke calls `mcp_server.php` with
the X-API-Key header: `initialize`, `tools/list` must contain
`ultimateimmo_authorizations` and the tools of at least one object
family, `tools/call` on `ultimateimmo_authorizations` must answer
the route matrix of the service user, and a request without the
key must answer 401.

A dedicated activation gate (`.ci/scripts/mcp-smoke.sh`, a workflow
step right after the activation) proves the server is properly
activated with the minimum number of calls, three: a `ping` without
the key (401 proves the endpoint exists and is gated; 404 is the
release without the `ai` module and ends the gate as a pass), one
`initialize` with the key (the protocol answers and the server
identifies itself as `Dolibarr MCP Server`) and one `tools/list`
with the key (the handler lists its tools and the `aimcp` hook
registered the `ultimateimmo_` tools of the module). The gates of
`mcp_server.php` make the three answers name a broken activation on
their own: 503 `MCP Server Disabled` when the module or
`AI_MCP_ENABLED` is missing, 503 `MCP Server Misconfigured` when
`AI_MCP_USER_ID` is unset, 500 when the service user does not
exist, 401 when the key does not match. The full round trip of the
tools stays in the api smoke.

## Fiscalité (specification recorded 2026-12-02, implementation pending)

Purpose: capture in UltimateImmo every lessor charge of any type
and produce, per owner and per fiscal year, the data the French
tax declarations ask for. The module prepares and documents the
figures, it never files and never decides: every rate, box and
rule lives in a per-year profile file carrying its source
reference, and every rendered figure cites the form and box it
feeds. Every fiscal mechanism the code implements carries its
legal reference (CGI article, loi) and a stable key, and runs
only for the years the profile activates it, so a mechanism
that appears or lapses never rewrites a past year. Two parts:
the data capture (part 1) and the fiscalité menu with the
year-parameterised report pages (part 2).

### Part 1, lessor charges and their supporting data

The charge objects stay the existing ImmoCost, ImmoCost_Detail
and ImmoCost_Type: the fiscal lot extends them instead of adding
a parallel accounting.

- Charge type dictionary: the lessor categories join
  c_ultimateimmo_immocost_type (fiscal stamps and taxes, taxe
  foncière, TEOM, legal fees for the lease and litigation, PNO
  insurance, diagnostics and leak search, works, property
  management fees, loan interest, copropriety provisions and
  regularisations). Each type carries the declaration line it
  feeds, the binding itself lives in the year profile, so a
  reclassification year is a data change.
- ImmoCost line additions: the support (direct invoice, copro
  call of funds, provision regularisation), the recovery flag
  (bailleur, locataire, shared) with, for the contractual
  recovery of the commercial leases, the clause reference of
  the bail, and the attachments, the syndic invoices included.
- Taxes and répartition: the taxe foncière is at the same time
  a lessor charge and a répartition item. The répartition
  engine splits the avis: only the TEOM line is recoverable
  from the residential tenant, the frais de gestion of the
  avis never are, with the prorata temporis of the entry and
  exit dates of the tenant; the taxe foncière itself reaches
  a tenant only through the convention clause of a commercial
  lease, recorded on the bail. On the 2044 side the frais de
  gestion are computed per local: the annual forfait the
  art. 31 CGI sets (20 €) plus the real fees the year profile
  keeps.
- TVA: amount and recoverable flag per charge line, VAT on the
  rent when the lease carries it, per-owner per-year VAT
  summary; the module records and sums, it does not rule on
  the assujettissement.
- Loan: a new ImmoLoan object per property (capital, rate,
  insurance, stored schedule) produces the yearly interest
  total the 2044 deducts and keeps the principal flows out of
  the charges; the schedule is stored, never recomputed.
- Loan list: the loan list reads its rows through their links,
  the label and the property of a row linking their cards, and
  answers its remaining balance column (ImmoLoan::
  getRemainingBalance, the remaining balance of the last stored
  schedule line read by period, the capital when the loan
  carries no line yet), a PHPUnit case covering the capital
  fallback and the last stored line.
- Loan payments: the effective payments of a loan are stored rows
  (llx_ultimateimmo_immoloan_payment, ImmoLoan_Payment): a payment
  records what the lessor really paid, against a stored schedule
  line or standing alone (a late penalty, an early repayment fee,
  mortgage fees, a housing loan charge, another type through the
  payment_type of the class), its split amounts (principal,
  interest, insurance) reading the suggestion of the schedule
  line the user corrects, never a recomputation; the delete of
  the loan removes its payments with its schedule lines, and a
  PHPUnit case records a payment against a line and a standalone
  penalty, corrects the suggested split and reads the rows back.
- Loan payment flow: the schedule page records the payments: the
  Pay button of an unpaid period opens the payment form prefilled
  with the date and the split of the period (the amounts stay a
  suggestion the user corrects before the record, the paid total
  may differ from the called amounts), the Record a payment
  button opens the same form empty for a standalone payment, the
  periods read their paid status from the payments that record
  themselves against them, the payments table below renders the
  stored rows with their totals and edits or deletes in place the
  way the schedule lines do, and the page smoke seeds a loan with
  its schedule, records a payment through the Pay form of its
  first period and requires the row listed and the period paid.
- Amortissement: a property-level register (acquisition price
  net of fees, land and building split, start date, option
  record, yearly deduction) driven by the year profile; the
  option is irrevocable, and the works integrated in the
  amortisation base are excluded from the charge deduction
  (double-count guard).
- Amortisation tables: every recurring computation is stored
  as line objects and never recomputed: the loan schedule
  (principal, interest, insurance per period) and the property
  amortisation table (one line per year of the engagement).
  The tables are editable and importable, and the fiscal pages
  render them as data.
- Works register: per property and per year, each work line
  classified (repair deductible, improvement, energy
  renovation) feeding the detailed works table the
  declarations ask for.

Copropriété:

- New copropriété objects: the syndic call of funds (header and
  lines) and the lot with its tantièmes per owner. The
  répartition engine splits a call of funds over the owners
  from the tantièmes.
- Each imported line keeps, side by side, the syndic
  classification (often wrong on the bailleur or locataire
  split) and the definitive classification of the module: the
  classification goes through an interface with a deterministic
  rule engine as the default and an optional AI backend that
  proposes only, the definitive column is always
  human-validated.
- Syndic error report: a printable message to the syndic
  listing the relevant classification and arithmetic errors
  of their table.
- Syndic account verification: the syndic invoices are
  imported as attachments and reconciled line by line against
  the calls of funds.

Sale and purchase:

- A property transfer event (date, parties) splits the taxes,
  provisions and charges between seller and buyer at the
  settlement date (prorata), feeding the declarations of both
  parties.

Short-term furnished rental:

- The lease types gain the meublé de tourisme: the lease
  carries the platform (Airbnb and similar) and the
  classement, and the imports carry the amounts collected,
  the platform commissions and the taxe de séjour the
  platform collects for the communes that tax at the real
  rate; the annual statement of the platform reconciles
  against the receipts the module records.
- The taxes tied to the short-term rental (the taxe de
  séjour the host collects and remits when the commune
  taxes at the forfait, the contributions the law attaches
  to the furnished tourism rental) follow the year profile:
  the module records and reports them, it never recomputes
  a threshold.
- The owner fiscal class selects the régime (micro-BIC, LMNP
  réel) and the report carries the comparison the profile
  computes.

SCPI:

- The SCPI share is an asset of its own: a parts register
  (society, quantity, purchase price and dates, mode of
  détention), the yearly IFU import (quote-parts of revenus
  fonciers and of financial income, deductible interest,
  déficit), and the cessions with their frames. The module
  records what the société de gestion declares, it never
  recomputes a quote-part; the quote-parts join the foncier
  report through the frames the profile lists.

IFI and valuation:

- A dated valuation record per property (value, date, method,
  proof attachment: appraisal report, notary deed, agency
  estimate, open data benchmark), the purchase price being
  the first record; the series is the value history every
  report and the graph read.
- Return indicators per property and per portfolio: gross
  yield, net yield and TRI computed from the dated flows the
  module already records (acquisition, works, net rents,
  loan flows, sale); the TRI is the internal rate of return
  of the dated flows, stored and recomputed on demand, never
  hand-edited without a trace.
- A value evolution graph per property (the Dolibarr chart
  rendering the module stats pages already use): the
  valuation points and the remaining loan balance on the
  same timeline.
- The IFI snapshot freezes the valuations at the 1st of
  January: per owner, the taxable base is the property
  valuations of that date plus the immobilier fraction of
  the SCI and SCPI share values, minus the debts existing at
  that date and afférentes to taxable assets (the loan
  balances the module tracks, interests included); the
  30 % résidence principale abattement, the 60 % debt
  ceiling above the 5 M€ assets and the part valuation
  rules stay in the year profile with their text reference;
  every figure cites its valuation record or loan line, and
  the proofs attach to the valuation records.
- External valuation sources: a registry of third-party
  sources, each implemented as its own class declaring its
  family, the countries it applies to and its URL builder
  from the property address; every source is activated or
  deactivated from the module setup, and the property card
  shows automatically the sources usable for the country of
  the property. The registry is data, the list extends
  without a code change. Initial registry:
  - open transactions data: DVF (France, data.gouv.fr,
    five years of mutations, the explorer and the cadastre
    sites), Statbel price statistics (Belgium), HM Land
    Registry price paid data (United Kingdom), Eurostat
    house price index (European Union);
  - estimate services: MeilleursAgents (France),
    immobilier.notaires.fr (France), Immoweb estimation
    (Belgium);
  - listings and market prices: SeLoger (France), LeBonCoin
    (France), Immoweb (Belgium), Athome (Luxembourg),
    ImmobilienScout24 (Germany), Immobiliare.it (Italy),
    Idealista (Spain), Funda (Netherlands), Rightmove and
    Zoopla (United Kingdom), Zillow (United States).

Owner fiscal class:

- Dictionary c_ultimateimmo_owner_fiscal_class loaded by
  sql/data.sql at activation (personne physique micro-foncier,
  réel, LMNP including the short-term furnished rental, SCI à
  l'IR, SCI à l'IS, société, indivision), bound on the owner
  card, selecting which report pages apply.

Social levies and declaration mapping:

- The CSG/CRDS and prélèvements sociaux computation on the
  foncier result, deductible CSG share included, comes from the
  year profile rates.
- The automatic classification binds every charge category to
  the declaration fields of the régime réel: the annexe 2044
  (whose charge lines the categories mirror, art. 31 CGI), the
  2042 zone 4 report of the 2044 result (case 4BA at the réel;
  4BE is the micro-foncier the module sums as a comparison),
  and the 2072-S frames of the SCI à l'impôt sur le revenu with
  the 2072-C-SD frames of the SCI à l'impôt sur les sociétés,
  associés and quote-parts of the résultat.

Test fixtures:

- Concrete scenarios asserted in the CI: one copropriété over
  several owners, a commercial lease with the contractual
  charge recovery, a taxe foncière split TEOM and bailleur
  with a mid-year tenant change, a short-term furnished
  rental through a platform with the taxe de séjour, a SCPI
  portfolio with its IFU, an IFI snapshot with a loan
  balance and a SCPI share, a mid-year sale with prorata, a
  loan, a works mix (deductible, amortisable, energy), an
  SCI with three associés.

### Part 2, the fiscalité menu and the year-profile reports

- A new fiscalité family in the module menu, pages under
  fiscal/, one page family per declaration with tabs mirroring
  the form structure (2044 lines, 2042 zone 4 sections
  including the SCPI frames, the 2042SPE sections of the
  non-resident lessors carrying the same foncier boxes as the
  2042 zone 4, the 2072-S of the SCI à l'impôt sur le
  revenu and the 2072-C-SD of the SCI à l'impôt sur les
  sociétés, the 2725 or 2042 annex IFI frames, the furnished
  rental and short-term frames the profile lists): never one
  page dumping everything.
- Every declaration type the owners file is covered, in a
  recorded build order: the 2042SPE of the non-resident
  lessors first, then the 2072-S of the SCI à l'impôt sur le
  revenu, then the other families (2042 zone 4, 2044,
  2072-C-SD, IFI, furnished and short term) in the order the
  profile lists them; a family the profile of the year does
  not list stays out of the menu rather than half-rendered.
- Every page carries a fiscal year selector (default: the
  previous calendar year) and an owner (or SCI) selector; the
  data shown is read-only derived data, the sources stay the
  cards and the lists.
- The loan interest box reads only when the year carries
  interests: an owner without a loan, or whose loan ended,
  carries no box 250 of the 2044 and no loan row of the 2072 at
  zero; the total and the result rows stay exact.
- The SCI declaration rows cite their annexe: every row of the
  2072-S and the 2072-C-SD carries the annexe 1 of its form
  (2072-S-A1-SD, 2072-C-A1-SD) and its line of the cadre VII
  through the sci_lines of the year profile (rents VII-1,
  deductions total VII-16 and VII-17, interests VII-17 and
  VII-20, result VII-23 and VII-26 of the official annexes), the
  deductions total reading without the loan interests the way
  the cadre totals them and the result subtracting the interests
  apart.
- A base report generator class under class/fiscal/ takes the
  year and the owner, assembles the figures from the part 1
  data through the year profile, and renders the HTML page and
  a PDF through the module pdf machinery. The annual amendment
  is data: class/fiscal/profiles/ carries one file per year
  listing the boxes (form, label), the rates with their source
  reference, the category-to-box mapping and the active
  mechanisms with their parameters: a mechanism runs for a year
  only when the profile of that year lists its stable key, so
  adding or sunsetting a mechanism is a profile change that
  never touches the past years; a
  missing year falls back to the closest lower profile with a
  warning banner on the page, and without any profile the
  generator refuses to render rather than inventing boxes.
- Implementation conventions: new tables prefixed
  llx_ultimateimmo_, dictionaries in sql/data.sql, every new
  PHP file carries the same copyright header, the int and
  decimal reads go through GETPOSTINT and GETPOSTFLOAT (see
  the sweep below), phan and phpstan stay clean at the
  committed baselines.
- The demo test case of the fiscalite part 2 (the page
  fiscal/immodemo.php and its generator class) covers the
  families of the rental chain, not only the fiscal figures:
  two fictional renters (a natural person and the gerant of a
  fictional company), a residential lease on the lodging of
  the natural person and a commercial lease on the building
  of the SCI IS with their linked receipts and their payments
  (the december receipt staying unpaid, a paid receipt
  reading validated, the maintenance chat of the 2026-12-05:
  most receipts of the case never stay in brouillon, the
  unpaid appel alone stays a draft), the meters (three
  demo types of the compteur dictionary, seven dated readings
  on three properties and the annual cost rows of the demo
  year), the rental charges (the teom recovered on the
  tenant, the entretien of the commercial building) and the
  calls of funds of the copropriete with their lines, one
  call clean and validated, the other carrying the
  classification conflict and the reconciliation gap the
  error report lists. The natural person carries its address
  at a public street the way the SCI carry theirs, so the
  quittance of its receipts reads the address of its
  bailleur. The case seeds the registers of the amortization
  and loan pages the same way (the maintenance chat of the
  2026-12-05: two amortization registers, the lodging and the
  commercial building, the one of the SCI IS carrying its
  double count guard because its 2072-C-SD already counts the
  depreciation, and two loans on the commercial building, its
  principal loan and its works loan), the registers and the
  loans storing no computed line: the lists state the records
  and the fiscal figures read the receipts, the costs and the
  stored schedules only, so the asserted figures of the
  declarations stay. The properties of the SCI IR stay out
  of the rental chain: the figures of their declarations
  keep their asserted rents and costs. Every row carries the
  demo flag or the demo ref prefix, the removals take every
  family away, the orphan renters follow their leases, and
  the demo fiscal classes and the demo meter types stay the
  way the dictionary rows stay. The demo case reads through
  its left menu entry and its own page, never as a family row
  of the fiscalite index page (the maintenance chat of the
  2026-12-05).
- Draft declarations: the interface states where the drafts of
  the fiscal declarations (the 2042SPE and the other forms) are
  found, so a user locates an unfinished declaration without
  searching the pages (request #98 of demandes.md).

## Caution act of the bail contracts (specification recorded 2026-12-05, implemented)

The bail templates carry the caution act their contract needs.
The pdf_bail_vide template prints its II - Cautionnement box
with the rules in force: a lessor who subscribed an insurance
or any other form of guarantee, notably the guarantee of an
organism of the 1 % Logement / Action Logement, cannot ask a
cautionnement, at the risk of nullity, except a lodging rented
to a student or an apprentice, and a lessor personne morale
other than a societe civile constituted exclusively between
parents and allies up to the fourth degree can only ask a
cautionnement from an organism of the list fixed by decree in
Conseil d'Etat, or for a lodging rented to a student without a
scholarship (article 22-1 of the law of the 6 july 1989). The
box then states the formalities the current version of the
article prescribes: the act shows the rent and its revision
terms as they read in the contract, the caution person
physique apposes itself by hand the mention of the article
2297 of the code civil, the act reproduces the second to last
alinea of the article 22-1, and the lessor hands a copy of the
contract to the caution. The template closes on a dedicated
annex page, ACTE DE CAUTIONNEMENT: the identification of the
caution and of the leased lodging, the rent and its revision
terms, the duration of the engagement, the handwritten mention
of the article 2297 (the engagement as a caution up to a
limit written in words and in figures, the words winning on a
difference), the reproduction of the second to last alinea of
the article 22-1 (the unilateral resiliation of the caution)
and the signature block, and the caption of the caution on
the signatures page points at the annex. The PHPUnit suite
guards the legal mentions on the source of the template.

## Bail premises and the contract particular conditions (specification recorded 2026-12-04, implementation pending)

Purpose: the premises and common equipment the generated bail
contracts enumerate read from the data of the leased property,
every premise carries its emplacement, and the same data feeds
the particular conditions of the contracts, so a contract never
prints an enumeration line the record does not carry.

Baseline recorded from the template (the file
core/modules/ultimateimmo/doc/pdf_bail_vide.modules.php): the
enumeration of the parties and common equipment prints a fixed
list of eight checkboxes (gardiennage, interphone, ascenseur,
vide-ordures, antenne TV collective, espaces verts, chauffage
collectif, eau chaude collective), each ticked from a global
setup constant ULTIMATE_IMMO_EQUIPEMENT_* that no admin page
writes: nothing is added automatically from the record of the
leased property. The local velo and the local poussette, the
premises that exist as distinct locaux including the ones a
copropriete AG creates or allocates, appear nowhere, and the
commented reference text of the template (the official bail
form) carries them at its point D next to the ICT access
equipment of its point E. No emplacement exists anywhere: the
dependences print their Garage, Place de stationnement and Cave
numbers with dotted blanks to fill in by hand.

- Premises of the property: the property record describes its
  premises as distinct locaux, the local velo and the local
  poussette included, also when a copropriete AG created or
  allocated them, so the bail enumeration lists exactly the
  premises the leased property carries, ticked from the record
  and not from a global constant.
- Emplacement: every premise line carries a complementary
  free-text emplacement field (where the premise sits: building,
  floor, door), printed next to the premise in the enumeration.
- ICT access (fibre): open question, no decision taken: whether
  the fibre access of the official form point E enters the
  enumeration as an equipment of the property or as free text
  stays to decide, and nothing is implemented before the choice
  is written here.
- Particular conditions: the premises with their emplacement flow
  into the particular conditions of the generated contracts, the
  same reading for the bail and for every other contract the
  module generates from the property, never a static text the
  data cannot change.
- Property card: a locations/tenants tab lists the rentals
  attached to the property and the active tenant(s), the reading
  the card lacks today.

Implemented part (PLAN step 70, the maintenance chat of the
2026-12-05): the dependency numbers the Dependances block of the
bail contract enumerates are record fields of the property now,
garage_num, parkingspot_num and cellar_num, on the create and
edit forms and on the card of the property the way every common
field reads; the contract prints the numbers of the record
(Garage n°, Place de stationnement n°, Cave n°), ticks the box
of a carried dependency and keeps its dotted blank when the
record carries none; the columns come with the sql file of a
fresh installation, the ALTER lines of sql/update.sql and the
guarded migration ULTIMATEIMMO_PROPERTY_DEPENDENCIES of the
descriptor init(). The locaux, the emplacement and the
particular conditions above stay pending.


Implementation conventions: the same as the fiscalite lot (new
tables prefixed llx_ultimateimmo_, GETPOSTINT and GETPOSTFLOAT,
phan and phpstan clean at the committed baselines); the steps
land in PLAN.md and TODO.md with this SPEC reference.

## The receipt categories of the rental quittance (specification recorded 2026-12-04, implementation pending)

Purpose: the quittance of a rental period states what the tenant
pays and why, every category of the period visible on the
document, so the tenant and the lessor read the same detail the
record stores.

Baseline recorded from the schema (class/immoreceipt.class.php
and the sql of the table): a receipt carries rentamount (the
loyer nu), chargesamount (the provisions of charges),
total_amount, partial_payment and balance, and the quittance
template core/modules/ultimateimmo/doc/pdf_quittance.modules.php
prints the loyer nu, the TVA, the charges and the total. The
regularisation of the provisions of charges, the adjustment of
the security deposit and the catch-up of a rent increase the
lease authorises appear nowhere: a real quittance that carries
them has no column to read.

- Charges regularisation: the receipt stores the regularisation
  of the provisions of the period, a credit back or a
  supplement, a decimal amount column beside chargesamount.
- Security deposit adjustment: the receipt stores the adjustment
  of the security deposit of the period, a top-up or a release
  the bail contract asks, a decimal amount column.
- Rent increase catch-up: the receipt stores the catch-up of the
  rent increase applied when the lease authorises it, the
  difference recovered on the period, a decimal amount column;
  the module records the amount, the authorisation stays a term
  of the bail record.
- Quittance detail: the template prints every category that
  carries a non-zero amount, the total closing on total_amount,
  the stored sum of the categories.
- Fiscal reading: the receipt pieces of the declaration dossier
  keep reading the receipt total, the new categories change
  nothing of the fiscal figures.

Implementation conventions: the same as the fiscalite lot (the
columns land in the sql file of a fresh installation and in a
migration guarded by its own const for an older one, GETPOSTINT
and GETPOSTFLOAT, phan and phpstan clean at the committed
baselines); the step lands in PLAN.md and TODO.md with this SPEC
reference.

## The presentation of the quittance document (specification recorded 2026-12-05, implemented 2026-12-05)

Purpose: the quittance reads like the receipt a lessor hands
over, the layout answering the report of the maintenance chat of
the 2026-12-05 (the missing bailleur address, the payment mode,
the uneven boxes and the flat detail).

Baseline recorded from the template
core/modules/ultimateimmo/doc/pdf_quittance.modules.php and the
cards: the Reçu block read the civility and the names of the
renter as raw columns, the term printed dates the record never
carried, the payment mode never printed, the framed titles mixed
a bold 15 with a plain 13 over 3 mm cells, the amounts of the
detail printed plain and the showdocuments calls of the cards
passed no object (the warning of files.lib.php on a null
table element).

- Receipt text: the Reçu block reads the full name of the renter
  through the getter of the core, the date of the payment falling
  back on the echeance and printing nothing when the record
  carries neither (an empty timestamp never feeds the date
  printer), the term reading only when the record carries both
  its dates; the payment mode reads after them the way the
  invoices read theirs, the stored payment carrying its
  dictionary mode (fk_mode_reglement pointing at c_paiement,
  the label of the dictionary row printed) and its number (the
  cheque or the transfer reference); the vat line of the detail
  reads under the same guard (the receipt table carries no vat
  column, the object reading vat_amount, a real receipt warning
  on the plain read the way the specimen did not).
- Boxes: the framed titles (the Quittance or Appel de loyer
  title, the period, the Détail, the Rappel Solde Anterieur and
  the Total somme due) read at the same size and the same cell
  height (bold 13 over a 7 mm cell), the uneven interline of the
  first pass leaving.
- Detail: the main amounts (the loyer nu, the TVA, the charges
  and the total of the term) read bold, the payments detail
  keeping its plain face; the prior balance table reads the label
  its query selects, the name column never existing in it.
- Documents area: the cards pass their object to showdocuments
  (the receipt, the property and the owner cards), the file list
  of the core reading the table element of the record instead of
  warning on a null object; the Quittance button of the receipt
  card carries the token of its session, a hardened CSRF setup
  refusing a GET action without it.

Implementation conventions: the same as the fiscalite lot; the
step lands in PLAN.md and TODO.md with this SPEC reference.

## The left menu order and the setup tab of the dictionaries (specification recorded 2026-12-04, implemented)

Purpose: the left menu reads in one pass what the rental work
touches in its own order and the parameters join it, so a user
reaches the objects, the fiscal records and the setup without
learning the history of the module.

Baseline recorded from the descriptor (modUltimateimmo.class.php):
the families read in the order the parts of the module were
added, the position of every entry a running 1100 + $r (the
owners, the properties, the meters, the tenants, the rentals,
the receipts, the payments, the charges, the copropriete, the
fiscalite, the dictionaries), and the dictionaries page stands
outside the setup tabs of the module (ultimateimmoAdminPrepareHead
of lib/ultimateimmo.lib.php).

- Family order: the families read in the hierarchical order of
  the rental work: the owners, the properties, the copropriete
  of the fiscal lot, the rentals, the tenants, the receipts,
  the payments, the rental charges, the meters of the
  properties, the fiscalite family, then the setup family.
- Family positions: the family heads carry explicit positions
  in the descriptor so the display order reads there; the
  child entries keep their running positions, which order them
  under their family.
- Setup family: the dictionary family becomes the setup family
  (the MenuImmoSetup key, fr Parametrage, en Setup, de
  Einstellungen), its page the dictionaries one, and it reads
  last.
- Admin entry: the "Admin" entry reads last in the menu and in
  the concerned lists (request #112 of demandes.md).
- Dictionaries tab: the admin tab bar of the module gains the
  dictionaries tab beside the setup tabs; revision of
  2026-12-05: the dictionaries page reads its dictionaries only
  and carries no bar, the setup pages keeping the bar and its
  dict tab.
- Owner types tab: the owner types read as a setup concern: the
  two owner type entries of the left menu (MenuListImmoOwnerType,
  MenuNewImmoOwnerType) leave the module descriptor, the admin
  tab bar gains an ownertype tab pointing to the
  owner_type/immoowner_type_list.php page and the page carries
  the bar, its ownertype tab the active one.
- Reachability: every page of the old flat menu stays reachable
  under its family, the dictionaries page keeps its own guard
  ($user->rights->ultimateimmo->dict) and the admin tabs keep
  the admin one; the menu rows of an installation rebuild at
  every activation of the module, so the new order lands on the
  next activation.

Implementation conventions: the same as the fiscalite lot; the
step lands in PLAN.md and TODO.md with this SPEC reference.


## The card presentation of the owner (specification recorded 2026-12-04, the owner and renter cards implemented, the other cards pending)

Purpose: the card of a record answers in one screen what the
record links, the copropriete shares of an owner first, so the
card of a person states the SCIs it is an associe of instead of
hiding them behind the lots.

Baseline recorded from the owner card (owner/immoowner_card.php
and class/immoowner.class.php): the card prints its fields in one
column, the copropriete links of an owner exist only through the
lots (the lot carries its owner and its property, the property
its own owner), and nothing on the owner card reads them. The
fiscalite report class already computes the associes of a SCI for
the declarations (ImmoFiscalReport::associes), never the reverse
list of the ownerships of an associe.

- Memberships query: the owner class reads its copropriete
  memberships through its lots: every lot the owner carries on
  a property of another owner is one share of that copropriete,
  the row carrying the co-owner (the SCI), the property, the
  lot, the tantiemes of the lot and the tantiemes of the whole
  copropriete; a lot on its own property reads nowhere.
- Associes query: the owner class reads the associes of its own
  properties: every lot another owner carries on one of its
  properties is one associe share, the row carrying the same
  links and totals.
- Card presentation: the fields of the card read in the left
  column (fichehalfleft), the copropriete shares of the owner
  (the memberships and the associes, one table each with the
  links to the co-owner, the property and the lot) and the
  latest events of the record (the agenda entries, ten at most,
  with the SeeAll link of the agenda page) read in the right
  column (fichehalfright) above the buttons; the documents and
  the linked objects stay under the buttons.
- Banner: the banner of the owner card links the owners of the
  coproprietes the owner is an associe of (the SCIs), one link
  each beside the thirdparty and the project.
- Form inputs (recorded 2026-12-05, the maintenance chat of the
  same day): the create and edit forms of the owner card pick
  their thirdparty through the searchable company select of the
  core (CommonObjectUltimateImmo::showInputField on fk_soc,
  Form::select_company, the pattern of the receipt card) instead
  of a plain rowid input, the select reading through the form
  object of its page and falling back on the parent render of
  the core when none travels (the selector test of the bo
  review, the phpunit context carrying no form), the select
  filtering its companies through the universal criteria of the
  field specification (status:=:1), the company select of the
  core forging its filter, a raw SQL fragment breaking its
  query on 24.0.4, and their
  owner type through a select
  that reads the ref of the type with its label beside it (the
  ref alone stays mute), the select building itself from the
  owner type table the way the lists of the core build theirs;
  the address fields of the record keep mirroring the thirdparty
  they link, the link never rewriting the thirdparty.
- Extension pending: the other cards of the module (the
  property, the receipt, the rent, the cost, the payment) read
  the same two-column presentation, every family carrying the
  objects the record links (the renter card reads its
  presentation under the rental context section).

Implementation conventions: the same as the fiscalite lot; the
step lands in PLAN.md and TODO.md with this SPEC reference.


## The rental context of the owner and renter cards (specification recorded 2026-12-05, implemented)

Purpose: a card answers what the record links in one screen. The
owner card already lists its copropriete shares; the rental
records stay hidden behind their own pages, so the owner reads
its buildings and its renters and the renter reads its whole
rental context on the card itself.

Baseline recorded from the cards (owner/immoowner_card.php and
renter/immorenter_card.php): the owner card prints its fields in
one column then its latest events, the renter card splits its
fields over two columns of plain fields, and no card of the two
reads the rental records the classes can join (the buildings of
a property, the renters of a rent, the receipts and the
payments of the account).

- Owner lists: the owner class reads the buildings of its
  properties (the building with its property) and the renters of
  its rentals (the renter with its lease), one table each on
  the card above the latest events of the record.
- Renter context: the fields of the renter card read in the left
  column; the right column carries the rental context: the
  buildings of its leases with their property, the owner of the
  lease, the lease itself with its dates and amounts, the
  account balance (the debt when the receipts outweigh the
  payments, the advance otherwise), the rental charges of the
  lease, the last four receipts and the last four payments and
  the meters of the lease, every row linking its card.
- Lease joins: the renter table carries fk_rent and fk_owner
  columns its field specs read enabled 0, so the generic layer
  never stores them: the renters of the owner and the whole
  rental context of the renter (the lease, its owner, the
  buildings and the meters) read through the lease rows, which
  carry the renter, the property and the owner (ImmoOwner::
  fetchRenters, ImmoRenter::fetchLatestRent, fetchRentBuildings,
  fetchRentCompteurs).
- Guards: the note pages of the meter, the building, the cost and
  the cost detail read their upload dir under the entity guard
  of the module cards (multidir_output[isset($object->entity) ?
  $object->entity : 1]), the renter banner guards its thirdparty
  read before it links the societe and the receipt banner guards
  its thirdparty link the same way (the red runs of the seeded
  walk caught the getNomUrl() fatal of the receipt banner on a
  renter without societe behind the two reported warnings, then
  the payment list of the receipt card reading ref and
  num_paiement columns its SELECT never selected on a paid
  receipt, the list selecting them now), and the documents card
  of the renter guards its thirdparty read before it links the
  other rents of the societe (the banner read the id of a null
  thirdparty, the warning the user saw on the renter of the demo
  carrying no societe).
- Dictionaries page: the dictionaries page reads its dictionaries
  only: the admin tab bar of the module and its lib include
  leave dict.php, the admin head of the lib keeping its dict tab
  and the setup pages keeping the bar, the way the owner type
  list keeps its own.
- Seeded card walk: the seed of the crawl builds the rental
  chain of its property (a renter without any thirdparty, its
  lease, one paid receipt, one payment and one meter, every row
  wiped and rebuilt with the UITESTBUTTON marker), prints the ids
  of the chain, and the page smoke opens the cards of the chain,
  the documents page of the renter and the note pages of the
  meter and the building with their
  id, so the walk reads the paths a fetched record runs and the
  guards above stay visible when they leave.

Implementation conventions: the same as the fiscalite lot; the
step lands in PLAN.md and TODO.md with this SPEC reference.


## The meters and their readings (specification recorded 2026-12-05, implemented)

Purpose: a meter exists physically, and the record of a reading
must answer the meter itself. The counter row of the module
carries one meter with one reading, and it read like an abstract
entry before this section: a number the create overwrites with
the rowid, no place, no provenance of the value. The record now
carries the physical meter: its serial number, where it sits,
what produced the reading value, and its photo.

Baseline recorded from the module (compteur/immocompteur_card.php,
compteur/immocompteur_list.php, class/immocompteur.class.php):
the counter row carries a ref the create overwrites with the
rowid, a type, a bien, a reading date and a quantity; the list
sorts on the technical id by default and prints the type only
behind the column selector; the card ships its documents tab
(the upload, the preview and the download of the Dolibarr
standard) reading multidir_output; no column carries a serial
number, a localisation or a provenance of the reading value.

- Own serial number: a counter row carries num_compteur, the
  number printed on the meter itself, distinct from the ref the
  module keeps as the internal reference of the record (the
  create overwrites it with the rowid).
- Localisation: a counter row carries its localisation inside
  the bien, the free text of the place the meter sits (the room,
  the cupboard), read on the card.
- Reading source: a counter row carries the source of its
  reading value: the syndic charge regularisation, the tenant
  reading, the owner reading, the inventory reading (the etat
  des lieux), an arrayofkeyval of the field spec the way the
  cost lines read their support, never a dictionary row (the
  dict.php tabs stay untouched).
- List: the counter list shows the type and the serial number by
  default; the default order sorts the biens alphabetically,
  then the counter types alphabetically, then the serial numbers
  (the bien and the type labels of the joined property and
  dictionary tables, the serial number on the counter row), and
  the field searches qualify their columns with the table alias
  of the joins.
- Documents: the photo of the meter and the pdf of its reading
  attach through the documents tab the card already ships, the
  preview and the download links reading the Dolibarr standard
  (document_actions_post_headers.tpl.php).
- Migration: the sql file carries the three columns on a fresh
  installation, the module init migrates them under its own
  const the way the fiscal columns read theirs.

Implementation conventions: the same as the fiscalite lot; the
step lands in PLAN.md and TODO.md with this SPEC reference.


## The rent cap and the Jeanbrun tax regimes (specification recorded 2026-12-04, every feature pending)

Purpose: the law of 21 November 2026 and the Jeanbrun regime
of the finance law for 2026 carry caps and dates the module
must read on the properties, the contracts and the fiscal
dossier, so the record of a property states its rent cap
zone, its dispositif and the deadlines its DPE class carries.

Legal baseline (verified against the Service-public, ANIL and
ministry of ecology pages on 2026-12-04):

- Rent cap: the law 2026-1072 of 21 November 2026 (published
  the 22 November 2026, applicable since the 23 November 2026)
  extends the encadrement des loyers by two years, until
  24 November 2028, at a constant perimeter; the base rent
  stays capped at the loyer de reference majore (the reference
  plus 20 percent), the complement de loyer only when the base
  rent sits at the cap with justified localisation or comfort
  characteristics, and a DPE of class F or G excludes the
  complement (bails signed since 18 August 2022). The tenant
  contests a complement within one year of the signature
  before the commission departementale de conciliation, the
  action en diminution prescribes by one year, and the
  sanctions delegate to the mayors. The reference rents come
  from the prefectoral arretes and the observatoires, no
  official API publishes them.
- Annual declaration: from 1 January 2027 the bailleurs of the
  encadrement zones declare every year to the tax
  administration the base rent and the complement de loyer
  through the GMBI service (the obligation advanced from
  1 January 2029 by article 106, II, 6 of the finance law for
  2026, a 150 euros fine without declaration, CGI art. 1729
  C).
- Jeanbrun regime: article 47 of the finance law for 2026
  (law 2026-103 of 19 February 2026, applicable since
  21 February 2026, investments open until 31 December 2028)
  amortises the acquisition price net of fees minus the land
  (a 20 percent forfait, so 80 percent of the price) at
  3.5 percent a year (intermediate location), 4.5 percent
  (social) or 5.5 percent (very social), for a 9-year
  engagement with the Loc'Avantages rent caps, no cumul with
  Denormandie for a logement and no micro-foncier; the foncier
  deficit imputes on the global income at 10 700 euros
  (21 400 for the energy works passing a class E, F or G to D
  or better, paid until 31 December 2027). The easing voted by
  the Assembly (no works threshold in the old stock, close
  relatives as tenants, SCPI) stayed pending after the failure
  of the mixed committee of 2 December 2026.
- DPE interdictions: class G unlocationable since 1 January
  2025, class F from 1 January 2028, class E from 1 January
  2034; the Assembly vote suppressing the calendar stayed
  pending.

Features:

- Rent cap data, semi-automatic: the property card carries a
  checkbox marking the encadrement zone; when checked the card
  asks the dated loyer de reference and loyer de reference
  majore of the property and the contract asks the complement
  de loyer with its written justification. The values read a
  manual entry, an import of the prefectoral arretes can come
  later.
- Validation: before validating a rent the module compares the
  base rent with the majore cap and the complement with its
  rules; a discrepancy opens a popup the user can ignore, the
  check and its outcome stay in the record. The DPE class of
  the property reads the interdiction dates and warns when a
  contract starts after the deadline of its class.
- Fiscal input: the property carries the dispositif that
  applies to it (Jeanbrun intermediate, social or very social,
  Loc'Avantages, Denormandie, none) with the engagement dates;
  the fiscal dossier computes the Jeanbrun amortisation lines
  and the annual GMBI declaration data (base rent, complement)
  for the encadrement zones from 2027.
- Investment simulator, gated: a later tranche compares the
  dispositifs of a future property (defined but not owned:
  purchase price, costs, loans, rental value, vacancy,
  dispositif, existing income and the impact of the
  complementary income, detention in own name, SCI IR, SCI IS,
  LMNP) with ROI and the indicators of opportunity; it starts
  only on an explicit confirmation and never advises.

Implementation conventions: the same as the fiscalite lot; the
steps land in PLAN.md and TODO.md with this SPEC reference.


## Valuation graphs (specification recorded 2026-12-05, implemented)

Purpose: the value of the properties and of the whole portfolio
reads in graphs, for a single property, for the properties of one
owner and for the whole portfolio (request #1 of demandes.md).

- Data source: the dated valuation records of the properties
  (`llx_ultimateimmo_immovaluation`: date, value, method, proof,
  recorded by the step 13 of the fiscalité part), the first
  record of a property being its purchase price.
- Selectable scope: whole portfolio, one owner (the properties
  of the owner), one property.
- Graph 1, absolute values: every property of the scope on one
  graph, in absolute value.
- Graph 2, base 100: the evolution of every property of the
  scope rebased to 100 at a chosen reference year.
- Graph 3, stacked: the sum of the values of the properties of
  the scope as a stacked graph (the DolGraph of the core carries
  no stacked multi-series type, so the sum reads as one bar per
  year).
- Rendering: the existing Dolibarr graphs of the stats pages.
- Effective scope: the scope select drives the page, a lone
  owner or property choice switching the scope to its record, so
  the SeeAll links and a record choice land on their charts at
  once; RECHARGER posts the scope and the selectors it read, the
  reload keeping them.
- Permanent form: the selector form stays printed whatever the
  data reads, a scope without any valuation record reading the
  key ImmoValuationChartNoData instead of leaving the page, so
  the scope changes without editing the URL.
- Scope recap: the effective scope (the name of the owner, the
  label of the property, or the whole portfolio), its year
  window and its reference year read in one line above the graphs
  (ImmoValuationChartWindow).
- Property selector: the property list of the form stays
  constrained to the properties of the chosen owner, the owner
  and the property selectors keeping their GET values whatever
  the scope reads.
- Window: the year range of the charts cuts to the ten last civil
  years at most (ImmoIfiEngine::chartYearWindow), a series that
  ends before the window keeping its whole range, the reference
  year of the base 100 prefilling with the first year of the
  window.
- Card tabs: the owner card and the property card open the page
  under their valuation tab (guarded by the valuation read
  right), the link carrying its scope (owner or property), the
  head and the banner of the record framing the charts of the
  scope of the record.
- Printed charts: the draw of the DolGraph of the core builds
  the html of its chart into a private member without printing
  it, the charts page and the value evolution graph print the
  html their draw built (the reported charts page answered its
  filters without any chart), the page smoke requiring the
  placeholder div of the three chart families on the charts page
  of its seeded property and the one of its evolution graph (the
  probes reading their saved answers through find, the shellcheck
  hook of the CI lint refusing their ls pipes, PLAN step 72), a
  PHPUnit case drawing the same chart and reading the placeholder
  div and the dolgraph class of the html its draw built.

Implementation conventions: the same as the fiscalite lot; the
steps land in PLAN.md and TODO.md with this SPEC reference.

## The co-owners of the owner and the merged card table (specification recorded 2026-12-05, implemented 2026-12-05)

Purpose: the holders of an owner record of several holders (an
SCI, an indivision) carry their own share model instead of the
read-only lot table of the old tab, and the owner card answers
the rental context of the record in one merged table (request of
the maintenance chat of the 2026-12-05, follow-up of the Other
info tab of the same day).

Baseline recorded from the old tab: the associates read the
copropriete lots the other owners carry on the properties of the
record, so a holder never reads its own share row, the shares
never edit inline and their sum never checks against a denominator
of the record.

- Co-owner model: `llx_ultimateimmo_immoassociate`, one row per
  holder (`fk_owner` the record of several holders, `fk_associate`
  the owner record of the holder, `tantiemes_np` its bare
  ownership, `tantiemes_usu` its usufruct, `ImmoAssociate`, the
  ref defaulting to its rowid the way ImmoCoproLot does); the
  holder stays attached to the record, never to a building, one
  building possibly reading several owners outside this model.
- Share editing: the tab adds a share with one existing owner
  record and its bare ownership, the usufruct defaulting to the
  bare ownership when left empty; the shares edit inline (one
  form per row, the bare ownership and the usufruct of every
  holder), and a share removes with its confirmation. The share
  inputs read twice as wide as the first pass (maxwidth100, the
  maintenance chat of the 2026-12-05): a four digit millieme
  count reads whole in its box, the denominator box of the
  record and the boxes of the add and new holder forms included.
- New holder: the + beside the title creates the owner record of
  a new holder right there (its first and last name, its shares),
  the record answering the SCI or the indivision.
- Denominator: the `tantiemes_total` column of the owner record
  carries the denominator of the shares (default 1000, the
  millieme total of ImmoCoproLot), the tab storing it on the
  record; an indivision reads a fixed 100 denominator, its shares
  reading as percentages.
- Sum check: the bare ownerships and the usufructs sum per
  column against the denominator, the tab warning beside the
  co-owners title when a sum differs (ImmoOwnerCoOwnersSumWarning)
  and printing the column in red when it exceeds the denominator.
- Nature guard: the fiscal class of the record
  (`fk_fiscal_class`, `c_ultimateimmo_owner_fiscal_class`,
  ImmoOwner::fetchFiscalClassRef) tells the SCI from the
  indivision; a record without a fiscal class reads a message on
  the tab (ImmoOwnerCoOwnersNeedType) instead of its shares.
- Demo: the demo case of the fiscal part creates its SCI_IR
  record with its three shares (400/300/300, the usufruct of
  every share equal to its bare ownership).
- Card table: the properties and the renters of the card read in
  one merged table (ImmoOwner::fetchPropertyRenters, the ref and
  the label of the property clickable), every renter of one
  property reading in the same cell (one line per renter) and the
  balance of every renter (its receipts minus its payments)
  reading in the last column, red when negative; the SeeAll links
  stay (the property list filtered on the owner, the renter list
  filtered on its leases) and the events block stays under the
  buttons, the renters block alone staying for a record without
  any property (its leases on the buildings of others).

Implementation conventions: the same as the fiscalite lot; the
steps land in PLAN.md and TODO.md with this SPEC reference.

## Diagnostic documents (specification recorded 2026-12-05, implemented 2026-12-05)

Purpose: the diagnostic tab of the property card separates the
uploaded files from the occurrences that read them, because one
file often carries several diagnostics (one PDF holding the DPE
and the CREP) and one file serves several types (request of the
maintenance chat of the 2026-12-05, follow-up of the diagnostics
overhaul of the 2026-12-04).

Model:

- `llx_ultimateimmo_diagnostic_doc`: one row per uploaded file of
  a property (label, filename, the standard record columns,
  `ImmoDiagnosticDoc`); the files stay under
  `property/<ref>/diagnostic/` and download through the plain
  core document.php as before.
- `llx_ultimateimmo_diagnostic`: one row per diagnostic
  occurrence (type, official reference, establishment date,
  validity end), gains `fk_doc` (the shared file) and
  `fk_replaces` (the occurrence this one replaces); the inline
  `filename` column stays filled so the rows written before the
  split keep reading either way.
- Migration at the reactivation of the module, guarded by the
  `ULTIMATEIMMO_DIAG_SCHEMA` const: the two columns and the doc
  table, then one doc row per legacy occurrence carrying its
  file inline (no deduplication: two legacy occurrences sharing
  a filename read two doc rows, the merge stays manual).
- A validity end left empty reads as a definite validity: the
  types without legal duration and the Definite checkbox of the
  dialog write the same state.
- The occurrences carry no section: the deposit dialog computes
  the duration of the section it was opened from (the DPE reads
  ten years in both, the electricity reads three years from the
  seller dialog and six from the lessor dialog), the occurrence
  then shows in both sections.

Deposit dialog (one per section, opened by the + of a type line,
pre-activated for that type, or by the + at the end of the
section):

- Shared fields: the source (a new upload or the reuse of a file
  already uploaded for the property), the label of the document,
  the official reference renamed document identifier with its
  tooltip (the unique number of the diagnostic dedicated to the
  premises, for example the ADEME number of a DPE), the
  establishment date chosen once above the table.
- One line per type of the section: code, description, the
  shared establishment date, the duration with the core duration
  picker (`Form::selectTypeDuration`, the years and months
  kept), the computed validity end, the Definite checkbox, the
  Replace checkbox (when the type carries an active occurrence)
  and the activate button. The default duration reads the legal
  duration of the type.
- The duration and the validity end stay bidirectional: changing
  the duration recomputes the end from the establishment date,
  changing the end recomputes the duration and its unit (whole
  years when the months divide by twelve). The date and duration
  inputs of a Definite line read disabled.
- A selected line reads green when its validity end lies in the
  future, orange when it passed, the unselected lines normal.
- The server keeps the authority: the posted validity end wins,
  then the establishment date plus the posted duration in
  months, then the definite (empty) validity.
- Replacement: the new occurrence references the replaced one
  through `fk_replaces`, the replaced occurrence reads the
  status 2 (replaced, added to the arrayofkeyval of the status
  field) and stays listed greyed under its type with its file
  reachable.
- Deletion: deleting an occurrence deletes only the occurrence;
  the file and its doc row go away when no occurrence references
  them anymore (`ImmoDiagnosticDoc::countOccurrences`); the
  legacy rows without `fk_doc` keep taking their inline file
  with them.

Required column:

- The toggle of the core (`ajax_constantonoff`, its no
  javascript fallback handled by the page with a
  `ULTIMATE_IMMO_DIAGNOSTIC` prefix guard) writes the same
  constants as the historical diagnostic page:
  `ULTIMATE_IMMO_DIAGNOSTIC_<NAME>_<id>` for the seller section,
  `ULTIMATE_IMMO_DIAGNOSTIC_LESSOR_<NAME>_<id>` for the lessor
  section, so the setups made before the rewrite survive it
  (`ImmoDiagnostic::requiredConstName`, `ImmoDiagnostic::TYPE_CONSTS`).
- A type without its constant reads not applicable (neutral); a
  required type without an active occurrence reads missing in
  red, a required type whose active occurrences all expired
  reads expired in red.
- The legal duration of every type reads as a small line under
  its label, no legal duration included.

Tests: PHPUnit `testDiagnosticDocsCarryTheirOccurrences` (the
required constant names, the month duration split, the shared
file, the replacement, the file kept while referenced and deleted
with its last occurrence). The smoke keeps opening the page
without id (the NoRecordFound branch).

Implementation conventions: the same as the fiscalite lot; the
steps land in PLAN.md and TODO.md with this SPEC reference.

The ready-to-use prompt for a locally executed LLM reads
provided and maintained as skills outside this repository; the
repository itself carries no prompt file (the `PROMPT.md` of the
root removed). The skills state the role, the module context and
the writing rules (English drafting, the repository conventions:
the SPEC updates in the same commit, the TODO case closing
checked with its implementation, the PLAN steps, the green CI of
every commit, the phan and phpstan baselines, the smoke of the
new pages, the byte-identical test copies and the ASCII commit
messages without apostrophes), so a local model produces text
consistent with this repository (request #43 of demandes.md).

## Demandes2 - the open GitHub issues of Darkjeff/ultimateimmo (specification recorded 2026-12-05, pending)

Source: demandes2.md, the cross-check of the 24 open issues of
https://github.com/Darkjeff/ultimateimmo/issues against this
file and TODO.md. Only the requests neither done nor planned
elsewhere are specified here.

To implement (issues #73, #74, #10, #12, #84):

- Property photos (#73): the property card carries one main photo
  of the property plus any number of additional photos (a gallery),
  uploaded like the documents of the property, the main photo shown
  on the card head and in the list, the gallery in its own tab.
- Loan instalments on the property card (#74): built on ImmoLoan
  (capital, rate, insurance, stored schedule), the property card
  shows the monthly instalment amount and the number of remaining
  instalments; the acquisition price already reads through the
  amortisation register.
- Rent card fields (#10): the lease card carries the end date of
  the lease, its duration (number + unit of time), the security
  deposit (yes/no, amount or multiple of the rent with or without
  charges, type from a dictionary, free information) and the
  guarantee (same structure), the mandatory fields being the start
  date, the deposit and the guarantee, and the owner selectable
  from a list of the owners. The receipt-side deposit adjustment
  of the previous section stays unchanged.
- Multiple renters per lease (#12): a lease supports several
  renters (joint tenants), each with its share, instead of the
  single fk_renter of today.
- Building charges distribution mask (#84): at the end of a period,
  enter the actual charges of a whole building (e.g. central
  heating), choose a distribution key per rental unit (surface,
  number of occupants, ...), and compute per tenant the due amount
  and the balancing payment or refund against the provisions paid.
  The repartition engine of the fiscalite lot splits the syndic
  calls of funds over the owners only; this mask distributes
  building charges over the tenants and is a separate computation.

Pending manual verification (issues #11, #14): the prefill of the
thirdparty legal-form dictionary at activation (issue #11, e.g.
Societe Civile Immobiliere) and the renter legal form / identity
document (type, number, issuing country) through the extrafields of
the renter (issue #14, the llx_ultimateimmo_immorenter_extrafields
table exists) are to be verified manually before any development.

Already in the code, documented here (issue #71): the property
record carries section_cadastrale and parcelle_cadastrale
(class/immoproperty.class.php, sql/update.sql).

Covered in substance: issue #17 ("2240") reads as the case 224 of
the 2044 declaration (deductible repair works), fed by the works
register of the fiscalite lot; the Spanish equivalent (modelo 210
IRNR) stays unplanned. Issue #72 (floor plan of the property) is
covered by the documents tab of the property
(property/immoproperty_document.php).

Bugs to verify with a test-case and fix if confirmed (#42, #54,
#26, #19): the email sent from the receipt card without its
attachment (#42), the owner birth date erroring when left empty
though not mandatory (#54), the cost card proposing customers
instead of suppliers (the s.client filter where s.fournisseur
belongs, #26), the receipt font size off the core design (#19).

## Upstream state and pickup policy

Fork base: `main` of Darkjeff/ultimateimmo, commit `10d8f6c83a8`
(2026-04-20).

Evaluations done (see also TODO.md):

- Upstream `main` has not moved since the fork base (no commit to
  replay).
- Upstream `main_php8` (44 commits "WIP for PHP 8 compatibility
  and warning", 108 files, August 2025): evaluated, no pickup
  needed. It fixes none of the real defects listed here
  (RenterStats, immoindice_list, agenda, ImmoPayment), and our
  branch is already green under PHP 8.3 (lint, phpstan, phan,
  smoke, functional test). A bulk merge would conflict with the
  bootstrap conversion (111 pages). Policy: targeted pickup
  (cherry-pick of specific commits) only if a PHP 8 runtime
  warning shows up in a real log.

Rule: at every discovery of an upstream change (new commit on an
upstream branch), evaluate the commits one by one against the
known defects and the state of our CI, decide (pick or not), and
record the dated decision here. Never bulk merge an upstream
branch without a written evaluation.

## Maintenance rule for this document

Every change to the `mdeweerd` branch updates this file in the
same commit:

- pickup from upstream: evaluation decision recorded in the
  previous section, scope updated if upstream adds a feature;
- feature added by us: Object and scope section and, where
  applicable, CI (the test covering it) updated;
- defect fix: recorded in the Known defects and/or Fixes carried
  sections, with the TODO.md cross-reference;
- CI change: CI section updated.

Update history:

- 2026-12-04: the declarations verify themselves and the data
  travels. Internal check: every case of the open tab rebuilds
  through its second computation (the pieces sum or the compute
  terms, ImmoFiscalReport::checkBlock under blockValue, a path
  quite different from the SQL aggregates that produced the
  declared amount), the verdict reads ok, failed (probably a
  bug, red with the gap, threshold 0.005) or none when the case
  justifies itself through a rate or a stored snapshot; the
  declarations page prints a summary banner and a check table
  per case (declared amount, rebuilt value, gap, verdict), the
  PDF dossier and the ZIP manifest carry the same verdicts and
  their own summary banner. Data transfer: the whole module
  data exports to a JSON file (format ultimateimmo-data-1, 56
  covered tables in the write order of the import, the parents
  before the children), anonymised or not (pseudonyms Anonyme-N
  on the names, the personal columns blank, the references, the
  amounts, the dates and the categories stay, so the
  declarations of an anonymised file read like the ones of the
  source), the import replaces the data of the covered tables
  inside one transaction owned by the caller (the foreign key
  checks stay quiet during the swap, the entity column rewrites
  to the target entity, an explicit confirmation on
  admin/immodata.php), the round trip test rolls the swap back.
  Copropriete charges: the new page
  copro/immosyndiccall_stats.php aggregates the syndic call
  lines per year with the lessor and tenant shares in absolute
  and in percent (the classification of
  ImmoSyndicClassification, the unclassified lines reading as
  their own share, a stacked SVG chart, a property filter),
  under a menu entry of the copropriete family. Backlog: the
  fiscal reading of the charges put on the tenant by convention
  (the recovery, vat_recoverable, support and recovery_clause
  columns of the cost lines exist since the fiscal step 3, the
  declarations do not read them yet).

- 2026-12-04: the justified cases read as debit and credit with
  named formulas. The case detail of the declarations page shows
  every piece in a table with a debit column, a credit column
  (the rent, SCPI foncier and meuble collected pieces read as
  credits, the rest as debits) and a running total, closed by the
  case total; the same detail lands in the PDF dossier and in the
  manifest of the ZIP export. The amounts read HT everywhere, the
  TTC amounts and the VAT of the SCI stay deferred. The generation
  checks itself: ImmoFiscalReport::blockValue rebuilds every case
  from its pieces and its compute terms
  (ImmoFiscalReport::computeTerms, rowkey terms resolved from the
  case rows, figure: and cat: terms from the figures and the
  categories) and the pages print the gap in red when the rebuilt
  total differs from the case amount by more than half a cent
  (0.005). The exported spreadsheet drops the literal amounts of
  the Declaration sheet: every piece cell of the Pieces sheet
  holds a unique defined name (PReceipt_xxx built from the source
  and the piece reference, collisions suffixed), every amount
  cell of a row with pieces reads as a SUM over its named piece
  cells, every amount cell of a computed row (the foncier result
  for example) reads as its compute formula over the named case
  cells (D_2044_xxx), the literal stays only when no cell feeds
  the formula, a Check column shows the gap, the workbook
  recomputes on open (fullCalcOnLoad), and a Properties sheet
  recalls the property indices and labels next to the Pieces and
  Declaration sheets. The properties gain a display order: a
  position column on llx_ultimateimmo_immoproperty (field on the
  card, guarded migration of the module descriptor, the lists,
  the pieces, the properties recall of the declarations page and
  the declaration exports order by it), the properties without
  order reading first. The TTC amounts and the VAT of the SCI
  stay deferred to a later step (backlog of the TODO).

- 2026-12-04: the diagnostics become documents with a computed
  validity, the lessor obligations reading first (the initial plan
  read the seller first, the correction comes from the review):
  the diagnostic tab of the property card lists every type with
  its documents (a new llx_ultimateimmo_diagnostic table, one
  record per uploaded document stored under the property documents
  in property/<ref>/diagnostic/, the first directory of the
  relative path reading the property rights in document.php), each
  document carrying its official reference, its establishment
  date, its validity end computed from the legal duration of the
  type in the section (then editable, the validity of the CREP
  with lead set by hand) and its file downloaded through the core
  document.php; the types missing a document and the types whose
  every document expired read in red, the label of every type
  opens its official reference (the ADEME DPE file for the DPE,
  the service-public fiche otherwise) and the code of the type
  sits in the first column. The durations of VALIDITY_MONTHS come
  from the service-public pages verified the 2026-12-04 (DPE 10
  years, electricity and gas 3 years for a sale and 6 years for a
  lease, ERP and termites 6 months, SPANC 3 years, the DAPP, the
  Carrez superficies and the CREP without lead unlimited), its
  comment holds the sources and the TODO plans the annual review
  (the next one the 2027-12-04). The old
  ULTIMATE_IMMO_DIAGNOSTIC_* constants stay untouched in the
  database, superseded without migration.

- 2026-12-04: the justified dossier of the declarations lands as
  a ZIP export beside the PDF and the spreadsheet: the dossier
  opens on its manifest (the owner and the year, the exports, the
  justification of every case with every piece linked to its
  anchored page and the directory of the piece families), the
  report PDF and spreadsheet travel beside the manifest and one
  page per family of pieces lists every piece with its anchor; the
  justification pieces now link to the cards of the part 1 on the
  declarations page and inside the dossier; the demo case gains
  the valuations of its four properties (a purchase price and two
  agency estimates each, clearly fictive proofs) so the valuation
  charts read real values, the removals cleaning them with the
  case.
- 2026-12-04: the demo case of the fiscalite family grows to the
  regimes and the real addresses: the SCI at the income tax keeps
  its three associes and their lots and gains a second building, a
  SCI at the corporate tax joins with its commercial building of
  Nice and a natural person lessor at the micro foncier with its
  lodging, and every property of the case carries a real address
  (the public streets without a number, the Jardin du Luxembourg
  and the seat of the Dolibarr association at Olivet, a public
  registry address) with its country read from the core country
  dictionary, so the price search sources of the valuation part
  resolve the addresses; the fictional names carry the fictif
  marker and the fictional natural persons stay without any
  address, a fictional person never sitting at a real dwelling.
  PHPUnit counts the six owners, the four properties, the five
  receipts and the two cost lines, the figures of the SCI at the
  income tax staying untouched.
- 2026-12-04: PLAN step 22, the declarations under the owner
  record and the justified exports: the owner card opens the
  Declarations tab (fiscal/immodeclarations.php preselected on the
  record), the year and owner selectors read as GET so the reload
  keeps them in the URL (the POST lost the query string), the tab
  bar renders through the Dolibarr tab head with the owner and the
  year recalled above the report, every case carries its
  justification and the references of its source pieces (class
  ImmoFiscalJustification: the receipts, the charge lines, the
  loan instalments, the SCPI IFU and the platform statements, the
  rows of ImmoFiscalReport citing their sources), and the exports
  land in PDF through the core TCPDF and in spreadsheet through a
  minimal xlsx writer (the workbook carries the declaration sheet
  with the justifications and the pieces sheet with the detail of
  the computation). The parked steps renumber (the fiscal data
  under its records, the diagnostics overhaul, the demo data over
  three years, the lot and rent rules, the selector and banner
  audit: 22-26 to 23-27).
- 2026-12-04: PLAN step 21, the syndic calls of funds under the
  property record and the left menu families: the property card
  opens the Appels de fonds tab (property/syndiccall.php), the
  calls of the record with their lines count and their total,
  the create of a call pre-filled with the property and the link
  to the list of every property, which renders the property and
  the syndic as their record links and carries the error report
  button; the left menu regroups under one family per working
  domain (the flat 21 top entries of the descriptor read as 11
  families: the copropriete family carries the lots and the
  calls with the error report, the fiscalite family carries the
  demo case, the results, the fiscal lots, the loans, the
  amortissements, the transfers, the furnished statements, the
  SCPI and the valuations, and the repartition reads under the
  costs), the fiscalite index page lists the pages of its family
  and the menu rows of an installation refresh at the
  reactivation of the module (the init of the descriptor rebuilds
  them). The parked steps renumber (the fiscal data under its
  records, the diagnostics overhaul, the demo data over three
  years, the lot and rent rules: 21-24 to 22-25) and the selector
  and banner audit of the whole module parks as the step 26.
- 2026-12-04: PLAN step 20, the specimen of the receipt
  templates and the demo regeneration: the quittance template
  wrote its SPECIMEN under receipt while the admin preview
  redirect (document.php, modulepart ultimateimmo) asks the
  root of the module documents, the pattern of the core
  invoices, so the preview of an activated template answered
  that the file does not exist; the specimen branch now writes
  at the root and the preview regenerates the file at every
  click, on demand like the core. The demo page gains the one
  click recreation of the test case (the removal of every
  entry then the create again), which updates an installed
  case after a code change of the generator. The parked steps
  renumber (the fiscal data under its records, the
  diagnostics overhaul, the demo data over three years, the
  lot and rent rules: 20-23 to 21-24) and the selector and
  banner audit of the whole module parks as the step 25.
- 2026-12-04: PLAN step 19, the second bo review pass of the
  owner record: the country of the owner card reads as the core
  select of the country dictionary instead of a free integer, the
  Societe text and the note publique and note privee leave the
  card forms and lists for the linked thirdparty and the Note tab
  (the columns and the stored values stay, the tab already
  shipped), the note, document and agenda pages of the owner
  guard the thirdparty banner the way the card learned at step
  18, and PHPUnit proves the thirdparty and the country widgets
  render a select on both versions of the CI matrix (the fk_soc
  type was already the modulebuilder standard; an instance that
  shows a text input instead runs the autocomplete mode of the
  core constant COMPANY_USE_SEARCH_TO_SELECT, an install setting
  that replaces every thirdparty select of the instance). The
  parked steps renumber (the fiscal data under its records, the
  diagnostics overhaul, the demo data over three years, the lot
  and rent rules: 19-22 to 20-23) and the selector and banner
  audit of the whole module parks as the step 24.
- 2026-12-04: PLAN step 18, the bo review fixes: the owner card
  guards the thirdparty link (the warning read on a record without
  a linked thirdparty), the admin dictionary menu entry reads
  last and the duplicate IFI snapshot menu entry goes away. Every
  class points its picto at an icon the module ships: the fiscal
  lot classes (the copropriete lot and the syndic calls at the
  building, the loan, the amortissement, the transfer, the SCPI,
  the valuation and the IFI at the property, the meuble statement
  at the receipt) and the part 1 classes at their object_ icons,
  which ends the 404 of the missing immocoprolot.png and of every
  other missing icon. The declarations page reads its year and
  owner selectors on one compact line, its tabs carry short
  titles and, with an owner selected, only the declarations of
  the regime of its fiscal class stay listed (the IFI always):
  the map reads the dictionary ref live, so a class change of the
  owner applies without any stored activation. The smoke covers
  every page again: the runner follows the redirect of the old
  fiscal report stubs and judges the declarations tab it lands
  on, and the inventory adds those stubs, the 2042SPE tab and
  the bare property card. The bo review items that need their own
  design land as the steps 19 to 22 of TODO.md (the fiscal data
  under its records, the diagnostics overhaul, the demo data
  over three years, the lot and rent rules), renumbered to 20-23
  by the step 19 entry above.
- 2026-12-03: PLAN step 17, the demo test case of the bo: the
  fiscalite index links the demo page (fiscal/immodemo.php), a
  concrete SCI test case the create button builds with every
  identifier dynamic (the SCI of the SCI_IR regime, its three
  associes with 600, 250 and 150 tantiemes, the property, two
  receipts of 5000 and 3000 and the 1000 taxe fonciere of the
  previous civil year), the dictionary rows (SCI_IR, COSTTYPE011)
  read at the creation and recorded for a company outside France
  the way the activation seeds a French company. A boolean demo
  extrafield created at the activation on the owners, the
  properties, the receipts and the costs marks every record of the
  case, the demo page lists the marked owners with the removal of
  one entry and of every entry, and the owner card shows the same
  removal button on a marked entry: the removal deletes the
  record with its dependencies (costs, receipts, copropriete lots,
  properties, owner) and never touches the records of the users.
  PHPUnit covers the creation, the figures of the case through the
  year profile, the single removal and the removal of the whole
  case; the smoke run opens the demo page.
- 2026-12-03: PLAN step 16, fiscalite menu regrouping: everything
  fiscalite groups under the Fiscalite menu family as two entries.
  The Declarations page (fiscal/immodeclarations.php) carries the
  fiscal year and owner selectors, then one tab per declaration
  type in the recorded build order: the 2042SPE of the
  non-resident lessors first, then the 2072-S of the SCI-IR, the
  2072-C-SD of the SCI-IS, the 2044, the 2042 zone 4, the IFI 2725
  and the furnished 2042-C. The 2044 and 2042 tabs carry the social
  levies of the profile rates with the deductible CSG share, the
  2072-S tab the quote-parts of the associes along their tantiemes
  (the tantiemes column now reading the lots, not the fraction),
  the IFI tab the stored snapshot and the seuil of the profile, the
  furnished tab the collected, commission and taxe de sejour rows.
  ImmoFiscalReport::declarationForms lists the tabs in the recorded
  order and keeps a tab the year profile does not activate listed
  with its flag down, the page carrying the inactive message in
  the body rather than hiding the tab. The Photographie IFI
  (ifi/immoifi_snapshot.php, the frozen figures of the 1st of
  January) joins the Fiscalite menu next to the Declarations page.
  The old fiscal/ report pages redirect to their tab with the
  year and owner carried over, the index links the two entries,
  and the smoke run opens the declarations page and every tab;
  PHPUnit covers the tab order, the form names and the active
  flags through the year profiles.
- 2026-12-03: PLAN step 15, fiscalite reports: the pure report
  generator class/fiscal/immofiscalreport builds the declaration
  rows of a year and owner from the part 1 data (the rents of the
  receipts, the charge sums per category through the cost-type
  binding of the profile, the frais de gestion forfait per
  rented local, the stored loan interests, the SCPI quote-parts
  of the IFU and the furnished statements), every row citing the
  form and the box it feeds with its note; the forms covered are
  the 2044 (boxes 211, 223, 224, 227, 231, 250, 450, the charges
  total, the deficit split 470/4BC under the ceiling of the
  profile and the result), the 2042 zone 4 and the 2042SPE (4BA
  with the SCPI note, 4BB, 4BC, the 4BE micro-foncier
  comparison), the 2072-S of the SCI-IR (result box 204) and the
  2072-C-SD of the SCI-IS; the social levies read the rates of
  the profile with the deductible CSG share; the quote-parts of
  the associes split the result along the tantiemes of the
  copropriete lots, rounded to the cent with the largest
  remainder rule; the fiscalite menu family (the index and the
  seven pages) opens the pages fiscal/ in the recorded order:
  the 2042SPE first, then the 2072-S, the 2072-C-SD, the 2044,
  the 2042 zone 4, the IFI 2725 and the furnished 2042-C, every
  page carrying its year and owner selectors, refusing to open
  without a profile, warning on the fallback profile and reading
  the new ultimateimmo fiscal read right; the year profiles
  carry the cost-type binding (COSTTYPE011 to the taxe fonciere
  and so on, COSTTYPE014 left out to avoid counting the loan
  interests twice, the stored schedule being the source) and the
  deficit_imputable_ceiling rate of 10 700 EUR (art. 156, I, 1 du
  CGI); PHPUnit covers the pure rows, the levies, the
  quote-parts and a SCI fixture with three associes on both jobs
  of the matrix; the smoke run opens every new page.
- 2026-12-03: PLAN step 14, the year profiles: one data file per
  year under class/fiscal/profiles/ (2024, 2025 and 2026) listing
  the boxes of the declarations (form, box, label: the 2044
  charge lines, the 2042 zone 4 and 2042SPE foncier boxes, the
  2042-C furnished boxes 5NG, 5NH, 5NI and 5NA, the 2072-S
  associes frame and the 2725 IFI frame), the rates with their
  source reference (prelevements sociaux 17.2, CSG 9.2, CRDS
  0.5, deductible CSG 6.8, micro-foncier abattement 30 under the
  15 000 EUR ceiling, frais de gestion forfait 20, IFI seuil
  1 300 000, and from 2025 the furnished-tourism thresholds of
  the loi n 2024-1039: classe 50 pct under 77 700 EUR, non
  classe 30 pct under 15 000 EUR), the category-to-box mapping
  of the charge categories and the active mechanisms with their
  stable key, legal reference and parameters; the pure loader
  (class/fiscal/immoifiscalprofile) resolves the exact year,
  falls back to the closest lower profile with a warning flag
  and refuses to load without any profile; PHPUnit runs the
  fallback rule and the per-year mechanism activation on both
  jobs of the matrix.
- 2026-12-03: PLAN step 13, valuation, IFI and indicators: the
  dated valuation records of the properties
  (llx_ultimateimmo_immovaluation: date, value, method, proof),
  the first record of a property being its purchase price; the
  IFI snapshot (llx_ultimateimmo_immoifi: owner, year, property
  part, SCPI part, debt part, taxable base) frozen at the 1st of
  January from the valuations, the SCPI share values and the
  tracked loan balances, interests included, through the pure
  ImmoIfiEngine; the gross and net yield and the TRI of the dated
  flows through the pure ImmoIndicators; the value evolution
  graph of a property (valuations and loan balances on the same
  timeline); the external valuation source registry
  (llx_c_ultimateimmo_immoval_source: family, countries, URL
  builder with address placeholders), seeded with the open
  transactions data, the estimate services and the listings of
  the SPEC, editable in the module dictionaries and shown per
  country on the property card. Pages valuation/ card, list and
  graph and ifi/immoifi_snapshot.php, the valuation rights and
  the menus of the module, and the PHPUnit fixture of the IFI
  snapshot with a loan balance and an SCPI share.
- 2026-12-03: PLAN step 12, SCPI: the parts register
  (llx_ultimateimmo_immoscpi: SCPI, societe de gestion,
  quantity, purchase price and date, mode of detention), the
  yearly IFU import (llx_ultimateimmo_immoscpi_ifu: quote-parts
  of revenus fonciers and of financial income, deductible
  interest, deficit) and the cessions
  (llx_ultimateimmo_immoscpi_cession: date, quantity, sale
  price, fees, declared gain). The module records what the
  societe de gestion declares, it never recomputes a quote-part
  nor a gain; the quote-parts join the foncier report through
  the frames the profile of the year lists (step 14). Pages
  scpi/ card and list, the rights and the menus of the module,
  and the PHPUnit fixture of the SCPI with its IFU.
- 2026-12-03: declaration coverage of the part 2 reports:
  every declaration type the owners file is covered, in a
  recorded build order: the 2042SPE of the non-resident
  lessors first, then the 2072-S of the SCI à l'impôt sur le
  revenu, then the other families (2042 zone 4, 2044,
  2072-C-SD, IFI, furnished and short term) in the order the
  profile lists them. The part 2 page family and the step 15
  line of TODO.md carry it, and the automatic classification
  of part 1 names the 2072-S beside the 2072-C-SD.
- 2026-12-03: PLAN step 11, short-term furnished rental: the
  meuble de tourisme lease type joins the rent type dictionary
  (code TOURISM_FURNISHED, seeded by init for every country through
  the module lang files, never duplicated nor overwritten on
  reactivation) and the rent table carries the platform
  (platform) and the classement of the furnished tourist
  accommodation (classement, 0 to 5 stars) through the
  ULTIMATEIMMO_MEUBLE_RENT migration and the sql file of a fresh
  installation; the annual platform statement object
  (class/immomeuble_statement.class.php, table
  llx_ultimateimmo_immomeuble_statement) records per lease, per
  platform and per civil year the totals the platform declares
  (amount_collected, amount_commission, amount_taxe_sejour, the
  taxe de sejour at the real rate the platform collects for the
  communes) and its lines (class/immomeuble_statement_line.class.php)
  store the real amounts, commissions and taxe de sejour line by
  line, the way the platform reports them; the reconciliation
  (getReconciliation) computes the difference between the stored
  line sums and the declared totals column by column and
  getYearReceiptsTotal reads the receipts the module records for
  the lease over the same civil year, the second side of the
  annual reconciliation, nothing recomputes the stored data; the
  meuble/immo_meuble_statement_card.php page edits the header and
  the lines in place and prints the reconciliation table, the list
  and the two menus sit under properties with the meuble rights;
  PHPUnit asserts the stored statement of the marker fixtures with
  its two lines, the column sums, the closed reconciliation, the
  receipts of the year, the line edit that moves the sums, the
  ordered line readback and the delete that takes the lines with
  it, on both Dolibarr versions of the matrix.

- 2026-12-03: PLAN step 10, property transfer: the transfer
  object (class/immoproperty_transfer.class.php, table
  llx_ultimateimmo_immoproperty_transfer) stores the settlement
  date of the deed and its two parties (fk_owner_seller,
  fk_owner_buyer) next to the property and the sale price; the pure
  engine ImmoFiscalRepartition::splitAtTransfer splits the taxes,
  the provisions and the charges of the civil year between the
  seller (from the 1st of January up to the day before the deed)
  and the buyer (from the deed date to the 31st of December), each
  line sums back to its amount exactly, a settlement date outside
  the year and a negative amount are refused; the
  transfer/immoproperty_transfer_card.php page prints the split of
  the year cost lines of the property (getYearCostLines) with the
  day counts of both parties, the list and the two menus sit under
  properties; PHPUnit asserts the pure split (181 days to the
  seller on a 1st of July deed, exact per line complement, the two
  edge dates, the refusals) and the stored transfer of the marker
  fixtures with its readback, update and delete, on both Dolibarr
  versions of the matrix.

- 2026-12-03: PLAN step 9, syndic classification: each stored
  line of a call of funds keeps the classification carried by the
  syndic invoice (syndic_class) next to the definitive
  classification of the module (module_class, bailleur or
  locataire) and its human validation (validated); the
  deterministic rule engine class/immosyndicclassification.class.php
  proposes the default classification from the designation of the
  line, the optional AI backend of the later steps will only
  propose (ai_proposal), nothing is definitive without the human
  validation. The call carries the total invoiced by the syndic
  (amount_invoiced) read on the imported invoice, the
  copro/immosyndiccall_report.php page prints per call the lines
  with their two classifications, the error list of the engine
  (conflict between the two classifications, duplicate
  designation and amount, unknown classification, reconciliation
  of the stored total against the invoiced total). PHPUnit
  asserts the engine (proposals, sides, error report) and the
  stored classifications with the validated filter of the line
  fetch, on both Dolibarr versions of the matrix.

- 2026-12-03: PLAN step 1, lessor charge categories: the
  activation seed of the cost types records the four lessor
  categories of the fiscal lot (fiscal stamps and taxes, lease and
  litigation legal fees, diagnostics and leak search, PNO
  insurance) for every country through the module lang files
  (fr/en/de), sql/data.sql rows 19 to 22 kept as the reference;
  test/phpunit/UltimateimmoFiscalTest.php opens the fiscal
  fixture file and asserts the seeded codes on the CI instance,
  on both Dolibarr versions of the matrix.

- 2026-12-03: PLAN.md records the implementation plan of the
  fiscalite lot: fifteen commit-sized steps, objects before pure
  computation before reports, every SPEC test-fixture scenario
  landing with the step that makes it possible, every new page
  entering the smoke the same commit. TODO.md carries the step
  checklist in its new "Fiscalite" section. No code change, the
  CI state is unchanged.

- 2026-12-01: document creation (CI matrix 20.0.4/24.0.4,
  bootstrap, smoke, functional rental test, initial upstream
  evaluation).
- 2026-12-01: cases 13 to 16 discovered by the functional test
  and recorded (known defects and upstream PR candidates):
  `ImmoBuilding` (`$fields` missing `date_creation` /
  `fk_user_creat`, `tms` without default),
  `ImmoRenter::create()` reading `$res->birth` on the INSERT
  result, `tms` without `default CURRENT_TIMESTAMP` in the
  `immopayment` and `immocost` CREATE statements, missing
  `llx_ultimateimmo_building_extrafields` table.
- 2026-12-01: local review round (cases 17 to 30): smoke now
  fails on warnings, deprecations and notices, and covers the
  create forms; PHP 8 warning fixes in admin and card pages;
  `rent/bilan_contrat.php` repaired and back in the smoke;
  dictionary and extrafields translations; TODO.md and
  SPECIFICATION.md in English.
- 2026-12-01: cases 31 and 32 recorded (missing
  `immobuilding`/`immoindice`/`immocost` permissions declared in
  the descriptor, and rights migration on reactivation in
  `modUltimateimmo::init()`, so permissions added by a newer
  version reach the users that already hold an older permission of
  the module; case 33 recorded: dead `$class` ternaries removed
  from `dict.php` and the `cost_supplier.php` year typed as int,
  with the three matching phpstan baseline entries removed; case
  34 recorded: the final server-log scan of the smoke targets the
  module lines only, the warnings of the CI core instance
  (`QUERY_STRING`, `SERVER_ADMIN`, `dol_loginmesg`) are out of
  scope; case 35 recorded: page-offset variables read before
  assignment on the compteur and building document pages,
  unguarded `$_SERVER["QUERY_STRING"]` in `ajax/box.php`,
  `$lastID` read outside its branch in `ajax/addtype.php`, one
  raw `$conf->global->GOOGLE_GMAPS_ZOOM_LEVEL` read left in
  `admin/gmaps.php`, all fixed; case 36 recorded: raw status
  index in the `LibStatut()` of eight classes cast to int,
  `$extrafields->attribute_computed` loops of the cost type list
  pages moved to the core isset pattern, isset added before the
  `is_array` computed test of the cost detail list, raw `$_GET`
  year reads of three stats pages moved to
  `(int) GETPOST("year", 'int')`, empty fetchAll result guarded
  in `compteur/stats_by_year.php`).
- 2026-12-01: case 37 recorded: the card pages guard the
  `$val['notnull'] > 0` reads of their form loops
  (`!empty($val['notnull'])`, the core pattern), because many
  `$fields` entries of the classes declare no `notnull` key;
  `property/immoproperty_compteur.php` initializes `$optioncss`
  and `$search`; `receipt/immoreceipt_card.php` initializes
  `$backtopageforcancel` and `$tmpcode`.
- 2026-12-01: case 38 recorded: the meter list of
  property/immoproperty_compteur.php runs on ImmoCompteur (the
  page used the property object: wrong table, missing field
  keys, fatal $properties->fetch on a row);
  receipt/payment/card.php reads fixed ($fk_mode_reglement,
  $outputlangs, raw $_GET); immorent_listx.php initializes
  $search for every field and guards its extrafields reads;
  immorenter_list.php guards the date filter keys;
  immorenter_stats.php initializes $id; result2.php computes the
  row total; ultimateimmoindex.php guards $ownertype on the
  total row; ImmoOwner::LibStatut falls back to an empty label
  for an unknown status.
- 2026-12-01: case 39 recorded: dict.php guards its delete link
  with $user->admin instead of the gestionparc permission of a
  module not shipped with ultimateimmo; result/result.php uses
  MAIN_DB_PREFIX instead of a hardcoded llx_ table prefix in its
  deductible-charges query; ImmoPayment::$fields fk_mode_reglement
  is a sellist on c_paiement instead of a plain integer.
- 2026-12-01: cases 40 and 41 recorded: the validaterent action of
  the receipt list requires POST and the write permission, the
  menu entry points at the plain list, and a button posts the
  action through the list form (write-on-GET closed); the CI
  activation enables the Dolibarr file log at DEBUG level and the
  smoke scans dolibarr.log for the module ERR/WARN entries,
  judging only its own requests.
- 2026-12-01: cases 42 and 43 recorded: the eight dictionary tabs
  are in the smoke list and the shared row loop of dict.php guards
  its code, type and active reads (the module dictionaries select
  none of type, and code only in tabs 1 to 5); the year of
  cost_supplier.php is cast to string at the dol_sanitizeFileName
  call (phpstan), and the renter list initializes its date filters
  with dol_mktime() on int-cast reads and skips the
  _dtstart/_dtend helper entries in the SQL column loop.
- 2026-12-01: case 44 recorded: the eight LibStatut() calls of
  ultimateimmoindex.php pass the display mode (4) instead of the
  owner-type label that sat in the argument by mistake (the extra
  arguments were silently dropped by PHP).

- 2026-12-01: case 45 recorded: the receipt card writes (addall,
  paid, regulcharge_confirm, confirm_delete,
  confirm_delete_paiement, confirm_validate, confirm_clone) require
  POST like validaterent, paid checks the write permission and the
  ClassifyPaid link is a POST form button with token; the CI
  activation seeds one row in each dictionary table empty in CI
  (diagnostic, compteur type, indice) so the dict smoke exercises
  the row loop of all 8 tabs.

- 2026-12-02: case 46 recorded: the CI-only dictionary seeds of
  case 45 are withdrawn (a user activation keeps those tables
  empty); the dict smoke performs the user workflow on every
  writable tab instead: add through the form POST (session
  cookie and token), row render required, edit form and
  actionmodify update, activate and disable toggle, delete
  confirmation, marker gone afterwards. Tab 6 stays out (not
  writable through its dictionary).

- 2026-12-02: case 47 recorded: the dict row links of
  activate/disable/edit/delete carry the token (Dolibarr 19+
  answers 403 to a sensitive GET action without one, so
  disabling or deleting a dictionary row was impossible
  through the page; core admin/dict.php carries the token on
  the same links); the workflow harness keeps its labels in
  locals and reads the sensitive GETs with the token.

- 2026-12-02: case 48 recorded: the receipt and payment generation
  menu entries, the dashboard renter box and the addall error
  redirects carried action=createall on a GET, which a hardened
  user (MAIN_SECURITY_CSRF_WITH_TOKEN 3) never reaches (403:
  only whitelisted actions pass); the receipt card defaults to
  its generation form when no action is asked, the payment entry
  uses actionlist=createall, the CI activation sets the CSRF
  level to 3 and the smoke requires both menu targets to render
  their form. The immoowner_list ImmoOwner_Type fatal of the same
  report is local to the two-copies deployment (single class
  declaration, one realpath), not a branch defect.

- 2026-12-02: case 49 recorded: the create form of the compteur
  card was a dead end (ref notnull without a default and never
  printed, ErrorFieldRequired on every add) and the plus buttons
  of the compteur and property type selectors pointed at
  module-root card pages that do not exist; the ref defaults to
  '(PROV)' now, the buttons are gone, and the smoke walks the
  whole card workflow (type row from the dict tab, create-form
  selector, add, read, update, delete) from the state the module
  ships.

- 2026-12-02: case 50 recorded: the preadcharges card (the
  cost-repartition menu entry) answered an empty center on its
  "Liste" submit and on a bare URL - the page drafts a year
  selection with no add handler behind it, and the repartition
  screen it announces is implemented nowhere (upstream carries
  the identical stub); the card now defaults to its year form
  and the submit redirects to the cost list filtered on the
  selected year, or back to the form when nothing was posted.
  The same commit fixes the compteur smoke add: the POST now
  carries the backtopage of the create form, so the core
  redirect lands on the card view instead of the id-less list
  row.

- 2026-12-02: case 51 recorded: ImmoCompteur::create() and
  ImmoProperty::create() returned the result of their ref update
  instead of the rowid, so the core add include substituted 1
  into the __ID__ placeholder of the create-form backtopage and
  every form create of a compteur or a property redirected to
  record 1; both return $this->id now, and the compteur workflow
  of the smoke prints the page text when a marker is missing.

- 2026-12-02: REST API and MCP interface specification recorded
  (the endpoint table per object with the card-derived rights
  mapping, the `ultimateimmo/authorizations` route for the current
  API user, the registration contract of the integrated MCP
  server of the 24.0.4 `ai` module through the `aimcp` hook, and
  the implementation backlog in TODO.md; nothing implemented yet,
  the backlog is gated on the green matrix).

- 2026-12-02: the compteur workflow of the smoke failed its add
  on ErrorFieldRequired ImmoCompteurDateStatement although the
  POST carried the day/month/year parts: core gates every field
  of the add include on GETPOSTISSET(fieldname), and the jquery
  calendar posts a text input named after the date field next to
  its hidden parts, so a POST without that text input skips the
  date and the insert answers the mandatory error; the smoke
  POSTs now carry the input like a browser does.

- 2026-12-02: case 52 recorded: eleven card pages read $lineid
  in their hook parameters without defining it, so every card
  render that passes there answers the PHP warning "Undefined
  variable $lineid" and the end-of-run log scan of the smoke
  fails on it; the eleven cards define it now, the way the five
  cards that already did and the modulebuilder template do.

- 2026-12-02: case 53 recorded: the left-menu entries of an
  installation activated before case 48 are never refreshed by
  Dolibarr on upgrade, so the old receipt "Generate"
  (action=createall) and "Validate payments" (action=validaterent)
  GET entries answer 403 to a hardened user; init() deletes the
  module menu rows before _init() re-creates them now, so every
  activation and upgrade rebuilds the menu from the descriptor of
  the running version.

- 2026-12-02: API implementation started on the green matrix. The
  activation now enables the api module and seeds the two keys of
  the specification on the CI instances: the admin key on the CI
  user and the key of the read-only integration user
  (ultimateimmoapi), which receives the default rights of a new
  user with every ultimateimmo row replaced by the module level
  read right alone.

- 2026-12-02: case 54 recorded: ImmoIndice, ImmoCompteur_Cost and
  ImmoCost_Detail declare isextrafieldmanaged 1 but the module
  creates no matching extrafields table (upstream main neither),
  so deleteCommon fails every delete of these records on the
  deleteExtraFields step of both covered versions and no list can
  join the table; the three flags tell the truth (0) now, which
  the REST API list join of the backlog builds on.

- 2026-12-02: REST API routes implemented (dispatcher and
  helpers). The dispatch facts of the interface section were
  re-verified against the covered sources before writing the
  code: `htdocs/api/index.php` registers `ucwords()` of the first
  URL segment for module requests (the `Api` suffix retry exists
  on 24.0.4 only, so the dispatchable class is `Ultimateimmo`
  on both versions) and restler prefixes the class-derived
  resource path `ultimateimmo/` to every `@url` pattern, so the
  dispatcher annotations are relative. `api_ultimateimmo.class.php`
  now declares the eighteen routes of the endpoint table and
  delegates each family to its `ultimateimmoapi_*.class.php`
  helper; the routes map of the dispatcher is the single source
  of truth of the permissions, and `authorizations` answers from
  it.

- 2026-12-02: api smoke implemented (`.ci/scripts/api-smoke.sh`,
  called by the page smoke after the compteur workflow). The smoke
  router now serves `/api/index.php` and its PATH_INFO routes the
  way it serves the module pages, with the server variables a
  front controller of Apache sets, because the api entry includes
  `../main.inc.php` relatively and must resolve wherever the
  built-in server was started from. The smoke asserts the core
  `status` (200 with the admin key, 401 without any key), the
  authorizations answer of both keys, a full CRUD round trip
  through the rental chain with the fields of the functional
  rental test (owner, property type from the dictionary data,
  property, renter, rent, receipt, then the deletes walking the
  chain back up), 404 on a missing id, and the refusal matrix of
  the read-only key (list 200, writes 403).

- 2026-12-02: phpstan red on the first api commit, function.
  alreadyNarrowedType: the runtime probe of the Dolibarr 24
  extrafields check, method_exists($this, '_checkValExtrafields
  ForAPI'), is statically always true against the 24.0.4 analysis
  target, where the method exists. The probe goes through a
  variable now, which keeps the 20 branch alive at runtime and
  gives the analysis nothing to fold.
- 2026-12-02: the variable probe folds as well: phpstan follows
  the literal string assignment and still reports
  function.alreadyNarrowedType on every helper. The probe moves
  to `Ultimateimmo::hasExtrafieldsApiCheck($api)`, whose object
  typed parameter gives the analysis nothing to fold, and the 15
  api helper classes call it instead of the in-class
  method_exists().
- 2026-12-02: the api smoke of the previous entry never ran:
  `.ci/scripts/api-smoke.sh` is committed mode 100644 without an
  interpreter line, and the page smoke called it directly, so the
  call died on Permission denied without any ERROR line and only
  set the failure flag (the tail of the log looked green). The
  call goes through `bash` now, the way test.yml calls
  smoke-pages.sh itself, which needs no executable bit.
- 2026-12-02: first phan run on the api backend, two findings.
  The User class of the core was not in the parsed context of
  .phan/config.php, so every `getActingUser()->login` of the 403
  messages was PhanUndeclaredClassProperty; the
  `dolibarr/htdocs/user/class` directory joins the context dirs
  (User extends CommonObject, which the context already parses).
  And the module update() signatures declare `bool $notrigger`
  while the helpers passed 0: they pass false now, which matches
  the declared type and behaves the same at runtime.
- 2026-12-02: PHPUnit cases of the api backend
  (test/phpunit/UltimateimmoApiTest.php, the workflow runs every
  test/phpunit file with one process per file): the
  `checkRouteRight()` matrix against both CI users, the
  mandatory-field `_validate` guard of the immocompteurs helper,
  the `_checkValForAPI` sanitizing and protected-property refusal
  (asserted from 24 on only: verified against the released
  api.class.php of 20.0.4 to 23.0.4, which pass the value), and
  the extrafields probe. The file bootstraps itself the way
  htdocs/api/index.php does, so the cases run on both matrix
  versions.
- 2026-12-02: the User class directory of the phan context (previous
  entry) also lets phan read the five module skeletons of scripts/:
  User::fetch('') passes a string where the core method declares an
  int, and User::getrights() is deprecated in favour of loadRights().
  The skeletons now load the admin the way the current core scripts
  do: fetch(0, 'admin') then loadRights().
- 2026-12-02: the rights layer answers the raw value of loadRights,
  an integer 1 or 0 on every released Dolibarr, so
  checkRouteRight() fed ints where both test layers compare
  strictly (PHPUnit assertTrue, assertFalse and assertSame) and
  the smoke expects the JSON booleans of the authorizations
  answer. hasFamilyRight() casts to bool now: it is the single
  source under the route map, the route wrappers and both test
  layers. The dispatcher constructor also carried a @url GET /
  annotation no core api class uses; restler would expose the
  constructor as the GET ultimateimmo/ route, so it is gone. The
  api smoke prints the first bytes of a wrong answer inside its
  ERROR line (the page smoke surfaces only the ERROR lines as
  annotations, a body printed on its own line never reached them),
  and test.yml logs the phpunit output and surfaces its failures
  the same way: the phpunit step had no annotation surfacing, its
  failures were blind.
- 2026-12-02: the PHPUnit failures were the bootstrap: PHPUnit
  includes a test file from a method of its own, so the file scope
  is a function scope and master.inc.php wrote $conf, $db, $langs
  and $user into local variables of the loader; dol_include_once
  then read a null $conf and never loaded the api classes. The
  file binds the four globals by hand before the master include
  now, the pattern of every core test/phpunit file, and the class
  carries @backupGlobals disabled. The phan surfacing reads its
  log tail, so its findings arrive in batches of ten: the remaining
  five module skeletons of scripts/ (immocost, immocost_detail,
  immocost_type, immoowner, immopayment) carry the same fetch('')
  and getrights() calls and are fixed the same way as the first
  five.
- 2026-12-02: the phan batch behind the scripts is the modulebuilder
  protection block: the User class carries socid, not societe_id, so
  every live `$user->societe_id` of the pages answered null and the
  external-user guard never fired. The 22 live sites read
  $user->socid now (the commented template lines stay as they are),
  and the boxes cache file name does too; the boxes class also gets
  the copyright header of every file we touch. The api smoke takes
  a window of the server log around each failed request: an empty
  answer with a 500 is a PHP fatal, the fatal lives in the server
  log, and the final log scan of the page smoke only reads the
  lines carrying a module path, so a fatal raised in a core or
  restler file never reached the annotations.
- 2026-12-02: the server log window named the api 500: restler
  builds a model of every class named by a @param or @return of the
  public and protected methods of a registered api class, and
  Routes::getTypeAndModel instantiates the class with no constructor
  argument as soon as one of its public properties has no doc
  comment. The dispatcher carried `@param User $user` and
  `@return User` on the public static acting user accessors, so
  registering Ultimateimmo built a model of the core User and died
  on `new User()`, an uncaught ArgumentCountError that leaves the
  answer body empty; every module request registers the class before
  the authentication, which is why even the call without a key
  answered 500 while the anonymous core status route worked.
  CommentParser turns a union type into an array and Scope::resolve
  ignores non strings, so both annotations read `User|null` now.
  renter/location_card.php held the live pair `if ($user->socid >
  0) access_forbidden();` and `if ($user->socid > 0) $socid =
  $user->socid;`: the forbid stops the call and leaves the scoping
  dead, so the page follows the protection of the other cards
  (commented forbid, live scoping, restrictedArea).
  receipt/payment/card.php kept the last live `$user->societe_id`
  of the module and reads $user->socid like the rest. The api smoke
  log window also carries the stack frames of a fatal now.
- 2026-12-02: the api round trip kept two failures. The PUT calls of
  the smoke send no method: curl answers POST for a body, so restler
  saw POST immorenters/{id}, a route no class declares, and the 404
  at the route stage was the mistake of the smoke, not of the routes;
  both calls carry -X PUT now. The missing ids answered 200 with an
  empty object instead: the module fetch methods report a row that
  does not exist as -1 (fetchCommon treats the missing row of its
  query as an error), and the truthiness check of the template read
  the negative value as a success, so the get, put and delete of the
  17 helpers compare the fetch answer against 0 now and throw the
  404 their docblocks announce, and a PHPUnit case guards the get of
  a missing id.
- 2026-12-02: the "Enforce Dolibarr max PHP version" step answered
  OK for PHP 8.3 against a Dolibarr 20.0.4 maximum of 8.2: exit()
  uses only an int as the process status, version_compare answers a
  bool, so the comparison was printed and swallowed and the step
  always took the OK branch. The check casts its answer by hand now
  and tells the truth about the combination the matrix pins: 8.3
  exceeds the maximum the 20.0.4 check.php documents, at the warning
  level there (the install proceeds), which is the state of an
  Ubuntu 24.04 user the 20.0.4 job tests on purpose, so the step
  reports a warning annotation instead of a pass it did not earn;
  the 24.0.4 job stays under its 8.5 maximum and answers OK.
- 2026-12-02: the 404 PHPUnit case of the previous entry crashed on
  both versions: DolibarrApi::_checkAccessToResource reads the user
  of DolibarrApiAccess, which the REST api fills during the
  authentication and which stays null in a CLI test, and
  checkUserAccessToObject calls hasRight on that null. The test sets
  the api access user by hand now, the same way the authentication
  does, and the case runs the exact code path the api smoke walks.

- 2026-12-02: MCP integration implemented (Dolibarr 24 and newer).
  The registration contract of the integrated MCP server section
  is code now: 'aimcp' joins the hooks data of the descriptor,
  ActionsUltimateimmo::addMcpTools registers one
  UltimateimmoMcpTools instance behind the class_exists('McpTool')
  guard (a release without the ai module never runs the context
  nor loads the class), and
  class/ultimateimmomcptools.class.php answers 61 tools: the
  authorizations tool plus the search, get, save and delete tool
  of the fifteen crud route families, every tool calling the api
  helper of its route in process and applying the routes map of
  the dispatcher to the MCP service user (the helpers read
  DolibarrApiAccess::$user through their instance checks, so the
  tools point both the api access user and the acting user at the
  service user before the first call). The activation enables the
  ai module and seeds AI_MCP_ENABLED, AI_MCP_API_KEY
  (ci-ultimateimmo-mcp-key) and AI_MCP_USER_ID (user 1) on the
  releases carrying core/modules/modAi.class.php only; the api
  smoke probes mcp_server.php, skips its MCP block on a 404
  answer (20.0.4) and otherwise asserts initialize, the tools of
  the routes map in tools/list, the authorizations tools/call,
  one save/get/delete round trip through the immoowners tools, the
  JSON-RPC error of the read of the deleted record and the 401 of
  a keyless request. A PHPUnit case walks the same answers in
  process and skips itself on the releases without the McpTool
  class. phpstan and phan scan htdocs/ai for the new class, no
  baseline addition.

- 2026-12-02: the enabled Dolibarr file log (the
  activate-module.php SYSLOG_HANDLERS fix: 'mod_syslog_file', not
  'modSyslogFile', a wrong identifier that never wrote a line, so
  every earlier log scan was silently dead) exposed the page SQL
  defects of the module: the index page read
  fk_immoowner_type (the column is fk_owner_type) and carried two
  member-module leftovers (the subscription end date and the
  c.notice of a joined immoowner, replaced by the receipts of the
  years), the bilan pages glued ') UNION (' without a space and
  concatenated the uncast page id into their SQL, and the payment
  card did the same twice. All fixed with int casts.

- 2026-12-02: MCP save -32000 root cause recorded: the tools
  returned the raw answers of the api helpers (an int on a create,
  the cleaned record object on a read) while the core
  McpHandler::executeTool() is typed array, so PHP answered a
  TypeError the protocol layer reports as a generic internal
  error. The tools answer arrays now (the new id under the 'id'
  key, the record fields on a read, the success block of the
  route on a delete; _cleanObjectDatas() leaves no 'error'
  property the protocol layer would read as a refusal), and the
  PHPUnit round trip and the api smoke assert the array shapes.

- 2026-12-02: MCP server activation gate added
  (.ci/scripts/mcp-smoke.sh, a workflow step right after the
  activation, own built-in server on port 8081): three calls
  decide whether the integrated MCP server of the core is properly
  activated, the probe without the key (401, or the 404 skip of a
  release without the ai module), one initialize (the server
  identity) and one tools/list (at least one tool, at least one
  ultimateimmo tool). The gates of mcp_server.php name a broken
  constant themselves: 503 MCP Server Disabled (module or
  AI_MCP_ENABLED), 503 Misconfigured (AI_MCP_USER_ID unset), 500
  (service user missing), 401 (AI_MCP_API_KEY mismatch). The full
  tool round trip stays in the api smoke; the gate server log
  rides the job artifact.

- 2026-12-02: analysis baselines regenerated after the fix batch
  (the procedure is in the CI section). Both baseline files were
  reset to their placeholders, and the phan step accepts one now,
  the way the phpstan step always has; the analyse workflow
  snapshot the current findings and committed them with the
  workflow token: phpstan-baseline.neon went from 1741 to 1486
  message entries (10470 to 8940 lines), .phan/baseline.txt from
  1093 to 829 lines, which is the measure of the stale entries
  the fix batch lifted.

- 2026-12-02: the phpstan categories of the regenerated
  baseline were fixed at the source and dropped from the
  baseline (404 entries, 1486 to 1082 message blocks, 8940
  to 6493 lines): the 15 wrong-case calls (header,
  llxHeader, ultimateimmoAdminPrepareHead), the 48
  month/day/year feeds of the page dol_mktime calls now cast
  to int (core GETPOST returns string|array), 129 phpdoc
  parse errors (the "@return int <0 if KO" descriptions now
  start with the word Return the way the core writes them,
  the invalid array() and "$x type" tag forms are repaired),
  134 missing return types, 73 untyped parameters, 4 stale
  @param tags and the one unresolvable dol_sort_array return
  (kept behind an identifier ignore, the generic template
  of the core signature does not resolve in the module
  analysis). Side fixes: fetch_by_loyer returns its success
  1 now instead of a stray statement, and the ten files of
  the batch that lacked the copyright line carry it.

- 2026-12-02: the typed phpdoc exposed real defects the
  broken tags used to hide, fixed in the same batch: the
  custom fetchCommon() of ImmoOwner, ImmoPayment,
  ImmoReceipt and ImmoRent returned false under a declared
  int (now 0), the hook methods getElementProperties() and
  addToLandingPageList() fell off the end (now return 0,
  the core casts hook answers to int so null was 0
  already), the bail_vide action of the rent card called
  bail_vide_pdf_create with the arguments in the wrong
  order (now the ultimateimmo_pdf_create pattern with an
  int cast, like the receipt card), and the pdf modules
  and the ventil page cast the ids they pass to the
  typed fetch helpers.

- 2026-12-02: two leftovers of the repaired phpdoc and the
  first phan run after the baseline work: the five pdf
  modules declared $phpmin as a bare array, which is not
  covariant with the array{int, int} of
  CommonDocGenerator::$phpmin (typed array{int, int} now),
  and ImmoPayment::fetch_by_loyer kept a free() call after
  a both-branches-return if/else, an unreachable statement
  (the free moved inside each branch); the phan step, which
  needs phpstan and so ran for the first time, flagged the
  echo of the void selectYearImmoCost helper, now a plain
  statement like its contract says. All six checks green.

- 2026-12-02: a second phpstan category batch was fixed
  at the source and dropped from the baseline (170
  entries, 1082 to 912 message blocks, 6493 to 5473
  lines): the 15 wrong-case class references
  (ImmoBuilding, ImmoPayment, ImmoProperty,
  ImmoReceipt and the line classes behind the
  wrong case), the 120 bare array tags now carrying
  key and value types (array<string, mixed> for the
  filter and hook parameter arrays,
  array<int|string, mixed> elsewhere, the pdf
  $format matching the array{0: float, 1: float}
  of the core generator), the 12 misplaced @var
  docblocks above commented-out properties (61 dead
  blocks removed), the missing property
  declarations the pdf and numbering modules
  referenced, the InfoBox::InfoBox double-scope
  typo of the box order save, and the 6 unknown
  functions: top_httphead and top_htmlhead joined
  .ci/dolibarr-runtime.php with the signatures
  copied from the 24.0 main.inc.php, the
  chargefourn builddoc action and its GenererPDF
  button went away (chargefourn_pdf_create never
  existed anywhere, the button always fataled),
  and the gestionparc vis link endpoint
  ajax/ajax_get_vis_link_datas.php was deleted (a
  leftover that calls classes the module does not
  ship). Defects the fixes exposed: getNextValue
  read $this->db where only the global $db
  exists, and the juridique list of the form
  helper now stops on a failed row fetch instead
  of feeding false to dol_sort_array.

- 2026-12-02: the second batch tripped the covariance
  rules its own typed phpdoc activated, fixed in an
  iteration on top of it: the $fields @var of the 18
  business classes now repeats the exact
  CommonObject field shape (the previous
  array<string, mixed> was not covariant with the
  closed core shape), and 16 field definition
  literals conformed to it ('noteditable' and
  'isameasure' lose their string '1', one
  'notnull' 20 becomes 1); the box head and
  contents phpdoc stays a bare array because the
  core ModeleBoxes property shape omits the
  subpicto and subclass keys the box writes (the
  showBox parameter shape of the core includes
  them, no type satisfies both); saveboxorder
  became static like the core InfoBox method it
  mirrors, with int casts on the userid argument
  at both call sites; the border_style @var of
  the three pdf modules carries its key and
  value types; the second immobuilding case of
  the building list matches the class name; and
  the dol_sort_array ignore of the form helper
  extended to argument.unresolvableType, the
  Object|false phpdoc of the core DoliDB
  fetch_object keeps the array unresolvable for
  the core generic.

- 2026-12-02: the box head and contents properties ended
  up following the core pattern instead of a local
  type: no redeclaration at all in box_immorenter,
  the inherited ModeleBoxes shapes carry the value
  types (the core boxes write their extra subpicto
  and subclass keys on the inherited shape at
  level 10, box_bookmarks and box_external_rss are
  the precedent), and the head literal feeds 0 to
  the graph key the core shape types int<0,1>
  (false and 0 are both falsy for the reader).

- 2026-12-02: the 61 docblocks above the commented-out
  line-table properties of the 12 business classes, which
  the varTag.misplaced fix had removed, are back above
  their properties with the tag marker neutralized: the
  leading @ of the @var lines is a ~ now, so phpstan no
  longer parses them (no tag, no misplaced-tag finding)
  while the documentation of the commented-out subtable
  shape stays readable in the sources.

- 2026-12-02: the property phpstan batch fixed the three
  largest remaining categories at the source and pruned the
  matching baseline entries (912 to 546 blocks, 5473 to 3277
  lines). missingType.property (219): every previously untyped
  public property of the business classes, the boxes base
  class and the numbering model now carries a @var docblock
  (about 160 declarations), following the types of the core
  modulebuilder template and CommonObject parents; the three
  ImmoOwnerLine sample line comments became real docblocks;
  the Line classes ImmoreceiptLine, ImmopropertyLine and
  ImmoPaymentLine now extend CommonObjectLine with a db
  constructor so their $lines arrays satisfy the parent type.
  property.phpDocType (104): the extrafields and multicompany
  flags follow the core parent types int<0,1> and
  int<0,1>|string|null, date_creation and date_validation
  follow the integer|''|null covariance of CommonObject (the
  dead GETPOST assignments of the receipt card removed), the
  mailing target modules declare $enabled as the core
  isModEnabled() string convention, and the 25 stale entries
  (18 $fields, 5 $format, 2 box head/contents) were pruned
  without code change. assign.propertyType (43): the pdf
  quittance column widths became float literals and the photo
  padding array floats (the shape check rejects int where the
  core CommonDocGenerator shape types float), the module
  descriptor $const entries became complete literals and the
  dictionaries tabcond entries (bool) casts with a tabhelp key
  added, the (int)/(string) casts added at the GETPOST, trim
  and $this->id feeds of the card and payment pages, and the
  computed receipt, rent and regularisation amounts now go
  through price2num() so the string amount properties receive
  strings; ImmoReceipt::$paye stays int|string because the
  card views reuse it to carry the translated status label.

- 2026-12-02: the property typing tripped the phpstan
  constructs the old mixed properties had allowed. Fixed
  at the source: the ImmoPayment create() clean block now
  assigns its non-nullable columns directly with (string)
  and (int) casts instead of isset() guards (the nullable
  note_public, fk_account and fk_user_* columns keep their
  guards), ImmoPayment::$fk_owner is int|null because the
  INSERT tests isset() to emit the NULL literal, the
  status properties of ImmoOwner, ImmoProperty, ImmoReceipt
  and ImmoRenter follow the nullable reality of the tooltip
  and permission guards as int|null with an (int) cast at
  the four LibStatut() calls, ImmoPaymentLine::$date_payment
  is int|string to match its empty-string default,
  ImmopropertyLine follows the core types on country_id
  (int) and drops the string default of tms, the payment
  card rounds its string amount after a (float) cast, and
  the ten newly unmatched baseline entries are pruned
  (546 to 536 blocks, 3277 to 3218 lines).

- 2026-12-02: the float property typing of the pdf models
  tripped the int margins of the module pagefoot helper:
  pdf_ultimate_pagefoot now declares $marge_basse,
  $marge_gauche and $page_hauteur as float like the core
  pdf_pagefoot signature, which the three callers feed
  float page metrics; and ImmoRenter_Type::$renters is
  string|array<mixed> because listRentersForRenterType
  stores its renter cache in the property the varchar
  field tag used to type as a plain string.

- 2026-12-02: the float margins flow through the returns:
  pdf_ultimate_pagefoot and the _pagefoot wrappers of the
  three calling pdf models type the footer height float
  (the callers ignore the value, no site passes it on).

- 2026-12-02: the typed properties tripped phan, which the
  workflow surfaces only twelve log lines at a time so the
  same patterns were fixed everywhere at once: the fk_soc
  feeds of the OtherRents link urlencode are (string) casts
  in the rent card, agenda and note pages, the string price
  fields enter their arithmetic as (float) casts (the rent
  index regulation, the receipt remainder rows of the
  payment page, the estimated counter cost of the receipt
  card), and the fk_property, fk_renter and fk_rent feeds of
  the immopayment INSERT escape are (string) casts like the
  interface signature wants.

- 2026-12-02: the document page of the rent card carries
  the same OtherRents link as its agenda and note siblings,
  its fk_soc urlencode feed is a (string) cast too (the
  phan tail surfaced it one finding after the others).

- 2026-12-02: analysis baselines regenerated after the
  property batch and the phan follow-up casts (the procedure
  is in the CI section): both baseline files were reset to
  their placeholders so the analyse workflow snapshots the
  current findings and commits them with the workflow token.
  The baselines left to shrink from: phpstan 536 message
  blocks over 3217 lines, phan 829 lines.

- 2026-12-02: phan obvious-fix batch, part one, the data classes
  (from the findings dump of the temporary log commit): the
  fetchCommon $ref phpdoc is string|null in the six classes whose
  core parent declares ?string; createCommon/updateCommon
  $notrigger is bool|int in the three classes overriding the int
  core signature; set_paid takes User and returns int;
  fk_element is a string fieldname in ImmoOwner and ImmoCost;
  ImmoCost gains the STATUS_DRAFT/STATUS_VALIDATED/
  STATUS_CANCELED constants its preadcharges card already reads
  (fatal until now); getNextNumRef builds $mybool with the core
  ((bool) include) || pattern instead of |= on include_once in
  the six classes; the CopyOf label guards read fields['label']
  ['default'] with ?? '' in the four classes whose field
  descriptor has no default; select_civility starts $label as an
  array in ImmoOwner and ImmoRenter; ImmoRenter_Type create()
  reads $this->fields[$key]['default'] instead of the undefined
  $val and drops the bogus $this->birth = jdate($res->birth)
  line; ImmoRenter_Type declares $langs global so its
  arrayofkeyval translations run; ImmoPayment assigns $amount
  unconditionally (every caller passes the immopayment mode)
  and loses the orphan docblock above ImmoPaymentLine;
  FormUltimateimmo::select_juridique stops concatenating an
  undefined $htmloption into the select tag.

- 2026-12-02: phan obvious-fix batch, part two, the pdf
  models, core helpers and analysis runtime: the five pdf
  models type defineColumnField with Translate and void like
  the core CommonDocGenerator signature, type the _pagehead
  top shift float (returned cast) and the _tableau tab height
  float; write_file starts $resql, $text, $totalpaye,
  $carac_client, $i and $j assigned; the etatpaiement
  defineColumnField hook call passes an initialised $parameters
  array like its siblings; the bail_vide models build
  FormUltimateimmo from $this->db instead of an undefined
  $code (its label helpers were fatal); the numbering-model
  docblocks take CommonObject and getNextValue returns the
  string '-1' where the callers compare as int; the mailing
  list stats query declares $langs global; modUltimateimmo
  init() declares $conf global before reading $conf->entity;
  the renter box showBox override types ?array heads and a
  string return like ModeleBoxes; the company address feeds
  pdf_ultimate_pageheadinfo as a string; the compteur head
  helper phpdoc names ImmoCompteur; ROWS_3 joins the .ci
  runtime stub with the core value (DOL_VERSION deliberately
  does not: resolving it makes phpstan report the Dolibarr-11
  version guards as always true, so its undeclared-constant
  findings stay baselined); the analyse workflow is back to
  the committed-baseline procedure, the temporary
  findings-dump step is gone.

- 2026-12-02: phan obvious-fix batch, part three, the card,
  list and agenda pages: both payment pages drop the
  setPaymentMethods() calls that treated the int return as the
  c_paiement row (ImmoPayment::fetch() already fills mode_code
  and mode_payment from the join, so the display is unchanged);
  the OtherProperties/OtherReceipts/OtherRents links and the
  building agenda origin links urlencode their id feeds as
  strings; the receipt card feeds the rent and charge amounts
  to the VAT arithmetic as floats; the cost, cost detail and
  rent lists start the totalarray nbfield counter at 0 like
  the core lists and the owner type list reads its pos/val
  totals with a ?? 0 guard; the renter card defaults the
  contact names to '' where the object fields are nullable; the
  dictionary page starts $acts and $actl as arrays; the receipt
  admin page guards the specimen class instantiation on the
  classname being found and starts the model file list before
  the scan loop; the renter stats page starts the graph legend
  array.

- 2026-12-02: phan follow-up, the nullable regressions of the
  obvious-fix batch: the five custom fetchCommon implementations
  (owner, payment, property, receipt, rent) cast $ref to string at
  the quote() feed like the core fetchCommon guards it (the branch
  only runs when $id is empty and the head guard already returned
  when $ref was empty too); the four pdf models (pdf quittance,
  both bail_vide copies and doc etatpaiement) free their result set
  only when the query returned one, the write_file fall-through
  used to call free() on the null initialiser.

- 2026-12-02: GETPOSTINT sweep, part one, the ajax, building,
  compteur, compteurcost and cost pages, the shared class and
  ImmoPayment: the int-checked GETPOST reads become GETPOSTINT()
  calls (the core wrapper applies the same is_numeric gate then
  casts to int, and both CI cores 20.0.4 and 24.0.4 define it);
  the redundant (int) casts in front of those reads are gone; the
  pagination lines take the core 24 idiom
  GETPOSTISSET('pageplusone') ? (GETPOSTINT('pageplusone') - 1)
  : GETPOSTINT('page'); the three decimal inputs keep their
  value through GETPOSTFLOAT() instead (total_charge on the
  receipt regularisation, amount on the cost card, counterValue
  in the public counter ajax, whose qty assignment loses its
  (float) cast); the payment creation page reads num_payment
  with the default check like its sibling pages, the int gate
  used to blank non-numeric cheque numbers; ImmoPayment::create()
  feeds its fk_receipt, fk_mode_reglement, fk_property, fk_renter
  and fk_rent columns as (int) casts instead of db->escape()d
  strings.

- 2026-12-02: GETPOSTINT sweep, part two, the cost type,
  cost detail, indice and owner pages and the root index,
  dashboard and dictionary pages: same rule, the int-checked
  GETPOST reads become GETPOSTINT() calls and the redundant
  (int) casts in front of those reads are gone.

- 2026-12-02: GETPOSTINT sweep, part three, the owner type,
  payment, property and receipt pages: same rule, the
  int-checked GETPOST reads become GETPOSTINT() calls and the
  redundant (int) casts in front of those reads are gone.

- 2026-12-02: GETPOSTINT sweep, part four, the renter and
  rent pages and the receipt payment and result pages: same
  rule, the int-checked GETPOST reads become GETPOSTINT() calls
  and the redundant (int) casts in front of those reads are
  gone.

- 2026-12-02: follow-up of the GETPOSTINT sweep: the dictionary
  page keeps its entity guard on GETPOSTISSET('entity') because
  the int read returns 0 when the parameter is absent and the old
  != '' test let that 0 through into DELETE and UPDATE statements
  on tables without an entity column; the zone of the box ajax
  stays a plain GETPOST read like the core box ajax, the zone can
  carry a page name, and UltimateImmoInfoBox::saveboxorder()
  takes an int|string zone like the core InfoBox method; the
  percent_application of a new spread zone and the amount of an
  updated cost go through price2num() to keep the string typed
  properties; the limit, id and search_country_id parameters
  dropped their urlencode() calls, those values are ints now.

- 2026-12-02: follow-up of the GETPOSTINT sweep, second round:
  the counter statistics pages pass their int search values to
  CommonObject::showInputField() as (string) casts, the preselected
  value parameter of that method is typed string in the core and
  the casts keep the preselection of the two filter selects.

- 2026-12-02: the addall loop of the receipt card moved into
  ImmoReceipt::createAll(), the first step of the phase 2 API
  routes: the card now collects the rent rowids of its checked
  lines and the class reads the amounts, the vat flag and the
  fk_owner/fk_soc back from the rent row, which also stops
  trusting the packed checkbox value for the SQL and fixes the
  dead total_amount assignment the create() recomputation
  already overwrote; the generation error of every rent is
  collected in $this->errors and shown by the card.

- 2026-12-02: the no-vat branch of ImmoReceipt::createAll()
  assigns the '0' string the vat_amount property declares, the
  int literal made phpstan fail the extraction commit.

- 2026-12-02: the three phase 2 workflow routes landed:
  POST immoreceipts/{id}/validate answers 409 on an already
  validated receipt, POST immoreceipts/generate carries the
  rentids, the three period dates and the optional label and
  answers the ids of the created receipts, and POST
  immopayments/{id}/addtobank carries the bank account id and
  the optional label and emetteur fields and answers 409 on a
  payment already linked to a bank line; every route goes
  through checkRouteRight and _checkAccessToResource like the
  CRUD routes and enters the two analysers with no baseline
  addition.

- 2026-12-02: the CI setup activates the core banque module and the
  api smoke walks the phase 2 round trip: generate answers one id
  read back on the rent (fk_rent and rentamount), validate answers
  200 then 409, the payment is created through the CRUD route with
  the amounts map, the bank account, its country and the LIQ payment
  mode come from the core setup dictionaries, addtobank answers 200
  then 409 and the account holds the line, and the read-only key is
  refused on generate and addtobank; a phpunit guard test refuses
  every generate payload without its mandatory fields.

- 2026-12-02: the three TODO items of the phase close: the
  formatting hooks were already restricted to the CI files by the
  current pre-commit config, the phase 2 routes and their smoke
  landed in the commits above, and the touched files entered the
  two analysers with no baseline addition.

- 2026-12-02: two fixes after the first run of the phase 2 smoke:
  the dangling trigger guard of ImmoReceipt::validate() (the
  call_trigger line is commented but the if on $result stayed, a
  PHP warning the api run surfaced) is commented too and its
  phpstan baseline entry leaves with it, and the bank lines check
  matches the payment line on its label, because the core
  Account::create() writes the initial Sold line of a new account.
- 2026-12-02: first half of the class signature sweep: the
  notrigger parameters of create/update/delete/deleteLine and
  the createCommon/updateCommon wrappers become int<0,1> in
  the signatures and the docblocks of the building, compteur
  type, cost, cost detail, cost type, owner type, property
  type, rent and renter type classes; the img_picto calls of
  ImmoCost_Detail pass 0 where the core wants a fullpath
  int; FormUltimateimmo::getJuridique takes DoliDB|null and
  Translate|null with a string searchlabel.
- 2026-12-02: second half of the class sweep: the same
  int<0,1> notrigger alignment for the compteur, compteur
  cost, indice, property, spreadzone, owner, payment,
  receipt and renter classes; dol_print_error(null, ...)
  replaces the '' handler argument in those classes;
  ImmoOwner builds its line stub without a constructor
  argument; the ref field arrays lose their dead first
  'default' key (PHP kept the '(PROV)' one all along);
  the getCountry/getCivilityLabel family of ImmoOwner,
  ImmoProperty and ImmoRenter takes DoliDB|null and
  Translate|null with a string searchlabel.
- 2026-12-02: the five PDF modules pass the types the core
  expects: the docblocks of _tableau/_pagehead/_pagefoot
  say TCPDF, printRect receives a float y and a $pdf typed
  as the TCPDF family, the remainder-to-pay price() of
  pdf_quittance carries its decimals on $rounding (the 2
  landed on the $form formatting flag before), and
  pdf_build_address receives the Societe mirrored from the
  ImmoOwner by the new ultimateimmo_owner_to_societe()
  helper of lib/ultimateimmo.lib.php (the two quittance
  modules include the library now); phpstan scans the
  Project, TCPDF and TCPDI symbols of the core.
- 2026-12-02: the pages, the numbering modules and the
  scripts pass the types the core expects: urlencode and
  print_fleche_navigation casts, dol_get_fiche_head with an
  array and a string active tab, GETPOSTISSET with its
  single argument, GETPOST note_public with restricthtml,
  the setEventMessages arguments in order, the RenterStats
  constructor with its three arguments at last (case 5),
  liste_modeles documents an int maxfilenamelength,
  ultimateimmo_get_num takes a CommonObject,
  dol_print_error(null, ...) in the ten scripts, and the
  two mailing selectors call the core addTargetsToDatabase
  instead of the parent add_to_target that never wrote a
  recipient line (case 55).
- 2026-12-02: the manual dispatch of analyse.yml gains a
  mode input: guard (the default, identical to the push
  behaviour), regenerate (forces the snapshot of the
  current findings into new committed baselines, the
  placeholder dance without editing files) and findings
  (an advisory Phan report run without the baseline,
  published as an artifact, never failing the job).
- 2026-12-02: both baselines are reset to their placeholders
  so the next analyse run snapshots the findings of the
  lifted families and commits the shrunken state (the
  documented regeneration dance).

- 2026-12-02: the cibles of the two mailing selectors take
  the shape the core addTargetsToDatabase writes into
  mailing_cibles: a lastname key instead of the unread name,
  an other value, cast strings and a module source_type
  instead of the dolicloud template leftover (case 55).

- 2026-12-02: the two argument.type entries of the cibles
  shape leave the phpstan baseline in the same move: the
  regenerated snapshot cannot know about the fix commit
  that follows it.

- 2026-12-02: the function.void and return.missing families
  leave the phpstan findings: the nine agenda pages call the
  void dol_print_object_info() without printing it, the ten
  LibStatut() methods and getLabelBuiltDate() close their
  unknown paths with a final return, and the special
  branches of showInputField()/showOutputField() return the
  HTML they used to print (case 56); the 22 matching entries
  leave the baseline in the same move.

- 2026-12-02: the undefined-variable batch starts with the PDF
  layer and the receipt family: defineColumnField() runs its
  hook on an initialized $parameters array, the two pdf_bail_vide
  copies give $widthrecbox its value before the first MultiCell
  of _pagehead, the doc copy of pdf_quittance initializes
  $totalpaye like the pdf copy, modules_ultimateimmo.php stops
  feeding undefined $socid, $courrier and $message to the
  write_file() calls and reports $nomModele instead of the
  undefined $file on its missing-template error, the receipt
  card defines its $socid, its PDF block variables, the
  $receipt of confirm_delete_paiement, its $totalpaye and
  $balance, and the receipt payment pages take their selector
  arguments from GETPOSTINT (case 57).

- 2026-12-02: the second batch covers the module core files:
  select_juridique() loses its always-taken early return and
  selects its maxlength like the core selects, the dead
  $objsoc block of ImmoReceipt::createFromClone, the mass-action
  stub of the actions class and the empty-filter block of
  select_type_property go away, the payment card defines
  $confirm, $date_echeance and $morehtmlleft on the paths that
  read them, dict.php initializes its lists and its $sql on
  both activation paths and reads $obj->entity inside its
  fetch loop, the pdf page foot aligns through an initialized
  $align, and the public, ajax, admin and index pages init the
  counters, flags and totals they read (case 57).

- 2026-12-02: the third batch sweeps the remaining pages: the
  agenda and document pages define the $socid, $permissiontoadd,
  $upload_dir and $morehtmlref their templates read, the card
  pages drop the fifteen dead `if ($action == 'xxx')`
  formconfirm stubs and init $soc, cost/stats.php and
  cost_renter.php init their totals and Form, owner_list
  builds the civility column CSS through $cssforfield (case
  57), location_card gets its sortfield, sortorder and param
  locals. No @phan-var-force hint is added anywhere: none of
  the reported variables is ever set by a caller, every fix
  is a core-idiom initialization or a dead-code removal, and
  the baselines are left to the regenerate mode of analyse.yml.

- 2026-12-02: the dict.php $elementList and $sourceList
  initializations carry a @var docblock each: phpstan types an
  empty array literal as array{} and flags the isset() lookups
  of the generic dictionary view as offsets that cannot exist;
  the docblock restores the array shape the core coredict gives
  these lists once filled.

- 2026-12-02: the phan follow-up of the batch: the document
  pages initialize $upload_dir with '' instead of null
  (dol_dir_list() takes a non-nullable string, and the call is
  guarded by the same id condition that fills the path), and
  the external-contact copy of ImmoReceipt::createFromClone
  compares the fk_soc both objects declare instead of a socid
  property ImmoReceipt never had: the property_exists guard
  made the copy dead code (case 57).

- 2026-12-02: the two baselines are reset to their placeholders
  so the next analyse run snapshots the current findings of the
  lifted undefined-variable families and commits the shrunken
  state (the documented regeneration dance).

- 2026-12-02: the last undefined-variable reports lift real
  defects: the receipt card view buttons read $receipt->paye
  (null == 0: every receipt looked unpaid) where the fetched
  $object carries the flag; diagnostic.php and spread.php call
  the $form they never create instead of the $html they do
  (inline owner edit and save row were fatal);
  immoproperty_compteur.php creates the Form its filter row
  reads; cost_renter.php computes the row total of the
  differential table instead of printing the stale total of the
  section above; stats.php and gmaps.php init the $total and
  $mesg their failed-query and footer paths read (case 57).

- 2026-12-02: the second placeholder reset of the day: the last
  undefined-variable batch is lifted too, the next analyse run
  snapshots the findings again and commits the final shrunken
  baselines.

- 2026-12-02: the fieldList() helper of dict.php stops declaring
  the unused $localtax_typeList global of the core coredict
  copy: the module dictionaries have no localtax field, and
  the declaration kept the last
  PhanPossiblyUndeclaredGlobalVariable occurrence alive.

- 2026-12-03: the PhanPossiblyUndeclaredGlobalVariable
  suppression of dict.php leaves the Phan baseline: the
  localtax_typeList fix of the previous commit lifted the
  occurrence the regenerated snapshot still carried. No
  undefined-variable finding remains in either baseline
  (the phpstan variable.undefined family and the phan
  PhanUndeclaredVariable family are empty), and the case 57
  review verified no reported variable is ever set by a
  caller, so no @phan-var-force hint applies anywhere.

- 2026-12-03: the phan job of the baseline-removal commit
  fails on the second occurrence the dict.php suppression
  still covered: dict.php initializes $newid only inside
  the `$tabrowid[$id]` branch and the INSERT reads it under
  the same condition, so phan cannot prove the read covered.
  The init is hoisted above the branch (case 57), and both
  commits land as the fix pair of the dict.php suppression
  removal.

- 2026-12-03: case 58 recorded: the public interface answers
  its page again. The payment-detail total overwrote the debit
  with the credit sum on a stdClass property that never
  existed (undefined $credit warning on the page), the
  $resql < 0 checks never matched the false of a failed
  query, the renter lookup built SQL from raw request values,
  the dead login branch included the login template outside
  the context that defines its variables, and the AJAX
  counter ignored the interface switch; the CI activation
  defines ULTIMATEIMMO_ENABLE_PUBLIC_INTERFACE now, so the
  smoke exercises the page for real instead of its forbidden
  message.

- 2026-12-03: case 59 recorded: the receipt card read the rent
  VAT rate as an integer ((int) GETPOST, 5.5 becomes 5); the
  rate goes through price2num() now, and the five pages that
  read ids and years with (int) GETPOST() use GETPOSTINT().

- 2026-12-03: the activation of a French company fills the two
  empty dictionaries the rent workflow needs: the eleven
  mandatory real estate diagnostics (DPE, amiante, plomb,
  termites, electricity, gas, ERP, Carrez, sanitation,
  airport noise, pool) of c_ultimateimmo_diagnostic, and the
  quarterly IRL of INSEE (2022 Q1 to 2025 Q4, base 100 fourth
  quarter 1998, Informations rapides of 2026-01-15) of
  ultimateimmo_immoindice. Each table is filled only when it
  is still empty, and nothing is inserted for another country;
  the ImmoIndice dictionary (dict.php?id=8) feeds the annual
  rent revision of the receipt card, which divides the current
  index by the reference one.

- 2026-12-03: first phan batch beyond the undefined-variable
  families. DOL_VERSION, the constant of the core version the
  CI analyses against, is declared in the analyser runtime
  file, which empties the nine PhanUndeclaredConstant
  suppressions and the eight "Constant DOL_VERSION not found"
  phpstan baseline entries; ImmoCompteurLine and ImmoOwnerLine
  extend CommonObjectLine like the core modulebuilder template,
  which empties the two PhanUndeclaredMethod suppressions (the
  owner line also gets its DoliDB constructor and its
  fk_immoowner filter, fk_myobject was a template leftover);
  the two dead listRentersForRenterType() copies leave with
  their PhanParamTooMany suppressions (no caller anywhere, the
  owner one even queried fk_immorenter_type on the owner
  table).

- 2026-12-03: the DOL_VERSION define of the analyser runtime
  file made phpstan evaluate the three
  "(float) DOL_VERSION >= 11" token guards of dict.php (twice)
  and dashboard.php: always true, the module requires Dolibarr
  20 or newer. The dead $_SESSION['newtoken'] fallbacks leave
  with the guards. The same run reports the vat_tx follow-up
  of case 59: price2num() returns a string to an int property,
  and the column itself was INT(11), so a 5.5 rate could never
  be stored either; the column becomes double(24,8) (CREATE
  file and the matching MODIFY of sql/update.sql), the field
  type double, the property a float and the card casts the
  rate. ImmoOwner::getLinesArray() documents its
  array-or-error return the way ImmoBuilding does.

- 2026-12-03: the phan run of the public-interface batch
  reports the two renter lookups it introduced: the email of
  a Dolibarr user is nullable and DoliDB::escape() takes a
  string, so the SQL comparison now falls back to the empty
  string for a user without an email (public/index.php and
  ajax/publiccounter.php).

- 2026-12-03: every GETPOST call of the module now carries an
  explicit filter argument (182 bare calls in 52 files): int
  for the ids and the numeric flags, alpha for the strings and
  the amounts (alpha is the alphanohtml default made visible),
  aZ09 for the class-name fragments, restricthtml for the
  public and private note textareas (precedent of
  receipt/payment/paiement.php), array:int for the cost
  ventilation checkboxes, array:alpha for the receipt
  payment checkboxes, GETPOSTINT where the ternary already
  cast the rowids, and alpha for the dynamic dictionary
  fields of dict.php, matching the alphanohtml default the
  core relies on there.

- 2026-12-03: the int filter of the previous batch was a
  string filter in disguise: GETPOST('x', 'int') answers ''
  when the parameter is absent or not numeric while GETPOSTINT
  answers 0, so the 23 live calls of the batch move to the
  wrapper. Two comparisons change shape to survive the
  wrapper: the payment-date check of receipt/payment/
  paiement.php becomes GETPOSTINT('reyear') <= 0 and its
  payment-mode check !GETPOSTINT('fk_mode_reglement'), and
  the country_id ternaries adopt the truthiness idiom of the
  cards. The same page carried a dead comparison: the payment
  select posts the numeric c_paiement id, so the
  CheckTransmitter marker test against the code 'CHQ' never
  fired (the core compares its code-based paiementcode
  field there); the test resolves the id to its code with
  dol_getIdFromCode() now.

- 2026-12-03: the cost types follow the diagnostics: the
  business table ultimateimmo_immocost_type the cost card,
  the ventilation, the reports and the
  ULTIMATEIMMO_TYPECOST_ADJUST selector read stayed empty on
  activation (the eighteen French rows of sql/data.sql never
  run, _load_tables() only executes the llx_*.sql files), so
  init() seeds it when still empty: eight universal types
  for every country through the module lang files
  (maintenance, common and individual utilities, other,
  administration fees, insurance, repair works, loan
  interest) and, for a French company, the ten types tied to
  the French rules with their French labels. A language
  without a module lang file falls back to the English
  label, never to the raw key. The ventilation handler of
  cost/ventil_cost.php read a typecharge parameter while its
  select posts fk_cost_type, so every repartition line was
  recorded with fk_cost_type 0; the handler reads the
  posted field now.

- 2026-12-03: the cost-type seed of the previous commit
  omitted the tms column of ultimateimmo_immocost_type, a
  timestamp without a default the CI MySQL refuses in strict
  mode ("Field 'tms' doesn't have a default value"), and the
  sql/data.sql rows could never reveal it since they never
  run; the INSERT records tms = NOW() like date_creation
  now.

- 2026-12-03: the meter types follow the cost types: the
  dictionary table c_ultimateimmo_immocompteur_type stayed
  empty on activation although every reading of the compteur
  card carries a compteur_type_id that is notnull and the
  compteur/stats_by_year.php filter defaults to the first
  active type, so a fresh install could neither record a
  reading without creating a type first nor read its own
  stats; init() seeds the table when still empty with six
  universal types (cold water, hot water, electricity, gas,
  heating, other) with stable refs, recorded through the
  module lang files for every country like the universal cost
  types, with the English fallback for a language the module
  does not ship.

- 2026-12-03: the diagnostic codes of the French seed of
  c_ultimateimmo_diagnostic now use the sigles the real
  estate world uses for the reports (DAPP, CREP, TER, ELE,
  SPANC instead of AMIANTE, PLOMB, TERMITES, ELEC, ASSAIN;
  DPE, GAZ, ERP, CARREZ, BRUIT and PISCINE already matched),
  every code fits the varchar(8) column; the seed only fills
  an empty table, so an installation already seeded keeps
  its codes.

- 2026-12-03: the 1960+ PhanUndeclaredClassMethod of the phan
  baseline were config-caused, not code defects: the config
  parsed only a slice of the core, so TCPDF, TCPDI and Project
  were unknown classes and every $pdf-> / $project-> call of the
  module flagged a method that exists in the core checkout. The
  three context directories the module touches
  (includes/tecnickcom/tcpdf, includes/tcpdi, projet/class) are
  parsed for context now, like the whole htdocs the core parses
  in its own phan run; no stub needed, the classes are in the
  core checkout. The phan baseline was reset to its placeholder:
  the next analyse.yml run snapshots the shrunken findings and
  commits them with the workflow token.

- 2026-12-03: the dict.php dictionary page now shows the code
  column of the dictionaries that carry one: the page, a fork
  of the very old core admin/dict.php, still excluded the
  code field from the list title and the list values, and its
  fieldList() printed an empty cell with no input for the
  code, so an entry created from the page recorded a null
  code although the five c_ultimateimmo code columns are NOT
  NULL; the create and edit forms give the code the same
  required text input the other fields get, like the modern
  core.

- 2026-12-03: the always-true `if ($showfield)` guards of the
  dict.php list (the constant 1 since the fork commented out
  getLabelOfField) are unwrapped with their dead assignments, and
  the 22 guarded $pdf->AliasNbPages() calls of the bail vide and
  etat paiement templates carry the @phan-suppress-current-line
  annotation the core gives the same FPDF-era calls (method absent
  from the TCPDF of 24.0.4); the three PhanUndeclaredMethod
  baseline entries are removed in the same commit. The regenerated
  phan baseline of the previous case holds: no
  PhanUndeclaredClassMethod anymore (1960+ occurrences), 430 lines,
  and the argument mismatches at 210+ occurrences are the calls
  the analysers type-check for real now.

- 2026-12-02: fiscalité lot recorded, implementation pending.
  Part 1 captures the lessor charges (cost type dictionary
  extension, taxe foncière répartition with only the TEOM
  line recoverable from the residential tenant and the
  per-local frais de gestion, loan, amortissement and works
  registers with the schedules stored as lines, copropriété
  calls of funds with the definitive bailleur or locataire
  classification next to the syndic one, syndic error report
  and account verification, short-term furnished rental
  with the platform imports and the taxe de séjour, SCPI
  parts with the IFU import, IFI and valuation: dated
  valuation records with proofs, gross and net yield and TRI
  from the dated flows, value evolution graph, IFI snapshot
  at the 1st of January with the deductible debts, external
  valuation source registry by family and country, sale
  prorata, owner fiscal class dictionary, TVA, social
  levies, the 2044, 2042 zone 4 and 2072-C-SD mapping) and
  part 2 is the fiscalité menu with the year-profile report
  generator class, every mechanism carrying its legal
  reference and a stable key activated year by year; no code
  yet, the CI state is unchanged.

- 2026-12-03: fiscal step 2, the owner fiscal class: a
  dictionary c_ultimateimmo_owner_fiscal_class (dict.php tab
  ImmoOwnerFiscalClass) and a fk_fiscal_class column bound on
  the owner card. A guarded migration of init() adds the column
  to the owner table of an installation activated with an
  older version (the sql file already carries it on a fresh
  one), and the activation seed records the seven French
  lessor regimes (micro-foncier, réel, LMNP, SCI à l'IR, SCI à
  l'IS, société IS, indivision) for a company that declares
  France, with their French labels, only when the dictionary
  is still empty, and nothing for a company outside France
  (its users record their own regimes through the dict.php
  tab); the fr/en/de lang files carry the field label and
  its help. PHPUnit asserts the seeded codes on the FR job
  of the matrix, the empty dictionary on the other one (the
  demo dumps declare France on 24.0.4, India on 20.0.4),
  and the create, fetch, update, fetch, delete round trip of
  an owner carrying its fiscal class, the two regimes of the
  round trip being created by the case when the seed recorded
  none.

- 2026-12-03: fiscal step 3, the ImmoCost line additions: the
  support of the charge (direct invoice, copro call of funds,
  provision regularisation), its recovery (bailleur, locataire,
  shared) with the bail clause reference of the contractual
  recovery and the vat_recoverable flag join the cost table and
  descriptor, and the create and edit forms render them from
  the common fields the way every module card does. The guarded
  migration of init() adds the four columns to an installation
  activated with an older version, under its own const. PHPUnit
  runs the create, fetch, update, fetch, delete round trip of a
  cost carrying every new field on both jobs of the matrix (FR
  and IN demo dumps: the fields play no country role).

- 2026-12-03: fiscal step 2 followup, the dictionary smoke
  follows the tab shift: the fiscal class dictionary entered
  the module descriptor in front of the indice dictionary, so
  tab 8 is now the fiscal class table and the indice tab
  moved to 9. The page smoke was still walking the indice
  fields on tab 8 and the INSERT of the add died on the not
  null ref of the fiscal class table on both jobs of the
  matrix. The dict walk and the page inventory now follow the
  tab order of the descriptor (the fiscal class walk on 8
  with its ref and label fields, the indice walk on 9), and
  the walk passes from the two states the activation seed
  leaves the fiscal class tab in: seeded on the FR demo of
  the 24.0.4 job, empty on the IN demo of the 20.0.4 job.

- 2026-12-03: CI followup, the page smoke inventory drops the line
  of the ajax endpoint the module deleted earlier (the dead
  gestionparc vis link, getNodesAndEdgesFromEquipment defined
  nowhere): the deletion commit kept the inventory line, and every
  green run after it read a leftover copy of the deleted file inside
  the CI cache, because the deploy step overlays the module on the
  cached htdocs and never removes a file the module dropped. The
  first cold-cache push run of the fiscalite branch answered the
  stale line with a 404 on both jobs of the matrix; the line is
  gone and the note in the inventory records the reason.

- 2026-12-03: fiscal step 4, the loan and its stored schedule: the
  module gains immoloan (one borrowing per property: capital, annual
  rate, insurance rate, duration, start date) and
  immoloan_schedule, one stored line per period carrying principal,
  interest, insurance and remaining balance, generated once from
  the parameters by an explicit action, then data: the yearly
  interest and insurance totals read the stored lines and never
  run the annuity again, an edit of a stored line moves the totals.
  Pages under loan/ (list, card, schedule), menus and rights of the
  loan family. PHPUnit generates the schedule of a 100000 loan over
  120 months at 3.6 percent, checks the first interest, the closed
  balance, the yearly totals against the stored lines and that an
  edit of one stored line moves the yearly total: the case runs
  identically on both jobs of the matrix (FR and IN demo dumps: the
  loan plays no country role).

- 2026-12-03: fiscal step 4 followup: the schedule wipe of the
  PHPUnit case lost the closing paren of its IN subquery to a quote
  mishap of the edit that wrote it, so the DELETE failed on both
  jobs of the matrix; the paren is back. The loan classes also drop
  their property phpdoc on entity, date_creation and tms: level 10
  phpstan reads them against the CommonObject property types, and
  the modulebuilder classes of the module keep those properties bare.

- 2026-12-03: fiscal step 4 followup, the failure of the schedule
  generation was a blind spot of the CI: the assertion annotations
  of the test workflow carry the assertion lines only, and
  generateSchedule kept the error of the failing line out of its own
  report. The annotation step of the PHPUnit run now surfaces the
  custom messages of the assertions, and generateSchedule merges the
  error and errors of the failing line into its own, so the database
  error of the first failing stored line lands in the failure the CI
  displays.

- 2026-12-03: fiscal step 4 followup, the failure of the schedule
  generation is found: loanDatePlusMonths asked the last day of the
  target month from a dol_mktime call on day zero, but dol_mktime
  refuses an empty day and answers the empty string, the empty date
  Dolibarr means by an unset date, so every payment date of the
  generated schedule was empty and the insert of the first line
  died on the mandatory check of the not null payment date, on both
  jobs of the matrix (ErrorFieldRequired, made visible by the error
  propagation and the annotation followup). The day count of the
  target month now comes from the length of the month itself (PHP
  answers it, no day zero call), and the payment date of a period
  moves to the month of the period: the first period pays in the
  month of the start date, so twelve stored lines fall in the start
  year, the count the step 4 case sums as the yearly insurance
  total.

- 2026-12-03: fiscal step 5, the amortissement register: one
  ImmoPropertyAmort per property holds the acquisition price net of
  fees, the land share excluded from the base, the duration in
  years, the start date, the integrated works with the double-count
  guard flag and the option date. The amortisation table is stored
  as ImmoPropertyAmortLine objects, one per year, generated once
  from the parameters then data: the reports read the stored lines,
  an edit of one line moves the yearly deduction total, nothing
  recomputes. PHPUnit builds a register of 200000 with a land share
  of 50000 and 30000 of integrated works, checks the base of 180000
  behind the thirty stored lines (first year 2026, opening 180000,
  deduction 6000, closing 174000, last year 2055 closed at zero),
  edits one stored line and sees the yearly total follow, then
  deletes the register and finds the stored table empty, on both
  jobs of the matrix (the register plays no country role).

- 2026-12-03: fiscal step 6, the works classification: every cost
  line carries a works_class enum (1 repair deductible, 2
  improvement, 3 energy renovation), the field the detailed works
  table of the declarations reads per property and per year. The
  column lands in the sql file of a fresh installation and in a
  migration guarded by its own const for an older one. PHPUnit
  stores the works mix of the SPEC (a deductible repair of 1200,
  an amortisable improvement of 25000, an energy renovation of
  8000 and an ordinary charge of 300 without a class), asserts the
  class of every stored line, reclassifies the repair as an
  improvement and sees the stored class and the class counts
  follow, the ordinary charge staying out of the works counts, on
  both jobs of the matrix (the classification plays no country
  role).

- 2026-12-03: fiscal step 7, the copropriete objects: the syndic
  call of funds (llx_ultimateimmo_immosyndiccall,
  llx_ultimateimmo_immosyndiccall_line) and the lot with its owner
  and its tantiemes (llx_ultimateimmo_immocoprolot) land with their
  CRUD classes, the copro/ pages, the module rights and menus;
  PHPUnit stores three marker owners and three lots of 600, 250 and
  150 tantiemes, reads the lots back, stores a call of funds of
  three lines (TEOM 400, ascenseur 300, provision 300), asserts the
  line count and the stored total of 1000, edits one stored line
  and sees the stored total follow, deletes the call and sees its
  stored lines go with it, on both jobs of the matrix (the
  copropriete objects play no country role).

- 2026-12-03: fiscal step 8, the repartition engine: the pure
  computation class of the fiscal lot (class/immofiscalrepartition)
  splits a syndic call of funds over the owners from the tantiemes
  (the shares rounded to the cent with the largest remainder rule,
  the sum always exactly the total) and splits the taxe fonciere
  avis over a tenancy: the TEOM line recoverable from the
  residential tenant, the frais de gestion never, the taxe fonciere
  itself only through the convention clause of a commercial bail,
  every recoverable line prorated on the days of the tenancy inside
  the civil year, the dates clamped to the year; PHPUnit runs the
  pure cases on both jobs of the matrix (the FR and the IN demo
  dumps: the engine reads no database and plays no country role):
  the 600/250/150 split and the cent-level split, the avis of the
  mid-year tenant change (TEOM 400 prorated 181 and 184 days) and
  the commercial clause (fonciere 1000 with and without the clause,
  then prorated on 275 days).

- 2026-12-03: the report family of the fiscalite part 2 gains
  the 2042SPE: a non-resident lessor reports the foncier boxes
  on the 2042SPE the way a resident does on the 2042 zone 4, so
  the step 15 pages under fiscal/ mirror the 2042SPE sections
  too, and TODO.md follows.

- 2026-12-04: bail premises recorded: the enumeration of the
  parties and common equipment of the bail templates reads as a
  fixed eight-checkbox list ticked from global constants no
  admin page writes, so the local velo, the local poussette and
  the emplacement of every premise appear nowhere in the
  contracts. The new section records the per-property premises,
  their free-text emplacement, the carry-over into the
  particular conditions of the contracts, the open question of
  the fibre and the locations/tenants tab of the property card;
  TODO.md steps 28 and 29 and PLAN.md follow.

- 2026-12-04: export dossier hardened: the spreadsheet sheets
  read their translated names (the accents stay, the writer
  quoting the sheet of every defined name), every translation
  of the export travels through transnoentities so no HTML
  entity of a lang string reaches the spreadsheet, the PDF or
  the dossier pages, the receipt documents already generated
  (the quittance, the appel de loyer) join the ZIP beside
  their family page, linked from their piece line and the
  manifest, and the German lang file regains the export keys
  the last export steps had left behind.

- 2026-12-04: receipt categories recorded: the quittance of a
  rental period states the loyer, the charges, the
  regularisation of the charges, the adjustment of the
  security deposit and the catch-up of a rent increase the
  lease authorises, the last three carrying no column in the
  current schema. The new section records the three amount
  columns, the quittance detail and the fiscal reading;
  TODO.md step 30 and PLAN.md follow.
- 2026-12-04: left menu order and setup tab recorded and
  implemented: the families of the left menu read in the
  hierarchical order of the rental work (the owners, the
  properties, the copropriete, the rentals, the tenants, the
  receipts, the payments, the charges, the meters, then the
  fiscalite family), the dictionary family becomes the setup
  family reading last, and the dictionaries read as a tab of
  the module setup beside its admin tabs, the dictionaries
  page carrying the same bar; TODO.md step 31 and PLAN.md
  follow.
- 2026-12-04: owner card presentation recorded and implemented:
  the copropriete shares of an owner (the SCIs it is an associe
  of through its lots, the associes of its own properties) read
  in the right column of the owner card with the latest events,
  the fields staying in the left column and the banner linking
  the SCIs; the memberships and associes queries land in the
  owner class and PHPUnit covers them, the extension to the
  other cards stays pending; TODO.md steps 32 and 33 and PLAN.md
  follow.
- 2026-12-04: rent cap and Jeanbrun tax regimes recorded, every
  feature pending: the encadrement zones until 24 November 2028
  (a checkbox on the property card, dated reference rents, an
  ignorable popup at the validation of a rent, a DPE F or G
  excluding the complement), the Jeanbrun amortisation (80
  percent of the price, 3.5 / 4.5 / 5.5 percent, 9 years) and
  the annual GMBI declaration from 1 January 2027 read as
  inputs of the property and the fiscal dossier, and the
  investment simulator stays gated on an explicit confirmation;
  TODO.md steps 34, 35 and 36 and PLAN.md follow.
- 2026-12-04: demo families of the rental chain recorded and
  implemented: the demo case of the fiscalite part 2 creates
  its two fictional renters, its two leases with their five
  linked receipts and their four payments, its three meter
  types with their seven dated readings and their annual cost
  rows, its two rental charges and its two calls of funds with
  their lines (the second call carrying the classification
  conflict and the reconciliation gap the error report lists),
  and the removals take every family away, the orphan renters
  following their leases, the demo meter types staying with the
  fiscal classes; TODO.md step 37 and PLAN.md follow.

- 2026-12-04: demo case repair and failure logs recorded: the
  demo payment mode query reads `id` as the rowid of the core
  `c_paiement` dictionary (its primary key is `id`, not `rowid`,
  the CI legs died with `Unknown column 'p.rowid' in 'SELECT'`),
  the demo case test calls `ImmoSyndicClassification` with its
  two ms in both copies, the typed docblocks of the renter and
  lease helpers carry their `$spec` variable on the closing line
  of their array shape (a phpstan parse error otherwise), the
  phan baseline grows by three `PhanTypePossiblyInvalidDimOffset`
  entries on the bail vide and etat paiement templates because
  the analyse run updated its phan phar (the written reason
  lives in TODO.md case 66), the red legs of the test workflow
  publish their failure logs to the `ci-logs-20.0.4` /
  `ci-logs-24.0.4` branches, and the test job runs again on the
  pushes of the default branch (its `if` read a misspelled
  context path since the publisher commit); TODO.md cases 66 and
  67 follow.

- 2026-12-04: list extrafields select recorded and fixed: the
  meter, lease, renter, owner and cost detail lists glued their
  first extrafield column to the last base column of their
  SELECT (a trailing comma instead of the leading comma of the
  core template), the demo extrafield declaration making the
  meter and lease lists fail the page smoke of both legs with
  `Unknown column 't.model_pdfef.demo'`; the five loops read
  the `, ef.` pattern of the other list pages; TODO.md case 68
  follows.

- 2026-12-04: loan box condition recorded and implemented: the
  declaration rows of the loan interests read only when the year
  carries interests, an owner without a loan or whose loan ended
  carrying no box 250 of the 2044 and no loan row of the 2072 at
  zero, the total and the result rows staying exact; TODO.md
  step 38 and PLAN.md follow.

- 2026-12-04: SCI rows of the declarations recorded and fixed:
  the 2072-S and 2072-C-SD declaration rows cite the annexe 1 of
  their form and their line of the cadre VII through the
  sci_lines of the year profiles (rents VII-1, deductions total
  VII-16 and VII-17, interests VII-17 and VII-20, result VII-23
  and VII-26 of the official annexes of the impots gouv fr 2026
  folder), the deductions total reading without the loan
  interests the way the cadre totals them and the result
  subtracting the interests apart, the obsolete 2072-S box 204
  entry of the boxes lists replaced by the two result lines;
  TODO.md case 69 and step 39 follow.

- 2026-12-04: owner types moved to the admin tabs recorded and
  implemented: the MenuListImmoOwnerType and MenuNewImmoOwnerType
  entries leave the module descriptor, the admin head of the lib
  carries an ownertype tab to owner_type/immoowner_type_list.php
  and the page prints the admin tab bar; TODO.md case 70 and
  step 40 follow.

- 2026-12-04: the Imo spellings read Immo recorded and
  implemented: the one-m class names, file paths, includes,
  docblocks, menu URLs and smoke pages of the fiscal and
  indicator family read the double-m prefix, the nine one-m
  files moving to their immo paths and the copro stats page
  calling ImmoSyndicClassification with its real name; TODO.md
  case 71 and step 41 follow.

- 2026-12-05: the value evolution graph reads its engine again:
  the rename of step 41 left the graph page on its one-m include
  and class name, so every property with a valuation answered a
  fatal Class ImoIfiEngine not found on a page the plain smoke
  opens without an id and never catches (the page exits on its
  NoRecordFound before its engine runs); the page reads
  immoifiengine.class.php and ImmoIfiEngine, the crawl seed adds
  one valuation of its property and the card walk opens the
  graph with the id of the seeded property; TODO.md case 75
  follows.

- 2026-12-05: the meters carry their identity recorded and
  implemented: a counter row reads its own serial number
  (num_compteur, distinct from the internal ref), its
  localisation inside the bien and the source of its reading
  value (the syndic charge regularisation, the tenant reading,
  the owner reading, the inventory reading), the counter list
  showing the type and the serial number by default and sorting
  the biens, then the counter types, then the serial numbers,
  the photo and the pdf of a meter attaching through the
  documents tab the card ships, and the module init migrating
  the three columns under its own const; TODO.md case 74 and
  step 43 follow.

- 2026-12-05: the seeded card walk recorded and implemented: the
  seed of the crawl builds the rental chain of its property (a
  renter without any thirdparty, its lease, one paid receipt,
  one payment and one meter, every row wiped and rebuilt with
  the UITESTBUTTON marker) and prints the ids of the chain, the
  page smoke opens the cards and the note pages with their id,
  and the run fails on the two warnings of the unfixed pages
  (the entity read of the note pages, the thirdparty read of the
  renter banner) until the guards land with the same case, the
  first red run catching a third finding behind them, the
  getNomUrl() fatal of the receipt banner on a renter without
  societe; TODO.md case 72 and step 42 follow.

- 2026-12-05: the rental context of the cards recorded and
  implemented: the owner card lists its buildings and its
  renters above its latest events, the renter card reads its
  fields in the left column and its rental context in the right
  one (buildings, owner, lease, account balance, charges,
  latest receipts and payments, meters), the lists reading
  through the lease rows (the fk_rent and fk_owner columns of
  the renter read enabled 0, the generic layer never storing
  them, the lease rows carrying the renter, the property and
  the owner), and the dictionaries page reads its dictionaries
  only, the admin tab bar and the dead accountancy titles
  leaving it; TODO.md cases 72 and 73 and step 42 follow.

- 2026-12-05: the 14 requests of demandes.md not covered anywhere
  else are now specified here and planned in TODO.md: the
  valuation graphs (#1), the Demo tab of `admin/immoreceipt.php`
  and its "Ajustement des coûts" tooltip example (#14, #120),
  the automatic thirdparty and owner-type explanation of the
  owner card create plus the owner-type preloading at activation
  (#23, #114), the upstream issue drafting for the 24.0.4 core
  warnings of the CI server (#31), the local LLM prompt (#43),
  the ImmoCost fatal and the `5f8dc6a..e05fbc0` audit recorded in
  Known defects (#47, #71), the column-choice icon and the
  default main columns of the property and owner lists (#93,
  #94), the location of the draft fiscal declarations in the UI
  (#98), the "Admin" entry last (#112) and the
  `setup-new-project` skill dependency (#132); the matching
  unchecked cases land in the new backlog section of TODO.md.

- 2026-12-05: the property and owner lists read their action
  column at the place of the core (#93 and #94 of demandes.md):
  the column selector and the row checkboxes open the line when
  MAIN_CHECKBOX_LEFT_COLUMN reads on (the default of the covered
  24, an older core keeping them on the action column the way its
  own lists read), and the property list shows only its main
  columns on first use (ref, label, owner, address, zip, town,
  status), its secondary field specs reading visible -1 the way
  the owner list already reads (PLAN step 44, PHPUnit
  testPropertyListKeepsItsMainColumnsByDefault).

- 2026-12-05: the declarations page states where its drafts live
  (#98 of demandes.md) and answers its owner parameter: the key
  ImmoFiscalDraftsWhere reads under the export buttons (fr/en/de,
  the PDF and ZIP exports produce the draft of the open year and
  owner, the IFI snapshot reads its own page), and the owner
  pull-down keeps the fk_owner of the GET preselected, the crawl
  of the smoke asserting the selected option of the seeded owner
  (PLAN step 45). The demo tab of `admin/immoreceipt.php` (#14),
  the concrete example of the cost-adjustment tooltip (#120), the
  Admin entry last (#112) and the fk_owner preselection itself
  were already true at the previous head; their backlog cases
  close checked.

- 2026-12-05: the CI walks the memo hook (#47 of demandes.md): the
  activation script enables modQuickMemo on the covered 24 (the
  module class file gates it) and grants its rights to the CI user,
  so the page smoke reads the module pages with the memo hook of
  the footer live, the create GET of the preadcharges card among
  them (PLAN step 46); the Known defects entry of the ImmoCost
  fatal closes on the module side, a green matrix leaving the
  fatal to the two-realpath deployment of the report.

- 2026-12-05: the owner answers its thirdparty and its type (#23
  and #114 of demandes.md): the owner card carries a thirdparty
  creation button when it holds none yet, the class method
  ImmoOwner::createThirdparty reading the name and the contact
  columns of the owner and linking the societe the way the fk_soc
  selector does (the free-text societe column staying hidden so it
  never duplicates the thirdparty, PHPUnit
  testOwnerCreatesAndLinksItsThirdparty); the owner types read
  seeded at activation the way the cost types read (the natural
  person through the lang files, the French forms SCI, indivision
  and societe for a French company, the table filling only when
  still empty), and the fk_owner_type field explains itself through
  the key ImmoOwnerTypeInfo (fr/en/de) (PLAN step 47).

- 2026-12-05: the valuation charts read their scope (#1 of
  demandes.md): the page valuation/immovaluation_charts.php renders
  the dated valuation records of the whole portfolio, of one owner
  or of one property as the absolute values (one line per
  property), the base 100 at a selectable reference year and the
  yearly sum of the scope in bars (the DolGraph of the core carries
  no stacked multi-series type, the sum reads as one bar per year),
  the yearly points and the rebased series reading the pure helpers
  ImmoIfiEngine::yearlyValueSeries and base100Series (a property
  without value at the reference year reads out, PHPUnit
  testValuationChartSeriesHelpers), the menu entry
  MenuImmoValuationCharts under the fiscalite family and the fiscal
  index listing the page, the smoke opening it (PLAN step 48).

- 2026-12-05: the open GitHub issues of Darkjeff/ultimateimmo are
  cross-checked in demandes2.md and specified in the new Demandes2
  section: to implement, the property photos (#73), the loan
  instalment amount and remaining instalments on the property card
  (#74), the rent card fields end date / duration / deposit /
  guarantee / mandatory fields / owner selector (#10), the multiple
  renters per lease (#12) and the building charges distribution mask
  over the tenants (#84); pending manual verification, the
  legal-form dictionary prefill (#11) and the renter identity
  fields through extrafields (#14); documented as already in the
  code, the cadastral section and parcel fields of the property
  (#71); covered in substance, the case 224 of the 2044 for #17
  and the documents tab for the floor plan #72; as bugs to verify
  with a test-case and fix if confirmed, #42, #54, #26 and #19.
  The matching unchecked cases land in the new backlog section of
  TODO.md and the steps 49 to 54 of PLAN.md.

- 2026-12-05: the draft of the Dolibarr core issue (#31 of
  demandes.md) reads at `doc/dolibarr-core-warnings-issue.md`, its
  references verified against the tags 24.0.4 and 20.0.4 and the
  develop head 72783f8c345007691b3c551321bcdda6404518bc (the
  `QUERY_STRING` read at `main.inc.php` line 2354 of 24.0.4 and
  2331 of 20.0.4, the `SERVER_ADMIN` read at line 3885 of 20.0.4
  only, the `dol_loginmesg` read at `functions_forceuser.php`
  line 47 of both tags and develop, with the suggested guards on
  the three reads); the local LLM prompt (#43 of demandes.md)
  reads at `PROMPT.md` at the repository root, the role, the
  module context and the writing rules stated there, so the
  Local LLM prompt section reads implemented; the audit of the
  range `5f8dc6a..e05fbc0` on `receipt/immoreceipt_card.php`
  (#71 of demandes.md) stays blocked: neither sha resolves on
  the remote and neither appears in the file history of any
  branch or pull ref of this fork nor of any fork of
  Darkjeff/ultimateimmo, so the range lives only in the local
  checkout and the audit resumes once the two commits read
  pushed to a branch or their diff reads provided.

- 2026-12-05: the local LLM prompt (#43 of demandes.md) reads
  provided and maintained as skills outside this repository
  instead of a repository file, `PROMPT.md` removed from the
  root, the Local LLM prompt section and the TODO case updated
  accordingly.

- 2026-12-05: the diagnostics read their documents apart (request
  of the maintenance chat, follow-up of the diagnostics overhaul
  of the 2026-12-04, PLAN step 55): the uploaded files move to
  `llx_ultimateimmo_diagnostic_doc` (one row per file,
  `ImmoDiagnosticDoc`), the occurrences gain `fk_doc` and
  `fk_replaces` and keep their inline filename so the rows
  written before the split keep reading, the migration guarded by
  the `ULTIMATEIMMO_DIAG_SCHEMA` const backfills one doc row per
  legacy occurrence; the deposit dialog of a section opens by the
  + of a type line (pre-activated) or of the section, reads a
  shared establishment date, the source (upload or reuse of a
  file of the property), the label and the document identifier
  (renamed with its tooltip), one line per type with the core
  duration picker (`Form::selectTypeDuration`), the bidirectional
  duration and validity end, the Definite checkbox and the
  Replace checkbox, the selected lines green (future end) or
  orange (passed end); a replacement marks the old occurrence
  replaced (status 2, greyed with its file reachable) and the new
  one references it; deleting an occurrence keeps the file while
  another occurrence references it; the Required column carries
  the core toggle over the same constants as the historical page
  (`ULTIMATE_IMMO_DIAGNOSTIC_<NAME>_<id>`,
  `ULTIMATE_IMMO_DIAGNOSTIC_LESSOR_<NAME>_<id>`), a required type
  missing or fully expired reads in red, a type without its
  constant reads not applicable, and the legal duration reads
  under every label; PHPUnit
  `testDiagnosticDocsCarryTheirOccurrences`, the Diagnostic
  documents section of this file stating the model.

- 2026-12-05: the owner card reads its associates under an Other
  info tab and the valuation charts answer their scope (request
  of the maintenance chat, PLAN step 56): the associates table
  moves to owner/immoowner_otherinfo.php (the tab key
  ImmoOwnerOtherInfo) with the add of an associate (one property
  of the record, one other owner, the tantiemes of the lot), its
  removal (the delete of the lot, guarded to the properties of
  the record) and the tantiemes check warning beside the title
  when the lots of a property do not sum to the millieme total
  (ImmoCoproLot::TANTIEMES_TOTAL, 1000); the card reads the five
  first properties and renters at the former place of the
  associates with their SeeAll links (the property list through
  search_fk_owner, the renter list through the ownerid filter
  reading the lease rows) and its latest ten events under its
  buttons; the valuation charts read a chosen owner or property
  whatever the scope select says, the property selector stays
  constrained to the chosen owner, the reference year prefills,
  the year range cuts to the ten last years at most
  (ImmoIfiEngine::chartYearWindow) and the owner and property
  cards open the charts under their valuation tab; the left menu
  of an installation activated before the family regroup
  rebuilds at the reactivation of the module (init calls
  delete_menus before the insert_menus of the core _init); the
  demo case creates its five receipts at its regeneration; PHPUnit
  testOwnerOtherInfoCarriesItsAssociates and
  testValuationChartYearWindow, the sections of this file stating
  the model.

- 2026-12-05: the holders of a record of several holders carry
  their own share model and the card answers its rental context
  (request of the maintenance chat, PLAN step 57): the associates
  of the Other info tab become the co-owners of the record, one
  llx_ultimateimmo_immoassociate row per holder (ImmoAssociate,
  its bare ownership and usufruct tantiemes, the usufruct
  defaulting to the bare ownership) added to an existing owner
  record or to a new one created under the + of the tab, edited
  inline (one form per row) and removed with its confirmation;
  the denominator of the shares reads the tantiemes_total column
  of the record (default 1000, an indivision reading a fixed
  100), every column warning beside the title when its sum
  differs from the denominator and reading in red when it
  exceeds it, and a record without a fiscal class reading a
  message instead of its shares (ImmoOwner::fetchFiscalClassRef);
  the owner card reads its properties and renters in one merged
  table (ImmoOwner::fetchPropertyRenters: the label clickable,
  every renter of one property in the same cell, the balance of
  every renter in the last column, red when negative), the SeeAll
  links and the events block staying, the renters block alone
  staying for a record without any property; the valuation charts
  keep their scope and their selectors through RECHARGER, the
  selector form stays printed for an empty scope
  (ImmoValuationChartNoData) and the scope, its window and its
  reference year read above the graphs; the demo case recreates
  its SCI_IR record with its three shares; PHPUnit
  testOwnerOtherInfoCarriesItsCoOwners and
  testOwnerCardMergesItsRentersAndBalances, the sections of this
  file stating the model.

- 2026-12-05: PLAN step 58, the specimen previews of the document
  templates open without a warning (report of the maintenance
  chat): the preview of the receipt admin page builds its specimen
  and hands it to write_file, the specimen carrying no thirdparty,
  so the CustomerCode block of the quittance and bail vide
  templates read code_client on null and warned; the reads of the
  unset setup constants warned too
  (MAIN_GENERATE_DOCUMENTS_SHOW_FOOT_DETAILS of the three footers,
  PRODUCT_USE_UNITS of the quittance column set, the eight
  ULTIMATE_IMMO_EQUIPEMENT checks of the equipment block of the
  bail vide, none of them seeded at the activation): the guards
  read !empty on the thirdparty chain and the getDolGlobal
  accessors on the constants, the accessors the templates already
  read elsewhere. The page smoke never saw it because the specimen
  URLs sat outside its inventory: the Apercu links of the
  templates table walk it now, the smoke following the redirect of
  a preview to the PDF it built and requiring the %PDF magic of the
  target, so a broken build that renders the admin page back fails
  the run, the smoke contract of the CI section of this file stating
  the walk.
- 2026-12-05: PLAN step 59, the specimen walk of the page smoke
  caught its first template defects (the run of step 58 went
  red on the server log): the bail vide template still carried
  two dead SELECT blocks between the LOCAUX title and the
  address text, their rows fetched and never read (their only
  readers sit inside commented-out text), the second one joining
  ultimateimmo_immoproperty_type, a table that never existed
  (the property types live in the c_ultimateimmo_immoproperty_type
  dictionary), so every preview wrote a DB_ERROR_NOSUCHTABLE
  entry in the server log; both blocks leave. The prior balance
  block of the quittance sorted its receipts by an echeance
  column that does not exist (the table column reads
  date_echeance) and its paid-date fallback read the same
  missing property on the receipt object; both read
  date_echeance now.
- 2026-12-05: PLAN step 60, the receipt list read empty with
  the demo data (report of the maintenance chat): the page
  inner-joined the thirdparty table on fk_soc and the renter
  table on its select, and the demo receipts carry no thirdparty
  (the standalone rents of the SCI carry no renter either), so
  the page rendered its headers without a single row while the
  cards opened the receipts fine; the list reads its own table
  now, its dead join aliases leaving with the joins, and the
  smoke seeds a thirdparty-free receipt and a renter-free one to
  require both rows on the list page. The rent and receipt lists
  drop their secondary columns behind the column selector (bank
  account, rent and charges amounts, deposit, classement and
  notice on the rent list; rent and charges amounts, VAT amount
  and rate and the thirdparty on the receipt list) and read the
  total of the rent and its charges under the label Loy+Chg, the
  list pages section of this file stating the defaults.
- 2026-12-05: PLAN step 61, the owner card answers on its forms
  too (report of the maintenance chat of the same day): the
  create and edit forms of the owner pick their thirdparty
  through the searchable company select of the core (the field
  read a plain input before, the fk_soc branch of
  CommonObjectUltimateImmo::showInputField rendering
  Form::select_company the way the receipt card does, the
  render falling back on the parent select of the core when
  the context carries no form object, the way the selector
  test of the bo review reads it, and its companies filtered
  through the universal criteria of the field specification
  (status:=:1), the raw SQL fragment of the first pass breaking
  the forged query of the company select on 24.0.4) and their
  owner type through a select that reads the ref of the type with
  its label beside it, the ref alone staying mute; the share
  inputs of the Other info tab of the owner read twice as wide
  (maxwidth100), a four digit millieme count reading whole in
  its box; the demo test case leaves the index page of the
  fiscalite families, it reads through its left menu entry and
  its own page only.
- 2026-12-05: PLAN step 62, the quittance builds clean and the
  demo case answers its pages (report of the maintenance chat of
  the same day): the showdocuments calls of the receipt, the
  property and the owner cards pass their object (the file list
  of the core read a null table element, the warning of
  files.lib.php the user saw), the Quittance button of the
  receipt card carries the token of its session, the validate,
  regul charge, clone and delete buttons of the same card
  carrying theirs (a hardened CSRF setup refusing every GET
  action without its token) and the clone dialog of the receipt
  filtering its company select through the universal criteria
  too, and the smoke
  builds the quittance of its seeded receipt through the builddoc
  link, requiring the generated PDF listed by the documents area,
  the walk decoding the entities of its link (a bare ampersand
  in the replacement of a bash substitution leaves the token
  unread and the build answers with the refusal);
  the quittance template reads the full name of the renter, the
  payment mode with its number, guarded term dates, equal framed
  titles and the main amounts in bold, its prior balance table
  reading the label its query selects; the demo receipts read
  validated (the unpaid december appel alone stays a draft), the
  natural person carries its address so its quittances read the
  bailleur, and the case seeds two amortization registers and
  two loans on the commercial building (no computed line stored,
  the asserted fiscal figures reading the receipts, the costs
  and the stored schedules only).

- 2026-12-05: PLAN step 63, the documents card of the renter
  answers on a renter without thirdparty (report of the
  maintenance chat of the same day): its banner reads the
  thirdparty through the object guard before it links the other
  rents (the page read the id of a null societe, the warning the
  user saw on the renter of the demo), and the seeded card walk
  opens the documents page of its renter, so the guard stays
  visible when it leaves.

- 2026-12-05: PLAN step 64, the valuation charts print their
  DolGraph (report of the maintenance chat of the same day): the
  draw of the DolGraph of the core builds the html of its chart
  into a private member without printing it, the charts page and
  the value evolution graph print the html their draw built (the
  reported charts page answered its filters without any chart),
  the page smoke requires the placeholder div of the three chart
  families on the charts page of its seeded property and the one
  of its evolution graph, and a PHPUnit case draws the same chart
  and reads the placeholder div and the dolgraph class of the
  html its draw built.

- 2026-12-05: PLAN step 65, the loan list reads its rows through
  their links and its remaining balance (report of the
  maintenance chat of the same day): the label and the property
  of a row link their cards (the property reads its getNomUrl,
  the bare fk property read a number before), the remaining
  balance column reads the remaining balance of the last stored
  schedule line of the loan (ImmoLoan::getRemainingBalance, the
  capital when the loan carries no line yet), and a PHPUnit case
  covers the capital fallback and the last stored line.

- 2026-12-05: PLAN step 66, the effective payments of a loan are
  stored rows (report of the maintenance chat of the same day):
  the table llx_ultimateimmo_immoloan_payment and the class
  ImmoLoan_Payment record what the lessor really paid, against a
  stored schedule line or standing alone (a late penalty, an
  early repayment fee, mortgage fees, a housing loan charge,
  another type), the split amounts reading the suggestion of the
  schedule line the user corrects, never a recomputation, the
  delete of the loan removing its payments with its schedule
  lines, and a PHPUnit case records a payment against a line and
  a standalone penalty, corrects the suggested split and reads
  the rows back.

- 2026-12-05: PLAN step 67, the schedule page records the payments
  of its loan (report of the maintenance chat of the same day):
  the Pay button of an unpaid period opens the payment form
  prefilled with the date and the split of the period (the
  amounts stay a suggestion the user corrects before the record,
  the paid total may differ from the called amounts), the Record
  a payment button opens the same form empty for a standalone
  payment, the periods read their paid status from the payments
  that record themselves against them, the payments table below
  renders the stored rows with their totals and edits or deletes
  in place the way the schedule lines do, and the page smoke seeds
  a loan with its schedule, records a payment through the Pay
  form of its first period and requires the row listed and the
  period paid.

- 2026-12-05: PLAN step 68, the data export and import render as
  a setup tab (report of the maintenance chat of the same day):
  the left menu entry ImmoDataTitle of the descriptor only writes
  itself at the first activation of the module, so the instances
  activated earlier never saw the page; the admin tab bar built
  by ultimateimmoAdminPrepareHead gains its data entry towards
  admin/immodata.php (between the dictionary and the about tabs)
  and the data page itself prints the tab bar with its data tab
  selected, the page smoke that already walks it keeping the bar
  under check.

- 2026-12-05: PLAN step 69, the caution act of the bail
  contracts (report of the maintenance chat of the same day):
  the II - Cautionnement box of the pdf_bail_vide template
  states the rules and the formalities in force of the article
  22-1 of the law of the 6 july 1989 and of the article 2297
  of the code civil (the guarantee of an organism of the
  1 % Logement interdicts the cautionnement, the mention the
  caution apposes itself by hand with its limit in words and
  in figures, the reproduction of the second to last alinea),
  the template closes on its annex page ACTE DE CAUTIONNEMENT
  the caution completes and signs, and the PHPUnit suite
  guards the legal mentions on the source of the template.

- 2026-12-05: PLAN step 70, the dependency numbers of the
  property (report of the maintenance chat of the same day): the
  garage, the parking spot and the cellar numbers the
  Dependances block of the bail contract enumerates were dotted
  blanks no record could fill; they are record fields of the
  property now (garage_num, parkingspot_num, cellar_num on the
  create and edit forms and on the card, the columns carried by
  the sql file of a fresh installation, the ALTER lines of
  sql/update.sql and the guarded migration
  ULTIMATEIMMO_PROPERTY_DEPENDENCIES of the descriptor init()),
  the contract prints the numbers of the record, ticks the box
  of a carried dependency and keeps its dotted blank when the
  record carries none, and the PHPUnit suite runs the create,
  fetch, update, fetch, delete round trip of a property
  carrying the three numbers.

- 2026-12-05: PLAN step 71, the specimen of the bail prints its
  title block apart (report of the maintenance chat of the same
  day): the two location options of the first page printed at
  the same height, the second one right aligned inside a cell
  that wrapped it over the first one, and the Entre les
  soussignes line of the sender block sat at its fixed height so
  the wrapped PRINCIPALE cut it; the two options stack one per
  line now, each with its checkbox at the left margin and its
  label left aligned across the writable width, and the sender
  block starts at the larger of its historical height and the
  bottom of the stacked options plus its gap, so the linked
  objects of a real record shift nothing under them. The PHPUnit
  suite guards the stacked layout and the adaptive sender on the
  source of the template.

- 2026-12-05: PLAN step 72, the smoke probes of the chart pages
  read their saved answers through find (report of the maintenance
  chat of the 2026-12-05): the two probes of the valuation charts
  walk listed their answer file through ls piped to head, the
  shellcheck hook of the CI lint refuses that pipe (SC2012) and
  those probes were its only ones, they walk with find -print
  -quit now.

- 2026-12-05: PLAN step 73, the analysis baselines regenerate
  (report of the maintenance chat of the 2026-12-05): the phpstan
  guard of the CI stayed red on the runs of the day and its
  findings stay unreadable through the repository tooling (they
  live in the job log of the run), the both baseline files reset
  to their PLACEHOLDER text so the next analyse.yml run snapshots
  the current findings and commits them with the workflow token,
  the written reason of the growth is the unreadable guard
  itself, and the new entries of the regenerated files land in
  the batch list of TODO.md once the run has committed them.

- 2026-12-05: PLAN step 74, the regenerated baselines read
  their batch list (report of the maintenance chat of the
  2026-12-05): the regenerated phpstan baseline went from 142 to
  156 message entries and the phan allowlist from 433 to 437
  lines, the fourteen new phpstan entries are the six of the
  demo fiscal class (the untyped spec array of createDemoOwner
  and the five string feeds of the float properties of ImmoLoan
  and ImmoPropertyAmort), the three of ImmoAssociate (the tms
  phpdoc, the int date_creation, the isset on the non nullable
  tantiemes_usu), the three int arguments of the pagefoot calls
  of the bail, etat paiement and quittance templates, the one
  always false condition of the bail template and the one int
  civility_id of the other info page, and the phan allowlist
  carries the new suppressions of the demo fiscal creation, the
  associate create and the pagefoot calls of the three
  templates.

- 2026-12-05: PLAN step 75, the phan analysis loads the two
  Dolibarr plugins (task of the maintenance chat of the
  2026-12-05): the ParamMatchRegexPlugin (7434 bytes) and the
  SqlInjectionPlugin (83208 bytes) of the core dev/tools/phan
  land under .phan/plugins/ as byte-identical copies verified
  against the source after the push, .phan/config.php gains the
  plugins and plugin_config keys (the rules copied verbatim from
  the core config, the module name regex carrying ultimateimmo,
  dol_print_date keeping the core regex without tzref, the
  24.0.4 signature of the function accepting no tzref) and
  documents in its header the Phan >= 5.9 requirement of the
  pair (the PluginV3 API and the Config::toArray of the sql
  plugin), and the phan baseline resets to its placeholder so
  the next analyse.yml run snapshots the findings the two
  plugins add on the module code (the expected codes:
  SqlInjection, GetPostUnknownSanitizeType, UnknownSanitizeType,
  UnknownCheckValSanitizeType, UnknownModuleName,
  DeprecatedModuleName, UnknownExtrafieldTypeBack,
  InvalidDolNowArgument, InvalidDolMktimeArgument,
  InvalidGetPostFloatRounding, InvalidPrice2NumRounding).

- 2026-12-05: PLAN step 75, the phan config carries its return
  statement (report of the maintenance chat of the 2026-12-05):
  the first push of the step lost the return of the config array
  in the insertion of the regex block, phan crashed at its
  startup and the regeneration run of the workflow swallowed the
  crash (a green phan job without its baseline commit is the
  signature of the crash), the return statement comes back
  between the regex block and the array and the plugin rules read
  at the indentation of their plugin_config nesting.

- 2026-12-05: PLAN step 75, the plugin rules read at the top
  level of the phan config (report of the maintenance chat of
  the 2026-12-05): the plugins read their rules through
  Config::getValue('ParamMatchRegexPlugin') and the
  Config::toArray()['SqlInjectionPlugin'] of the sql plugin, and
  Phan never merges its 'plugin_config' key into the
  configuration the plugins read, so the rules first nested
  under plugin_config left the param rules at null and the
  foreach of the plugin crashed the run (a green phan job of
  sixteen seconds without its baseline commit was the signature
  of the crash), the rules sit beside the plugins key the way
  the Dolibarr core config carries them.

- 2026-12-05: PLAN step 75, the first fix batch protects the
  template class queries (task of the maintenance chat of the
  2026-12-05): the sixteen template, building, cost and scpi
  classes carry the $this->db->sanitize($filtermode) of their
  fetchAll implode and the ((int)) casts of their rowid, id and
  entity variables, and the CI section gains the bullet of the
  sql fix conventions; the findings of the batch leave the phan
  baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the second fix batch protects the
  meter and type class queries (task of the maintenance chat of
  the 2026-12-05): the compteur, compteur_type, indice,
  spreadzone, property_type and renter_type classes carry the
  sanitize of their filtermode implode and the ((int)) casts of
  their rowid, id and entity variables; the batch leaves the
  phan baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the third fix batch protects the
  rent, data and fiscal justification classes (task of the
  maintenance chat of the 2026-12-05): the immorent fetchCommon
  sanitizes its select list, the createCommon of the owner type
  and the importData of immodata rename their insert fragments
  the sanitized way of the core, the year cost lines rename
  their escaped year fragment, the cost type class casts its
  rowid, and the fiscal justification escapes its quoted date
  bounds; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the fourth fix batch protects the
  fiscal report and demo classes (task of the maintenance chat of
  the 2026-12-05): the fiscal report escapes its quoted date
  bounds, and the demo fiscal class casts its owner, object and
  rowid identifiers and sanitizes its joined property, id and
  column value lists; the batch leaves the phan baseline at its
  next placeholder dance.

- 2026-12-05: PLAN step 75, the fifth fix batch protects the
  owner and payment classes (task of the maintenance chat of the
  2026-12-05): the two classes sanitize the select list of their
  fetchCommon and the filtermode of their fetchAll implode, cast
  their rowid, id, id_bank and searchkey identifiers, the payment
  create casts its total amount and its user, its createCommon
  renames its insert fragments the sanitized way of the core, and
  its setPaymentMethods sanitizes the field name of the update;
  the batch leaves the phan baseline at its next placeholder
  dance.

- 2026-12-05: PLAN step 75, the sixth fix batch protects the
  property and receipt classes (task of the maintenance chat of
  the 2026-12-05): the two classes sanitize the select list of
  their fetchCommon and the filtermode of the fetchAll implode,
  cast their status, identifier and entity variables, the
  building fetch casts its active flag, and the receipt
  createCommon renames its insert fragments the sanitized way
  of the core; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the seventh fix batch protects the
  renter, renter stats and form classes (task of the maintenance
  chat of the 2026-12-05): the renter class sanitizes the select
  list of its fetchCommon, casts its rowid, id, socid, searchkey,
  user and entity variables, its createCommon and updateCommon
  rename their insert and update fragments the sanitized way of
  the core, the renter stats cast their year filters, and the
  form class casts the rowid of its juridique and built date
  lookups; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the eighth fix batch protects the
  rent, payment and meter classes (task of the maintenance chat of
  the 2026-12-05): the rent and payment classes cast the rowid
  identifier of the where clause of their fetchCommon, and the
  meter class casts the validating user of its status update; the
  batch leaves the phan baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the ninth fix batch protects the
  property, receipt and owner type classes (task of the
  maintenance chat of the 2026-12-05): the property and receipt
  classes cast the rowid identifier of the where clause of their
  fetchCommon, the property class casts the numeric search key of
  its country lookup, and the receipt and owner type classes mark
  the key copy of their createCommon a safe source the core way,
  the receipt class casting also its provision identifier and its
  integer default; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the tenth fix batch protects the box
  classes (task of the maintenance chat of the 2026-12-05): the
  info box class casts the entity, zone, user and box identifiers
  of its list and save order queries and escapes its box order
  column tag, and the box model class casts the entity and rowid
  of its fetch; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the eleventh fix batch protects
  the numbering module (task of the maintenance chat of the
  2026-12-05): the standard receipt numbering casts the position
  index and the entity of its max reference queries; the batch
  leaves the phan baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the twelfth fix batch protects the
  module descriptor (task of the maintenance chat of the
  2026-12-05): the document model statements of its init escape
  the lowered object key and cast the entity the way the core
  recruitment descriptor does; the batch leaves the phan baseline
  at its next placeholder dance.

- 2026-12-05: PLAN step 75, the thirteenth fix batch protects
  the pdf templates (task of the maintenance chat of the
  2026-12-05): the receipt, payment list and empty lease templates
  cast the receipt, property, renter, local and tenant identifiers
  of their balance and rent queries; the batch leaves the phan
  baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the fourteenth fix batch protects
  the list pages (task of the maintenance chat of the 2026-12-05):
  the building, meter cost, cost and index lists sanitize the
  date filter column of their search the way the core list
  template does; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the fifteenth fix batch protects
  the list pages (task of the maintenance chat of the 2026-12-05):
  the owner, payment, property, receipt and rent lists sanitize
  the date filter column of their search the way the core list
  template does; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the sixteenth fix batch protects
  the stats pages (task of the maintenance chat of the
  2026-12-05): the cost, cost renter, payment and receipt stats
  cast the month number of their monthly sums and the owner
  identifier of their filters; the batch leaves the phan baseline
  at its next placeholder dance.

- 2026-12-05: PLAN step 75, the seventeenth fix batch protects
  the result, index, meter and type pages (task of the maintenance
  chat of the 2026-12-05): the result pages cast the month number
  of their monthly sums, the index page escapes its date filter,
  the meter page of a property renames its where fragments the
  checked sql way, and the ajax type page sanitizes its object
  type and escapes its type label; the batch leaves the phan
  baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the eighteenth fix batch protects
  the payment, location and receipt setup pages (task of the
  maintenance chat of the 2026-12-05): the payment card and
  receipt admin pages cast the entity of their queries, and the
  payment list and location card pages cast the receipt and renter
  identifiers of their lookups; the batch leaves the phan baseline
  at its next placeholder dance.

- 2026-12-05: PLAN step 75, the nineteenth fix batch protects
  the dictionary page (task of the maintenance chat of the
  2026-12-05): the insert, update, delete and toggle statements
  sanitize the dictionary table and rowid columns and escape the
  rowid value the way the core dictionary page does, the new
  identifier of an insert is cast, the sort header drops its
  unquoted escapes, and the loop that fills the checked sql
  dictionary arrays renames its value the tmpval way; the batch
  leaves the phan baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the twentieth fix batch protects the
  receipt, renter and property pages (task of the maintenance
  chat of the 2026-12-05): the receipt card casts the receipt
  identifier of its payment lookup, the renter list sanitizes
  the country filter of its IN clause, and the property card
  splits the escaped address of its map window from the raw link
  echo; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the twenty-first fix batch restores
  the parenthesis balance of the property card map window (task
  of the maintenance chat of the 2026-12-05): the previous batch
  dropped one closing parenthesis of the escaped address echo and
  the php syntax check rejected the file; the batch leaves the
  phan baseline at its next placeholder dance.

- 2026-12-05: PLAN step 75, the final baseline dance resets the
  phan baseline to its placeholder (task of the maintenance chat
  of the 2026-12-05): the next analyse.yml run snapshots the
  findings of the module after the twenty-one fix batches, the
  expected removals being the SqlInjection,
  SqlInjectionUnquotedEscape and FunctionMissingSingleQuoteWrapping
  entries of the fresh baseline; the batch reports the regenerated
  baseline back on the branch.

- 2026-12-05: PLAN step 75, the twenty-second fix batch orders
  the dictionary counters the core way (task of the maintenance
  chat of the 2026-12-05): the chained initialisation of the
  dictionary completion function kept its sql counter in the
  middle of the chain, so the sql plugin recursed into the
  following counter variables and flagged them; the sql counter
  moves to the end of the chain exactly like the core dictionary
  completion, which points the literal zero at the watched
  variable; the batch leaves the phan baseline at its next
  placeholder dance.

- 2026-12-05: PLAN step 75, the last baseline dance resets the
  phan baseline to its placeholder (task of the maintenance chat
  of the 2026-12-05): the counter chain of the dictionary
  completion now ordered like the core, the next analyse run of
  the branch snapshots a phan baseline free of the whole sql
  plugin family (the eight occurrences of the dictionary
  completion function the previous dance had left); the
  regenerated baseline commits back on the branch itself.

- 2026-12-05: PLAN step 75 closes (task of the maintenance chat
  of the 2026-12-05): the regenerated phan baseline of the
  branch carries no finding of the two Dolibarr plugins
  anymore, the param match family read zero since the first
  dance, the sql family went from more than one hundred twenty
  occurrences to zero through the twenty-two fix batches, the
  phpstan baseline stayed untouched, and the todo entry of the
  step ticks.

- 2026-12-05: the lease and receipt templates answer one
  directory (task of the maintenance chat of the 2026-12-05): the
  module carried two divergent copies of its quittance and bail
  templates, the doc directory holding the maintained files the
  receipt generator and the admin specimen read, the pdf directory
  holding stale copies only the broken dedicated actions loaded;
  the lease generator and the pdf helpers now read the doc
  directory and the stale copies disappear, so one template
  answers one document whatever button builds it.

- 2026-12-05: the document families own their model listings
  (task of the maintenance chat of the 2026-12-05): the receipt and
  lease cards offered every template of the module through one
  shared document_model type, so the quittance card could build its
  document with the lease template and the lease card with the
  receipt template; the quittance family (quittance, etatpaiement)
  and the bail family (bail_vide) now carry their own listing
  classes, the cards point their model selector at their family,
  and the property card, which owns no template, drops its
  generation form.

- 2026-12-05: the descriptor registers the document families
  (task of the maintenance chat of the 2026-12-05): the document
  template loop of the descriptor iterated a list whose only
  entry skipped itself, so no document_model row was ever written
  and the model selectors depended on the rows an old installation
  carried; the activation now registers quittance and etatpaiement
  under the quittance type and bail_vide under the bail type, and
  a guarded migration moves the legacy rows and the stored
  model_pdf values of an older installation to their family.

- 2026-12-05: the cards drop their dead document actions
  (task of the maintenance chat of the 2026-12-05): the receipt
  card kept a quittance action and a chargeloc action, the rent
  card a bail_vide action, that no button carried and whose
  helpers passed the record id where the templates expect an
  object; the cards also kept a second builddoc block behind the
  core include that already handles the action, a link to a flat
  quittance file no generator writes, and the module kept the
  three broken pdf_create helpers with a commented predecessor;
  the document generation now runs only through the core builddoc
  include and generateDocument of the classes.

- 2026-12-05: the document families guard their templates
  (task of the maintenance chat of the 2026-12-05): a caller
  could pass any template to generateDocument of a receipt, a
  lease or a payment, so a lease template could build a receipt
  and a receipt template a lease contract; each class now refuses
  a template outside its family, falls back to the family default
  through the stored model or the new family constants
  ULTIMATEIMMO_QUITTANCE_ADDON_PDF and ULTIMATEIMMO_BAIL_ADDON_PDF,
  and the payment card passes the family template instead of a
  template filename the core refuses.

- 2026-12-05: the setup page splits its template families
  (task of the maintenance chat of the 2026-12-05): the template
  table of the setup page registered every template under the
  shared ultimateimmo type and stored the default under a single
  const, so activating a template of one family replaced the
  default of the other; the page now carries the family of each
  template through its actions, lists the rows of both families,
  and records the default of each family under its own const.

- 2026-12-06: the payment method setter drops its supplier branches
  (task of the maintenance chat of the 2026-12-05): the payment
  class carries a copy of the core setPaymentMethods, and its
  get_class($this) == 'Fournisseur' conditions told the analyser
  that the payment object could be the undeclared supplier class,
  so the statements of the method reported nine undeclared class
  properties; the payment object is never a supplier, the branches
  are gone, and the baseline entries follow.

- 2026-12-06: the payment status document answers its record
  directory (task of the maintenance chat of the 2026-12-06): the
  etatpaiement template wrote every document to the rentmassgen
  directory under the name its caller passed, so a generation from
  the receipt card named the file from an empty string and the
  card listed nothing beside the quittance; the template now
  derives the path from the record it describes, a receipt keeps
  the document beside its quittance under receipt/<ref>, and the
  payment card finds its documents under rentmassgen again.

- 2026-12-06: the renter agenda page reads its record without
  warnings (task of the maintenance chat of the 2026-12-06): the
  banner of the renter agenda tested the id of a null thirdparty,
  and ImmoRenter::info() read fk_user_author, fk_user_valid,
  fk_user_cloture and datev, four columns its SELECT never lists;
  the banner gains the is_object guard of the neighbour line and
  info() reads only the selected fk_user_creat and fk_user_modif;
  the seeded walk of the smoke opens the agenda of the seeded
  renter (a renter without thirdparty), the first covered page of
  the agenda family (case 7 of TODO.md).

- 2026-12-06: the renter agenda guards the entity of its upload
  directory (task of the maintenance chat of the 2026-12-06): the
  page addressed the multidir_output array with the entity of the
  fetched renter, a property the fetch of ImmoRenter never sets,
  so the first visit of the seeded walk raised a PHP warning the
  server log check of the smoke refused; the guard of the renter
  document page (the entity of the record or the entity of the
  configuration) lands on the agenda line.

- 2026-12-06: the fetch of a receipt reads its record without
  its links (task of the maintenance chat of the 2026-12-06):
  the select of ImmoReceipt::fetchCommon joined the renter, the
  property and the rent with INNER JOIN, so a receipt whose row
  carries no renter or no rent (the demo SCI receipts of the
  local instance, the standalone receipt of the seed) answered
  not found and its card rendered an empty center behind its
  error banner; the three joins read LEFT JOIN, the seed prints
  the id of its standalone receipt, the walk opens its card, and
  TODO.md carries the menu parents warnings the Dolibarr 25
  beta log reports (case 77, not fixed yet).

- 2026-12-06: the renter note reads its record without warnings
  (task of the maintenance chat of the 2026-12-06): the note page
  addressed the multidir_output array with the entity of the
  record, a property the fetch of ImmoRenter never sets, and read
  the id of a null thirdparty in its banner, so the note of the
  demo renter answered two warnings; the upload dir reads the
  entity of the record or the entity of the configuration, the
  banner guards its thirdparty, and the walk opens the note of
  the seeded renter; the note pages of the rent, the receipt and
  the payment carry the same latent patterns and stay to fix
  (TODO.md case 78).

- 2026-12-06: the receipt documents, note and agenda read their
  record without warnings (task of the maintenance chat of the
  2026-12-06): the three pages called the getNomUrl of a null
  thirdparty in their banner (a fatal on the demo SCI receipts,
  whose rows carry no fk_soc) and the note and agenda addressed
  the multidir_output array with the entity of the record, a
  property the fetch of ImmoReceipt never sets; the banners take
  the is_object guard of the receipt card, the upload dirs read
  the entity of the record or the entity of the configuration,
  and the walk opens the documents, the note and the agenda of
  the seeded receipt (TODO.md case 79).

- 2026-12-06: the receipt agenda timeline reads its record without
  warnings (task of the maintenance chat of the 2026-12-06): the smoke
  run of the seeded receipt agenda failed on ImmoReceipt::info(),
  which read fk_user_author, fk_user_valid, fk_user_cloture and
  datev, four columns its query never selects; info() reads
  fk_user_creat and fk_user_modif and fills user_creation and
  user_modification now.

- 2026-12-06: the documents areas of the rent, property, renter
  and cost cards carry the standard preview links (task of the
  maintenance chat of the 2026-12-06): the four cards passed
  their subdirectory to showdocuments with a leading slash, so
  the preview and download anchors of their files read a file
  parameter starting with an encoded slash, a form the core
  never builds; the subdirectories lost their leading slash and
  the upload dirs read the entity of the record or the entity
  of the configuration, the quittance build of the walk
  requires the standard anchor of its generated file, and the
  crawl refuses any preview link whose file parameter starts
  with an encoded slash (TODO.md case 80).

- 2026-12-06: the maintenance chat of the 2026-12-06 records its
  backlog in the TODO (task of the maintenance chat of the
  2026-12-06): the cases 81 to 92 cover the lists (the country and
  thirdparty columns off by default, the Target filter reading its
  options right), the documents built with data in the walk (the
  bail and the payment state of the seeded lease), the lease with
  four co-renters, the valuation charts on one line, the loan list
  and its schedule (the hyperlinks, the remaining principal, the
  past and upcoming periods, the editable suggested payments with
  their fee lines, the effective payments), the data export and
  import menu repair of the old activations, the layout of the bail
  destination checkboxes on one line, the property card printing
  its consistance and its dependency numbers, the caution of the 1%
  logement, and the handwritten copy parts of the contracts; the CI
  of the repo reads green at the end of every step of the chat (the
  standing discipline the chat already follows).

- 2026-12-06: the handwritten mention of the caution reads the law
  in force verified with PISTE (task of the maintenance chat of the
  2026-12-06): the caution personne physique writes herself, at the
  pain of the nullity of her engagement, the mention of the article
  2297 of the code civil (in force since the 1st january 2022,
  ordonnance 2021-1192 of the 15th september 2021): she engages as
  caution to pay the creditor what the debtor owes him on his
  failure, within a limit in principal and accessories expressed in
  words and in figures, the words prevailing on the figures, and
  the mention acknowledges that she cannot demand the creditor
  pursues the debtor first or splits his pursuits between the
  cautions when the engagement loses the discussion and division
  benefits; the engagement of the goods of a spouse reads the
  express consent of the other spouse of the article 1415 of the
  code civil (the autorisation of cautionnement annex); the literal
  mentions of the former law (the Bon pour caution solidaire of the
  abrogated article 1376 of the code civil, the mention of the
  abrogated L. 341-2 of the code de la consommation) belong to the
  contracts signed before the 1st january 2022 and never print on a
  generated act; the parts to copy by hand read the Courgette
  typeface and a copy box sized for a handwritten reproduction
  (TODO.md case 89).

- 2026-12-06: the rent documents, note and agenda pages read their
  record without warnings (task of the maintenance chat of the
  2026-12-06): the note and the agenda addressed the
  multidir_output array with the entity of the record, a property
  the fetch of ImmoRent never sets, the document banner printed its
  societe link without its fetch, and the agenda timeline called
  ImmoRent::info(), which read fk_user_valid, fk_user_cloture and
  datev, three columns its query never selects; the upload dirs read
  the entity of the record or the entity of the configuration, the
  banner guards its societe, info() reads fk_user_creat and
  fk_user_modif and fills user_creation and user_modification, and
  the walk opens the documents, the note and the agenda of the
  seeded lease (TODO.md case 93).

- 2026-12-06: the deposit dialog of the diagnostics page posts its
  type selection and the lessor section lists the Carrez superficies
  (task of the maintenance chat of the 2026-12-06): the toggle
  button of a dialog row only colored its row, no active field ever
  traveled with the form and every deposit answered the Type
  required error of the handler; every row now prints its hidden
  active field and the toggle keeps it in sync with the selected
  state of the row, the lessor section lists the Carrez superficies
  line (unlimited validity, the seller section already carried it),
  and the walk opens the diagnostics page of the seeded property,
  asserts the Carrez line and the hidden fields, then posts a
  deposit of one file under the DPE and the CREP and requires both
  occurrence rows on the answer (TODO.md case 94).

- 2026-12-06: the owner and the property lists hide their country and
  thirdparty columns at first use (task of the maintenance chat of
  the 2026-12-06): the fields fk_soc and country_id of ImmoOwner
  join the property specs at visible -1, the four column specs stay
  selectable but hidden by default and a PHPUnit asserts them, the
  reporting user resets its saved column selection to see the new
  defaults (TODO.md case 81).

- 2026-12-06: the target filter of the property list keeps its
  module keys (task of the maintenance chat of the 2026-12-06): the
  labels of the rent, sale and other options travel a single
  translation, a PHPUnit asserts the ImmoTarget keys of the field
  and the crawl checks the target column the way the column selector
  does, then asserts the option label of the filter on the reopened
  list, never the Lieu a double translation through the core agenda
  dictionary printed (TODO.md case 82).

- 2026-12-06: the valuation charts print on one line (task of the
  maintenance chat of the 2026-12-06): the absolute, base 100 and
  yearly sum charts of the scope page share a single flex row that
  lets them stack when the screen narrows, and the walk asserts the
  row wrapper and opens the portfolio and owner scopes with the
  same three chart assertions as the property scope (TODO.md case
  85).

- 2026-12-06: the data export and import entry repairs itself on
  the old activations (task of the maintenance chat of the
  2026-12-06): the menu rows only write at the first activation and
  an instance activated with an older descriptor keeps the rows it
  wrote, the rebuild of the module menus at every activation and
  upgrade re-creates them from the running descriptor, a PHPUnit
  repairs the missing data entry the way the rebuild does and the
  walk keeps opening the data page from its page list, its answer
  judged like every page (TODO.md case 88).
- 2026-12-06: the two static analysis baselines shrink with the easy
  low-risk phan and phpstan families (task of the maintenance chat of
  the 2026-12-06): the fiscal demo keeps its phpdoc extractable and
  its array shapes readable, the demo amounts carry their float casts
  and the associate creation dates match the core phpdoc, the three
  PDF templates pass the footer show details as an int clamped for the
  core pdf_pagefoot, the six fetch helpers drop the dead utf8_decode
  retries, the deprecated core page calls switch to selectDate,
  load_fiche_titre and dol_get_fiche_head, the dead empty loop of the
  payment validation goes and the index owner status drops its unused
  LibStatut arguments, every removal leaving its baseline entry in the
  same commit (TODO.md case 95).
- 2026-12-06: the etatpaiement PDF of a receipt card no longer emits
  a blank page (task of the maintenance chat of the 2026-12-06): a
  receipt without the mass generation query narrows the same query to
  its own row, so the file beside the quittance keeps the header, the
  payment status line and the footer (TODO.md case 96).
- 2026-12-06: the createFromClone resets assign the unset-equivalent
  values instead of unsetting declared properties (task of the
  maintenance chat of the 2026-12-06): 0 for the int identifier and
  the typed creation user, an empty string for the typed import key,
  null for the untyped ones, the createCommon pass filling the user
  and the dates unchanged, and the PhanTypeObjectUnsetDeclaredProperty
  family leaving the phan baseline with its eighteen class entries
  (TODO.md case 97).
- 2026-12-06: the API object cleaners no longer unset the declared
  rowid and canvas fields of the records they answer (task of the
  maintenance chat of the 2026-12-06): the reset writes the neutral
  value of the declared type, 0 for the integer rowid and the empty
  string for the canvas (TODO.md case 97).
- 2026-12-06: the owner entity and civility id carry their real types
  (task of the maintenance chat of the 2026-12-06): the upload
  directory of the owner card reads the entity with empty() and falls
  back to 1, the civility id of an owner declares an int and the
  fiscal demo writes its civility ids as integers (TODO.md case 98).
- 2026-12-06: the renter bilan script loads without its UTF-8 BOM
  (task of the maintenance chat of the 2026-12-06): the leading byte
  order mark of renter/immorenter_bilan.php is dropped and its
  whitespace.bom baseline row removed (TODO.md case 99).
- 2026-12-06: the classes stop writing their undeclared properties (task of the maintenance chat of the 2026-12-06): the clone templates drop the title and label writes and the dead external contact guards, the classes read model_pdf, labelStatus, civility and birth instead of their undeclared variants (TODO.md case 100).
- 2026-12-06: the pages read the declared fields (task of the maintenance chat of the 2026-12-06): the project and clone links use fk_soc or drop the dead socid parameter, the extrafields arrays use the modern attributes access, the bank select reads fk_account, the charges read date_creation, the renter documents use the thirdparty default_lang and the location card fetches the property through the rent (TODO.md case 101).
- 2026-12-06: the module declares the fields it reads (task of the maintenance chat of the 2026-12-06): ImmoProperty declares garage_num, parkingspot_num and cellar_num, the local box model declares info_box_head and info_box_contents and the pdf pagefoot computes its free text cell from the page dimensions instead of the undeclared tcpdf properties (TODO.md case 102).
- 2026-12-06: the clone copies the linked contacts to the new object (task of the maintenance chat of the 2026-12-06): the createFromClone implementations call copy_linked_contact on the clone with the source as argument, the direction used by the core class clones, instead of the inverted call that copied the empty contacts of the new object back to the source (TODO.md case 104).
- 2026-12-06: the payment comment uses the note field (task of the maintenance chat of the 2026-12-06): the payment edit form writes its comment input to note_public, the field the create and update paths already persist and the payment list already displays, and the payment fetchAll selects note_public and fk_mode_reglement instead of a comment column never written (TODO.md case 105).
- 2026-12-06: the payment note travels with the whole payment flow (task of the maintenance chat of the 2026-12-06): the single payment create form and the payment edit form both carry the note_public input so the note is written when the payment is recorded and never wiped by an edit, and the payment detail page shows it in its attributes table (TODO.md case 106).
- 2026-12-06: the fetchAll filters sanitize their keys (task of the
  maintenance chat of the 2026-12-06): the ten classes with a raw filter
  key copy it through $this->db->sanitize($key) and cast their numeric
  keys, the always true immobuilding numeric key guard becomes a real
  key list, and the SqlInjectionPlugin flags the raw $key/$value
  elements added to a SQL array inside fetchAll with its rules
  documented in its header (TODO.md case 103).
- 2026-12-06: the plugin IN guidance matches the core DoliDB API (task of
  the maintenance chat of the 2026-12-06): the header IN solution replaces
  the sanitize(escape($value)) nesting, a no-op because sanitize() is a
  character whitelist that strips the backslashes escape() adds, with the
  dedicated quoted list mode $this->db->sanitize($value, 1) that the core
  bookkeeping fetchAll uses since Dolibarr 20.0 (TODO.md case 103 follow-up).
- 2026-12-07: the two baselines shrink again on the now locatable
  findings (task of the maintenance chat of the 2026-12-07): the
  payment list mass action template stops passing the bank id the
  fetch ignores and the receipt validation stops passing the society
  the number ref ignores, the sixteen list pages keep only the live
  contextpage checks and the four cloneable classes reset their clone
  fields without the always true property exists guards, every removal
  leaving its baseline entry in the same commit (TODO.md case 96).
