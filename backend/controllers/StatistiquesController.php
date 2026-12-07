<?php
require_once __DIR__ . '/../validation/Validator.php';
require_once __DIR__ . '/../core/Enseignant.php';
require_once __DIR__ . '/MoyenneController.php';

// Statistiques universitaires réelles adaptées au rôle connecté (admin, enseignant, étudiant)
class StatistiquesController {
    public static function handle(string $method, array $parts, array $body, array $user = []): void {
        if ($method !== 'GET') Response::json(["erreur" => "Méthode non autorisée"], 405);
        $pdo = Database::getConnection();
        Schema::assurer($pdo);

        $role = (string)($user['role'] ?? '');
        if ($role === 'admin') self::statsAdmin($pdo, $_GET);
        if ($role === 'enseignant') self::statsEnseignant($pdo, (int)$user['sub']);
        if ($role === 'etudiant') self::statsEtudiant($pdo, (int)$user['sub']);
        Response::json(["erreur" => "Accès refusé"], 403);
    }

    private static function statsAdmin(PDO $pdo, array $q): void {
        $filtreClasse = !empty($q['classe']) && Validator::classe($q['classe']) ? (string)$q['classe'] : '';
        $filtreSem = !empty($q['semestre']) && Validator::semestre($q['semestre']) ? (int)$q['semestre'] : 0;

        $nbEtu = (int)$pdo->query("SELECT COUNT(*) FROM etudiants")->fetchColumn();
        $nbEns = (int)$pdo->query("SELECT COUNT(*) FROM personnel WHERE role = 'enseignant'")->fetchColumn();
        $nbMat = (int)$pdo->query("SELECT COUNT(*) FROM matieres WHERE actif = 1")->fetchColumn();
        $nbBulPub = (int)$pdo->query("SELECT COUNT(*) FROM bulletins WHERE statut_publication = 'publie'")->fetchColumn();

        // Moyennes pondérées globales par étudiant (filtrées si classe/semestre demandé)
        $condMat = ["m.actif = 1"];
        $paramsMat = [];
        if ($filtreClasse !== '') { $condMat[] = "m.niveau = ?"; $paramsMat[] = $filtreClasse; }
        if ($filtreSem > 0) { $condMat[] = "m.semestre = ?"; $paramsMat[] = $filtreSem; }
        $whereMat = "WHERE " . implode(" AND ", $condMat);

        $condEtu = $filtreClasse !== '' ? "WHERE e.classe = ?" : "";
        $paramsEtu = $filtreClasse !== '' ? [$filtreClasse] : [];

        $st = $pdo->prepare(
            "WITH mm AS (
                SELECT n.id_etudiant, m.id AS id_matiere, m.coefficient, AVG(n.valeur) AS a
                FROM notes n JOIN matieres m ON m.id = n.id_matiere
                $whereMat
                GROUP BY n.id_etudiant, m.id, m.coefficient
            )
            SELECT e.id, e.nom, e.prenom, e.classe,
                   ROUND(SUM(mm.a * mm.coefficient) / NULLIF(SUM(mm.coefficient), 0), 2) AS moyenne
            FROM etudiants e LEFT JOIN mm ON mm.id_etudiant = e.id
            $condEtu
            GROUP BY e.id, e.nom, e.prenom, e.classe"
        );
        $st->execute(array_merge($paramsMat, $paramsEtu));
        $etudiants = $st->fetchAll();

        $evalues = array_values(array_filter($etudiants, fn($r) => $r['moyenne'] !== null));
        $admis = count(array_filter($evalues, fn($r) => (float)$r['moyenne'] >= 10.0));
        $ajournes = count($evalues) - $admis;
        $tauxReussite = count($evalues) > 0 ? round($admis * 100 / count($evalues), 1) : null;
        $moyenneGlobale = count($evalues) > 0
            ? round(array_sum(array_map(fn($r) => (float)$r['moyenne'], $evalues)) / count($evalues), 2)
            : null;

        // Par classe (toujours sur les 3 niveaux SI1, SI2, SI3 pour comparaison)
        $stAll = $pdo->query(
            "WITH mm AS (
                SELECT n.id_etudiant, m.id AS id_matiere, m.coefficient, AVG(n.valeur) AS a
                FROM notes n JOIN matieres m ON m.id = n.id_matiere WHERE m.actif = 1
                GROUP BY n.id_etudiant, m.id, m.coefficient
            )
            SELECT e.id, e.nom, e.prenom, e.classe,
                   ROUND(SUM(mm.a * mm.coefficient) / NULLIF(SUM(mm.coefficient), 0), 2) AS moyenne
            FROM etudiants e LEFT JOIN mm ON mm.id_etudiant = e.id
            GROUP BY e.id, e.nom, e.prenom, e.classe"
        )->fetchAll();

        $absParClasse = [];
        foreach ($pdo->query("SELECT e.classe, COUNT(*) AS nb, COALESCE(SUM(a.duree_heures), 0) AS heures
                              FROM absences a JOIN etudiants e ON e.id = a.id_etudiant GROUP BY e.classe")->fetchAll() as $ab) {
            $absParClasse[$ab['classe']] = ['nb' => (int)$ab['nb'], 'heures' => round((float)$ab['heures'], 2)];
        }

        $parClasse = [];
        $majors = [];
        foreach (Validator::CLASSES as $c) {
            $sub = array_values(array_filter($stAll, fn($r) => $r['classe'] === $c));
            $subEval = array_values(array_filter($sub, fn($r) => $r['moyenne'] !== null));
            usort($subEval, fn($a, $b) => (float)$b['moyenne'] <=> (float)$a['moyenne']);
            $subAdmis = count(array_filter($subEval, fn($r) => (float)$r['moyenne'] >= 10.0));
            $parClasse[] = [
                'classe' => $c,
                'effectif' => count($sub),
                'evalues' => count($subEval),
                'moyenne_classe' => count($subEval) > 0 ? round(array_sum(array_map(fn($r) => (float)$r['moyenne'], $subEval)) / count($subEval), 2) : null,
                'admis' => $subAdmis,
                'ajournes' => count($subEval) - $subAdmis,
                'taux_reussite' => count($subEval) > 0 ? round($subAdmis * 100 / count($subEval), 1) : null,
                'nb_absences' => $absParClasse[$c]['nb'] ?? 0,
                'heures_absences' => $absParClasse[$c]['heures'] ?? 0,
            ];
            if ($subEval) {
                $maxM = (float)$subEval[0]['moyenne'];
                $top = array_values(array_filter($subEval, fn($r) => (float)$r['moyenne'] === $maxM));
                $majors[] = [
                    'classe' => $c,
                    'meilleure_moyenne' => $maxM,
                    'etudiants' => array_map(fn($x) => [
                        'id' => (int)$x['id'],
                        'nom_complet' => trim($x['prenom'] . ' ' . $x['nom']),
                        'moyenne' => (float)$x['moyenne'],
                    ], $top),
                ];
            } else {
                $majors[] = ['classe' => $c, 'meilleure_moyenne' => null, 'etudiants' => []];
            }
        }

        // Moyennes par matière (filtrées)
        $stMat = $pdo->prepare(
            "SELECT m.id, m.intitule, m.niveau, m.semestre, m.coefficient,
                    ROUND(AVG(n.valeur), 2) AS moyenne, COUNT(DISTINCT n.id_etudiant) AS nb_evalues
             FROM matieres m LEFT JOIN notes n ON n.id_matiere = m.id
             $whereMat
             GROUP BY m.id, m.intitule, m.niveau, m.semestre, m.coefficient
             ORDER BY m.niveau, m.semestre, m.id"
        );
        $stMat->execute($paramsMat);
        $parMatiere = array_map(fn($r) => [
            'id' => (int)$r['id'],
            'intitule' => $r['intitule'],
            'niveau' => $r['niveau'],
            'semestre' => (int)$r['semestre'],
            'coefficient' => (float)$r['coefficient'],
            'moyenne' => $r['moyenne'] !== null ? (float)$r['moyenne'] : null,
            'nb_evalues' => (int)$r['nb_evalues'],
        ], $stMat->fetchAll());

        // Évolution entre semestres S1..S6
        $evolRows = $pdo->query(
            "WITH sm AS (
                SELECT m.semestre, m.niveau, n.id_etudiant, m.id AS id_matiere, m.coefficient, AVG(n.valeur) AS a
                FROM notes n JOIN matieres m ON m.id = n.id_matiere WHERE m.actif = 1
                GROUP BY m.semestre, m.niveau, n.id_etudiant, m.id, m.coefficient
            ),
            se AS (
                SELECT semestre, niveau, id_etudiant,
                       ROUND(SUM(a * coefficient) / NULLIF(SUM(coefficient), 0), 2) AS moy
                FROM sm GROUP BY semestre, niveau, id_etudiant
            )
            SELECT semestre, niveau, COUNT(*) AS evalues,
                   ROUND(AVG(moy), 2) AS moyenne,
                   SUM(CASE WHEN moy >= 10 THEN 1 ELSE 0 END) AS admis
            FROM se GROUP BY semestre, niveau ORDER BY semestre"
        )->fetchAll();
        $evolution = array_map(fn($r) => [
            'semestre' => (int)$r['semestre'],
            'niveau' => $r['niveau'],
            'evalues' => (int)$r['evalues'],
            'moyenne' => $r['moyenne'] !== null ? (float)$r['moyenne'] : null,
            'admis' => (int)$r['admis'],
            'taux_reussite' => (int)$r['evalues'] > 0 ? round(((int)$r['admis'] * 100) / (int)$r['evalues'], 1) : null,
        ], $evolRows);

        // Absences globales
        $absGlob = $pdo->query(
            "SELECT COUNT(*) AS total, COALESCE(SUM(duree_heures), 0) AS heures,
                    SUM(CASE WHEN statut_justificatif = 'en_attente' THEN 1 ELSE 0 END) AS en_attente,
                    SUM(CASE WHEN statut_justificatif = 'validee' THEN 1 ELSE 0 END) AS validees,
                    SUM(CASE WHEN statut_justificatif = 'refusee' THEN 1 ELSE 0 END) AS refusees,
                    SUM(CASE WHEN statut_justificatif = 'non_justifiee' THEN 1 ELSE 0 END) AS non_justifiees
             FROM absences"
        )->fetch() ?: [];

        Response::json([
            'role' => 'admin',
            'totaux' => [
                'etudiants' => $nbEtu,
                'enseignants' => $nbEns,
                'matieres' => $nbMat,
                'classes' => count(Validator::CLASSES),
                'bulletins_publies' => $nbBulPub,
                'absences' => (int)($absGlob['total'] ?? 0),
                'heures_absences' => round((float)($absGlob['heures'] ?? 0), 2),
            ],
            'reussite' => [
                'effectif_filtre' => count($etudiants),
                'evalues' => count($evalues),
                'moyenne_globale' => $moyenneGlobale,
                'admis' => $admis,
                'ajournes' => $ajournes,
                'taux_reussite' => $tauxReussite,
            ],
            'par_classe' => $parClasse,
            'par_matiere' => $parMatiere,
            'majors' => $majors,
            'evolution_semestres' => $evolution,
            'absences' => [
                'total' => (int)($absGlob['total'] ?? 0),
                'total_heures' => round((float)($absGlob['heures'] ?? 0), 2),
                'en_attente' => (int)($absGlob['en_attente'] ?? 0),
                'validees' => (int)($absGlob['validees'] ?? 0),
                'refusees' => (int)($absGlob['refusees'] ?? 0),
                'non_justifiees' => (int)($absGlob['non_justifiees'] ?? 0),
            ],
        ], 200);
    }

    private static function statsEnseignant(PDO $pdo, int $idEns): void {
        $mats = Enseignant::matieres($pdo, $idEns);
        if (!$mats) {
            Response::json([
                'role' => 'enseignant',
                'matieres' => [],
                'nb_etudiants' => 0,
                'moyennes_par_matiere' => [],
                'evolution_evaluations' => [],
                'absences' => ['total' => 0, 'total_heures' => 0, 'non_justifiees' => 0, 'en_attente' => 0],
            ], 200);
        }

        $niveaux = array_values(array_unique(array_column($mats, 'classe')));
        $phNiv = implode(',', array_fill(0, count($niveaux), '?'));
        $stEtu = $pdo->prepare("SELECT COUNT(*) FROM etudiants WHERE classe IN ($phNiv)");
        $stEtu->execute($niveaux);
        $nbEtu = (int)$stEtu->fetchColumn();

        $idsMat = array_values(array_unique(array_column($mats, 'id')));
        $phMat = implode(',', array_fill(0, count($idsMat), '?'));

        $moyParMat = [];
        foreach ($mats as $m) {
            $st = $pdo->prepare(
                "WITH em AS (
                    SELECT n.id_etudiant, AVG(n.valeur) AS moy, COUNT(*) AS nb
                    FROM notes n WHERE n.id_matiere = ? GROUP BY n.id_etudiant
                 )
                 SELECT COUNT(*) AS nb_evalues,
                        ROUND(AVG(moy), 2) AS moyenne,
                        ROUND(MIN(moy), 2) AS min_moy,
                        ROUND(MAX(moy), 2) AS max_moy,
                        COALESCE(SUM(nb), 0) AS notes_saisies
                 FROM em"
            );
            $st->execute([$m['id']]);
            $r = $st->fetch() ?: [];

            $stN = $pdo->prepare("SELECT COUNT(*) FROM etudiants WHERE classe = ?");
            $stN->execute([$m['classe']]);
            $eff = (int)$stN->fetchColumn();
            $attendues = $eff * 3;
            $saisies = (int)($r['notes_saisies'] ?? 0);

            $moyParMat[] = [
                'id_matiere' => $m['id'],
                'intitule' => $m['intitule'],
                'niveau' => $m['niveau'],
                'semestre' => $m['semestre'],
                'effectif' => $eff,
                'nb_evalues' => (int)($r['nb_evalues'] ?? 0),
                'moyenne' => $r['moyenne'] !== null ? (float)$r['moyenne'] : null,
                'min_moyenne' => $r['min_moy'] !== null ? (float)$r['min_moy'] : null,
                'max_moyenne' => $r['max_moy'] !== null ? (float)$r['max_moy'] : null,
                'taux_saisie' => $attendues > 0 ? round($saisies * 100 / $attendues, 1) : null,
            ];
        }

        $stTypes = $pdo->prepare(
            "SELECT type, ROUND(AVG(valeur), 2) AS moyenne, COUNT(*) AS nb
             FROM notes WHERE id_matiere IN ($phMat) GROUP BY type"
        );
        $stTypes->execute($idsMat);
        $evol = array_map(fn($r) => [
            'type' => $r['type'],
            'moyenne' => (float)$r['moyenne'],
            'nb' => (int)$r['nb'],
        ], $stTypes->fetchAll());

        $stAbs = $pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(duree_heures), 0) AS heures,
                    SUM(CASE WHEN statut_justificatif = 'non_justifiee' THEN 1 ELSE 0 END) AS non_justifiees,
                    SUM(CASE WHEN statut_justificatif = 'en_attente' THEN 1 ELSE 0 END) AS en_attente
             FROM absences WHERE id_matiere IN ($phMat)"
        );
        $stAbs->execute($idsMat);
        $abs = $stAbs->fetch() ?: [];

        Response::json([
            'role' => 'enseignant',
            'matieres' => $mats,
            'nb_etudiants' => $nbEtu,
            'moyennes_par_matiere' => $moyParMat,
            'evolution_evaluations' => $evol,
            'absences' => [
                'total' => (int)($abs['total'] ?? 0),
                'total_heures' => round((float)($abs['heures'] ?? 0), 2),
                'non_justifiees' => (int)($abs['non_justifiees'] ?? 0),
                'en_attente' => (int)($abs['en_attente'] ?? 0),
            ],
        ], 200);
    }

    private static function statsEtudiant(PDO $pdo, int $idEtu): void {
        $st = $pdo->prepare(
            "SELECT m.id AS id_matiere, m.intitule, m.coefficient, m.semestre,
                    ROUND(AVG(n.valeur), 2) AS moyenne_matiere, COUNT(n.id) AS nb_notes
             FROM notes n JOIN matieres m ON m.id = n.id_matiere
             WHERE n.id_etudiant = ?
             GROUP BY m.id, m.intitule, m.coefficient, m.semestre
             ORDER BY m.semestre, m.id"
        );
        $st->execute([$idEtu]);
        $lignes = $st->fetchAll();

        $somme = 0.0;
        $sommeCoef = 0.0;
        $parSem = [];
        foreach ($lignes as $l) {
            $coef = (float)$l['coefficient'];
            $moy = (float)$l['moyenne_matiere'];
            $somme += $moy * $coef;
            $sommeCoef += $coef;
            $sem = (int)$l['semestre'];
            if (!isset($parSem[$sem])) $parSem[$sem] = ['somme' => 0.0, 'coef' => 0.0];
            $parSem[$sem]['somme'] += $moy * $coef;
            $parSem[$sem]['coef'] += $coef;
        }
        $moyGen = $sommeCoef > 0 ? round($somme / $sommeCoef, 2) : null;

        $evolution = [];
        ksort($parSem);
        foreach ($parSem as $sem => $v) {
            $evolution[] = [
                'semestre' => $sem,
                'moyenne' => $v['coef'] > 0 ? round($v['somme'] / $v['coef'], 2) : null,
            ];
        }

        $stH = $pdo->prepare(
            "SELECT n.id, m.intitule AS matiere, m.semestre, m.coefficient, n.type, n.valeur
             FROM notes n JOIN matieres m ON m.id = n.id_matiere
             WHERE n.id_etudiant = ? ORDER BY m.semestre, m.id, n.type"
        );
        $stH->execute([$idEtu]);

        $nbBulletins = (int)$pdo->query("SELECT COUNT(*) FROM bulletins WHERE id_etudiant = " . $idEtu . " AND statut_publication = 'publie'")->fetchColumn();

        $stAbs = $pdo->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(duree_heures), 0) AS heures,
                    SUM(CASE WHEN statut_justificatif = 'validee' THEN 1 ELSE 0 END) AS validees,
                    SUM(CASE WHEN statut_justificatif = 'en_attente' THEN 1 ELSE 0 END) AS en_attente,
                    SUM(CASE WHEN statut_justificatif = 'non_justifiee' THEN 1 ELSE 0 END) AS non_justifiees
             FROM absences WHERE id_etudiant = ?"
        );
        $stAbs->execute([$idEtu]);
        $abs = $stAbs->fetch() ?: [];

        Response::json([
            'role' => 'etudiant',
            'moyenne_generale' => $moyGen,
            'mention' => $moyGen !== null ? MoyenneController::mention($moyGen) : null,
            'statut' => $moyGen !== null ? MoyenneController::statut($moyGen) : null,
            'nb_matieres' => count($lignes),
            'bulletins_publies' => $nbBulletins,
            'moyennes_par_matiere' => array_map(fn($r) => [
                'id_matiere' => (int)$r['id_matiere'],
                'matiere' => $r['intitule'],
                'coefficient' => (float)$r['coefficient'],
                'semestre' => (int)$r['semestre'],
                'moyenne' => (float)$r['moyenne_matiere'],
                'nb_notes' => (int)$r['nb_notes'],
            ], $lignes),
            'evolution_semestres' => $evolution,
            'historique_notes' => array_map(fn($r) => [
                'id' => (int)$r['id'],
                'matiere' => $r['matiere'],
                'semestre' => (int)$r['semestre'],
                'coefficient' => (float)$r['coefficient'],
                'type' => $r['type'],
                'valeur' => (float)$r['valeur'],
            ], $stH->fetchAll()),
            'absences' => [
                'total' => (int)($abs['total'] ?? 0),
                'total_heures' => round((float)($abs['heures'] ?? 0), 2),
                'validees' => (int)($abs['validees'] ?? 0),
                'en_attente' => (int)($abs['en_attente'] ?? 0),
                'non_justifiees' => (int)($abs['non_justifiees'] ?? 0),
            ],
        ], 200);
    }
}
