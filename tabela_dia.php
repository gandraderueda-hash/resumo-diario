<?php
header('Content-Type: application/json; charset=utf-8');
require_once "db.php";

$dia  = $_GET["dia"] ?? null;
$loja = $_GET["loja"] ?? null;

if ($loja === "") $loja = null;

// Se não vier dia, pega o último dia com dados em maxior
if (!$dia) {
    $stmtMax = $pdo->query("SELECT MAX(data) AS max_data FROM maxior");
    $maxRow = $stmtMax->fetch(PDO::FETCH_ASSOC);
    $maxData = $maxRow["max_data"] ?? null;
    if (!$maxData) {
        echo json_encode([], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $dia = substr($maxData, 0, 10);
}

$sql = "
DECLARE @Dia  DATE = :dia;
DECLARE @Loja VARCHAR(10) = :loja;

;WITH base AS (
    SELECT
        loja,
        COALESCE(SUM(TRY_CONVERT(DECIMAL(18,2), REPLACE(valor, ',', '.'))), 0) AS Valor,
        COALESCE(SUM(TRY_CONVERT(INT, quantidade)), 0)                          AS Quantidade,
        COALESCE(SUM(TRY_CONVERT(INT, vendas)), 0)                              AS Vendas,
        COALESCE(SUM(TRY_CONVERT(INT, oportunidade)), 0)                        AS Oportunidades
    FROM maxior
    WHERE data = @Dia
      AND (@Loja IS NULL OR loja = @Loja)
    GROUP BY loja
),
meta_mes AS (
    SELECT
        loja,
        CAST(TRY_CONVERT(DECIMAL(18,2), REPLACE(metaOuro, ',', '.')) / NULLIF(DAY(EOMONTH(data)), 0) AS DECIMAL(18,2)) AS MetaDiaria
    FROM meta
    WHERE YEAR(data)  = YEAR(@Dia)
      AND MONTH(data) = MONTH(@Dia)
)
SELECT
    b.loja AS Loja,
    b.Valor,
    b.Quantidade,
    b.Vendas,
    b.Oportunidades,
    COALESCE(m.MetaDiaria, 0) AS MetaDiaria,
    CASE WHEN COALESCE(m.MetaDiaria, 0) = 0 THEN 0
         ELSE CAST((b.Valor / m.MetaDiaria) * 100 AS DECIMAL(10,2))
    END AS PercMetaDia
FROM base b
LEFT JOIN meta_mes m ON m.loja = b.loja
ORDER BY b.loja;
";

$stmt = $pdo->prepare($sql);
$stmt->execute([":dia" => $dia, ":loja" => $loja]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// incluo no final um “meta” pra debug se precisar
echo json_encode([
    "dia_usado" => $dia,
    "loja_usada" => $loja ?? "TODAS",
    "rows" => $rows
], JSON_UNESCAPED_UNICODE);
