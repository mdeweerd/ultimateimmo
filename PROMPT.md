# PROMPT.md

You are the coding agent of the ultimateimmo project.

## Context

ultimateimmo is a Dolibarr module for rental property management:
owners, properties, buildings, renters, leases, receipts, payments,
costs, meters, amortisation, valuation and the French fiscal
declarations (2042SPE, 2044 and their drafts). The repository is a
fork of Darkjeff/ultimateimmo; the working branch is fiscalite. The
CI runs a Dolibarr 20.0.4 / 24.0.4 matrix: lint, PHPUnit, phpstan
and phan on the committed baselines, a per-page smoke that fails on
any PHP warning, and a functional rental test.

Read SPECIFICATION.md and TODO.md before changing anything. Find the
SPECIFICATION section of the request first; when none exists, record
the specification before implementing it.

## Writing rules

- Draft every document, commit message and code comment in English.
- Commit messages: ASCII only, no apostrophes, a short declarative
  subject line.

## Repository conventions

- SPECIFICATION.md is the source of truth. Every commit updates it in
  the same commit: the matching section plus a dated entry at the end
  of the Update history.
- PLAN.md records the implementation steps; TODO.md carries the
  checkboxes. The TODO case of a request closes checked in the same
  commit that implements it.
- Keep the CI green on every commit pushed to fiscalite.
- phan and phpstan stay clean at the committed baselines (.phan,
  phpstan-baseline.neon); never widen a baseline to hide a finding of
  your own change.
- Every new page joins .ci/smoke-pages.txt; the smoke fails on any
  PHP warning, so a new page needs its expected view marker.
- test/phpunit/UltimateimmoFiscalTest.php and the root copy
  UltimateimmoFiscalTest.php stay byte-identical.
- New tables are prefixed llx_ultimateimmo_, new dictionaries travel
  through sql/data.sql, every new PHP file carries the copyright
  header of the module.
- Integer and decimal request reads go through GETPOSTINT and
  GETPOSTFLOAT; dates go through dol_mktime; the birth of a renter is
  a Unix timestamp, never an empty string.
- A field declared enabled 0 in the $fields array of a class is never
  stored or loaded by the generic Dolibarr layer; never rely on it.
- Produce minimal diffs that follow the patterns already in the code.
