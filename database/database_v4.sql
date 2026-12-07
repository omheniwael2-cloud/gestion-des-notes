DROP TABLE IF EXISTS notifications CASCADE;
DROP TABLE IF EXISTS notes     CASCADE;
DROP TABLE IF EXISTS personnel CASCADE;
DROP TABLE IF EXISTS matieres  CASCADE;
DROP TABLE IF EXISTS etudiants CASCADE;

CREATE TABLE etudiants (
    id      SERIAL       PRIMARY KEY,
    nom     VARCHAR(100) NOT NULL CHECK (btrim(nom)    <> ''),
    prenom  VARCHAR(100) NOT NULL CHECK (btrim(prenom) <> ''),
    classe  VARCHAR(10)  NOT NULL CHECK (classe IN ('1SI', '2SI', '3SI')),
    email   VARCHAR(150) NOT NULL
            CHECK (email ~* '^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$'),
    cin          CHAR(8)      NOT NULL CHECK (cin ~ '^[0-9]{8}$'),
    mot_de_passe VARCHAR(255) NOT NULL
);
CREATE UNIQUE INDEX uq_etudiants_email ON etudiants (lower(email));
CREATE UNIQUE INDEX uq_etudiants_cin   ON etudiants (cin);

CREATE TABLE matieres (
    id          SERIAL        PRIMARY KEY,
    intitule    VARCHAR(150)  NOT NULL CHECK (btrim(intitule) <> ''),
    coefficient NUMERIC(4,2)  NOT NULL CHECK (coefficient > 0),
    niveau      VARCHAR(10)   NOT NULL CHECK (niveau IN ('1SI', '2SI', '3SI')),
    semestre    SMALLINT      NOT NULL CHECK (semestre BETWEEN 1 AND 6),
    CONSTRAINT ck_niveau_semestre CHECK (
        (niveau = '1SI' AND semestre IN (1, 2)) OR
        (niveau = '2SI' AND semestre IN (3, 4)) OR
        (niveau = '3SI' AND semestre IN (5, 6))
    )
);
CREATE UNIQUE INDEX uq_matieres_intitule_semestre ON matieres (lower(intitule), semestre);

-- Enseignants et administrateurs (les étudiants se connectent via la table etudiants)
CREATE TABLE personnel (
    id           SERIAL       PRIMARY KEY,
    nom          VARCHAR(100) NOT NULL CHECK (btrim(nom)    <> ''),
    prenom       VARCHAR(100) NOT NULL CHECK (btrim(prenom) <> ''),
    email        VARCHAR(150) NOT NULL
                 CHECK (email ~* '^[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}$'),
    cin          CHAR(8)      NOT NULL CHECK (cin ~ '^[0-9]{8}$'),
    mot_de_passe VARCHAR(255) NOT NULL,
    role         VARCHAR(15)  NOT NULL CHECK (role IN ('enseignant', 'admin')),
    -- matière enseignée (enseignants uniquement) : il ne voit que les moyennes de cette matière
    id_matiere   INTEGER      REFERENCES matieres (id) ON DELETE SET NULL
);
CREATE UNIQUE INDEX uq_personnel_email ON personnel (lower(email));
CREATE UNIQUE INDEX uq_personnel_cin   ON personnel (cin);

CREATE TABLE notes (
    id          SERIAL        PRIMARY KEY,
    id_etudiant INTEGER       NOT NULL REFERENCES etudiants (id) ON DELETE CASCADE,
    id_matiere  INTEGER       NOT NULL REFERENCES matieres (id)  ON DELETE RESTRICT,
    valeur      NUMERIC(4,2)  NOT NULL CHECK (valeur >= 0 AND valeur <= 20),
    type        VARCHAR(10)   NOT NULL CHECK (type IN ('DS', 'examen', 'TP')),
    CONSTRAINT uq_note_unique UNIQUE (id_etudiant, id_matiere, type)
);
CREATE INDEX idx_notes_etudiant ON notes (id_etudiant);
CREATE INDEX idx_notes_matiere  ON notes (id_matiere);

-- Notifications (cloche) : une ligne par destinataire
CREATE TABLE notifications (
    id         SERIAL       PRIMARY KEY,
    role_dest  VARCHAR(15)  NOT NULL CHECK (role_dest IN ('etudiant', 'enseignant', 'admin')),
    id_dest    INTEGER      NOT NULL,
    type       VARCHAR(20)  NOT NULL DEFAULT 'info',
    message    VARCHAR(300) NOT NULL,
    lue        BOOLEAN      NOT NULL DEFAULT FALSE,
    created_at TIMESTAMP    NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_notifications_dest ON notifications (role_dest, id_dest, lue);

INSERT INTO matieres (intitule, coefficient, niveau, semestre) VALUES
    ('Algorithmes et Structures de Données I', 2, '1SI', 1),
    ('Atelier de Programmation I', 1, '1SI', 1),
    ('Atelier Systèmes d''exploitation', 1, '1SI', 1),
    ('Systèmes Logiques', 1.5, '1SI', 1),
    ('Maths I : Algèbre I, Analyse I', 2, '1SI', 1),
    ('Physique : Électricité, Électronique', 1.5, '1SI', 1),
    ('Anglais', 1, '1SI', 1),
    ('Droits de l''homme', 1, '1SI', 1),
    ('C2I', 1, '1SI', 1),
    ('Environnement Unix', 3, '1SI', 1),
    ('Atelier Matlab', 3, '1SI', 1),
    ('Architecture des ordinateurs', 1.5, '1SI', 2),
    ('Systèmes d''Exploitation I', 1.5, '1SI', 2),
    ('Algèbre II (algèbre linéaire, ...)', 1.5, '1SI', 2),
    ('Analyse II', 1.5, '1SI', 2),
    ('Atelier de Programmation II', 1, '1SI', 2),
    ('Algorithmes et Structures de Données II', 2, '1SI', 2),
    ('Anglais', 1, '1SI', 2),
    ('C2I', 1, '1SI', 2),
    ('Droits de l''homme', 1, '1SI', 2),
    ('Atelier C++', 1, '1SI', 2),
    ('Introduction aux systèmes d''information géographique', 1, '1SI', 2),
    ('Systèmes d''exploitation II', 1.5, '2SI', 3),
    ('Théorie des langages', 1, '2SI', 3),
    ('Base de données', 1.5, '2SI', 3),
    ('Génie Logiciel', 1, '2SI', 3),
    ('Logique mathématique', 1, '2SI', 3),
    ('Probabilités et statistiques', 1, '2SI', 3),
    ('Programmation OO', 2, '2SI', 3),
    ('Culture de l''entreprise', 1, '2SI', 3),
    ('Anglais', 1, '2SI', 3),
    ('Français', 1, '2SI', 3),
    ('Python', 2, '2SI', 3),
    ('Recherche Opérationnelle', 2, '2SI', 3),
    ('Environnements de Développement (programmation BD)', 1, '2SI', 4),
    ('SGBD (admin des BD, contrôle de concurrence)', 1.5, '2SI', 4),
    ('Méthodologies de conception OO', 2, '2SI', 4),
    ('Compilation', 1, '2SI', 4),
    ('Théorie des Graphes et Optimisation', 1.5, '2SI', 4),
    ('Réseaux I', 2, '2SI', 4),
    ('Français', 1, '2SI', 4),
    ('Anglais', 1, '2SI', 4),
    ('Culture de l''entreprise', 1, '2SI', 4),
    ('Java Entreprise Edition', 3, '2SI', 4),
    ('Développement mobile Android', 3, '2SI', 4),
    ('Développement d''applications réparties', 1.5, '3SI', 5),
    ('Développement mobile', 1, '3SI', 5),
    ('Machine learning', 1, '3SI', 5),
    ('Sécurité informatique', 1, '3SI', 5),
    ('SOA', 2, '3SI', 5),
    ('Virtualisation et cloud', 1.5, '3SI', 5),
    ('Big Data', 1, '3SI', 5),
    ('L''environnement professionnel', 1, '3SI', 5),
    ('Entrepreneuriat', 1, '3SI', 5),
    ('Anglais', 1, '3SI', 5),
    ('Gestion des projets', 1.5, '3SI', 5),
    ('Initiation aux systèmes décisionnels', 1.5, '3SI', 5);

-- Comptes de démonstration : mot de passe de tous les comptes = Demo1234
INSERT INTO etudiants (nom, prenom, classe, email, cin, mot_de_passe) VALUES
    ('Ben Salah', 'Amira', '1SI', 'amira.bensalah@example.com', '11000001', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Trabelsi', 'Youssef', '1SI', 'youssef.trabelsi@example.com', '11000002', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Jlassi', 'Rania', '1SI', 'rania.jlassi@example.com', '11000003', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Hammami', 'Mohamed', '2SI', 'mohamed.hammami@example.com', '11000004', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Mansouri', 'Yasmine', '2SI', 'yasmine.mansouri@example.com', '11000005', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Ayari', 'Karim', '2SI', 'karim.ayari@example.com', '11000006', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Bouzid', 'Nour', '3SI', 'nour.bouzid@example.com', '11000007', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Chebbi', 'Omar', '3SI', 'omar.chebbi@example.com', '11000008', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK'),
    ('Gharbi', 'Salma', '3SI', 'salma.gharbi@example.com', '11000009', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK');

INSERT INTO personnel (nom, prenom, email, cin, mot_de_passe, role, id_matiere) VALUES
    ('Affi',  'Khouloud', 'enseignant@example.com',  '22000001', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK', 'enseignant',
        (SELECT id FROM matieres WHERE intitule = 'SOA' AND semestre = 5)),
    ('Ben Ammar', 'Sami', 'enseignant2@example.com', '22000002', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK', 'enseignant',
        (SELECT id FROM matieres WHERE intitule = 'Base de données' AND semestre = 3)),
    ('Karray', 'Leila', 'enseignant3@example.com',  '22000003', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK', 'enseignant',
        (SELECT id FROM matieres WHERE intitule = 'Algorithmes et Structures de Données I' AND semestre = 1)),
    ('Admin', 'Scolarite', 'admin@example.com',      '33000001', '$2y$10$5G0jhS4OJJ8e.Vd/xCEG6.aSKuuHTO8paCCVp9okrzNTtieVh7NFK', 'admin', NULL);

INSERT INTO notes (id_etudiant, id_matiere, valeur, type)
SELECT e.id, m.id,
       4 + ((e.id * 7 + m.id * 11 + t.ord * 17) % 31) / 2.0,
       t.type
FROM etudiants e
JOIN matieres m ON m.niveau = e.classe
CROSS JOIN (VALUES (1, 'DS'), (2, 'TP'), (3, 'examen')) AS t(ord, type)
WHERE e.email <> 'salma.gharbi@example.com';

-- Saisie incomplète (démo du pourcentage de notes saisies par enseignant)
DELETE FROM notes WHERE type = 'examen'
  AND id_matiere = (SELECT id FROM matieres WHERE intitule = 'Base de données' AND semestre = 3);
DELETE FROM notes WHERE type = 'TP' AND id_etudiant = (SELECT id FROM etudiants WHERE email = 'amira.bensalah@example.com')
  AND id_matiere = (SELECT id FROM matieres WHERE intitule = 'Algorithmes et Structures de Données I' AND semestre = 1);

SELECT setval('etudiants_id_seq', (SELECT MAX(id) FROM etudiants));
SELECT setval('matieres_id_seq',  (SELECT MAX(id) FROM matieres));
SELECT setval('notes_id_seq',     (SELECT MAX(id) FROM notes));
SELECT setval('personnel_id_seq', (SELECT MAX(id) FROM personnel));

INSERT INTO notifications (role_dest, id_dest, type, message)
SELECT 'admin', p.id, 'info', 'Bienvenue dans GestionNotes : vous serez notifié des nouvelles inscriptions ici.'
FROM personnel p WHERE p.role = 'admin';
INSERT INTO notifications (role_dest, id_dest, type, message)
SELECT 'admin', p.id, 'inscription', 'Nouvel étudiant inscrit : Salma Gharbi (3SI)'
FROM personnel p WHERE p.role = 'admin';
INSERT INTO notifications (role_dest, id_dest, type, message)
SELECT 'admin', p.id, 'inscription', 'Nouvel enseignant inscrit : Leila Karray (Algorithmes et Structures de Données I)'
FROM personnel p WHERE p.role = 'admin';
INSERT INTO notifications (role_dest, id_dest, type, message)
SELECT 'etudiant', e.id, 'info', 'Bienvenue sur GestionNotes, ' || e.prenom || ' ! Consultez ici votre moyenne et vos résultats.'
FROM etudiants e;
INSERT INTO notifications (role_dest, id_dest, type, message)
SELECT 'enseignant', p.id, 'info', 'Bienvenue sur GestionNotes, ' || p.prenom || ' ! Vous consultez les moyennes de votre matière.'
FROM personnel p WHERE p.role = 'enseignant';
SELECT setval('notifications_id_seq', (SELECT MAX(id) FROM notifications));

SELECT semestre, COUNT(*) AS nb_matieres, SUM(coefficient) AS somme_coefficients
FROM matieres GROUP BY semestre ORDER BY semestre;

SELECT COUNT(*) AS nb_notes FROM notes;

WITH calc AS (
    SELECT e.id, e.nom, e.prenom, e.classe,
           SUM(n.valeur * m.coefficient) / NULLIF(SUM(m.coefficient), 0) AS moy
    FROM etudiants e
    LEFT JOIN notes n    ON n.id_etudiant = e.id
    LEFT JOIN matieres m ON m.id = n.id_matiere
    GROUP BY e.id, e.nom, e.prenom, e.classe
)
SELECT id, nom, prenom, classe, ROUND(moy, 2) AS moyenne,
       CASE WHEN moy IS NULL THEN NULL
            WHEN moy >= 16 THEN 'très bien'
            WHEN moy >= 14 THEN 'bien'
            WHEN moy >= 12 THEN 'assez bien'
            WHEN moy >= 10 THEN 'passable'
            ELSE 'aucune' END AS mention,
       CASE WHEN moy IS NULL THEN NULL
            WHEN moy >= 10 THEN 'admis'
            ELSE 'ajourné' END AS statut
FROM calc ORDER BY id;