<?php
$base = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
$sqlite = $base . DIRECTORY_SEPARATOR . 'gestion_notes.sqlite';
$dossier = $base . DIRECTORY_SEPARATOR . 'backups';
if (!is_file($sqlite)) {
    fwrite(STDERR, "Base introuvable : $sqlite\n");
    exit(1);
}
if (!is_dir($dossier)) mkdir($dossier, 0775, true);
$destination = $dossier . DIRECTORY_SEPARATOR . 'gestion_notes_' . date('Ymd_His')
             . '_' . substr(md5(uniqid('', true)), 0, 6) . '.sqlite';
$pdo = new PDO('sqlite:' . $sqlite);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('VACUUM INTO ' . $pdo->quote($destination));
echo 'BACKUP=' . $destination . PHP_EOL;
echo 'SIZE=' . filesize($destination) . PHP_EOL;
