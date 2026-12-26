---
title: Vendre hors ligne (file d'attente et appareils de caisse)
route: pos/devices, pos/offline_queue, pos/offline_imports, pos/offline_conflicts
summary: Quand internet tombe, la caisse continue de vendre — les ventes sont gardées sur l'appareil et s'envoient d'elles-mêmes au retour de la ligne. Voici où les voir, les synchroniser, et quelles caisses ont signalé.
---

# Vendre hors ligne (file d'attente et appareils de caisse)

Une caisse **ne s'arrête pas** de vendre quand internet tombe. La vente est enregistrée
sur l'appareil, un reçu est imprimé pour le client, et la vente s'envoie d'elle-même dès
le retour de la ligne. Rien n'est à retaper, et aucune vente n'est perdue.

La barre du haut de la caisse montre l'état :

| Pastille | Signification |
|---|---|
| *(rien)* | En ligne, et chaque vente a atteint le serveur. |
| **Caisse hors ligne** (ambre) | La ligne est coupée. Les ventes sont gardées sur cet appareil. |
| **NON SYNCHRONISÉ** avec un nombre (émeraude) | De nouveau en ligne, et autant de ventes sont encore en cours d'envoi. |

## Ce qui est suspendu hors ligne

Certaines règles d'argent ont besoin du serveur pour être sûres ; elles sont donc
refusées hors ligne et la caisse dit pourquoi :

- **Ventes à crédit** (Crédit) — le solde du client ne peut pas être vérifié.
- **Acomptes clients** — le solde de l'acompte serait périmé.
- **Cartes cadeaux** — le solde de la carte ne peut pas être vérifié.
- **Reprendre une facture ouverte** — les factures ouvertes n'existent que sur le
  serveur.

Les ventes en espèces, par virement et par carte continuent normalement. Tout le reste de
l'écran continue de fonctionner, y compris le catalogue en cache et la recherche de
clients.

## En attente de synchronisation (`/pos/offline_queue`)

Ce qui est encore gardé sur **cet appareil**. Ouvrez-le depuis la caisse quand la pastille
affiche un nombre.

- Chaque ligne est une vente en file avec sa **référence hors ligne** et son total.
- **Synchroniser maintenant** envoie tout immédiatement — la caisse le fait aussi d'elle-
  même sur une minuterie et dès le retour de la ligne.
- **Exporter la file** écrit la file dans un fichier. Gardez-le si cette machine va être
  remplacée ou vidée : les ventes n'existent que dans ce navigateur jusqu'à leur envoi.
- N'effacez **pas** les données du navigateur d'une caisse qui garde des ventes.

Une ligne en échec reste dans la liste avec la raison donnée par le serveur
(**Réessayer** la relance).

## Imports hors ligne (`/pos/offline_imports`)

Chaque vente enregistrée pendant qu'une caisse n'avait pas internet, une fois qu'elle a
atteint le serveur — avec l'appareil, la référence hors ligne et l'heure d'arrivée.

- **Importé** — écrite comme une vente normale.
- **Doublon** — la même référence hors ligne est arrivée deux fois ; une seule vente a été
  écrite (c'est le filet de sécurité, pas une erreur).
- **Erreur** — le serveur l'a refusée ; le message dit pourquoi.

Un **drapeau** jaune signifie que la vente demande un coup d'œil :

| Drapeau | Ce qui s'est passé |
|---|---|
| Stock devenu négatif | L'article s'est épuisé pendant que la caisse était hors ligne. |
| Horloge de l'appareil incorrecte | L'horloge de la caisse n'était pas d'accord avec le serveur ; la vente est datée à son arrivée. |
| Crédit accordé hors ligne | Une vente à crédit est passée sur un vieux cache — vérifiez le solde du client. |
| Acompte utilisé hors ligne | Un acompte a été utilisé hors ligne — vérifiez l'acompte du client. |

## Conflits (`/pos/offline_conflicts`)

Les imports hors ligne qui ont été écrits **avec un drapeau** — la même liste que
ci-dessus, filtrée sur ceux qui demandent une attention. Rien ici n'est abandonné en
silence.

## Appareils de caisse (`/pos/devices`)

Chaque caisse qui a ouvert le point de vente, et quand elle a signalé pour la dernière
fois.

- Une caisse s'enregistre la première fois qu'elle ouvre le point de vente.
- **Vu pour la dernière fois** / **Dernière synchro** vous disent si une caisse parle
  encore au serveur ; une caisse qui cesse de signaler signifie que les chiffres de la
  journée peuvent être incomplets.
- **Renommer** donne à la caisse un nom que vous reconnaissez (« Comptoir principal »).
- **Retirer** sort une caisse de la liste (la raison est gardée comme note d'audit). Une
  caisse retirée ne peut pas pousser de file. **Rétablir** la remet.
- Une caisse s'affiche comme **Ne signale plus** après le nombre de minutes indiqué à
  l'écran (15 par défaut, réglé dans les paramètres).

## Voir aussi

- [Caisse](help/pos)
- [Factures ouvertes](help/opened-bills)
- [Modifier une vente et journal des modifications](help/sale-edit-audit)
