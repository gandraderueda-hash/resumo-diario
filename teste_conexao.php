<?php
header('Content-Type: application/json; charset=utf-8');

$server   = "localhost,1433"; // exemplo: "localhost\\SQLEXPRESS" ou "192.168.0.10"
$database = "resumodiario";
$user     = "sa";  // exemplo: "sa"
$pass     = "@Rueda5583";

try {
    $pdo = new PDO(
        "sqlsrv:Server=$server;Database=$database;TrustServerCertificate=true",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $stmt = $pdo->query("SELECT TOP 1 loja, data, valor FROM maxior ORDER BY data DESC");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        "status" => "OK",
        "conectou" => true,
        "exemplo" => $row
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "ERRO",
        "conectou" => false,
        "msg" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}