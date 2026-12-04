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
 * \file        class/fiscal/profiles/profile_2026.php
 * \ingroup     ultimateimmo
 * \brief       Year profile of the income of 2026 (declared in 2027): the boxes of the
 *              declarations, the rates with their source reference,
 *              the category-to-box mapping and the active mechanisms.
 *              Data only: the loader of
 *              class/fiscal/immofiscalprofile.class.php reads it
 *              (SPECIFICATION.md, part 2, the year-profile reports).
 */

/**
 * @return array<string, mixed> The 2026 profile
 */
return array(
	'year' => 2026,

	// The boxes the declarations ask for: the form, the box and its
	// label, every rendered figure citing the form and box it feeds.
	'boxes' => array(
		array('form' => '2044', 'box' => '211', 'label' => 'Recettes brutes (loyers)'),
		array('form' => '2044', 'box' => '223', 'label' => 'Frais de gestion, remunerations et honoraires'),
		array('form' => '2044', 'box' => '224', 'label' => 'Primes d assurances (PNO)'),
		array('form' => '2044', 'box' => '227', 'label' => 'Taxes foncieres et taxes annexes'),
		array('form' => '2044', 'box' => '231', 'label' => 'Frais de gestion forfaitaire (art. 31 CGI)'),
		array('form' => '2044', 'box' => '250', 'label' => 'Interets d emprunts'),
		array('form' => '2044', 'box' => '450', 'label' => 'Travaux d amelioration'),
		array('form' => '2044', 'box' => '470', 'label' => 'Deficit imputable sur le revenu global'),
		array('form' => '2042', 'box' => '4BA', 'label' => 'Revenus fonciers nets (regime reel)'),
		array('form' => '2042', 'box' => '4BB', 'label' => 'Deficit foncier imputable sur le revenu global'),
		array('form' => '2042', 'box' => '4BC', 'label' => 'Deficit foncier reportable'),
		array('form' => '2042', 'box' => '4BE', 'label' => 'Recettes brutes (micro-foncier)'),
		array('form' => '2042SPE', 'box' => '4BA', 'label' => 'Revenus fonciers de source francaise (regime reel, non-resident)'),
		array('form' => '2042SPE', 'box' => '4BB', 'label' => 'Deficit foncier imputable (non-resident)'),
		array('form' => '2042-C', 'box' => '5NG', 'label' => 'Chiffre d affaires (meuble de tourisme classe, micro-BIC)'),
		array('form' => '2042-C', 'box' => '5NH', 'label' => 'Chiffre d affaires (meuble de tourisme non classe, micro-BIC)'),
		array('form' => '2042-C', 'box' => '5NI', 'label' => 'Chiffre d affaires (location meublee longue duree, micro-BIC)'),
		array('form' => '2042-C', 'box' => '5NA', 'label' => 'Benefice ou deficit LMNP (regime reel, declaration 2031)'),
		array('form' => '2072-S-A1-SD', 'box' => 'VII-23', 'label' => 'Revenu net ou deficit a repartir entre les associes'),
		array('form' => '2072-C-A1-SD', 'box' => 'VII-26', 'label' => 'Revenu ou deficit a repartir entre les associes'),
		array('form' => '2725', 'box' => 'NET', 'label' => 'Patrimoine immobilier net taxable a l IFI'),
	),

	// The rates with their source reference: the module never decides,
	// it reads what the year profile records.
	'rates' => array(
		'prelevements_sociaux' => array('value' => 0.172, 'source' => 'Art. L245-14 et L136-6 du code de la securite sociale'),
		'csg' => array('value' => 0.092, 'source' => 'Art. L136-6 du code de la securite sociale'),
		'crds' => array('value' => 0.005, 'source' => 'Art. L136-7 du code de la securite sociale'),
		'csg_deductible' => array('value' => 0.068, 'source' => 'Art. 158, 5-0 du CGI (part deductible de la CSG)'),
		'micro_foncier_abattement' => array('value' => 0.30, 'source' => 'Art. 32-1 du CGI'),
		'micro_foncier_ceiling' => array('value' => 15000.0, 'source' => 'Art. 32-1 du CGI (recettes brutes)'),
		'frais_gestion_forfait' => array('value' => 20.0, 'source' => 'Art. 31, I, 1 du CGI (forfait par local)'),
		'deficit_imputable_ceiling' => array('value' => 10700.0, 'source' => 'Art. 156, I, 1 du CGI (plafond du deficit foncier imputable)'),
		'ifi_seuil' => array('value' => 1300000.0, 'source' => 'Art. 965 du CGI'),
		'meuble_tourisme_classe_abattement' => array('value' => 0.50, 'source' => 'Art. 50-0 du CGI (loi n 2024-1039 du 19 novembre 2024)'),
		'meuble_tourisme_classe_ceiling' => array('value' => 77700.0, 'source' => 'Art. 50-0 du CGI (loi n 2024-1039 du 19 novembre 2024)'),
		'meuble_tourisme_non_classe_abattement' => array('value' => 0.30, 'source' => 'Art. 50-0 du CGI (loi n 2024-1039 du 19 novembre 2024)'),
		'meuble_tourisme_non_classe_ceiling' => array('value' => 15000.0, 'source' => 'Art. 50-0 du CGI (loi n 2024-1039 du 19 novembre 2024)')
	),

	// The category-to-box mapping: the declaration line each charge
	// category feeds, the binding living here so a reclassification
	// year stays a data change.
	'mapping' => array(
		'rents' => array('form' => '2044', 'box' => '211', 'label' => 'Recettes brutes (loyers)'),
		'taxe_fonciere' => array('form' => '2044', 'box' => '227', 'label' => 'Taxes foncieres et taxes annexes'),
		'teom' => array('form' => '2044', 'box' => '227', 'label' => 'Taxes foncieres et taxes annexes'),
		'pno_insurance' => array('form' => '2044', 'box' => '224', 'label' => 'Primes d assurances (PNO)'),
		'management_fees' => array('form' => '2044', 'box' => '223', 'label' => 'Frais de gestion, remunerations et honoraires'),
		'frais_gestion_forfait' => array('form' => '2044', 'box' => '231', 'label' => 'Frais de gestion forfaitaire (art. 31 CGI)'),
		'legal' => array('form' => '2044', 'box' => '223', 'label' => 'Frais de gestion, remunerations et honoraires'),
		'diagnostics' => array('form' => '2044', 'box' => '223', 'label' => 'Frais de gestion, remunerations et honoraires'),
		'loan_interest' => array('form' => '2044', 'box' => '250', 'label' => 'Interets d emprunts'),
		'works' => array('form' => '2044', 'box' => '450', 'label' => 'Travaux d amelioration'),
		'micro_foncier' => array('form' => '2042', 'box' => '4BE', 'label' => 'Recettes brutes (micro-foncier)'),
		'reel_foncier' => array('form' => '2042', 'box' => '4BA', 'label' => 'Revenus fonciers nets (regime reel)'),
		'scpi_ifu_foncier' => array('form' => '2042', 'box' => '4BA', 'label' => 'Revenus fonciers nets (regime reel)'),
		'meuble_tourisme_classe' => array('form' => '2042-C', 'box' => '5NG', 'label' => 'Chiffre d affaires (meuble de tourisme classe, micro-BIC)'),
		'meuble_tourisme_non_classe' => array('form' => '2042-C', 'box' => '5NH', 'label' => 'Chiffre d affaires (meuble de tourisme non classe, micro-BIC)'),
		'lmnp_micro' => array('form' => '2042-C', 'box' => '5NI', 'label' => 'Chiffre d affaires (location meublee longue duree, micro-BIC)'),
		'lmnp_reel' => array('form' => '2042-C', 'box' => '5NA', 'label' => 'Benefice ou deficit LMNP (regime reel, declaration 2031)')
	),

	// The lines of the SCI forms: the annexe 1 of each declaration
	// carries the cadre VII that determines the revenus fonciers of
	// the societe, the module rows citing the annexe and the line
	// of the cadre they read instead of the boxes of the 2044
	// mapping of the natural persons. The total of the deductions
	// reads without the loan interests: the cadre totals the
	// interests apart on their own line and the result subtracts
	// them separately.
	'sci_lines' => array(
		'2072-S' => array(
			'annexe' => '2072-S-A1-SD',
			'rents' => array('box' => 'VII-1', 'label' => 'Montant brut des fermages ou des loyers encaisses'),
			'total_charges' => array('box' => 'VII-16', 'label' => 'Total des deductions, frais et charges'),
			'loan_interest' => array('box' => 'VII-17', 'label' => 'Interets des emprunts'),
			'result' => array('box' => 'VII-23', 'label' => 'Revenu net ou deficit a repartir entre les associes')
		),
		'2072-C-SD' => array(
			'annexe' => '2072-C-A1-SD',
			'rents' => array('box' => 'VII-1', 'label' => 'Montant brut des fermages ou des loyers encaisses'),
			'total_charges' => array('box' => 'VII-17', 'label' => 'Total des deductions, frais et charges'),
			'loan_interest' => array('box' => 'VII-20', 'label' => 'Interets des emprunts'),
			'result' => array('box' => 'VII-26', 'label' => 'Revenu ou deficit a repartir entre les associes')
		)
	),

	// The cost-type-to-category binding: the module charge types
	// (COSTTYPE refs of sql/data.sql) join the profile categories,
	// the binding living here so a reclassification year stays a
	// data change. The loan interests come from the stored loan
	// schedule, the COSTTYPE014 lines stay out of the binding to
	// avoid the double count.
	'cost_types' => array(
		'COSTTYPE004' => 'teom',
		'COSTTYPE006' => 'management_fees',
		'COSTTYPE007' => 'pno_insurance',
		'COSTTYPE008' => 'works',
		'COSTTYPE011' => 'taxe_fonciere',
		'COSTTYPE019' => 'legal',
		'COSTTYPE020' => 'legal',
		'COSTTYPE021' => 'diagnostics',
		'COSTTYPE022' => 'pno_insurance',
	),

	// The active mechanisms of the year: a mechanism runs for a
	// year only when the profile of that year lists its stable key.
	'mechanisms' => array(
		'micro_foncier' => array(
			'reference' => 'Art. 32-1 du CGI',
			'parameters' => array('abattement' => 0.30, 'ceiling' => 15000.0),
		),
		'reel_foncier' => array(
			'reference' => 'Art. 31, I, 1 du CGI',
			'parameters' => array('frais_gestion_forfait' => 20.0),
		),
		'csg_crds_foncier' => array(
			'reference' => 'Art. L136-6 et L245-14 du code de la securite sociale, art. 158, 5-0 du CGI',
			'parameters' => array('csg' => 0.092, 'crds' => 0.005, 'total' => 0.172, 'csg_deductible' => 0.068),
		),
		'scpi_ifu_report' => array(
			'reference' => 'Art. 150 et 156-1 du CGI (quote-parts de SCPI)',
			'parameters' => array('forms' => array('2042', '2042SPE')),
		),
		'ifi_annual' => array(
			'reference' => 'Art. 964 et 965 du CGI',
			'parameters' => array('seuil' => 1300000.0),
		),
		'amortissement_lmnp' => array(
			'reference' => 'Art. 39-1-2 du CGI (reel BIC, registre d amortissement)',
			'parameters' => array('modes' => array('lineaire')),
		),
		'meuble_tourisme_classe_micro' => array(
			'reference' => 'Art. 50-0 du CGI, loi n 2024-1039 du 19 novembre 2024',
			'parameters' => array('abattement' => 0.50, 'ceiling' => 77700.0),
		),
		'meuble_tourisme_non_classe_micro' => array(
			'reference' => 'Art. 50-0 du CGI, loi n 2024-1039 du 19 novembre 2024',
			'parameters' => array('abattement' => 0.30, 'ceiling' => 15000.0),
		),
	),
);
