<?php
// Dados da lista de operações (listar_operacoes.php): situação de cada operação, filtros, ordem e resumo.
// "Aberto" segue a Cobrança (COBRANCA_STATUS_VENCIDOS). Teste: tests/operacoes_dados_test.php
require_once __DIR__ . '/cobranca_dados.php';

// Abas, na ordem da tela. A chave vai na URL (?situacao=).
const OPERACOES_SITUACOES = [
    'atrasada' => 'Atrasadas',
    'em_dia' => 'Em dia',
    'quitada' => 'Quitadas',
    'sem_parcelas' => 'Sem parcelas',
    'perda' => 'Perda',
];
// Ordem de "Situação" na ordenação: o que pede ação primeiro.
const OPERACOES_SITUACAO_PESO = ['atrasada' => 0, 'sem_parcelas' => 1, 'em_dia' => 2, 'perda' => 3, 'quitada' => 4];
const OPERACOES_ORDENS = ['id', 'situacao', 'pago', 'lucro', 'falta_receber'];
// Selo de cada situação nas listas: [classe do status-pill, ícone].
const OPERACOES_PILL = [
    'atrasada' => ['s-problema', 'exclamation-triangle-fill'],
    'em_dia' => ['s-aberto', 'clock'],
    'quitada' => ['s-concluida', 'check-circle-fill'],
    'sem_parcelas' => ['s-parcial', 'exclamation-circle'],
    'perda' => ['s-neutro', 'x-circle'],
];

/**
 * Todas as operações com os números das parcelas, numa consulta só.
 * shortcut: filtra, ordena e pagina em PHP; se passar de ~5 mil operações, levar situação e ordem para o SQL.
 */
function operacoes_buscar(PDO $pdo, string $hoje): array
{
    $abertos = "'" . implode("','", COBRANCA_STATUS_VENCIDOS) . "'";
    $restante = '(r.valor_original - r.valor_pago_parcial - COALESCE(r.valor_recebido, 0))'; // menos pagamentos parciais
    $stmt = $pdo->prepare(
        "SELECT o.id, o.cedente_id, o.tipo_operacao, o.data_operacao, o.taxa_mensal,
                o.total_original_calc, o.total_liquido_pago_calc, o.total_lucro_liquido_calc,
                COALESCE(o.cedente_id, (SELECT r2.sacado_id FROM recebiveis r2 WHERE r2.operacao_id = o.id ORDER BY r2.id LIMIT 1)) AS cliente_id,
                COALESCE(c.empresa, c.nome, (SELECT COALESCE(s2.empresa, s2.nome) FROM recebiveis r2
                    JOIN clientes s2 ON s2.id = r2.sacado_id WHERE r2.operacao_id = o.id ORDER BY r2.id LIMIT 1)) AS cliente_nome,
                COUNT(p.id) AS n_parcelas,
                COALESCE(SUM(p.status IN ('Recebido', 'Compensado')), 0) AS n_pagas,
                COALESCE(SUM(p.aberta), 0) AS n_abertas,
                COALESCE(SUM(p.aberta AND p.vencida), 0) AS n_atrasadas,
                COALESCE(SUM(p.status = 'Problema'), 0) AS n_problema,
                COALESCE(SUM(p.status = 'Perdido'), 0) AS n_perdidas,
                MIN(CASE WHEN p.aberta AND p.vencida THEN p.data_vencimento END) AS primeira_atrasada,
                MIN(CASE WHEN p.aberta AND NOT p.vencida THEN p.data_vencimento END) AS proxima,
                SUM(p.valor_aberto) AS falta_receber,
                SUM(CASE WHEN p.vencida THEN p.valor_aberto ELSE 0 END) AS atrasado
           FROM operacoes o
           LEFT JOIN clientes c ON c.id = o.cedente_id
           LEFT JOIN (
                SELECT r.id, r.operacao_id, r.status, r.data_vencimento,
                       r.status IN ($abertos) AS aberta,
                       r.data_vencimento < :hoje AS vencida,
                       CASE
                           WHEN r.status = 'Parcialmente Compensado' THEN COALESCE((SELECT cp.saldo_restante FROM compensacoes cp
                                WHERE cp.recebivel_compensado_id = r.id ORDER BY cp.data_compensacao DESC LIMIT 1), $restante)
                           WHEN r.status IN ($abertos) THEN $restante
                           ELSE 0
                       END AS valor_aberto
                  FROM recebiveis r
           ) p ON p.operacao_id = o.id
          GROUP BY o.id, c.empresa, c.nome
          ORDER BY o.id DESC"
    );
    $stmt->execute([':hoje' => $hoje]);
    return array_map(static fn(array $o): array => operacoes_preparar($o, $hoje), $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Converte a linha do banco em números e acrescenta a situação. Sem banco. */
function operacoes_preparar(array $o, string $hoje): array
{
    $op = [
        'id' => (int) $o['id'],
        'cliente_id' => $o['cliente_id'] !== null ? (int) $o['cliente_id'] : null,
        'cliente_nome' => trim((string) $o['cliente_nome']) !== '' ? (string) $o['cliente_nome'] : 'Sem cliente',
        'tipo_operacao' => $o['tipo_operacao'] === 'emprestimo' ? 'emprestimo' : 'antecipacao',
        'data' => substr((string) $o['data_operacao'], 0, 10),
        'taxa_mensal' => (float) $o['taxa_mensal'],
        'nominal' => (float) $o['total_original_calc'],
        'pago' => (float) $o['total_liquido_pago_calc'],
        'lucro' => $o['total_lucro_liquido_calc'] !== null ? (float) $o['total_lucro_liquido_calc'] : null,
        'falta_receber' => (float) $o['falta_receber'],
        'atrasado' => (float) $o['atrasado'],
        'n_parcelas' => (int) $o['n_parcelas'],
        'n_pagas' => (int) $o['n_pagas'],
        'primeira_atrasada' => $o['primeira_atrasada'],
        'proxima' => $o['proxima'],
    ];
    [$op['situacao'], $op['situacao_rotulo'], $op['situacao_detalhe']] = operacoes_situacao($o, $hoje);
    return $op;
}

/** [chave, rótulo, detalhe] — ex.: ['atrasada', '5 atrasadas', '0 de 5 pagas · desde 17/07/2026 · 158 dias']. */
function operacoes_situacao(array $o, string $hoje): array
{
    $n = (int) $o['n_parcelas'];
    $atrasadas = (int) $o['n_atrasadas'];
    $perdidas = (int) $o['n_perdidas'];
    if ($n === 0) {
        return ['sem_parcelas', 'Sem parcelas', 'cadastro incompleto'];
    }
    $pagas = (int) $o['n_pagas'] . " de {$n} pagas";
    $quando = $o['primeira_atrasada']
        ? 'desde ' . operacoes_data($o['primeira_atrasada']) . ' · ' . operacoes_dias($o['primeira_atrasada'], $hoje) . ' dias'
        : ($o['proxima'] ? 'próxima ' . operacoes_data($o['proxima']) : '');
    $detalhe = implode(' · ', array_filter([$pagas, $quando]));

    $nAtrasadas = $atrasadas . ($atrasadas === 1 ? ' atrasada' : ' atrasadas');
    if ((int) $o['n_problema'] > 0) {
        return ['atrasada', 'Com problema', $atrasadas > 0 ? "{$nAtrasadas} · {$detalhe}" : $detalhe];
    }
    if ($atrasadas > 0) {
        return ['atrasada', $nAtrasadas, $detalhe];
    }
    if ((int) $o['n_abertas'] > 0) {
        return ['em_dia', 'Em dia', $detalhe];
    }
    if ($perdidas > 0) {
        return ['perda', 'Perda', $perdidas . ($perdidas === 1 ? ' parcela perdida' : ' parcelas perdidas')];
    }
    return ['quitada', 'Quitada', ''];
}

function operacoes_data(string $ymd): string
{
    return date('d/m/Y', strtotime($ymd));
}

function operacoes_dias(string $de, string $ate): int
{
    return (int) (new DateTime($de))->diff(new DateTime($ate))->days;
}

/** [início, fim] em Y-m-d (ou null) para o período rápido do filtro. */
function operacoes_periodo(string $periodo, string $inicio, string $fim, string $hoje): array
{
    $t = strtotime($hoje);
    $valida = static function (string $d): ?string {
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt && $dt->format('Y-m-d') === $d ? $d : null;
    };
    switch ($periodo) {
        case 'hoje': return [$hoje, $hoje];
        case 'ontem': $d = date('Y-m-d', strtotime('-1 day', $t)); return [$d, $d];
        case 'ultimos_7_dias': return [date('Y-m-d', strtotime('-7 days', $t)), $hoje];
        case 'mes_atual': return [date('Y-m-01', $t), date('Y-m-t', $t)];
        case 'mes_passado': $m = strtotime('first day of last month', $t); return [date('Y-m-01', $m), date('Y-m-t', $m)];
        case 'custom': return [$valida($inicio), $valida($fim)];
    }
    return [null, null];
}

/**
 * $f: busca (nº ou nome), cliente_id, situacao, tipos[], valor_min/valor_max (pago ao cliente), data_inicio/data_fim.
 * Mantém a ordem de entrada.
 */
function operacoes_filtrar(array $ops, array $f): array
{
    $busca = ltrim(trim((string) ($f['busca'] ?? '')), '#');
    return array_values(array_filter($ops, static function (array $o) use ($f, $busca): bool {
        if ($busca !== '' && !(ctype_digit($busca) && $o['id'] === (int) $busca) && mb_stripos($o['cliente_nome'], $busca) === false) {
            return false;
        }
        if (!empty($f['cliente_id']) && $o['cliente_id'] !== (int) $f['cliente_id']) {
            return false;
        }
        if (!empty($f['situacao']) && $o['situacao'] !== $f['situacao']) {
            return false;
        }
        if (!empty($f['tipos']) && !in_array($o['tipo_operacao'], $f['tipos'], true)) {
            return false;
        }
        if (!empty($f['valor_min']) && $o['pago'] < (float) $f['valor_min']) {
            return false;
        }
        if (!empty($f['valor_max']) && $o['pago'] > (float) $f['valor_max']) {
            return false;
        }
        if (!empty($f['data_inicio']) && $o['data'] < $f['data_inicio']) {
            return false;
        }
        return empty($f['data_fim']) || $o['data'] <= $f['data_fim'];
    }));
}

/** Ordena por uma de OPERACOES_ORDENS; empate fica pelo número mais novo. Devolve cópia. */
function operacoes_ordenar(array $ops, string $coluna, string $dir): array
{
    $coluna = in_array($coluna, OPERACOES_ORDENS, true) ? $coluna : 'id';
    $sinal = $dir === 'asc' ? 1 : -1;
    $chave = static function (array $o) use ($coluna) {
        switch ($coluna) {
            case 'situacao': return [OPERACOES_SITUACAO_PESO[$o['situacao']], $o['primeira_atrasada'] ?? $o['proxima'] ?? '9999'];
            case 'pago': return [$o['pago']];
            case 'lucro': return [$o['lucro'] ?? 0.0];
            case 'falta_receber': return [$o['falta_receber']];
        }
        return [$o['id']];
    };
    usort($ops, static fn(array $a, array $b): int => ($sinal * ($chave($a) <=> $chave($b))) ?: $b['id'] <=> $a['id']);
    return $ops;
}

/** Números do topo (sobre as operações mostradas). */
function operacoes_resumo(array $ops): array
{
    $soma = static fn(string $campo): float => (float) array_sum(array_map(static fn($o) => $o[$campo] ?? 0, $ops));
    return [
        'falta_receber' => $soma('falta_receber'),
        'atrasado' => $soma('atrasado'),
        'n_atrasadas' => count(array_filter($ops, static fn($o) => $o['situacao'] === 'atrasada')),
        'pago' => $soma('pago'),
        'nominal' => $soma('nominal'),
        'lucro' => $soma('lucro'),
    ];
}

/** Quantas operações em cada aba (todas as chaves, mesmo zeradas). */
function operacoes_contar_situacoes(array $ops): array
{
    $n = array_fill_keys(array_keys(OPERACOES_SITUACOES), 0);
    foreach ($ops as $o) {
        $n[$o['situacao']]++;
    }
    return $n;
}
