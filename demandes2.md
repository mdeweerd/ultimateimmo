# Demandes2 — issues GitHub ouvertes : état après revue (2026-12-05)

Croisement des 101 issues de https://github.com/Darkjeff/ultimateimmo/issues
(24 ouvertes) avec `SPECIFICATION.md` et `TODO.md`, revu à la main point par
point.

## À faire (évolutions ouvertes, ni faites ni prévues)

1. **Issue #73 — Photo du bien** : à faire. Une photo principale du bien sur
   la fiche, plus d'autres photos possibles (galerie), pour reconnaître le
   bien visuellement.
2. **Issue #74 — Mensualité et mensualités restantes dans la fiche du bien** :
   à faire, sur la base de l'emprunt (`ImmoLoan` existe avec capital, taux,
   échéancier stocké) : ajouter le montant de la mensualité et le nombre de
   mensualités restantes. Le prix d'acquisition est déjà couvert (registre
   d'amortissement).
3. **Issue #10 — Détails de la fiche location** : date de fin de location,
   durée (nombre + unité), caution (oui/non, montant ou multiple de loyer
   avec/sans charges, type dans un dictionnaire, information), garantie
   (idem), champs obligatoires (date de début, caution, garantie), et
   sélection du propriétaire dans une liste. La spec ne prévoit que
   l'ajustement de la caution côté quittance, pas ces champs sur la fiche
   de location.
4. **Issue #12 — Location à locataires multiples** : supporter plusieurs
   locataires par location (`ULTIMATEIMMO_COLOCATAIRE_DETAILS` n'est qu'un
   texte libre de quittance, pas un vrai co-locataire).
5. **Issue #84 — Masque de calcul des charges locatives d'un immeuble** :
   le demandeur veut, en fin d'année, saisir les charges réelles d'un
   immeuble entier (ex. chauffage collectif), choisir pour chaque logement
   une clé de répartition (surface, nombre d'occupants, etc.), et obtenir
   par clic sur « calculer » le montant dû par chaque locataire ainsi que le
   complément à payer ou le remboursement en cas d'écart avec les provisions
   versées. Le moteur de répartition prévu dans la spec ne concerne que les
   appels de fonds de copropriété répartis entre copropriétaires ; la
   régularisation des provisions existe côté quittance, mais pas ce masque
   de calcul immeuble → locataires.

## En attente de vérification manuelle

- **Issue #11 — Dictionnaire « Formes juridiques des tiers »** : pré-remplir
  à l'installation (ex. « Société Civile Immobilière »). Les pré-remplissages
  prévus concernent les diagnostics, les types de coût et les types de
  compteur. **Statut : en attente** — vérifier manuellement si un
  pré-remplissage de ce dictionnaire existe ou est nécessaire.
- **Issue #14 — Fiche locataire (forme légale, pièce d'identité type/numéro,
  pays émetteur)** : l'utilisateur suppose que c'est réalisable avec les
  ExtraFields. La table `llx_ultimateimmo_immorenter_extrafields` existe, donc
  des attributs supplémentaires sont ajoutables par l'utilisateur.
  **Statut : en attente** — vérifier manuellement que forme légale + n° et
  pays de la pièce d'identité couvrent bien le besoin.

## Fait dans le code mais absent de SPECIFICATION.md

- **Issue #71 — Section cadastrale** : **fait**. Les champs
  `section_cadastrale` et `parcelle_cadastrale` existent sur la fiche du bien
  (`class/immoproperty.class.php:130-131`, `sql/update.sql:52-53`). Ils ne
  figurent pas dans SPECIFICATION.md (seul le cadastre comme source de
  valorisation y est mentionné) → à documenter dans la spec.

## Couvert en substance (à confirmer à l'implémentation)

- **Issue #17 — « 2240 des impôts »** : il n'existe pas de formulaire 2240 en
  France ; le demandeur vise vraisemblablement la **case 224 de la
  déclaration 2044** (travaux de réparation/entretien déductibles des revenus
  fonciers), l'équivalent espagnol étant le modèle 210 (IRNR). La déclaration
  2044 au régime réel est spécifiée avec le registre des travaux (qui/quoi/
  quand, montants HT/TVA/TTC, classification déductible/amortisable) qui alimente
  ses cases → couvert en substance. L'équivalent espagnol (modelo 210) n'est
  pas prévu.
- **Issue #72 — Onglet « plan » du bien** : l'upload d'un plan (image) est
  possible via l'onglet **Documents** du bien (`property/immoproperty_document.php`),
  distinct des références cadastrales. À vérifier manuellement que cela
  répond au besoin (pas d'onglet « plan » dédié).

## Bogues ouverts : à vérifier (avec test-case) et résoudre si avéré

- **Issue #42** : le mail envoyé depuis la fiche quittance part sans la
  pièce jointe (la PJ fonctionne depuis la liste des quittances). Test-case :
  envoyer un mail depuis `immoreceipt_card.php`, vérifier la PJ reçue.
- **Issue #54** : la date de naissance du propriétaire provoque une erreur
  alors que le champ n'est pas obligatoire (voire le supprimer). Test-case :
  créer un propriétaire sans date de naissance, vérifier l'absence d'erreur.
- **Issue #26** : à la création d'une charge locative, la liste des tiers
  proposée contient des **clients** au lieu des **fournisseurs** —
  `cost/card.php?action=create` (ligne ~246) filtre `s.client IN (1,3,2)`
  au lieu de `s.fournisseur = 1`. Test-case : créer une charge locative et
  vérifier que seuls les fournisseurs sont proposés.
- **Issue #19** : taille de police de la quittance non conforme au reste de
  Dolibarr. Test-case : comparer le rendu de la quittance avec une facture
  core.

## Issues ouvertes écartées (déjà couvertes, résolues ou hors périmètre)

- **#3** (module en anglais) : le fallback anglais des traductions est
  documenté et les clés manquantes sont déjà notées.
- **#13** (génération d'un contrat standard) : le bail généré
  (`pdf_bail_vide`) et ses conditions particulières sont spécifiés.
- **#15** (dépenses/travaux d'un bien) : le registre des travaux est prévu.
- **#16** (taxe foncière) : type de coût + part répercutable au locataire
  (`recovery flag`) couverts.
- **#18** (fiche bien : équipements, diagnostics par pays) : couverts.
- **#20** (erreur SQL à l'ajout d'un type de compteur) : ajout via l'onglet
  dictionnaire résolu et smoke-testé.
- **#24** (erreur 500 receipts) : signalement trop vague, couvert par les
  smoke tests généraux.
- **#52** (numéro de quittance en PROVXX) : le pattern `(PROV<id>)` est
  documenté et géré à la validation.
- **#53** (installation « out of the box ») : la procédure d'installation et
  les migrations SQL sont documentées.
- **#40, #70, #143** : sans contenu exploitable, simple question, ou hors
  périmètre du module (lien sponsor du site).
