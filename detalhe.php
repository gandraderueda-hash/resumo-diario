<?php
header('Content-Type: application/json; charset=utf-8');
require_once "db.php";

try {
    $inicio = $_GET["inicio"] ?? null; // YYYY-MM-DD
    $fim    = $_GET["fim"] ?? null;    // YYYY-MM-DD
    $loja   = $_GET["loja"] ?? null;   // ex: BOU, CNO... ou vazio para todas
    if ($loja === "") $loja = null;

    if (!$inicio || !$fim) {
        http_response_code(400);
        echo json_encode(["status"=>"ERRO","msg"=>"Parâmetros inicio e fim são obrigatórios"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $sql = "
    SET NOCOUNT ON;

    DECLARE @Inicio DATE = :inicio;
    DECLARE @Fim    DATE = :fim;
    DECLARE @Loja   VARCHAR(10) = :loja;

    DECLARE @LojaNormalizada VARCHAR(10) =
        CASE WHEN @Loja = 'M06' THEN 'BOU' ELSE @Loja END;

    ;WITH base AS (
        SELECT
            data,
            CASE WHEN loja = 'M06' THEN 'BOU' ELSE loja END AS loja,
            COALESCE(
                TRY_CONVERT(DECIMAL(18,2), valor),
                TRY_CONVERT(DECIMAL(18,2),
                    REPLACE(REPLACE(CONVERT(VARCHAR(60), valor), '.', ''), ',', '.')
                )
            ) AS valor_num,
            COALESCE(TRY_CONVERT(INT, quantidade), 0) AS quantidade,
            COALESCE(TRY_CONVERT(INT, vendas), 0) AS vendas,
            COALESCE(TRY_CONVERT(INT, oportunidade), 0) AS oportunidades
        FROM maxior
        WHERE data BETWEEN @Inicio AND @Fim
          AND (
              @LojaNormalizada IS NULL
              OR (CASE WHEN loja = 'M06' THEN 'BOU' ELSE loja END) = @LojaNormalizada
          )
    )
    SELECT
        CONVERT(VARCHAR(10), data, 120) AS data,
        loja,
        COALESCE(valor_num, 0) AS valor,
        quantidade,
        vendas,
        oportunidades
    FROM base
    ORDER BY data DESC, loja ASC;
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ":inicio" => $inicio,
        ":fim"    => $fim,
        ":loja"   => $loja
    ]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "status" => "OK",
        "inicio" => $inicio,
        "fim"    => $fim,
        "loja"   => $loja ?? "TODAS",
        "linhas" => $rows
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(["status"=>"ERRO","msg"=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
}
