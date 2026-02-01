<?php
header('Content-Type: application/json; charset=utf-8');
require_once "db.php";

try {
    $inicio = $_GET["inicio"] ?? null;
    $fim    = $_GET["fim"] ?? null;
    $loja   = $_GET["loja"] ?? null;
    if ($loja === "") $loja = null;

    // maior data com dados
    $stmtMax = $pdo->query("SELECT MAX(data) AS max_data FROM maxior");
    $maxRow  = $stmtMax->fetch(PDO::FETCH_ASSOC);
    $maxData = $maxRow["max_data"] ?? null;

    if (!$maxData && !$fim) {
        echo json_encode([
            "status" => "OK",
            "acumulado_periodo" => 0,
            "meta_ouro" => 0,
            "meta_diamante" => 0,
            "perc_meta_ouro" => 0,
            "perc_meta_diamante" => 0,
            "ticket_medio" => 0,
            "total_vendas" => 0,
            "total_quantidade" => 0,
            "total_oportunidades" => 0,
            "inicio_usado" => null,
            "fim_usado" => null,
            "loja_usada" => $loja ?? "TODAS",
            "meta_mes_ref" => null
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$fim) $fim = substr($maxData, 0, 10);

    // se não veio inicio, calcula mês comercial (26 a 25) baseado no fim
    if (!$inicio) {
        $dtFim = new DateTime($fim);
        $dia = (int)$dtFim->format('d');

        if ($dia >= 26) {
            $inicio = $dtFim->format('Y-m-') . '26';
        } else {
            $dtFim->modify('first day of this month');
            $dtFim->modify('-1 month');
            $inicio = $dtFim->format('Y-m-') . '26';
        }
    }

    $sql = "
    SET NOCOUNT ON;

    DECLARE @Inicio DATE = :inicio;
    DECLARE @Fim    DATE = :fim;
    DECLARE @Loja   VARCHAR(10) = :loja;

    -- ✅ Normaliza filtro de loja (se passar M06, trata como BOU)
    DECLARE @LojaNormalizada VARCHAR(10) =
        CASE WHEN @Loja = 'M06' THEN 'BOU' ELSE @Loja END;

    -- ✅ Descobre a DATA FINAL do mês comercial (sempre dia 25)
    DECLARE @FimComercial DATE =
        CASE
          WHEN DAY(@Fim) <= 25 THEN @Fim
          ELSE DATEFROMPARTS(YEAR(DATEADD(MONTH, 1, @Fim)), MONTH(DATEADD(MONTH, 1, @Fim)), 25)
        END;

    -- ✅ MetaRef = mês da data FINAL comercial (primeiro dia do mês do @FimComercial)
    DECLARE @MetaRef DATE = DATEFROMPARTS(YEAR(@FimComercial), MONTH(@FimComercial), 1);
    DECLARE @MetaMesInicio DATE = @MetaRef;
    DECLARE @MetaMesFim    DATE = DATEADD(MONTH, 1, @MetaMesInicio);

    ;WITH vendas AS (
        SELECT
            COALESCE(SUM(
                COALESCE(
                    TRY_CONVERT(DECIMAL(18,2), valor),
                    TRY_CONVERT(DECIMAL(18,2),
                        REPLACE(REPLACE(CONVERT(VARCHAR(60), valor), '.', ''), ',', '.')
                    )
                )
            ), 0) AS total_valor,

            COALESCE(SUM(TRY_CONVERT(INT, vendas)), 0)       AS total_vendas,
            COALESCE(SUM(TRY_CONVERT(INT, quantidade)), 0)   AS total_quantidade,
            COALESCE(SUM(TRY_CONVERT(INT, oportunidade)), 0) AS total_oportunidades
        FROM maxior
        WHERE data BETWEEN @Inicio AND @Fim
          AND (
              @LojaNormalizada IS NULL
              OR (CASE WHEN loja = 'M06' THEN 'BOU' ELSE loja END) = @LojaNormalizada
          )
    ),
    metas AS (
        SELECT
            COALESCE(SUM(
                COALESCE(
                    TRY_CONVERT(DECIMAL(18,2), metaOuro),
                    TRY_CONVERT(DECIMAL(18,2),
                        REPLACE(REPLACE(CONVERT(VARCHAR(60), metaOuro), '.', ''), ',', '.')
                    )
                )
            ), 0) AS meta_ouro,

            COALESCE(SUM(
                COALESCE(
                    TRY_CONVERT(DECIMAL(18,2), metaDiamante),
                    TRY_CONVERT(DECIMAL(18,2),
                        REPLACE(REPLACE(CONVERT(VARCHAR(60), metaDiamante), '.', ''), ',', '.')
                    )
                )
            ), 0) AS meta_diamante
        FROM meta
        WHERE data >= @MetaMesInicio
          AND data <  @MetaMesFim
          AND (
              @LojaNormalizada IS NULL
              OR LTRIM(RTRIM(loja)) = @LojaNormalizada
          )
    )
    SELECT
        v.total_valor AS acumulado_periodo,
        m.meta_ouro,
        m.meta_diamante,
        CASE WHEN m.meta_ouro = 0 THEN 0
             ELSE CAST((v.total_valor / m.meta_ouro) * 100 AS DECIMAL(10,2))
        END AS perc_meta_ouro,
        CASE WHEN m.meta_diamante = 0 THEN 0
             ELSE CAST((v.total_valor / m.meta_diamante) * 100 AS DECIMAL(10,2))
        END AS perc_meta_diamante,
        CASE WHEN v.total_vendas = 0 THEN 0
             ELSE CAST(v.total_valor / v.total_vendas AS DECIMAL(18,2))
        END AS ticket_medio,
        v.total_vendas,
        v.total_quantidade,
        v.total_oportunidades,
        CONVERT(VARCHAR(10), @MetaMesInicio, 120) AS meta_mes_ref,
        CONVERT(VARCHAR(10), @FimComercial, 120) AS fim_comercial
    FROM vendas v
    CROSS JOIN metas m;
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ":inicio" => $inicio,
        ":fim"    => $fim,
        ":loja"   => $loja
    ]);

    $out = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$out) {
        echo json_encode([
            "status" => "ERRO",
            "msg" => "Query não retornou linhas",
            "inicio_usado" => $inicio,
            "fim_usado" => $fim,
            "loja_usada" => $loja ?? "TODAS"
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $out["status"] = "OK";
    $out["inicio_usado"] = $inicio;
    $out["fim_usado"]    = $fim;
    $out["loja_usada"]   = $loja ?? "TODAS";

    echo json_encode($out, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "ERRO",
        "msg" => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
