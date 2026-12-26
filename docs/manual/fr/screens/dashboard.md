---
title: Tableau de bord
route: dashboard, dashboard/out_of_stock, dashboard/low_stock, dashboard/expiring_soon, dashboard/top_performing
permission: dashboard.view
summary: Le premier écran après la connexion — la journée d'un coup d'œil, et ce qui demande votre attention.
---

# Tableau de bord

Ce qui se passe aujourd'hui, et ce qui va mal tourner. Rien sur cet écran ne
modifie la comptabilité ; il ne fait que lire.

## Les cartes du haut

| Carte | Signification |
|---|---|
| **Ventes du jour** | Valeur des ventes enregistrées aujourd'hui, tous les points de vente que vous voyez. |
| **Achats du jour (entrées)** | Stock reçu ou acheté aujourd'hui. |
| **Dépenses** | Argent dépensé aujourd'hui. |
| **Règlements / Trésorerie** | Argent versé par les clients contre leur solde aujourd'hui. |
| **Retours** | Marchandises retournées aujourd'hui. |
| **Dû au fournisseur** | Ce que vous devez encore aux fournisseurs, et le dernier paiement effectué. |

Les montants s'affichent d'abord masqués (••••••). Un bouton **Afficher la
valeur / Masquer la valeur** à côté du titre *Tableau de bord* révèle ou masque
**tous** les chiffres de la page d'un seul geste — le tableau de bord peut ainsi
rester ouvert sur un comptoir sans montrer la recette aux clients, et un appui
le rétablit avant que vous ne le lisiez.

Le choix de les masquer ou non au chargement appartient à l'entreprise :
*Paramètres → Profil de l'entreprise → Masquer les chiffres du tableau de bord au
chargement*. Le bouton fonctionne dans les deux cas.

Sur un téléphone, les quatre cartes du jour deviennent quatre **onglets** —
touchez un onglet pour voir cette carte. Le haut de l'écran reste court et les
alertes de stock restent atteignables sans faire défiler quatre cartes.

> Les grands chiffres sont **par point de vente**. Un responsable voit son propre
> point de vente ; le super administrateur les voit tous.

## Les listes en dessous

| Liste | Ce qu'il faut en faire |
|---|---|
| **Rupture de stock** | Recommander tout de suite. Un caissier ne vend pas ce qui n'est pas là. |
| **Stock faible** | Recommander cette semaine. Le seuil se règle dans le profil de l'entreprise. |
| **Expire bientôt** | Seulement si le suivi des dates de péremption est actif : vendez ou retournez ceux-ci d'abord. |
| **Articles les plus vendus** | Ce qui rapporte vraiment — gardez-en en stock. |
| **Connectés aujourd'hui** | Qui est en service, et à quelle heure il s'est connecté. |

## Notifications

La cloche de la barre de menu liste tout ce que le système a signalé : stock
faible, une commande en ligne en attente, un paiement à confirmer, une vente
modifiée. Appuyez dessus pour lire, ou **Tout voir** pour la liste complète. Un
administrateur reçoit en plus une fenêtre de résumé à sa première connexion de
la journée.

Quand une autre entreprise vous demande un **lien d'approvisionnement**, un
bandeau en haut du tableau de bord et une entrée dans cette fenêtre le signalent.
Cliquez sur l'un ou l'autre pour ouvrir *Paramètres → Succursales* et accepter
ou refuser la demande.

Quand une entreprise liée vous vend des marchandises depuis sa caisse, le tableau
de bord affiche un bandeau **Approvisionnement reçu** avec un bouton
**Réceptionner**. Il ouvre l'écran de réception du bon de commande, où vous
ajoutez le stock et choisissez de payer le fournisseur maintenant ou plus tard.

## Erreurs fréquentes

- Lire **Ventes du jour** comme un bénéfice. C'est le chiffre d'affaires ; le
  coût des marchandises est dans **Profit & Perte**.
- Croire qu'un graphique vide signifie « pas de données » — les chiffres sont
  masqués tant que vous n'avez pas appuyé sur **Afficher la valeur**.
- Ignorer **Stock faible** jusqu'à ce que le rayon soit vide.

## Qui peut faire quoi

| Action | Permission |
|---|---|
| Ouvrir le tableau de bord | `dashboard.view` |
| Voir la marge brute | `dashboard.gross_margin` |

## Voir aussi

- [Rapport des ventes](help/sales-report)
- [Rapport du jour](help/daily-report)
- [Lire les chiffres](help/read-the-numbers)

## L'avis d'abonnement

Si la plateforme a émis une facture pour votre abonnement, cet écran s'ouvre avec
une carte colorée en haut : le numéro de facture, le montant et la date
d'échéance, avec un bouton **Voir et payer** qui ouvre *Abonnement et
facturation*. La carte passe au rouge une fois la date dépassée.

**Activer les alertes** permet à votre navigateur d'afficher le même message sous
forme de notification sur le téléphone — une par jour et par facture, et seulement
après avoir appuyé sur le bouton. La carte disparaît dès que la facture est
réglée.

## Le bandeau du groupe (siège)

Quand cette entreprise est le **siège d'un groupe de sociétés**, le tableau de
bord porte une carte de plus — et une entreprise indépendante ne la voit jamais :

| Ce qu'elle montre | Ce que cela veut dire |
|---|---|
| **N succursales** | Combien d'entreprises se trouvent sous ce siège. Une succursale est une entreprise à part entière : sa propre base de données, ses utilisateurs et son stock — ce n'est pas un point de vente |
| **Prochaine facture du groupe** | Le numéro de facture, le montant encore dû et l'échéance (ou depuis combien de temps elle est en retard). Une seule facture couvre le siège **et** toutes ses succursales |
| **Payée** / **Non payée** | Si la période est réglée. *Payée* veut dire que rien n'est ouvert et que la période court encore |
| **Facturation et forfait** | Ouvre *Abonnement et facturation*, où la facture du groupe se paie |

Si rien n'a encore été facturé, la ligne le dit et affiche la fin de la période en
cours — rien n'est dû dans ce cas.

Le bandeau ne lit que les registres de la plateforme ; il ne touche jamais à vos
propres comptes. Rattacher ou retirer une succursale est une action de
l'opérateur dans la console, pas quelque chose qu'une boutique fait elle-même
(voir [Succursales et liens de fourniture](help/branches)).
