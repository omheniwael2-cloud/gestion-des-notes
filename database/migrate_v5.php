<?php
require_once __DIR__ . '/../backend/core/Env.php';
require_once __DIR__ . '/../backend/core/Response.php';
require_once __DIR__ . '/../backend/config/Database.php';
require_once __DIR__ . '/../backend/core/Schema.php';

Env::load(__DIR__ . '/../.env');
$pdo = Database::getConnection();
Schema::assurer($pdo);

$tables = ['etudiants', 'matieres', 'personnel', 'notes', 'notifications', 'annees_universitaires', 'groupes', 'inscriptions_academiques', 'affectations_enseignants', 'bulletins', 'absences', 'historique_notes', 'journal_audit'];
foreach ($tables as $t) {
    echo $t . '=' . $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn() . PHP_EOL;
}
echo "MIGRATION_V5_OK\n";
