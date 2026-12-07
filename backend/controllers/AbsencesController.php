<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';
require_once __DIR__ . '/../core/Enseignant.php';

// Gestion complète des absences et des justificatifs
class AbsencesController {
    private const TYPES_SEANCE = ['Cours', 'TD', 'TP', 'Examen'];
    private const STATUTS_JUSTIF = ['non_justifiee', 'en_attente', 'validee', 'refusee'];
    private const MIMES_AUTORISES = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp'];
    private const TAILLE_MAX_B64 = 2000000; // ~1.5 Mo binaire

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();
        Schema::assurer($pdo);

        $role = (string)($user['role'] ?? '');
        $action = $parts[1] ?? '';

        if ($method === 'GET' && $action === '') {
            self::lister($pdo, $user);
        }
        if ($method === 'GET' && $action === 'statistiques') {
            self::statistiques($pdo, $user);
        }
        if ($method === 'POST' && $action === '') {
            if (!in_array($role, ['admin', 'enseignant'], true)) {
                Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
            }
            self::creer($pdo, $body, $user);
        }
        if (ctype_digit($action)) {
            $id = (int)$action;
            $sub = $parts[2] ?? '';
            if ($method === 'PUT' && $sub === '') {
                if (!in_array($role, ['admin', 'enseignant'], true)) {
                    Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
                }
                self::modifier($pdo, $id, $body, $user);
            }
            if ($method === 'DELETE' && $sub === '') {
                if (!in_array($role, ['admin', 'enseignant'], true)) {
                    Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
                }
                self::supprimer($pdo, $id, $user);
            }
            if ($method === 'PUT' && $sub === 'justifier') {
                if ($role !== 'etudiant') Response::json(["erreur" => "Réservé aux étudiants"], 403);
                self::justifier($pdo, $id, $body, $user);
            }
            if ($method === 'PUT' && $sub === 'statuer') {
                if ($role !== 'admin') Response::json(["erreur" => "Réservé à l'administrateur"], 403);
                self::statuer($pdo, $id, $body, $user);
            }
            if ($method === 'GET' && $sub === 'justificatif') {
                self::telechargerJustificatif($pdo, $id, $user);
            }
        }

        Response::json(["erreur" => "Route introuvable"], 404);
    }

    private static function formater(array $r): array {
        return [
            'id' => (int)$r['id'],
            'id_etudiant' => (int)$r['id_etudiant'],
            'etudiant_nom' => trim(($r['etu_prenom'] ?? '') . ' ' . ($r['etu_nom'] ?? '')),
            'classe' => $r['etu_classe'] ?? '',
            'id_matiere' => (int)$r['id_matiere'],
            'matiere' => $r['mat_intitule'] ?? '',
            'id_enseignant' => $r['id_enseignant'] !== null ? (int)$r['id_enseignant'] : null,
            'enseignant_nom' => trim(($r['ens_prenom'] ?? '') . ' ' . ($r['ens_nom'] ?? '')) ?: null,
            'date_seance' => $r['date_seance'],
            'seance' => $r['seance'],
            'duree_heures' => (float)$r['duree_heures'],
            'type_seance' => $r['type_seance'],
            'motif' => $r['motif'],
            'statut_justificatif' => $r['statut_justificatif'],
            'justification_texte' => $r['justification_texte'],
            'justificatif_nom' => $r['justificatif_nom'],
            'a_justificatif' => !empty($r['justificatif_nom']) && !empty($r['justificatif_contenu']),
            'justifie_le' => $r['justifie_le'],
            'decision_admin_note' => $r['decision_admin_note'],
            'valide_le' => $r['valide_le'],
            'created_at' => $r['created_at'],
        ];
    }

    private static function lister(PDO $pdo, array $user): void {
        $role = (string)$user['role'];
        $where = [];
        $params = [];

        if ($role === 'etudiant') {
            $where[] = "a.id_etudiant = ?";
            $params[] = (int)$user['sub'];
        } elseif ($role === 'enseignant') {
            $mats = Enseignant::matieres($pdo, (int)$user['sub']);
            if (!$mats) Response::json([], 200);
            $idsMat = array_values(array_unique(array_column($mats, 'id')));
            $placeholders = implode(',', array_fill(0, count($idsMat), '?'));
            $where[] = "a.id_matiere IN ($placeholders)";
            $params = array_merge($params, $idsMat);
        } elseif ($role !== 'admin') {
            Response::json(["erreur" => "Accès refusé pour votre rôle"], 403);
        }

        // Filtres dynamiques
        if (!empty($_GET['id_etudiant']) && ctype_digit((string)$_GET['id_etudiant'])) {
            $where[] = "a.id_etudiant = ?";
            $params[] = (int)$_GET['id_etudiant'];
        }
        if (!empty($_GET['classe'])) {
            if (!Validator::classe($_GET['classe'])) Response::erreur("Classe invalide", 400, 'classe');
            $where[] = "e.classe = ?";
            $params[] = $_GET['classe'];
        }
        if (!empty($_GET['id_matiere']) && ctype_digit((string)$_GET['id_matiere'])) {
            $where[] = "a.id_matiere = ?";
            $params[] = (int)$_GET['id_matiere'];
        }
        if (!empty($_GET['id_enseignant']) && ctype_digit((string)$_GET['id_enseignant'])) {
            $where[] = "a.id_enseignant = ?";
            $params[] = (int)$_GET['id_enseignant'];
        }
        if (!empty($_GET['statut']) && in_array($_GET['statut'], self::STATUTS_JUSTIF, true)) {
            $where[] = "a.statut_justificatif = ?";
            $params[] = $_GET['statut'];
        }
        if (!empty($_GET['date_debut'])) {
            $where[] = "a.date_seance >= ?";
            $params[] = (string)$_GET['date_debut'];
        }
        if (!empty($_GET['date_fin'])) {
            $where[] = "a.date_seance <= ?";
            $params[] = (string)$_GET['date_fin'];
        }

        $sql = "SELECT a.*, e.nom AS etu_nom, e.prenom AS etu_prenom, e.classe AS etu_classe,
                       m.intitule AS mat_intitule, p.nom AS ens_nom, p.prenom AS ens_prenom
                FROM absences a
                JOIN etudiants e ON e.id = a.id_etudiant
                JOIN matieres m ON m.id = a.id_matiere
                LEFT JOIN personnel p ON p.id = a.id_enseignant"
             . ($where ? " WHERE " . implode(" AND ", $where) : "")
             . " ORDER BY a.date_seance DESC, a.id DESC";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        Response::json(array_map([self::class, 'formater'], $st->fetchAll()), 200);
    }

    private static function validerChampsAbsence(array $b): array {
        foreach (['id_etudiant', 'id_matiere', 'date_seance'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!ctype_digit((string)$b['id_etudiant'])) Response::erreur("Étudiant invalide", 400, 'id_etudiant');
        if (!ctype_digit((string)$b['id_matiere'])) Response::erreur("Matière invalide", 400, 'id_matiere');

        $date = trim((string)$b['date_seance']);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            Response::erreur("Date invalide (format YYYY-MM-DD attendu)", 400, 'date_seance');
        }
        $duree = isset($b['duree_heures']) && $b['duree_heures'] !== '' ? (float)$b['duree_heures'] : 1.5;
        if ($duree <= 0 || $duree > 12) {
            Response::erreur("La durée doit être comprise entre 0.5 et 12 heures", 400, 'duree_heures');
        }
        $type = trim((string)($b['type_seance'] ?? 'Cours'));
        if (!in_array($type, self::TYPES_SEANCE, true)) {
            Response::erreur("Type de séance invalide (Cours, TD, TP ou Examen)", 400, 'type_seance');
        }
        $seance = Validator::couper(trim((string)($b['seance'] ?? 'Séance 1')) ?: 'Séance 1', 60);
        $motif = isset($b['motif']) && trim((string)$b['motif']) !== '' ? Validator::couper(trim((string)$b['motif']), 300) : null;

        return [(int)$b['id_etudiant'], (int)$b['id_matiere'], $date, $seance, round($duree, 2), $type, $motif];
    }

    private static function verifierCoherencePedagogique(PDO $pdo, int $idEtu, int $idMat, array $user): array {
        $st = $pdo->prepare("SELECT id, nom, prenom, classe FROM etudiants WHERE id = ?");
        $st->execute([$idEtu]);
        $etu = $st->fetch();
        if (!$etu) Response::erreur("Étudiant introuvable", 404, 'id_etudiant');

        $st = $pdo->prepare("SELECT id, intitule, niveau FROM matieres WHERE id = ?");
        $st->execute([$idMat]);
        $mat = $st->fetch();
        if (!$mat) Response::erreur("Matière introuvable", 404, 'id_matiere');

        if ($mat['niveau'] !== $etu['classe']) {
            Response::erreur("Cette matière n'appartient pas au niveau de cet étudiant ({$etu['classe']})", 400, 'id_matiere');
        }
        if ($user['role'] === 'enseignant' && !Enseignant::enseigneMatiere($pdo, (int)$user['sub'], $idMat)) {
            Response::json(["erreur" => "Vous ne pouvez enregistrer des absences que pour vos matières affectées"], 403);
        }
        return [$etu, $mat];
    }

    private static function creer(PDO $pdo, array $b, array $user): void {
        [$idEtu, $idMat, $date, $seance, $duree, $type, $motif] = self::validerChampsAbsence($b);
        [$etu, $mat] = self::verifierCoherencePedagogique($pdo, $idEtu, $idMat, $user);

        $idEns = $user['role'] === 'enseignant' ? (int)$user['sub'] : (!empty($b['id_enseignant']) && ctype_digit((string)$b['id_enseignant']) ? (int)$b['id_enseignant'] : null);
        if ($idEns === null) {
            $stEns = $pdo->prepare("SELECT id_enseignant FROM affectations_enseignants WHERE id_matiere = ? AND actif = 1 LIMIT 1");
            $stEns->execute([$idMat]);
            $found = $stEns->fetchColumn();
            $idEns = $found ? (int)$found : null;
        }

        $st = $pdo->prepare(
            "INSERT INTO absences (id_etudiant, id_matiere, id_enseignant, date_seance, seance, duree_heures, type_seance, motif)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $st->execute([$idEtu, $idMat, $idEns, $date, $seance, $duree, $type, $motif]);
        $id = (int)$pdo->lastInsertId();

        Notifier::envoyer(
            $pdo,
            'etudiant',
            $idEtu,
            "Absence enregistrée en {$mat['intitule']} le {$date} ({$duree}h - {$type}).",
            'absence'
        );
        Audit::log($pdo, $user, 'ABSENCE_ENREGISTREE', 'absence', $id,
            "{$etu['prenom']} {$etu['nom']} · {$mat['intitule']} · {$date}");

        $row = self::chargerUne($pdo, $id);
        Response::json(self::formater($row), 201);
    }

    private static function chargerUne(PDO $pdo, int $id): ?array {
        $st = $pdo->prepare(
            "SELECT a.*, e.nom AS etu_nom, e.prenom AS etu_prenom, e.classe AS etu_classe,
                    m.intitule AS mat_intitule, p.nom AS ens_nom, p.prenom AS ens_prenom
             FROM absences a
             JOIN etudiants e ON e.id = a.id_etudiant
             JOIN matieres m ON m.id = a.id_matiere
             LEFT JOIN personnel p ON p.id = a.id_enseignant
             WHERE a.id = ?"
        );
        $st->execute([$id]);
        $r = $st->fetch();
        return $r ?: null;
    }

    private static function modifier(PDO $pdo, int $id, array $b, array $user): void {
        $ex = self::chargerUne($pdo, $id);
        if (!$ex) Response::json(["erreur" => "Absence introuvable"], 404);
        if ($user['role'] === 'enseignant' && !Enseignant::enseigneMatiere($pdo, (int)$user['sub'], (int)$ex['id_matiere'])) {
            Response::json(["erreur" => "Accès refusé à cette absence"], 403);
        }

        [$idEtu, $idMat, $date, $seance, $duree, $type, $motif] = self::validerChampsAbsence($b);
        self::verifierCoherencePedagogique($pdo, $idEtu, $idMat, $user);

        $pdo->prepare(
            "UPDATE absences
             SET id_etudiant = ?, id_matiere = ?, date_seance = ?, seance = ?, duree_heures = ?, type_seance = ?, motif = ?, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        )->execute([$idEtu, $idMat, $date, $seance, $duree, $type, $motif, $id]);

        Audit::log($pdo, $user, 'ABSENCE_MODIFIEE', 'absence', $id, "{$date} · {$duree}h");
        Response::json(self::formater(self::chargerUne($pdo, $id)), 200);
    }

    private static function supprimer(PDO $pdo, int $id, array $user): void {
        $ex = self::chargerUne($pdo, $id);
        if (!$ex) Response::json(["erreur" => "Absence introuvable"], 404);
        if ($user['role'] === 'enseignant' && !Enseignant::enseigneMatiere($pdo, (int)$user['sub'], (int)$ex['id_matiere'])) {
            Response::json(["erreur" => "Accès refusé à cette absence"], 403);
        }
        $pdo->prepare("DELETE FROM absences WHERE id = ?")->execute([$id]);
        Audit::log($pdo, $user, 'ABSENCE_SUPPRIMEE', 'absence', $id, "{$ex['etu_prenom']} {$ex['etu_nom']} · {$ex['date_seance']}");
        Response::json(null, 204);
    }

    private static function justifier(PDO $pdo, int $id, array $b, array $user): void {
        $ex = self::chargerUne($pdo, $id);
        if (!$ex) Response::json(["erreur" => "Absence introuvable"], 404);
        if ((int)$ex['id_etudiant'] !== (int)$user['sub']) {
            Response::json(["erreur" => "Vous ne pouvez justifier que vos propres absences"], 403);
        }
        if ($ex['statut_justificatif'] === 'validee') {
            Response::erreur("Cette absence est déjà validée", 400);
        }

        if ($err = Validator::required($b, ['justification_texte'])) {
            Response::erreur($err, 400, 'justification_texte');
        }
        $texte = Validator::couper(trim((string)$b['justification_texte']), 1000);

        $nomDoc = null;
        $mimeDoc = null;
        $contenuDoc = null;
        if (!empty($b['justificatif_contenu'])) {
            $brut = trim((string)$b['justificatif_contenu']);
            if (strlen($brut) > self::TAILLE_MAX_B64) {
                Response::erreur("Le justificatif dépasse la taille maximale autorisée (1.5 Mo)", 400, 'justificatif_contenu');
            }
            if (preg_match('#^data:([^;]+);base64,(.+)$#s', $brut, $m)) {
                $mimeDoc = strtolower(trim($m[1]));
                $contenuDoc = $m[2];
            } else {
                $mimeDoc = strtolower(trim((string)($b['justificatif_mime'] ?? 'application/pdf')));
                $contenuDoc = $brut;
            }
            if (!in_array($mimeDoc, self::MIMES_AUTORISES, true)) {
                Response::erreur("Format de justificatif non supporté (PDF, PNG, JPG ou WEBP uniquement)", 400, 'justificatif_contenu');
            }
            if (base64_decode($contenuDoc, true) === false) {
                Response::erreur("Contenu de justificatif invalide", 400, 'justificatif_contenu');
            }
            $nomDoc = Validator::couper(preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($b['justificatif_nom'] ?? 'justificatif')), 120);
        }

        $pdo->prepare(
            "UPDATE absences
             SET statut_justificatif = 'en_attente', justification_texte = ?,
                 justificatif_nom = COALESCE(?, justificatif_nom),
                 justificatif_mime = COALESCE(?, justificatif_mime),
                 justificatif_contenu = COALESCE(?, justificatif_contenu),
                 justifie_le = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        )->execute([$texte, $nomDoc, $mimeDoc, $contenuDoc, $id]);

        Notifier::auxAdmins(
            $pdo,
            "Justificatif déposé par {$ex['etu_prenom']} {$ex['etu_nom']} ({$ex['mat_intitule']} - {$ex['date_seance']}).",
            'justificatif'
        );
        Response::json(self::formater(self::chargerUne($pdo, $id)), 200);
    }

    private static function statuer(PDO $pdo, int $id, array $b, array $user): void {
        $ex = self::chargerUne($pdo, $id);
        if (!$ex) Response::json(["erreur" => "Absence introuvable"], 404);
        $statut = trim((string)($b['statut'] ?? ''));
        if (!in_array($statut, ['validee', 'refusee'], true)) {
            Response::erreur("Décision invalide (validee ou refusee)", 400, 'statut');
        }
        $note = isset($b['decision_admin_note']) && trim((string)$b['decision_admin_note']) !== ''
            ? Validator::couper(trim((string)$b['decision_admin_note']), 300)
            : null;

        $pdo->prepare(
            "UPDATE absences
             SET statut_justificatif = ?, decision_admin_note = ?, valide_par = ?, valide_le = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP
             WHERE id = ?"
        )->execute([$statut, $note, (int)$user['sub'], $id]);

        $libelle = $statut === 'validee' ? 'validé' : 'refusé';
        Notifier::envoyer(
            $pdo,
            'etudiant',
            (int)$ex['id_etudiant'],
            "Votre justificatif d'absence du {$ex['date_seance']} ({$ex['mat_intitule']}) a été {$libelle}.",
            'justificatif'
        );
        Audit::log($pdo, $user, $statut === 'validee' ? 'JUSTIFICATIF_VALIDE' : 'JUSTIFICATIF_REFUSE',
            'absence', $id, "{$ex['etu_prenom']} {$ex['etu_nom']} · {$ex['date_seance']}");

        Response::json(self::formater(self::chargerUne($pdo, $id)), 200);
    }

    private static function telechargerJustificatif(PDO $pdo, int $id, array $user): void {
        $ex = self::chargerUne($pdo, $id);
        if (!$ex) Response::json(["erreur" => "Absence introuvable"], 404);
        $role = (string)$user['role'];
        if ($role === 'etudiant' && (int)$ex['id_etudiant'] !== (int)$user['sub']) {
            Response::json(["erreur" => "Accès refusé"], 403);
        }
        if ($role === 'enseignant' && !Enseignant::enseigneMatiere($pdo, (int)$user['sub'], (int)$ex['id_matiere'])) {
            Response::json(["erreur" => "Accès refusé"], 403);
        }
        if (empty($ex['justificatif_contenu'])) {
            Response::json(["erreur" => "Aucun document justificatif joint"], 404);
        }
        Response::json([
            'filename' => $ex['justificatif_nom'] ?: 'justificatif',
            'mime' => $ex['justificatif_mime'] ?: 'application/octet-stream',
            'base64' => $ex['justificatif_contenu'],
        ], 200);
    }

    private static function statistiques(PDO $pdo, array $user): void {
        $role = (string)$user['role'];
        $where = '';
        $params = [];
        if ($role === 'etudiant') {
            $where = 'WHERE a.id_etudiant = ?';
            $params = [(int)$user['sub']];
        } elseif ($role === 'enseignant') {
            $mats = Enseignant::matieres($pdo, (int)$user['sub']);
            if (!$mats) {
                Response::json([
                    'total' => 0, 'total_heures' => 0, 'en_attente' => 0,
                    'validees' => 0, 'refusees' => 0, 'non_justifiees' => 0,
                    'par_classe' => [], 'par_matiere' => [], 'etudiants_risque' => [],
                ], 200);
            }
            $idsMat = array_values(array_unique(array_column($mats, 'id')));
            $where = 'WHERE a.id_matiere IN (' . implode(',', array_fill(0, count($idsMat), '?')) . ')';
            $params = $idsMat;
        }

        $st = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(a.duree_heures), 0) AS total_heures,
                    SUM(CASE WHEN a.statut_justificatif = 'en_attente' THEN 1 ELSE 0 END) AS en_attente,
                    SUM(CASE WHEN a.statut_justificatif = 'validee' THEN 1 ELSE 0 END) AS validees,
                    SUM(CASE WHEN a.statut_justificatif = 'refusee' THEN 1 ELSE 0 END) AS refusees,
                    SUM(CASE WHEN a.statut_justificatif = 'non_justifiee' THEN 1 ELSE 0 END) AS non_justifiees
             FROM absences a $where"
        );
        $st->execute($params);
        $glob = $st->fetch() ?: [];

        $stC = $pdo->prepare(
            "SELECT e.classe, COUNT(*) AS nb_absences, COALESCE(SUM(a.duree_heures), 0) AS heures
             FROM absences a JOIN etudiants e ON e.id = a.id_etudiant
             $where GROUP BY e.classe ORDER BY e.classe"
        );
        $stC->execute($params);

        $stM = $pdo->prepare(
            "SELECT m.id, m.intitule, m.niveau, COUNT(*) AS nb_absences, COALESCE(SUM(a.duree_heures), 0) AS heures
             FROM absences a JOIN matieres m ON m.id = a.id_matiere
             $where GROUP BY m.id, m.intitule, m.niveau ORDER BY nb_absences DESC, m.intitule"
        );
        $stM->execute($params);

        $stE = $pdo->prepare(
            "SELECT e.id, e.nom, e.prenom, e.classe,
                    COUNT(*) AS nb_absences,
                    COALESCE(SUM(a.duree_heures), 0) AS heures,
                    SUM(CASE WHEN a.statut_justificatif IN ('non_justifiee', 'refusee') THEN 1 ELSE 0 END) AS non_justifiees
             FROM absences a JOIN etudiants e ON e.id = a.id_etudiant
             $where
             GROUP BY e.id, e.nom, e.prenom, e.classe
             ORDER BY nb_absences DESC, heures DESC
             LIMIT 10"
        );
        $stE->execute($params);

        Response::json([
            'total' => (int)($glob['total'] ?? 0),
            'total_heures' => round((float)($glob['total_heures'] ?? 0), 2),
            'en_attente' => (int)($glob['en_attente'] ?? 0),
            'validees' => (int)($glob['validees'] ?? 0),
            'refusees' => (int)($glob['refusees'] ?? 0),
            'non_justifiees' => (int)($glob['non_justifiees'] ?? 0),
            'par_classe' => array_map(fn($r) => [
                'classe' => $r['classe'],
                'nb_absences' => (int)$r['nb_absences'],
                'heures' => round((float)$r['heures'], 2),
            ], $stC->fetchAll()),
            'par_matiere' => array_map(fn($r) => [
                'id_matiere' => (int)$r['id'],
                'matiere' => $r['intitule'],
                'niveau' => $r['niveau'],
                'nb_absences' => (int)$r['nb_absences'],
                'heures' => round((float)$r['heures'], 2),
            ], $stM->fetchAll()),
            'etudiants_risque' => array_map(fn($r) => [
                'id' => (int)$r['id'],
                'nom_complet' => trim($r['prenom'] . ' ' . $r['nom']),
                'classe' => $r['classe'],
                'nb_absences' => (int)$r['nb_absences'],
                'heures' => round((float)$r['heures'], 2),
                'non_justifiees' => (int)$r['non_justifiees'],
            ], $stE->fetchAll()),
        ], 200);
    }
}
