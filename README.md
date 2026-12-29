# Maroc Post-Bac

Plateforme PHP/MySQL d’orientation post-bac au Maroc. Interface responsive en français et en arabe, compatible PHP 8+ et XAMPP. Le projet est indépendant de Massar : le CNE/Code Massar est uniquement un identifiant étudiant, aucun mot de passe Massar n’est demandé.

## Fonctionnalités incluses

- Inscription avec validation des données, mot de passe `password_hash()`, vérification d’adresse e-mail et récupération de mot de passe.
- Connexion étudiant et administrateur, sessions sécurisées, protection CSRF et limitation de tentatives par session.
- Annuaire filtrable (recherche, ville, catégorie, branche, durée, statut), fiches détaillées, liens officiels et favoris.
- Espace étudiant : profil, recommandations, inscriptions ouvertes, favoris, préférences e-mail/WhatsApp/SMS et notifications intégrées.
- Outils d’orientation : calculatrice scientifique, consultation des seuils historiques, comparaison des établissements et guide des inscriptions.
- Choix Français / العربية depuis la navigation; la préférence est conservée dans la session et un cookie.
- Gestion admin des établissements, programmes, branches acceptées, dates et logos; activation d’une campagne ouverte crée une annonce, une notification interne et des jobs d’envoi ciblés.
- File d’attente, journaux de livraison, tentatives différées et connecteurs SMTP PHPMailer, WhatsApp Cloud API et passerelle SMS configurable.
- Données d’exemple : les informations d’admission et dates doivent être vérifiées et actualisées auprès de chaque établissement avant publication.

## Installation avec XAMPP

1. Copiez le dossier `maroc-postbac` dans `C:\xampp\htdocs\`.
2. Démarrez Apache et MySQL depuis XAMPP.
3. Dans phpMyAdmin, importez `database/schema.sql` (ou depuis le terminal MySQL). Le script crée `maroc_postbac` et les tables d’exemple.
4. Vérifiez les paramètres de base dans `config/config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_URL`). Par défaut, `APP_URL` vaut `http://localhost/maroc-postbac` et MySQL utilise `root` sans mot de passe — changez cela hors développement.
5. Vérifiez que PHP possède les extensions `pdo_mysql`, `fileinfo`, `mbstring`, `openssl` et `curl`, puis installez les dépendances depuis le dossier projet : `composer install` (PHPMailer).
6. Créez le premier administrateur par CLI depuis le dossier projet : `php database/create_admin.php "Nom Admin" admin@example.com`. Le script demande le mot de passe (12 caractères minimum) sans l’inclure dans les arguments de commande. Il refuse l’accès HTTP.
7. Ouvrez `http://localhost/maroc-postbac/`.

## Catalogue BacGuide et admissions

Après l’installation du schéma, appliquez une seule fois `database/migrations/20261223_bacguide_sync.sql` à la base `maroc_postbac`. Puis lancez `php scripts/sync_bacguide.php` depuis le dossier du projet. Le script importe le snapshot public BacGuide (les réponses constatées ont 82 établissements, 0 échéance ouverte au moment de la vérification), met en cache les réponses JSON et télécharge les logos disponibles. Il génère une identité SVG propre à chaque établissement sans image. Les images sont classées dans `assets/images/schools/` par origine; les données et calendriers restent attribués à BacGuide et doivent être confirmés sur les liens officiels.

La synchronisation remplace les données générées par le fournisseur uniquement pour les fiches importées par BacGuide. Les fiches préexistantes sont enrichies sans écraser leurs données non vides. Une modification manuelle d’une fiche associée à BacGuide est protégée au prochain import. Les dates sont enregistrées par année scolaire et le site n’invente pas de date manquante. Les réponses BacGuide `schools`, `deadlines` et `index` sont mises en cache sous `storage/cache/`; une réponse `deadlines` vide est acceptée si elle est valide et remplace le cache précédent.

Les pages Calculatrice, Seuils d’admission, Choisir une école et Guide d’inscription sont accessibles depuis la navigation. Les seuils et échéances proviennent des snapshots synchronisés; ils sont indicatifs et les conditions officielles doivent être vérifiées auprès des établissements. Les fiches d’établissement utilisent les champs arabes fournis par BacGuide lorsqu’ils sont disponibles.

Planifiez `scripts/sync_bacguide.php` une fois par jour. Sous Windows/XAMPP, créez une tâche quotidienne dans le Planificateur de tâches avec programme `C:\xampp\php\php.exe`, argument `C:\xampp\htdocs\maroc-postbac\scripts\sync_bacguide.php`, démarrer dans `C:\xampp\htdocs\maroc-postbac`. Sous Linux, exemple : `0 3 * * * /usr/bin/php /path/to/project/scripts/sync_bacguide.php`. Le fichier est limité à la CLI; l’action manuelle protégée par session admin et CSRF se trouve dans Administration → BacGuide.

Sur un hébergement standard, créez une base et un utilisateur MySQL à privilèges limités, importez le schéma, configurez l’URL et les identifiants de base dans `config/config.php`, installez Composer en production, rendez `uploads/` accessible en écriture au processus PHP et servez le site exclusivement en HTTPS.

## Référencement et Google Search Console

Les URLs publiques des écoles utilisent `/ecoles/{slug-ville}` (par exemple `/ecoles/ensa-tanger`); les anciens liens `school-details.php?id=...` et les anciens slugs redirigent vers la fiche canonique. Des guides dédiés et alimentés par les filières recensées couvrent l’orientation après les bacs PC, SVT et Éco, ainsi que la comparaison ENSA/FST. Les chemins de navigation et pages publiques disposent aussi d’alias lisibles. `sitemap.php` sert automatiquement `/sitemap.xml`, avec les pages publiques et toutes les écoles de la base, leurs dates de modification et les variantes linguistiques. `robots.php` sert `/robots.txt` et y déclare le sitemap. Les fiches ont des titres/descriptions uniques, des sections sur les conditions, seuils vérifiés, dates, documents et débouchés, ainsi que des données structurées d’établissement, FAQ et événements lorsque des dates sont disponibles. Les dates/années affichées suivent l’année scolaire courante et les données synchronisées; aucune date ou seuil n’est inventé.

Avant lancement, configurez `APP_URL` avec le domaine public HTTPS exact, vérifiez que `mod_rewrite` et `AllowOverride` sont activés, puis ajustez `RewriteBase` dans `.htaccess` au chemin d’installation (actuellement `/maroc-postbac/` pour XAMPP; utilisez `/` si l’application est à la racine du domaine). Testez `https://votre-domaine/sitemap.xml` et `https://votre-domaine/robots.txt`, ajoutez le domaine dans Google Search Console et soumettez `sitemap.xml`. `localhost` n’est pas indexable publiquement. Un sitemap et les données structurées facilitent la découverte, mais ne garantissent ni l’indexation ni une première place : le classement dépend aussi de contenu utile et vérifié, de la vitesse, de l’expérience mobile, des liens de confiance et de la concurrence.

## Calculatrice scientifique

La page `calculatrice.php` intègre une adaptation locale et responsive de [Develifture/scientific-calculator](https://github.com/Develifture/scientific-calculator), épinglée au commit `f79fbd8a20fbc2e152867811500bfb63212ef5e9`. Le code source et sa licence MIT sont conservés dans `assets/calculator/`. La copie inclut math.js, distribué sous licence Apache-2.0 avec son avis dans `assets/calculator/vendor/math.js.LICENSE.txt`. La calculatrice s’exécute localement dans un iframe; elle n’a pas besoin d’un service worker.

## SMTP et envoi automatique

Les messages de vérification, récupération, ouverture de campagne et notifications e-mail sont enregistrés dans `notification_queue`. Le worker CLI `notifications/process_queue.php` les remet à PHPMailer. Les paramètres fournis sont préconfigurés dans `config/config.php` : SMTP `mail.kryanovadev.com`, port `587`, STARTTLS/TLS, utilisateur/expéditeur `contact@kryanovadev.com`. Le mot de passe n’est pas inclus : remplissez localement `SMTP_PASSWORD` dans `config/config.php`, ou définissez `MPB_SMTP_PASS` dans l’environnement qui exécute le worker. Ne commitez ni ne partagez ce secret.

Le site n’utilise pas IMAP pour l’envoi; ces paramètres ne servent que si une fonctionnalité de relève de courrier est ajoutée ultérieurement : IMAP `mail.kryanovadev.com`, port `143`, TLS.

Les variables peuvent remplacer les valeurs par défaut :

- `MPB_SMTP_HOST`, `MPB_SMTP_PORT` (587 STARTTLS ou 465 SSL), `MPB_SMTP_USER`, `MPB_SMTP_PASS`
- `MPB_SMTP_ENCRYPTION` (`tls` par défaut, ou `ssl`), `MPB_MAIL_FROM`, `MPB_MAIL_NAME`
- `MPB_APP_URL`, `MPB_DB_HOST`, `MPB_DB_NAME`, `MPB_DB_USER`, `MPB_DB_PASS` si nécessaire

Lancez le worker une fois pour test : `php notifications/process_queue.php`. Ensuite, planifiez cette commande toutes les 1 à 5 minutes (Planificateur de tâches Windows avec `C:\xampp\php\php.exe`, ou cron Linux). Les erreurs sont journalisées, réessayées jusqu’à trois fois, puis visibles dans l’administration.

Les emails sont réellement expédiés uniquement après configuration d’un SMTP opérationnel et installation de PHPMailer. Sans worker planifié, les notifications restent en attente.

## WhatsApp et SMS (optionnels)

- **WhatsApp** : configurez `MPB_WA_TOKEN`, `MPB_WA_PHONE_NUMBER_ID`, `MPB_WA_API_VERSION` (format `vN.N`), `MPB_WA_TEMPLATE` et `MPB_WA_LANGUAGE`. Le worker appelle l’API officielle WhatsApp Business Cloud avec un modèle approuvé; aucun message libre n’est envoyé. Le modèle doit accepter quatre variables dans l’ordre établissement, ville, échéance et lien. L’utilisation peut être payante selon le fournisseur et le pays.
- **SMS** : configurez `MPB_SMS_ENDPOINT` (URL de l’API compatible avec un POST JSON `to`/`message`) et `MPB_SMS_TOKEN` pour votre passerelle autorisée.
- Chaque canal est désactivé par défaut hors e-mail; l’étudiant doit l’activer et donner son consentement explicite. Aucun outil d’automatisation WhatsApp non officiel n’est utilisé. Les tarifs opérateur/fournisseur ne sont pas inclus.

## Sécurité / mise en production

- Remplacez les paramètres par défaut, utilisez HTTPS, configurez des sauvegardes et interdisez l’accès HTTP au dossier `database/` si votre serveur ne respecte pas `.htaccess`.
- `uploads/` n’accepte que JPEG/PNG/WebP validés par MIME, taille max 2 Mo; l’exécution de scripts y est interdite par son `.htaccess`.
- Les mots de passe et jetons temporaires sont hachés; les pages d’administration exigent une session admin; toutes les actions modifiant les données exigent un jeton CSRF.
- Configurez `APP_URL` sur l’URL publique correcte, notamment si l’application est installée dans un sous-dossier.
- Les notifications SMS/WhatsApp nécessitent une configuration et un consentement; contrôlez les règles de confidentialité locales avant mise en production.

## Structure

`admin/` administration · `assets/` CSS/JS · `config/` paramètres · `database/schema.sql` schéma et données · `includes/` fonctions et gabarits · `student/` actions privées · `notifications/process_queue.php` worker CLI · `uploads/` images.
