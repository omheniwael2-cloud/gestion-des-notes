<?php
// Migration idempotente v5 : ajoute les tables universitaires (bulletins, absences, gestion académique, audit)
// sans jamais altérer ni supprimer les données existantes.
class Schema {
    private static bool $verifie = false;

    public static function reinitialiser(): void {
        self::$verifie = false;
    }

    public static function assurer(PDO $pdo, bool $forcer = false): void {
        if ($forcer) {
            self::$verifie = false;
        }
        if (self::$verifie) return;
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'sqlite') {
            self::migrerSqlite($pdo);
        } else {
            self::migrerPgsql($pdo);
        }
        self::initialiserDonneesDeBase($pdo);
        self::$verifie = true;
    }

    private static function colonneExisteSqlite(PDO $pdo, string $table, string $colonne): bool {
        $rows = $pdo->query("PRAGMA table_info($table)")->fetchAll();
        foreach ($rows as $r) {
            if (($r['name'] ?? '') === $colonne) return true;
        }
        return false;
    }

    private static function migrerSqlite(PDO $pdo): void {
        if (!self::colonneExisteSqlite($pdo, 'matieres', 'actif')) {
            $pdo->exec("ALTER TABLE matieres ADD COLUMN actif INTEGER NOT NULL DEFAULT 1");
        }
        if (!self::colonneExisteSqlite($pdo, 'etudiants', 'matricule')) {
            $pdo->exec("ALTER TABLE etudiants ADD COLUMN matricule TEXT");
        }
        if (!self::colonneExisteSqlite($pdo, 'etudiants', 'groupe_id')) {
            $pdo->exec("ALTER TABLE etudiants ADD COLUMN groupe_id INTEGER");
        }

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS annees_universitaires (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    libelle TEXT NOT NULL UNIQUE,
    date_debut TEXT,
    date_fin TEXT,
    est_courante INTEGER NOT NULL DEFAULT 0,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS groupes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    niveau TEXT NOT NULL CHECK (niveau IN ('1SI', '2SI', '3SI')),
    annee_id INTEGER REFERENCES annees_universitaires (id) ON DELETE SET NULL,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (nom, niveau)
);

CREATE TABLE IF NOT EXISTS inscriptions_academiques (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    annee_id INTEGER NOT NULL REFERENCES annees_universitaires (id) ON DELETE CASCADE,
    classe TEXT NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    groupe_id INTEGER REFERENCES groupes (id) ON DELETE SET NULL,
    statut TEXT NOT NULL DEFAULT 'inscrit' CHECK (statut IN ('inscrit', 'suspendu', 'diplome')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (id_etudiant, annee_id)
);

CREATE TABLE IF NOT EXISTS affectations_enseignants (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_enseignant INTEGER NOT NULL REFERENCES personnel (id) ON DELETE CASCADE,
    id_matiere INTEGER NOT NULL REFERENCES matieres (id) ON DELETE CASCADE,
    classe TEXT NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    groupe_id INTEGER REFERENCES groupes (id) ON DELETE SET NULL,
    annee_id INTEGER REFERENCES annees_universitaires (id) ON DELETE SET NULL,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_affectations_ens ON affectations_enseignants (id_enseignant, actif);

CREATE TABLE IF NOT EXISTS bulletins (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    annee_id INTEGER NOT NULL REFERENCES annees_universitaires (id) ON DELETE RESTRICT,
    annee_libelle TEXT NOT NULL,
    classe TEXT NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    semestre INTEGER NOT NULL CHECK (semestre BETWEEN 1 AND 6),
    version INTEGER NOT NULL DEFAULT 1,
    statut_publication TEXT NOT NULL DEFAULT 'brouillon' CHECK (statut_publication IN ('brouillon', 'publie', 'archive')),
    moyenne_generale REAL,
    total_coefficients REAL NOT NULL DEFAULT 0,
    rang INTEGER,
    effectif_classe INTEGER,
    mention TEXT,
    decision TEXT,
    est_complet INTEGER NOT NULL DEFAULT 0,
    nb_notes_manquantes INTEGER NOT NULL DEFAULT 0,
    donnees_json TEXT NOT NULL,
    hash_contenu TEXT NOT NULL,
    genere_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    publie_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    genere_le TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publie_le TEXT,
    UNIQUE (id_etudiant, annee_id, semestre, version)
);
CREATE INDEX IF NOT EXISTS idx_bulletins_etu ON bulletins (id_etudiant, statut_publication);
CREATE INDEX IF NOT EXISTS idx_bulletins_filtre ON bulletins (annee_id, classe, semestre);

CREATE TABLE IF NOT EXISTS absences (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    id_matiere INTEGER NOT NULL REFERENCES matieres (id) ON DELETE RESTRICT,
    id_enseignant INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    date_seance TEXT NOT NULL,
    seance TEXT NOT NULL DEFAULT 'Séance 1',
    duree_heures REAL NOT NULL DEFAULT 1.5 CHECK (duree_heures > 0 AND duree_heures <= 12),
    type_seance TEXT NOT NULL DEFAULT 'Cours' CHECK (type_seance IN ('Cours', 'TD', 'TP', 'Examen')),
    motif TEXT,
    statut_justificatif TEXT NOT NULL DEFAULT 'non_justifiee'
        CHECK (statut_justificatif IN ('non_justifiee', 'en_attente', 'validee', 'refusee')),
    justification_texte TEXT,
    justificatif_nom TEXT,
    justificatif_mime TEXT,
    justificatif_contenu TEXT,
    justifie_le TEXT,
    decision_admin_note TEXT,
    valide_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    valide_le TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_absences_etu ON absences (id_etudiant, date_seance);
CREATE INDEX IF NOT EXISTS idx_absences_mat ON absences (id_matiere, date_seance);

CREATE TABLE IF NOT EXISTS historique_notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    id_note INTEGER,
    id_etudiant INTEGER NOT NULL,
    id_matiere INTEGER NOT NULL,
    type_note TEXT NOT NULL,
    ancienne_valeur REAL,
    nouvelle_valeur REAL,
    action TEXT NOT NULL CHECK (action IN ('creation', 'modification', 'suppression')),
    auteur_role TEXT NOT NULL,
    auteur_id INTEGER NOT NULL,
    auteur_nom TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_hist_notes_etu ON historique_notes (id_etudiant, id_matiere);

CREATE TABLE IF NOT EXISTS journal_audit (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    acteur_role TEXT NOT NULL,
    acteur_id INTEGER NOT NULL,
    acteur_nom TEXT NOT NULL,
    action TEXT NOT NULL,
    cible_type TEXT,
    cible_id INTEGER,
    details TEXT,
    ip TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_audit_action ON journal_audit (created_at, action);
SQL);

        $colonnesAudit = [
            'acteur_role' => "TEXT NOT NULL DEFAULT 'system'",
            'acteur_id'   => 'INTEGER NOT NULL DEFAULT 0',
            'acteur_nom'  => "TEXT NOT NULL DEFAULT 'Système'",
            'action'      => "TEXT NOT NULL DEFAULT ''",
            'cible_type'  => 'TEXT',
            'cible_id'    => 'INTEGER',
            'details'     => 'TEXT',
            'ip'          => 'TEXT',
            'created_at'  => 'TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ];
        foreach ($colonnesAudit as $col => $def) {
            if (!self::colonneExisteSqlite($pdo, 'journal_audit', $col)) {
                $pdo->exec("ALTER TABLE journal_audit ADD COLUMN $col $def");
            }
        }
    }

    private static function migrerPgsql(PDO $pdo): void {
        $pdo->exec("ALTER TABLE matieres ADD COLUMN IF NOT EXISTS actif INTEGER NOT NULL DEFAULT 1");
        $pdo->exec("ALTER TABLE etudiants ADD COLUMN IF NOT EXISTS matricule VARCHAR(40)");
        $pdo->exec("ALTER TABLE etudiants ADD COLUMN IF NOT EXISTS groupe_id INTEGER");

        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS annees_universitaires (
    id SERIAL PRIMARY KEY,
    libelle VARCHAR(20) NOT NULL UNIQUE,
    date_debut VARCHAR(20),
    date_fin VARCHAR(20),
    est_courante INTEGER NOT NULL DEFAULT 0,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS groupes (
    id SERIAL PRIMARY KEY,
    nom VARCHAR(50) NOT NULL,
    niveau VARCHAR(10) NOT NULL CHECK (niveau IN ('1SI', '2SI', '3SI')),
    annee_id INTEGER REFERENCES annees_universitaires (id) ON DELETE SET NULL,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (nom, niveau)
);

CREATE TABLE IF NOT EXISTS inscriptions_academiques (
    id SERIAL PRIMARY KEY,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    annee_id INTEGER NOT NULL REFERENCES annees_universitaires (id) ON DELETE CASCADE,
    classe VARCHAR(10) NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    groupe_id INTEGER REFERENCES groupes (id) ON DELETE SET NULL,
    statut VARCHAR(20) NOT NULL DEFAULT 'inscrit' CHECK (statut IN ('inscrit', 'suspendu', 'diplome')),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (id_etudiant, annee_id)
);

CREATE TABLE IF NOT EXISTS affectations_enseignants (
    id SERIAL PRIMARY KEY,
    id_enseignant INTEGER NOT NULL REFERENCES personnel (id) ON DELETE CASCADE,
    id_matiere INTEGER NOT NULL REFERENCES matieres (id) ON DELETE CASCADE,
    classe VARCHAR(10) NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    groupe_id INTEGER REFERENCES groupes (id) ON DELETE SET NULL,
    annee_id INTEGER REFERENCES annees_universitaires (id) ON DELETE SET NULL,
    actif INTEGER NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS bulletins (
    id SERIAL PRIMARY KEY,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    annee_id INTEGER NOT NULL REFERENCES annees_universitaires (id) ON DELETE RESTRICT,
    annee_libelle VARCHAR(20) NOT NULL,
    classe VARCHAR(10) NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    semestre SMALLINT NOT NULL CHECK (semestre BETWEEN 1 AND 6),
    version INTEGER NOT NULL DEFAULT 1,
    statut_publication VARCHAR(20) NOT NULL DEFAULT 'brouillon' CHECK (statut_publication IN ('brouillon', 'publie', 'archive')),
    moyenne_generale NUMERIC(5,2),
    total_coefficients NUMERIC(6,2) NOT NULL DEFAULT 0,
    rang INTEGER,
    effectif_classe INTEGER,
    mention VARCHAR(40),
    decision VARCHAR(40),
    est_complet INTEGER NOT NULL DEFAULT 0,
    nb_notes_manquantes INTEGER NOT NULL DEFAULT 0,
    donnees_json TEXT NOT NULL,
    hash_contenu VARCHAR(64) NOT NULL,
    genere_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    publie_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    genere_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    publie_le TIMESTAMP,
    UNIQUE (id_etudiant, annee_id, semestre, version)
);

CREATE TABLE IF NOT EXISTS absences (
    id SERIAL PRIMARY KEY,
    id_etudiant INTEGER NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    id_matiere INTEGER NOT NULL REFERENCES matieres (id) ON DELETE RESTRICT,
    id_enseignant INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    date_seance VARCHAR(20) NOT NULL,
    seance VARCHAR(60) NOT NULL DEFAULT 'Séance 1',
    duree_heures NUMERIC(4,2) NOT NULL DEFAULT 1.5 CHECK (duree_heures > 0 AND duree_heures <= 12),
    type_seance VARCHAR(20) NOT NULL DEFAULT 'Cours' CHECK (type_seance IN ('Cours', 'TD', 'TP', 'Examen')),
    motif TEXT,
    statut_justificatif VARCHAR(20) NOT NULL DEFAULT 'non_justifiee'
        CHECK (statut_justificatif IN ('non_justifiee', 'en_attente', 'validee', 'refusee')),
    justification_texte TEXT,
    justificatif_nom VARCHAR(200),
    justificatif_mime VARCHAR(100),
    justificatif_contenu TEXT,
    justifie_le TIMESTAMP,
    decision_admin_note TEXT,
    valide_par INTEGER REFERENCES personnel (id) ON DELETE SET NULL,
    valide_le TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS historique_notes (
    id SERIAL PRIMARY KEY,
    id_note INTEGER,
    id_etudiant INTEGER NOT NULL,
    id_matiere INTEGER NOT NULL,
    type_note VARCHAR(10) NOT NULL,
    ancienne_valeur NUMERIC(4,2),
    nouvelle_valeur NUMERIC(4,2),
    action VARCHAR(20) NOT NULL CHECK (action IN ('creation', 'modification', 'suppression')),
    auteur_role VARCHAR(20) NOT NULL,
    auteur_id INTEGER NOT NULL,
    auteur_nom VARCHAR(200) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS journal_audit (
    id SERIAL PRIMARY KEY,
    acteur_role VARCHAR(20) NOT NULL,
    acteur_id INTEGER NOT NULL,
    acteur_nom VARCHAR(200) NOT NULL,
    action VARCHAR(80) NOT NULL,
    cible_type VARCHAR(50),
    cible_id INTEGER,
    details TEXT,
    ip VARCHAR(64),
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
SQL);
    }

    private static function initialiserDonneesDeBase(PDO $pdo): void {
        // Année universitaire courante par défaut si la table est vide
        $nbAnnees = (int)$pdo->query("SELECT COUNT(*) FROM annees_universitaires")->fetchColumn();
        if ($nbAnnees === 0) {
            $pdo->exec("INSERT INTO annees_universitaires (libelle, date_debut, date_fin, est_courante, actif)
                        VALUES ('2026-2027', '2026-09-01', '2027-06-30', 1, 1)");
        }
        $anneeId = (int)$pdo->query("SELECT id FROM annees_universitaires WHERE est_courante = 1 ORDER BY id LIMIT 1")->fetchColumn();
        if (!$anneeId) {
            $anneeId = (int)$pdo->query("SELECT id FROM annees_universitaires ORDER BY id DESC LIMIT 1")->fetchColumn();
        }

        // Synchronise les inscriptions existantes (sans écraser les inscriptions déjà présentes)
        if ($anneeId > 0) {
            $st = $pdo->prepare("INSERT INTO inscriptions_academiques (id_etudiant, annee_id, classe, groupe_id, statut)
                                 SELECT e.id, ?, e.classe, e.groupe_id, 'inscrit'
                                 FROM etudiants e
                                 WHERE NOT EXISTS (
                                     SELECT 1 FROM inscriptions_academiques ia
                                     WHERE ia.id_etudiant = e.id AND ia.annee_id = ?
                                 )");
            $st->execute([$anneeId, $anneeId]);
        }

        // Synchronise les affectations d'enseignants existantes depuis personnel.id_matiere
        $st = $pdo->prepare("INSERT INTO affectations_enseignants (id_enseignant, id_matiere, classe, annee_id, actif)
                             SELECT p.id, p.id_matiere, m.niveau, ?, 1
                             FROM personnel p
                             JOIN matieres m ON m.id = p.id_matiere
                             WHERE p.role = 'enseignant' AND p.id_matiere IS NOT NULL
                               AND NOT EXISTS (
                                   SELECT 1 FROM affectations_enseignants ae
                                   WHERE ae.id_enseignant = p.id AND ae.id_matiere = p.id_matiere AND ae.classe = m.niveau
                               )");
        $st->execute([$anneeId > 0 ? $anneeId : null]);
    }
}
