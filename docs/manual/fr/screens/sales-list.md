---
title: Liste des ventes
route: sales/list_sales, sales
permission: sales.view
summary: Toutes les ventes enregistrées, avec leur reçu et les commandes de modification et de suppression.
---

# Liste des ventes

Le registre de tout ce qui a été vendu, filtré par date, point de vente,
vendeur et mode de paiement.

## La liste

| Colonne | Signification |
|---|---|
| N° de vente | Cliquez pour ouvrir le reçu. |
| Date / heure | Quand la vente a été faite. |
| Client | Client de passage ou client nommé. |
| Paiement | Comment elle a été payée (espèces, virement, carte, crédit client, avoir utilisé). |
| Total | Ce que le client a payé ou doit. |
| Vendeur | Qui l'a encaissée. |

**Imprimer** rouvre le reçu. **Modifier** et **Supprimer** n'apparaissent que pour
le **super administrateur** — une vente est une écriture comptable, pas un
brouillon.

## Les cartes de synthèse

Elles répondent à **deux questions différentes**, c'est pourquoi elles ne totalisent
pas le même nombre.

| Groupe | Cartes | Portée |
|---|---|---|
| **Argent reçu aujourd'hui** | Encaissé aujourd'hui · Espèces · Montant carte · Virement bancaire · Règlements reçus | Les paiements **enregistrés aujourd'hui**, quelle que soit la vente qu'ils règlent |
| **Ventes enregistrées aujourd'hui** | Montant total · Remise · Crédit client (impayé) · Total retours · Marge totale | Les lignes des **commandes datées d'aujourd'hui** |

Exemple réel : un client règle aujourd'hui un solde de 2 600 sur une facture du mois
dernier. Le **Total** du jour ne montre que les ventes du jour, tandis qu'**Espèces**
montre ces 2 600 — et **Règlements reçus** les nomme, parce que c'est de l'argent
contre un solde plus ancien. Les deux chiffres sont justes ; ils décrivent deux
choses différentes.

| Carte | Signification |
|---|---|
| **Encaissé aujourd'hui** | Espèces + Virement + Carte réellement reçus aujourd'hui, **moins les remboursements versés**. C'est ce que le tiroir doit contenir. |
| **Vendu à crédit** | Valeur des ventes *du jour* mises sur un compte. Elle ne diminue pas quand le client paie plus tard — le paiement est un règlement, et c'est le solde du client qui porte la dette. |
| **Avoir utilisé** | Le solde existant d'un client qui paie une vente. Aucun argent nouveau, donc ce n'est pas dans Encaissé. |
| **Règlements reçus** | Argent pris aujourd'hui contre des soldes plus anciens. Déjà compris dans Espèces/Virement/Carte — affiché pour que vous voyiez quelle part de la caisse du jour était de la vieille dette. |
| **Total retours** | Valeur des retours du jour (argent rendu). |
| **Marge totale** | Ventes − coût des marchandises, même définition que Profit & Perte. Affichée seulement aux rôles qui ont la permission de marge. |

## Filtres

Plage de dates (avec raccourcis : aujourd'hui, 7 derniers jours, ce mois…), point
de vente, vendeur et mode de paiement. Le dernier jeu utilisé est mémorisé dans ce
navigateur.

**Exporter vers Excel** télécharge les ventes du jour avec le point de vente et les
filtres de recherche affichés à l'écran, avec une ligne de total. Il ne contient
jamais que le point de vente pour lequel l'export est fait.

## Modifier une vente

Modifier rouvre la caisse avec ce panier chargé. Changez les articles, puis
enregistrez.

- Le stock est ajusté correctement dans les deux sens — les anciennes lignes
  reviennent, les nouvelles sortent.
- Les paiements déjà pris sont conservés, sauf si vous les changez, et le solde du
  client suit.
- Chaque modification est écrite dans le journal des **modifications de vente**
  avec qui a changé quoi : une vente modifiée a donc toujours une piste d'audit.

> Modifier une vente, c'est pour de vraies erreurs trouvées le jour même. Un client
> qui rapporte des marchandises relève d'un **Bon de retour**, pas d'une
> modification.

## Supprimer une vente

Super administrateur seulement. La vente, ses lignes et ses paiements sont retirés
et le stock est rétabli. À utiliser pour les saisies de test et les vraies erreurs
— jamais pour « arranger » un retour ni pour embellir les chiffres d'une journée.

## Factures ouvertes

Les paniers en attente ne sont pas des ventes et n'apparaissent jamais ici. Ils
vivent dans [Factures ouvertes](help/opened-bills).

## Voir aussi

- [Factures ouvertes](help/opened-bills)
- [Rapport des ventes](help/sales-report)
- [Bon de retour](help/return-order)
