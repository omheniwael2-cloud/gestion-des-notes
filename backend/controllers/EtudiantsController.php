<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';
require_once __DIR__ . '/../core/Enseignant.php';

// F01 à F05 + recherche : GET /etudiants?q=...&classe=...
// Enseignant : ne voit que les étudiants du niveau de sa matière, avec leur moyenne dans cette matière.
class EtudiantsController {
    private static function format(array $e, bool $avecCin): array {
        $r = ["id" => (int)$e['id'], "nom" => $e['nom'], "prenom" => $e['prenom'],
              "classe" => $e['classe'], "email" => $e['email']];
        if ($avecCin) $r["cin"] = $e['cin'];
        if (array_key_exists('nb_notes', $e)) $r["nb_notes"] = (int)$e['nb_notes'];
        if (array_key_exists('moyenne_matiere', $e)) {
            $r["moyenne_matiere"] = $e['moyenne_matiere'] === null ? null : (float)$e['moyenne_matiere'];
        }
        return $r;
    }

    private static function existe(PDO $pdo, string $col, string $val, ?int $sauf = null): bool {
        $cond = $col === 'email' ? "lower(email) = lower(?)" : "cin = ?";
        $sql = "SELECT 1 FROM etudiants WHERE $cond" . ($sauf ? " AND id <> ?" : "");
        $st = $pdo->prepare($sql);
        $st->execute($sauf ? [$val, $sauf] : [$val]);
        return (bool)$st->fetch();
    }

    // Valide le corps (création ou modification) ; stoppe avec 400 / 409 en indiquant le champ fautif
    private static function valider(PDO $pdo, array $b, bool $creation, ?int $id): void {
        if ($e = Validator::erreurIdentite($b)) Response::erreur($e[1], 400, $e[0]);
        if ($err = Validator::required($b, ['classe'])) Response::erreur($err, 400, 'classe');
        if (!Validator::classe($b['classe'])) Response::erreur("Classe invalide (1SI, 2SI ou 3SI)", 400, 'classe');
        $mdp = $b['password'] ?? '';
        if ($creation || $mdp !== '') {
            if (!Validator::motDePasse($mdp)) {
                Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
            }
        }
        if (self::existe($pdo, 'email', trim($b['email']), $id)) Response::erreur("Cet email est déjà utilisé", 409, 'email');
        if (self::existe($pdo, 'cin', (string)$b['cin'], $id)) Response::erreur("Ce numéro de CIN est déjà utilisé", 409, 'cin');
    }

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();
        $role = $user['role'] ?? '';
        $avecCin = $role === 'admin';
        $idBrut = $parts[1] ?? null;
        if ($idBrut !== null && !ctype_digit($idBrut)) Response::json(["erreur" => "Étudiant introuvable"], 404);
        $id = $idBrut !== null ? (int)$idBrut : null;

        // F02 : liste + recherche
        if ($method === 'GET' && $id === null) {
            $where = []; $params = []; $select = "e.id, e.nom, e.prenom, e.classe, e.email, e.cin";
            $q = trim((string)($_GET['q'] ?? ''));
            if ($q !== '') {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $where[] = "(CAST(e.id AS TEXT) = ? OR lower(e.nom) LIKE lower(?) ESCAPE '\\'
                             OR lower(e.prenom) LIKE lower(?) ESCAPE '\\'
                             OR lower(e.prenom || ' ' || e.nom) LIKE lower(?) ESCAPE '\\'
                             OR lower(e.email) LIKE lower(?) ESCAPE '\\'
                             OR lower(e.classe) LIKE lower(?) ESCAPE '\\')";
                array_push($params, (string)$q, $like, $like, $like, $like, $like);
            }
            if (isset($_GET['classe']) && $_GET['classe'] !== '') {
                if (!Validator::classe($_GET['classe'])) Response::erreur("Classe invalide (1SI, 2SI ou 3SI)", 400, 'classe');
                $where[] = "e.classe = ?"; $params[] = $_GET['classe'];
            }
            $paramsSelect = [];
            if ($role === 'enseignant') {
                $m = Enseignant::matiere($pdo, (int)$user['sub']);
                if (!$m) Response::json([], 200);                   // pas de matière : rien à consulter
                $select .= ", (SELECT ROUND(AVG(n.valeur), 2) FROM notes n
                               WHERE n.id_etudiant = e.id AND n.id_matiere = ?) AS moyenne_matiere,
                              (SELECT COUNT(*) FROM notes n WHERE n.id_etudiant = e.id AND n.id_matiere = ?) AS nb_notes";
                $paramsSelect[] = $m['id']; $paramsSelect[] = $m['id'];
                $where[] = "e.classe = ?"; $params[] = $m['niveau'];
            }
            $st = $pdo->prepare("SELECT $select FROM etudiants e"
                . ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY e.id");
            $st->execute(array_merge($paramsSelect, $params));
            Response::json(array_map(fn($e) => self::format($e, $avecCin), $st->fetchAll()), 200);
        }

        // F03 : détail
        if ($method === 'GET') {
            $st = $pdo->prepare("SELECT id, nom, prenom, classe, email, cin FROM etudiants WHERE id = ?");
            $st->execute([$id]);
            $e = $st->fetch();
            if (!$e) Response::json(["erreur" => "Étudiant introuvable"], 404);
            $soi = $role === 'etudiant';
            Response::json(self::format($e, $avecCin || $soi), 200);
        }

        // F01 : ajout
        if ($method === 'POST' && $id === null) {
            self::valider($pdo, $body, true, null);
            try {
                $st = $pdo->prepare("INSERT INTO etudiants (nom, prenom, classe, email, cin, mot_de_passe)
                    VALUES (?, ?, ?, ?, ?, ?) RETURNING id, nom, prenom, classe, email, cin");
                $st->execute([trim($body['nom']), trim($body['prenom']), $body['classe'], trim($body['email']),
                              (string)$body['cin'], password_hash($body['password'], PASSWORD_BCRYPT)]);
                $e = $st->fetch();
                Notifier::envoyer($pdo, 'etudiant', (int)$e['id'], "Bienvenue sur GestionNotes, " . $e['prenom'] . " ! Votre compte a été créé par l'administration.");
                Audit::log($pdo, $user, 'ETUDIANT_CREE', 'etudiant', (int)$e['id'], "{$e['prenom']} {$e['nom']} ({$e['classe']})");
                Response::json(self::format($e, true), 201);
            } catch (PDOException $e) {
                if (Database::estViolationUnicite($e)) Response::erreur("Email ou CIN déjà utilisé", 409, 'email');
                throw $e;
            }
        }

        // F04 : modification
        if ($method === 'PUT' && $id !== null) {
            $st = $pdo->prepare("SELECT 1 FROM etudiants WHERE id = ?");
            $st->execute([$id]);
            if (!$st->fetch()) Response::json(["erreur" => "Étudiant introuvable"], 404);
            self::valider($pdo, $body, false, $id);
            try {
                $champs = "nom = ?, prenom = ?, classe = ?, email = ?, cin = ?";
                $params = [trim($body['nom']), trim($body['prenom']), $body['classe'], trim($body['email']), (string)$body['cin']];
                if (($body['password'] ?? '') !== '') {
                    $champs .= ", mot_de_passe = ?, jeton_version = jeton_version + 1";
                    $params[] = password_hash($body['password'], PASSWORD_BCRYPT);
                }
                $params[] = $id;
                $st = $pdo->prepare("UPDATE etudiants SET $champs WHERE id = ? RETURNING id, nom, prenom, classe, email, cin");
                $st->execute($params);
                Notifier::envoyer($pdo, 'etudiant', $id, "Vos informations ont été mises à jour par l'administration.");
                Audit::log($pdo, $user, 'ETUDIANT_MODIFIE', 'etudiant', $id, trim($body['prenom']) . ' ' . trim($body['nom']) . " ({$body['classe']})");
                Response::json(self::format($st->fetch(), true), 200);
            } catch (PDOException $e) {
                if (Database::estViolationUnicite($e)) Response::erreur("Email ou CIN déjà utilisé", 409, 'email');
                throw $e;
            }
        }

        // F05 : suppression (les notes sont supprimées par ON DELETE CASCADE)
        if ($method === 'DELETE' && $id !== null) {
            $st = $pdo->prepare("DELETE FROM etudiants WHERE id = ?");
            $st->execute([$id]);
            if ($st->rowCount() === 0) Response::json(["erreur" => "Étudiant introuvable"], 404);
            $pdo->prepare("DELETE FROM notifications WHERE role_dest = 'etudiant' AND id_dest = ?")->execute([$id]);
            Audit::log($pdo, $user, 'ETUDIANT_SUPPRIME', 'etudiant', $id, null);
            Response::json(null, 204);
        }

        Response::json(["erreur" => "Méthode non autorisée"], 405);
    }
}
