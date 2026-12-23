# Plugin Galette Courses - Mode d'emploi

## Lexique

| Terme utilise dans le plugin | Equivalents selon votre association |
| ------------------------------ | ------------------------------------- |
| **Moniteur** | Entraineur, coach, educateur, formateur, intervenant, animateur |
| **Evenement** | Cours, entrainement, competition, stage, atelier, activite |
| **Seance** | Occurrence, creneau, session, date |
| **Inscription** | Reservation, participation, engagement |
| **Pseudo** | Surnom, nom d'usage, nom du chien (club canin), nom de scene |

Le terme **Moniteur** designe dans le plugin toute personne encadrant une seance. Selon votre contexte, il peut s'agir d'un entraineur sportif, d'un coach, d'un educateur canin, d'un formateur ou de tout autre responsable de groupe assumant ce role.

---

## Presentation

Le plugin **Galette Courses** ajoute a Galette la gestion de cours, entrainements et evenements sportifs avec inscription en ligne des adherents. Il permet de :

- Creer et gerer des evenements (entrainements, competitions, stages, decouvertes...)
- Planifier des seances (occurrences concretes avec date et horaire)
- Permettre aux adherents de s'inscrire/desinscrire en ligne
- Suivre la jauge de remplissage en temps reel
- Restreindre l'acces par groupe d'adherents
- Definir un delai de fermeture des inscriptions avant la seance
- Envoyer des notifications email avec lien de desinscription personnalise

### Architecture Evenement / Seance

Un **Evenement** est la fiche descriptive : nom, type, lieu, capacite, prix, restrictions.
Une **Seance** est une occurrence concrete de cet evenement avec une date et un creneau horaire precis.

Les inscriptions se font toujours sur une **Seance**, jamais directement sur un Evenement.

Pour un evenement ponctuel, une seance unique est creee automatiquement a la creation de l'evenement.

---

## Installation

### Prerequis

- Galette >= 1.3.0 (branche `dev-galette-1.3`, version plugin `0.7.1`). La branche `main`, abandonnee, reste sur Galette 1.2.0.
- PHP >= 8.2 (compatible 8.2, 8.3, 8.4, 8.5)
- MySQL / MariaDB

### Procedure (nouvelle installation)

1. Copier le dossier `galette-plugin-courses` dans `galette/plugins/`
2. Appliquer le schema SQL principal :

   ```bash
   mysql -u galette -p galette < galette/plugins/galette-plugin-courses/scripts/mysql.sql
   ```

   (ou `scripts/pgsql.sql` sous PostgreSQL). Ce fichier cree l'integralite du
   schema a jour : aucune migration supplementaire n'est a appliquer.

3. Se connecter a Galette en tant qu'administrateur
4. Verifier que les menus **Mes inscriptions** et **Gestion des inscriptions** apparaissent dans la barre laterale

### Mise a jour d'une installation existante

Le plugin declare desormais une version de schema (`dbver`) que Galette suit dans
sa table `galette_plugins`. Deux cas se presentent.

**Cas 1 — l'installation a deja une ligne de version.** Galette detecte l'ecart,
marque le plugin **« mise a jour necessaire »** et le **desactive** : ses menus
disparaissent et ses pages repondent 404. Un administrateur se rend dans
**Configuration › Plugins** et lance la mise a jour de la base de *Galette
Courses* ; Galette joue alors les scripts `scripts/upgrade-to-<version>-mysql.sql`
(ou `-pgsql`) manquants, et le plugin se reactive. A faire apres chaque
deploiement qui change la version de schema (par exemple 0.4 -> 0.5,
disponibilites des moniteurs).

> **Attention au choix de la version precedente.** L'assistant demande quelle
> version etait installee et ne joue **que les scripts au-dessus**. Choisir la
> version reellement en place (celle de la ligne `galette_plugins`, a noter
> avant la mise a jour), jamais une plus recente : choisir 0.5 alors que la base
> etait en 0.4 saute `upgrade-to-0.5` et la table des disponibilites manque
> (« Une erreur est survenue » en declarant une disponibilite). En cas de
> doute, rejouer le script manquant depuis phpMyAdmin : les scripts utilisent
> `IF NOT EXISTS` et sont rejouables.

**Cas 2 — l'installation est anterieure a l'introduction de `dbver`** (pas de
ligne dans `galette_plugins`). C'est le cas de toutes les installations mises a
jour depuis une version anterieure du plugin. Galette inscrit alors la version
courante **sans jouer aucune migration** : la base est declaree a jour alors que
son schema ne l'est pas. Les pages s'affichent normalement, mais la premiere
creation d'evenement echoue avec une erreur du type
`Unknown column 'allow_registration_without_instructor'`.

Dans ce cas, appliquer une fois le script de rattrapage :

```bash
mysql -u galette -p galette < galette/plugins/galette-plugin-courses/scripts/manual-catchup-0.2-mysql.sql
```

Sous PostgreSQL :

```bash
psql -U galette -d galette -f galette/plugins/galette-plugin-courses/scripts/manual-catchup-0.2-pgsql.sql
```

Ce script est **idempotent** : il verifie chaque colonne, table et index avant
d'agir, et peut donc etre lance sans risque, y compris sur une base deja a jour
ou en cas de doute sur les migrations deja appliquees. Il ne supprime rien.
Faire malgre tout une sauvegarde au prealable.

> **Prefixe de tables** : les scripts de rattrapage utilisent le prefixe
> `galette_`. Si l'installation en utilise un autre (`PREFIX_DB`), remplacer
> `galette_` par ce prefixe dans le fichier avant de l'executer.

### Tables creees

| Table | Description |
| ------- | ------------- |
| `galette_courses_types` | Types d'evenements (7 types pre-remplis) |
| `galette_courses_events` | Evenements |
| `galette_courses_events_groups` | Restrictions par groupe |
| `galette_courses_slots` | Creneaux horaires des evenements |
| `galette_courses_sessions` | Seances (occurrences avec date) |
| `galette_courses_session_instructors` | Moniteurs assignes aux seances |
| `galette_courses_registrations` | Inscriptions des adherents |
| `galette_courses_waitlist` | Liste d'attente |
| `galette_courses_preferences` | Preferences globales du plugin |
| `galette_courses_mail_templates` | Modeles d'emails personnalisables |
| `galette_courses_member_preferences` | Preferences par membre (notifications, code de desabonnement) |
| `galette_courses_pending_notifications` | Queue du récapitulatif quotidien des invitations moniteur (Phase 36) |

---

## Roles et permissions

Le plugin utilise les roles Galette existants. Chaque fonctionnalite est accessible selon le niveau de l'utilisateur :

| Fonctionnalite | Membre | Responsable de groupe | Staff | Admin |
| --- | --- | --- | --- | --- |
| Voir les seances | Oui (evenements valides) | Oui | Oui (tous) | Oui (tous) |
| Voir le detail d'un evenement | Oui (valides) | Oui | Oui | Oui |
| S'inscrire / se desinscrire | Oui | Oui | - | - |
| Rejoindre / quitter la liste d'attente | Oui | Oui | - | - |
| Inscrire un membre de son foyer | Oui | Oui | - | - |
| Voir "Mes inscriptions" | Oui | Oui | - | - |
| Exporter en iCal (seance / mes inscriptions) | Oui | Oui | Oui | Oui |
| Gerer ses preferences de notifications | Oui | Oui | Oui | Oui |
| Lister les evenements | - | Oui | Oui | Oui |
| Creer un evenement | - | Oui | Oui | Oui |
| Modifier un evenement | - | Oui (les siens) | Oui | Oui |
| Soumettre pour validation | - | Oui | Oui | Oui |
| Valider / rejeter un evenement | - | - | Oui | Oui |
| Supprimer un evenement | - | - | Oui | Oui |
| Se porter volontaire comme moniteur | - | Oui | - | - |
| Affecter / retirer un moniteur | - | - | Oui | Oui |
| Annuler / reactiver une seance | - | - | Oui | Oui |
| Fermer / rouvrir une seance | - | - | Oui | Oui |
| Modifier une seance (date, horaire, capacite) | - | - | Oui | Oui |
| Inscrire un membre par procuration | - | Oui | Oui | Oui |
| Pointer les presences | - | Oui | Oui | Oui |
| Ajouter une presence hors inscription | - | Oui | Oui | Oui |
| Voir toutes les inscriptions | - | Oui | Oui | Oui |
| Exporter inscrits/liste d'attente en CSV | - | - | Oui | Oui |
| Envoyer un courriel aux inscrits / liste d'attente | - | Oui | Oui | Oui |
| Voir les statistiques | Oui (si moniteur) | Oui (si moniteur) | Oui | Oui |
| Preferences (dates de fermeture) | - | - | Oui | Oui |
| Preferences (notifications, generation automatique) | - | - | - | Oui |
| Modeles de courriels | - | - | - | Oui |
| Supprimer une seance | - | - | - | - |
| Regenerer les seances d'un evenement | - | - | - | - |

Les deux dernieres lignes ne sont accessibles a personne dans ce tableau : elles
sont reservees au **super-administrateur** Galette, c'est-a-dire le compte defini
dans la configuration du site, et non un adherent portant le drapeau
administrateur. Ce sont les deux seules operations irreversibles du plugin — elles
suppriment des inscriptions sans prevenir personne. Voir les sections 21 et 22.

### Conditions d'inscription

Pour qu'un adherent puisse s'inscrire a une seance :

- Sa **cotisation doit etre a jour** (`date_echeance` non expiree)
- La seance doit etre au statut **"Ouverte"**
- La date de la seance doit etre **dans le futur**
- **Au moins un moniteur** doit etre assigne a la seance — **sauf si l'evenement coche** "Autoriser les inscriptions aux seances sans moniteur affecte" (voir l'option dans le formulaire d'evenement)
- L'adherent ne doit **pas deja etre inscrit** a cette seance
- La seance ne doit **pas etre pleine** (si une capacite max est definie)
- Si l'evenement est restreint par groupe, l'adherent doit **appartenir a un des groupes autorises**

---

## Guide d'utilisation

### 1. Creer un evenement

1. Menu **Gestion des inscriptions > Événements**, puis bouton **"Ajouter un événement"**
2. Remplir le formulaire :
   - **Nom** (obligatoire) : nom de l'evenement
   - **Type** (obligatoire) : choisir parmi Cours, Entrainement, Competition, Decouverte, Formation, Stage, Autre
   - **Description** : texte libre (editeur HTML)
   - **Lieu** : lieu de l'evenement
   - **Capacite maximale** : nombre maximum de participants (laisser vide = illimite)
   - **Prix** : prix de la participation
   - **Evenement gratuit** : cocher si l'evenement est gratuit
   - **Inscription fermee (jours avant la seance)** : nombre de jours avant la seance a partir duquel les inscriptions sont **fermees**. La **desinscription reste toujours possible** jusqu'au debut de la seance (Phase 45).
     **On ne s'inscrit jamais le jour meme de la seance**, quelle que soit l'heure : les inscriptions ferment au plus tard au debut de ce jour-la. Vide ou 0 signifie donc « jusqu'a la veille au soir », pas « jusqu'au debut de la seance ». Une valeur `N` ne fait que reculer cette limite de N jours de plus : elle ferme des le debut du jour `date de seance - N`, le dernier jour utile etant `date de seance - N - 1`.
     Pour un cours du **samedi** : vide/0 -> dernier moment vendredi 23h59 ; `1` -> jeudi 23h59 ; `2` -> mercredi 23h59.
     La page de la seance affiche cette date en clair sous la regle (« Inscriptions possibles jusqu'au 16/09/2026 inclus »), pour que personne n'ait a faire le calcul.
     **La gestion n'est pas concernee** : le delai et la fermeture du jour meme ne s'appliquent qu'a l'inscription d'un membre par lui-meme (ou par son foyer). Un staff, un responsable de groupe ou un moniteur de la seance peut encore inscrire quelqu'un via *Inscrire un membre* le matin meme. Restent bloquantes pour eux aussi : une seance annulee, une seance fermee, une seance passee. Et pour quelqu'un qui se presente sans avoir ete inscrit, le formulaire **hors inscription** de la feuille de pointage (Annexe B) reste la voie la plus directe.
   - **Autoriser les inscriptions aux seances sans moniteur affecte** (Phase 40) : si coche, les membres peuvent s'inscrire des la creation/validation de la seance sans attendre qu'un moniteur volontaire soit affecte. Si decoche (defaut), l'inscription reste bloquee tant qu'aucun moniteur n'est affecte (comportement historique).
   - **Demander le nombre de personnes à chaque inscription** (version 0.8 du plugin) : pour un evenement convivial (soiree de Noel, repas...). Chaque inscription indique combien de personnes viennent (l'adherent compris) et la **capacite compte des personnes, plus des inscriptions** : une inscription pour 4 prend 4 places. **Nombre maximum de personnes par inscription** (visible une fois la case cochee) plafonne la saisie ; vide, seule la capacite de la seance limite. Case decochee : une inscription = une personne, comme avant.

   Pour une **soiree de Noel** : type *Autre*, evenement non recurrent (une seule seance), **Pas de moniteur nécessaire** coche (sinon personne ne peut s'inscrire tant qu'aucun moniteur n'est affecte), **Demander le nombre de personnes** coche, et une capacite en nombre de convives.

   **Nombre de personnes, ce qui change ailleurs** (evenements dont la case est cochee) :
   - *Inscription* : un champ **Nombre de personnes** (1 par defaut) accompagne le bouton **S'inscrire** et le bouton **Rejoindre la liste d'attente**, sur la fiche seance et dans *Trouver une seance*. Il ne vaut que pour l'inscription de l'adherent lui-meme : un membre rattache inscrit depuis le menu compte pour une personne. Si le groupe ne tient pas dans les places restantes, l'inscription est refusee avec le nombre de places libres ; on peut reduire le nombre ou rejoindre la liste d'attente.
   - *Inscrire un membre* (gestion) : meme champ ; si le groupe ne tient pas, le membre part en liste d'attente avec ce nombre.
   - *Liste d'attente* : la promotion reprend le nombre annonce et reste **strictement dans l'ordre** : si la premiere personne de la liste vient a 4 et qu'il ne reste que 2 places, personne n'est promu (on ne double pas une famille au profit d'un plus petit groupe derriere). Le bouton de promotion manuelle de la gestion, lui, promeut la tete de liste meme si cela depasse la capacite, comme avant.
   - *Fiche seance* : la jauge compte les personnes ; l'en-tete des inscrits affiche le total de personnes, chaque ligne son nombre.
   - *Feuille de pointage* : deux colonnes, **Personnes** (annonce) et **Présents** (pre-rempli avec l'annonce, a corriger si besoin). Le nombre de presents n'est enregistre que pour une ligne pointee *Present* ; il ne modifie pas la jauge. L'ajout **hors inscription** demande aussi un nombre de personnes.
   - *Export CSV* : colonnes **Personnes** et **Présents** pour les inscrits, **Personnes** pour la liste d'attente.
   - *Statistiques* : un evenement de type **Autre** (comme la soiree de Noel) n'y figure pas du tout (voir section 11). Pour les autres types, elles comptent toujours des lignes de presence (un adherent present = 1), pas des convives.
   - Pas de modification du nombre apres coup : pour passer de 3 a 4, se desinscrire puis se reinscrire (ou la gestion desinscrit et reinscrit).
   - **Statut** : statut de l'evenement (voir ci-dessous)

3. Section **Planification** :
   - **Date de debut** : date de la seance (uniquement a la creation, format `aaaa-mm-jj`)
   - **Creneaux horaires** : horaire debut / fin. Cliquer sur **"Ajouter un creneau"** pour ajouter des creneaux supplementaires
   - **Actif** (Phase 78) : case a cocher devant chaque creneau. Decocher un creneau le conserve en base mais l'**exclut de la generation des seances recurrentes**. Utilisation type : planifier les creneaux ete + hiver sur le meme evenement et basculer la case actif/inactif au changement de saison. Les seances **deja generees** sur un creneau decoche ne sont **pas annulees** automatiquement (toggle = effet uniquement sur la prochaine generation) ; les annuler a la main si necessaire. Re-cocher = backfill automatique au prochain enregistrement / cron de generation.
   - **En saison a partir du / En saison jusqu'au** : periode saisonniere facultative de chaque creneau, saisie sous forme de deux listes **jour** et **mois**. Laissees vides (le tiret en tete de liste), le creneau s'applique toute l'annee (comportement d'origine). Renseignees, le creneau ne genere de seance que pour les dates comprises dans sa saison, **bornes incluses**.

     **Aucune annee n'est demandee, et c'est voulu** : la saison se repete d'elle-meme chaque annee, il n'y a rien a ressaisir en janvier.

     Une saison peut **enjamber la fin d'annee** : du 1er octobre au 31 mars est une saison valide, et non une erreur de saisie. Le 29 fevrier est acceptable comme borne, puisqu'aucune annee n'entre en jeu.

     Exemple, pour un cours du mercredi :

     | Creneau | En saison a partir du | En saison jusqu'au |
     |---|---|---|
     | 18:00 - 19:30 (ete) | 01 / 04 | 30 / 09 |
     | 17:00 - 18:30 (hiver) | 01 / 10 | 31 / 03 |

     Jour et mois sont proposes **en chiffres**, comme les autres champs de dates du plugin.

     Une borne a moitie renseignee (un jour sans mois, ou l'inverse) est refusee a l'enregistrement, tout comme un jour qui n'existe pas dans le mois choisi (31 avril, 30 fevrier).

     Les deux mecanismes se combinent : la case **Actif** reste l'interrupteur maitre, un creneau decoche ne genere rien meme si sa saison couvre la date.

     La **fiche de l'evenement** recapitule les creneaux sans avoir a ouvrir le formulaire : horaires, saison au format `01/04`, mention *Toute l'annee* pour un creneau sans saison, et badge *Inactif* pour un creneau decoche.

   - **Seances deja programmees lors d'un changement de saison** : les seances sont generees d'avance (4 semaines par defaut), donc certaines peuvent porter l'ancien horaire au moment ou vous posez les periodes. A l'enregistrement, celles qui n'ont **ni inscrit ni moniteur** sont automatiquement replacees sur l'horaire desormais applicable, et un message indique combien l'ont ete. Celles qui ont deja des inscrits ou un moniteur sont **laissees telles quelles** — changer leur horaire sous les pieds des personnes engagees n'est pas une decision automatique — et un second message liste leurs dates pour que vous les ajustiez une par une si necessaire.

4. Cliquer sur **Enregistrer**

A la sauvegarde, si une date est renseignee, une seance est automatiquement creee avec le premier creneau horaire et la capacite max de l'evenement.

#### Evenement recurrent

Pour creer un evenement recurrent (entrainement hebdomadaire, cours bimensuel...) :

1. Cocher **"Evenement recurrent"** dans la section Planification
2. Configurer la recurrence :
   - **Type de recurrence** : Hebdomadaire, Bihebdomadaire, Mensuel
   - **Intervalle** : frequence (1 = chaque semaine, 2 = toutes les 2 semaines, etc.)
   - **Generer a l'avance (semaines)** : nombre de semaines a l'avance pour generer les seances (defaut : 4)
   - **Date de fin de recurrence (optionnelle)** : date de fin (format aaaa-mm-jj)
3. Renseigner la **date de debut** qui sert de premiere occurrence et definit le schema de recurrence
4. A la sauvegarde, les seances sont generees automatiquement jusqu'a aujourd'hui + N semaines

Pour generer de nouvelles seances ulterieurement (les semaines suivantes) :

1. Aller sur la page de detail de l'evenement
2. Cliquer sur le bouton teal **"Generer les seances"**
3. Les nouvelles seances sont creees a partir de la derniere seance existante
4. Les **responsables de groupe** sont invites a se porter volontaires sur les seances creees sans moniteur — invitation empilee dans le recapitulatif quotidien, pas envoyee a l'unite. Les adherents ne sont pas notifies a ce stade.

**Mise a jour automatique des seances sans moniteur** : lors de la generation, les seances futures sans moniteur assigne sont automatiquement mises a jour avec les nouveaux horaires et la nouvelle capacite de l'evenement. Cela permet de propager les modifications sans recreer les seances.

### Statuts des evenements

| Statut | Description | Visible par les membres |
| --- | --- | --- |
| **Brouillon** | En cours de preparation | Non |
| **En attente** | Soumis pour validation | Non |
| **Valide** | Publie et ouvert aux inscriptions | Oui |
| **Annule** | Evenement annule | Non |

Seuls les evenements au statut **Valide** sont visibles par les adherents.

Les responsables de groupe ne peuvent creer des evenements qu'au statut **Brouillon**. Pour publier un evenement, ils doivent utiliser le bouton **"Soumettre pour validation"** (voir section Workflow de validation). Le staff et les administrateurs ont acces a tous les statuts dans le formulaire.

**Creation differee des seances** : tant que l'evenement n'a pas atteint le statut **Valide**, aucune seance n'est creee en base. La date de debut saisie au formulaire est memorisee sur l'evenement et utilisee a la validation pour generer la (ou les) seance(s) ponctuelle(s) ou la serie recurrente. Concretement :

- En statut **Brouillon** ou **En attente**, la page de detail de l'evenement affiche le message "Sessions will be created when the event is validated." avec la date prevue.
- Les listes de seances (cote membre, moniteur, responsable, staff, admin) ne montrent jamais les seances d'un evenement non valide — il n'y en a pas.
- Au moment du clic sur **Valider**, les seances sont creees instantanement et les invitations moniteur sont envoyees comme pour tout evenement nouvellement valide.
- Si un evenement est rejete (retour en **Brouillon**), aucune seance n'a a etre supprimee puisqu'aucune n'avait ete creee.
- Pour le staff/admin qui cree directement un evenement au statut **Valide** depuis le formulaire, les seances sont creees immediatement comme avant — la creation differee ne concerne que le workflow Brouillon -> En attente -> Valide.

### 2. Gerer les evenements

- Menu **Gestion des inscriptions > Evenements** : liste de tous les evenements accessibles
- **Filtres disponibles** : recherche textuelle, filtre par type, filtre par statut
- **Actions** : cliquer sur le nom pour voir le detail, icone crayon pour editer, icone poubelle pour supprimer (staff uniquement)

#### Propagation des modifications aux seances futures

Quand vous modifiez un evenement existant, les changements sont automatiquement propages a toutes ses **seances futures non annulees** (date >= aujourd'hui ET statut different d'Annulee) :

- **Capacite** : la nouvelle valeur remplace celle de chaque seance future. Si vous diminuez la capacite alors que certaines seances ont deja plus d'inscrits que le nouveau plafond, les inscrits restent inscrits ; la seance n'accepte simplement plus de nouveaux jusqu'a ce que des desinscriptions naturelles fassent redescendre le total.
- **Creneau horaire** : si vous modifiez les heures d'un creneau, toutes les seances futures qui correspondaient a l'ancien creneau prennent les nouveaux horaires (mapping par position du creneau dans le formulaire). Si vous ajoutez ou supprimez un creneau, seuls les creneaux dont la position est inchangee sont propages — les seances liees a un creneau supprime gardent leur ancien horaire (vous pouvez les modifier individuellement).
- **Drapeau "Autoriser les inscriptions sans moniteur"** : si vous l'activez sur un evenement deja valide, les membres eligibles sont notifies par email pour les seances futures sans moniteur. La desactivation est silencieuse (les seances cessent d'accepter de nouvelles inscriptions sans en prevenir les membres).
- **Recurrence** (intervalle, date de fin) et **ajout/suppression de creneaux** : ces changements ne regenerent pas / ne suppriment pas de seances. Pour ajouter de nouvelles seances, utilisez le bouton **"Generer les seances"**. Pour annuler des seances, faites-le individuellement.

### 3. Consulter les seances

- Menu **Gestion des inscriptions > Séances** : liste des seances. Cette entree n'est pas visible par un membre simple (staff, responsables de groupe et moniteurs uniquement) ; un membre passe par **Mes inscriptions**, onglet **M'inscrire à une prochaine séance**.
- **Fenetre d'affichage : 12 mois glissants.** La liste montre les seances a
  venir et celles des 12 derniers mois ; au-dela, les seances plus anciennes ne
  sont plus affichees. Le plancher se decale chaque jour (aujourd'hui moins 12
  mois) et s'applique aussi a l'onglet **Seances** de la fiche d'un evenement.
- **Ordre d'affichage** : les seances **a venir d'abord**, de la plus proche a
  la plus lointaine (c'est sur celles-la qu'on s'inscrit), puis les seances
  **passees**, de la plus recente a la plus ancienne. Les seances du jour sont
  comptees comme a venir et ouvrent la liste.
- Les champs de filtre **Du / Au** restent disponibles pour restreindre encore
  la periode, mais ils ne permettent pas de remonter avant le plancher des 12
  mois. Si vous aviez deja utilise la liste avant cette evolution, le champ
  **Du** peut etre reste positionne sur une date : le vider pour retrouver la
  fenetre complete.
- **Filtre "Mes cours uniquement"** : pour les membres reguliers et responsables de groupe, un toggle est disponible dans la zone de filtres. Lorsqu'il est active (par defaut), seules les seances des evenements associes aux groupes du membre sont affichees (ainsi que les evenements sans restriction de groupe). Desactiver le toggle pour voir toutes les seances accessibles. Ce filtre est ignore pour le staff et les administrateurs qui voient toujours tout.
- **Filtres cascade Type / Nom** : deux listes deroulantes permettent de filtrer par type d'evenement puis par nom d'evenement. Changer le type recharge automatiquement la liste des noms disponibles.
- Les seances sont presentees sous forme de **cards visuelles** (grille responsive a 3 colonnes) :
  - **Bordure coloree** en haut de chaque card selon le cours (bleu, teal, orange, violet...) pour identifier les types d'un coup d'oeil
  - Header : nom de l'evenement + badge de statut colore (vert = ouverte, gris = fermee)
  - Date formatee avec jour en gros + mois en majuscules
  - Horaire du creneau
  - Lieu (si disponible, avec icone map pin)
  - Jauge de remplissage (barre de progression coloree)
  - Bouton **"Details"** pour acceder a la page de la seance (fonctionnel meme sur les seances passees)
  - Les seances passees sont grisees (opacite reduite) mais restent cliquables
- **Legende couleurs** : quand plusieurs cours existent, une legende affiche la correspondance couleur/cours
- **Toggle de vue** "Par date / Par cours" :
  - **Par date** (defaut) : toutes les seances dans l'ordre chronologique
  - **Par cours** : seances regroupees sous des en-tetes colores par cours, chaque groupe affichant ses seances par date
  - Le choix est memorise dans le navigateur (localStorage)

### 4. S'inscrire a une seance (membre)

1. Menu **Mes inscriptions > Mes inscriptions**, onglet **M'inscrire à une prochaine séance**
2. Cliquer sur le bouton **"Détails"** d'une seance ouverte
3. La page de detail affiche :
   - **En-tete colore** : bandeau avec nom de l'evenement, grande date formatee, horaire et lieu
   - **Section capacite** : grande barre de progression + label "X places restantes" bien visible
   - **Boutons d'action** :
     - **"S'inscrire"** : gros bouton vert avec icone paw
     - **"Se desinscrire"** : bouton rouge
     - **"Rejoindre la liste d'attente"** : bouton bleu avec position
   - **Description** de l'evenement dans un segment separe (si existante)
   - **Informations complementaires** dans un panneau lateral (statut, prix, deadline d'inscription — regle *et* date limite calculee, **frequence** = Seance unique / Seance recurrente avec type, **restriction de groupe** = liste des groupes autorises ou "Ouverte a tous les membres")
   - **Liste des inscrits** : liste avec icones utilisateur (admin/staff uniquement)
   - **Liste d'attente** : liste numerotee propre (admin/staff uniquement)
4. Cliquer sur le bouton vert **"S'inscrire"** (icone paw)
5. Un message de confirmation apparait

Si l'inscription est impossible (cotisation expiree, seance pleine, etc.), un message d'erreur explique la raison.

**Inscriptions closes.** Ce qui suit decrit l'inscription d'un membre par lui-meme ou par son foyer ; la gestion (*Inscrire un membre*) echappe aux deux motifs de calendrier, voir plus haut. Quand la seance n'accepte plus d'inscription, le bloc des boutons disparait et un **message jaune prend sa place** en nommant le motif exact — auparavant il n'y avait ni bouton ni explication, ce qui se lisait comme un bug. Les cinq motifs possibles :

| Motif | Message affiche |
| --- | --- |
| Delai d'inscription depasse | « Les inscriptions etaient possibles jusqu'au *date* inclus : elles ferment *N* jours avant la seance. » |
| Seance fermee par l'association | « Les inscriptions a cette seance ont ete closes. » |
| Jour meme de la seance | « Les inscriptions etaient possibles jusqu'au *date* inclus : elles ferment la veille de la seance. » |
| Seance annulee | Bandeau rouge deja present en haut de page (motif + commentaire) |
| Seance passee | Aucun message : la date parle d'elle-meme |

Le meme texte est renvoye en message d'erreur si une inscription est tout de meme soumise (page restee ouverte, bouton d'une autre liste).

### 5. Se desinscrire d'une seance

1. Aller sur la page de la seance (ou depuis **Mes inscriptions**)
2. Le bouton **"Se desinscrire"** (rouge) remplace le bouton d'inscription
3. Cliquer pour se desinscrire — une modale de confirmation s'affiche

La desinscription est **toujours possible** tant que la seance n'a pas commence (Phase 45 — il n'y a plus de deadline de desinscription).

Apres desinscription, si l'adherent souhaite se reinscrire, il peut le faire tant que la seance n'est pas pleine **et que le delai d'inscription n'est pas depasse** (champ "Inscription fermee (jours avant la seance)" sur l'evenement).

### 6. Consulter ses inscriptions (membre)

La page **Mes inscriptions** (`/plugins/courses/my-registrations`) comporte deux onglets. **L'onglet "Mes inscriptions" est ouvert par defaut** (Phase 73) : a l'arrivee sur la page, le membre voit immediatement ses inscriptions a venir, et bascule sur "M'inscrire à une prochaine séance" via le bouton d'onglet (la preference est memorisee en `localStorage` : un clic explicite sur "M'inscrire à une prochaine séance" persiste pour les visites suivantes jusqu'au prochain clic sur "Mes inscriptions").

**Avertissement eligibilite** : un bandeau orange est affiche en haut de la page si **le membre lui-meme ou l'un des membres rattaches de son foyer** n'est pas eligible aux inscriptions. Trois conditions sont verifiees pour chaque membre (Phase 47.2) :

1. La cotisation est a jour (`date_echeance >= today` ou compte exempte de cotisation)
2. Le compte est actif (`activite_adh = 1` dans la fiche Galette)
3. Le statut n'est pas "Non membre" (priorite < 99 selon la convention Galette)

Le bandeau detaille le nom de chaque membre concerne et la raison precise (cotisation). Les comptes **inactifs** ou avec statut **"Non membre"** ne sont pas listes dans le bandeau — on suppose que ce sont des ex-adherents ou des membres en cours de retrait, le rappel serait du bruit. L'inscription, la liste d'attente et l'inscription par parent sont bloquees pour le membre concerne tant que la situation n'est pas regularisee. L'inscription par staff/moniteur (`proxyRegister`) applique aussi ces 3 conditions sur le membre cible. Le super administrateur (compte sans fiche adherent) n'a pas acces a cette page : il est redirige vers la liste des seances avec un message d'avertissement.

**Avertissement changement de groupe** : si l'adherent (ou l'un des membres de son foyer) est inscrit a une seance future dont l'evenement est restreint a un groupe auquel il n'appartient plus (changement de niveau, retrait du groupe par le staff), un second bandeau orange s'affiche en haut de la page (compteur du nombre d'inscriptions concernees) et chaque card concernee dans "Votre prochaine seance" / "A venir" est mise en evidence (fond jaune, bordure orange, badge "Out of group" remplaceant le statut). Le bouton "Se desinscrire" deja present sur la card permet de regulariser. Aucune desinscription automatique : le membre garde la main, libre a lui de se desinscrire ou d'en parler avec le staff.

#### Onglet "M'inscrire à une prochaine séance"

- Affiche toutes les seances ouvertes correspondant aux groupes de l'adherent (et des membres de son foyer)
- **Masquage automatique** des seances ou l'adherent est deja inscrit (ou toute son action est epuisee) :
  - La seance disparait si le membre est deja inscrit en son propre nom
  - La seance disparait si le membre ne peut pas s'inscrire lui-meme ET n'est pas en liste d'attente ET tous les membres rattaches eligibles sont deja inscrits
  - Cela garantit que les cartes restantes ont toujours une action disponible
- Filtres JS cote client : Type, Activite (cascade), A partir du (date)
  - Selectionner une valeur applique le filtre automatiquement
  - Bouton **"Filtrer"** disponible pour declencher explicitement le filtre (utile en cas de doute)
  - Bouton **"Effacer les filtres"** : reinitialise tous les filtres aux valeurs par defaut (date du jour)
- Bouton unique sur chaque carte (Phase 42) : **"S'inscrire"**. Une seule option eligible -> bouton direct **"S'inscrire : <nom>"** (couleur primaire du theme, ambre ; plus de vert, qui se confondait avec l'etat inscrit) ; deux options ou plus -> menu deroulant listant **Moi-même** puis chaque membre rattache eligible. Le bouton **"Inscrire un enfant"** et sa page intermediaire n'existent plus.
- **Section "Seances annulees"** : en bas de l'onglet, une section rouge distincte liste les seances futures **annulees** correspondant aux groupes de l'adherent (et des membres de son foyer), pour l'informer qu'un creneau existe mais qu'il n'aura pas lieu. Chaque carte affiche le motif et le commentaire d'annulation et un bouton **"Details"** (pas de bouton d'inscription). Les seances ou l'adherent (ou un membre rattache) est deja inscrit n'apparaissent pas ici — elles figurent deja dans l'onglet "Mes inscriptions". Les filtres Type / Activite / Date s'appliquent aussi a cette section.

#### Onglet "Mes inscriptions"

Sections du tableau de bord personnel :

- **"Votre prochaine seance"** : card mise en avant (bordure verte, plus grande) avec date, lieu et boutons Details/iCal ; affiche le nom du moniteur si assigne
- **"A venir"** : grille de cards pour les inscriptions futures suivantes (plusieurs seances le meme jour : toutes apparaissent dans cette section)
- **"Seances annulees"** : section rouge distincte listant les seances futures annulees avec les memes boutons
- **"Seances passees"** : accordeon replie avec cards grisees (cliquer pour deployer)
- **Etat vide** : message engageant avec icone paw et bouton "Parcourir les seances disponibles"

**Boutons sur chaque card (Prochaine seance, A venir, Annulees)** — identiques pour soi-meme et pour un membre rattache :

- **"Details"** (petit, bleu) : lien vers la page de detail de la seance
- Bouton **iCal** (mini icone) : export iCal de cette seance
- **"Se desinscrire"** (petit, rouge) : desinscription directe depuis la card

**Nom du moniteur** : affiche sous les informations de la seance sur toutes les cards (Prochaine seance, A venir, Annulees) si un moniteur est assigne.

**Bouton "iCal"** (toutes mes inscriptions) en haut a droite de l'onglet — exporte toutes les inscriptions actives en un seul fichier `.ics`.

**Badge "Conflit horaire"** (Phase 61) : si deux inscriptions du **meme membre** (soi-meme OU un membre rattache individuellement) tombent le meme jour avec des plages horaires qui se chevauchent, un badge orange `Conflit horaire` apparait sur chaque carte concernee — a cote du badge statut. Le tooltip (survol) liste les autres seances en collision (nom de l'evenement, nom/pseudo, date, plage). Le meme badge apparait sur les cartes de l'onglet **"M'inscrire à une prochaine séance"** lorsque la candidate chevaucherait une inscription deja active du membre ou d'un membre rattache eligible. **Le chevauchement est bloquant** depuis le commit 976fc53 : le badge previent, et si l'on clique quand meme, les quatre chemins d'inscription (soi-meme, membre rattache, et leurs deux equivalents en liste d'attente) refusent l'operation cote serveur avec un message d'erreur. Le controle porte sur **une seule personne a la fois** (`hasOverlappingSession($member_id, ...)`) : deux membres rattaches differents peuvent parfaitement etre inscrits sur la meme plage horaire, c'est le meme membre inscrit deux fois qui est refuse.

> **Mise a jour de l'affichage** : s'inscrire, se desinscrire ou rejoindre la liste d'attente depuis la page **Mes inscriptions** (onglets *M'inscrire à une prochaine séance* et *Mes inscriptions*) renvoie automatiquement sur cette meme page rechargee. Les deux onglets refletent immediatement l'etat a jour : la seance disparait de *M'inscrire à une prochaine séance* (puisqu'on y est desormais inscrit) et apparait dans *Mes inscriptions*. Aucun rechargement manuel n'est necessaire. Les memes actions declenchees depuis la fiche detail d'une seance continuent a renvoyer sur cette fiche, comme avant.

### 7. Consulter toutes les inscriptions (staff / responsable de groupe)

- Menu **Gestion des inscriptions > Gestion des inscriptions**
- Tableau complet avec colonnes : Membre, Pseudo, Evenement, Seance, Date d'inscription, Statut
- **Filtres cascade Type / Nom** : identique a la liste des seances
- **Filtre par date** : champs "Seance du" et "au" pour limiter les inscriptions a une periode
- **Filtre par statut** : Inscrit, Present, Absent, Absent (excuse), Present (non inscrit), Annule
- Les inscriptions **annulees sont masquees par defaut** ; selectionner le statut "Annule" dans le filtre pour les afficher

#### Inscrits qui ont change de groupe

Comme sur la fiche de seance, une etiquette orange **"Hors groupe"** apparait a
cote du nom quand l'adherent n'appartient plus a un groupe requis par
l'evenement, et un bandeau en tete du tableau en annonce le nombre. Meme controle
qu'a l'inscription : appartenance directe, sans elargissement au foyer.

Deux differences avec la fiche de seance :

- seules les lignes **encore actionnables** sont marquees, c'est-a-dire celles
  dont la seance est a venir et non annulee, et dont l'inscription n'est pas
  annulee. Sur une liste qui balaie tout l'historique, marquer le passe
  n'apporterait que du bruit ;
- le compteur du bandeau porte sur la **page affichee**, pas sur l'ensemble du
  resultat filtre.

Aucun filtre "hors groupe" : le signalement se lit, il ne se trie pas. Comme
ailleurs, c'est un signalement et non un blocage.

### 8. Liste d'attente

Quand une seance est pleine, un adherent peut rejoindre la liste d'attente :

1. Aller sur la page de detail de la seance (ou rester sur l'onglet "M'inscrire à une prochaine séance")
2. Si la seance est pleine, un message jaune s'affiche avec le bouton bleu **"Rejoindre la liste d'attente"**
3. **Comptes avec membres rattaches (foyer)** : comme pour l'inscription, si plusieurs membres peuvent rejoindre la file, le bouton devient un menu deroulant listant chaque membre eligible (vous-meme + chaque membre rattache). Choisir le membre concerne pour l'ajouter a la liste d'attente.
4. Cliquer pour rejoindre la file — la position est affichee (ex: "position 3")
5. Pour quitter la file : cliquer sur le bouton orange **"Quitter la liste d'attente"**

**Promotion automatique** : quand un inscrit se desinscrit, le premier en file d'attente est automatiquement inscrit et recoit un email de notification, **a condition qu'une place soit vraiment libre** (depuis la version 0.8 du plugin). Exemple : un cours de 10 places compte 11 inscrits parce que la gestion a promu quelqu'un a la main ; un desistement ramene a 10/10, le cours reste plein et personne n'est promu automatiquement. Le premier de la file attend le desistement suivant, ou la gestion le promeut a la main (bouton de promotion, qui ne verifie pas la capacite). Avant, la promotion se faisait quand meme et la surreservation se prolongeait.

**Suivi depuis "Mes inscriptions"** (Phase 67) : toutes les seances ou vous (ou un de vos membres rattaches) etes en liste d'attente apparaissent dans un bloc dedie **"Sur liste d'attente"** entre la grille "Upcoming" et les seances passees. Chaque carte affiche le numero de position, le nom du membre concerne (si ce n'est pas vous-meme) et un bouton orange "Quitter la liste d'attente" -- valable aussi pour les membres rattaches (le retrait passe par `coursesDoParentLeaveWaitlist`).

Les admins, staff et responsables de groupe voient la liste d'attente complete sur la page de detail (position, nom, date d'ajout).

### 9. Exporter la liste des inscrits en CSV (staff / admin)

Sur la page de detail d'une seance, un bouton **"Exporter"** apparait en haut de la section "Membres inscrits" pour les utilisateurs staff et admin.

Le fichier CSV telecharge (nomme `seance_{date}_{evenement}.csv`) contient deux sections :

**Section 1 - Membres inscrits** : Nom, Prenom, Pseudo, Email, Telephone (fixe / mobile), Date d'inscription, Presence (Inscrit / Present / Absent / Absent excuse / Present non inscrit) ; plus **Personnes** et **Présents** si l'evenement demande le nombre de personnes

**Section 2 - Liste d'attente** : Position, Nom, Prenom, Pseudo, Email, Date d'ajout

Le fichier est encode en UTF-8 avec BOM et utilise le separateur `;` pour une ouverture directe dans Excel.

### 10. Exporter en iCal

Le plugin permet d'exporter les seances au format iCal (.ics) pour les ajouter a votre calendrier :

- **Export d'une seance** : sur la page de detail d'une seance, cliquer sur **"Exporter en iCal"**
- **Export de toutes ses inscriptions** : sur la page "Mes inscriptions", cliquer sur **"Exporter en iCal"** (toutes mes inscriptions)

Le fichier .ics genere contient les informations de la seance (nom, date, horaire, lieu, description).

### 11. Statistiques (moniteur / staff / admin)

Le menu **Gestion des inscriptions > Statistiques** affiche un tableau de bord complet. **Toute la page depend de la periode** choisie dans le bandeau en tete (dates **Du** / **Au**, par defaut du 1er janvier a aujourd'hui, avec les raccourcis Ce mois-ci, 3 derniers mois, 6 derniers mois, Cette annee, L'annee derniere) : compteurs, graphiques et tableaux portent tous sur les **seances datees dans cette periode**. Le rattachement se fait sur la date de la seance, pas sur la date a laquelle l'adherent s'est inscrit.

Ce que la page suit, c'est la **presence** des adherents : est comptee comme **presence** une ligne pointee **Present** (inscrit et venu) ou **Present (non inscrit)** (venu sans inscription). Une inscription non pointee, une absence (excusee ou non) ou une annulation ne comptent pas. Les statistiques ne valent donc que si le pointage est fait.

**Les evenements de type « Autre » sont exclus de toute la page** (depuis la version 0.8 du plugin) : soiree de Noel, reunion, repas... ne sont pas des activites et fausseraient l'assiduite. Leurs seances, presences et encadrants ne comptent dans aucun compteur, graphique ou tableau, et un adherent venu seulement a un evenement « Autre » sur la periode figure parmi les **inactifs**. Le type est reconnu par son libelle (« Autre », ou « Other »), pas par son numero. Pour qu'un evenement compte, lui donner un autre type.

- **Compteurs** : 4 cards colorees en ligne avec grand chiffre et icone — vert = evenements ayant au moins une seance sur la periode, teal = seances de la periode, orange = **presences** sur ces seances, bleu = seances ouvertes **a venir** dans la periode (entre aujourd'hui et la date de fin, donc 0 pour une periode entierement passee)
- **Presences par mois** : graphique en barres Chart.js (barres vertes), un mois par barre sur la periode, selon le mois de la seance
- **Top evenements** : graphique en barres horizontales Chart.js (barres bleues, top 10 par nombre de presences sur la periode)
- **Taux de remplissage moyen** : tableau compact des 10 evenements les plus remplis sur les seances de la periode, avec barres de progression colorees. Seul indicateur base sur les **inscriptions** (inscrits / capacite) et non sur les presences : il mesure la demande au moment de l'inscription
- **Membres les plus assidus** : top 10 des adherents ayant le plus de presences sur la periode, avec leur nombre de presences et la date de leur derniere presence (a egalite, le plus recemment venu passe devant)
- **Membres actifs sur une periode** : compteur de membres actifs (au moins une presence sur la periode), tableau exportable en CSV
  - **Taux de participation (Phase 62)** : encart bleu en haut de la section affichant le **pourcentage d'adherents actifs ayant participe sur la periode** (`actifs / (actifs + inactifs)`), avec une jauge progress coloree selon le seuil (rouge < 20 %, jaune 20-39 %, teal 40-74 %, vert ≥ 75 %) et la ligne `N / M adhérents actifs ont participé sur la période`. Le pourcentage se recalcule automatiquement a chaque changement de periode.
- **Presence des moniteurs sur la periode (Phase 64)** : section separee (encadre teal) listant chaque moniteur ayant assure au moins une seance non annulee sur la periode, triee par nombre de seances decroissant. Colonnes : Moniteur, Pseudo, **Seances assurees**, **Mois actifs** (nombre de mois distincts ou il a encadre une seance — indicateur de regularite sur l'annee, badge vert ≥ 6 mois / jaune 3-5 / gris < 3), Evenements. Tableau exportable en CSV. Permet d'identifier les moniteurs reguliers et ceux ponctuels.
- **Membres inactifs sur la periode** : section separee (encadre rouge) listant tous les adherents actifs n'ayant participe a aucune seance sur la periode, avec compteur et export CSV

**Qui y a acces.** La page est ouverte aux **administrateurs, au staff et aux moniteurs** — un moniteur etant ici tout adherent affecte comme moniteur sur **au moins une seance**, passee ou a venir. C'est le meme test que celui qui ouvre le menu de gestion (`SessionInstructor::countSessionsForMember`), et non un droit Galette : un responsable de groupe qui ne s'est jamais porte volontaire n'y a pas acces, tandis qu'un adherent ordinaire affecte a une seance l'obtient. Le chiffrage est **global au club** dans tous les cas : un moniteur voit les memes tableaux qu'un administrateur, y compris la liste nominative des adherents actifs et inactifs. Seule difference a l'affichage, les noms ne sont pas cliquables pour un moniteur : les fiches adherents restent reservees au staff par le coeur de Galette.

#### Filtrer les membres actifs et inactifs par periode

1. Saisir les dates **Du** et **Au** (format `aaaa-mm-jj`) dans le bandeau en tete de page, via les champs de date natifs ou les boutons de raccourci (les raccourcis remplissent les champs, cliquer ensuite sur **Filtrer**)
2. Cliquer sur **Filtrer** : la page entiere se recharge sur la nouvelle periode, dont deux sections :
   - **Membres actifs** : membres ayant au moins une **presence** sur la periode (colonnes : Membre, Pseudo, Seances = total des presences, **Presents**, **Presents (non-inscrits)**, Evenements)
   - **Membres inactifs** : membres actifs de l'association sans aucune presence sur la periode — y compris ceux qui etaient inscrits mais absents ou non pointes
3. Cliquer sur **Export CSV** de la section souhaitee pour telecharger la liste au format CSV (UTF-8 avec BOM pour Excel)

Les deux colonnes de presence (Phase 64) distinguent desormais :

- **Presents** : seances ou le membre etait inscrit puis a ete pointe "Present" (statut `attended`).
- **Presents (non-inscrits)** : seances ou le membre s'est presente sans inscription prealable et a ete pointe "Present (non inscrit)" (statut `present_unregistered`) — utile pour reperer les participants reguliers qui ne passent pas par l'inscription en ligne.

### 12. Voir le detail d'une seance (staff / responsable de groupe)

La page de detail d'une seance affiche la **liste des inscrits** pour les administrateurs, le staff et les responsables de groupe, avec :

- Le nom de chaque membre inscrit (lien vers sa fiche)
- Le **pseudo** de l'adherent affiche a cote du nom dans un label teal
- La date d'inscription
- Le statut (Inscrit / Present / Absent / Absent excuse / Present non inscrit)

En haut de cette section, deux boutons sont disponibles pour le staff et les administrateurs :

- **"Envoyer un courriel"** : pre-selectionne les membres inscrits (hors annules) ET les personnes en liste d'attente comme destinataires dans l'interface de mailing Galette, puis redirige vers la page de composition du courriel. Les responsables de groupe y ont egalement acces.
- **"Exporter"** : exporte la liste en CSV (staff uniquement, voir section 9)

**Contacter le moniteur / l'organisateur** : un membre inscrit ou en liste d'attente (lui-meme ou un membre de son foyer) voit sur la fiche de la seance un bouton **"Contacter le moniteur"**, ou **"Contacter l'organisateur"** quand l'evenement n'a pas besoin de moniteur. Il ouvre un formulaire propre au plugin : destinataires (noms seulement, jamais leurs adresses), objet pre-rempli avec l'evenement et la date, message (5 000 caracteres au plus). Le plugin envoie un courriel a chaque moniteur de la seance (ou a l'organisateur), en ajoutant en pied le nom du membre et son adresse email pour qu'on puisse lui repondre ; le formulaire le dit avant l'envoi. C'est un message personnel : il part meme vers un moniteur qui a coupe les notifications automatiques, et sans lien de desinscription ; en revanche l'interrupteur general des notifications et l'adresse de test des preferences s'appliquent. L'envoi est trace dans l'historique (`[Cours] Message aux moniteurs`). Depuis la 0.8.1 (Galette 1.3) et en Galette 2.0 ; avant, le bouton menait a la page mailing de Galette, reservee aux responsables de groupe, et refusait donc l'acces au membre simple.

### 13. Gestion des moniteurs

Un moniteur est un responsable de groupe qui encadre une seance. **L'inscription est bloquee tant qu'aucun moniteur n'est assigne**, sauf si l'evenement a coche **"Autoriser les inscriptions aux seances sans moniteur affecte"** (Phase 40) — dans ce cas, les inscriptions sont ouvertes des la creation de la seance et un email de notification (`REF_SESSION_OPEN`) est envoye aux membres eligibles.

#### Droits du moniteur sur sa seance (Phase 43)

Un moniteur affecte a une seance dispose des **memes droits que le staff sur cette seance precise** : modifier la seance (date, horaire, capacite), ajouter / retirer des moniteurs co-encadrants, inscrire / desinscrire des membres, fermer / rouvrir / annuler / reactiver la seance, gerer la liste d'attente (augmenter la capacite, promouvoir manuellement, creer une nouvelle seance pour la liste d'attente). Ces droits sont **scopes a la seance ou il est affecte** : sur les autres seances, le moniteur reste un membre / responsable de groupe ordinaire.

Cas typique d'usage : un moniteur volontaire prend en charge sa seance de bout en bout (avant, pendant, apres) sans devoir solliciter un membre du staff pour le moindre ajustement.

#### Affecter un moniteur (staff/admin/moniteur de la seance)

1. Aller sur la page de detail d'une seance **future ou du jour**
2. Dans la section **Moniteurs**, utiliser le select pour choisir un responsable de groupe
3. Cliquer sur **"Affecter un moniteur"**
4. Pour retirer un moniteur, cliquer sur le bouton rouge **"Retirer le moniteur"** a cote de son nom

Les moniteurs eligibles sont les responsables des groupes associes a l'evenement.

> **Seances passees** : les boutons Affecter et Retirer un moniteur sont masques. Les moniteurs restes affiches en lecture seule.
>
> **Seances annulees** : le formulaire **"Affecter un moniteur"** est masque et l'action est refusee cote serveur — une seance annulee n'aura pas lieu, aucun moniteur ne peut y etre affecte. Le retrait d'un moniteur reste possible (utile pour nettoyer).
>
> **Conflit horaire (Phase 61)** : l'affectation est **refusee cote serveur** si le membre cible anime deja une autre seance non-annulee sur la meme date et une plage qui se chevauche — message flash `Ce membre anime déjà une autre séance sur la même plage horaire ce jour-là.` Idem pour l'auto-volontariat (`Vous animez déjà une autre séance sur la même plage horaire ce jour-là.`). Sur la page **Mes seances comme moniteur**, un badge orange `Conflit horaire` (tooltip) signale aussi visuellement les collisions deja en base (utile pour l'historique anterieur a Phase 61 ou pour comprendre un refus de volontariat).

#### Se porter volontaire (responsable de groupe)

1. Aller sur la page de detail d'une seance **future ou du jour**
2. Cliquer sur le bouton teal **"Se porter volontaire comme moniteur"**
3. Le bouton n'apparait que si le responsable gere un des groupes de l'evenement et n'est pas deja moniteur
4. Le bouton n'apparait pas (et l'action est refusee cote serveur) sur une **seance annulee** : une seance annulee n'aura pas lieu, aucun moniteur ne peut s'y porter volontaire
5. **Conflit horaire (Phase 61)** : le volontariat est refuse cote serveur si l'utilisateur anime deja une autre seance sur la meme plage. Le badge `Conflit horaire` apparait aussi en prevention sur la carte de l'onglet "Se proposer moniteur" pour eviter le clic en vain

#### Se declarer absent (moniteur affecte)

Un moniteur affecte qui ne pourra pas venir le signale lui-meme, sans passer par le staff :

1. **Mes seances comme moniteur**, onglet *Mes seances comme moniteur* : sur la carte de la seance, bouton orange **"Je serai absent"**
2. Une fenetre de confirmation propose un **motif facultatif** (255 caracteres max), puis **"Confirmer mon absence"**

Effets :

- le moniteur est **retire** de la seance (entree *[Cours] Moniteur declare absent* dans l'historique Galette, motif compris) ;
- **s'il ne reste plus aucun moniteur**, les responsables de groupe de l'evenement recoivent **immediatement** le courriel *Moniteur absent — seance sans moniteur* (pas de passage par le recapitulatif quotidien : l'absence est souvent signalee peu avant la seance). A defaut de responsable joignable, ce sont les administrateurs. Le moniteur absent n'est jamais destinataire, meme s'il est lui-meme responsable d'un des groupes. La seance revient dans l'onglet *Se proposer moniteur* des responsables ;
- s'il reste un co-moniteur, ou si l'evenement est marque *sans moniteur necessaire*, aucun courriel ne part ;
- **les adherents inscrits ne sont pas prevenus** : le responsable trouve un remplacant ou annule la seance, et l'annulation previent deja les inscrits.

L'absence peut etre declaree jusqu'au jour meme de la seance ; elle est refusee sur une seance annulee ou passee, et pour qui n'est pas moniteur de la seance (route `coursesDoDeclareInstructorAbsence`, ACL `member`, controle dans `SessionsController::doDeclareInstructorAbsence`).

A la difference du bouton **"Retirer le moniteur"** de la fiche seance (un gestionnaire retire quelqu'un, sans aucun courriel), **"Je serai absent"** est le moniteur qui se retire lui-meme et declenche l'alerte.

#### Disponibilites des moniteurs

Chaque moniteur potentiel (responsable de groupe, ou membre deja affecte a au moins une seance) declare ses periodes dans **Mes seances comme moniteur**, onglet **Mes disponibilites** :

- une periode = **du … au …** (jours entiers, bornes incluses ; une seule date suffit pour un jour), **Disponible** ou **Absent**, et un commentaire facultatif (« samedi matin seulement ») ;
- rien de declare = etat inconnu, **sans aucun blocage** : la declaration informe, elle n'interdit ni volontariat ni affectation ;
- si deux periodes se chevauchent, **Absent l'emporte** ;
- les periodes passees disparaissent de la liste ; une periode se supprime avec la corbeille, seul son auteur peut la supprimer ;
- declarer une periode d'absence **retire le moniteur** des seances a venir (non annulees) qu'il encadre pendant cette periode, exactement comme **"Je serai absent"** sur chacune : entree d'historique, et alerte immediate aux responsables pour chaque seance laissee sans moniteur (le commentaire de la periode sert de motif). Si une seance n'a pas pu etre mise a jour, elle reste signalee (pastille orange sur l'onglet, liste des seances concernees) et le moniteur utilise **"Je serai absent"** dessus ;
- **"Je serai absent"** sur une seance enregistre de lui-meme une journee d'absence a cette date ;
- un moniteur absent un jour **peut quand meme se proposer** sur une seance de ce jour-la, ou accepter une sollicitation : il est affecte et son absence est **levee pour ce jour** (une periode d'un jour disparait, une periode qui commence ou finit ce jour-la est raccourcie, une periode qui l'entoure est coupee en deux) ;
- en revanche, un gestionnaire **ne peut pas affecter** ni **solliciter** un moniteur declare absent ce jour-la (*Ce membre est declare absent ce jour-la*) : c'est au moniteur de lever son absence.

Sur la **fiche d'une seance a venir** (non annulee, evenement qui requiert un moniteur), l'encadre **Moniteurs disponibles ce jour** de la section Moniteurs liste, parmi les moniteurs eligibles non encore affectes, ceux qui se sont declares disponibles ce jour-la (avec leur commentaire), puis une ligne **Absents ce jour**. Un moniteur disponible qui encadre deja une seance qui chevauche porte l'etiquette *Encadre deja une seance a cette heure*.

- **Staff, administrateurs et moniteurs de la seance** : bouton **"Affecter"** a cote de chaque moniteur disponible ; le menu *Affecter un moniteur* suffixe aussi chaque nom de *— disponible* ou *— absent* (un moniteur *— absent* ne peut pas etre affecte).
- **Responsables de groupe** : meme liste en lecture seule, pour savoir qui contacter.

L'encadre apparait si au moins un moniteur eligible a declare quelque chose pour ce jour, ou si l'utilisateur peut solliciter un moniteur (ci-dessous).

#### Planning moniteurs

Menu **Gestion inscriptions > Planning moniteurs**, ou bouton **Planning moniteurs** de l'onglet *Mes disponibilites*. La page est ouverte aux responsables de groupe, aux membres affectes a au moins une seance, au staff et aux administrateurs ; seuls les moniteurs y ont une ligne (voir ci-dessous).

- **Une ligne par moniteur**, c'est-a-dire par **responsable actif d'un des groupes de moniteurs** choisis dans les preferences du plugin (*Groupes de moniteurs*, voir [Preferences du plugin](#preferences-du-plugin-staff--admin)). Les simples membres de ces groupes n'ont pas de ligne, pas plus que les responsables des autres groupes, ni un membre affecte a une seance sans etre responsable d'un groupe de moniteurs (la seance reste visible dans l'en-tete du jour). **Tant qu'aucun groupe n'est choisi, personne n'apparait** et la page l'indique. La ligne de l'utilisateur (*Moi*) vient en premier, les autres par ordre alphabetique.
- **Une colonne par jour de cours**, sur **8 semaines** a partir d'aujourd'hui, avec les boutons *Semaines precedentes / suivantes*. Les jours sans seance n'apparaissent pas.
- **En-tete de chaque jour** : les seances (lien vers la fiche), avec un **⚠ rouge** pour une seance sans moniteur (si l'evenement en requiert un) et le nombre d'inscrits, **en jaune quand il y a peu d'inscrits** (moins d'un tiers de la capacite, ou personne quand la capacite est illimitee). Les seances annulees sont barrees.
- **Case d'un moniteur** : *Encadre* + seance(s) menee(s) ce jour-la, sinon *Disponible*, *Absent* (commentaire au survol) ou *·* (rien d'indique).

Un moniteur **clique sur un jour de sa ligne** (aujourd'hui ou plus tard) :

- **Je suis disponible** / **Je suis absent** pour ce jour, avec un commentaire facultatif (celui deja saisi pour ce jour est pre-rempli et peut etre modifie) : le jour est retire de ses periodes, puis une periode d'un jour est ajoutee. **Je suis absent** applique les memes regles qu'une periode d'absence : retrait des seances encadrees ce jour-la et alerte aux responsables si l'une reste sans moniteur ;
- **Rien d'indique** retire ce jour de toutes ses periodes ;
- **Encadrer une seance ce jour-la** : un bouton par seance du jour qu'il peut mener (memes regles que *Se porter volontaire* ; reserve aux responsables de groupe, au staff et aux administrateurs) ; une absence ce jour-la est alors levee.

Le **staff et les administrateurs** remplissent le planning **a la place des moniteurs** : ils cliquent sur un jour de **n'importe quelle ligne** (aujourd'hui ou plus tard). La fenetre porte le nom du moniteur et propose :

- **Disponible** / **Absent** / **Rien d'indique**, avec les memes effets que pour le moniteur lui-meme : une absence le retire des seances qu'il encadre ce jour-la et alerte les responsables si l'une reste sans moniteur ;
- **Affecter a une seance ce jour-la** : un bouton par seance ouverte du jour (non annulee, qui requiert un moniteur) que ce moniteur n'encadre pas encore. C'est la meme affectation que depuis la fiche de la seance : refusee en cas de chevauchement horaire, et **refusee si le moniteur est declare absent** ce jour-la — dans ce cas la fenetre ne propose aucune seance ; repasser d'abord le jour en *Disponible*.

Les responsables de groupe et les moniteurs ne modifient que leur propre ligne.

**Ligne *Commentaires*, en bas du tableau** : une note libre par jour (« terrain reserve », « je pars a 11 h »…). Chacun **ecrit la sienne** en cliquant sur la case du jour (aujourd'hui ou plus tard) ; elle apparait pour tous, precedee de son **prenom**, et les notes de plusieurs personnes s'**empilent** dans la meme case, de la plus ancienne a la plus recente. Recliquer pre-remplit sa note, qui est alors remplacee ; l'enregistrer vide la retire. Peuvent ecrire : les membres qui ont une ligne au planning, le staff et les administrateurs (sauf le super administrateur, qui n'a pas de fiche adherent). Les autres la lisent. 255 caracteres au plus, sur une ligne. Table `galette_courses_planning_notes` (dbver 0.7).

#### Solliciter un moniteur

Plutot que d'attendre un volontaire, la personne qui cherche un moniteur le **sollicite** depuis la fiche de la seance :

- **Qui peut solliciter** : staff, administrateurs, moniteurs de la seance, et **responsables d'un des groupes de l'evenement** (de tout groupe si l'evenement n'est pas restreint) — c'est-a-dire aussi les destinataires de l'alerte *Moniteur absent* (`InstructorSolicitationController::canSolicit`).
- **Qui peut etre sollicite** : un moniteur eligible (responsable d'un des groupes de l'evenement), pas deja moniteur de la seance, pas soi-meme (pour soi, *Se porter volontaire*).
- **Comment** : bouton **"Solliciter"** a cote de chaque moniteur disponible ce jour, ou menu **"Solliciter un autre moniteur"** listant les autres moniteurs eligibles qui ne sont ni absents ni deja sollicites. Seance a venir, non annulee, d'un evenement qui requiert un moniteur.
- Le moniteur recoit **immediatement** le courriel *Demande d'encadrer une seance* (sauf s'il a coupe ses notifications : la demande reste visible sur sa page, et le message de confirmation le signale).
- Sur la fiche, chaque moniteur sollicite porte l'etiquette *Sollicite, en attente* ou *A decline* ; un moniteur qui a decline peut etre sollicite de nouveau. Une seule demande par seance et par moniteur.

Cote moniteur, la demande apparait en tete de l'onglet **Se proposer moniteur** de *Mes seances comme moniteur* (pastille orange sur l'onglet, qui s'ouvre de lui-meme tant qu'une demande attend). Le menu *Mes seances comme moniteur* est affiche a toute personne ayant une demande en attente, staff compris.

- **"Accepter"** : le moniteur est **affecte aussitot** a la seance, le demandeur recoit *Reponse a une demande d'encadrer une seance* (« a accepte »), et les membres sont prevenus dans le recapitulatif hebdomadaire comme pour un volontariat. Refuse si le moniteur encadre deja une seance qui chevauche (bouton grise, etiquette *Conflit horaire*).
- **"Decliner"** : le demandeur recoit le meme courriel (« a decline »).
- Une demande dont la seance a **trouve un autre moniteur entre-temps** disparait de la liste ; si le moniteur l'accepte malgre tout depuis un onglet reste ouvert, l'acceptation est refusee et la demande close.

#### Indicateur dans la liste des seances

Dans la liste des seances, un badge orange (triangle d'exclamation) s'affiche a cote du bouton "Details" pour les seances sans moniteur assigne.

### 14. Fermer / Rouvrir une seance (staff/admin/moniteur de la seance)

La fermeture manuelle d'une seance empeche les nouvelles inscriptions sans annuler la seance (places occupees maintenues, inscrits existants conserves).

> **Seances passees** : les boutons Fermer, Annuler, Inscrire un membre et la gestion des moniteurs sont masques pour les seances dont la date est passee. Ces actions ne sont disponibles que pour les seances futures ou du jour.

#### Fermer une seance ouverte

1. Aller sur la page de detail d'une seance ouverte **future ou du jour**
2. Cliquer sur le bouton orange **"Fermer la seance"**
3. La seance passe au statut **Fermee** — les inscriptions sont bloquees

#### Rouvrir une seance fermee

1. Aller sur la page de detail d'une seance fermee
2. Cliquer sur le bouton vert **"Rouvrir la seance"**
3. La seance repasse au statut **Ouverte** — les inscriptions sont a nouveau possibles

| Statut | Description | Inscriptions |
| ------ | ----------- | ----------- |
| **Ouverte** | Seance ouverte normalement | Autorisees |
| **Fermee** | Fermee manuellement (quota, delai...) | Bloquees |
| **Annulee** | Seance annulee (avec motif) | Bloquees + notification inscrits |

### 15. Annuler une seance (staff/admin)

1. Aller sur la page de detail d'une seance ouverte **future ou du jour**
2. Cliquer sur le bouton rouge **"Annuler la seance"**
3. Une fenetre modale s'ouvre avec :
   - **Motif** (obligatoire) : Concours, Absence du moniteur, Formation, Meteo, Autre
   - **Commentaire** (optionnel) : texte libre pour preciser
4. Cliquer sur **"Confirmer l'annulation"**
5. Les inscrits sont notifies par email avec le motif et le commentaire

Le motif et le commentaire sont affiches sur la page de detail de la seance annulee, dans la section Statut.

### 16. Modifier une seance (staff/admin)

Il est possible de modifier une seance future non annulee directement depuis sa page de detail.

#### Conditions de modification

Une seance est modifiable si :

- Son statut est **Ouverte** ou **Fermee** (pas **Annulee**)
- Sa date est **aujourd'hui ou dans le futur**

#### Modifier une seance

1. Aller sur la page de detail de la seance
2. Cliquer sur le bouton **"Modifier la seance"** (en haut a droite, pour le staff/admin)
3. Modifier les champs :
   - **Date** : nouvelle date de la seance (ne peut pas etre dans le passe)
   - **Heure de debut / Heure de fin** : horaires
   - **Capacite maximale** : ne peut pas etre inferieure au nombre d'inscrits actuels
4. Cliquer sur **Enregistrer**

#### Mise a jour automatique lors de la generation de recurrences

Lors de la generation des seances pour un evenement recurrent, toutes les seances futures **sans moniteur assigne** sont automatiquement mises a jour avec les horaires et la capacite definis sur l'evenement. Cela permet de propager les modifications de l'evenement sur les seances a venir qui n'ont pas encore ete prises en charge par un moniteur.

#### Propagation des modifications d'evenement aux seances futures (Phase 41 + 50)

Quand vous editez un evenement existant, les modifications suivantes sont automatiquement appliquees aux seances futures non annulees (toutes, qu'elles aient ou non un moniteur affecte) :

- **Capacite maximale** : la nouvelle capacite est appliquee. Si le nombre d'inscrits actuel depasse la nouvelle capacite, les inscrits restent (rien n'est annule), mais la seance n'accepte plus de nouvelles inscriptions jusqu'a redescendre sous la limite.
- **Horaires (heure de debut / heure de fin des slots)** : les seances dont l'heure correspond a l'ancien slot recoivent les nouveaux horaires.
- **Jour de la semaine (evenement recurrent uniquement)** : si vous renseignez la date de debut sur l'edition avec une date qui tombe sur un jour de la semaine different (par exemple ancienne premiere occurrence un mardi, nouvelle date saisie un mercredi), toutes les seances futures non annulees sont automatiquement decalees du nombre de jours correspondant pour tomber sur le nouveau jour.

Limitations :

- L'ajout ou la suppression de slots ne provoque pas de regeneration automatique des seances : utilisez "Generer les seances" pour creer les nouvelles occurrences.
- Le decalage de jour n'agit que si vous renseignez explicitement la date de debut sur le formulaire d'edition (le champ est vide par defaut).
- Le recalcul du jour utilise la premiere seance future non-annulee comme reference. Si certaines seances ont ete deplacees individuellement vers un autre jour, le decalage commun s'appliquera quand meme et pourrait les re-aligner sur le nouveau jour.

### 16-bis. Inscription d'un membre rattache (foyer)

Un adherent peut inscrire a une seance, independamment de sa propre inscription, les autres membres de son **foyer**.

#### Ce qu'est un foyer

Le foyer est l'ensemble des fiches reliees par le champ **"Membre parent"** de Galette :

- le **chef de foyer** est le membre parent s'il y en a un, sinon le membre lui-meme ;
- le foyer est le chef de foyer plus toutes les fiches qui le declarent comme parent.

Concretement, un parent retrouve ses fiches filles, **et une fiche fille retrouve son parent ainsi que ses freres et soeurs**. La relation est symetrique : depuis une fiche fille connectee, on inscrit le parent ou une autre fiche fille exactement comme le parent inscrit ses enfants. La profondeur reste d'un seul niveau — une fiche fille de fiche fille n'est pas dans le foyer du grand-parent.

Appartenir au meme foyer ne donne aucun droit en soi : cela dit seulement **pour qui** on peut agir. L'eligibilite (compte actif, statut, cotisation) et la restriction de groupe de l'evenement restent verifiees personne par personne.

#### Principe de fonctionnement (Phase 42)

L'auto-inscription et l'inscription des membres rattaches sont regroupees derriere un bouton **"S'inscrire"** unique, a la fois sur les cards de l'onglet "M'inscrire à une prochaine séance", sur les cards "Mes inscriptions" et sur la page de detail d'une seance. Le rendu s'adapte au nombre d'options eligibles :

- **1 seule option (soi-meme OU un seul membre rattache)** : bouton direct **"S'inscrire : <nom>"** (pseudo du membre ou du membre rattache, a defaut son nom ; simplement **"S'inscrire"** pour soi sans pseudo). Un clic poste immediatement l'inscription, sans page intermediaire.
- **2 options ou plus** : bouton dropdown libelle **"S'inscrire"**. Le menu liste **Moi-même** (si l'on est eligible) puis chaque membre rattache eligible non deja inscrit (avec son pseudo a defaut, sinon son nom). Selectionner une ligne poste l'inscription correspondante.

Les membres rattaches deja inscrits sont exclus du menu (et un bouton de desinscription dedie est visible ailleurs sur la card / la page).

Les boutons d'inscription utilisent la couleur **primaire** du theme Galette (ambre), et non plus le vert : des adherents prenaient le bouton vert portant le nom de leur chien pour une confirmation d'inscription. Le vert est reserve a l'etat. Chaque card de l'onglet "M'inscrire à une prochaine séance" porte une etiquette d'etat explicite, a cote de *Ouverte* / *Complet* : orange **"Non inscrit"**, ou verte **"Inscrit"** quand le membre connecte est deja inscrit (card encore visible parce qu'un membre rattache peut s'inscrire). Sur une card multi-creneaux, l'etiquette est donnee par creneau ; elle est omise pour un creneau annule ou sur lequel on est en liste d'attente (etiquette *Liste d'attente* deja affichee).

La page intermediaire "Inscrire un membre rattache" n'existe plus : le choix se fait directement depuis le bouton.

#### Conditions verifiees a la soumission

- Appartenance au meme foyer dans Galette (relation `parent_id`, dans un sens ou dans l'autre)
- Appartenance du membre inscrit a un groupe requis par l'evenement, ou evenement sans restriction
- Seance ouverte avec places disponibles (sinon liste d'attente, voir 14)
- Moniteur affecte a la seance, sauf si l'evenement coche **"Autoriser les inscriptions sans moniteur"** (Phase 40)

#### Desinscrire un membre rattache

Sur la page de detail de la seance et sur la card "Mes inscriptions", chaque membre rattache deja inscrit apparait sur sa propre ligne avec son nom + pseudo et un bouton rouge **"Se desinscrire"**. Le bouton est visible meme si l'on n'est pas inscrit soi-meme et meme si le membre rattache appartient a un autre groupe.

#### Visibilite des seances

On voit dans la liste des seances toutes celles ouvertes aux groupes des membres de son foyer, meme si l'on n'appartient pas soi-meme a ces groupes. Sur l'onglet "M'inscrire à une prochaine séance", les cards dont aucune option (soi-meme et membres rattaches) n'est plus actionnable (deja inscrit partout) sont automatiquement masquees.

#### Cas particuliers

- Non eligible en son propre nom + 1 seul membre rattache eligible -> bouton direct au nom de ce membre
- Non eligible + plusieurs membres rattaches -> dropdown listant uniquement ceux-ci
- Aucune option eligible -> aucun bouton "S'inscrire" (un message explicatif s'affiche si pertinent)

### 17. Modale de confirmation de desinscription

Avant de valider une desinscription (en son propre nom), une **modale de confirmation** s'affiche avec :

- Le nom et le pseudo de l'adherent
- Un bouton **"Fermer"** pour revenir en arriere
- Un bouton rouge **"Confirmer"** pour valider la desinscription

Cela evite les desinscriptions accidentelles.

### 18. Pointage des presences (moniteur/staff)

Le pointage permet de marquer la presence ou l'absence des adherents inscrits a une seance passee (ou du jour).

#### Conditions d'acces

Le pointage est disponible pour les **responsables de groupe**, le **staff** et les **administrateurs**, sur les seances dont la date est **aujourd'hui ou passee**.

#### Pointer les inscrits

1. Aller sur la page de detail d'une seance passee ou du jour
2. La liste des inscrits affiche un tableau avec un **select de statut** par membre :
   - **Present** : l'adherent etait present — c'est la valeur **preselectionnee** pour toute inscription pas encore pointee
   - **Absent** : l'adherent etait absent
   - **Absent (excuse)** : l'adherent etait absent mais excuse
   - **Inscrit** : ni present ni absent, a choisir explicitement pour laisser une ligne non pointee
3. Ne changer que les lignes des absents, les autres sont deja sur *Present*
4. Cliquer sur **"Enregistrer le pointage"**

Une seance deja pointee reaffiche les statuts enregistres : la preselection sur
*Present* ne concerne que les lignes restees au statut *Inscrit*. Consequence a
connaitre : enregistrer sans rien toucher marque **tout le monde present**.

#### Inscrits qui ont change de groupe

Un adherent s'inscrit alors qu'il appartient au groupe requis par l'evenement,
puis change de groupe : son inscription, elle, ne bouge pas. Au pointage, il est
donc toujours dans la liste alors qu'il ne pourrait plus s'y inscrire aujourd'hui.

Sur la fiche de la seance, ces inscriptions portent une etiquette orange **"Hors
groupe"** a cote du nom, et un bandeau en tete de la liste en annonce le nombre.
Le controle est le meme que celui applique a l'inscription : appartenance directe
de l'adherent a l'un des groupes de l'evenement, sans elargissement au foyer. Un
evenement ouvert a tous n'affiche jamais l'etiquette.

C'est un **signalement, pas un blocage** : rien n'est annule automatiquement,
personne n'est prevenu par courriel. A vous de decider — pointer la personne
presente, ou annuler l'inscription avec le bouton rouge **X** (section 20). Le
meme signalement existe cote adherent, sur sa page *Mes inscriptions*.

L'etiquette n'est visible que par ceux qui gerent la seance (staff,
administrateurs, responsables de groupe, moniteurs affectes) : l'appartenance de
groupe d'un adherent n'a pas a s'afficher aux autres membres, qui voient pourtant
la meme liste depuis la Phase 72.

#### Presence hors inscription (walk-in)

Pour marquer la presence d'un adherent qui n'etait pas inscrit a la seance :

1. Dans la section **"Presence hors inscription"**, selectionner un membre dans le dropdown
2. Les membres eligibles sont ceux des groupes de l'evenement qui ne sont pas deja inscrits
3. Cliquer sur **"Ajouter"**
4. Le membre est ajoute avec le statut "Present (non inscrit)"

### 19. Inscription par procuration (moniteur/staff)

Les responsables de groupe et le staff peuvent inscrire un adherent a une seance :

1. Aller sur la page de detail d'une seance
2. Cliquer sur le bouton teal **"Inscrire un membre"**
3. Selectionner un membre dans la liste (nom + pseudo affiches)
4. Cliquer sur **"Inscrire"**

Les membres deja inscrits sont exclus de la liste. L'inscription est enregistree au nom du membre selectionne, avec une indication que l'inscription a ete effectuee par procuration.

### 20. Annuler l'inscription d'un membre (moniteur/staff/admin)

Le **staff**, les **administrateurs** et les **moniteurs affectes a la seance** peuvent annuler l'inscription d'un membre depuis la page de detail de la seance :

1. Aller sur la page de detail de la seance
2. Dans la liste **"Membres inscrits"**, un bouton rouge **X** s'affiche en bout de ligne pour chaque inscrit
3. Cliquer sur **X** ; une confirmation s'affiche
4. Valider — l'inscription est marquee comme annulee, la jauge est decrementee et la premiere personne sur liste d'attente est promue automatiquement (et notifiee par email) si applicable

A la difference de la desinscription par le membre lui-meme, le delai de desinscription configure sur l'evenement n'est **pas** controle ici : staff/moniteur peuvent corriger une inscription a tout moment.

### 21. Supprimer une seance (super-admin)

L'annulation d'une seance conserve tout : la ligne, les inscriptions, l'historique,
et les inscrits sont prevenus par courriel. C'est ce qu'il faut utiliser quand une
seance n'a pas lieu. La **suppression**, elle, ne laisse rien : elle sert a reparer
une seance qui n'aurait jamais du exister (mauvaise date, doublon issu d'un creneau
mal regle, reliquat d'un evenement remanie).

Elle est donc reservee au **super-administrateur**.

1. Aller sur la page de detail de la seance
2. Cliquer sur le bouton rouge **"Supprimer la seance"**, dans la barre d'actions
3. La fenetre de confirmation recapitule ce qui va disparaitre : nombre
   d'inscriptions, de places en liste d'attente et d'affectations de moniteur
4. Cliquer sur **"Supprimer definitivement"**

Consequences :

- La seance et **toutes** ses donnees liees sont effacees : inscriptions, liste
  d'attente, affectations de moniteur, notifications en attente
- **Aucun courriel n'est envoye** aux membres qui perdent leur place
- L'operation est **irreversible** : il n'y a pas de corbeille
- Une entree est ecrite dans le journal Galette (« [Cours] Seance supprimee »)
  avec la date de la seance et le nombre d'inscrits concernes
- On est redirige vers la fiche de l'evenement, qui liste les seances restantes

Le bouton est visible quel que soit le statut ou la date de la seance : une seance
passee peut donc aussi etre supprimee, ce qui efface la trace de presence
correspondante. A n'utiliser qu'en connaissance de cause.

### 22. Regenerer les seances d'un evenement (super-admin)

Le bouton **"Generer les seances"** ne fait qu'**ajouter** : il cree les dates
manquantes et saute celles qui existent deja. C'est le bon comportement pour la
tache nocturne, mais pas apres avoir remanie un evenement. Si vous changez les
creneaux, les saisons ou la recurrence d'un evenement qui a deja plusieurs semaines
de seances au planning, les anciennes seances restent en place : leur date est deja
prise.

**"Regenerer les seances"** fait table rase avant de regenerer.

1. Aller sur la fiche de l'evenement (statut **Valide** obligatoire)
2. Cliquer sur le bouton rouge **"Regenerer les seances"**, dans la barre
   d'actions en bas de page
3. La fenetre de confirmation affiche le nombre de seances a venir qui seront
   supprimees, ainsi que les inscriptions, places en liste d'attente et
   affectations de moniteur perdues
4. Cliquer sur **"Supprimer et regenerer"**

Deroulement :

1. **Toutes** les seances datees d'aujourd'hui ou plus tard sont supprimees, quel
   que soit leur statut (ouverte, fermee, annulee), avec leurs inscriptions, leurs
   listes d'attente et leurs affectations de moniteur
2. Les seances sont recreees a partir de la definition **actuelle** de
   l'evenement : creneaux actifs, saisons, type et intervalle de recurrence,
   fenetre `advance_weeks`, dates de fermeture du club (les dates fermees
   reviennent en seances **Annulees** portant le libelle de la fermeture)
3. Les responsables de groupe sont invites a se porter volontaires sur les
   nouvelles seances, via le recapitulatif quotidien habituel

Points d'attention :

- Les **seances passees ne sont jamais touchees** : elles constituent l'historique
  de presence
- **Aucun courriel d'annulation** n'est envoye aux membres qui perdent leur place ;
  un message d'avertissement rappelle combien d'inscriptions ont ete supprimees
- Pour un evenement recurrent, le rythme est repris a partir de la derniere seance
  restante (donc passee) ; si l'evenement n'a plus aucune seance, la date de
  premiere seance saisie a la creation sert de point de depart
- Pour un evenement ponctuel, la seance n'est recreee que si sa date initiale est
  encore a venir
- Si rien ne peut etre recree, un message invite a verifier les creneaux, les
  saisons et la recurrence de l'evenement (un creneau desactive ou hors saison ne
  produit aucune seance)
- L'operation est tracee dans le journal Galette (« [Cours] Seances regenerees »)
  avec le detail des suppressions et des recreations

---

## Preferences de notifications (adherent)

Chaque adherent connecte peut gerer ses preferences de notifications depuis le menu **Mes inscriptions > Mes notifications** (ou via le lien disponible dans la page "Mes inscriptions").

- **Par defaut**, les notifications sont **activees** pour tous les adherents — il faut les desactiver manuellement si on ne souhaite plus les recevoir
- Decocher **"Recevoir les notifications par email"** pour ne plus recevoir aucun email automatique du plugin (nouvelles seances, promotion liste d'attente, annulation...)
- Cliquer sur **Enregistrer** pour sauvegarder

La preference est stockee en base de donnees. Tant qu'un adherent n'a pas decoche l'option, il recoit les notifications normalement.

---

## Preferences du plugin (staff / admin)

Le menu **Configuration > Réglages des plugins > Cours** regroupe les parametres de configuration du plugin (Galette 2.0 ; en 1.3 : **Gestion des inscriptions > Preferences**). L'entree est visible du staff et des administrateurs.

Les sections **Notifications email** et **Generation automatique** sont accessibles aux **administrateurs uniquement**. Les sections **Groupes de moniteurs** et **Dates de fermeture** sont accessibles au **staff et aux administrateurs**.

### Notifications email (admin uniquement)

Cocher **"Activer les notifications email"** pour activer ou desactiver toutes les notifications automatiques du plugin (soumission, validation, rejet, nouvelles seances, promotion liste d'attente, annulation de seance). Desactive par defaut.

### Groupes de moniteurs (staff / admin)

La section **Groupes de moniteurs** liste les groupes Galette dont les **responsables** sont les moniteurs du club (par exemple les groupes d'education). Seuls ces responsables ont une ligne au [planning moniteurs](#planning-moniteurs) ; leurs simples membres n'y figurent pas. Laisser la liste vide vide le planning. Preference `courses_instructor_groups` (identifiants de groupes separes par des virgules).

### Dates de fermeture du club (staff / admin)

La section **"Dates de fermeture"** permet de saisir des periodes de fermeture (vacances, feries, concours, AG...). Les seances recurrentes tombant sur ces dates sont **creees automatiquement en statut Annule**, avec le motif "Fermeture du club" et le libelle saisi en commentaire d'annulation.

- Cliquer sur **"Ajouter une periode de fermeture"** pour ajouter une plage
- Renseigner les dates **De** et **Au** via le selecteur calendrier
- Renseigner le **Motif** (champ libre, max 120 caracteres) : ex. "Fermeture annuelle", "Concours regional", "AG annuelle", "Vacances de Noel"
- Cliquer sur la corbeille rouge pour supprimer une plage
- Cliquer sur **Enregistrer** pour sauvegarder

Lors de la generation automatique des seances (bouton "Generer les seances" ou tache cron), toute date tombant dans une periode de fermeture donne lieu a une seance creee en `Annule` (et non plus sautee). Les membres voient ainsi le creneau dans le calendrier avec le motif explicite, ce qui evite toute confusion sur l'absence de seance. Aucune notification d'invitation moniteur n'est envoyee pour ces seances annulees a la creation.

**Cascade automatique aux seances deja existantes** : a l'enregistrement des preferences, toutes les seances futures (a partir d'aujourd'hui) deja planifiees au statut **Ouverte** ou **Fermee** et tombant dans une periode de fermeture sont automatiquement basculees en **Annulee** avec le motif "Fermeture du club" et le libelle saisi en commentaire. Les inscrits recoivent un courriel d'annulation et la liste d'attente est purgee + notifiee, exactement comme une annulation manuelle. Les seances deja annulees ne sont jamais retouchees (idempotent : re-sauver les memes preferences ne re-envoie aucun courriel). Un message de confirmation indique le nombre de seances impactees.

### Generation automatique des seances (admin uniquement)

**Galette 2.0 : la commande cron de Galette.** Galette 2.0 n'a plus besoin d'une URL par plugin : une seule tache cron, `php /chemin/vers/galette/bin/console cron` toutes les 5 minutes par exemple, lance toutes les taches planifiees de l'instance, dont celle du plugin, `courses:daily`. Elle fait exactement le travail de l'URL ci-dessous (generation des seances, recapitulatif moniteur, recapitulatif hebdomadaire membre le jour choisi), **une fois par jour**, a partir de l'heure **"Travail quotidien a partir de"** des preferences du plugin (6 h par defaut). Elle a besoin de l'URL du site des preferences generales de Galette (liens de desinscription) : sans elle, elle refuse de tourner et le dit. Commandes utiles : `bin/console cron --list` (taches connues), `bin/console cron --only courses:daily -v --now` (lancer tout de suite, sans attendre l'heure ; ne refait rien si le travail du jour est deja fait, le jour est memorise dans `courses_last_daily_run`). **Utiliser l'une ou l'autre voie, jamais les deux.**

La section **"Generation automatique des seances"** affiche une URL a transmettre a votre responsable technique pour programmer une tache automatique sur le serveur. Cette tache genere chaque nuit les seances des evenements recurrents valides, sans intervention manuelle.

- L'URL contient un **code de securite** unique (genere automatiquement)
- Cliquer sur l'icone **copier** pour copier l'URL dans le presse-papier
- Transmettre l'URL a votre administrateur systeme pour qu'il programme la tache (exemple : chaque jour a 6h du matin)
- Cette tache effectue **deux operations en une seule passe** :
  1. **Generation des nouvelles seances** des evenements recurrents valides (fenetre de generation = parametre `advance_weeks`)
  2. **Envoi du récapitulatif quotidien moniteur** : sweep de la queue d'invitations accumulees pendant la journee, regroupement par responsable de groupe, et envoi d'un seul mail consolide listant toutes les seances en attente d'un moniteur (Phase 36)
- Chaque generation de seances est enregistree dans le **journal Galette** (menu Historique) avec le detail par evenement (nombre de seances creees) et le compte d'emails récapitulatifs envoyés
- Cette URL est publique mais protegee par le code de securite — seule cette URL permet de declencher la generation

#### Configuration de la tache cron (responsable technique)

Sur un serveur Linux, ajouter une seule ligne dans la crontab :

```cron
0 6 * * * curl -s "https://VOTRE_DOMAINE/plugins/courses/cron/generate-sessions?token=VOTRE_TOKEN" > /dev/null
```

Remplacer `VOTRE_DOMAINE` et `VOTRE_TOKEN` par les valeurs affichees dans la section **Generation automatique des seances** des preferences. **Cette unique entree cron suffit** : elle declenche la generation des seances ET l'envoi du récapitulatif moniteur.

Le champ de cette section contient l'**URL complete**, prete a coller : le bouton copier donne directement `https://.../plugins/courses/cron/generate-sessions?token=...`. Elle est construite sur l'**URL du site** des preferences generales de Galette (`pref_galette_url`), pas sur l'en-tete `Host` de la requete.

> **Si cette URL du site n'est pas renseignee**, le champ n'affiche qu'un chemin (`/plugins/courses/...`) et un avertissement le signale. Un chemin **n'est pas une URL** : `curl "/plugins/..."` echoue sur « URL malformee », et dans une crontab avec `-s` et sans `MAILTO`, cet echec ne laisse aucune trace — la tache semble programmee et ne fait rien, toutes les nuits. Renseigner l'URL du site regle le probleme ici et retablit du meme coup les liens de desinscription en pied de courriel, qui dependent de la meme preference.

**Horaire recommande** : tot le matin (6h-8h). Les responsables qui se sont portes volontaires la veille au soir (ou les nouvelles seances creees dans la nuit) sont visibles a leur prochaine consultation des emails. La latence maximum entre la creation d'une seance et la reception du courriel récapitulatif est de **24 heures** ; ce tradeoff a ete accepte pour atteindre l'objectif "1 mail/jour max" pour les responsables multi-groupes.

#### Endpoint dédié au récapitulatif (optionnel, multi-creneaux)

Si vous souhaitez separer les deux operations (par exemple : récapitulatif tôt le matin, generation un peu plus tard), un second endpoint est disponible :

```cron
0 6 * * * curl -s "https://VOTRE_DOMAINE/plugins/courses/cron/send-digest?token=VOTRE_TOKEN" > /dev/null
0 7 * * * curl -s "https://VOTRE_DOMAINE/plugins/courses/cron/generate-sessions?token=VOTRE_TOKEN" > /dev/null
```

Note : la deuxieme commande appellera quand meme `sendDailyDigest()` en fin d'execution, mais la queue sera deja vide (sweepee par la premiere) — pas de doublon de mail, juste une passe a vide.

#### Verification

Apres execution, le retour HTTP contient un resume textuel :

```text
[2026-05-04 06:00:01] Auto-generation complete. 12 session(s) created.
Cours debutant: 4 session(s) created
Cours ado: 4 session(s) created
Entrainement adulte: 4 session(s) created
Digest: 3 email(s) sent, 18 session(s) listed, 0 error(s).
```

Le compte `Digest: N email(s) sent` (texte natif de sortie du cron) confirme l'envoi du récapitulatif moniteur. Si une seance est creee mais qu'aucun moniteur n'est responsable de son groupe (ou que tous se sont desinscrits des notifications), le compteur reste a 0 — c'est normal.

#### Si rien ne semble partir

Le premier geste est de **lancer l'URL a la main**, depuis n'importe quel poste : elle repond en texte clair, avec les compteurs. Ce que dit la reponse :

| Reponse | Diagnostic |
|---|---|
| `403 Unauthorized` | Le token ne correspond pas. Typiquement : le bouton **Regenerer le jeton** a ete utilise et la crontab est restee sur l'ancienne URL. |
| Un rapport avec des compteurs a 0 | Le cron fonctionne, il n'y a rien a envoyer. Voir les filtres ci-dessous. |
| Un rapport avec des chiffres | Le cron fonctionne quand on l'appelle : c'est donc **la ligne de crontab** qui est en cause — verifier qu'elle commence bien par `https://`. |

Si l'appel manuel envoie mais que le cron non, verifier dans l'ordre : l'URL de la crontab est **absolue** ; le token est le token courant ; les **notifications sont activees** dans les preferences du plugin ; aucune **adresse de test** n'y est renseignee (elle detourne tous les courriels vers elle, avec un objet prefixe `[TEST → ...]`).

Le **jour du récapitulatif hebdomadaire** merite une mention a part : il est compare a `date('N')` **dans le fuseau horaire du serveur**, pas dans celui du club. Un cron programme peu apres minuit peut donc tomber la veille pour PHP, et l'hebdomadaire etre indefiniment « skipped ». La sortie de l'endpoint le dit explicitement (`today is day X, configured day is Y`), et `&force=1` permet de le declencher hors de son jour pour verifier.

Enfin, des compteurs a 0 sont souvent legitimes. Au moment du balayage, une ligne en attente n'est retenue que si la seance est **ouverte**, **a venir**, **sans moniteur**, et si le membre est **actif**, a une **adresse de courriel** et n'est pas desabonne. Un moniteur qui se porte volontaire entre l'empilement et le balayage fait disparaitre la ligne sans courriel : c'est voulu.

Trace cote Galette : le plugin ecrit dans l'historique `[Courses] Cron: sessions generated`, `[Courses] Email sent` et `[Courses] Email send failed`. Une absence totale d'entrees sur plusieurs jours signifie que la tache n'atteint jamais le site.

---

## Modeles de courriels (admin)

Le menu **Configuration > Réglages des plugins > Modèles de courriels des cours** (Galette 2.0 ; en 1.3 : **Gestion des inscriptions > Modeles de courriels**, accessible aux **administrateurs uniquement**) permet de personnaliser les textes des emails automatiques du plugin.

14 modeles sont disponibles :

| Modele | Destinataires | Declencheur |
| ------ | ------------ | ----------- |
| Soumission pour validation | Administrateurs | Soumission d'un evenement (immediat) |
| Evenement valide | Createur de l'evenement | Validation par le staff (immediat) |
| Evenement rejete | Createur de l'evenement | Rejet par le staff (immediat) |
| Nouvelles seances generees (moniteurs) | Responsables de groupe concernes | Generation de seances ou reactivation sans moniteur — **empile dans le récapitulatif quotidien** (Phase 36) |
| Récapitulatif quotidien — seances a encadrer (moniteurs) | Responsables de groupe | 1× par jour via cron — recap des seances sans moniteur |
| Seance ouverte (premier moniteur affecte) | Adherents eligibles | Affectation du premier moniteur — **empile dans le récapitulatif hebdomadaire** (Phase 59) |
| Seance ouverte aux inscriptions (sans moniteur) | Adherents eligibles | Creation de seance sur evenement opt-in `allow_registration_without_instructor` — **empile dans le récapitulatif hebdomadaire** |
| Récapitulatif hebdomadaire — vos prochaines seances (membres) | Membres + parents (centralisation) | 1× par semaine via cron, jour configurable dans Preferences |
| Promotion de la liste d'attente | Membre promu + parent | Place liberee → promotion auto (immediat) |
| Seance annulee (inscrits) | Membres inscrits + parents | Annulation d'une seance (immediat) |
| Seance annulee (liste d'attente) | Membres en liste d'attente + parents | Annulation d'une seance (immediat) |
| Moniteur absent — seance sans moniteur | Responsables de groupe de l'evenement (a defaut : administrateurs), sauf le moniteur absent | Un moniteur se declare absent et la seance n'a plus aucun moniteur (immediat) |
| Demande d'encadrer une seance (moniteur) | Moniteur sollicite | Un responsable ou un gestionnaire de la seance le sollicite (immediat) |
| Reponse a une demande d'encadrer une seance | Personne qui a sollicite | Le moniteur accepte ou decline (immediat) |

**Regroupement parent/enfants (Phase 59)** : pour tous les courriels destines a un membre, le parent (lien `parent_id` dans la fiche Galette) reçoit aussi le mail. Si l'enfant a son propre email **distinct** du parent, il reçoit egalement son propre mail. Si l'enfant n'a pas d'email ou partage celui du parent, seul le parent est notifie (pas de doublon).

Chaque modele dispose :

- D'un **sujet** (objet de l'email)
- D'un **corps** (contenu de l'email, avec variables disponibles affichees sous forme de pastilles cliquables)

La variable `{event_description}` est disponible dans tous les modeles lies a un evenement ou une seance, sauf *Moniteur absent* (alerte interne, qui propose `{instructor_name}` et `{reason_block}`) et *Reponse a une demande* (`{instructor_name}`, `{answer}` = « a accepte » / « a decline »). *Demande d'encadrer une seance* propose `{requester_name}`. Elle est inseree automatiquement apres les informations principales (nom, lieu, date/heure) et est vide si l'evenement n'a pas de descriptif.

Cliquer sur **Reinitialiser** pour revenir au modele par defaut.

---

## Se desabonner des emails automatiques

Chaque email automatique envoye par le plugin contient, en bas du message, un **lien de desinscription personnalise** unique par destinataire.

En cliquant sur ce lien, l'adherent est redirige vers une page de confirmation et desactive automatiquement la reception des emails du plugin, sans avoir a se connecter a Galette.

Ce systeme est independant des preferences de notifications accessibles dans le menu. Les deux methodes permettent d'arreter les emails :

- **Via le lien dans l'email** : en un clic, sans connexion, irreversible jusqu'a reactivation manuelle
- **Via le menu Mes inscriptions > Mes notifications** : toggle on/off, connexion requise

Pour reactiver les notifications apres desinscription via le lien, l'adherent doit se connecter et recocher l'option dans **Mes inscriptions > Mes notifications**.

---

## Workflow de validation

Le plugin met en place un workflow de validation pour les evenements crees par les responsables de groupe ou par les moniteurs (Phase 46).

### Principe

1. Un **responsable de groupe** ou un **moniteur** (membre affecte comme moniteur sur au moins une seance) cree un evenement (statut automatique : **Brouillon**)
2. Il clique sur **"Soumettre pour validation"** sur la page de detail de l'evenement
3. L'evenement passe au statut **En attente** et le staff/admin est notifie par email
4. Un membre du **staff** ou un **administrateur** peut alors :
   - **Valider** l'evenement (bouton vert **"Valider"**) : l'evenement passe au statut **Valide**, **ses seances sont creees a ce moment-la**, et le createur est notifie. Les adherents ne recoivent **aucun** courriel de publication (le modele correspondant a ete supprime en Phase 34) ; les responsables de groupe recoivent l'invitation a se porter volontaires via le recapitulatif quotidien
   - **Rejeter** l'evenement (bouton rouge **"Rejeter"**) : l'evenement retourne au statut **Brouillon**, le createur est notifie et peut modifier puis resoumettre

### Cas particulier : staff et administrateurs

Le staff et les administrateurs peuvent :

- Choisir n'importe quel statut directement dans le formulaire de creation/edition
- Creer un evenement directement au statut **Valide** sans passer par le workflow
- Valider/rejeter les evenements en attente depuis la liste des evenements ou la page de detail

### Boutons de workflow

| Bouton | Visible quand | Qui peut cliquer |
| ------ | ------------- | ---------------- |
| **Soumettre pour validation** | Statut = Brouillon | Createur (responsable de groupe ou moniteur) ou staff/admin |
| **Valider** | Statut = En attente | Staff / Admin |
| **Rejeter** | Statut = En attente | Staff / Admin |

### Notifications email

Le plugin envoie des notifications automatiques :

| Evenement | Destinataires | Quand | Contenu |
| --------- | ------------ | ----- | ------- |
| Soumission pour validation | Administrateurs | Immediat | Nom de l'evenement + createur |
| Validation | Createur | Immediat | Confirmation que l'evenement est publie |
| Rejet | Createur | Immediat | Information que l'evenement est rejete et remis en brouillon |
| **Récapitulatif quotidien** (moniteurs) | Responsables de groupe concernes | **1 fois par jour** par le cron | Liste consolidee de toutes les seances en attente d'un moniteur (regroupees par evenement) — invitation a se porter volontaire |
| Seance ouverte (premier moniteur affecte) | Adherents eligibles | Immediat | La seance est desormais ouverte (nom, descriptif, date/heure, moniteur), invitation a s'inscrire |
| Promotion liste d'attente | Membre promu | Immediat | Confirmation d'inscription automatique avec nom, descriptif, date/heure |
| Annulation de seance | Inscrits a la seance | Immediat | Information d'annulation avec nom, descriptif, date/heure |

**Récapitulatif quotidien moniteur (Phase 36)** : pour limiter le nombre de courriels recus par les responsables de groupe (notamment ceux en charge de plusieurs groupes), les invitations a se porter volontaire comme moniteur sont **regroupees** dans un seul courriel quotidien envoye par le cron. Concretement : chaque fois qu'une seance est creee (creation d'evenement, generation recurrente, reactivation d'une seance annulee), une ligne est empilee dans la queue interne ; le cron quotidien sweep cette queue et envoie un seul courriel récapitulatif par moniteur listant toutes les seances disponibles ce jour-la, regroupees par evenement. Si une seance recoit un moniteur ou est annulee entre l'enqueue et l'envoi, elle disparait silencieusement du récapitulatif.

Chaque email individuel contient un **lien de desinscription personnalise** en pied de message.

Les emails sont envoyes via le systeme de mail de Galette. Le sujet est prefixe par `[Cours]`.

---

## Restrictions par groupe

Un evenement peut etre restreint a certains groupes d'adherents :

1. A la creation ou edition de l'evenement, cocher les groupes autorises
2. Seuls les membres de ces groupes pourront voir et s'inscrire aux seances de cet evenement

Si aucun groupe n'est selectionne, l'evenement est ouvert a tous les adherents.

### Acces via membre lie (foyer)

Si un adherent n'est pas directement membre d'un groupe autorise, le systeme verifie aussi les groupes des autres membres de son **foyer** (parent, freres et soeurs, enfants — voir 16-bis). Si l'un d'eux appartient a un groupe autorise, l'acces est accorde.

Cela permet par exemple a un parent qui n'est pas dans le groupe "Club canin" de voir un evenement restreint a ce groupe si son enfant y est membre — et, symetriquement, a une fiche fille de voir l'evenement ouvert au groupe de son parent ou de sa soeur.

Attention a la distinction : cet acces ouvre la **visibilite** de l'evenement et permet d'agir pour la personne concernee. Il ne dispense pas de la regle d'auto-inscription, qui reste stricte — pour s'inscrire *en son propre nom*, il faut appartenir soi-meme au groupe requis.

### Filtrage automatique

Le filtrage par groupe s'applique automatiquement dans les listes :

- **Liste des evenements** : un membre regulier ne voit que les evenements ouverts a ses groupes (ou sans restriction)
- **Liste des seances** : seules les seances d'evenements accessibles sont affichees
- Les **responsables de groupe** voient les evenements de leurs groupes + leurs propres evenements
- Le **staff** et les **administrateurs** voient tous les evenements sans restriction

---

## Jauge de capacite

La jauge de remplissage utilise des barres de progression colorees :

- **Verte** : moins de 75% de remplissage
- **Jaune** : entre 75% et 100%
- **Rouge** : seance pleine (100%)

La jauge est visible sur la liste des seances et sur la page de detail de chaque seance.

---

## Types d'evenements

7 types sont pre-configures a l'installation :

| ID | Label |
| -- | ----- |
| 1 | Cours |
| 2 | Entrainement |
| 3 | Competition |
| 4 | Decouverte |
| 5 | Formation |
| 6 | Stage |
| 7 | Autre |

Pour ajouter ou modifier des types, intervenir directement en base de donnees dans la table `galette_courses_types`.

---

## Navigation et menus

### Menu "Mes inscriptions" (tous les adherents connectes)

| Sous-menu | Visible par | Description |
| --------- | ----------- | ----------- |
| Mes inscriptions | Tous | S'inscrire aux seances et consulter ses inscriptions (dashboard membre) |
| Mes seances comme moniteur | Membres affectes comme moniteur | Toutes les seances ou l'utilisateur est instructeur |
| Mes notifications | Tous | Mes preferences de notifications email |

La page **Mes inscriptions** comprend deux onglets (l'onglet "Mes inscriptions" est actif par defaut a l'arrivee sur la page) :

- **Mes inscriptions** : seances a venir, annulees et passees
- **M'inscrire à une prochaine séance** : catalogue des seances disponibles avec filtres (type, activite, date) et inscription directe, suivi d'une section rouge "Seances annulees" listant les creneaux futurs annules (informatif, sans inscription)

La page **Mes seances comme moniteur** est visible pour :

- les **responsables de groupe** — meme sans seance comme moniteur — afin qu'ils puissent se proposer comme moniteur via l'onglet *Se proposer moniteur* ;
- tout autre membre affecte a au moins une seance comme instructeur (typiquement un membre regulier assignee par le staff, mais aussi un admin/staff lui-meme affecte ponctuellement).

Les admins et le staff ne voient pas l'entree par defaut : ils gerent les affectations de moniteurs depuis le menu *Gestion des inscriptions*.

Elle presente deux onglets (l'onglet "Mes seances comme moniteur" est actif par defaut a l'arrivee sur la page) :

- **Mes seances comme moniteur** : seances groupees en quatre sections (*Prochaine seance*, *A venir*, *Annulees*, *Passees* repliable). Chaque carte affiche le nom de l'evenement, la date, le lieu, le ou les moniteurs, la jauge d'inscrits, et propose les boutons **Details**, **iCal** et — si l'utilisateur est responsable de groupe, staff ou admin — **Export CSV des inscrits**.
- **Se proposer moniteur** : catalogue des seances sans moniteur ou l'utilisateur peut se proposer (avec filtres Type / Activite / Date et boutons **"Filtrer"** + **"Effacer les filtres"**, identiques a "Mes inscriptions"), suivi d'une section rouge "Seances annulees" listant les creneaux futurs annules dans son perimetre (informatif, sans bouton "Se porter volontaire") — les seances ou l'utilisateur est deja moniteur ne sont pas reprises ici (elles figurent dans l'onglet "Mes seances comme moniteur")

### Menu "Gestion des inscriptions" (moniteur, responsable de groupe, staff, admin)

Le menu apparait des qu'un membre est **auteur d'evenements** (Phase 46) :

- responsable de groupe (peut creer des evenements pour ses groupes), OU
- moniteur (membre affecte sur au moins une seance) — peut creer ses propres evenements meme sans etre responsable de groupe, OU
- staff / admin (acces complet).

| Sous-menu | Visible par | Description |
| --------- | ----------- | ----------- |
| Evenements | Auteur (moniteur, responsable, staff, admin) | Liste des evenements (avec bouton "Ajouter un evenement" en haut de page) ; chaque utilisateur voit ses propres evenements (toute statut) + tous les evenements valides |
| Seances | Auteur | Liste complete des seances avec filtres avances |
| Gestion des inscriptions | Responsable de groupe+ | Toutes les inscriptions (le moniteur seul n'y a pas acces, il gere ses inscriptions via le detail de seance) |
| Statistiques | Moniteur / Staff / Admin | Statistiques de participation |
| Preferences | Staff / Admin | Parametres du plugin |
| Modeles de courriels | Admin uniquement | Modeles d'emails |

> Note : l'entree "Ajouter un evenement" a ete retiree du menu (doublon avec le bouton present en haut de la liste des evenements).

### Tableau de bord

- **Dashboard admin** : lien "Gestion des inscriptions" vers la liste des evenements (staff / admin)
- **Dashboard personnel** : lien "Mes inscriptions" vers les inscriptions de l'adherent (tous les connectes)

---

## Routes du plugin

Toutes les routes sont prefixees par `/plugins/courses/`.

| Methode | URL | Description |
| ------- | --- | ----------- |
| GET | `/events` | Liste des evenements |
| POST | `/events/filter` | Filtrer les evenements |
| GET | `/event/add` | Formulaire de creation |
| POST | `/event/add` | Enregistrer un nouvel evenement |
| GET | `/event/{id}` | Detail d'un evenement |
| GET | `/event/{id}/edit` | Formulaire d'edition |
| POST | `/event/{id}/edit` | Enregistrer les modifications |
| GET | `/event/{id}/remove` | Confirmation de suppression |
| POST | `/event/remove` | Supprimer l'evenement |
| POST | `/event/{id}/submit` | Soumettre pour validation |
| POST | `/event/{id}/validate` | Valider l'evenement |
| POST | `/event/{id}/reject` | Rejeter l'evenement |
| POST | `/event/{id}/generate-sessions` | Generer les seances recurrentes |
| GET | `/sessions` | Liste des seances |
| POST | `/sessions/filter` | Filtrer les seances |
| GET | `/session/{id}` | Detail d'une seance |
| GET | `/session/{id}/edit` | Formulaire de modification de seance (staff/admin) |
| POST | `/session/{id}/edit` | Enregistrer la modification de seance |
| POST | `/session/{id}/register` | S'inscrire a une seance |
| POST | `/session/{id}/unregister` | Se desinscrire d'une seance |
| POST | `/session/{id}/waitlist` | Rejoindre la liste d'attente |
| POST | `/session/{id}/leave-waitlist` | Quitter la liste d'attente |
| POST | `/session/{id}/assign-instructor` | Affecter un moniteur (staff) |
| POST | `/session/{id}/remove-instructor` | Retirer un moniteur (staff) |
| POST | `/session/{id}/volunteer-instructor` | Se porter volontaire (responsable de groupe) |
| POST | `/session/{id}/close` | Fermer une seance ouverte (staff) |
| POST | `/session/{id}/reopen` | Rouvrir une seance fermee (staff) |
| POST | `/session/{id}/cancel` | Annuler une seance (staff) |
| POST | `/session/{id}/reactivate` | Reactiver une seance annulee (staff) |
| POST | `/session/{id}/mark-attendance` | Pointer les presences (moniteur/staff) |
| POST | `/session/{id}/walk-in` | Ajouter une presence hors inscription (moniteur/staff) |
| GET | `/session/{id}/proxy-register` | Formulaire d'inscription par procuration |
| POST | `/session/{id}/proxy-register` | Inscrire un membre par procuration |
| POST | `/session/{id}/proxy-unregister` | Annuler une inscription (staff/admin/moniteur de la seance) |
| POST | `/session/{id}/parent-register` | Inscrire un membre de son foyer |
| POST | `/session/{id}/parent-unregister` | Desinscrire un membre de son foyer |
| GET | `/session/{id}/ical` | Export iCal d'une seance |
| GET | `/session/{id}/export-registrations` | Export CSV inscrits + liste d'attente (staff) |
| GET | `/session/{id}/mail` | Pre-selectionner les inscrits dans le mailing Galette (staff / responsable) |
| GET | `/session/{id}/mail-instructors` | Formulaire "Contacter le moniteur / l'organisateur" (inscrit ou liste d'attente, foyer compris) |
| POST | `/session/{id}/mail-instructors` | Envoi du message aux moniteurs / a l'organisateur |
| GET | `/my-registrations` | Mes inscriptions |
| GET | `/my-registrations/ical` | Export iCal de toutes mes inscriptions |
| GET | `/my-instructor-sessions` | Mes seances comme moniteur (visible si moniteur d'au moins une seance) |
| GET | `/registrations` | Toutes les inscriptions |
| POST | `/registrations/filter` | Filtrer les inscriptions |
| GET | `/stats` | Statistiques de participation |
| GET | `/preferences` | Preferences du plugin (staff/admin) |
| POST | `/preferences` | Sauvegarder les preferences |
| GET | `/admin/mail-templates` | Modeles de courriels (admin) |
| POST | `/admin/mail-templates` | Sauvegarder les modeles |
| GET | `/my-preferences` | Preferences notifications adherent |
| POST | `/my-preferences` | Sauvegarder preferences adherent |
| GET | `/cron/generate-sessions` | Generation automatique des seances + sweep récapitulatif moniteur (token, sans auth) |
| GET | `/cron/send-digest` | Sweep autonome de la queue récapitulatif moniteur (token, sans auth) |
| GET | `/unsubscribe/{token}` | Desinscription emails en un clic (public, sans auth) |

---

## Journal des actions (Historique Galette)

Toutes les actions de gestion du plugin sont tracees dans le journal standard de
Galette (menu *Configuration > Historique*). L'intitule de l'action **et** sa
description sont traduits et rediges en clair.

La description nomme ce sur quoi l'action a porte plutot que des identifiants :
la seance est designee par son evenement, son jour et son horaire, l'adherent
par son nom. Le detail utile suit (position en liste d'attente, motif
d'annulation, nombre de lignes de pointage enregistrees, capacite avant/apres).
Les identifiants techniques restent indiques entre parentheses (`(n°42)`) pour
retrouver la ligne en base en cas de besoin.

Exemples :

| Action | Description |
| ------ | ----------- |
| `[Cours] Inscription a la seance` | seance « Cours debutants » du samedi 14 mars 2026, 10:00-11:30 (n°128) — adherent DUPONT Marie (n°45) |
| `[Cours] Seance annulee` | seance « Cours debutants » du samedi 14 mars 2026, 10:00-11:30 (n°128) — motif : Moniteur absent |
| `[Cours] Pointage enregistre` | seance « Cours debutants » du samedi 14 mars 2026, 10:00-11:30 (n°128) — 12 ligne(s) enregistree(s) |

La colonne *Utilisateur* du journal indique deja **qui** a effectue l'action : la
description ne le repete pas. Quand un parent inscrit un membre rattache, c'est
donc le nom de l'enfant qui figure dans la description, et celui du parent dans
la colonne Utilisateur.

Les descriptions sont ecrites dans la langue de la personne connectee au moment
de l'action, et dans celle de l'association pour les entrees ecrites par le cron.

## Traductions

Le plugin est entierement traduit en francais. Les traductions sont gerees via le systeme standard gettext de Galette.

### Fichiers de traduction

| Fichier | Description |
| ------- | ----------- |
| `lang/courses_fr_FR.utf8.po` | Source des traductions francaises generiques (format PO, editable) |
| `lang/fr_FR.utf8/LC_MESSAGES/courses.mo` | Traductions generiques compilees (format MO binaire) |
| `lang/courses_fr_FR.utf8_local_lang.php` | Surcharges locales propres a chaque association (URL d'espace adherent, signature, terminologie metier) |

### Langue des courriels

Les courriels envoyes par le plugin sont **toujours rediges dans la langue de
l'association** (preference Galette « Langue par defaut »), et non dans celle de
la personne qui declenche l'envoi : le destinataire est quelqu'un d'autre.

C'est particulierement important pour les envois par le cron (digests quotidien
moniteur et hebdomadaire membre) : ces appels se font sans session ouverte, et
Galette retomberait sinon sur sa langue par defaut interne (`en_US`) — le corps
du message arrivait bien en francais (il vient du modele stocke en base) mais le
pied de page de desinscription sortait en anglais.

Si les courriels arrivent dans la mauvaise langue, verifier la preference
« Langue par defaut » de Galette (menu Configuration > Preferences).

### Ajouter ou modifier une traduction

1. Editer le fichier `lang/courses_fr_FR.utf8.po`
2. Compiler avec : `msgfmt -o lang/fr_FR.utf8/LC_MESSAGES/courses.mo lang/courses_fr_FR.utf8.po`
3. Vider le cache Twig : supprimer le contenu de `data/cache/v1.2.1/templates/`

### Personnaliser le plugin pour son association (depersonnalisation)

Le plugin est volontairement generique : aucune URL, signature ou terme metier
specifique a un club n'est code en dur dans le `.po` ou le PHP. Les
specificites locales sont rassemblees dans **`lang/courses_fr_FR.utf8_local_lang.php`**,
charge automatiquement par Galette en complement du `.mo` (les cles presentes
dans ce fichier prennent le pas sur la traduction par defaut).

Pour personnaliser le plugin :

1. Ouvrir `lang/courses_fr_FR.utf8_local_lang.php`
2. Modifier la valeur `$site_url` en tete du fichier (URL de l'espace adherent du club)
3. Adapter les corps de courriels (signature, formules, mentions specifiques)
4. Ajouter au besoin des cles supplementaires (par exemple `$lang['Nickname'] = 'Chien';` pour un club canin)
5. Vider le cache Twig si necessaire

> **Les corps de courriels surcharges ici sont des valeurs par defaut.**
> `MailTemplate::load()` sert d'abord la ligne stockee en base
> (`galette_courses_mail_templates`) quand elle existe. Si un modele a deja ete
> personnalise depuis **Configuration > Modèles de courriels des cours** (Galette 2.0), la
> surcharge du fichier ne s'appliquera qu'apres un clic sur **Reinitialiser**
> pour ce modele. Sur une installation neuve, elle s'applique directement.

> **La cle doit reproduire le msgid exactement**, guillemets et `\n` compris
> (source de verite : `MailTemplate::getDefaultBody()`). Une cle qui derive d'un
> seul caractere est ignoree **en silence** : pas d'erreur, juste un courriel
> reste au texte generique. En cas de doute, comparer avec le litteral du code
> plutot que de le recopier de memoire.

Le fichier livre pour CCAG42 contient deux sections : la terminologie metier
(`Nickname` -> `Chien`, « membre rattache ») et la **reinjection de l'URL du
site dans les 8 courriels qui demandent une action** au lecteur. Les modeles
purement informatifs (validation, annulations) n'en portent pas.

Pour revenir au comportement strictement generique, supprimer ou vider le
fichier `_local_lang.php` : le `.mo` redevient la seule source de traduction.

### Ajouter une nouvelle langue

1. Creer le fichier PO : `lang/courses_{locale}.utf8.po` (copier depuis le francais)
2. Traduire les `msgstr`
3. Creer le repertoire : `lang/{locale}.utf8/LC_MESSAGES/`
4. Compiler : `msgfmt -o lang/{locale}.utf8/LC_MESSAGES/courses.mo lang/courses_{locale}.utf8.po`
5. (Optionnel) Creer `lang/courses_{locale}.utf8_local_lang.php` pour les surcharges locales

---

## Etat d'avancement

Toutes les phases de developpement sont terminees :

- **Phase 1** (MVP) : Evenements ponctuels, seances, inscriptions, jauge de remplissage, desinscription
- **Phase 2** : Workflow de validation, notifications email, restrictions par groupe avancees
- **Phase 3** : Evenements recurrents avec generation automatique de seances (hebdomadaire, bihebdomadaire, mensuel)
- **Phase 4** : Liste d'attente avec promotion automatique, export iCal (.ics), statistiques de participation
- **Phase 5+6** : Encadrement moniteurs (assignation, volontariat, blocage inscription), affichage du pseudo adherent, inscription par procuration, annulation de seance
- **Phase 7** : Correctifs permissions, filtrage inscription par groupe/niveau, affichage nom moniteur dans la liste des seances, pointage des presences (present/absent/absent excuse/walk-in)
- **Phase 8** : Inscription d'un enfant par le parent (routes dediees, formulaire de selection, desinscription par le parent), modale de confirmation de desinscription, affichage nom+pseudo a cote des boutons
- **Phase 51** : Refonte responsive smartphone de la liste des evenements — chaque ligne du tableau devient une vraie carte avec titre (nom de l'evenement) sur la premiere ligne, badge statut, lieu et capacite affiches en meta (auparavant masques sur mobile), puis bloc Actions. Les actions (Voir / Modifier / Valider / Rejeter / Supprimer) ne sont plus de simples icones mais des boutons pleine largeur portant l'icone ET le libelle texte, parfaitement utilisables au tap. Le rendu desktop reste inchange (icones avec infobulle au survol).
- **Phase 58** : Polish responsive smartphone du tableau des periodes de fermeture (preferences staff/admin) — chaque ligne devient une carte ou les 5 champs (From / Until / Reason / Duration / Status) s'empilent verticalement avec leur libelle a gauche et la valeur a droite, plus une bande grisee en bas pour le bouton corbeille. La colonne Duration, jusqu'ici masquee en mobile faute de place, est de nouveau visible (chaque colonne devient une ligne de la carte). Les inputs date et le champ libre Motif partagent l'espace restant a droite du libelle, avec une hauteur de tap confortable (44 px). Le rendu desktop reste inchange.
- **Phase 9** : Optimisation responsive et UX (tables scrollables sur mobile, formulaires multi-colonnes empiles, statistiques 2 par ligne, formulaires inline empiles, classes CSS dediees)
- **Phase 10** : Filtres cascade Type/Nom sur seances et inscriptions, fermeture/reouverture manuelle de seance, preferences plugin (dates de fermeture, generation automatique des seances), preferences de notifications adherent (desactivation individuelle), refonte page statistiques (membres actifs ET inactifs par periode, colonne Presences, raccourci 6 mois, export CSV, design par cards), badge orange moniteur manquant dans liste des seances, bouton Details fonctionnel sur seances passees
- **Phase 11** : Desabonnement emails (lien de desabonnement personnalise par destinataire dans chaque notification), modification de seance (date, horaire, capacite pour les seances futures non annulees), mise a jour automatique des seances sans moniteur lors de la generation, refonte menus (deux groupes : "Mes inscriptions" / "Gestion des inscriptions"), acces notifications et generation automatique restreints aux admins, modeles de courriels accessibles aux admins uniquement, notification distincte aux responsables de groupe lors de la publication et de la generation de seances (invitation a se porter volontaire comme moniteur), libelle tableau de bord admin renomme "Gestion des inscriptions", generation automatique tracee dans le journal Galette, correctifs securite (comparaison de token a duree constante, suppression fuite d'information dans les reponses d'erreur)
- **Phase 12** : Filtres dynamiques JS (type, activite, date) sur l'onglet "Trouver une seance" — filtrage cote client sans rechargement, cascade type/activite ; menu "Seances" deplace dans "Gestion des inscriptions" ; nouvelle notification "Seance ouverte" aux membres eligibles lors de l'affectation du premier moniteur ; refonte layout page detail seance (2 colonnes : membres inscrits + walk-in a gauche, description a droite) ; gel des boutons moniteur et actions staff pour les seances passees
- **Phase 13** : Export CSV (Excel) de la liste des inscrits et de la liste d'attente depuis la page de detail d'une seance (staff/admin, deux sections, UTF-8 BOM, separateur `;`, colonne telephone fixe/mobile)
- **Phase 14** : Ameliorations liste des inscriptions (filtre date, statuts complets dont Present non inscrit, annules masques par defaut) ; bouton "Envoyer un courriel" sur la page de detail d'une seance pre-chargeant inscrits + liste d'attente dans le mailing Galette (staff / responsable de groupe)
- **Phase 15** : Variable `{event_description}` ajoutee dans 7 modeles de courriels actifs (publication_manager, new_sessions_manager, instructor_assigned, waitlist_promotion, cancellation, waitlist_cancellation) pour inclure automatiquement la description de l'evenement dans les notifications
- **Phase 16** : Correction des flux de notification manquants — `notifyWaitlistPromotion` lors de la creation d'une seance pour la liste d'attente ; `notifyInstructorAssigned` ou `notifyPublication` lors de la reactivation d'une seance annulee selon presence d'un moniteur. (Note Phase 33 : la notification a la creation/validation d'un evenement, anciennement traitee ici, a ete supprimee — voir Phase 33.)
- **Phase 33** : Aucun courriel n'est envoye aux moniteurs ou aux membres a la creation ni a la validation d'un evenement. Les courriels d'invitation aux moniteurs (responsables de groupe) ne partent qu'a la **creation des seances** : auto-creees a la creation d'un evenement (ponctuel ou recurrent), ou via "Generer les seances" / cron. La notification au createur de l'evenement (validation par le staff) est conservee.
- **Phase 34** : Nettoyage du modele de courriel `REF_PUBLICATION_MANAGER` (devenu inutile apres Phase 33). La reactivation d'une seance annulee sans moniteur reutilise desormais le modele `REF_NEW_SESSIONS_MANAGER` (semantiquement equivalent : invitation aux responsables a se porter volontaire). Le plugin maintient maintenant 8 modeles de courriels (au lieu de 9). Aucun changement visible cote utilisateur final, juste un nettoyage de l'interface admin "Modeles de courriels".
- **Phase 35** : Validation d'un evenement -> invitation aux responsables de groupe pour les seances futures sans moniteur. Comble la lacune du workflow "responsable cree en brouillon -> soumet -> staff valide" : a la validation, le staff peut compter sur le fait que les responsables eligibles seront automatiquement invites a se porter volontaire pour les seances qui n'ont pas encore d'encadrant.
- **Phase 36** : Récapitulatif quotidien des invitations moniteur — pour limiter le nombre de courriels recus par les responsables de groupe (notamment ceux en charge de plusieurs groupes), les invitations a se porter volontaire comme moniteur sont desormais regroupees dans un seul courriel quotidien envoye par le cron, listant toutes les seances disponibles ce jour-la (regroupees par evenement). Au lieu de N courriels (un par evenement / par seance generee), chaque responsable recoit au maximum un courriel récapitulatif. Latence acceptee : jusqu'a 24h entre la creation d'une seance et la reception du courriel. Les autres notifications (annulation, promotion liste d'attente, seance ouverte) restent immediates.
- **Phase 17** : Correction du controle d'acces a l'auto-inscription par groupe — tous les membres (admin, staff, reguliers) doivent appartenir au groupe requis pour s'inscrire en propre nom (seul le superadmin est exclu) ; suppression du bypass `isAdmin/isStaff` ; verification SQL directe sur `groups_members` ; un parent voit le bouton enfant sans le bouton vert auto-inscription
- **Phase 18** : Refonte UX page "Mes inscriptions" — masquage automatique des seances deja inscrites dans l'onglet browse (already + no_action_left) ; boutons uniformes parent/enfant sur toutes les cards (Details + iCal mini + Desinscrire) ; nom du moniteur sur toutes les sections ; section rouge distincte pour les seances futures annulees ; onglets mobiles 50/50 icone+texte ; bouton iCal global avec libelle "iCal" ; alignement boutons staff sur mobile dans la page de detail seance ; optimisation CSS responsive (fusion blocs @media, suppression doublons)
- **Phase 19** : Durcissement securite (revue ACL et timing) — ACL `staff/responsable de groupe` ajoutee sur l'inscription par procuration, l'export CSV des inscrits et le mailing seance ; verification `Event::canAccess($login)` sur les pages de detail evenement et seance (blocage des acces directs par ID a des drafts ou des seances de groupes restreints) ; comparaison constant-time (`hash_equals`) et validation de format (regex hex 48 caracteres) sur le token de desinscription email ; extraction des gardes ACL dans un trait reutilisable `CoursesAclGuard`
- **Phase 27** : Page detail seance — compaction du haut de page : les boutons "Retour" et "Modifier la seance" (staff) ne sont plus sur des lignes separees au-dessus et en dessous du bandeau colore. Ils sont desormais integres a droite dans le bandeau colore lui-meme, en mode icone seule (avec infobulle au survol). Gain d'environ 80-100 px de hauteur, le contenu utile (jauge, instructeurs, inscriptions) est visible immediatement.
- **Phase 26** : Liste des inscrits compacte sur smartphone — une ligne par membre dans la page detail seance (au lieu du card-layout multi-lignes de la phase 25). Nom et surnom (en gris) s'affichent a gauche, dropdown de presence ancre a droite ; colonnes Surnom et Date d'inscription masquees en mobile (le surnom reste visible inline a cote du nom).
- **Phase 25** : Optimisation responsive du detail des seances (smartphones) — tableau des inscrits convertit en card-layout responsive (suppression du scroll horizontal, dropdown de presence en pleine largeur 44 px de hauteur tactile) ; boutons d'actions de section (Send email / Export) empiles sous le titre h3 et etales sur toute la largeur sur mobile ; inputs des accordions waitlist (capacite, date) a 100% en mobile ; modales (Annuler / Confirmer la desinscription) avec actions empilees en pleine largeur ; correction empilement des champs date/heure sur la page d'edition de seance ; remplacement des `style="..."` inline par des classes utilitaires (`courses-section-actions`, `courses-input-narrow`, `courses-input-medium`, `courses-segment-tight`, `courses-divider-top0`)
- **Phase 42** : Consolidation des boutons d'inscription parent/enfants — un seul bouton vert **"S'inscrire"** sur les cards "Trouver une seance", "Mes inscriptions" et sur la page de detail d'une seance. Une seule option eligible (parent OU un seul enfant) -> bouton direct portant le nom de la personne, POST sans page intermediaire. Deux options ou plus -> dropdown unique listant **Moi-même** + chaque enfant. Suppression de la page intermediaire "Inscrire un membre rattache" (route `coursesParentRegisterForm` supprimee). Correctifs CSS : dropdown desormais visible quand une autre card est rendue en dessous (overflow visible sur les cards / colonnes, z-index sur le menu) ; sur smartphone, le bouton dropdown et son menu prennent toute la largeur de la card pour rester confortables au tap.
- **Phase 43** : Droits staff scopes a la seance pour les moniteurs — un moniteur affecte a une seance peut desormais **modifier** la seance (date / horaire / capacite), **ajouter ou retirer** des co-moniteurs, **inscrire ou desinscrire** des membres, **fermer / rouvrir / annuler / reactiver** la seance et **gerer la liste d'attente** (augmenter la capacite, promouvoir, creer une nouvelle seance pour la liste d'attente). Ces droits sont scopes a la seance dont il est moniteur — sur les autres seances, il reste un membre/responsable de groupe ordinaire. Implementation par un nouveau guard `denyUnlessSessionManager()` dans le trait `CoursesAclGuard` (admin OU staff OU instructeur de la seance), applique a 11 routes de gestion de seance auparavant `staff`-only.
- **Phase 45** : Renommage du champ "Delai de desinscription" en "Inscription fermee (jours avant la seance)" — le sens est inverse : le delai controle desormais la **fermeture des inscriptions** (au lieu de la desinscription). La **desinscription est toujours libre** jusqu'au debut de la seance. Migration BDD `scripts/upgrade-register-deadline.sql` (ALTER TABLE CHANGE), les valeurs existantes sont conservees et reinterpretees comme delai d'inscription.
- **Phase 44** : Periodes de fermeture — les seances recurrentes tombant sur une date de fermeture sont desormais **creees en statut Annule** (au lieu d'etre sautees). Le tableau des dates de fermeture (preferences staff/admin) gagne une colonne **Motif** (champ libre, max 120 car., ex. "Fermeture annuelle", "Concours regional", "AG annuelle"). A la generation, la seance est creee avec statut `Annule`, motif `Fermeture du club` et le libelle saisi en commentaire d'annulation. **Cascade automatique** : a l'enregistrement des preferences, les seances futures DEJA planifiees (Ouverte ou Fermee) tombant dans une periode sont egalement basculees en Annule, avec courriels d'annulation aux inscrits et purge + notification de la liste d'attente (idempotent : pas de double mail si on re-sauve). Aucune notification d'invitation moniteur n'est envoyee pour les seances creees deja annulees.
- **Phase 71.3** : Libelles d'onglets explicites par contexte — l'onglet de recherche s'appelait "Trouver une seance" sur les deux pages, ce qui ne disait pas ce qu'on y faisait. Il devient **"M'inscrire à une prochaine séance"** sur la page *Mes inscriptions* (membre) et **"Se proposer moniteur"** sur la page *Mes seances comme moniteur*. Les entrees de changelog anterieures (Phases 12, 42) citent l'ancien libelle : c'est volontaire, elles decrivent l'interface telle qu'elle etait alors.
- **Foyer symetrique** : le perimetre "membres rattaches" ne descend plus seulement du parent vers ses fiches filles, il couvre le **foyer** entier (voir 16-bis). Une fiche fille connectee peut inscrire, desinscrire, placer en liste d'attente ou en retirer son parent et ses freres et soeurs, exactement comme le parent le fait pour elle ; elle voit aussi les seances ouvertes a leurs groupes, et peut contacter les moniteurs d'une seance ou l'un d'eux est inscrit. Les controles en aval sont inchanges : eligibilite (compte actif, statut, cotisation), appartenance au groupe requis, chevauchement horaire, jauge. L'auto-inscription reste strictement personnelle. Aucune migration de base : la regle se deduit de `parent_id`.
- **Traductions** : Interface entierement traduite en francais (fichiers PO/MO)

---

## Annexe A — Tutoriel pour les membres (deplace)

Le tutoriel adherent est desormais un document autonome :
**[`doc/tuto-adherent.md`](tuto-adherent.md)**.

Il a ete sorti d'ici pour deux raisons :

- il s'adresse aux **adherents**, pas aux gestionnaires : on peut le diffuser
  tel quel (imprime, joint a un courriel de bienvenue, publie sur le site) sans
  livrer avec lui les 1 000 lignes de specification qui precedent ;
- maintenir deux redactions du meme parcours les fait **diverger** — c'est
  exactement ce qui etait arrive aux annexes avant leur reprise.

Deux substitutions sont a faire avant diffusion, signalees en tete du fichier :
l'adresse du site, et le terme retenu par l'association pour un **membre
rattache** (« chien » dans un club canin, « enfant » dans une ecole).

**Version illustree et PDF** : `doc/tuto-adherent.html` reprend les memes
sections avec des reconstitutions d'ecran, personnalisees pour CCAG42 (meme
statut que `lang/courses_fr_FR.utf8_local_lang.php`). Pour en tirer un PDF
imprimable :

```sh
python scripts/build-pdf.py doc/tuto-adherent.html --expect Newsreader,Signika,Lato
```

Le script embarque les polices en base64 avant d'imprimer (le PDF devient
reproductible, y compris hors ligne), applique la feuille `@media print` de la
page, puis **relit le PDF produit** pour verifier que les familles attendues
sont bien embarquees. Ce controle n'est pas decoratif : un PDF dont les polices
ont echoue s'ouvre normalement et ne signale rien — seule une relecture des
descripteurs le detecte. Il faut Chrome installe, et un acces reseau au premier
lancement (les polices sont ensuite mises en cache).

Le present document reste la reference **fonctionnelle** du parcours membre :
sections 4 a 8 pour l'inscription, la desinscription et la liste d'attente,
section 16-bis pour l'inscription d'un membre rattache, et le tableau des
permissions plus haut.

---

## Annexe B — Tutoriel pour les responsables de groupe (moniteurs)

Ce tutoriel explique comment utiliser le plugin en tant que **responsable de groupe** (moniteur, educateur, formateur).

### Prealable (responsable de groupe)

Le menu **Gestion des inscriptions** apparait si vous etes dans l'un de ces deux cas :

- vous avez le role **Responsable de groupe** dans Galette et gerez au moins un groupe ;
- ou vous etes **affecte comme moniteur** sur au moins une seance, meme sans responsabilite de groupe (Phase 46).

### Creer un evenement

1. Aller dans **Gestion des inscriptions > Événements**, puis cliquer sur **"Ajouter un événement"**
2. Remplir le formulaire. Les champs marques d'une etoile sont obligatoires :
   - **Nom**, **Description**, **Type** (Cours, Entrainement, Competition, Decouverte, Formation, Stage, Autre), **Lieu**
   - **Capacité maximale** : laisser vide pour une jauge illimitee
   - **Prix**, ou cocher **Événement gratuit**
   - **Inscription fermée (jours avant la séance)** : delai au-dela duquel un adherent ne peut plus s'inscrire lui-meme. **Le laisser vide ne veut pas dire « sans limite »** : les inscriptions ferment de toute facon au debut du jour de la seance, une valeur `N` ne fait que reculer cette borne de N jours (voir *Delai d'inscription* dans le corps du document). Il ne concerne **pas** la desinscription, toujours libre jusqu'au debut de la seance, ni les inscriptions que vous faites vous-meme pour autrui.
   - **Restreindre à certains groupes** puis **Groupes autorisés** : sans restriction, l'evenement est ouvert a tous les adherents
   - **Autoriser les inscriptions aux séances sans moniteur affecté** : decoche, les adherents ne peuvent s'inscrire qu'une fois un moniteur volontaire
   - **Pas de moniteur nécessaire (organisateur en contact)** : pour les evenements qui n'en demandent pas
   - **Demander le nombre de personnes à chaque inscription** et **Nombre maximum de personnes par inscription** : pour une soiree, un repas ; la capacite compte alors des personnes (voir *Nombre de personnes* dans le corps du document)
   - **Date de début** : date de la premiere seance
   - **Créneaux horaires** : au moins un, avec heure de debut et de fin. Chaque creneau porte en plus une case **Actif** et une saison facultative (**En saison à partir du** / **jusqu'au**, en jour et mois, sans annee — voir la section *Horaires saisonniers* du corps du document).
3. Cliquer sur **Enregistrer**

Le champ **Statut** n'est modifiable que par le staff et les administrateurs : un responsable de groupe cree toujours au statut **Brouillon**, invisible des adherents.

**Evenement recurrent** : cocher **Événement récurrent** donne acces au **Type de récurrence** (hebdomadaire, bihebdomadaire, mensuelle), a l'**Intervalle**, a **Générer à l'avance (semaines)** et a une **Date de fin de récurrence** facultative.

> **Aucune seance n'existe tant que l'evenement n'est pas valide.** La date saisie dans **Date de début** est conservee sur l'evenement, mais la generation des seances n'a lieu **qu'a la validation**. Un evenement en Brouillon ou En attente n'apparait donc dans **aucune** liste de seances — seule sa fiche le montre, avec un message l'expliquant. Ne vous inquietez pas de ne rien voir avant validation.

### Soumettre pour validation

1. Aller sur la page de detail de l'evenement
2. Cliquer sur le bouton **"Soumettre pour validation"**
3. L'evenement passe au statut **En attente** et le staff est notifie
4. Une fois valide par le staff, les seances sont creees et l'evenement devient visible

Si l'evenement est rejete, vous recevez un courriel et pouvez le modifier puis le resoumettre.

**Qui est prevenu a la validation** : le **createur** de l'evenement, par courriel. Les adherents **ne recoivent rien** a ce moment-la — il n'y a pas de courriel de publication. Ce qui part, c'est une invitation aux responsables de groupe a se porter volontaires sur les seances sans moniteur, empilee dans le **recapitulatif quotidien** plutot qu'envoyee immediatement. Les adherents sont informes plus tard, par le recapitulatif hebdomadaire, quand la seance recoit un moniteur ou s'ouvre aux inscriptions.

### Se porter volontaire comme moniteur pour une seance

1. Aller dans **Gestion des inscriptions > Séances** — ou sur **Mes seances comme moniteur**, onglet **Se proposer moniteur** — et cliquer sur **"Détails"** d'une seance de votre groupe
2. Dans la section **Moniteurs**, cliquer sur le bouton teal **"Se porter volontaire comme moniteur"**
3. Votre nom apparait dans la liste des moniteurs de la seance

Vous ne pouvez vous porter volontaire que si vous gerez un des groupes associes a l'evenement. Le volontariat est impossible sur une seance **annulee** (elle n'aura pas lieu) : le bouton est masque et l'action est refusee cote serveur. Il est egalement refuse si vous animez deja une autre seance sur une plage qui se chevauche le meme jour.

> **Mise a jour de l'affichage** : se porter volontaire depuis la page **Mes seances comme moniteur** (onglet *Se proposer moniteur*) renvoie automatiquement sur cette meme page rechargee. La seance disparait de *Se proposer moniteur* et apparait dans *Mes seances comme moniteur* sans rechargement manuel. Depuis la fiche detail d'une seance, le comportement est inchange (retour sur la fiche).

### Vos droits sur une seance dont vous etes moniteur

Etre affecte comme moniteur d'une seance vous y donne les memes leviers que le staff, **et uniquement sur cette seance** (Phase 43) :

- modifier la seance (date, horaire, capacite)
- ajouter ou retirer des co-moniteurs
- inscrire ou desinscrire des membres
- fermer, rouvrir, annuler ou reactiver la seance
- gerer la liste d'attente (augmenter la capacite, promouvoir, creer une seance supplementaire)

Sur les autres seances, vous restez un membre ou un responsable de groupe ordinaire.

### Declarer vos disponibilites

Onglet **Mes disponibilites** de **Mes seances comme moniteur** : saisir une periode (du … au …, une seule date pour un jour), choisir **Disponible** ou **Absent**, ajouter un commentaire si utile, puis **"Ajouter cette periode"**. Les responsables de groupe voient votre disponibilite sur la fiche des seances de ces jours-la quand ils cherchent un moniteur. Ne rien declarer ne bloque rien. Une periode d'**absence vous retire des seances que vous encadrez pendant cette periode**, avec les memes regles que **"Je serai absent"** : les responsables sont prevenus si l'une reste sans moniteur. Si une seance n'a pas pu etre mise a jour, l'onglet vous la signale et vous utilisez **"Je serai absent"** dessus.

### Le planning moniteurs

**Gestion des inscriptions > Planning moniteurs**, ou le bouton **Planning moniteurs** de l'onglet *Mes disponibilites* : qui encadre quoi, qui est disponible et qui est absent, jour par jour, sur 8 semaines.

- **Qui y figure** : les responsables des **groupes de moniteurs** choisis par le staff dans les preferences du plugin. Si vous n'y voyez pas votre ligne, vous n'etes responsable d'aucun de ces groupes : demandez au staff. Vous pouvez quand meme consulter la page.
- **Votre ligne** (*Moi*, en tete) : cliquez sur un jour (aujourd'hui ou plus tard) pour indiquer **Je suis disponible**, **Je suis absent** ou **Rien d'indique**, avec un commentaire. Une absence vous retire des seances que vous encadrez ce jour-la, comme une periode d'absence. La meme fenetre propose **Encadrer une seance ce jour-la** (memes regles que *Se porter volontaire*).
- **Ligne Commentaires**, en bas : cliquez sur la case d'un jour pour y laisser **votre** note (« terrain reserve », « je pars a 11 h »…). Elle s'affiche pour tous, precedee de votre prenom ; les notes de plusieurs moniteurs s'empilent. Recliquer la modifie, l'enregistrer vide la retire.
- **Le staff peut remplir votre ligne a votre place** : vous declarer disponible ou absent (une absence vous retire alors de vos seances du jour), ou vous affecter a une seance. Il ne modifie pas votre commentaire.

### Repondre a une demande

Un responsable peut vous **solliciter** pour une seance : vous recevez un courriel, et la demande s'affiche en tete de l'onglet **Se proposer moniteur**. **"Accepter"** vous affecte aussitot a la seance ; **"Decliner"** previent simplement la personne qui a demande. Dans les deux cas, elle est informee par courriel.

### Si vous ne pouvez pas venir

Sur **Mes seances comme moniteur**, cliquer sur **"Je serai absent"** sur la carte de la seance, indiquer un motif si vous le souhaitez, puis **"Confirmer mon absence"**. Vous etes retire de la seance. Si personne d'autre ne l'encadre, les responsables de groupe sont prevenus aussitot par courriel pour trouver un remplacant ; les adherents inscrits, eux, ne recoivent rien. Possible jusqu'au jour meme de la seance.

### Inscrire un membre par procuration

Le bouton est accessible aux administrateurs, au staff, aux responsables de groupe et **aux moniteurs affectes a la seance**.

Si un adherent vous demande de l'inscrire :

1. Sur la page de detail d'une seance, cliquer sur le bouton teal **"Inscrire un membre"**
2. Selectionner le membre dans le dropdown recherchable
3. Cliquer sur **"Inscrire"**

Les memes conditions que pour une auto-inscription sont verifiees sur le membre cible : cotisation a jour, compte actif, statut different de "Non membre", appartenance au groupe requis, et absence de chevauchement avec une autre de ses seances le meme jour.

**Bascule liste d'attente** : si la seance est pleine au moment de la soumission, le membre est automatiquement ajoute a la liste d'attente (avec sa position) au lieu d'echouer. Un message vert confirme la bascule. Si le membre est deja sur la waitlist, un message orange l'indique sans creer de doublon.

**Le delai ne vous concerne pas.** Un adherent ne peut plus s'inscrire lui-meme des le debut du jour de la seance (et plus tot encore si le cours a un delai). *Inscrire un membre* echappe a cette fermeture : vous pouvez inscrire quelqu'un le matin meme. Restent bloquantes pour vous aussi, et c'est voulu : une seance **annulee**, une seance **fermee** par la gestion, une seance **passee** — trois etats de la seance, pas des questions de calendrier.

> **Deux affichages qui semblent se contredire, le jour de la seance.** Si vous n'etes pas vous-meme inscrit, la fiche affiche a la fois le message jaune « les inscriptions etaient possibles jusqu'au ... » **et** le bouton *Inscrire un membre*. Les deux disent vrai : vous ne pouvez plus vous inscrire vous-meme, vous pouvez encore inscrire autrui. Ce n'est pas un bug.

Pour quelqu'un qui se presente sans avoir ete inscrit et que vous n'avez pas a inscrire retroactivement, le formulaire **Presence hors inscription** de la feuille de pointage (section suivante) est plus direct : il le compte present en un geste, sans passer par une inscription.

### Pointer les presences

Le pointage est disponible le jour de la seance et apres :

1. Aller sur la page de detail de la seance
2. Dans la liste des inscrits, **tout le monde est deja sur *Présent*** : ne changer
   que les absents, en **Absent** ou **Absent (excusé)**
3. Cliquer sur **"Enregistrer le pointage"**

**Présence hors inscription (walk-in)** : pour un participant present sans inscription prealable :

1. Dans la section **"Présence hors inscription"**, selectionner le membre
2. Cliquer sur **"Ajouter"**

L'ajout est **immediat** : il ne passe pas par le bouton *Enregistrer le pointage*. Le membre apparait aussitot dans la liste des inscrits au statut **Présent (non inscrit)**, distinct de *Présent* dans les statistiques, et le compteur d'inscrits augmente. La liste proposee ne contient que des adherents eligibles a la seance (compte actif, cotisation a jour, statut different de "Non membre", groupe requis si l'evenement est restreint) et exclut ceux qui y sont deja inscrits. Ni le pointage ni l'ajout hors inscription n'envoient de courriel.

Une etiquette orange **"Hors groupe"** peut apparaitre a cote d'un nom : cet
inscrit ne fait plus partie du groupe requis par l'evenement, il a change de
groupe depuis son inscription. C'est un signalement, pas un blocage — pointez-le
s'il est la, ou annulez son inscription avec le bouton **X**.

Une ligne a laquelle on ne touche pas part **presente** : le select est preselectionne sur *Présent* des qu'une inscription n'a pas encore ete pointee. Pour laisser quelqu'un hors du pointage — ni present, ni absent, donc hors du taux de participation — il faut choisir **Inscrit** explicitement. Le message de succes annonce le nombre de **lignes enregistrees**, pas de modifications — pointer deux absents sur huit affiche quand meme « 8 pointage(s) enregistré(s) ».

> **Version diffusable** : [`doc/tuto-pointage.html`](tuto-pointage.html) (et son PDF) reprend ce parcours pour les moniteurs, ecran par ecran, **depuis un telephone** — c'est la que le pointage se fait en pratique. C'est la source a mettre a jour, avec la presente section, quand le pointage change.

### Consulter les inscriptions

- **Gestion des inscriptions > Gestion inscriptions** : toutes les inscriptions aux seances de vos groupes
- Filtres par type, evenement, statut
- L'etiquette orange **"Hors groupe"** vue au pointage apparait aussi dans ce
  tableau, sur les inscriptions a venir dont l'adherent ne fait plus partie du
  groupe requis. Meme lecture : un signalement, pas un blocage.

### Consulter les statistiques

**Gestion des inscriptions > Statistiques** vous est ouvert des lors que vous etes affecte comme moniteur sur **au moins une seance** — passee ou a venir, peu importe laquelle. Le simple fait d'etre responsable de groupe ne suffit pas : tant que vous ne vous etes jamais porte volontaire, l'entree de menu n'apparait pas.

Vous y voyez exactement les memes chiffres que le staff, **a l'echelle du club entier** et non de vos seules seances (evenements de type *Autre* exclus), tous calcules sur la periode choisie en tete de page : compteurs, presences par mois, top evenements, taux de remplissage, taux de participation, presence des moniteurs, et la liste nominative des adherents actifs et inactifs. La section **Presence des moniteurs** vous situe par rapport aux autres encadrants (seances assurees, mois actifs).

Seule difference avec la vue du staff : les noms d'adherents ne sont pas cliquables, car les fiches adherents restent reservees au staff par Galette lui-meme.

---

## Annexe C — Tutoriel pour le staff et les administrateurs

Ce tutoriel couvre les fonctions avancees de gestion accessibles au **staff** et aux **administrateurs**. Certaines fonctions (notifications, generation automatique des seances, modeles de courriels) sont reservees aux **administrateurs uniquement**, et deux operations destructives au **super-administrateur** seul.

### Gestion complete des evenements (staff / admin)

Le staff et les administrateurs peuvent :

- Voir et modifier **tous les evenements**, quel que soit le createur
- Choisir librement le **Statut** dans le formulaire — le champ n'est visible que par eux — donc creer un evenement directement au statut **Valide**, sans passer par le workflow
- **Valider** ou **Rejeter** les evenements au statut En attente
- **Supprimer** des evenements (cascade sur les seances, les inscriptions, les listes d'attente et les affectations de moniteur)

**Valider un evenement** :

1. **Gestion des inscriptions > Événements** : reperer les evenements au statut "En attente" (badge jaune)
2. Cliquer sur le nom pour voir le detail
3. Cliquer sur le bouton vert **"Valider"**

**C'est la validation qui cree les seances**, pas l'enregistrement de l'evenement : la date de premiere seance saisie au formulaire n'est materialisee qu'ici (evenement ponctuel), de meme que la generation recurrente. Un evenement en Brouillon ou En attente n'a donc aucune seance, et n'apparait dans aucune liste de seances.

**Qui recoit un courriel a la validation** : le **createur** de l'evenement, et lui seul. Les adherents ne sont **pas** notifies a ce moment — il n'existe plus de courriel de publication depuis la Phase 34. Ce qui part en plus, ce sont les invitations aux responsables de groupe a se porter volontaires sur les seances sans moniteur, empilees dans le recapitulatif quotidien.

**Rejeter un evenement** :

1. Sur la page de detail de l'evenement (statut En attente)
2. Cliquer sur le bouton rouge **"Rejeter"**
3. L'evenement retourne au statut Brouillon et le createur est notifie

### Gestion des seances (staff / admin / moniteur de la seance)

Les actions de cette section sont ouvertes a **trois profils** : administrateurs, staff, et **moniteurs affectes a la seance concernee** (Phase 43). Un moniteur ne les exerce que sur ses propres seances.

#### Affecter un moniteur

1. Sur la page de detail d'une seance **future ou du jour et non annulee**, dans la section **Moniteurs**
2. Utiliser le select pour choisir un responsable de groupe eligible
3. Cliquer sur **"Affecter un moniteur"**

Le formulaire d'affectation n'est pas disponible sur une seance annulee ou passee. L'affectation est refusee si le membre anime deja une autre seance sur une plage qui se chevauche le meme jour.

#### Modifier une seance

Pour les seances futures non annulees :

1. Sur la page de detail de la seance, cliquer sur **"Modifier la seance"**
2. Modifier la date, l'horaire, ou la capacite maximale
3. Cliquer sur **Enregistrer**

**Note** : la capacite ne peut pas etre inferieure au nombre d'inscrits actuels. Si vous l'augmentez alors qu'une liste d'attente existe, les premiers de la file sont promus automatiquement et prevenus par courriel.

#### Fermer / Rouvrir une seance

- **Fermer** (bouton orange **"Fermer la seance"**) : bloque les nouvelles inscriptions sans annuler la seance. Les inscrits sont conserves.
- **Rouvrir** (bouton vert **"Rouvrir la seance"**) : remet la seance au statut Ouverte.

#### Annuler une seance

1. Sur la page de detail, cliquer sur le bouton rouge **"Annuler la seance"**
2. Choisir le motif (obligatoire) et ajouter un commentaire optionnel
3. Confirmer — tous les inscrits **et** la liste d'attente recoivent un courriel d'annulation

L'annulation **conserve tout** : la seance, ses inscriptions, son historique. C'est l'outil a utiliser quand une seance n'a pas lieu.

#### Generer les seances recurrentes

Pour les evenements recurrents **valides** :

1. Aller sur la page de detail de l'evenement
2. Cliquer sur le bouton teal **"Generer les seances"**
3. Les seances sont generees jusqu'a aujourd'hui + N semaines
4. Les seances futures sans moniteur assigne sont automatiquement mises a jour avec les horaires et capacite actuels de l'evenement

**Ce bouton n'ajoute que ce qui manque** : il saute toute date deja occupee. Il ne sert donc pas a repercuter un changement de creneau, de saison ou de rythme sur des seances deja planifiees — voir la regeneration ci-dessous.

### Operations destructives (super-administrateur uniquement)

Deux actions sortent du lot : elles **suppriment definitivement** des seances et leurs inscriptions, **sans prevenir personne**. Elles sont reservees au **super-administrateur** (le compte defini dans la configuration du site, et non un adherent portant le drapeau administrateur) et protegees par une modale qui chiffre les degats avant le clic.

**Supprimer une seance** — bouton rouge **"Supprimer la seance"** sur la fiche de la seance. Efface la seance, ses inscriptions, sa liste d'attente et ses affectations de moniteur. A reserver aux seances qui n'auraient jamais du exister (mauvaise date, doublon, reliquat d'un evenement remanie) ; pour une seance qui n'a simplement pas lieu, utiliser l'annulation.

**Regenerer les seances** — bouton rouge **"Regenerer les seances"** sur la fiche d'un evenement valide. Supprime **toutes** les seances datees d'aujourd'hui ou plus tard, quel que soit leur statut, puis recree le planning a partir de la definition actuelle de l'evenement. C'est la seule facon de repercuter un changement de creneaux, de saison ou de recurrence sur un planning deja etabli. Les **seances passees ne sont jamais touchees** : elles portent le pointage des presences.

Les deux operations sont tracees dans le journal Galette avec le detail de ce qui a ete supprime.

### Statistiques

**Gestion des inscriptions > Statistiques** offre une vue complete, accessible aux **moniteurs** comme au staff et aux admins. Tous les chiffres portent sur la periode choisie en tete de page :

- Compteurs (evenements, seances, inscriptions, seances a venir)
- Graphiques mensuels et top evenements
- Taux de remplissage par evenement
- Top 10 des membres les plus assidus sur la periode
- **Taux de participation** sur la periode : pourcentage d'adherents actifs ayant participe, avec une jauge coloree selon le seuil

**Choisir la periode** (s'applique a toute la page) :

1. Renseigner les dates **Du** et **Au** (ou utiliser les raccourcis : Ce mois-ci, 3 mois, 6 mois, Cette annee...)
2. Cliquer sur **Filtrer**
3. Exporter en CSV pour analyse externe

### Preferences (staff pour les dates de fermeture, admin pour le reste)

**Configuration > Réglages des plugins > Cours** (Galette 2.0) :

**Dates de fermeture** (staff et admin) :

- Ajouter les periodes de fermeture du club (vacances, feries, concours, AG...) avec un **motif libre**
- Les seances recurrentes tombant sur ces dates sont creees en statut **Annule** avec le motif saisi en commentaire (au lieu d'etre sautees)
- **Cascade** : a l'enregistrement, les seances futures deja planifiees qui tombent dans une periode basculent aussi en Annule, avec courriels aux inscrits et purge de la liste d'attente

**Notifications email** (admin uniquement) :

- Activer/desactiver toutes les notifications automatiques du plugin

**Récapitulatif hebdomadaire des membres** (admin uniquement, Phase 59) :

- Choisir le jour de la semaine ou le récapitulatif hebdomadaire est envoye aux membres (lundi par defaut)
- Le récapitulatif regroupe les nouvelles seances ouvertes aux inscriptions et les seances ayant recu un moniteur dans un courriel unique
- Chaque parent reçoit le courriel consolide (le sien + celui de ses enfants) ; un enfant ayant un email distinct reçoit aussi son propre courriel
- Tradeoff : delai max 6 jours entre la mise en ligne d'une seance et sa notification au membre

**Generation automatique des seances** (admin uniquement) :

1. Copier l'URL affichee (contient le code de securite)
2. Transmettre l'URL a votre responsable technique pour programmer une execution automatique chaque nuit
3. Les seances des evenements recurrents valides sont generees automatiquement sans intervention manuelle
4. **Bonus** : le meme cron quotidien envoie aussi le récapitulatif moniteur tous les jours et le récapitulatif membre une fois par semaine (au jour configure ci-dessus) — aucune programmation supplementaire n'est necessaire

**Regenerer le code de securite** : si le code est compromis, cliquer sur le bouton de regeneration (admin uniquement).

### Modeles de courriels (admin uniquement)

**Configuration > Réglages des plugins > Modèles de courriels des cours** (Galette 2.0) :

- Personnaliser les textes des 11 courriels automatiques (soumission, validation, rejet, récapitulatif moniteur + invitation nouvelle seance, seance ouverte avec/sans moniteur, récapitulatif membre hebdomadaire, promotion liste d'attente, annulation inscrits/liste d'attente)
- Cliquer sur **Reinitialiser** pour revenir au modele par defaut
- Les variables disponibles sont affichees sous forme de pastilles cliquables pour chaque modele