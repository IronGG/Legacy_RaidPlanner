# Administration du RaidPlanner

## Fonctionnalités

Dans **Administration → Configurer le site → Fonctionnalités**, les admins peuvent activer le **Portail d’accueil**, les **Annonces de la Légion**, **Mon stuff**, le **Journal du Daeva** et le **Bot Discord**. Clique sur **Enregistrer** sous le réglage modifié.

Sur une installation neuve, ces fonctions démarrent désactivées. Lors de la première mise à jour qui introduit ces interrupteurs, Legacy reprend les fonctions déjà utilisées d’après les contenus publiés et les réglages existants. Une fonction sans état ni activité enregistrés démarre désactivée. Les choix déjà enregistrés restent en vigueur après une mise à jour, un redémarrage ou une actualisation des données.

Avec le portail désactivé, les membres arrivent sur les salles et les visiteurs sur la connexion. Les officiers gardent l’aperçu du portail. Désactiver les annonces masque leur page et suspend leur relais Discord. Désactiver **Mon stuff** ferme la page et son actualisation sur le site. Les annonces, les médias et les fiches d’équipement enregistrés restent disponibles après réactivation.

## Journal du Daeva

Active le **Journal du Daeva** dans Fonctionnalités. L’onglet apparaît dans **Activités → Mon espace Daeva** et la bibliothèque de tutoriels est accessible depuis le centre d’aide. La progression et les confirmations sont enregistrées par compte dans SQLite. Le module démarre désactivé sur une installation neuve ou à sa première introduction. Dans **Administration → Configurer les activités → Journal du Daeva**, les officiers peuvent modifier les titres et les textes, choisir les illustrations, réordonner les missions non prioritaires et sélectionner ou ajouter une vidéo WebM/MP4 (24 Mio maximum). L’inscription et la liaison Discord restent prioritaires. Désactiver une mission la retire du parcours obligatoire tout en laissant son tutoriel accessible dans l’aide. Les tutoriels complémentaires peuvent être masqués séparément. Les vidéos sont stockées dans `public/assets/journal/`. Les illustrations et les miniatures du journal utilisent le dossier commun `public/assets/Background/`; les images identiques sont partagées. Les vidéos d’origine restent disponibles, et les ressources peuvent être consultées dans Fichiers stockés. Le désactiver masque le journal et conserve les progrès déjà enregistrés. Les missions qui nécessitent Mon stuff ou un règlement publié sont proposées lorsque ces fonctions sont disponibles.

### Qui peut ouvrir une fiche ?

Dans chaque mission ou tutoriel complémentaire, choisis **Accès au contenu**, puis indique si le cadenas doit apparaître. Un élément verrouillé montre uniquement la condition à remplir. Quand tu masques le cadenas, la fiche disparaît des listes. Ces réglages s’appliquent aussi aux liens directs, aux vidéos et à Bunny.

| Accès | Personnes autorisées |
| --- | --- |
| Public | Toute personne, même déconnectée. Les visiteurs peuvent lire sans enregistrer de progression. |
| Compte Legacy inscrit | Tout membre connecté, même en attente de vérification. |
| Compte Discord associé | Membre connecté avec une liaison Discord en cours. Un membre vérifié sans liaison doit également associer son compte. |
| Compte vérifié par un officier | Membre vérifié ou disposant de l’accès complet prévu par Legacy, même sans Discord. |

Les deux premières missions restent publiques, actives, obligatoires et automatiques. Les autres fiches existantes utilisent par défaut le niveau vérifié. Choisis par exemple **Compte Legacy inscrit** pour un guide du profil personnel. Une mission peut rester facultative et se valider manuellement à chaque niveau. Les droits des pages de destination et les conditions des activités restent applicables.

Avant une publication publique, vérifie le texte et la vidéo, notamment si cette vidéo sert aussi à une autre fiche. Une ressource utilisée dans un guide public est lisible par tous via ce guide. Un changement de niveau conserve l’historique des validations. Le compteur inclut les missions obligatoires visibles avec cadenas. La prochaine mission proposée est la première réalisable. Les paramètres sont enregistrés avec le catalogue, sans migration SQLite.

**Créer et organiser le parcours.** Déplie « Ajouter une mission » ou « Ajouter un tutoriel ». La création et la duplication ouvrent une fiche désactivée. Complète le titre, l’objectif, les instructions, l’illustration et la vidéo, puis enregistre avec l’interrupteur actif. Utilise les flèches pour changer l’ordre. L’inscription et la liaison Discord restent actives aux deux premières positions. Le règlement conserve sa confirmation de lecture.

**Choisir la validation.** Une mission obligatoire entre dans la progression. Une mission facultative reste accessible en bonus. Choisis une action reconnue par le site ou la confirmation du membre et indique la page à ouvrir. Une activité déjà réalisée peut valider une nouvelle mission qui la réutilise. Les validations acquises sont conservées lors des modifications. Une copie reçoit un identifiant distinct.

**Retirer et restaurer.** « Supprimer et archiver » retire immédiatement la fiche du parcours et de l’aide. La section Archives permet de retrouver son contenu et les validations du membre. Les médias partagés restent disponibles. La désactivation d’une mission d’origine conserve son tutoriel dans l’aide. Une nouvelle fiche inactive reste en préparation.

![Édition d’une mission, mode de validation et ordre du parcours](assets/docs/journal-gestion.png)

Le catalogue fourni comprend 18 tutoriels vidéo. Les tutoriels complémentaires de la checklist, de la progression raid,
des archives, des signalements et des commandes Discord restent consultables après le parcours. Pour accueillir les
nouveaux arrivants sur Discord, partage le lien public du tutoriel Les premiers pas en Atréia (chemin
/journal_aide.php?tutorial=creation-compte) lorsque le journal est activé.

## Importer le recensement de l'Excel

`seed/membres.json` (hors git) contient les membres de l'Excel. Il est importé tout seul à la création de la base.
Pour le refaire à partir de l'Excel (onglet « Membres ») : `python tools/excel_vers_json.py` (Python 3 + `pip install openpyxl`).
Pour l'importer dans une base qui existe déjà (par exemple sur le serveur), en SSH :

```bash
php bin/import.php --dry-run   # montre ce qui sera ajouté
php bin/import.php             # ajoute les membres absents, sans toucher aux comptes existants
php bin/sync.php               # lie leurs personnages en jeu (GS, CP, classe)
```

Envoie `seed/membres.json` sur le serveur juste pour l'import, puis supprime-le.

## Permissions

| | Membre | Raid lead | Officier | Admin |
|---|---|---|---|---|
| Rejoindre les salles, modifier son propre profil | Oui | Oui | Oui | Oui |
| Gérer **toutes** les salles (créer, modifier, déplacer, retirer, terminer) | Seulement les siennes | Oui | Oui | Oui |
| Consulter le profil des autres membres et leurs signalements (pas activé, hors légion…) | Non | Oui, sans rien modifier | Oui | Oui |
| Modifier les autres membres, reset, listes du site | Non | Non | Oui | Oui |
| Donner ou retirer le rang de raid lead | Non | Non | Oui | Oui |
| Retirer de la légion, réinitialiser l'accès | Non | Non | Membres et raid leads | Membres, raid leads et officiers |
| Donner ou retirer le rang d'officier | Non | Non | Non | Oui |
| Nommer d'autres admins | Non | Non | Non | Oui |
| Organiser les wars (troupes, publication) | Non | Non | Oui | Oui |

Les rangs se changent dans le profil du membre, section **Permissions** (visible seulement des officiers ; on ne
peut pas changer ses propres permissions). Un officier n'agit jamais sur un autre officier ni sur un admin,
et un admin n'agit pas sur un autre admin : pas de retrait de la légion, pas de code de réinitialisation (il permettrait
de prendre le compte), pas de changement de rang.

Il peut y avoir plusieurs **admins**. Le premier est désigné par `php bin/install.php Pseudo`. Ensuite, un admin
en nomme d'autres depuis leur profil (bouton « Nommer admin », avec confirmation) ; il garde son rang. Le membre
doit avoir activé son profil. Retirer le rang d'un admin (il reste officier) se fait en SSH :
`php bin/install.php --retirer Pseudo`, refusé pour le dernier admin. `php bin/install.php` avec son propre pseudo sert
aussi à retrouver l'accès, car personne ne peut réinitialiser celui d'un admin depuis le site.

**Vérification des comptes.** Un membre ou un raid lead non vérifié peut consulter l’accueil, son profil, les paramètres de son compte, les pages publiques et les étapes autorisées du Journal. Les autres pages le renvoient à l’accueil, où un bloc rouge remplace les prochains événements. Le bot Discord refuse ses inscriptions, /raid, /donjon et les fiches Daeva ; /integration reste ouvert. Les officiers et les admins gardent toujours l’accès complet. Pour vérifier un compte : **Gérer la Légion → Comptes à vérifier**, ou la case « Compte vérifié » du profil (rang supérieur requis). Changer ou retirer son personnage principal remet le compte en attente de vérification.

Chaque membre porte le tag de son rang le plus élevé : « Admin », « Officier » ou « Raid lead ». Helper,
shot caller et « clear cette semaine » sont des choix du joueur, dans « Ce que je propose ».

## Premiers pas

1. `php bin/install.php TonPseudo` te passe admin et affiche un code d'activation.
2. Active ton compte avec ce code, puis va dans **Officiers**.
3. Pour chaque membre importé, clique **Générer un code** et envoie-le en MP sur Discord avec le lien de
   `activate.php`. Les nouveaux joueurs peuvent aussi s'inscrire eux-mêmes via **S'inscrire**.
4. Le reset hebdomadaire (« clear cette semaine » remis à non pour tous) est automatique chaque mercredi à 10:00
   (`weekly_reset_day` et `weekly_reset_time` dans `config.php`). **Officiers > Faire le reset maintenant** reste
   disponible au besoin.

## Personnaliser

- `config.php` : nom de la légion, fuseau horaire, tailles par défaut, durées proposées, une salle à la fois,
  qui peut créer une salle, fréquence de rafraîchissement.
- **Officiers > Listes du site** : classes (avec leur icône), rôles (couleur, alerte si absent d'un groupe), étapes du raid,
  objectifs, niveaux de connaissance. Ajouter, renommer (les profils et salles suivent), réordonner, masquer, supprimer
  (si inutilisée). Les icônes de classe fournies sont génériques : envoie tes propres images (PNG, JPG, WebP, GIF) depuis cette page.
- `public/assets/app.css` : couleurs générales (variables en haut du fichier).

## Actualisation de Mon stuff

Ouvre **Administration → API AION 2 → Délais d’actualisation de l’équipement**. Les deux valeurs sont exprimées en secondes. Le réglage **Par personnage** est de **300 s** par défaut et peut aller jusqu’à **3 600 s**. Le réglage **Par compte** est de **30 s** par défaut et peut aller jusqu’à **600 s**. Enregistre les délais pour les prochaines demandes.

![Les réglages administrateur du délai par personnage et du délai commun à tous les personnages du compte.](assets/docs/daeva-stuff-delais.png)

PHP applique les deux délais et empêche les actualisations simultanées d’un même personnage. Les délais et les fiches sont stockés dans SQLite. Ils restent applicables après un rechargement, une reconnexion ou un changement de personnage. La consultation de la fiche et les changements d’onglet utilisent les données enregistrées. Les visites seules ne déclenchent pas de récupération AION 2.

| Route AION 2 | Données récupérées |
|---|---|
| Adresse des fiches configurée, par défaut `/api/character/info` | Caractéristiques du personnage, titres et liste des tableaux Daevanion |
| `/api/character/equipment` | Équipement, Arcanas, compétences, apparences, ailes et familier |
| `/api/character/equipment/item` | Fiche de l’objet équipé, améliorations, sertissages et bonus |
| `/api/character/daevanion/detail` | Nœuds et bonus du tableau sélectionné pendant la récupération |

Une actualisation manuelle charge d’abord les données générales, puis récupère les fiches détaillées par étapes. Chaque requête est limitée au délai configuré pour une fiche, plafonné à **6 secondes** dans Mon stuff. La pause configurée entre les appels AION 2 est appliquée pendant la récupération. En cas de panne ou de réponse **HTTP 429**, la récupération s’interrompt et les dernières données valides restent consultables. Un résultat partiel ne remplace pas la date de la dernière actualisation réussie.

## Données personnelles et git

Les informations sur les membres ne sont jamais versionnées (voir `.gitignore`) :
`data/` (la base), `seed/membres.json` (le recensement importé de l'Excel), les icônes envoyées,
les exports CSV, les sauvegardes `.sqlite` et les fichiers `.xlsx` ou `.zip`.

- `seed/membres.example.json` contient deux exemples de membres :
  copie-le en `seed/membres.json` pour tester l'app sur une base vide.
- `seed/membres.json` ne sert qu'au tout premier lancement (création de la base). Sur un serveur déjà installé,
  il n'est plus utile.
- Avant un `git add`, vérifie avec `git status` qu'aucun de ces fichiers n'apparaît.

## Protection des données (LPD)

La page `confidentialite.php`, liée en bas de chaque page et depuis l'inscription et l'activation, est la déclaration
de protection des données du site. Elle est lisible sans connexion, mais les moteurs de recherche ne l'indexent pas.
Le responsable et l'adresse de contact affichés sont gardés hors de git, dans `data/privacy.php`. Pour les créer ou
les changer, sur le serveur : `php bin/privacy.php "Nom affiché" adresse@exemple.ch` (sans argument : affiche les valeurs).
Tant qu'ils manquent, la page l'indique aux admins. La date de mise à jour est en haut de `public/confidentialite.php`.
Si le site change ce qu'il collecte ou à qui il envoie des données (nouveau service, nouveau champ), mets la page à jour.

Nettoyage automatique, une fois par jour (déclenché par les visites, comme les sauvegardes) :

- **Comptes inactifs** : un compte sans visite depuis `inactive_purge_days` jours (180 par défaut) est supprimé avec
  ses données, comme une suppression depuis le profil. Les admins ne sont jamais concernés. Le délai part de la mise en
  service : aucun compte n'est supprimé avant 180 jours après le premier déploiement de cette fonction. `0` désactive la purge.
- **Adresses IP** des tentatives de connexion : effacées une fois le délai anti-abus (15 minutes) écoulé.

La page annonce que les sauvegardes manuelles (par exemple `avant-poivre`) sont supprimées quand elles ne servent plus :
pense à les effacer de `data/backups/` après une maintenance réussie.
