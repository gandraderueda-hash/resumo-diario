<?php
$server   = "localhost,1433";   // ajuste se for IP
$database = "resumodiario";
$user     = "sa";               // ajuste
$pass     = "@Rueda5583";        // ajuste

$pdo = new PDO(
    "sqlsrv:Server=$server;Database=$database;TrustServerCertificate=true",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
