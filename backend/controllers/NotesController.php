<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';
require_once __DIR__ . '/../core/Enseignant.php';

// F08 POST /notes                         : saisir (ou corriger) une note
// F09 GET  /etudiants/{id}/notes          : notes d'un étudiant
//     GET  /notes/matieres                : aperçu de la saisie par matière (administrateur)
//     GET  /notes/matiere/{id}            : grille de saisie (étudiants du niveau + leurs notes DS / TP / examen)
// Un enseignant n'agit que sur SA matière et sur les étudiants du niveau de cette matière.
class NotesController {
    private static function formatNote(array $n): array {
        return ["id" => (int)$n['id'], "id_matiere" => (int)$n['id_matiere'], "matiere" => $n['intitule'],
                "coefficient" => (float)$n['coefficient'], "type" => $n['type'], "valeur" => (float)$n['valeur']];
    }

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();

        if (($parts[0] ?? '') === 'etudiants') {                       // /etudiants/{id}/notes
            if ($method !== 'GET') Response::json(["erreur" => "Méthode non autorisée"], 405);
            self::parEtudiant($pdo, (int)($parts[1] ?? 0), $user);
        }
        if ($method === 'POST' && !isset($parts[1])) self::creer($pdo, $body, $user);
        if ($method === 'DELETE' && isset($parts[1]) && ctype_digit($parts[1])) self::supprimer($pdo, (int)$parts[1], $user);
        if ($method === 'GET' && ($parts[1] ?? '') === 'matieres' && !isset($parts[2])) self::apercu($pdo, $user);
        if ($method === 'GET' && ($parts[1] ?? '') === 'matiere' && ctype_digit($parts[2] ?? '')) {
            self::parMatiere($pdo, (int)$parts[2], $user);
        }
        Response::json(["erreur" => "Route introuvable"], 404);
    }

    // Pour chaque matière : enseignant, notes saisies / notes attendues (étudiants du niveau x 3 types)
    private static function apercu(PDO $pdo, array $user): void {
        if ($user['role'] !== 'admin') Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        $rows = $pdo->query("SELECT m.id, m.intitule, m.coefficient, m.niveau, m.semestre,
                    (SELECT COUNT(*) FROM notes n WHERE n.id_matiere = m.id) AS notes_saisies,
                    (SELECT COUNT(*) FROM etudiants e WHERE e.classe = m.niveau) AS nb_etudiants,
                    (SELECT p.prenom || ' ' || p.nom FROM personnel p
                      WHERE p.id_matiere = m.id AND p.role = 'enseignant' ORDER BY p.id LIMIT 1) AS enseignant
                FROM matieres m ORDER BY m.niveau, m.semestre, m.id")->fetchAll();
        Response::json(array_map(function ($r) {
            $attendues = (int)$r['nb_etudiants'] * 3; $saisies = (int)$r['notes_saisies'];
            return ["id" => (int)$r['id'], "intitule" => $r['intitule'], "niveau" => $r['niveau'],
                    "semestre" => (int)$r['semestre'], "coefficient" => (float)$r['coefficient'],
                    "enseignant" => $r['enseignant'], "notes_saisies" => $saisies, "notes_attendues" => $attendues,
                    "taux_saisie" => $attendues > 0 ? round($saisies * 100 / $attendues, 1) : null];
        }, $rows), 200);
    }

    private static function parEtudiant(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("SELECT id, classe FROM etudiants WHERE id = ?");
        $st->execute([$id]);
        $etu = $st->fetch();
        if (!$etu) Response::json(["erreur" => "Étudiant introuvable"], 404);

        $filtre = ''; $params = [$id];
        if ($user['role'] === 'enseignant') {
            $m = Enseignant::matiere($pdo, (int)$user['sub']);
            if (!$m || $m['niveau'] !== $etu['classe']) {
                Response::json(["erreur" => "Cet étudiant n'est pas dans le niveau de votre matière"], 403);
            }
            $filtre = ' AND n.id_matiere = ?'; $params[] = $m['id'];
        }
        $st = $pdo->prepare("SELECT n.id, n.id_matiere, m.intitule, m.coefficient, n.type, n.valeur
                             FROM notes n JOIN matieres m ON m.id = n.id_matiere
                             WHERE n.id_etudiant = ?$filtre ORDER BY m.id, n.type");
        $st->execute($params);
        Response::json(array_map([self::class, 'formatNote'], $st->fetchAll()), 200);
    }

    private static function parMatiere(PDO $pdo, int $idMatiere, array $user): void {
        if ($user['role'] === 'enseignant') {
            if (!Enseignant::enseigneMatiere($pdo, (int)$user['sub'], $idMatiere)) {
                Response::json(["erreur" => "Vous ne pouvez saisir que les notes de votre matière"], 403);
            }
        }
        $st = $pdo->prepare("SELECT id, intitule, coefficient, niveau, semestre FROM matieres WHERE id = ?");
        $st->execute([$idMatiere]);
        $mat = $st->fetch();
        if (!$mat) Response::json(["erreur" => "Matière introuvable"], 404);

        $st = $pdo->prepare("SELECT e.id, e.nom, e.prenom, n.id AS note_id, n.type, n.valeur
                             FROM etudiants e LEFT JOIN notes n ON n.id_etudiant = e.id AND n.id_matiere = ?
                             WHERE e.classe = ? ORDER BY e.id");
        $st->execute([$idMatiere, $mat['niveau']]);
        $etudiants = [];
        foreach ($st->fetchAll() as $r) {
            $id = (int)$r['id'];
            if (!isset($etudiants[$id])) {
                $etudiants[$id] = ["id" => $id, "nom" => $r['nom'], "prenom" => $r['prenom'],
                                   "notes" => new stdClass(), "ids" => new stdClass()];
            }
            if ($r['type'] !== null) {
                $etudiants[$id]["notes"]->{$r['type']} = (float)$r['valeur'];
                $etudiants[$id]["ids"]->{$r['type']} = (int)$r['note_id'];
            }
        }
        Response::json([
            "matiere" => ["id" => (int)$mat['id'], "intitule" => $mat['intitule'], "niveau" => $mat['niveau'],
                          "semestre" => (int)$mat['semestre'], "coefficient" => (float)$mat['coefficient']],
            "etudiants" => array_values($etudiants),
        ], 200);
    }

    private static function creer(PDO $pdo, array $b, array $user): void {
        foreach (['id_etudiant', 'id_matiere', 'type', 'valeur'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!Validator::typeNote($b['type'])) Response::erreur("Type de note invalide (DS, TP ou examen)", 400, 'type');
        if (!Validator::noteValide($b['valeur'])) Response::erreur("La note doit être comprise entre 0 et 20", 400, 'valeur');
        if (!ctype_digit((string)$b['id_etudiant'])) Response::erreur("Étudiant invalide", 400, 'id_etudiant');
        if (!ctype_digit((string)$b['id_matiere'])) Response::erreur("Matière invalide", 400, 'id_matiere');
        $valeur = round((float)$b['valeur'], 2);
        $idEtu = (int)$b['id_etudiant']; $idMat = (int)$b['id_matiere'];

        if ($user['role'] === 'enseignant') {
            if (!Enseignant::enseigneMatiere($pdo, (int)$user['sub'], $idMat)) {
                Response::json(["erreur" => "Vous ne pouvez saisir que les notes de votre matière"], 403);
            }
        }
        $st = $pdo->prepare("SELECT classe FROM etudiants WHERE id = ?");
        $st->execute([$idEtu]);
        $etu = $st->fetch();
        if (!$etu) Response::erreur("Étudiant introuvable", 404, 'id_etudiant');
        $st = $pdo->prepare("SELECT intitule, niveau FROM matieres WHERE id = ?");
        $st->execute([$idMat]);
        $mat = $st->fetch();
        if (!$mat) Response::erreur("Matière introuvable", 404, 'id_matiere');
        if ($mat['niveau'] !== $etu['classe']) {
            Response::erreur("Cette matière n'est pas enseignée dans la classe de cet étudiant", 400, 'id_matiere');
        }

        // Une seule note par étudiant, matière et type : la saisie suivante corrige la précédente
        $st = $pdo->prepare("SELECT id, valeur FROM notes WHERE id_etudiant = ? AND id_matiere = ? AND type = ?");
        $st->execute([$idEtu, $idMat, $b['type']]);
        $existante = $st->fetch();
        $cree = !$existante;
        $ancienneValeur = $existante ? (float)$existante['valeur'] : null;
        $st = $pdo->prepare("INSERT INTO notes (id_etudiant, id_matiere, valeur, type) VALUES (?, ?, ?, ?)
                             ON CONFLICT (id_etudiant, id_matiere, type) DO UPDATE SET valeur = EXCLUDED.valeur
                             RETURNING id");
        $st->execute([$idEtu, $idMat, $valeur, $b['type']]);
        $r = $st->fetch();

        if ($cree || $ancienneValeur !== $valeur) {
            Audit::noteHistorique(
                $pdo,
                $user,
                (int)$r['id'],
                $idEtu,
                $idMat,
                (string)$b['type'],
                $ancienneValeur,
                $valeur,
                $cree ? 'creation' : 'modification'
            );
        }

        Notifier::envoyer($pdo, 'etudiant', $idEtu,
            ($cree ? "Nouvelle note" : "Note modifiée") . " en {$mat['intitule']} ({$b['type']}) : " . rtrim(rtrim(number_format($valeur, 2, '.', ''), '0'), '.') . "/20",
            'note');
        Response::json(["id" => (int)$r['id'], "id_etudiant" => $idEtu, "id_matiere" => $idMat,
                        "type" => $b['type'], "valeur" => $valeur], $cree ? 201 : 200);
    }

    private static function supprimer(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("SELECT n.id_etudiant, n.id_matiere, n.type, n.valeur, m.intitule, m.niveau
                             FROM notes n JOIN matieres m ON m.id = n.id_matiere WHERE n.id = ?");
        $st->execute([$id]);
        $n = $st->fetch();
        if (!$n) Response::json(["erreur" => "Note introuvable"], 404);
        if (($user['role'] ?? '') === 'enseignant') {
            if (!Enseignant::enseigneMatiere($pdo, (int)$user['sub'], (int)$n['id_matiere'])) {
                Response::json(["erreur" => "Vous ne pouvez supprimer que les notes de votre matière"], 403);
            }
        }
        $pdo->prepare("DELETE FROM notes WHERE id = ?")->execute([$id]);
        Audit::noteHistorique(
            $pdo,
            $user,
            $id,
            (int)$n['id_etudiant'],
            (int)$n['id_matiere'],
            (string)$n['type'],
            (float)$n['valeur'],
            null,
            'suppression'
        );
        Notifier::envoyer($pdo, 'etudiant', (int)$n['id_etudiant'],
            "Note supprimée en {$n['intitule']} ({$n['type']}).", 'note');
        Response::json(null, 204);
    }
}
