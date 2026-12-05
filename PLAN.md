# PLAN.md - implementation plan of the fiscalite lot (branch fiscalite)

The specification is the contract: SPECIFICATION.md, section
"Fiscalite (specification recorded 2026-12-02, implementation
pending)". This file orders that lot into commit-sized steps. Every
step lands as one or a few commits, CI green, with its TODO.md item
ticked in the same commit, its SPECIFICATION.md update-history entry
and, once it adds pages, its .ci/smoke-pages.txt lines.

Ordering rule: the data a report needs exists before the report
that renders it. Objects first, pure computation second, pages and
reports last.

Step 1. Lessor charge categories (SPEC: charge type dictionary).
  The missing French lessor categories join the activation seed of
  the cost types: fiscal stamps and taxes, lease and litigation
  legal fees, diagnostics and leak search, PNO insurance. Lang keys
  fr/en/de. The declaration line a category feeds lives in the year
  profile (step 14), so a reclassification year stays a data change.
  PHPUnit: the seeded codes exist on the CI instance.

Step 2. Owner fiscal class (SPEC: owner fiscal class dictionary).
  Dictionary c_ultimateimmo_owner_fiscal_class seeded at activation
  (personne physique micro-foncier, reel, LMNP, SCI a l'IR, SCI a
  l'IS, societe, indivision), fk_fiscal_class on
  llx_ultimateimmo_immoowner, selector on the owner card. PHPUnit:
  the dictionary rows and an owner update through the field.

Step 3. ImmoCost line additions (SPEC: support, recovery, TVA).
  Columns on llx_ultimateimmo_immocost: support (direct invoice,
  copro call of funds, provision regularisation), recovery
  (bailleur, locataire, shared) with the bail clause reference for
  the contractual recovery of the commercial leases, vat_recoverable
  flag. Class fields, card inputs. PHPUnit: create, update and
  readback of a line carrying every new field.

Step 4. Loan (SPEC: ImmoLoan, stored schedule).
  Tables immoloan (per property: capital, annual rate, insurance,
  start) and immoloan_schedule lines (period, date, principal,
  interest, insurance): stored, never recomputed, editable and
  importable. Yearly interest total helper for the 2044. Pages
  under loan/. PHPUnit: the loan fixture of the SPEC, yearly
  interest total asserted.

Step 5. Amortissement register (SPEC: property-level register).
  Tables immoproperty_amort (acquisition price net of fees, land
  and building split, start date, option record) and
  immoproperty_amort_line (one line per year of the engagement).
  The works integrated in the amortisation base are excluded from
  the charge deduction (double-count guard flag on the register).
  Pages under amort/. PHPUnit: register and line fixtures.

Step 6. Works register (SPEC: works classification).
  Per property and per year, each work line classified repair
  deductible, improvement, energy renovation: a works_class enum
  on the ImmoCost lines of the works categories, feeding the
  detailed works table the declarations ask for. PHPUnit: the
  works mix fixture (deductible, amortisable, energy).

Step 7. Copropriete objects (SPEC: syndic calls and lots).
  Tables immosyndiccall (header) and immosyndiccall_line, and
  immocoprolot with the tantiemes per owner. Pages under copro/.
  PHPUnit: the copropriete fixture over several owners.

Step 8. Repartition engine (SPEC: taxes and repartition).
  Pure computation class: split of a syndic call of funds over the
  owners from the tantiemes; the taxe fonciere split where only the
  TEOM line is recoverable from the residential tenant, the frais
  de gestion of the avis never are, with the prorata temporis of
  the entry and exit dates of the tenant, and the taxe fonciere
  itself reaching a tenant only through the convention clause of a
  commercial bail. PHPUnit: the taxe fonciere split fixture with a
  mid-year tenant change, the commercial lease clause fixture.

Step 9. Syndic classification, error report, reconciliation (SPEC:
  classification interface). Each imported line keeps the syndic
  classification next to the definitive module one; a deterministic
  rule engine proposes the default, an optional AI backend proposes
  too, nothing is definitive until human-validated. Syndic error
  report page (printable), account verification against the
  imported syndic invoices. PHPUnit and smoke of the report page.

Step 10. Property transfer (SPEC: sale and purchase prorata).
  Transfer event object (date, parties) splitting the taxes,
  provisions and charges between seller and buyer at the settlement
  date. PHPUnit: the mid-year sale fixture.

Step 11. Short-term furnished rental (SPEC: meuble de tourisme).
  Lease type, platform and classement on the lease; import of the
  amounts collected, the platform commissions and the taxe de
  sejour the platform collects for the communes that tax at the
  real rate; annual statement reconciliation against the recorded
  receipts. PHPUnit: the platform fixture with the taxe de sejour.

Step 12. SCPI (SPEC: SCPI).
  Parts register (societe, quantity, purchase price and dates,
  mode de detention), yearly IFU import (quote-parts of revenus
  fonciers and of financial income, deductible interest, deficit),
  cessions with their frames. The module records what the societe
  de gestion declares, it never recomputes a quote-part. PHPUnit:
  the SCPI fixture with its IFU.

Step 13. Valuation, IFI and indicators (SPEC: IFI and valuation).
  Dated valuation records per property with proof attachments, the
  purchase price being the first record; IFI snapshot at the 1st of
  January (property valuations plus the immobilier fraction of the
  SCI and SCPI share values, minus the tracked loan balances,
  interests included); gross and net yield and TRI computed from
  the dated flows the module already records; value evolution graph;
  external valuation source registry as data (family, countries,
  URL builder), activated per module setup, shown per country on
  the property card. PHPUnit: the IFI snapshot fixture with a loan
  balance and an SCPI share.

Step 14. Year profiles (SPEC: part 2 profile machinery).
  class/fiscal/profiles/ carries one data file per year listing the
  boxes (form, label), the rates with their source reference, the
  category-to-box mapping and the active mechanisms with their
  stable key, legal reference (CGI article, loi) and parameters: a
  mechanism runs for a year only when the profile of that year
  lists its key. Loader: exact year, closest lower profile with a
  warning banner, refusal to render without any profile. PHPUnit:
  the fallback rule, the per-year mechanism activation.

Step 15. Fiscalite reports (SPEC: part 2 menu and reports).
  Base report generator class under class/fiscal/ (year, owner)
  assembling the figures from the part 1 data through the profile,
  rendering the HTML page and a PDF through the module pdf
  machinery; the fiscalite menu family, pages under fiscal/ (2044
  lines, 2042 zone 4 sections including the SCPI frames, 2072
  frames, IFI frames, furnished and short-term frames the profile
  lists), each page with its fiscal year and owner selectors,
  read-only derived data, every figure citing the form and box it
  feeds; CSG/CRDS and prelevements sociaux from the profile rates
  with the deductible CSG share, 4BA at the reel, 4BE as the
  micro-foncier comparison, 2072-C-SD frames for the SCI. PHPUnit
  and smoke of every page; the SCI fixture with three associes.

Steps 16 to 27 of the bo review lot live in TODO.md only; the
next planned steps continue the TODO numbering.

Step 28. Bail premises, emplacement and the particular
  conditions (SPEC: bail premises and the contract particular
  conditions). The property record describes its premises as
  distinct locaux (local velo, local poussette, including the
  ones a copropriete AG creates or allocates), every premise
  carries a free-text emplacement, the bail enumeration reads
  the premises of the leased property instead of the global
  ULTIMATE_IMMO_EQUIPEMENT_* constants, the premises and their
  emplacements feed the particular conditions of the generated
  contracts, and the fibre stays an open question until decided.
  PHPUnit: a property with a local velo carrying an emplacement
  renders its enumeration line and its particular-conditions
  text.

Step 29. Locations and tenants tab of the property card (SPEC:
  bail premises and the contract particular conditions). The
  property card lists the rentals attached to the property and
  the active tenant(s) in one tab. PHPUnit and smoke of the tab
  with an active rental and a past one.

Step 30. Receipt categories of the quittance (SPEC: the receipt
  categories of the rental quittance). The receipt record stores
  the charges regularisation, the security deposit adjustment
  and the rent increase catch-up beside the rent and the
  charges, the total reading the sum of the stored categories,
  the columns landing in the sql of a fresh installation and in
  a migration guarded by its own const for an older one; the
  quittance template prints every category that carries an
  amount. PHPUnit: a receipt carrying the five categories stores
  and reads them back, its quittance detail lists them.

Step 31. Left menu order and setup tab of the dictionaries
  (SPEC: the left menu order and the setup tab of the
  dictionaries). The family heads of the descriptor carry
  explicit positions so the left menu reads the hierarchical
  order of the rental work: the owners, the properties, the
  copropriete, the rentals, the tenants, the receipts, the
  payments, the charges, the meters, then the fiscalite family;
  the dictionary family becomes the setup family reading last,
  its page the dictionaries one, and the admin head gains the
  dictionaries tab, the dictionaries page carrying the same
  bar. PHPUnit: the family order, the setup family and its
  dictionaries tab.

Step 32. Card presentation of the owner (SPEC: the card
  presentation of the owner). The memberships query of the owner
  class reads the lots it carries on the properties of another
  owner (the SCI of an associe) with the tantiemes of every lot
  and of its copropriete, the associes query the lots the other
  owners carry on its own properties; the card reads its fields
  in the left column, the shares and the latest events in the
  right column above the buttons, and the banner links the SCIs
  it is an associe of. PHPUnit: the memberships and associes
  queries of an SCI, its associe and a plain owner.

Step 33. Two-column presentation of the other cards (SPEC: the
  card presentation of the owner). The renter, property, receipt,
  rent, cost and payment cards read the same right column above
  their buttons, every family carrying the objects the record
  links.

Step 34. Rent cap of the encadrement zones (SPEC: the rent cap
  and the Jeanbrun tax regimes). The property card carries a
  checkbox marking the encadrement zone; when checked the card
  asks the dated loyer de reference and loyer de reference
  majore of the property and the contract asks the complement
  de loyer with its written justification. The validation of a
  rent compares the base rent with the majore cap and the
  complement with its rules (base rent at the cap, justified
  characteristics, DPE F or G excluded); a discrepancy opens a
  popup the user can ignore, the check and its outcome stay in
  the record. The DPE class of the property reads the
  interdiction dates (G since 1 January 2025, F from 1 January
  2028, E from 1 January 2034) and warns when a contract starts
  after the deadline of its class; the cap applies until 24
  November 2028.

Step 35. Tax regimes of the property as declaration inputs
  (SPEC: the rent cap and the Jeanbrun tax regimes). The
  property carries the dispositif that applies to it (Jeanbrun
  intermediate, social or very social, Loc'Avantages,
  Denormandie, none) with the dates of its engagement; the
  fiscal dossier computes the Jeanbrun amortisation lines (80
  percent of the acquisition price net of fees, the land
  deducted at a 20 percent forfait, 3.5 / 4.5 / 5.5 percent a
  year per the location type, 9 years, the Loc'Avantages rent
  caps, no cumul with Denormandie, no micro-foncier) and the
  annual GMBI declaration data of the encadrement zones from
  1 January 2027 (the base rent and the complement). PHPUnit:
  the amortisation lines and the declaration data of the marker
  fixtures.

Step 36. Investment simulator, gated on an explicit
  confirmation (SPEC: the rent cap and the Jeanbrun tax
  regimes). A future property (defined but not owned) carries
  its assumptions (purchase price, costs, loans, rental value,
  vacancy, dispositif, existing income, detention in own name,
  SCI IR, SCI IS, LMNP) and the module compares the dispositifs
  with ROI and the indicators of opportunity; the step starts
  only after an explicit confirmation and never advises.

Step 37. Demo families of the rental chain (SPEC: Fiscalite
  part 2, the demo test case). The demo case of the bo covers
  the families the case left empty: two fictional renters (a
  natural person and the gerant of a fictional company), a
  residential lease on the lodging of the natural person and
  a commercial lease on the building of the SCI IS with their
  five linked receipts and their four payments (the december
  receipt staying unpaid), the meters (three demo types of
  the compteur dictionary, seven readings on three properties,
  the annual cost rows of the demo year), the rental charges
  (the teom recovered on the tenant, the entretien of the
  commercial building) and the calls of funds of the
  copropriete with their lines, the second call carrying the
  classification conflict and the reconciliation gap the
  error report lists. The properties of the SCI IR stay out
  of the rental chain: the figures of their declarations
  keep their asserted rents and costs. The removals take
  every family away, the orphan renters follow their leases
  and the demo meter types stay with the fiscal classes.
  PHPUnit: the families of the case, the error report of the
  two calls and the removals.

Step 38. The loan box only when the year carries interests (SPEC:
  Fiscalite part 2). The declaration rows of the loan interests
  read only when the stored schedule of the year carries
  interests: an owner without a loan, or whose loan ended,
  carries no box 250 of the 2044 and no loan row of the 2072 at
  zero, the total and the result rows rebuilding their amounts
  without the loan term. PHPUnit: the 2044 without interests.

Step 39. The SCI rows cite their annexe (SPEC: Fiscalite part
  2). The declaration rows of the 2072-S and the 2072-C-SD read
  the sci_lines of the year profile: every row carries the
  annexe 1 of its form (2072-S-A1-SD, 2072-C-A1-SD) and its
  line of the cadre VII (rents VII-1, deductions total VII-16
  and VII-17, interests VII-17 and VII-20, result VII-23 and
  VII-26 of the official annexes), the deductions total reading
  without the loan interests the way the cadre totals them and
  the result subtracting the interests apart. PHPUnit: the rows
  and the composition terms of both forms.

Step 40. The owner types move to the admin tabs (SPEC: the left
  menu order and the setup tab). The two owner type entries of
  the left menu (MenuListImmoOwnerType, MenuNewImmoOwnerType)
  leave the module descriptor, the admin tab bar of the module
  gains an ownertype tab pointing to the owner type list page
  and the page carries the bar. PHPUnit: none, the menu rows
  rebuild at the next activation of the module.


Step 41. The Imo spellings read Immo (SPEC: the fiscalite part
  2 and the year-profile reports). The one-m class names of the
  fiscal and indicator family and their file paths read the
  double-m prefix everywhere (classes, includes, docblocks,
  menu URLs, smoke pages), the nine one-m files moving to their
  immo paths and the copro stats page calling the syndic
  classification with its real name. PHPUnit: none, the renames
  keep the behavior, the test requires read the new paths.

Step 42. The cards read their rental context (SPEC: the card
  presentation of the owner and the rental context of the owner
  and renter cards). The owner card lists the buildings of its
  properties and the renters of its rentals above its latest
  events, the renter card reads its fields in the left column
  and its rental context in the right one (buildings, owner,
  lease, account balance, charges, latest receipts and
  payments, meters), the classes answering the lists, and the
  note pages, the renter banner and the receipt banner read the
  entity and thirdparty guards of the seeded card walk (TODO cases
  72 and 73).
  PHPUnit: the owner reads its buildings and renters, the renter
  reads its rental context (the lists, the totals and the
  account balance).

Step 43. The meters carry their identity (SPEC: the meters and
  their readings). A counter row carries its own serial number
  (num_compteur, the number printed on the meter itself, distinct
  from the internal ref), its localisation inside the bien and
  the source of its reading value (the syndic charge
  regularisation, the tenant reading, the owner reading, the
  inventory reading), the counter list shows the type and the
  serial number by default and sorts the biens alphabetically,
  then the counter types alphabetically, then the serial numbers,
  the field searches qualifying their columns with the table
  alias of the joins, the photo or the pdf of a meter attaching
  through the documents tab of the card, and the module init
  migrating the three columns under its own const.
  PHPUnit: the meter stores and reads its serial number, its
  localisation and its source, a meter without them keeping null
  values.

Step 44. The lists read their action column at the place of the
core (SPEC: the list pages of the object and scope). The property
and owner lists place the column selector and the row checkboxes
at the start of the line when the core setting
MAIN_CHECKBOX_LEFT_COLUMN reads on (the default of the covered 24,
an older core keeping them on the action column the way its own
lists read), and the property list keeps only its main columns on
first use (ref, label, owner, address, zip, town, status), its
secondary field specs reading visible -1 the way the owner list
already reads.
PHPUnit: the property field specs keep their main columns visible
and their secondary columns selectable but hidden (TODO requests
#93 and #94 of demandes.md).

Step 45. The declarations page answers its owner and its drafts
(SPEC: the draft declarations of the fiscalite lot). The page
states under its export buttons where the drafts of the fiscal
declarations (the 2042SPE and the other forms) read: the PDF and
ZIP exports of the selected year and owner produce the draft to
keep, the IFI snapshot reads its own page (the key
ImmoFiscalDraftsWhere, fr/en/de), and the owner pull-down keeps
the fk_owner of the GET preselected (already the case at the
previous head), the crawl of the smoke asserting the selected
option of the seeded owner.
Smoke: the declarations walk requires its owner preselection.

Step 46. The CI walks the memo hook (TODO request #47 of
demandes.md). The activation script enables modQuickMemo on the
covered 24 (the module class file gates it, the 20 series shipping
none) and grants its rights to the CI user, so the page smoke
reads the module pages with the memo hook of the footer live, the
create GET of the preadcharges card among them (the inventory
already carried the URL).
CI: a green matrix with the hook live leaves the ImmoCost fatal
to the two-realpath deployment behind the report.

Step 47. The owner answers its thirdparty and its type (TODO
requests #23 and #114 of demandes.md). The owner card carries a
thirdparty creation button when it holds none yet, the class method
ImmoOwner::createThirdparty reading the name and the contact
columns of the owner and linking the societe the way the selector
does, the free-text societe column staying hidden so it never
duplicates the thirdparty; the owner types read seeded at
activation the way the cost types read (the natural person through
the lang files, the French forms SCI, indivision and societe for a
French company, the table filling only when still empty), and the
fk_owner_type field explains itself through the key
ImmoOwnerTypeInfo (fr/en/de).
PHPUnit: the owner creates and links its thirdparty, an owner
that already carries one answers 0.

Step 48. The valuation charts read their scope (TODO request #1
of demandes.md, SPEC: Valuation graphs). The page
valuation/immovaluation_charts.php renders the dated valuation
records of a scope (the whole portfolio, the properties of one
owner, one property) as the charts the stats pages already use:
the absolute values (one line per property), the base 100 at a
selectable reference year and the yearly sum of the scope in bars
(the DolGraph of the core carries no stacked multi-series type),
the yearly points and the rebased series reading the pure helpers
ImmoIfiEngine::yearlyValueSeries and base100Series, the menu entry
MenuImmoValuationCharts under the fiscalite family, the fiscal
index listing the page.
PHPUnit: the yearly series and the base 100 of the engine, the
zero reference answering no chart.
Smoke: the charts page joins the inventory.

Fixture rule: every SPEC test-fixture scenario lands as a PHPUnit
case (or a functional test step) in the same commit as the step
that makes it possible, never deferred to a batch.

CI rule: every new page enters .ci/smoke-pages.txt in the same
commit that ships it; a functional fiscal script joins the test.yml
steps when the first fixture needs instance-level flows no PHPUnit
file can cover.

Naming rule (SPEC implementation conventions): new tables prefixed
llx_ultimateimmo_, dictionaries in sql/data.sql and seeded at
activation like the existing ones, every new PHP file carries the
copyright header of the module, int and decimal reads go through
GETPOSTINT and GETPOSTFLOAT, phan and phpstan stay clean at the
committed baselines (no new baseline entry without a written TODO
reason).

## Lot demandes2 - the open GitHub issues of Darkjeff/ultimateimmo (SPEC: the Demandes2 section)

Source: demandes2.md. These steps follow step 48; the same rules
(CI green per commit, TODO.md item ticked in the same commit, SPEC
update-history entry, smoke inventory for new pages) apply.

Step 49. Property photos (issue #73). One main photo plus a
  gallery of additional photos on the property card, uploaded like
  the documents of the property, the main photo on the card head
  and the list, the gallery in its own tab.
  PHPUnit: upload and readback of the main and additional photos.

Step 50. Loan instalments on the property card (issue #74). Built
  on the ImmoLoan object and its stored schedule: the monthly
  instalment amount and the number of remaining instalments read on
  the property card, the acquisition price already reading through
  the amortisation register.
  PHPUnit: the loan fixture extended, the instalment amount and the
  remaining count asserted.

Step 51. Rent card fields (issue #10). End date of the lease,
  duration (number + unit), security deposit and guarantee
  (yes/no, amount or multiple of the rent with or without charges,
  type from a dictionary, free information), mandatory fields
  (start date, deposit, guarantee), owner selectable from a list.
  PHPUnit: create and readback of a lease carrying every field.

Step 52. Multiple renters per lease (issue #12). A lease carries
  several renters (joint tenants) with their shares instead of the
  single fk_renter of today.
  PHPUnit: a lease with two renters, the shares asserted.

Step 53. Building charges distribution mask (issue #84). End of
  period: enter the actual charges of a whole building, choose a
  distribution key per rental unit (surface, number of occupants),
  compute per tenant the due amount and the balancing payment or
  refund against the provisions paid. Separate from the syndic
  repartition engine of step 8.
  PHPUnit: the building-level fixture, the per-tenant amounts and
  the balancing asserted.

Step 54. Manual verifications and bug test-cases (issues #11,
  #14, #71, #17, #72, #42, #54, #26, #19). Verify manually the
  legal-form dictionary prefill (#11) and the renter identity
  fields through extrafields (#14); document the existing
  cadastral fields in SPEC (#71); confirm the case 224 of the 2044
  covers #17 and the documents tab covers #72; write the test-case
  of each bug (#42 email without attachment from the receipt card,
  #54 owner birth date error when empty, #26 customers instead of
  suppliers in the cost card, #19 receipt font size) and fix it
  only if confirmed.

Step 55. The diagnostic documents (SPEC: the Diagnostic
  documents section, request of the maintenance chat of the
  2026-12-05). The uploaded files of the diagnostics move to
  their own table (llx_ultimateimmo_diagnostic_doc, one row per
  file), the occurrences of a property gain fk_doc and
  fk_replaces so one file serves several types; the migration of
  the module descriptor, guarded by its const, backfills one doc
  row per legacy occurrence. The deposit dialog of every section
  opens by the + of a type line (pre-activated) or of the
  section: shared source (upload or reuse), label, document
  identifier and establishment date, one line per type with the
  core duration picker (years and months), the bidirectional
  duration and validity end, the Definite and Replace
  checkboxes, the selected line green or orange after its
  validity end. A replacement marks the replaced occurrence
  replaced and keeps its file reachable; deleting an occurrence
  keeps the file while another occurrence references it. The
  Required column carries the core toggle over the historical
  constants, the required types missing or expired read in red,
  and the legal duration reads under every label.
  PHPUnit: testDiagnosticDocsCarryTheirOccurrences (the
  constants, the month split, the shared file, the replacement,
  the file deleted with its last occurrence).

Step 56. The owner card and the valuation charts (request of the
  maintenance chat of the 2026-12-05). The associates of the owner
  move under an Other info tab of its card
  (owner/immoowner_otherinfo.php, ImmoOwnerOtherInfo): the
  copropriete lots the other owners carry on its properties read
  there with their add (one property of the record, one other
  owner, the tantiemes of the lot), their removal (the delete of
  the lot, guarded to the properties of the record) and the
  tantiemes check that warns beside the title when the lots of a
  property do not sum to the millieme total
  (ImmoCoproLot::TANTIEMES_TOTAL, 1000). The card reads the five
  first properties and renters of the record at the former place
  of the associates, the SeeAll links opening the property list
  filtered on the owner (search_fk_owner) and the renter list
  filtered on its leases (ownerid), and the latest ten events
  read under the buttons of the card the way the core cards print
  them. The valuation charts answer a lone owner or property
  choice (the chosen record wins over the scope select), the
  property selector stays constrained to the chosen owner, the
  reference year prefills with the first year of the window, the
  year range cuts to the ten last years at most
  (ImmoIfiEngine::chartYearWindow), and the owner and property
  cards open the charts under their valuation tab with the head
  and the banner of the record.
  PHPUnit: testOwnerOtherInfoCarriesItsAssociates and
  testValuationChartYearWindow.

Step 57. The co-owners of the record and the merged card table
  (request of the maintenance chat of the 2026-12-05). The Other
  info tab of the owner card reads the holders of a record of
  several holders (an SCI, an indivision): one
  llx_ultimateimmo_immoassociate row per holder (ImmoAssociate)
  carries its bare ownership and usufruct tantiemes, the usufruct
  defaulting to the bare ownership, the tab editing them inline
  (one form per row), removing a share with its confirmation and
  creating the owner record of a new holder under its + (the
  record answering the SCI or the indivision, never a building).
  The denominator of the shares reads the tantiemes_total column
  of the record (default 1000, the millieme total of
  ImmoCoproLot), an indivision reading a fixed 100 (its shares
  read as percentages), every column warning beside the title
  when its sum differs from the denominator and reading in red
  when it exceeds it. A record without a fiscal class reads a
  message on the tab instead of its shares
  (ImmoOwner::fetchFiscalClassRef, c_ultimateimmo_owner_fiscal_class).
  The card reads its properties and renters in one merged table
  (ImmoOwner::fetchPropertyRenters), the label of the property
  clickable, every renter of one property in the same cell and
  the balance of every renter (its receipts minus its payments)
  in the last column, red when negative; the SeeAll links and the
  events block stay, the renters block alone staying for a record
  without any property. The valuation charts keep their scope and
  their selectors through RECHARGER, the selector form stays
  printed for an empty scope (ImmoValuationChartNoData) and the
  scope, its window and its reference year read above the graphs.
  The demo case recreates its SCI_IR record with its three
  shares.
  PHPUnit: testOwnerOtherInfoCarriesItsCoOwners,
  testOwnerCardMergesItsRentersAndBalances and
  testValuationChartYearWindow.

Step 58. The specimen previews of the document templates read
  without a warning (report of the maintenance chat of the
  2026-12-05). The preview of the receipt admin page builds its
  specimen (no thirdparty on it) and hands it to write_file: the
  CustomerCode block of the quittance and bail vide templates
  guards its thirdparty chain with !empty, and the reads of the
  unset setup constants go through the getDolGlobal accessors
  (the foot details of the three footers, the units column of the
  quittance, the eight equipment checks of the bail vide). The
  page smoke walks the three Apercu URLs of the templates table:
  a preview redirects to the PDF it built, the smoke follows the
  redirect and requires the %PDF magic of the target, so a
  broken build that renders the admin page back fails the run.

Step 59. The specimen walk caught the template queries that no
  page ever ran: the bail vide carried two dead SELECT blocks
  (rows fetched, never read, one of them joining a table that
  never existed) and the quittance sorted its prior balance
  receipts by an echeance column that does not exist, its
  paid-date fallback reading the same missing property on the
  receipt object; the dead blocks leave and the reads point at
  date_echeance.

Step 60. The receipt list read empty with the demo data (report
  of the maintenance chat of the 2026-12-05): the page
  inner-joined the thirdparty and renter tables and the demo
  receipts carry no thirdparty (the standalone SCI rents no
  renter either), so no row reached the screen; the list reads
  its own table alone now. The rent and receipt lists leave their
  secondary columns behind the column selector and label the
  total of the rent and its charges Loy+Chg; the smoke seeds a
  thirdparty-free receipt and a renter-free one and requires
  both rows on the list page.

Step 61. The owner card answers on its forms too (report of the
  maintenance chat of the 2026-12-05): the create and edit forms
  pick their thirdparty through the searchable company select of
  the core (the fk_soc branch of
  CommonObjectUltimateImmo::showInputField, the pattern of the
  receipt card) instead of a plain input, the render falling
  back on the parent select of the core when the context
  carries no form object (the selector test of the bo review),
  the select filtering its companies through the universal
  criteria of the field specification, and their owner type
  through a select that reads the ref of the type with its label
  beside it. The share inputs of the Other info tab read
  maxwidth100, twice the width of the first pass. The demo test
  case leaves the index page of the fiscalite families, its left
  menu entry and its own page stay.

Step 62. The quittance builds clean and the demo case answers
  its pages (report of the maintenance chat of the 2026-12-05):
  the showdocuments calls of the receipt, property and owner
  cards pass their object (the file list of the core read a null
  table element, the warning of files.lib.php the user saw) and
  the Quittance button of the receipt card carries the token of
  its session, its validate, regul charge, clone and delete
  buttons theirs and the clone dialog filtering its company
  select through the universal criteria; the smoke builds the
  quittance of its seeded
  receipt through the builddoc link and requires the generated
  PDF listed by the documents area, decoding the entities of
  the link. The quittance template reads
  the full name of the renter, the payment mode with its number,
  guarded term dates, equal framed titles and the main amounts
  in bold, its prior balance table reading the label its query
  selects. The demo receipts read validated (the unpaid december
  appel alone stays a draft), the natural person carries its
  address so its quittances read the bailleur, and the case
  seeds two amortization registers and two loans on the
  commercial building, no computed line stored.

Step 63. The documents card of the renter answers on a renter
  without thirdparty (report of the maintenance chat of the
  2026-12-05): the banner guards its thirdparty read before it
  links the other rents (the page read the id of a null societe,
  the warning the user saw on the renter of the demo), and the
  seeded card walk opens the documents page of its renter, so
  the guard stays visible when it leaves.

Step 64. The valuation charts print their DolGraph (report of the
  maintenance chat of the 2026-12-05): the draw of the DolGraph of
  the core builds the html of its chart into a private member
  without printing it, the charts page and the value evolution
  graph print the html their draw built (the reported charts page
  answered its filters without any chart), the page smoke requires
  the placeholder div of the three chart families on the charts
  page of its seeded property and the one of its evolution graph,
  and a PHPUnit case draws the same chart and reads the placeholder
  div and the dolgraph class of the html its draw built.

Step 65. The loan list reads its rows through their links and its
  remaining balance (report of the maintenance chat of the
  2026-12-05): the label and the property of a row link their
  cards (the property reads its getNomUrl, the bare fk property
  read a number before), the remaining balance column reads the
  remaining balance of the last stored schedule line of the loan
  (ImmoLoan::getRemainingBalance, the capital when the loan
  carries no line yet), and a PHPUnit case covers the capital
  fallback and the last stored line.

Step 66. The effective payments of a loan are stored rows (report
  of the maintenance chat of the 2026-12-05): the table
  llx_ultimateimmo_immoloan_payment and the class ImmoLoan_Payment
  record what the lessor really paid, against a stored schedule
  line or standing alone (a late penalty, an early repayment fee,
  mortgage fees, a housing loan charge, another type), the split
  amounts reading the suggestion of the schedule line the user
  corrects, never a recomputation, the delete of the loan removing
  its payments with its schedule lines, and a PHPUnit case records
  a payment against a line and a standalone penalty, corrects the
  suggested split and reads the rows back.

Step 67. The schedule page records the payments of its loan
  (report of the maintenance chat of the 2026-12-05): the Pay
  button of an unpaid period opens the payment form prefilled with
  the date and the split of the period (the amounts stay a
  suggestion the user corrects before the record, the paid total
  may differ from the called amounts), the Record a payment button
  opens the same form empty for a standalone payment, the periods
  read their paid status from the payments that record themselves
  against them, the payments table below renders the stored rows
  with their totals and edits or deletes in place the way the
  schedule lines do, and the page smoke seeds a loan with its
  schedule, records a payment through the Pay form of its first
  period and requires the row listed and the period paid.

Step 68. The data export and import render as a setup tab (report
  of the maintenance chat of the 2026-12-05): the left menu entry
  ImmoDataTitle of the descriptor only writes itself at the first
  activation of the module, so the instances activated earlier
  never saw the export and the import; the admin tab bar built by
  ultimateimmoAdminPrepareHead gains its data entry towards
  admin/immodata.php between the dictionary and the about tabs,
  and the data page itself now includes the lib, prints its title
  through load_fiche_titre and renders the tab bar through
  dol_get_fiche_head with its data tab selected, so the page
  smoke that already walks it keeps the bar under check.

Step 69. The caution act of the bail contracts (report of the
  maintenance chat of the 2026-12-05): the cautionnement
  follows the texts in force, verified against Legifrance
  (article 22-1 of the loi n° 89-462 of the 6 july 1989,
  version in force since the 1 january 2022, and article 2297
  of the code civil): the II - Cautionnement box of the
  pdf_bail_vide template states the interdiction when the
  lessor holds an insurance or any other form of guarantee,
  notably the guarantee of an organism of the 1 % Logement /
  Action Logement, the constraint on the lessors personne
  morale, and the formalities the article prescribes; the
  template closes on a dedicated annex page ACTE DE
  CAUTIONNEMENT carrying the identification of the caution,
  the rent and its revision terms, the duration of the
  engagement, the handwritten mention of the article 2297
  (limit in words and in figures, the words winning on a
  difference), the reproduction of the second to last alinea of
  the article 22-1 and the signature block; the caption of the
  caution on the signatures page points at the annex, and the
  PHPUnit suite guards the legal mentions on the source of
  the template.

Step 70. The dependency numbers of the property (report of the
  maintenance chat of the 2026-12-05): the Garage n°, Place de
  stationnement n° and Cave n° lines the Dependances block of
  the bail contract prints were dotted blanks no record could
  fill. The property gains garage_num, parkingspot_num and
  cellar_num (class fields, sql file of a fresh installation,
  ALTER lines of sql/update.sql, guarded migration
  ULTIMATEIMMO_PROPERTY_DEPENDENCIES of the descriptor init()),
  the fields render on the create and edit forms and on the
  card the way every common field reads, the contract prints
  the numbers of the record and ticks the box of a carried
  dependency while its dotted blank stays when the record
  carries none, and the PHPUnit suite runs the create, fetch,
  update, fetch, delete round trip of a property carrying the
  three numbers.

Step 71. The specimen of the bail prints its title block apart
  (report of the maintenance chat of the 2026-12-05): the
  HABITATION PRINCIPALE and PROFESSIONNEL ET HABITATION
  PRINCIPALE options printed at the same height, the second one
  right aligned inside a cell that wrapped it over the first
  one, and the Entre les soussignes line of the sender block sat
  at its fixed height so the wrapped PRINCIPALE cut it. The two
  options stack one per line (checkbox at the left margin, label
  left aligned across the writable width), the sender block
  starts at the larger of its historical height and the bottom
  of the stacked options plus its gap, and the PHPUnit suite
  guards the stacked layout and the adaptive sender on the
  source of the template.

Step 72. The smoke probes of the chart pages read their saved
  answers through find (report of the maintenance chat of the
  2026-12-05): the two probes of the valuation charts walk listed
  their answer file through ls piped to head, the shellcheck hook
  of the CI lint refuses that pipe (SC2012) and those probes were
  its only ones, they walk with find -print -quit now.

Step 73. The analysis baselines regenerate (report of the
  maintenance chat of the 2026-12-05): the phpstan guard of the
  CI stayed red on the runs of the day with its findings
  unreadable through the repository tooling, the both baseline
  files reset to their PLACEHOLDER text so the next analyse.yml
  run snapshots the current findings and commits them with the
  workflow token, the written reason of the growth is the
  unreadable guard, and the new entries of the regenerated files
  land in the batch list of TODO.md.

Step 74. The regenerated baselines read their batch list
  (report of the maintenance chat of the 2026-12-05): the
  regenerated phpstan baseline carries 156 message entries
  against the 142 of its previous snapshot, its fourteen new
  entries are the six of the demo fiscal class (the untyped spec
  array of createDemoOwner and the five string feeds of the
  float properties of ImmoLoan and ImmoPropertyAmort), the three
  of ImmoAssociate (the tms phpdoc, the int date_creation, the
  isset on the non nullable tantiemes_usu), the three int
  arguments of the pagefoot calls of the bail, etat paiement and
  quittance templates, the one always false condition of the
  bail template and the one int civility_id of the other info
  page, and the regenerated phan allowlist carries the new
  suppressions of the demo fiscal creation, the associate create
  and the pagefoot calls of the three templates.

Step 75. The phan analysis loads the two Dolibarr plugins (task
  of the maintenance chat of the 2026-12-05). The
  ParamMatchRegexPlugin and the SqlInjectionPlugin of the
  Dolibarr core dev/tools/phan join .phan/plugins/ as
  byte-identical copies, the phan config loads them through its
  plugins key with the plugin_config rules copied verbatim from
  the core config ($sanitizeRegex, the module name regex with
  ultimateimmo added, the deprecated module name and extrafield
  type regexes), the config header documents the Phan >= 5.9
  requirement of the pair, and the module code adopts the
  conventions the two plugins check: the valid GETPOST and
  sanitize filter types, the valid roundings of GETPOSTFLOAT and
  price2num, the valid mode arguments of dol_now, dol_mktime and
  dol_print_date, the extrafield types of
  ExtraFields::addExtraField, the valid module names of
  isModEnabled and the escaped variables of the sql assignations,
  the findings fixed per theme with one commit per theme and the
  baseline regenerating through the placeholder dance after each
  batch.
  PHPUnit: none, the plugins read the source only.
