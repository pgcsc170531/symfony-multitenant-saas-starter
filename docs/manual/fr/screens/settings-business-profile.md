---
title: Paramètres — Profil de l'entreprise
route: setting/business_profile, setting/system_setting
permission: settings.business_profile
summary: L'identité de l'entreprise et les interrupteurs qui changent le comportement de tout le système.
---

# Profil de l'entreprise

L'écran qui décide de ce que fait le logiciel. Tout ici touche chaque utilisateur : il
est donc réservé aux administrateurs.

## Le premier lancement

Une boutique toute neuve arrive ici au lieu du tableau de bord. La page le dit en haut,
et son bouton lit **Terminer la configuration** plutôt que **Enregistrer** : l'appuyer
enregistre le profil et vous dépose sur le tableau de bord. Rien d'autre n'est bloqué —
le menu fonctionne tout du long, vous pouvez donc d'abord ajouter des produits ou des
utilisateurs si vous préférez.

Une fois le profil enregistré, la page se comporte comme un écran de paramètres normal
et vous renvoie sur elle-même.

## La couleur d'accent

Une couleur, utilisée pour le repère de la barre latérale, les boutons principaux et
les liens ; tout le reste reste gris neutre. Elle est enregistrée avec l'entreprise,
donc chaque boutique peut avoir la sienne — et une valeur qui n'est pas une vraie
couleur `#RRGGBB` est refusée plutôt qu'enregistrée, parce qu'une couleur cassée
casserait chaque contrôle de chaque page.

## Identité

| Champ | Où il apparaît |
|---|---|
| **Nom de l'entreprise** | Barre latérale, écran de connexion, en-tête de la caisse, reçus |
| **Logo** | Reçus, factures, les pages imprimées de ce manuel |
| **Nom du propriétaire, téléphone, adresse** | Documents imprimés |
| **Devise, taxe** | Chaque montant et chaque colonne de taxe |

**Logo :** JPG, PNG ou JPEG de moins de 5 Mo. Choisir un fichier remplace le logo de la
boutique à l'enregistrement ; laisser la case vide garde le logo actuel exactement tel
qu'il est. Un envoi qui n'est pas une image, ou trop lourd, est refusé avec le motif
(rien n'est enregistré à moitié).

> Les icônes propres au logiciel (l'icône d'onglet, l'icône d'application installée)
> sont générées à part et ne viennent jamais du logo que vous envoyez ici — et cet
> écran n'y touche jamais.

## Interrupteurs qui changent le comportement

| Réglage | Effet quand il est activé |
|---|---|
| **Type d'entreprise** | Montre ou cache des groupes entiers de fonctions (péremption en pharmacie, prix de gros, coût de fonctionnement du restaurant…). |
| **Modèle de prix** | Quels champs de prix le formulaire produit propose, et sur lequel la caisse vend. |
| **Suivi des dates d'expiration** | Ajoute les dates d'expiration aux produits et la liste *Expire bientôt*. |
| **Remises** | Autorise la caisse à appliquer des remises, tout court. |
| **Vente en lots (ensembles)** | Ajoute le menu Ensembles et les tuiles d'ensemble sur la caisse. |
| **Mode restaurant** | Ajoute Coût de fonctionnement. |
| **Seuil de stock faible** | Quand le tableau de bord commence à vous alerter. |
| **Boutique en ligne** | Active la boutique côté client, avec ses options de livraison et de stock. |
| **Caisse hors ligne** | Laisse la caisse mettre les ventes en file quand Internet tombe. |
| **Masquer les chiffres du tableau de bord au chargement** | *Oui* garde les cartes d'argent masquées jusqu'à ce que quelqu'un appuie sur l'œil. *Non* montre chaque chiffre dès l'ouverture du tableau de bord. |

> L'interrupteur du tableau de bord est un défaut, pas un verrou : celui qui regarde
> peut toujours appuyer sur l'œil d'une carte pour révéler ou cacher ce chiffre-là.

> Éteindre un interrupteur cache la fonction ; il ne supprime pas les données derrière.
> Le rallumer ramène les données.

## Langue et format

- **Langue par défaut** — anglais, français ou arabe. L'arabe bascule toute l'interface
  de droite à gauche.
- **Format de date** — utilisé sur chaque écran et chaque document.
- **Fuseau horaire** — détermine ce que « aujourd'hui » veut dire pour chaque rapport.

## Erreurs fréquentes

- Changer le fuseau horaire en pleine journée : les chiffres du jour bougent d'une heure
  de ventes.
- Éteindre la Caisse hors ligne alors que des caisses fonctionnent hors ligne : les
  ventes en file se synchronisent encore, mais les nouvelles sont refusées.
- Envoyer un logo fait surtout de texte blanc : il disparaît sur un reçu blanc. Faites
  un essai d'impression.

## Voir aussi

- [Installer une nouvelle entreprise](help/setup-new-business)
- [Paramètres — Utilisateurs](help/settings-users)
- [Paramètres — Rôles](help/settings-roles)
