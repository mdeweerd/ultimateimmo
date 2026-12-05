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
- Meters and related costs: `ImmoCompteur`, `ImmoCompteur_Cost`,
  `compteur/`, `compteurcost/`.
- Indices (annuity): `Immoindice`, `indice/`.
- Dashboards and statistics: `dashboard.php`,
  `immorenterstats.class.php`, boxes.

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
     charges cards); exclusions are documented there, never
     silent. The final server-log scan flags only the lines of
     the module and of the router: the CI core instance itself
     warns under the built-in server and the forced
     authentication (`QUERY_STRING`, `SERVER_ADMIN`,
     `dol_loginmesg`), those lines belong to Dolibarr, not to
     this module.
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
  (the december receipt staying unpaid), the meters (three
  demo types of the compteur dictionary, seven dated readings
  on three properties and the annual cost rows of the demo
  year), the rental charges (the teom recovered on the
  tenant, the entretien of the commercial building) and the
  calls of funds of the copropriete with their lines, one
  call clean and validated, the other carrying the
  classification conflict and the reconciliation gap the
  error report lists. The properties of the SCI IR stay out
  of the rental chain: the figures of their declarations
  keep their asserted rents and costs. Every row carries the
  demo flag or the demo ref prefix, the removals take every
  family away, the orphan renters follow their leases, and
  the demo fiscal classes and the demo meter types stay the
  way the dictionary rows stay.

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
  receipt, the list selecting them now).
- Dictionaries page: the dictionaries page reads its dictionaries
  only: the admin tab bar of the module and its lib include
  leave dict.php, the admin head of the lib keeping its dict tab
  and the setup pages keeping the bar, the way the owner type
  list keeps its own.
- Seeded card walk: the seed of the crawl builds the rental
  chain of its property (a renter without any thirdparty, its
  lease, one paid receipt, one payment and one meter, every row
  wiped and rebuilt with the UITESTBUTTON marker), prints the ids
  of the chain, and the page smoke opens the cards of the chain
  and the note pages of the meter and the building with their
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
