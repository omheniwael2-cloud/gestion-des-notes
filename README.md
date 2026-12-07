# Gestion d'étudiants et de notes (SOA)

Application web composée d'une API SOAP PHP et d'une interface React. Le frontend utilise
exclusivement des enveloppes SOAP XML ; les routes JSON restent disponibles pour
compatibilité. Trois rôles : étudiant, enseignant, administrateur.

## Prérequis
- PHP 8.1+ avec extensions `pdo_sqlite`, `dom`, `xml`, `mbstring`, `curl` (PostgreSQL optional : `pdo_pgsql`)
- Node.js 18+

`php -m` doit contenir `pdo_sqlite`, `dom`, `xml`, `mbstring` et `curl`.

## Installation locale (SQLite, recommandé)

Depuis la racine du projet :

```
php database/init_sqlite.php
```

Ce script crée/remplace `database/gestion_notes.sqlite`, applique le schéma et insère
les données de démonstration (57 matières, 9 étudiants, 4 comptes personnel, 473 notes).
Il reconstruit la base à partir du bloc `INSERT` de `database/database_v4.sql` : ne
pas charger ce fichier directement dans SQLite.

Copier `.env.example` en `.env` puis vérifier :

```
DB_DRIVER=sqlite
DB_SQLITE=database/gestion_notes.sqlite
JWT_SECRET=<valeur locale générée>
RESET_CODE_DEV=1
```

Générer la clé JWT si nécessaire :

```
php -r "echo bin2hex(random_bytes(32));"
```

`RESET_CODE_DEV=1` affiche le code de réinitialisation dans la réponse SOAP en local.
En production, mettre `RESET_CODE_DEV=0`, `MAIL_ENABLED=1` et renseigner `MAIL_FROM`,
puis configurer le SMTP dans `php.ini`. Sans e-mail configuré, la demande de
réinitialisation renvoie une erreur 503 au lieu de créer un code inutilisable.
Le fichier `.env` est ignoré par Git : ne jamais le committer.

Sauvegarde SQLite :

```
php database/backup_sqlite.php
```

Le fichier est créé dans `database/backups/` avec un horodatage.

### PostgreSQL (optionnel)

Le projet peut aussi utiliser PostgreSQL avec `DB_DRIVER=pgsql` et les variables
`DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`. Dans ce cas, charger le schéma et
les données avec `psql -d gestion_notes -f database/database_v4.sql`. Les tables et
données existantes sont supprimées et recréées par ce script.

## Lancer le projet

Backend (terminal 1) :

```
php -S localhost:8000 -t backend/public backend/public/index.php
```

Frontend (terminal 2) :

```
cd frontend
npm ci
npm run dev
```

Ouvrir http://localhost:3000.

- API SOAP : `POST http://localhost:8000/soap.php`
- WSDL : `GET http://localhost:8000/wsdl.php`
- API JSON historique : `http://localhost:8000/index.php/...`

Build de production : `cd frontend && npm run build`.

## Comptes de démonstration

Mot de passe de tous les comptes : `Demo1234`

| Profil | Email | Détail |
|---|---|---|
| Administrateur | admin@example.com | Accès complet |
| Enseignant | enseignant@example.com | SOA (3SI) |
| Enseignant | enseignant2@example.com | Base de données (2SI) |
| Enseignant | enseignant3@example.com | Algorithmes et Structures de Données I (1SI) |
| Étudiant (1SI, avec notes) | amira.bensalah@example.com | CIN `11000001` |
| Étudiant (3SI, sans note) | salma.gharbi@example.com | 3SI |

La connexion demande : profil (onglet), email et mot de passe. Pour Amira, choisir
l'onglet **Étudiant** et saisir l'email complet, pas `amira` ni le CIN.

## Fonctionnalités

- Connexion par profil, inscription étudiant ou enseignant, réinitialisation du mot de passe en deux étapes (code à 6 chiffres puis nouveau mot de passe).
- Les comptes enseignants créés par inscription restent inactifs jusqu'à validation par l'administrateur.
- Profil modifiable par l'utilisateur connecté ; changer le mot de passe révoque les jetons existants.
- Tableau de bord avec notifications, profil et navigation par rôle.
- Enseignant lié à une matière : il ne voit que les étudiants du niveau de cette matière et leurs moyennes dans cette matière.
- Administrateur : CRUD étudiants, enseignants et matières ; validation des enseignants ; suivi du pourcentage de saisie des notes ; suppression de notes.
- Saisie des notes : une note par étudiant, matière et type (DS, TP, examen) ; la nouvelle saisie corrige la précédente et notifie l'étudiant.
- Relevé de moyenne imprimable avec mention et statut.

## Droits par rôle

| Action | Étudiant | Enseignant | Admin |
|---|---|---|---|
| Voir son profil, sa moyenne et ses notes | oui | oui | - |
| Modifier son profil | oui | oui | oui |
| Consulter les étudiants et leurs moyennes | non | oui (sa matière) | oui |
| Consulter les matières | non | oui (sa matière) | oui |
| CRUD étudiants | non | non | oui |
| CRUD matières | non | non | oui |
| CRUD enseignants et validation des comptes | non | non | oui |
| Saisir / corriger / supprimer des notes | non | oui (sa matière) | oui |

## SOAP

Le frontend envoie :

```
POST /soap.php
Content-Type: text/xml; charset=UTF-8
SOAPAction: "urn:gestion-notes#Login"
```

Authentification : jeton JWT dans l'en-tête SOAP :

```
<ns:jeton xmlns:ns="urn:gestion-notes">...</ns:jeton>
```

Réponse :

```
<LoginResponse><resultat>...</resultat></LoginResponse>
```

Les tableaux sont marqués `array="true"`, les valeurs nulles `xsi:nil="true"`.
Les erreurs renvoient un `<Fault>` SOAP avec `erreur`, `champ` (validation) et `code` HTTP.
Le WSDL décrit les paramètres requis (`minOccurs="1"`) et optionnels (`minOccurs="0"`).
Le `SOAPAction` doit correspondre à l'opération demandée.

Opérations disponibles (31) :

`Login`, `Inscription`, `MotDePasseOubli`, `ReinitialiserMotDePasse`, `ModifierProfil`,
`MatieresPubliques`, `Me`, `ListerEtudiants`, `DetailEtudiant`, `CreerEtudiant`,
`ModifierEtudiant`, `SupprimerEtudiant`, `MoyenneEtudiant`, `NotesEtudiant`,
`ListerMatieres`, `CreerMatiere`, `ModifierMatiere`, `SupprimerMatiere`,
`ListerEnseignants`, `CreerEnseignant`, `ModifierEnseignant`, `ValiderEnseignant`,
`SupprimerEnseignant`, `CreerNote`, `SupprimerNote`, `ApercuNotes`, `NotesParMatiere`,
`ListerMoyennes`, `ListerNotifications`, `ToutLireNotifications`, `LireNotification`.

## Routes JSON (compatibilité)

| Méthode | Route | Accès |
|---|---|---|
| POST | /auth/login | public |
| POST | /auth/register | public |
| POST | /auth/mot-de-passe-oublie | public |
| POST | /auth/reinitialiser-mot-de-passe | public |
| PUT | /auth/profil | connecté |
| GET | /auth/me, /auth/matieres | public/connecté |
| GET, PUT | /notifications, /notifications/lues, /notifications/{id}/lue | connecté |
| GET | /etudiants?q=...&classe=... | admin, enseignant |
| GET, POST, PUT, DELETE | /etudiants, /etudiants/{id} | admin |
| GET | /etudiants/{id}/moyenne, /etudiants/{id}/notes | admin, enseignant, étudiant concerné |
| GET, POST, PUT, DELETE | /matieres, /matieres/{id} | admin |
| GET, POST, PUT, DELETE | /enseignants, /enseignants/{id} | admin |
| PUT | /enseignants/{id}/valider | admin |
| POST, DELETE | /notes, /notes/{id} | admin, enseignant (sa matière) |
| GET | /notes/matieres, /notes/matiere/{id}, /moyennes | selon le rôle |

Les requêtes JSON authentifiées utilisent `Authorization: Bearer <jeton>` (jeton valable 8 heures).

## Avast / antivirus

Les fichiers `database/init_sqlite.php` et `tests/run.php` utilisent des fonctions PHP
classiques (`DROP TABLE`, requêtes HTTP localhost) qui peuvent être classées à tort
comme suspectes par un antivirus. Le projet ne contient aucun code malveillant.

Si Avast met un fichier PHP en quarantaine :

1. Restaurer le fichier depuis Avast → Protection → Quarantaine.
2. Ajouter une exclusion pour le dossier du projet :
   `C:\Users\Wiem-Kaabi\gestion-notes-v4\gestion-notes`.
3. Ajouter aussi `C:\xampp\php\php.exe` comme exclusion si Avast analyse l'interpréteur.
4. Relancer `php tests/run.php` pour confirmer que le projet fonctionne.

## Tests

Avec le backend démarré :

```
php tests/run.php
```

Le script teste le WSDL, la connexion des trois rôles, les listes, la moyenne, les notes,
la grille de saisie, la demande de réinitialisation, et les erreurs SOAP (paramètre
requis, `SOAPAction`, jeton invalide, validation, ressource introuvable). Il n'utilise
aucun fichier hors du projet.

Vérification PHP locale :

```
php -l backend/core/SoapGateway.php
php -l backend/core/SoapOperations.php
php -l backend/controllers/AuthController.php
php -l backend/controllers/NotesController.php
```

## Structure

```
gestion-notes/
├── .env.example
├── backend/
│   ├── config/        connexion SQLite/PostgreSQL
│   ├── controllers/   Auth, Etudiants, Enseignants, Matieres, Moyenne, Notifications, Notes
│   ├── core/          Env, Response, Routeur, SoapGateway, SoapOperations, Auth, Notifier, Securite, Mailer, Enseignant
│   ├── public/        index.php (JSON), soap.php, wsdl.php
│   └── validation/    Validator
├── database/          database_v4.sql, init_sqlite.php, backup_sqlite.php, gestion_notes.sqlite, backups/
├── frontend/
│   ├── app/  components/  config/  context/  hooks/  pages/  services/  styles/
├── tests/             run.php
└── postman/
```
