<?php
// F10 - GET /etudiants/{id}/moyenne   |   GET /moyennes (classement de tous les étudiants)
class MoyenneController {

    // RG3 - Mention
    public static function mention(float $moyenne): string {
        if ($moyenne >= 16) return "très bien";
        if ($moyenne >= 14) return "bien";
        if ($moyenne >= 12) return "assez bien";
        if ($moyenne >= 10) return "passable";
        return "aucune mention";
    }

    // RG4 - Statut
    public static function statut(float $moyenne): string {
        return $moyenne >= 10 ? "admis" : "ajourné";
    }

    // GET /moyennes : moyenne de chaque étudiant (RG2). L'administrateur voit la moyenne générale pondérée ;
    // l'enseignant voit uniquement la moyenne de SA matière, pour les étudiants du niveau de cette matière.
    public static function liste(array $user): void {
        $pdo = Database::getConnection();
        $matiereEns = null; $where = ''; $params = [];
        if (($user['role'] ?? '') === 'enseignant') {
            $matiereEns = Enseignant::matiere($pdo, (int)$user['sub']);
            if (!$matiereEns) Response::json(["portee" => "matiere", "matiere" => null, "etudiants" => []], 200);
            $where = 'WHERE n.id_matiere = ?'; $params[] = $matiereEns['id'];
        }
        $st = $pdo->prepare("WITH mm AS (
                                 SELECT n.id_etudiant, m.id AS id_matiere, m.coefficient, AVG(n.valeur) AS a, COUNT(*) AS nb
                                 FROM notes n JOIN matieres m ON m.id = n.id_matiere $where
                                 GROUP BY n.id_etudiant, m.id, m.coefficient
                             )
                             SELECT e.id, e.nom, e.prenom, e.classe,
                                    SUM(mm.a * mm.coefficient) / NULLIF(SUM(mm.coefficient), 0) AS moyenne,
                                    COUNT(mm.id_matiere) AS nb_matieres, COALESCE(SUM(mm.nb), 0) AS nb_notes
                             FROM etudiants e LEFT JOIN mm ON mm.id_etudiant = e.id"
                           . ($matiereEns ? " WHERE e.classe = ?" : "") . "
                             GROUP BY e.id, e.nom, e.prenom, e.classe ORDER BY e.id");
        if ($matiereEns) $params[] = $matiereEns['niveau'];
        $st->execute($params);

        $etudiants = [];
        foreach ($st->fetchAll() as $r) {
            $moy = $r['moyenne'] === null ? null : round((float)$r['moyenne'], 2);
            $etudiants[] = [
                "id" => (int)$r['id'], "nom" => $r['nom'], "prenom" => $r['prenom'], "classe" => $r['classe'],
                "moyenne" => $moy,
                "mention" => ($moy === null || $matiereEns) ? null : self::mention($moy),
                "statut"  => $moy === null ? null : self::statut($moy),
                "nb_notes" => (int)$r['nb_notes'],
            ];
        }
        Response::json([
            "portee" => $matiereEns ? "matiere" : "globale",
            "matiere" => $matiereEns ? $matiereEns['intitule'] : null,
            "etudiants" => $etudiants,
        ], 200);
    }

    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        if ($method !== 'GET') {
            Response::json(["erreur" => "Méthode non autorisée"], 405);
        }

        $id = $parts[1] ?? '';
        if (!ctype_digit($id)) {
            Response::json(["erreur" => "Étudiant introuvable"], 404);
        }

        $pdo = Database::getConnection();

        $st = $pdo->prepare("SELECT id, nom, prenom, classe FROM etudiants WHERE id = ?");
        $st->execute([(int)$id]);
        $etudiant = $st->fetch();
        if (!$etudiant) {
            Response::json(["erreur" => "Étudiant introuvable"], 404);
        }
        $etudiant['id'] = (int)$etudiant['id'];

        // Un enseignant ne voit que la moyenne de SA matière, pour les étudiants du niveau de cette matière
        $filtreMatiere = ''; $params = [(int)$id]; $matiereEns = null;
        if (($user['role'] ?? '') === 'enseignant') {
            $matiereEns = Enseignant::matiere($pdo, (int)$user['sub']);
            if (!$matiereEns || $matiereEns['niveau'] !== $etudiant['classe']) {
                Response::json(["erreur" => "Cet étudiant n'est pas dans le niveau de votre matière"], 403);
            }
            $filtreMatiere = ' AND n.id_matiere = ?';
            $params[] = $matiereEns['id'];
        }

        // Moyenne des notes de chaque matière (DS, TP, examen), avec son coefficient
        $st = $pdo->prepare(
            "SELECT m.id, m.intitule, m.coefficient, AVG(n.valeur) AS moyenne_matiere, COUNT(*) AS nb_notes
             FROM notes n
             JOIN matieres m ON m.id = n.id_matiere
             WHERE n.id_etudiant = ?$filtreMatiere
             GROUP BY m.id, m.intitule, m.coefficient
             ORDER BY m.id");
        $st->execute($params);
        $lignes = $st->fetchAll();

        if (count($lignes) === 0) {
            Response::json([
                "etudiant" => $etudiant,
                "moyenne"  => null,
                "mention"  => null,
                "statut"   => null,
                "message"  => "Aucune note enregistrée : la moyenne n'est pas calculable",
            ], 200);
        }

        // RG2 : somme(note x coefficient) / somme(coefficients)
        $somme = 0.0; $sommeCoef = 0.0; $details = [];
        foreach ($lignes as $l) {
            $coef = (float)$l['coefficient'];
            $moy  = (float)$l['moyenne_matiere'];
            $somme     += $moy * $coef;
            $sommeCoef += $coef;
            $details[] = [
                "matiere"         => $l['intitule'],
                "coefficient"     => $coef,
                "moyenne_matiere" => round($moy, 2),
                "nb_notes"        => (int)$l['nb_notes'],
            ];
        }
        // Mention et statut calculés sur la valeur arrondie affichée (cohérence)
        $moyenne = round($somme / $sommeCoef, 2);

        Response::json([
            "etudiant"          => $etudiant,
            "moyenne"           => $moyenne,
            "mention"           => self::mention($moyenne),
            "statut"            => self::statut($moyenne),
            "somme_coefficients"=> $sommeCoef,
            "details"           => $details,
            "portee"            => $matiereEns ? "matiere" : "globale",
            "matiere"           => $matiereEns ? $matiereEns['intitule'] : null,
        ], 200);
    }
}
