<?php
class Enseignant {
    // Matière principale enseignée par un enseignant (rétrocompatibilité)
    public static function matiere(PDO $pdo, int $idEnseignant): ?array {
        $st = $pdo->prepare("SELECT m.id, m.intitule, m.coefficient, m.niveau, m.semestre
                             FROM personnel p JOIN matieres m ON m.id = p.id_matiere
                             WHERE p.id = ? AND p.role = 'enseignant'");
        $st->execute([$idEnseignant]);
        $m = $st->fetch();
        if (!$m) {
            $liste = self::matieres($pdo, $idEnseignant);
            return $liste[0] ?? null;
        }
        $m['id'] = (int)$m['id'];
        $m['semestre'] = (int)$m['semestre'];
        $m['coefficient'] = (float)$m['coefficient'];
        return $m;
    }

    // Toutes les affectations actives d'un enseignant (table affectations_enseignants + personnel.id_matiere)
    public static function matieres(PDO $pdo, int $idEnseignant): array {
        $st = $pdo->prepare(
            "SELECT DISTINCT m.id, m.intitule, m.coefficient, m.niveau, m.semestre,
                    COALESCE(ae.classe, m.niveau) AS classe, ae.groupe_id, g.nom AS groupe_nom
             FROM affectations_enseignants ae
             JOIN matieres m ON m.id = ae.id_matiere
             LEFT JOIN groupes g ON g.id = ae.groupe_id
             WHERE ae.id_enseignant = ? AND ae.actif = 1 AND m.actif = 1
             ORDER BY m.niveau, m.semestre, m.id"
        );
        $st->execute([$idEnseignant]);
        $rows = $st->fetchAll();

        if (!$rows) {
            $st2 = $pdo->prepare(
                "SELECT m.id, m.intitule, m.coefficient, m.niveau, m.semestre, m.niveau AS classe, NULL AS groupe_id, NULL AS groupe_nom
                 FROM personnel p JOIN matieres m ON m.id = p.id_matiere
                 WHERE p.id = ? AND p.role = 'enseignant'"
            );
            $st2->execute([$idEnseignant]);
            $rows = $st2->fetchAll();
        }

        return array_map(fn($r) => [
            'id' => (int)$r['id'],
            'intitule' => $r['intitule'],
            'coefficient' => (float)$r['coefficient'],
            'niveau' => $r['niveau'],
            'semestre' => (int)$r['semestre'],
            'classe' => $r['classe'],
            'groupe_id' => $r['groupe_id'] !== null ? (int)$r['groupe_id'] : null,
            'groupe_nom' => $r['groupe_nom'],
        ], $rows);
    }

    public static function enseigneMatiere(PDO $pdo, int $idEnseignant, int $idMatiere): bool {
        foreach (self::matieres($pdo, $idEnseignant) as $m) {
            if ($m['id'] === $idMatiere) return true;
        }
        return false;
    }

    public static function niveauxAutorises(PDO $pdo, int $idEnseignant): array {
        $niveaux = [];
        foreach (self::matieres($pdo, $idEnseignant) as $m) {
            $niveaux[$m['classe']] = true;
        }
        return array_keys($niveaux);
    }
}
