<?php
// Dados da tela de cobrança (cobranca.php): parcelas vencidas em aberto + agrupamentos.
// Teste: tests/cobranca_dados_test.php
require_once __DIR__ . '/funcoes_perda.php';
require_once __DIR__ . '/funcoes_calculo_central.php';

const COBRANCA_STATUS_VENCIDOS = ['Em Aberto', 'Problema', 'Parcialmente Compensado'];
const COBRANCA_FAIXAS = ['1-30' => [1, 30], '31-60' => [31, 60], '61-90' => [61, 90], '90+' => [91, null]];

// Nº da parcela dentro da operação (ordem de vencimento, desempate por id).
const SQL_NUMERO_PARCELA = "(SELECT COUNT(*) FROM recebiveis rn WHERE rn.operacao_id = r.operacao_id
    AND (rn.data_vencimento < r.data_vencimento OR (rn.data_vencimento = r.data_vencimento AND rn.id <= r.id)))";
const SQL_TOTAL_PARCELAS = "(SELECT COUNT(*) FROM recebiveis rt WHERE rt.operacao_id = r.operacao_id)";

function cobranca_faixa(string $faixa): ?array
{
    return COBRANCA_FAIXAS[$faixa] ?? null;
}

/** "nunca", "hoje", "ontem", "há N dias" — quando foi a última cobrança. */
function cobranca_quando(?string $dataHora, ?string $hoje = null): string
{
    if (empty($dataHora)) {
        return 'nunca';
    }
    $dias = (int) (new DateTime(substr($dataHora, 0, 10)))->diff(new DateTime($hoje ?? date('Y-m-d')))->days;
    return $dias === 0 ? 'hoje' : ($dias === 1 ? 'ontem' : "há {$dias} dias");
}

/**
 * Parcelas vencidas e em aberto. $f: faixa ('1-30'...), tipo ('emprestimo'|'antecipacao'), busca, sacado_id.
 * Cada linha ganha valor_atual (multa + juros de hoje).
 */
function cobranca_buscar_vencidos(PDO $pdo, array $f = []): array
{
    $marcas = implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
    $where = ["r.status IN ($marcas)", 'r.data_vencimento < CURDATE()'];
    $params = COBRANCA_STATUS_VENCIDOS;

    if ($faixa = cobranca_faixa((string) ($f['faixa'] ?? ''))) {
        $where[] = 'DATEDIFF(CURDATE(), r.data_vencimento) >= ?';
        $params[] = $faixa[0];
        if ($faixa[1] !== null) {
            $where[] = 'DATEDIFF(CURDATE(), r.data_vencimento) <= ?';
            $params[] = $faixa[1];
        }
    }
    if (in_array($f['tipo'] ?? '', ['emprestimo', 'antecipacao'], true)) {
        $where[] = 'o.tipo_operacao = ?';
        $params[] = $f['tipo'];
    }
    if (!empty($f['sacado_id'])) {
        $where[] = 'r.sacado_id = ?';
        $params[] = (int) $f['sacado_id'];
    }
    $busca = trim((string) ($f['busca'] ?? ''));
    if ($busca !== '') {
        $where[] = '(COALESCE(s.empresa, s.nome) LIKE ? OR COALESCE(c.empresa, c.nome) LIKE ? OR r.operacao_id = ?)';
        array_push($params, "%{$busca}%", "%{$busca}%", (int) $busca);
    }

    // valor_original aqui = saldo em aberto (contrato menos pagamentos parciais): é o que se cobra
    $sql = "SELECT r.id, r.operacao_id, r.sacado_id, (r.valor_original - r.valor_pago_parcial) AS valor_original, r.data_vencimento, r.status,
                   o.tipo_operacao, o.cedente_id,
                   COALESCE(s.empresa, s.nome) AS devedor_nome, s.whatsapp, s.telefone,
                   COALESCE(c.empresa, c.nome) AS cedente_nome,
                   DATEDIFF(CURDATE(), r.data_vencimento) AS dias_atraso,
                   " . SQL_CAPITAL_RECEBIVEL . " AS capital,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela,
                   " . SQL_TOTAL_PARCELAS . " AS total_parcelas,
                   (SELECT MAX(w.criado_em) FROM whatsapp_envios w WHERE w.recebivel_id = r.id AND w.tipo NOT IN ('auto_recibo', 'auto_vespera') AND (w.http_code IS NULL OR w.http_code = 200)) AS ultima_cobranca
              FROM recebiveis r
              JOIN operacoes o ON o.id = r.operacao_id
              LEFT JOIN clientes s ON s.id = r.sacado_id
              LEFT JOIN clientes c ON c.id = o.cedente_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY r.data_vencimento ASC, r.id ASC";
    // shortcut: sem paginação (carteira vencida é pequena); paginar se passar de alguns milhares.
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $linhas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $l['valor_original'] = (float) $l['valor_original'];
        $l['capital'] = (float) $l['capital'];
        $l['dias_atraso'] = (int) $l['dias_atraso'];
        $l['valor_atual'] = (float) calcularValorCorrigido($l['valor_original'], $l['data_vencimento'])['valor_corrigido'];
        $l['telefone_cobranca'] = $l['whatsapp'] ?: $l['telefone'];
        $linhas[] = $l;
    }
    return $linhas;
}

/** Agrupa por devedor (sacado_id) ou operação (operacao_id). Maior valor atual primeiro. */
function cobranca_agrupar(array $linhas, string $campo): array
{
    $grupos = [];
    foreach ($linhas as $l) {
        $k = $l[$campo];
        $g = $grupos[$k] ?? ['chave' => $k, 'linhas' => [], 'qtd' => 0, 'total_original' => 0.0,
            'total_atual' => 0.0, 'capital' => 0.0, 'dias_max' => 0, 'ultima_cobranca' => null];
        $g['linhas'][] = $l;
        $g['qtd']++;
        $g['total_original'] += $l['valor_original'];
        $g['total_atual'] += $l['valor_atual'];
        $g['capital'] += $l['capital'] ?? 0.0;
        $g['dias_max'] = max($g['dias_max'], $l['dias_atraso'] ?? 0);
        if (!empty($l['ultima_cobranca']) && $l['ultima_cobranca'] > (string) $g['ultima_cobranca']) {
            $g['ultima_cobranca'] = $l['ultima_cobranca'];
        }
        $grupos[$k] = $g;
    }
    usort($grupos, static fn($a, $b) => $b['total_atual'] <=> $a['total_atual']);
    return $grupos;
}

/** Perdas marcadas no mês corrente (capital), para a faixa de KPIs. */
function cobranca_perdas_mes(PDO $pdo): float
{
    return (float) $pdo->query("SELECT COALESCE(SUM(" . SQL_CAPITAL_RECEBIVEL . "), 0)
        FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
        WHERE r.status = 'Perdido' AND r.data_perda >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
}
