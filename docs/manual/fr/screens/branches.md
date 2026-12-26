---
title: Branches et liens d'approvisionnement
route: setting/branches
permission: settings.branches
summary: Créez des succursales, testez leur lien, et gérez les liens d'approvisionnement gratuits entre entreprises.
---

# Branches et liens d'approvisionnement

**Une succursale est une entreprise à part, avec sa propre base de données, ses
utilisateurs et son stock — pas un point de vente.** Un point de vente est une caisse à
l'intérieur de *cette* entreprise. Une succursale est un autre tenant créé sous celle-ci
; le rapport multi-branches compare les succursales.

**Un groupe paie une fois.** Quand cette entreprise est le siège d'un groupe, une seule
facture couvre le siège et chacune de ses succursales — le tableau de bord affiche cette
facture dans son *bandeau du groupe* (voir [Tableau de bord](help/dashboard)). Une
succursale d'un groupe n'est pas facturée à part.

Cet écran a deux parties.

## Branches

Disponible seulement si votre forfait inclut la fonction **Branches**.

**Ajouter une succursale** crée la nouvelle entreprise et la connexion de son
responsable. Saisissez :

| Champ | Signification |
|---|---|
| Nom | Le nom commercial de la succursale, tel qu'il apparaît sur ses reçus. |
| Adresse de la succursale | Lettres minuscules, chiffres et tirets. Elle devient l'adresse web de la succursale. |
| Nom / e-mail / mot de passe du responsable | La première connexion de la succursale. Le responsable peut changer le mot de passe après connexion. |
| URL de la succursale | Où l'application de la succursale répond. Laissez vide pour utiliser l'adresse de la plateforme. |

Pendant la préparation de la succursale, son statut lit **En préparation…**. Quand elle
est en ligne, la ligne affiche **Actif**.

| Action | Ce qu'elle fait |
|---|---|
| **Tester** | Appelle la succursale et enregistre la dernière vérification réussie. |
| **Renouveler le jeton** | Remplace le jeton du lien immédiatement ; l'ancien cesse de fonctionner. |
| **Suspendre** | La succursale disparaît du rapport multi-branches jusqu'à ce que vous la réactiviez. Ses données ne sont pas touchées. |
| **Supprimer** | Met fin au lien. L'entreprise de la succursale et ses données ne sont pas supprimées. |

> Une succursale suspendue ou injoignable est affichée dans le rapport comme indisponible
> — jamais comme un zéro silencieux.

## Liens d'approvisionnement

**Gratuits pour toute entreprise**, avec ou sans la fonction Branches.

Demandez un lien en saisissant l'**adresse ou l'e-mail du responsable** de l'autre
entreprise. Celui-ci voit une notification sur son tableau de bord la prochaine fois
qu'il se connecte ; en cliquant dessus, il ouvre cet écran à *Demandes reçues*, où il
peut l'accepter ou le refuser. Une fois accepté, le lien apparaît sous *Liens
d'approvisionnement actifs* des deux côtés et chaque côté peut le suspendre ou le
supprimer. Un lien supprimé ou refusé peut être redemandé plus tard.

Une fois le lien actif, chaque côté peut **vendre des marchandises à l'autre depuis la
Caisse** : sélectionnez l'entreprise liée comme client ; la vente terminée crée un bon de
commande dans les bons de commande de l'acheteur, où l'acheteur réceptionne le stock.
Quand l'acheteur réceptionne la commande, il choisit de payer tout de suite ou de solder
plus tard depuis le grand livre fournisseur — la caisse du fournisseur n'en décide pas à
sa place.

Les [transferts de stock](help/stock-transfers) sont autre chose : ils ne se font qu'entre
un siège et ses propres succursales, sans vente et sans paiement.

## Voir aussi

- [Transferts de stock](help/stock-transfers)
- [Rapport multi-branches](help/reports)
- [Paramètres — Points de vente](help/settings-outlets)
