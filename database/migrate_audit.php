<?php
// Migration corrective idempotente : garantit la présence de journal_audit (et du schéma v5)
// avec toutes les colonnes attendues par Audit::log() sans supprimer ni réinitialiser aucune table.
require_once __DIR__ . '/../backend/core/Env.php';
require_once __DIR__ . '/../backend/core/Response.php';
require_once __DIR__ . '/../backend/config/Database.php';
require_once __DIR__ . '/../backend/core/Schema.php';

Env::load(__DIR__ . '/../.env');
$pdo = Database::getConnection();
Schema::assurer($pdo, true);

$attendues = ['id', 'acteur_role', 'acteur_id', 'acteur_nom', 'action', 'cible_type', 'cible_id', 'details', 'ip', 'created_at'];
$driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
if ($driver === 'sqlite') {
    $cols = array_map(fn($r) => $r['name'], $pdo->query('PRAGMA table_info(journal_audit)')->fetchAll(PDO::FETCH_ASSOC));
} else {
    $st = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_name = 'journal_audit'");
    $st->execute();
    $cols = $st->fetchAll(PDO::FETCH_COLUMN);
}

$manquantes = array_diff($attendues, $cols);
if (!empty($manquantes)) {
    fwrite(STDERR, 'Colonnes manquantes dans journal_audit : ' . implode(', ', $manquantes) . PHP_EOL);
    exit(1);
}

echo 'journal_audit_cols=' . implode(',', $cols) . PHP_EOL;
echo 'journal_audit_rows=' . $pdo->query('SELECT COUNT(*) FROM journal_audit')->fetchColumn() . PHP_EOL;
echo 'MIGRATION_AUDIT_OK' . PHP_EOL;
