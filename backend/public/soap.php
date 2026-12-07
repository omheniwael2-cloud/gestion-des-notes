<?php
require_once __DIR__ . '/../core/Env.php';
require_once __DIR__ . '/../core/Response.php';
require_once __DIR__ . '/../core/SoapGateway.php';
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e) {
    error_log((string)$e);
    SoapGateway::fault('Erreur serveur (détails dans la console du serveur PHP)', 500);
});
Env::load(__DIR__ . '/../../.env');
Response::corsSoap();
SoapGateway::traiter();