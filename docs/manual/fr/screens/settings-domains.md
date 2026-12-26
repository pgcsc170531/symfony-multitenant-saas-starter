---
title: Domaines
route: setting/domains
permission: settings.business_profile
summary: Mettez votre propre domaine sur la boutique — l'enregistrement DNS à créer, la vérification, et l'adresse principale.
---

# Domaines

Votre boutique répond toujours à son **adresse Salepoint** (`votre-boutique.salepoint.ng`).
Cet écran met **votre propre domaine** par-dessus — `boutique.exemple.com` — sans que
personne d'autre n'ait rien à faire pour vous.

## Votre adresse Salepoint

Toujours active, jamais retirée. C'est l'adresse qui continue de fonctionner quoi qu'il
arrive au DNS de votre domaine.

## Ajouter un domaine

Saisissez le domaine que vous possédez (un lien collé convient : `https://boutique.exemple.com/`
est compris) puis **Ajouter un domaine**. Le domaine est ajouté comme **En attente de
DNS** — il ne **sert pas encore** votre boutique, personne n'atterrit donc sur une page
à moitié fonctionnelle.

Trois refus, chacun avec sa propre phrase :

| Message | Ce qu'il signifie |
|---|---|
| *Cela ne ressemble pas à un domaine* | Ce doit être un nom d'hôte avec un point : `boutique.exemple.com` |
| *Cette adresse appartient à Salepoint* | Une adresse Salepoint ne peut jamais être votre domaine |
| *Ce domaine est déjà rattaché à un autre business* | Un domaine appartient à un seul business |

## Ce qu'il faut mettre dans votre DNS

Sous le domaine, l'écran montre **un enregistrement** à créer chez votre fournisseur de
domaine :

| Type | Nom | Valeur |
|---|---|---|
| `CNAME` | `shop` | `votre-boutique.salepoint.ng` |
| `A` | `@` | l'adresse IP du serveur (pour un domaine racine comme `exemple.com`) |

Appuyez sur **Copier** pour la ligne exacte, ou envoyez les trois lignes au support de
votre fournisseur — il l'ajoute pour vous.

## Vérifier

Appuyez sur **Vérifier maintenant** (la plateforme vérifie aussi toutes les quelques
minutes). Nous disons ce que nous avons vu :

- **Le domaine répond correctement** — il est en ligne ;
- *Le domaine pointe vers …, pas vers nous pour l'instant* — l'enregistrement existe
  mais pointe ailleurs ;
- *Aucun enregistrement DNS trouvé pour ce domaine pour l'instant* — le DNS peut prendre
  quelques heures.

Un domaine qui répondait puis cesse de répondre pendant trois vérifications de suite
s'affiche **Ne répond pas**, et la boutique revient à son adresse Salepoint jusqu'à ce
qu'il réponde de nouveau.

## Le cadenas (HTTPS)

Vous n'achetez, ne téléversez ni ne collez rien : le certificat est émis pour vous la
première fois que votre domaine répond en HTTPS, en général quelques minutes après que le
nom a commencé à fonctionner. À côté du domaine vous verrez l'une de ces étiquettes :

| Étiquette | Ce qu'elle signifie |
|---|---|
| **Sécurisé (HTTPS)** | Le cadenas est en place — les clients peuvent acheter sans avertissement du navigateur |
| **Certificat en attente** | Le nom fonctionne ; le certificat est en route. Rien à faire qu'attendre |
| **Aucun certificat** | Il n'est pas arrivé. Rien n'est perdu — votre adresse Salepoint sert toujours la boutique. Donnez le nom de domaine au support et il le redemandera |

## L'adresse principale

Une fois un domaine actif, **Faire de ce domaine l'adresse principale** en fait celle
utilisée dans les liens, les e-mails et les pieds de page imprimés. Votre adresse
Salepoint continue de fonctionner, mais un visiteur qui la tape est renvoyé vers
l'adresse principale — et seulement une fois le cadenas en place, pour que personne ne
soit jamais redirigé vers une adresse que son navigateur signalerait.

## Voir aussi

- [Paramètres — Profil de l'entreprise](help/settings-business-profile)
- [Branches et liens d'approvisionnement](help/branches)
