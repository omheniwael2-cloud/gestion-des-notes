<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';

class MatieresController {
    private static function format(array $m): array {
        return [
            "id"          => (int)$m['id'],
            "intitule"    => $m['intitule'],
            "coefficient" => (float)$m['coefficient'],
            "niveau"      => $m['niveau'],
            "semestre"    => (int)$m['semestre'],
        ];
    }

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();

        // Un enseignant ne voit que sa propre matière
        if ($method === 'GET' && ($user['role'] ?? '') === 'enseignant') {
            $m = Enseignant::matiere($pdo, (int)$user['sub']);
            Response::json($m ? [self::format($m)] : [], 200);
        }

        // F07 - Lister les matières (filtres optionnels : ?niveau=3SI&semestre=5)
        if ($method === 'GET') {
            $where = []; $params = [];
            if (isset($_GET['niveau'])) {
                if (!Validator::classe($_GET['niveau'])) {
                    Response::json(["erreur" => "Niveau invalide (1SI, 2SI ou 3SI)"], 400);
                }
                $where[] = "niveau = ?"; $params[] = $_GET['niveau'];
            }
            if (isset($_GET['semestre'])) {
                if (!Validator::semestre($_GET['semestre'])) {
                    Response::json(["erreur" => "Le semestre doit être compris entre 1 et 6"], 400);
                }
                $where[] = "semestre = ?"; $params[] = (int)$_GET['semestre'];
            }
            $sql = "SELECT id, intitule, coefficient, niveau, semestre FROM matieres"
                 . ($where ? " WHERE " . implode(" AND ", $where) : "")
                 . " ORDER BY niveau, semestre, id";
            $st = $pdo->prepare($sql);
            $st->execute($params);
            Response::json(array_map([self::class, 'format'], $st->fetchAll()), 200);
        }

        // F06 - Ajouter une matière
        if ($method === 'POST') {
            foreach (['intitule', 'coefficient', 'niveau', 'semestre'] as $f) {
                if ($err = Validator::required($body, [$f])) Response::erreur($err, 400, $f);
            }
            if (!Validator::coefficient($body['coefficient'])) {
                Response::erreur("Le coefficient doit être strictement positif", 400, 'coefficient');
            }
            if (!Validator::classe($body['niveau'])) {
                Response::erreur("Niveau invalide (1SI, 2SI ou 3SI)", 400, 'niveau');
            }
            if (!Validator::semestre($body['semestre'])) {
                Response::erreur("Le semestre doit être compris entre 1 et 6", 400, 'semestre');
            }
            $semestre = (int)$body['semestre'];
            if (!Validator::niveauSemestre($body['niveau'], $semestre)) {
                Response::erreur("Le semestre $semestre ne correspond pas au niveau " . $body['niveau'], 400, 'semestre');
            }

            $intitule = trim((string)$body['intitule']);
            if (count(preg_split('//u', $intitule, -1, PREG_SPLIT_NO_EMPTY)) > 150) {
                Response::erreur("L'intitulé ne doit pas dépasser 150 caractères", 400, 'intitule');
            }
            $st = $pdo->prepare("SELECT 1 FROM matieres WHERE lower(intitule) = lower(?) AND semestre = ?");
            $st->execute([$intitule, $semestre]);
            if ($st->fetch()) {
                Response::erreur("Cette matière existe déjà pour ce semestre", 409, 'intitule');
            }

            try {
                $st = $pdo->prepare(
                    "INSERT INTO matieres (intitule, coefficient, niveau, semestre)
                     VALUES (?, ?, ?, ?) RETURNING id, intitule, coefficient, niveau, semestre");
                $st->execute([$intitule, $body['coefficient'], $body['niveau'], $semestre]);
                $resMat = self::format($st->fetch());
                Audit::log($pdo, $user, 'MATIERE_CREEE', 'matiere', $resMat['id'], "{$intitule} ({$body['niveau']} S{$semestre})");
                Response::json($resMat, 201);
            } catch (PDOException $e) {
                if ($e->getCode() === '23505') {
                    Response::json(["erreur" => "Cette matière existe déjà pour ce semestre"], 409);
                }
                Response::json(["erreur" => "Erreur serveur"], 500);
            }
        }

        $idBrut = $parts[1] ?? null;
        if ($idBrut !== null && !ctype_digit($idBrut)) Response::json(["erreur" => "Matière introuvable"], 404);

        $valider = static function (array $body) use ($pdo): array {
            foreach (['intitule', 'coefficient', 'niveau', 'semestre'] as $f) {
                if ($err = Validator::required($body, [$f])) Response::erreur($err, 400, $f);
            }
            if (!Validator::coefficient($body['coefficient'])) Response::erreur("Le coefficient doit être strictement positif", 400, 'coefficient');
            if (!Validator::classe($body['niveau'])) Response::erreur("Niveau invalide (1SI, 2SI ou 3SI)", 400, 'niveau');
            if (!Validator::semestre($body['semestre'])) Response::erreur("Le semestre doit être compris entre 1 et 6", 400, 'semestre');
            $semestre = (int)$body['semestre'];
            if (!Validator::niveauSemestre($body['niveau'], $semestre)) {
                Response::erreur("Le semestre $semestre ne correspond pas au niveau " . $body['niveau'], 400, 'semestre');
            }
            $intitule = trim((string)$body['intitule']);
            if (mb_strlen($intitule) > 150) Response::erreur("L'intitulé ne doit pas dépasser 150 caractères", 400, 'intitule');
            return [$intitule, $body['coefficient'], $body['niveau'], $semestre];
        };

        if ($method === 'PUT' && $idBrut !== null) {
            $id = (int)$idBrut;
            $st = $pdo->prepare("SELECT 1 FROM matieres WHERE id = ?");
            $st->execute([$id]);
            if (!$st->fetch()) Response::json(["erreur" => "Matière introuvable"], 404);
            [$intitule, $coefficient, $niveau, $semestre] = $valider($body);
            $st = $pdo->prepare("SELECT 1 FROM matieres WHERE lower(intitule) = lower(?) AND semestre = ? AND id <> ?");
            $st->execute([$intitule, $semestre, $id]);
            if ($st->fetch()) Response::erreur("Cette matière existe déjà pour ce semestre", 409, 'intitule');
            $st = $pdo->prepare("UPDATE matieres SET intitule = ?, coefficient = ?, niveau = ?, semestre = ?
                                 WHERE id = ? RETURNING id, intitule, coefficient, niveau, semestre");
            $st->execute([$intitule, $coefficient, $niveau, $semestre, $id]);
            $resMat = self::format($st->fetch());
            Audit::log($pdo, $user, 'MATIERE_MODIFIEE', 'matiere', $id, "{$intitule} ({$niveau} S{$semestre})");
            Response::json($resMat, 200);
        }

        if ($method === 'DELETE' && $idBrut !== null) {
            $id = (int)$idBrut;
            $st = $pdo->prepare("SELECT COUNT(*) FROM notes WHERE id_matiere = ?");
            $st->execute([$id]);
            if ((int)$st->fetchColumn() > 0) Response::erreur("Impossible de supprimer une matière qui a des notes", 409);
            $st = $pdo->prepare("DELETE FROM matieres WHERE id = ?");
            $st->execute([$id]);
            if ($st->rowCount() === 0) Response::json(["erreur" => "Matière introuvable"], 404);
            Audit::log($pdo, $user, 'MATIERE_SUPPRIMEE', 'matiere', $id, null);
            Response::json(null, 204);
        }

        Response::json(["erreur" => "Méthode non autorisée"], 405);
    }
}
