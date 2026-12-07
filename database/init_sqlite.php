<?php
$base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
$sqlite = $base . DIRECTORY_SEPARATOR . 'gestion_notes.sqlite';
$reference = $base . DIRECTORY_SEPARATOR . 'database_v4.sql';
if (!is_file($reference)) {
    fwrite(STDERR, "Référence introuvable : $reference\n");
    exit(1);
}
$contenuReference = file_get_contents($reference);
$pdo = new PDO('sqlite:' . $sqlite);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = OFF');
foreach (['reset_codes', 'tentatives_connexion', 'notifications', 'notes', 'personnel', 'matieres', 'etudiants'] as $table) {
    $pdo->exec('DROP TABLE IF EXISTS ' . $table);
}
$pdo->exec('PRAGMA foreign_keys = ON');
$pdo->exec(<<<'SQL'
CREATE TABLE etudiants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (trim(nom) <> ''),
    prenom TEXT NOT NULL CHECK (trim(prenom) <> ''),
    classe TEXT NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    email TEXT NOT NULL CHECK (email LIKE '%@%.%'),
    cin TEXT NOT NULL CHECK (length(cin) = 8),
    mot_de_passe TEXT NOT NULL,
    jeton_version INTEGER NOT NULL DEFAULT 0
);
CREATE UNIQUE INDEX uq_etudiants_email ON etudiants (lower(email));
CREATE UNIQUE INDEX uq_etudiants_cin ON etudiants (cin);

CREATE TABLE matieres (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    intitule TEXT NOT NULL CHECK (trim(intitule) <> ''),
    coefficient REAL NOT NULL CHECK (coefficient > 0),
    niveau TEXT NOT NULL CHECK (niveau IN ('1SI', '2SI', '3SI')),
    semestre INTEGER NOT NULL CHECK (semestre BETWEEN 1 AND 6),
    CONSTRAINT ck_niveau_semestre CHECK (
        (niveau = '1SI' AND semestre IN (1, 2)) OR
        (niveau = '2SI' AND semestre IN (3, 4)) OR
        (niveau = '3SI' AND semestre IN (5, 6))
    )
);
CREATE UNIQUE INDEX uq_matieres_intitule_semestre ON matieres (lower(intitule), semestre);

CREATE TABLE personnel (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL CHECK (trim(nom) <> ''),
    prenom TEXT NOT NULL CHECK (trim(prenom) <> ''),
    email TEXT NOT NULL CHECK (email LIKE '%@%.%'),
    cin TEXT NOT NULL CHECK (length(cin) = 8),
    mot_de_passe TEXT NOT NULL,
    role TEXT NOT NULL CHECK (role IN ('enseignant', 'admin')),
    id_matiere INTEGER REFERENCES matieres (id) ON DELETE SET NULL,
    actif INTEGER NOT NULL DEFAULT 1,
    jeton_version INTEGER NOT NULL DEFAULT 0
);
CREATE UNIQUE INDEX uq_personnel_email ON personnel (lower(email));
CREATE UNIQUE INDEX uq_personnel_cin ON personnel (cin);

CREATE TABLE notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    id_matiere INTEGER NOT NULL REFERENCES matieres (id) ON DELETE RESTRICT,
    valeur REAL NOT NULL CHECK (valeur >= 0 AND valeur <= 20),
    type TEXT NOT NULL CHECK (type IN ('DS', 'examen', 'TP')),
    CONSTRAINT uq_note_unique UNIQUE (id_etudiant, id_matiere, type)
);
CREATE INDEX idx_notes_etudiant ON notes (id_etudiant);
CREATE INDEX idx_notes_matiere ON notes (id_matiere);

CREATE TABLE notifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_dest TEXT NOT NULL CHECK (role_dest IN ('etudiant', 'enseignant', 'admin')),
    id_dest INTEGER NOT NULL,
    type TEXT NOT NULL DEFAULT 'info',
    message TEXT NOT NULL,
    lue INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_notifications_dest ON notifications (role_dest, id_dest, lue);

CREATE TABLE reset_codes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_dest TEXT NOT NULL,
    id_dest INTEGER NOT NULL,
    code_hash TEXT NOT NULL,
    expire_le TEXT NOT NULL,
    tentatives INTEGER NOT NULL DEFAULT 0,
    utilise_le TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX idx_reset_codes_dest ON reset_codes (role_dest, id_dest, utilise_le);

CREATE TABLE tentatives_connexion (
    email TEXT NOT NULL,
    ip TEXT NOT NULL,
    echecs INTEGER NOT NULL DEFAULT 0,
    bloque_jusqu_a TEXT,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (email, ip)
);
SQL);
$pos = strpos($contenuReference, 'INSERT INTO matieres');
if ($pos === false) {
    fwrite(STDERR, "Bloc d'insertion introuvable dans $reference\n");
    exit(1);
}
$inserts = substr($contenuReference, $pos);
$inserts = preg_replace('/^SELECT setval\(.*$/m', '', $inserts);
$inserts = str_replace(
    "CROSS JOIN (VALUES (1, 'DS'), (2, 'TP'), (3, 'examen')) AS t(ord, type)",
    "CROSS JOIN (SELECT 1 AS ord, 'DS' AS type UNION ALL SELECT 2, 'TP' UNION ALL SELECT 3, 'examen') AS t",
    $inserts
);
$pdo->exec($inserts);
foreach (['matieres', 'etudiants', 'personnel', 'notes', 'notifications', 'reset_codes', 'tentatives_connexion'] as $table) {
    echo $table . '=' . $pdo->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn() . PHP_EOL;
}
echo 'SQLITE_READY=YES' . PHP_EOL;
