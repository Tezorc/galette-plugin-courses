# Plugin Galette Courses

## Projet

Plugin Galette pour la gestion de cours, entrainements et evenements sportifs avec inscription en ligne. Situe dans `galette/plugins/galette-galette-plugin-courses/`.

## Branches et deploiement

Plusieurs lignes de code coexistent, chacune liee a une version du coeur Galette. Ne
jamais deployer l'une sur la cible de l'autre : les incompatibilites sont
fatales (`$authenticate` indefini, menus muets, `csrf.html.twig` absent).

| Branche | Coeur Galette | Cible de deploiement |
|---|---|---|
| `dev-galette-1.3` | 1.3 | serveur du club (production, Galette 1.3.4 en decembre 2026) ; base de test `C:\dev\galette-1.3` (<http://127.0.0.1:8092>), qui monte le worktree `C:\dev\mes_plugins\galette-plugin-courses-1.3` |
| `dev-galette-2.0` | 2.0 (develop ; la future 1.4, renumerotee 2.0.0 par le coeur en decembre 2026) | aucune pour l'instant : testee dans `C:\dev\galette-nightly` (2.0-dev, <http://127.0.0.1:8090>), qui monte le clone `C:\dev\galette-plugin-courses` |
| `dev-galette-1.4` | 1.4, jamais publiee | aucune : gelee depuis decembre 2026, remplacee par `dev-galette-2.0` |
| `main` | 1.2 | aucune : ligne 1.2 abandonnee, gelee |

`dev-galette-2.0` = `dev-galette-1.4` + adaptation 2.0 (`galette/docs/UPGRADE-2.0.md`
du coeur) : `compver: 2.0.0` ; les filtres (`Pagination`) se construisent avec
`Preferences` (`new SessionsList($this->preferences)`, plus de constructeur
propre) et les depots `Events` / `Sessions` exigent leurs filtres ; plus de
`Mailing` en session (le coeur ne le relit plus) : `redirectToMailing()` pose
un `MembersList` avec `selected` sous la cle `members_sendmail_filter` du coeur,
comme la liste des membres ; groupes d'un membre par
`Groups::getMemberGroupIds()` ; preferences et modeles de courriels dans le
menu **Configuration** (`$menus['configuration']`) ; « Contacter le moniteur »
par un formulaire du plugin (la page mailing du coeur exige `mailing:send`) ;
travail quotidien (`DailyRun`) aussi en tache planifiee `courses:daily` de
`bin/console cron`. L'image nightly ne copie que `galette/` du tarball, pas
`bin/` : `bin/console` y a ete pose a la main dans `/var/www/html/bin` (perdu
a la reconstruction). La ligne 1.4 n'aura pas de
version publiee : le coeur l'a renumerotee 2.0.0, `dev-galette-1.4` est gelee.

`dev-galette-1.4` = `dev-galette-1.3` + adaptation 1.4 (voir
`galette/docs/UPGRADE-1.4.md` du coeur) : `_define.php` retourne un
`PluginDefinition` avec `compver: 1.4.0` (la 1.4 desactive les plugins en
1.3.0), nonce `csp_nonce()` sur chaque `<script>`, aucun gestionnaire inline
(`onclick=`...) : la CSP de la 1.4 les bloque. `csp_nonce()` n'existe pas en
1.3 : ne jamais deployer cette branche sur la production 1.3.

La base de test de cette branche est une stack Docker (`docker compose up -d` dans
`C:\dev\galette-nightly`) : Galette 2.0-dev sur <http://127.0.0.1:8090>, MySQL 8.4,
phpMyAdmin sur 8091. Le plugin n'y est pas copie mais **monte en bind** depuis
le clone `C:\dev\galette-plugin-courses` vers
`/var/www/html/galette/plugins/courses`. Deployer s'y resume donc a un push
vers `origin` puis un `git pull` dans ce clone, suivi de deux gestes :

- vider le cache Twig, sinon la page peut servir un gabarit compile perime :
  `MSYS_NO_PATHCONV=1 docker exec galette-nightly sh -c 'rm -rf /var/www/html/galette/data/cache/v*/templates'` ;
  le prefixe n'est pas decoratif : sans lui, Git Bash reecrit `/var/www/...` en
  `C:/Program Files/Git/var/www/...` avant de passer l'argument au conteneur, et
  `rm -rf` supprime un chemin inexistant en sortant tranquillement en 0. Le cache
  reste en place et rien ne le signale. Le dossier porte la **version du coeur**
  (`GALETTE_VERSION`, dans `includes/sys_config/versions.inc.php`) et change a
  chaque mise a jour de l'image : `v1.3-dev`, puis `v1.3.2` en novembre 2026.
  Vider seulement l'ancien dossier a laisse servir un gabarit perime pendant
  deux deploiements, d'ou le `sh -c` avec `v*`. Verifier apres coup qu'aucun
  `.../cache/v*/templates` ne subsiste, et au besoin que la page recue porte le
  cache-buster CSS attendu (`?v=` de `headers.html.twig`).
- si `dbver` a bouge, **la migration ne part pas toute seule** : Galette met
  le plugin en *Need update* (`DISABLED_NOT_UP2DATE`), le desactive, et toutes
  ses routes repondent 404. Un administrateur doit lancer la mise a jour de la
  base depuis **Configuration › Plugins**. L'image `galette-nightly` n'embarque
  pas la console Galette (`galette:plugins:install-db`), c'est donc la seule
  voie. Verifier ensuite :
  `docker exec galette-mysql-nightly mysql -ugalette -pgalette galette -e "SELECT * FROM galette_plugins"`.

La stack porte aussi un service `cron-nightly` (conteneur
`galette-cron-nightly`) : busybox crond dans une alpine, qui appelle
`/plugins/courses/cron/generate-sessions?token=...` tous les jours a 03:15,
heure de Paris. Un seul appel suffit, cet endpoint enchaine les trois etapes.
Le crontab est dans `C:\dev\galette-nightly\cron\crontab` (monte en lecture
seule) ; le modifier demande un `docker compose restart cron-nightly`. Deux
pieges quand on relit les journaux : le conteneur cron est a l'heure de Paris
alors que Galette journalise en **UTC**, donc une meme execution apparait a
deux heures differentes ; et regenerer le jeton depuis les preferences
invalide le crontab, qui le porte en dur.

`dev-galette-1.3` = `main` + une couche d'adaptation 1.3 :
`_routes.php` (`Authenticate::class` au lieu de `$authenticate`),
`PluginGaletteCourses` (interfaces `*ProviderInterface` et methodes d'instance
au lieu des methodes statiques), retrait de l'include `csrf.html.twig` dans les
templates, `_define.php` (`dbver` + `compver: 1.3.0`) et les scripts de
migration `upgrade-to-0.2-*` / `manual-catchup-0.2-*`.

### Ou commiter

Le support de Galette 1.2 est abandonne : la production est en 1.3.
**Tout se commite d'abord sur `dev-galette-1.3`**, corrections comme nouvelles
fonctionnalites, puis **se reporte sur `dev-galette-2.0`** en l'adaptant (pas
de fusion : les deux lignes divergent par l'API du coeur, voir
`galette/docs/UPGRADE-2.0.md`). Une adaptation propre a la 2.0 (tache
planifiee, menu Configuration...) ne se commite que sur `dev-galette-2.0`.
`dev-galette-1.4` et `main` ne recoivent plus rien ; l'ancienne regle
(« `main` d'abord, puis fusion vers dev ») est caduque.

### Version du plugin

`version` dans `_define.php` (affichee dans **Configuration › Plugins**) suit
`dbver` : `0.7.0` pour `dbver: 0.7`. A chaque livraison en production, monter
`version` et `date` ; un changement de schema monte d'abord `dbver`, puis
`version` au meme numero (`0.8.0`), une livraison sans changement de schema
incremente le dernier chiffre (`0.7.1`). Restee a `0.2.0-dev` de juin a
novembre 2026 : rien ne permettait de savoir quel code tournait en prod.

### Deployer

**Base de test (2.0)** : le clone `C:\dev\galette-plugin-courses` tire depuis
GitHub, pas depuis ce depot-ci. **Pousser d'abord**, sinon le `git pull` ne
ramene rien et le deploiement passe pour fait alors que le conteneur sert
toujours le code de la veille :

```sh
git push origin dev-galette-2.0
git -C /c/dev/galette-plugin-courses pull --ff-only
```

Le clone reste sur `dev-galette-2.0` et est monte en bind dans le conteneur, il
n'y a donc rien a copier. Puis vider le cache Twig (voir plus haut).

**Base de test (1.3)** : `C:\dev\galette-1.3` (<http://127.0.0.1:8092>, conteneur
`galette-13`) monte directement le worktree `galette-plugin-courses-1.3` ; voir
le `CLAUDE.md` de la branche `dev-galette-1.3`.

**Production (1.3)** : produire une archive depuis `dev-galette-1.3` sans
toucher a l'arbre de travail, et la transferer sur le serveur.

```sh
git archive --format=zip --prefix=galette-plugin-courses/ \
    -o ../galette-plugin-courses-$(git rev-parse --short dev-galette-1.3).zip dev-galette-1.3 \
    _config.inc.php _define.php _routes.php LICENSE README.md \
    doc lang lib scripts templates webroot
```

Les fichiers de developpement (`tests/`, `.github/`, `composer.*`,
`phpstan.neon`, `phpunit.xml.dist`) sont volontairement hors de la liste, tout
comme `CLAUDE.md`. Si `dbver` a bouge, le plugin reste desactive (*Need
update*) tant qu'un administrateur n'a pas lance la mise a jour de la base
depuis **Configuration › Plugins** ; verifier ensuite la ligne
`galette_plugins` du plugin.

Le cache Twig de la production est aussi a vider apres chaque depot de
fichiers : supprimer `galette/data/cache/v*/templates` sur le serveur (il est
recree), puis recharger avec Ctrl+F5. Sinon Galette sert les gabarits compiles
de l'ancienne version : en decembre 2026 (0.8.0), base a jour, case cochee,
mais le champ « Nombre de personnes » restait invisible tant que ce dossier
n'avait pas ete supprime. Dans l'assistant de mise a jour, trois pieges
verifies sur la base de test 1.3.4 : choisir **Mise a jour** (jamais
*Nouvelle installation*, qui supprime les tables), cocher la tranche de
version actuelle (0.7 -> « comprise entre 0.7 et 0.8 »), et aller jusqu'a
l'ecran **Fin !**, seul moment ou la version est ecrite dans `galette_plugins`.

### Travailler sur les deux en parallele

Pour eviter les allers-retours de branche, un worktree dedie :

```sh
git worktree add ../courses-1.3 dev-galette-1.3
```

## Documentation a maintenir

**A chaque modification du plugin, mettre a jour les fichiers de documentation suivants :**

- `doc/mode-emploi.md` : mode d'emploi utilisateur (fonctionnalites, guide d'utilisation, permissions, navigation). Toute nouvelle fonctionnalite, route, ecran ou changement de comportement doit y etre documente.
- `doc/cahier-des-charges.md` : specification technique et fonctionnelle du plugin. Mettre a jour l'etat d'avancement des phases et ajouter toute nouvelle exigence.
- `doc/tuto-adherent.md` : tutoriel destine aux **adherents**, diffusable tel quel. A mettre a jour uniquement quand le **parcours membre** change (inscription, liste d'attente, desinscription, notifications, connexion) — pas pour une evolution cote gestion. Il ne duplique pas le mode d'emploi : celui-ci renvoie vers lui (Annexe A) au lieu de reecrire le parcours, precisement pour que les deux ne divergent pas.
  Deux pages en derivent, toutes deux personnalisees CCAG42 et toutes deux a
  reporter quand le `.md` bouge : `tuto-adherent.html`, illustre, 11 pages, et
  `tuto-adherent-condense.html`, sans reconstitution d'ecran, 4 pages, pour une
  remise en main propre ou un courriel de bienvenue. La condensee coupe
  volontairement les creneaux saisonniers et les seances multi-creneaux, qui ne
  demandent aucune action a l'adherent. Les deux PDF se refabriquent par
  `python scripts/build-pdf.py doc/<fichier>.html --expect Newsreader,Signika,Lato`.
- `doc/tuto-moniteur.html` : pendant du precedent pour les **moniteurs**, meme
  systeme visuel, 6 pages. Sa source de verite est l'**Annexe B** du
  `mode-emploi.md`, pas le tuto adherent. A mettre a jour quand le parcours
  moniteur change : volontariat, droits sur sa seance, pointage, workflow de
  validation d'un evenement. Attention en particulier a la frontiere
  responsable de groupe / moniteur affecte, que le document explique en tete :
  seul un responsable de groupe peut se porter volontaire (`can_volunteer` dans
  `SessionsController`), un moniteur affecte gere ses seances mais ne peut pas
  en prendre de nouvelles.
- `doc/tuto-pointage.html` : le **pointage depuis un telephone**, 7 pages, meme
  systeme visuel que les precedents. Il ne traite que ca — trouver la seance du
  jour, pointer les inscrits, ajouter une presence hors inscription — la ou le
  tuto moniteur n'y consacre qu'une etape. Ses reconstitutions d'ecran sont
  dessinees **dans un cadre de telephone** parce que l'affichage mobile differe
  reellement : `webroot/galette_courses.css` (media query mobile) masque la
  colonne *Chien* et la date d'inscription, remonte le nom du chien en gris a
  cote du nom, et passe le bouton d'enregistrement en pleine largeur. Sources de
  verite : `session_show.html.twig`, `RegistrationsController::doMarkAttendance`
  / `doWalkIn`, et `SessionsController::show` pour la liste hors inscription.
  Deux details que le document affirme et qui se reverifient dans le code : le
  compteur du message de succes vaut le nombre de **lignes soumises**, pas de
  modifications (`$updated++` sur chaque `updateStatus()` reussi), et l'ajout
  hors inscription est **immediat** (formulaire distinct, pas de passage par
  *Enregistrer le pointage*).

**Attention aux affirmations qui vieillissent en silence.** Un audit (voir
`cahier-des-charges.md`, *Realignement du mode d'emploi sur le code*) a trouve
dans `mode-emploi.md` des phrases devenues fausses sans que rien ne le signale :
un courriel de publication supprime depuis la Phase 34 mais toujours promis, un
conflit horaire decrit comme non-bloquant alors qu'il bloque, un chemin de menu
invisible pour le lecteur vise. Les phrases a risque sont celles qui decrivent
**qui recoit quoi**, **quel bouton se trouve ou** et **quel droit permet quoi** :
les verifier dans le code, jamais dans la version precedente du document. Le
`cahier-des-charges.md` est un journal date — ses entrees de phase gardent
volontairement les libelles de leur epoque et ne doivent pas etre reecrites.

## Architecture

### Concepts cles

- **Event** = fiche descriptive (nom, type, lieu, capacite, recurrence, restrictions)
- **Seance** = occurrence concrete d'un evenement (date + creneau horaire)
- Les inscriptions se font toujours sur une **Seance**, jamais sur un Event
- Un evenement ponctuel = 1 seance creee automatiquement
- Un evenement recurrent = N seances generees (phase 3)

### Namespace et conventions

- Namespace PHP : `GaletteCourses`
- Classe plugin : `PluginGaletteCourses` (extends `GalettePlugin`)
- Nom d'enregistrement : `Galette Courses`
- Route prefix : `courses` (auto-prefixe `/plugins/courses/`)
- Noms de routes : prefixes `courses` (ex: `coursesEvents`, `coursesSessionShow`)
- DI injection : `#[Inject("Plugin Galette Courses")]` pour `$module_info`
- Templates : `$this->getTemplate('pages/...')` -> `@PluginGaletteCourses/pages/...`
- Filtres en session : `$this->getFilterName('events')` -> cle avec prefix plugin
- Tables DB : prefixees `galette_courses_` (Laminas DB auto-prefixe `galette_`)

### Patterns Galette a suivre

- Entites : suivre le pattern de `Galette\Entity\Document` (TABLE, PK, load, loadFromRS, store, remove)
- Controlleurs : extends `AbstractPluginController` (CRUD) ou `AbstractController` + `PluginControllerTrait`
- Filtres : extends `Galette\Core\Pagination` (voir `MembersList` comme reference)
- Templates : extends `page.html.twig`, utiliser Fomantic UI. **Ne jamais inclure `components/forms/csrf.html.twig`** : ce partial a ete supprime du coeur en Galette 1.3 (l'inclure provoque une `Twig\Error\LoaderError` et une 500 sur toute page contenant un formulaire). La 1.3 remplace les jetons par formulaire par une protection basee sur les en-tetes (`Galette\Middleware\Csrf` verifie `Sec-Fetch-Site`, avec repli sur `Origin`) : aucun champ cache n'est requis dans les formulaires.
- Routes : definies dans `_routes.php`, protegees avec `->add(Authenticate::class)` (Galette >= 1.3 ; le coeur ne fournit plus la variable `$authenticate`, utiliser le middleware `Galette\Middleware\Authenticate`)

### Fichiers de reference Galette core

- `galette/lib/Galette/Core/GalettePlugin.php` - classe abstraite plugin
- `galette/lib/Galette/Controllers/Crud/AbstractPluginController.php` - base controlleur CRUD
- `galette/lib/Galette/Core/PluginControllerTrait.php` - trait getTemplate(), getModuleRoute()
- `galette/includes/routes/plugins.routes.php` - chargement des routes plugins
- `galette/lib/Galette/Core/Pagination.php` - base des filtres
- `galette/lib/Galette/Filters/MembersList.php` - pattern filtre de reference
- `galette/lib/Galette/Entity/Document.php` - pattern entite de reference
- `galette/lib/Galette/Core/Db.php` - select/insert/update/delete auto-prefixent PREFIX_DB

## Structure des fichiers

```text
galette-plugin-courses/
  CLAUDE.md                        # Ce fichier
  _config.inc.php                  # Constante COURSES_PREFIX
  _define.php                      # Enregistrement plugin + ACLs
  _routes.php                      # Routes Slim (60 routes)
  scripts/build-pdf.py             # HTML -> PDF imprimable (polices inlinees + controle d'embarquement)
  scripts/mysql.sql                # Schema BDD MySQL/MariaDB (15 tables)
  scripts/pgsql.sql                # Schema BDD PostgreSQL (15 tables, equivalent au mysql)
  scripts/upgrade-to-0.2-mysql.sql # Migration MySQL vers dbver 0.2 (jouee par Galette)
  scripts/upgrade-to-0.2-pgsql.sql # Migration pgsql vers dbver 0.2 (jouee par Galette)
  scripts/manual-catchup-0.2-mysql.sql # Rattrapage manuel idempotent MySQL (installs sans ligne galette_plugins)
  scripts/manual-catchup-0.2-pgsql.sql # Rattrapage manuel idempotent pgsql (idem)
  scripts/upgrade-to-0.3-mysql.sql # Migration MySQL vers dbver 0.3 : season_from/season_to sur les creneaux (horaires saisonniers)
  scripts/upgrade-to-0.3-pgsql.sql # Migration pgsql vers dbver 0.3 (idem)
  scripts/upgrade-to-0.4-mysql.sql # Migration MySQL vers dbver 0.4 : pref_value varchar(255) -> TEXT (les periodes de fermeture debordaient)
  scripts/upgrade-to-0.4-pgsql.sql # Migration pgsql vers dbver 0.4 (idem)
  scripts/upgrade-to-0.5-mysql.sql # Migration MySQL vers dbver 0.5 : table instructor_availability (disponibilites des moniteurs)
  scripts/upgrade-to-0.5-pgsql.sql # Migration pgsql vers dbver 0.5 (idem)
  scripts/upgrade-to-0.6-mysql.sql # Migration MySQL vers dbver 0.6 : table instructor_solicitations (sollicitation des moniteurs)
  scripts/upgrade-to-0.6-pgsql.sql # Migration pgsql vers dbver 0.6 (idem)
  scripts/upgrade-to-0.7-mysql.sql # Migration MySQL vers dbver 0.7 : table planning_notes (commentaires du planning moniteurs, un par jour et par auteur) ; recree aussi les tables 0.5 et 0.6 si absentes
  scripts/upgrade-to-0.7-pgsql.sql # Migration pgsql vers dbver 0.7 (idem)
  scripts/upgrade-to-0.8-mysql.sql # Migration MySQL vers dbver 0.8 : nombre de personnes par inscription (events.ask_nb_persons / max_persons_per_registration, registrations.nb_persons / nb_present, waitlist.nb_persons)
  scripts/upgrade-to-0.8-pgsql.sql # Migration pgsql vers dbver 0.8 (idem)
  lang/courses_fr_FR.utf8.po       # Traductions FR generiques (source PO)
  lang/fr_FR.utf8/LC_MESSAGES/courses.mo # Traductions FR generiques (compilees)
  lang/courses_fr_FR.utf8_local_lang.php # Surcharges locales propres au club (URL, signature, terminologie) — Phase 60
  doc/
    mode-emploi.md                 # Mode d'emploi utilisateur (gestionnaires)
    tuto-adherent.md               # Tutoriel adherent, generique, SOURCE DE VERITE du parcours membre
    tuto-adherent.html             # Meme tutoriel, illustre et personnalise CCAG42 (entree de build-pdf.py)
    tuto-adherent-condense.html    # Version courte du meme tutoriel, 4 pages (entree de build-pdf.py)
    tuto-adherent.pdf              # PDF produit depuis tuto-adherent.html (11 pages)
    tuto-adherent-condense.pdf     # PDF produit depuis tuto-adherent-condense.html (4 pages)
    tuto-moniteur.html             # Tutoriel moniteur, condense, personnalise CCAG42 (entree de build-pdf.py)
    tuto-moniteur.pdf              # PDF produit depuis tuto-moniteur.html (6 pages)
    tuto-pointage.html             # Tutoriel pointage sur telephone, personnalise CCAG42 (entree de build-pdf.py)
    tuto-pointage.pdf              # PDF produit depuis tuto-pointage.html (7 pages)
    cahier-des-charges.md          # Cahier des charges complet
    historique-phases.md           # Archive des phases 1 a 76
  lib/GaletteCourses/
    PluginGaletteCourses.php       # Classe principale (menus, dashboard)
    PluginPreferences.php          # Preferences globales du plugin
    MemberPreferences.php          # Preferences par membre (notifications, iCal, token desinscription)
    HistoryLabel.php               # Libelles traduits des descriptions du journal Galette
    DailyRun.php                   # Travail quotidien : seances recurrentes + digest moniteur + digest hebdo (URL cron et tache courses:daily)
    ScheduledTasks/DailyTask.php   # Tache `courses:daily` de `bin/console cron` (Galette 2.0), une fois par jour a partir de courses_daily_hour
    MemberInfo.php                 # Nom court, pseudo et email d'un membre en une requete (remplace `new Adherent($zdb, $id)`, interdit en Galette 1.4)
    Entity/
      EventType.php                # Type d'evenement
      Event.php                    # Evenement (CRUD, acces, slots, groupes)
      Session.php                  # Session (jauge, inscription, statut)
      Registration.php             # Inscription (store, cancel, re-inscription, promotion waitlist)
      Waitlist.php                 # Liste d'attente (position, promotion, FIFO)
      SessionInstructor.php        # Instructeur affecte a une session
      Household.php                # Foyer : membres lies par `parent_id` (fragments SQL partages par les repositories)
      InstructorAvailability.php   # Periode disponible / absent d'un moniteur (jours entiers, absent l'emporte)
      InstructorSolicitation.php   # Demande faite a un moniteur d'encadrer une seance (pending / accepted / declined / cancelled)
      PlanningNote.php             # Commentaire libre d'un membre sur un jour du planning moniteurs (cle jour + membre)
      MailTemplate.php             # Template email personnalisable (14 refs : workflow, nouvelles seances moniteurs, digest quotidien moniteurs, seance ouverte avec moniteur, seance ouverte sans moniteur, digest hebdo membres, annulation inscrits/attente, promotion waitlist, absence moniteur, sollicitation moniteur et sa reponse)
    Repository/
      Events.php                   # Liste evenements (filtrage par role)
      Sessions.php                 # Liste sessions (join events)
      Registrations.php            # Liste inscriptions
    Notification/
      CourseNotification.php       # Notifications email (workflow, annulation, promotion waitlist, lien desinscription personnalise, queue digest quotidien moniteur + digest hebdo membre, regroupement parent/enfants)
    Recurrence/
      RecurrenceHandler.php        # Generation automatique de sessions recurrentes
    Filters/
      EventsList.php               # Filtres evenements
      SessionsList.php             # Filtres sessions
      RegistrationsList.php        # Filtres inscriptions
    Controllers/
      CoursesAclGuard.php          # Trait : helpers denyUnlessStaffOrGroupManager / denyUnlessSuperAdmin / denyUnlessCanAuthorEvents / denyUnlessStaffOrInstructor / denyUnlessCanProxyRegister / denyUnlessSessionManager
      EventsController.php         # CRUD evenements + workflow validation + auto-creation session + generation recurrence + regeneration destructive (super admin)
      SessionsController.php       # Consultation sessions + instructeurs + liste d'attente + edition seance (staff) + suppression definitive (super admin)
      RegistrationsController.php  # Inscription / desinscription / desinscription par staff/moniteur / liste d'attente / mes inscriptions / proxy / parent
      ICalController.php           # Export iCal (session unique, toutes les inscriptions)
      StatsController.php          # Statistiques de participation
      MailTemplatesController.php  # Gestion des templates email (CRUD)
      PreferencesController.php    # Preferences globales du plugin (admin)
      MemberPreferencesController.php  # Preferences membre (notifications, iCal)
      InstructorAvailabilityController.php # Ajout / suppression des periodes de disponibilite d'un moniteur
      InstructorSolicitationController.php # Solliciter un moniteur pour une seance, accepter / decliner (canSolicit)
      CronController.php           # Endpoints cron (generateSessions delegue a DailyRun) : generateSessions (sessions recurrentes + sweep digest moniteur + digest membre hebdo si jour J) + sendDigest (sweep moniteur seul) + sendWeeklyDigest (sweep membre seul)
      UnsubscribeController.php    # Desinscription en un clic (public, sans auth, via token)
  webroot/galette_courses.css      # Feuille de style du plugin (servie via `plugin_res`, cache-buster `?v=` dans headers.html.twig)
  templates/default/
    headers.html.twig              # CSS/assets injectes dans <head>
    scripts.html.twig              # JS injectes en bas de page
    pages/
      events_list.html.twig
      event_form.html.twig
      event_show.html.twig
      sessions_list.html.twig
      contact_instructors.html.twig
      session_show.html.twig
      session_edit.html.twig
      my_registrations.html.twig
      my_instructor_sessions.html.twig
      registrations_list.html.twig
      stats.html.twig
      preferences.html.twig
      mail_templates.html.twig
      member_preferences.html.twig
      proxy_register.html.twig
      unsubscribe.html.twig
```

## Base de donnees

- Serveur : MySQL, user `galette`, password `galette`, database `galette`
- PREFIX_DB : `galette_`
- 15 tables : types, events, events_groups, slots, sessions, session_instructors, registrations, waitlist, preferences, mail_templates, member_preferences, pending_notifications, instructor_availability, instructor_solicitations, planning_notes
- `creator_id` est nullable (le superadmin n'a pas d'enregistrement adherent)
- Les FK CASCADE sont sur les suppressions d'events et sessions

## Points d'attention

- Migrations de schema : Galette n'execute QUE les scripts nommes `scripts/upgrade-to-<version>-<db_type>.sql` (ou `.php`), cf. `Install::getUpdateScripts()`. Tout autre nom est ignore — c'est pourquoi les anciens `upgrade-*.sql` du plugin devaient etre appliques a la main. `executeSql()` fait un `str_replace('galette_', PREFIX_DB)` **textuel** sur tout le fichier (chaines quotees comprises, donc les tests sur `information_schema` fonctionnent), puis decoupe sur `;` : **pas de `DELIMITER` ni de procedure stockee** dans ces scripts. Une installation neuve n'execute que `mysql.sql` / `pgsql.sql`, jamais les `upgrade-to-*`. **Ces scripts ne sont pas joues au chargement** : quand `dbver` depasse la version enregistree, `Plugins.php` desactive le plugin avec `DISABLED_NOT_UP2DATE` (*Need update*, routes en 404) jusqu'a ce qu'un administrateur lance la mise a jour depuis **Configuration › Plugins** (ou `galette:plugins:install-db` en console, absente de l'image nightly). Constate au passage a `dbver: 0.5`.
- **Piege `dbver` sur les installations existantes** : sans `dbver` dans `_define.php`, Galette 1.3 desactive le plugin (`DISABLED_DBVERSION`, `Plugins.php`) — il est donc obligatoire. Mais si le plugin a ses tables et **aucune ligne dans `galette_plugins`** (cas de toute installation anterieure a l'introduction de `dbver`), `Plugins::autoMigratePluginVersion()` inscrit la version courante **sans jouer la moindre migration**. La base est alors declaree a jour avec un schema qui ne l'est pas : les pages en lecture repondent normalement, et la premiere ecriture echoue en 500 (`Unknown column ...`). Comme la version enregistree est deja la bonne, `upgrade-to-0.2-*.sql` ne sera jamais joue. D'ou `manual-catchup-0.2-*.sql`, idempotent, a appliquer une fois a la main sur ces installations.
- `manual-catchup-0.2-*.sql` reste a la version 0.2 malgre le passage a `dbver: 0.3`, et c'est voulu : il remet la ligne `galette_plugins` a 0.2, ce qui amene Galette a proposer puis jouer `upgrade-to-0.3-*` et suivants (mise a jour lancee depuis **Configuration › Plugins**). Rattrapage et migration se composent, il n'y a donc pas de catchup a maintenir par version.
- **Une requete en echec dans un `upgrade-to-*` n'empeche pas Galette d'inscrire la version** : il journalise `Error executing query`, puis `Upgrade to X complete`, et met a jour `galette_plugins`. La base se dit a jour avec une table manquante, et rien ne le signale a l'ecran. Apres chaque mise a jour, verifier les tables, pas seulement la version. Cas vecu en 0.7 : la contrainte `fk_courses_pn_member` existait deja sur `pending_notifications`, or **les noms de contrainte (MySQL) et d'index (PostgreSQL) sont uniques dans toute la base**, pas par table. Avant de nommer une cle, `grep` le prefixe dans `scripts/` (`pn` = pending_notifications, `pln` = planning_notes). Tester une migration sur une copie de la **structure complete** de la base (`mysqldump --no-data`), jamais sur deux ou trois tables recreees a la main : c'est ce qui avait laisse passer le conflit.
- Ne pas durcir `PluginGaletteCourses::isInstalled()` pour tester la presence d'une colonne recente : renvoyer `false` envoie le coeur dans la branche de reinstallation, donc dans les 12 `DROP TABLE IF EXISTS` de `mysql.sql`. Le coeur porte d'ailleurs un `FIXME` explicite a cet endroit (`Plugins.php` : *creation script may remove existing tables!*).
- Le superadmin n'a pas de fiche adherent : `$login->id` retourne `0` (pas `null`) — toujours verifier `> 0` avant toute operation DB utilisant cet id comme `member_id` ou `creator_id` (FK vers adherents). Corollaire : les setters d'entite recevant cet id doivent accepter `?int` (cf. `Event::setCreatorId()`, qui normalise `null` vers la sentinelle interne `0`)
- `$login->isUp2Date()` depend de `date_echeance` dans la table adherents (pas `date_fin_cotis`)
- Pour les membres reguliers, utiliser `Adherent::getGroups()` pour verifier l'appartenance a un groupe (pas `$login->getManagedGroups()` qui ne concerne que les responsables)
- La re-inscription apres annulation fait un UPDATE (pas un INSERT) a cause de la contrainte unique `(session_id, member_id)`
- Les filtres sont stockes en session PHP via `$this->session->$filter_name`
- Redirections apres POST : utiliser `withStatus(302)` — le 301 est cache definitivement par les navigateurs et empeche les soumissions ulterieures de formulaires
- Systeme opt-out notifications : membres sans ligne en base = notifications activees par defaut. Utiliser LEFT JOIN + `(mp.member_id IS NULL OR mp.notifications_enabled = 1)`, jamais INNER JOIN sur `notifications_enabled = 1`
- `creator_id` est nullable : le superadmin creant un evenement doit stocker `null` (pas `0`) pour ne pas violer la FK vers adherents
- Creation des seances differee a la validation : la date saisie au formulaire (`session_date`) est persistee sur l'event dans `initial_session_date` (Entity\Event), et **aucune seance n'est creee tant que l'event n'est pas en `STATUS_VALIDATED`**. Tout le bloc `propagate*` / `backfill` / `createSessionsForEvent` / `RecurrenceHandler::generateSessions` / `notifyNewSessions` de `EventsController::doStore` est gate derriere `getStatus() === VALIDATED`. C'est `EventsController::doValidate` qui appelle `createSessionsForEvent($event, initialDate)` (ponctuel) ou `RecurrenceHandler::generateSessions($event, initialDate)` (recurrent) apres `$event->validate()`. Pour les events historiques (anterieurs a cette migration) qui ont deja des seances et `initial_session_date = NULL`, doValidate skip la generation et se contente de declencher `notifyNewSessions` sur les seances existantes sans moniteur — donc pas de doublons. Consequence : un event DRAFT/PENDING n'apparait dans aucune liste de seances (admin/staff/moniteur compris), seule la page event_show le montre avec un message "Sessions will be created when the event is validated".
- Composants Fomantic ajoutes dynamiquement : le coeur ne les lie qu'une fois, au chargement (`_bindFomanticComponents` dans `galette-main.bundle.min.js`, qui fait `$('.ui.dropdown:not(.navigation, .autosubmit), select').dropdown()`). Tout element injecte ensuite en JS doit rappeler `.dropdown()` / `.checkbox()` sur son sous-arbre, sinon il reste un controle natif au rendu different (cas vecu sur les listes jour/mois des creneaux ajoutes).
- Horaires saisonniers : un creneau (slot) porte deux gates cumulatifs, `is_active` (interrupteur manuel, Phase 78) et la saison `season_from`/`season_to` (bornes incluses, chacune nullable = pas de borne). **La saison se saisit en jour + mois, sans annee** : le formulaire propose deux listes, et les bornes sont stockees en DATE sous l'annee sentinelle `Event::SEASON_YEAR` = 2000 (bissextile, donc 29/02 stockable), jamais relue — tout passe par `monthDay()`. La saison est donc recurrente, elle rejoue chaque annee. Corollaire : une saison peut enjamber le 31 decembre (hiver 01/10 -> 31/03), donc `from > to` est un cas normal — ne jamais rajouter de validation "fin avant debut", elle casserait l'hiver. La regle unique est `Event::slotAppliesOn(array $slot, string $date)`, **statique et pure** : elle sert a l'entite, a `RecurrenceHandler` et aux tableaux bruts postes par le formulaire — indispensable car `storeSlots()` supprime/reinsere les lignes a chaque enregistrement, donc `id_slot` n'est pas stable. Le filtrage se fait **par date d'occurrence** dans `generateSessions()` ET `backfillMissingSlots()`. `realignSeasonalSessions()` tourne avant le backfill pour replacer les seances deja generees a l'ancien horaire (sinon le backfill doublerait la date), en ne touchant que celles sans inscription ni moniteur.
- Preferences du plugin : `galette_courses_preferences.pref_value` est un `TEXT` (il etait `varchar(255)`, migration `upgrade-pref-value-text.sql`). La contrainte vient des periodes de fermeture, serialisees en JSON dans **une seule** ligne de preference : ~50 octets par periode plus un libelle de 120 caracteres max, les accents comptant 6 octets une fois echappes en `\uXXXX`. Trois periodes libellees depassaient les 255 octets, MySQL non strict tronquait, le JSON devenait invalide et `getClosureDates()` renvoyait `[]` — toutes les fermetures disparaissaient sans erreur. Corollaire durable : `PluginPreferences::set()` avale l'exception et renvoie `false`, donc **tout appelant doit tester son retour** sous peine d'afficher un succes sur un echec d'ecriture.
- Langue des courriels : les chaines PHP des courriels passent par `CourseNotification::tr()`, jamais `_T()` directement — `tr()` traduit dans la langue de l'association (`pref_lang`) via une locale explicite, quel que soit le contexte appelant. Un endpoint cron n'a ni session ni `Accept-Language` : `I18n` retombe sur `DEFAULT_LANG` = `en_US`, donc tout `_T()` y renvoie le msgid anglais (corps du mail francais car issu de la BDD, pied de page anglais). Les 3 endpoints de `CronController` appellent en plus `applyAssociationLanguage()` pour basculer toute la requete. Ne jamais "corriger" ce point en reenregistrant des loaders de traduction : les catalogues du domaine `courses` sont deja lies par `Plugins::loadModuleL10N()`, seule la locale demandee etait fausse.
- Desinscription emails (unsubscribe) : systeme opt-out par token. `MemberPreferences::getOrCreateToken()` genere/retourne le token. Chaque courriel inclut un lien personnalise `/plugins/courses/unsubscribe/{token}` (route publique sans auth). `CourseNotification::sendMail()` envoie un email individuel par destinataire pour personnaliser le lien.
- Notifications aux responsables de groupe : `CourseNotification::getGroupManagerEmails(Event $event)` retourne les emails des responsables (groupes concernes si evenement restreint, tous sinon), avec opt-out. Lors de la generation de seances (creation auto a la creation d'un evenement, ou via "Generer les seances" / cron, ou reactivation d'une seance annulee sans moniteur), les invitations moniteur (REF_NEW_SESSIONS_MANAGER) sont **empilees dans la queue `pending_notifications`** (Phase 36) au lieu d'etre envoyees immediatement. Le cron quotidien (`/cron/generate-sessions` ou `/cron/send-digest`) regroupe les invitations en attente et envoie un seul mail recap (REF_DAILY_DIGEST_MANAGER) par responsable. Depuis Phase 59, les notifications membre (REF_INSTRUCTOR_ASSIGNED + REF_SESSION_OPEN) sont **aussi empilees** dans la meme queue et envoyees en un seul mail hebdomadaire (REF_WEEKLY_DIGEST_MEMBER, voir ci-dessous). Aucune notification a la creation/validation seule d'un evenement.
- Digest quotidien (Phase 36) : `CourseNotification::notifyNewSessions()` n'envoie plus de mail immediat — il fait un INSERT dans `galette_courses_pending_notifications` (cle unique `(member_id, session_id, ref)` pour eviter les doublons). `sendDailyDigest()` snapshote `MAX(id_pending)` **scope par `ref=REF_NEW_SESSIONS_MANAGER`** (depuis Phase 59 la queue est partagee avec les refs membre), charge les rangees encore actionnables (status=OPEN, date >= today, pas de moniteur, member opt-in), regroupe par membre puis par evenement, envoie un mail unique (REF_DAILY_DIGEST_MANAGER avec placeholder `{events_block}`), puis purge `id_pending <= snapshot AND ref=REF_NEW_SESSIONS_MANAGER`. Filtres a la lecture = filets de securite : si une seance recoit un moniteur ou est annulee entre l'enqueue et le sweep, elle est silencieusement purgee sans email.
- Digest hebdomadaire membre (Phase 59) : `notifyInstructorAssigned()` et `notifySessionOpenWithoutInstructor()` n'envoient plus de mail immediat. Elles font un INSERT par (membre eligible, seance, ref) dans la meme table `galette_courses_pending_notifications` avec `ref` IN (REF_INSTRUCTOR_ASSIGNED, REF_SESSION_OPEN) via le helper prive `enqueueMemberNotifications()`. `sendWeeklyDigestMember()` snapshote `MAX(id_pending)` scope par ces 2 refs, charge les rangees encore actionnables (status=OPEN, date >= today, member opt-in/active/email), groupe par seance pour deduplication, applique la **regle de regroupement parent/enfants** (cf. ci-dessous), envoie un mail consolide (REF_WEEKLY_DIGEST_MEMBER avec `{events_block}`) par foyer + un mail separe a chaque enfant ayant un email distinct, puis purge `id_pending <= snapshot AND ref IN (...)`. Le cron `/cron/send-weekly-digest?token=XXX` ne s'execute QUE si `date('N') == getWeeklyDigestDay()` (1=lundi … 7=dimanche, par defaut 1, configurable dans `Preferences`) — accepter `?force=1` pour bypass. Le digest hebdo est aussi appele automatiquement a la fin de `/cron/generate-sessions` si on est le bon jour, comme le digest moniteur, pour qu'un seul cron quotidien suffise. **Tradeoff** : latence jusqu'a 6 jours pour `instructor_assigned`/`session_open` (acceptable car informationnel — la seance est annoncee d'avance). Les notifications urgentes (cancellation, waitlist_promotion, waitlist_cancellation) restent immediates.
- Regroupement parent/enfants (Phase 59) : nouveau helper prive `CourseNotification::expandRecipientsToFamily(array $recipients)` qui, pour chaque membre dans la map `[email => ['name', 'member_id']]`, lit `adherents.parent_id` et ajoute le parent (s'il a un email different, actif, opt-in) au map. Applique aux 3 mails urgents (`notifySessionCancellation`, `notifyWaitlistSessionCancellation`, `notifyWaitlistPromotion`) — le parent recoit donc le mail meme si seul son enfant est inscrit. Pour le digest hebdomadaire `sendWeeklyDigestMember()`, la logique est plus riche : le **chef de foyer** (parent s'il est joignable, sinon le membre lui-meme) recoit UN mail consolide listant les seances des membres lies (parent + tous ses enfants ayant des rangees en queue) ; **en plus**, chaque enfant ayant un email distinct du chef recoit son propre mail avec uniquement ses lignes. Le mail des refs `session_open` et `instructor_assigned` n'a pas de placeholder member-specifique (`{event_name}`/`{session_date}`/`{events_block}` uniquement), donc aucun changement de template pour gerer le doublon de noms.
- `MailTemplate` : 14 refs disponibles — REF_SUBMISSION, REF_VALIDATION, REF_REJECTION, REF_NEW_SESSIONS_MANAGER, REF_DAILY_DIGEST_MANAGER, REF_INSTRUCTOR_ASSIGNED, REF_SESSION_OPEN, REF_WEEKLY_DIGEST_MEMBER, REF_WAITLIST_PROMOTION, REF_CANCELLATION, REF_WAITLIST_CANCELLATION, REF_INSTRUCTOR_ABSENCE (immediat, aux responsables de groupe, quand un moniteur se declare absent et laisse la seance sans moniteur), REF_INSTRUCTOR_SOLICITATION et REF_SOLICITATION_ANSWER (immediats : la demande au moniteur sollicite, puis sa reponse au demandeur). Un `tref` tient en varchar(30) : `MailTemplateTest` le verifie. REF_PUBLICATION_MANAGER supprime (Phase 34). REF_NEW_SESSIONS_MANAGER reste un template editable mais en operation normale (Phase 36) il n'est plus envoye directement : ses contenus sont consolides dans REF_DAILY_DIGEST_MANAGER au passage du cron. Depuis Phase 59, REF_INSTRUCTOR_ASSIGNED et REF_SESSION_OPEN sont egalement empiles puis consolides dans REF_WEEKLY_DIGEST_MEMBER (1 mail hebdo max par membre/foyer).
- Actions destructives reservees au super admin : `coursesDoSessionRemove` (supprime une seance et, par cascade FK, ses inscriptions / liste d'attente / moniteurs) et `coursesDoRegenerateSessions` (purge **toutes** les seances datees d'aujourd'hui ou plus tard, tous statuts confondus, puis relance la generation sur la definition courante de l'evenement). Aucune des deux n'envoie de courriel — c'est un choix, pas un oubli. Double gate : ACL `superadmin` dans `_define.php` **et** `denyUnlessSuperAdmin()` dans le controleur. Attention : `isAdmin()` est vrai pour le super admin (Galette pose les deux drapeaux a la connexion), donc un gate sur `isAdmin()` seul aurait ouvert l'acces a tout adherent `bool_admin_adh`. Les seances passees ne sont jamais purgees. Pour la recurrence, la regeneration repart de la derniere seance restante (donc passee) et retombe sur `initial_session_date` seulement si l'evenement n'a plus aucune seance — sans quoi `getNextStartDate()` renvoie `null` et rien n'est regenere.
- ACL : l'ACL de route dans `_define.php` est un **filtre grossier**, pas l'autorisation reelle. Toutes les actions de gestion d'une seance (`coursesDoSessionClose`, `Reopen`, `Cancel`, `Reactivate`, `SessionEdit`, `DoSessionCapacity`, `DoPromoteWaitlist`, `DoAssignInstructor`, `DoProxyRegister`…) sont declarees `member` **exprès** : depuis la Phase 43, un moniteur affecte a la seance doit pouvoir les exercer, et il n'est ni staff ni groupmanager. Le vrai gate est `denyUnlessSessionManager($sessionId, …)` dans le controleur (admin OU staff OU instructeur de **cette** seance). Ne jamais "durcir" ces routes vers `staff` en lisant le seul `_define.php` : cela recasserait les droits moniteur, sans qu'aucun test ne le signale. Les niveaux qui, eux, portent vraiment la decision : `coursesDoEventValidate` / `Reject` / `DoGenerateSessions` / `EventRemove` : `staff` ; `coursesRegistrations`, `DoMarkAttendance`, `DoWalkIn`, `DoVolunteerInstructor`, `SessionExportRegistrations`, `MailSession` : `groupmanager` ; `coursesStats` / `coursesPreferences` / `coursesDoPreferences` : `staff` ; `coursesDoRegenerateCronToken` / `coursesMailTemplates` / `coursesDoMailTemplates` / `coursesDoMailTemplateReset` : `admin` ; `coursesDoRegenerateSessions` / `coursesDoSessionRemove` : `superadmin`.
- **Galette 1.4 : ne jamais ecrire `new Adherent($zdb, $id)`**. Le constructeur attend une dizaine de services injectes ; l'appel leve une TypeError, et comme le plugin l'entourait partout de `try/catch`, la panne etait muette (noms vides, foyer absent de « Mes inscriptions », courriel de l'auteur d'un evenement perdu). Pour un nom, un pseudo ou un email : `MemberInfo::get()` / `getMany()` / `sname()`. Pour une vraie fiche, depuis un controleur : `$this->factory->make(Adherent::class, ['args' => $id])`. De meme, aucune globale (`$login`, `$zdb`, `$i18n`, `$translator`) : la classe du plugin recoit `Login`, `Db`, `Translator` et `I18n` par son constructeur et transmet les deux derniers a `CourseNotification::useTranslator()` et `Session::useI18n()`, ainsi que l'`ObjectFactory` a `CourseNotification::useFactory()` : un `GaletteMail` se construit par la fabrique (cinq services injectes en 1.4), `new GaletteMail($preferences)` faisait echouer **tous** les courriels sans autre trace qu'une ligne de journal.
- Langue des courriels, suite : tout texte d'un courriel doit passer par `tr()`, y compris ceux construits hors de `CourseNotification`. Les modeles par defaut (`MailTemplate::getDefaultSubject()` / `getDefaultBody()`), le motif d'annulation (`Session::getCancellationReasonLabel()`) et la date (`Session::getFormattedDateShort($locale)`) acceptent un traducteur ou une locale ; sans argument ils gardent la langue de la requete, ce que veulent les ecrans. Verifie en 1.4 nightly avec l'interface en anglais : rejet et annulation partent en francais.
- 7 types d'evenements : Cours, Entrainement, Competition, Decouverte, Formation, Stage, Autre. Depuis la 0.8, les evenements du type « Autre » sont exclus de toutes les statistiques (`StatsController::excludeOtherEvents()` / `notOtherCondition()`). Le type est reconnu par son libelle via `EventType::isOtherLabel()`, jamais par l'id 7, qui depend de l'installation. Toute nouvelle requete de statistique doit appliquer le meme filtre ; pour les listes d'adherents (LEFT JOIN), le mettre dans la jointure sur les seances, pas dans le `WHERE`.
- Nombre de personnes par inscription (dbver 0.8) : `sessions.current_registrations` compte des **personnes** (somme de `registrations.nb_persons`), pas des lignes. Tout chemin qui cree ou annule une inscription doit passer le nombre a `incrementRegistrations(n)` / `decrementRegistrations(n)` (`Registration::store()` / `cancel()` le font) et tester `Session::hasRoomFor(n)` plutot que `isFull()`. Le nombre poste passe toujours par `Event::normalizeNbPersons()` (1 si l'evenement ne le demande pas). `Waitlist::promoteFirst()` renvoie `null` quand la tete de liste ne tient pas : FIFO strict, ne pas « corriger » en sautant au suivant.
- Menu restructure en deux groupes : Evenements/Seances (membres/responsables) et Administration (staff/admin).

## Avancement

L'historique detaille des phases (Phase 1 -> Phase 76) est archive dans [`doc/historique-phases.md`](doc/historique-phases.md).

Cet historique est stale par construction : pour le comportement courant, lire le code et `git log --oneline -- <path>` plutot que se fier au resume d'une phase passee. Le `git log` est aussi la reference pour les changements post-Phase 76.
