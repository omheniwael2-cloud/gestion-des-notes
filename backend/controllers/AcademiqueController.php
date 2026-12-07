<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';
require_once __DIR__ . '/../core/Enseignant.php';

// Gestion académique : années universitaires, groupes, inscriptions, affectations enseignants, activation de matières.
class AcademiqueController {
    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();
        Schema::assurer($pdo);

        $role = (string)($user['role'] ?? '');
        $res = $parts[1] ?? '';
        $idBrut = $parts[2] ?? null;
        $sub = $parts[3] ?? '';

        // Lecture autorisée pour les rôles authentifiés selon le périmètre ; mutations réservées à l'admin
        if ($res === 'annees') {
            if ($method === 'GET') self::listerAnnees($pdo);
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé"], 403);
            if ($method === 'POST') self::creerAnnee($pdo, $body, $user);
            if ($method === 'PUT' && ctype_digit((string)$idBrut) && $sub === 'courante') {
                self::activerAnneeCourante($pdo, (int)$idBrut, $user);
            }
            if ($method === 'PUT' && ctype_digit((string)$idBrut)) {
                self::modifierAnnee($pdo, (int)$idBrut, $body, $user);
            }
        }

        if ($res === 'groupes') {
            if ($method === 'GET') self::listerGroupes($pdo);
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé"], 403);
            if ($method === 'POST') self::creerGroupe($pdo, $body, $user);
            if ($method === 'PUT' && ctype_digit((string)$idBrut)) self::modifierGroupe($pdo, (int)$idBrut, $body, $user);
        }

        if ($res === 'inscriptions') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé"], 403);
            if ($method === 'GET') self::listerInscriptions($pdo);
            if ($method === 'POST') self::enregistrerInscription($pdo, $body, $user);
        }

        if ($res === 'affectations') {
            if ($method === 'GET' && $role === 'enseignant') {
                Response::json(Enseignant::matieres($pdo, (int)$user['sub']), 200);
            }
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé"], 403);
            if ($method === 'GET') self::listerAffectations($pdo);
            if ($method === 'POST') self::creerAffectation($pdo, $body, $user);
            if ($method === 'PUT' && ctype_digit((string)$idBrut) && $sub === 'basculer') {
                self::basculerAffectation($pdo, (int)$idBrut, $user);
            }
            if ($method === 'DELETE' && ctype_digit((string)$idBrut)) {
                self::supprimerAffectation($pdo, (int)$idBrut, $user);
            }
        }

        if ($res === 'matieres' && ctype_digit((string)$idBrut) && $sub === 'basculer' && $method === 'PUT') {
            if ($role !== 'admin') Response::json(["erreur" => "Accès refusé"], 403);
            self::basculerMatiere($pdo, (int)$idBrut, $user);
        }

        Response::json(["erreur" => "Route introuvable"], 404);
    }

    private static function listerAnnees(PDO $pdo): void {
        $rows = $pdo->query("SELECT id, libelle, date_debut, date_fin, est_courante, actif FROM annees_universitaires ORDER BY est_courante DESC, id DESC")->fetchAll();
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'libelle' => $r['libelle'],
            'date_debut' => $r['date_debut'],
            'date_fin' => $r['date_fin'],
            'est_courante' => (bool)$r['est_courante'],
            'actif' => (bool)$r['actif'],
        ], $rows), 200);
    }

    private static function creerAnnee(PDO $pdo, array $b, array $user): void {
        if ($err = Validator::required($b, ['libelle'])) Response::erreur($err, 400, 'libelle');
        $lib = trim((string)$b['libelle']);
        if (!preg_match('/^\d{4}-\d{4}$/', $lib)) {
            Response::erreur("Format attendu : YYYY-YYYY (ex. 2026-2027)", 400, 'libelle');
        }
        $st = $pdo->prepare("SELECT 1 FROM annees_universitaires WHERE libelle = ?");
        $st->execute([$lib]);
        if ($st->fetch()) Response::erreur("Cette année universitaire existe déjà", 409, 'libelle');

        $courante = !empty($b['est_courante']) && (string)$b['est_courante'] !== 'false' && (string)$b['est_courante'] !== '0';
        if ($courante) {
            $pdo->exec("UPDATE annees_universitaires SET est_courante = 0");
        }
        $st = $pdo->prepare("INSERT INTO annees_universitaires (libelle, date_debut, date_fin, est_courante, actif) VALUES (?, ?, ?, ?, 1)");
        $st->execute([$lib, $b['date_debut'] ?? null, $b['date_fin'] ?? null, $courante ? 1 : 0]);
        $id = (int)$pdo->lastInsertId();
        Audit::log($pdo, $user, 'ANNEE_CREEE', 'annee', $id, $lib);
        Response::json(['id' => $id, 'libelle' => $lib, 'date_debut' => $b['date_debut'] ?? null, 'date_fin' => $b['date_fin'] ?? null, 'est_courante' => $courante, 'actif' => true], 201);
    }

    private static function modifierAnnee(PDO $pdo, int $id, array $b, array $user): void {
        $st = $pdo->prepare("SELECT * FROM annees_universitaires WHERE id = ?");
        $st->execute([$id]);
        $ex = $st->fetch();
        if (!$ex) Response::json(["erreur" => "Année introuvable"], 404);
        $lib = trim((string)($b['libelle'] ?? $ex['libelle']));
        if (!preg_match('/^\d{4}-\d{4}$/', $lib)) Response::erreur("Format YYYY-YYYY attendu", 400, 'libelle');
        $actif = isset($b['actif']) ? ((string)$b['actif'] === '1' || $b['actif'] === true || $b['actif'] === 'true' ? 1 : 0) : (int)$ex['actif'];

        $pdo->prepare("UPDATE annees_universitaires SET libelle = ?, date_debut = ?, date_fin = ?, actif = ? WHERE id = ?")
            ->execute([$lib, $b['date_debut'] ?? $ex['date_debut'], $b['date_fin'] ?? $ex['date_fin'], $actif, $id]);
        Audit::log($pdo, $user, 'ANNEE_MODIFIEE', 'annee', $id, $lib);
        Response::json(['id' => $id, 'libelle' => $lib, 'date_debut' => $b['date_debut'] ?? $ex['date_debut'], 'date_fin' => $b['date_fin'] ?? $ex['date_fin'], 'est_courante' => (bool)$ex['est_courante'], 'actif' => (bool)$actif], 200);
    }

    private static function activerAnneeCourante(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("SELECT libelle FROM annees_universitaires WHERE id = ?");
        $st->execute([$id]);
        $lib = $st->fetchColumn();
        if (!$lib) Response::json(["erreur" => "Année introuvable"], 404);
        $pdo->exec("UPDATE annees_universitaires SET est_courante = 0");
        $pdo->prepare("UPDATE annees_universitaires SET est_courante = 1, actif = 1 WHERE id = ?")->execute([$id]);
        Audit::log($pdo, $user, 'ANNEE_COURANTE_DEFINIE', 'annee', $id, (string)$lib);
        self::listerAnnees($pdo);
    }

    private static function listerGroupes(PDO $pdo): void {
        $sql = "SELECT g.*, a.libelle AS annee_libelle,
                       (SELECT COUNT(*) FROM etudiants e WHERE e.groupe_id = g.id) AS nb_etudiants
                FROM groupes g
                LEFT JOIN annees_universitaires a ON a.id = g.annee_id
                ORDER BY g.niveau, g.nom";
        $rows = $pdo->query($sql)->fetchAll();
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'nom' => $r['nom'],
            'niveau' => $r['niveau'],
            'annee_id' => $r['annee_id'] !== null ? (int)$r['annee_id'] : null,
            'annee_libelle' => $r['annee_libelle'],
            'nb_etudiants' => (int)$r['nb_etudiants'],
            'actif' => (bool)$r['actif'],
        ], $rows), 200);
    }

    private static function creerGroupe(PDO $pdo, array $b, array $user): void {
        foreach (['nom', 'niveau'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!Validator::classe($b['niveau'])) Response::erreur("Niveau invalide (1SI, 2SI ou 3SI)", 400, 'niveau');
        $nom = Validator::couper(trim((string)$b['nom']), 50);
        $anneeId = !empty($b['annee_id']) && ctype_digit((string)$b['annee_id']) ? (int)$b['annee_id'] : null;

        try {
            $st = $pdo->prepare("INSERT INTO groupes (nom, niveau, annee_id, actif) VALUES (?, ?, ?, 1)");
            $st->execute([$nom, $b['niveau'], $anneeId]);
            $id = (int)$pdo->lastInsertId();
            Audit::log($pdo, $user, 'GROUPE_CREE', 'groupe', $id, "{$b['niveau']} - {$nom}");
            Response::json(['id' => $id, 'nom' => $nom, 'niveau' => $b['niveau'], 'annee_id' => $anneeId, 'nb_etudiants' => 0, 'actif' => true], 201);
        } catch (PDOException $e) {
            if (Database::estViolationUnicite($e)) Response::erreur("Ce groupe existe déjà pour ce niveau", 409, 'nom');
            throw $e;
        }
    }

    private static function modifierGroupe(PDO $pdo, int $id, array $b, array $user): void {
        $st = $pdo->prepare("SELECT * FROM groupes WHERE id = ?");
        $st->execute([$id]);
        $ex = $st->fetch();
        if (!$ex) Response::json(["erreur" => "Groupe introuvable"], 404);
        $nom = Validator::couper(trim((string)($b['nom'] ?? $ex['nom'])), 50);
        $niveau = (string)($b['niveau'] ?? $ex['niveau']);
        if (!Validator::classe($niveau)) Response::erreur("Niveau invalide", 400, 'niveau');
        $actif = isset($b['actif']) ? ((string)$b['actif'] === '1' || $b['actif'] === true || $b['actif'] === 'true' ? 1 : 0) : (int)$ex['actif'];

        try {
            $pdo->prepare("UPDATE groupes SET nom = ?, niveau = ?, actif = ? WHERE id = ?")->execute([$nom, $niveau, $actif, $id]);
            Audit::log($pdo, $user, 'GROUPE_MODIFIE', 'groupe', $id, "{$niveau} - {$nom}");
            Response::json(['id' => $id, 'nom' => $nom, 'niveau' => $niveau, 'actif' => (bool)$actif], 200);
        } catch (PDOException $e) {
            if (Database::estViolationUnicite($e)) Response::erreur("Ce groupe existe déjà pour ce niveau", 409, 'nom');
            throw $e;
        }
    }

    private static function listerInscriptions(PDO $pdo): void {
        $where = [];
        $params = [];
        if (!empty($_GET['annee_id']) && ctype_digit((string)$_GET['annee_id'])) {
            $where[] = "ia.annee_id = ?";
            $params[] = (int)$_GET['annee_id'];
        }
        if (!empty($_GET['classe'])) {
            if (!Validator::classe($_GET['classe'])) Response::erreur("Classe invalide", 400, 'classe');
            $where[] = "ia.classe = ?";
            $params[] = $_GET['classe'];
        }

        $sql = "SELECT ia.*, e.nom, e.prenom, e.email, e.matricule, a.libelle AS annee_libelle, g.nom AS groupe_nom
                FROM inscriptions_academiques ia
                JOIN etudiants e ON e.id = ia.id_etudiant
                JOIN annees_universitaires a ON a.id = ia.annee_id
                LEFT JOIN groupes g ON g.id = ia.groupe_id"
             . ($where ? " WHERE " . implode(" AND ", $where) : "")
             . " ORDER BY a.id DESC, ia.classe, e.nom, e.prenom";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'id_etudiant' => (int)$r['id_etudiant'],
            'etudiant_nom' => trim($r['prenom'] . ' ' . $r['nom']),
            'email' => $r['email'],
            'matricule' => $r['matricule'] ?: ('ETU-' . str_pad((string)$r['id_etudiant'], 4, '0', STR_PAD_LEFT)),
            'annee_id' => (int)$r['annee_id'],
            'annee_libelle' => $r['annee_libelle'],
            'classe' => $r['classe'],
            'groupe_id' => $r['groupe_id'] !== null ? (int)$r['groupe_id'] : null,
            'groupe_nom' => $r['groupe_nom'],
            'statut' => $r['statut'],
        ], $st->fetchAll()), 200);
    }

    private static function enregistrerInscription(PDO $pdo, array $b, array $user): void {
        foreach (['id_etudiant', 'annee_id', 'classe'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!ctype_digit((string)$b['id_etudiant'])) Response::erreur("Étudiant invalide", 400, 'id_etudiant');
        if (!ctype_digit((string)$b['annee_id'])) Response::erreur("Année invalide", 400, 'annee_id');
        if (!Validator::classe($b['classe'])) Response::erreur("Classe invalide", 400, 'classe');

        $idEtu = (int)$b['id_etudiant'];
        $anneeId = (int)$b['annee_id'];
        $classe = (string)$b['classe'];
        $groupeId = !empty($b['groupe_id']) && ctype_digit((string)$b['groupe_id']) ? (int)$b['groupe_id'] : null;
        $statut = in_array((string)($b['statut'] ?? 'inscrit'), ['inscrit', 'suspendu', 'diplome'], true)
            ? (string)($b['statut'] ?? 'inscrit')
            : 'inscrit';

        if ($groupeId !== null) {
            $stG = $pdo->prepare("SELECT niveau FROM groupes WHERE id = ?");
            $stG->execute([$groupeId]);
            $nivG = $stG->fetchColumn();
            if (!$nivG) Response::erreur("Groupe introuvable", 404, 'groupe_id');
            if ($nivG !== $classe) Response::erreur("Ce groupe appartient au niveau {$nivG} et non {$classe}", 400, 'groupe_id');
        }

        $st = $pdo->prepare("SELECT id FROM inscriptions_academiques WHERE id_etudiant = ? AND annee_id = ?");
        $st->execute([$idEtu, $anneeId]);
        $exId = $st->fetchColumn();

        if ($exId) {
            $pdo->prepare("UPDATE inscriptions_academiques SET classe = ?, groupe_id = ?, statut = ? WHERE id = ?")
                ->execute([$classe, $groupeId, $statut, (int)$exId]);
            $id = (int)$exId;
        } else {
            $pdo->prepare("INSERT INTO inscriptions_academiques (id_etudiant, annee_id, classe, groupe_id, statut) VALUES (?, ?, ?, ?, ?)")
                ->execute([$idEtu, $anneeId, $classe, $groupeId, $statut]);
            $id = (int)$pdo->lastInsertId();
        }

        // Si l'année est l'année courante, synchronise etudiants.classe et groupe_id
        $estCourante = (bool)$pdo->query("SELECT est_courante FROM annees_universitaires WHERE id = " . (int)$anneeId)->fetchColumn();
        if ($estCourante) {
            $matricule = isset($b['matricule']) && trim((string)$b['matricule']) !== '' ? Validator::couper(trim((string)$b['matricule']), 40) : null;
            if ($matricule !== null) {
                $pdo->prepare("UPDATE etudiants SET classe = ?, groupe_id = ?, matricule = ? WHERE id = ?")->execute([$classe, $groupeId, $matricule, $idEtu]);
            } else {
                $pdo->prepare("UPDATE etudiants SET classe = ?, groupe_id = ? WHERE id = ?")->execute([$classe, $groupeId, $idEtu]);
            }
        }

        Audit::log($pdo, $user, 'INSCRIPTION_MISE_A_JOUR', 'inscription', $id, "Étudiant #{$idEtu} · {$classe} · {$statut}");
        Response::json(['id' => $id, 'id_etudiant' => $idEtu, 'annee_id' => $anneeId, 'classe' => $classe, 'groupe_id' => $groupeId, 'statut' => $statut], 200);
    }

    private static function listerAffectations(PDO $pdo): void {
        $sql = "SELECT ae.*, p.nom AS ens_nom, p.prenom AS ens_prenom, p.email AS ens_email,
                       m.intitule AS mat_intitule, m.semestre, m.coefficient, m.niveau,
                       g.nom AS groupe_nom, a.libelle AS annee_libelle
                FROM affectations_enseignants ae
                JOIN personnel p ON p.id = ae.id_enseignant
                JOIN matieres m ON m.id = ae.id_matiere
                LEFT JOIN groupes g ON g.id = ae.groupe_id
                LEFT JOIN annees_universitaires a ON a.id = ae.annee_id
                ORDER BY ae.classe, m.semestre, p.nom, m.intitule";
        $rows = $pdo->query($sql)->fetchAll();
        Response::json(array_map(fn($r) => [
            'id' => (int)$r['id'],
            'id_enseignant' => (int)$r['id_enseignant'],
            'enseignant_nom' => trim($r['ens_prenom'] . ' ' . $r['ens_nom']),
            'id_matiere' => (int)$r['id_matiere'],
            'matiere' => $r['mat_intitule'],
            'semestre' => (int)$r['semestre'],
            'coefficient' => (float)$r['coefficient'],
            'classe' => $r['classe'],
            'groupe_id' => $r['groupe_id'] !== null ? (int)$r['groupe_id'] : null,
            'groupe_nom' => $r['groupe_nom'],
            'annee_id' => $r['annee_id'] !== null ? (int)$r['annee_id'] : null,
            'annee_libelle' => $r['annee_libelle'],
            'actif' => (bool)$r['actif'],
        ], $rows), 200);
    }

    private static function creerAffectation(PDO $pdo, array $b, array $user): void {
        foreach (['id_enseignant', 'id_matiere'] as $f) {
            if ($err = Validator::required($b, [$f])) Response::erreur($err, 400, $f);
        }
        if (!ctype_digit((string)$b['id_enseignant'])) Response::erreur("Enseignant invalide", 400, 'id_enseignant');
        if (!ctype_digit((string)$b['id_matiere'])) Response::erreur("Matière invalide", 400, 'id_matiere');

        $idEns = (int)$b['id_enseignant'];
        $idMat = (int)$b['id_matiere'];

        $st = $pdo->prepare("SELECT id, prenom, nom FROM personnel WHERE id = ? AND role = 'enseignant'");
        $st->execute([$idEns]);
        $ens = $st->fetch();
        if (!$ens) Response::erreur("Enseignant introuvable", 404, 'id_enseignant');

        $st = $pdo->prepare("SELECT id, intitule, niveau FROM matieres WHERE id = ?");
        $st->execute([$idMat]);
        $mat = $st->fetch();
        if (!$mat) Response::erreur("Matière introuvable", 404, 'id_matiere');

        $classe = (string)($b['classe'] ?? $mat['niveau']);
        if ($classe !== $mat['niveau']) {
            Response::erreur("La matière {$mat['intitule']} appartient au niveau {$mat['niveau']}", 400, 'classe');
        }
        $groupeId = !empty($b['groupe_id']) && ctype_digit((string)$b['groupe_id']) ? (int)$b['groupe_id'] : null;
        $anneeId = !empty($b['annee_id']) && ctype_digit((string)$b['annee_id'])
            ? (int)$b['annee_id']
            : ((int)$pdo->query("SELECT id FROM annees_universitaires WHERE est_courante = 1 LIMIT 1")->fetchColumn() ?: null);

        $stDup = $pdo->prepare("SELECT 1 FROM affectations_enseignants WHERE id_enseignant = ? AND id_matiere = ? AND classe = ? AND COALESCE(groupe_id, 0) = COALESCE(?, 0)");
        $stDup->execute([$idEns, $idMat, $classe, $groupeId]);
        if ($stDup->fetch()) Response::erreur("Cette affectation existe déjà", 409);

        $stIns = $pdo->prepare("INSERT INTO affectations_enseignants (id_enseignant, id_matiere, classe, groupe_id, annee_id, actif) VALUES (?, ?, ?, ?, ?, 1)");
        $stIns->execute([$idEns, $idMat, $classe, $groupeId, $anneeId]);
        $id = (int)$pdo->lastInsertId();

        // Si l'enseignant n'avait pas encore de matière principale, renseigne personnel.id_matiere
        $pdo->prepare("UPDATE personnel SET id_matiere = COALESCE(id_matiere, ?) WHERE id = ?")->execute([$idMat, $idEns]);

        Notifier::envoyer($pdo, 'enseignant', $idEns, "Nouvelle affectation : {$mat['intitule']} ({$classe}).", 'info');
        Audit::log($pdo, $user, 'AFFECTATION_CREEE', 'affectation', $id, "{$ens['prenom']} {$ens['nom']} → {$mat['intitule']} ({$classe})");
        Response::json(['id' => $id, 'id_enseignant' => $idEns, 'id_matiere' => $idMat, 'classe' => $classe, 'actif' => true], 201);
    }

    private static function basculerAffectation(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("SELECT actif FROM affectations_enseignants WHERE id = ?");
        $st->execute([$id]);
        $cur = $st->fetchColumn();
        if ($cur === false) Response::json(["erreur" => "Affectation introuvable"], 404);
        $nouv = (int)$cur === 1 ? 0 : 1;
        $pdo->prepare("UPDATE affectations_enseignants SET actif = ? WHERE id = ?")->execute([$nouv, $id]);
        Audit::log($pdo, $user, $nouv ? 'AFFECTATION_ACTIVEE' : 'AFFECTATION_DESACTIVEE', 'affectation', $id, null);
        Response::json(['id' => $id, 'actif' => (bool)$nouv], 200);
    }

    private static function supprimerAffectation(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("DELETE FROM affectations_enseignants WHERE id = ?");
        $st->execute([$id]);
        if ($st->rowCount() === 0) Response::json(["erreur" => "Affectation introuvable"], 404);
        Audit::log($pdo, $user, 'AFFECTATION_SUPPRIMEE', 'affectation', $id, null);
        Response::json(null, 204);
    }

    private static function basculerMatiere(PDO $pdo, int $id, array $user): void {
        $st = $pdo->prepare("SELECT intitule, actif FROM matieres WHERE id = ?");
        $st->execute([$id]);
        $m = $st->fetch();
        if (!$m) Response::json(["erreur" => "Matière introuvable"], 404);
        $nouv = (int)($m['actif'] ?? 1) === 1 ? 0 : 1;
        $pdo->prepare("UPDATE matieres SET actif = ? WHERE id = ?")->execute([$nouv, $id]);
        Audit::log($pdo, $user, $nouv ? 'MATIERE_ACTIVEE' : 'MATIERE_DESACTIVEE', 'matiere', $id, $m['intitule']);
        Response::json(['id' => $id, 'actif' => (bool)$nouv], 200);
    }
}
