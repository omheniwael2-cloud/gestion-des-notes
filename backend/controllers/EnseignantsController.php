<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Audit.php';

// Gestion des comptes enseignants (réservé à l'administrateur)
// Chaque enseignant est lié à une matière ; on calcule le pourcentage de notes qu'il a saisies.
class EnseignantsController {
    // Pourcentage d'un enseignant = notes d'étudiants qu'il a saisies / notes attendues
    // (nombre d'étudiants du niveau de sa matière x 3 types de note : DS, TP, examen)
    private static function format(array $p): array {
        $saisies = (int)($p['notes_saisies'] ?? 0);
        $attendues = (int)($p['nb_etudiants'] ?? 0) * 3;
        return [
            "id" => (int)$p['id'], "nom" => $p['nom'], "prenom" => $p['prenom'],
            "email" => $p['email'], "cin" => $p['cin'],
            "matiere" => $p['id_matiere'] ? [
                "id" => (int)$p['id_matiere'], "intitule" => $p['intitule'],
                "niveau" => $p['niveau'], "semestre" => (int)$p['semestre'],
            ] : null,
            "notes_saisies" => $saisies,
            "notes_attendues" => $attendues,
            "taux_saisie" => $attendues > 0 ? round($saisies * 100 / $attendues, 1) : null,
            "moyenne_matiere" => isset($p['moyenne']) ? round((float)$p['moyenne'], 2) : null,
            "actif" => (int)($p['actif'] ?? 1) === 1,
        ];
    }

    private static function liste(PDO $pdo, ?int $id = null): array {
        $sql = "WITH saisies AS (
                    SELECT id_matiere, COUNT(*) AS notes_saisies, AVG(valeur) AS moyenne FROM notes GROUP BY id_matiere
                ), effectifs AS (
                    SELECT classe, COUNT(*) AS nb_etudiants FROM etudiants GROUP BY classe
                )
                SELECT p.id, p.nom, p.prenom, p.email, p.cin, p.id_matiere, p.actif, m.intitule, m.niveau, m.semestre,
                       s.notes_saisies, s.moyenne, ef.nb_etudiants
                FROM personnel p
                LEFT JOIN matieres m ON m.id = p.id_matiere
                LEFT JOIN saisies s ON s.id_matiere = p.id_matiere
                LEFT JOIN effectifs ef ON ef.classe = m.niveau
                WHERE p.role = 'enseignant'" . ($id ? " AND p.id = ?" : "") . " ORDER BY p.id";
        $st = $pdo->prepare($sql);
        $st->execute($id ? [$id] : []);
        return array_map([self::class, 'format'], $st->fetchAll());
    }

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        $pdo = Database::getConnection();
        $idBrut = $parts[1] ?? null;
        if ($idBrut !== null && !ctype_digit($idBrut)) Response::json(["erreur" => "Enseignant introuvable"], 404);

        if ($method === 'GET' && $idBrut === null) {
            Response::json(self::liste($pdo), 200);
        }

        if ($method === 'POST' && $idBrut === null) {
            if ($e = Validator::erreurIdentite($body)) Response::erreur($e[1], 400, $e[0]);
            if ($err = Validator::required($body, ['password'])) Response::erreur($err, 400, 'password');
            if (!Validator::motDePasse($body['password'])) Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
            if ($err = Validator::required($body, ['id_matiere'])) Response::erreur("Choisissez la matière de l'enseignant", 400, 'id_matiere');
            $st = $pdo->prepare("SELECT intitule FROM matieres WHERE id = ?");
            $st->execute([(int)$body['id_matiere']]);
            if (!$st->fetch()) Response::erreur("Matière introuvable", 400, 'id_matiere');

            $st = $pdo->prepare("SELECT 1 FROM personnel WHERE lower(email) = lower(?)");
            $st->execute([trim($body['email'])]);
            if ($st->fetch()) Response::erreur("Cet email est déjà utilisé", 409, 'email');
            $st = $pdo->prepare("SELECT 1 FROM personnel WHERE cin = ?");
            $st->execute([(string)$body['cin']]);
            if ($st->fetch()) Response::erreur("Ce numéro de CIN est déjà utilisé", 409, 'cin');
            try {
                $st = $pdo->prepare("INSERT INTO personnel (nom, prenom, email, cin, mot_de_passe, role, id_matiere)
                    VALUES (?, ?, ?, ?, ?, 'enseignant', ?) RETURNING id");
                $st->execute([trim($body['nom']), trim($body['prenom']), trim($body['email']),
                              (string)$body['cin'], password_hash($body['password'], PASSWORD_BCRYPT), (int)$body['id_matiere']]);
                $id = (int)$st->fetchColumn();
                Notifier::envoyer($pdo, 'enseignant', $id, "Bienvenue sur GestionNotes, " . trim($body['prenom']) . " ! Votre compte a été créé par l'administration.");
                Audit::log($pdo, $user, 'ENSEIGNANT_CREE', 'enseignant', $id, trim($body['prenom']) . ' ' . trim($body['nom']));
                Response::json(self::liste($pdo, $id)[0], 201);
            } catch (PDOException $e) {
                if (Database::estViolationUnicite($e)) Response::erreur("Email ou CIN déjà utilisé", 409, 'email');
                throw $e;
            }
        }

        if ($method === 'PUT' && $idBrut !== null && ($parts[2] ?? '') === 'valider') {
            $id = (int)$idBrut;
            $st = $pdo->prepare("SELECT actif FROM personnel WHERE id = ? AND role = 'enseignant'");
            $st->execute([$id]);
            $enseignant = $st->fetch();
            if (!$enseignant) Response::json(["erreur" => "Enseignant introuvable"], 404);
            if ((int)$enseignant['actif'] !== 1) {
                $pdo->prepare("UPDATE personnel SET actif = 1 WHERE id = ?")->execute([$id]);
                Notifier::envoyer($pdo, 'enseignant', $id, "Votre compte a été validé par l'administration. Vous pouvez vous connecter.", 'securite');
                Audit::log($pdo, $user, 'ENSEIGNANT_VALIDE', 'enseignant', $id, null);
            }
            Response::json(self::liste($pdo, $id)[0], 200);
        }

        if ($method === 'PUT' && $idBrut !== null) {
            $id = (int)$idBrut;
            $st = $pdo->prepare("SELECT 1 FROM personnel WHERE id = ? AND role = 'enseignant'");
            $st->execute([$id]);
            if (!$st->fetch()) Response::json(["erreur" => "Enseignant introuvable"], 404);
            if ($e = Validator::erreurIdentite($body)) Response::erreur($e[1], 400, $e[0]);
            if ($err = Validator::required($body, ['id_matiere'])) Response::erreur($err, 400, 'id_matiere');
            $st = $pdo->prepare("SELECT 1 FROM matieres WHERE id = ?");
            $st->execute([(int)$body['id_matiere']]);
            if (!$st->fetch()) Response::erreur("Matière introuvable", 400, 'id_matiere');
            $unicites = [
                ['email', 'lower(email) = lower(?)', trim($body['email'])],
                ['cin', 'cin = ?', (string)$body['cin']],
            ];
            foreach ($unicites as [$cle, $condition, $valeur]) {
                $st = $pdo->prepare("SELECT 1 FROM personnel WHERE $condition AND id <> ?");
                $st->execute([$valeur, $id]);
                if ($st->fetch()) Response::erreur(($cle === 'email' ? 'Cet email' : 'Ce CIN') . ' est déjà utilisé', 409, $cle);
            }
            $champs = "nom = ?, prenom = ?, email = ?, cin = ?, id_matiere = ?";
            $params = [trim($body['nom']), trim($body['prenom']), trim($body['email']), (string)$body['cin'], (int)$body['id_matiere']];
            $mdp = (string)($body['password'] ?? '');
            if ($mdp !== '') {
                if (!Validator::motDePasse($mdp)) Response::erreur("Le mot de passe doit contenir entre 8 et 72 caractères", 400, 'password');
                $champs .= ", mot_de_passe = ?, jeton_version = jeton_version + 1";
                $params[] = password_hash($mdp, PASSWORD_BCRYPT);
            }
            $params[] = $id;
            try {
                $pdo->prepare("UPDATE personnel SET $champs WHERE id = ?")->execute($params);
            } catch (PDOException $e) {
                if (Database::estViolationUnicite($e)) Response::erreur("Email ou CIN déjà utilisé", 409, 'email');
                throw $e;
            }
            Notifier::envoyer($pdo, 'enseignant', $id, "Vos informations ont été mises à jour par l'administration.");
            Audit::log($pdo, $user, 'ENSEIGNANT_MODIFIE', 'enseignant', $id, trim($body['prenom']) . ' ' . trim($body['nom']));
            Response::json(self::liste($pdo, $id)[0], 200);
        }

        if ($method === 'DELETE' && $idBrut !== null) {
            $st = $pdo->prepare("DELETE FROM personnel WHERE id = ? AND role = 'enseignant'");
            $st->execute([(int)$idBrut]);
            if ($st->rowCount() === 0) Response::json(["erreur" => "Enseignant introuvable"], 404);
            $pdo->prepare("DELETE FROM notifications WHERE role_dest = 'enseignant' AND id_dest = ?")->execute([(int)$idBrut]);
            Audit::log($pdo, $user, 'ENSEIGNANT_SUPPRIME', 'enseignant', (int)$idBrut, null);
            Response::json(null, 204);
        }

        Response::json(["erreur" => "Méthode non autorisée"], 405);
    }
}
