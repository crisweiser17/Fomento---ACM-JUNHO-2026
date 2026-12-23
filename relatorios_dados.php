<?php
// Regras dos relatórios (Relatório Geral e Fechamento Mensal) sem HTML.
// "Em aberto" e "vencido" seguem a Home e a Cobrança (mesmo status e mesmo saldo), para os números baterem.
// Teste: tests/relatorios_dados_test.php
require_once __DIR__ . '/home_dados.php'; // SQL_VALOR_ABERTO, COBRANCA_STATUS_VENCIDOS, COBRANCA_FAIXAS
require_once __DIR__ . '/recebiveis_dados.php';

const RELATORIO_TOP_DEVEDORES = 5;
// Capital adiantado da parcela inteira (precisa de JOIN operacoes o). Parcela antiga sem valor_liquido_calc
// rateia o líquido da operação pela face, igual a SQL_CAPITAL_RECEBIVEL (que desconta os parciais).
const SQL_CAPITAL_CONTRATO = 'COALESCE(r.valor_liquido_calc, r.valor_original * o.total_liquido_pago_calc / NULLIF(o.total_original_calc, 0), r.valor_original)';

/**
 * Período do filtro: ['ini', 'fim', 'prev_ini', 'prev_fim'] ou null para "tudo".
 * Período em andamento compara com o mesmo trecho do anterior (1 a 23/11 contra 1 a 23/12), não com ele inteiro.
 */
function relatorio_periodo(string $period, string $hoje): ?array
{
    $h = new DateTimeImmutable($hoje);
    $f = static fn(DateTimeImmutable $d) => $d->format('Y-m-d');
    switch ($period) {
        case 'this_month':
            return relatorio_periodo_mes((int) $h->format('n'), (int) $h->format('Y'), $hoje, true);
        case 'last_month':
            $m = $h->modify('first day of last month');
            return relatorio_periodo_mes((int) $m->format('n'), (int) $m->format('Y'), $hoje);
        case 'last_30':
        case 'last_90':
            $dias = $period === 'last_30' ? 30 : 90;
            return ['ini' => $f($h->modify("-$dias days")), 'fim' => $hoje,
                'prev_ini' => $f($h->modify('-' . (2 * $dias) . ' days')), 'prev_fim' => $f($h->modify('-' . ($dias + 1) . ' days'))];
        case 'this_year':
            $ano = (int) $h->format('Y');
            $prevFim = $h->modify('-1 year');
            return ['ini' => "$ano-01-01", 'fim' => "$ano-12-31", 'prev_ini' => ($ano - 1) . '-01-01', 'prev_fim' => $f($prevFim)];
        default:
            return null;
    }
}

/**
 * Um mês do calendário. Mês corrente: vai até hoje (ou até o fim, com $mesInteiro) e compara com o mesmo trecho
 * do mês anterior; mês fechado compara com o anterior inteiro.
 */
function relatorio_periodo_mes(int $mes, int $ano, string $hoje, bool $mesInteiro = false): array
{
    $ini = new DateTimeImmutable(sprintf('%04d-%02d-01', $ano, $mes));
    $fim = $ini->modify('last day of this month');
    $prevIni = $ini->modify('first day of last month');
    $prevFim = $prevIni->modify('last day of this month');
    $emAndamento = $hoje >= $ini->format('Y-m-d') && $hoje <= $fim->format('Y-m-d');
    if ($emAndamento) {
        $dia = (int) substr($hoje, 8, 2);
        $prevFim = $prevIni->setDate((int) $prevIni->format('Y'), (int) $prevIni->format('n'), min($dia, (int) $prevFim->format('t')));
    }
    return [
        'ini' => $ini->format('Y-m-d'),
        'fim' => $emAndamento && !$mesInteiro ? $hoje : $fim->format('Y-m-d'),
        'prev_ini' => $prevIni->format('Y-m-d'),
        'prev_fim' => $prevFim->format('Y-m-d'),
    ];
}

function relatorio_pct(float $parte, float $todo): float
{
    return $todo > 0 ? $parte / $todo * 100 : 0.0;
}

/** Variação % contra o anterior; null sem base (a tela mostra "novo" ou "sem ref."). */
function relatorio_variacao(float $atual, float $anterior): ?float
{
    return $anterior != 0.0 ? ($atual - $anterior) / abs($anterior) * 100 : null;
}

/** Caixa disponível: sempre desde o início (lucro de toda a vida − tudo que saiu). */
function relatorio_caixa(float $lucroTotal, float $despesas, float $distribuido, float $perdas): float
{
    return $lucroTotal - $despesas - $distribuido - $perdas;
}

/**
 * Parcelas vencidas (devedor_id, devedor_nome, dias_atraso, aberto[, capital, tipo_operacao]) viram
 * total, faixas da Cobrança (todas, na ordem) e os maiores devedores em atraso.
 */
function relatorio_resumo_atraso(array $vencidos): array
{
    $faixas = array_fill_keys(array_keys(COBRANCA_FAIXAS), 0.0);
    $devedores = [];
    $porTipo = [];
    foreach ($vencidos as $l) {
        $aberto = (float) $l['aberto'];
        $dias = (int) $l['dias_atraso'];
        foreach (COBRANCA_FAIXAS as $faixa => [$de, $ate]) {
            if ($dias >= $de && ($ate === null || $dias <= $ate)) {
                $faixas[$faixa] += $aberto;
            }
        }
        $d = $devedores[$l['devedor_id']] ?? ['devedor_id' => (int) $l['devedor_id'], 'devedor_nome' => $l['devedor_nome'], 'total' => 0.0, 'qtd' => 0, 'maior_atraso' => 0];
        $devedores[$l['devedor_id']] = array_merge($d, ['total' => $d['total'] + $aberto, 'qtd' => $d['qtd'] + 1, 'maior_atraso' => max($d['maior_atraso'], $dias)]);
        if (isset($l['tipo_operacao'])) {
            $t = $porTipo[$l['tipo_operacao']] ?? ['aberto' => 0.0, 'capital' => 0.0];
            $porTipo[$l['tipo_operacao']] = ['aberto' => $t['aberto'] + $aberto, 'capital' => $t['capital'] + (float) ($l['capital'] ?? 0)];
        }
    }
    usort($devedores, static fn($a, $b) => $b['total'] <=> $a['total']);
    return [
        'total' => round((float) array_sum(array_column($vencidos, 'aberto')), 2),
        'qtd' => count($vencidos),
        'devedores_qtd' => count($devedores),
        'faixas' => array_map(static fn($v) => round($v, 2), $faixas),
        'devedores' => array_slice($devedores, 0, RELATORIO_TOP_DEVEDORES),
        'por_tipo' => $porTipo,
    ];
}

/** Cascata do fechamento a partir do que entrou e saiu no mês. */
function fechamento_resultado(array $b): array
{
    $bruto = $b['recebido'] - $b['capital'];
    $liquido = $bruto - $b['despesas'] - $b['perdas'];
    return ['lucro_bruto' => $bruto, 'lucro_liquido' => $liquido, 'lucro_retido' => $liquido - $b['distribuido']];
}

function relatorio_marcas_vencidos(): string
{
    return implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
}

/** Parcelas vencidas hoje, no formato de relatorio_resumo_atraso(). */
function relatorio_buscar_vencidos(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT COALESCE(r.sacado_id, o.cedente_id) AS devedor_id, o.tipo_operacao,
                                  COALESCE(s.empresa, s.nome, c.empresa, c.nome, 'Não informado') AS devedor_nome,
                                  DATEDIFF(CURDATE(), r.data_vencimento) AS dias_atraso,
                                  " . SQL_VALOR_ABERTO . " AS aberto, " . SQL_CAPITAL_RECEBIVEL . " AS capital
                             FROM recebiveis r
                             JOIN operacoes o ON o.id = r.operacao_id
                             LEFT JOIN clientes s ON s.id = r.sacado_id
                             LEFT JOIN clientes c ON c.id = o.cedente_id
                            WHERE r.status IN (" . relatorio_marcas_vencidos() . ") AND r.data_vencimento < CURDATE()");
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Na rua hoje, por tipo: capital ainda não devolvido, saldo a receber, parcelas e devedores. */
function relatorio_buscar_carteira(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT o.tipo_operacao, COUNT(*) AS parcelas,
                                  COUNT(DISTINCT COALESCE(r.sacado_id, o.cedente_id)) AS devedores,
                                  SUM(" . SQL_VALOR_ABERTO . ") AS aberto, SUM(" . SQL_CAPITAL_RECEBIVEL . ") AS capital
                             FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
                            WHERE r.status IN (" . relatorio_marcas_vencidos() . ")
                            GROUP BY o.tipo_operacao");
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    $saida = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $saida[$l['tipo_operacao']] = ['parcelas' => (int) $l['parcelas'], 'devedores' => (int) $l['devedores'],
            'aberto' => (float) $l['aberto'], 'capital' => (float) $l['capital']];
    }
    return $saida;
}

/** Operações feitas no período, por tipo: quantidade e taxa mensal média ponderada pelo valor emprestado. */
function relatorio_buscar_operacoes(PDO $pdo, ?string $ini, ?string $fim): array
{
    $stmt = $pdo->prepare("SELECT o.tipo_operacao, COUNT(*) AS qtd, SUM(o.total_liquido_pago_calc) AS valor,
                                  SUM(o.taxa_mensal * o.total_liquido_pago_calc) / NULLIF(SUM(o.total_liquido_pago_calc), 0) AS taxa_media
                             FROM operacoes o
                            WHERE EXISTS (SELECT 1 FROM recebiveis r WHERE r.operacao_id = o.id)
                              AND " . ($ini === null ? '1=1' : 'DATE(o.data_operacao) BETWEEN ? AND ?') . "
                            GROUP BY o.tipo_operacao");
    $stmt->execute($ini === null ? [] : [$ini, $fim]);
    $saida = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
        $saida[$l['tipo_operacao']] = ['qtd' => (int) $l['qtd'], 'valor' => (float) $l['valor'], 'taxa_media' => (float) $l['taxa_media'] * 100];
    }
    return $saida;
}

/**
 * Do que venceu no período (até ontem), quanto já foi pago — em valor de contrato.
 * Perda conta só o que foi pago em parcial antes dela.
 */
function relatorio_buscar_pontualidade(PDO $pdo, ?string $ini, ?string $fim): array
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(r.valor_original), 0) AS venceu,
                                  COALESCE(SUM(CASE WHEN r.status IN ('Recebido', 'Compensado', 'Totalmente Compensado') THEN r.valor_original
                                                    WHEN r.status = 'Perdido' THEN r.valor_pago_parcial
                                                    ELSE r.valor_original - " . SQL_VALOR_ABERTO . " END), 0) AS pago
                             FROM recebiveis r
                            WHERE r.data_vencimento < CURDATE()
                              AND " . ($ini === null ? '1=1' : 'r.data_vencimento BETWEEN ? AND ?'));
    $stmt->execute($ini === null ? [] : [$ini, $fim]);
    $l = $stmt->fetch(PDO::FETCH_ASSOC);
    $venceu = (float) $l['venceu'];
    $pago = (float) $l['pago'];
    return ['venceu' => $venceu, 'pago' => $pago, 'pct' => relatorio_pct($pago, $venceu)];
}

/** Existe alguma operação de antecipação? Sem nenhuma, a tela esconde os blocos desse tipo. */
function relatorio_tem_antecipacao(PDO $pdo): bool
{
    return (bool) $pdo->query("SELECT EXISTS (SELECT 1 FROM operacoes WHERE tipo_operacao = 'antecipacao')")->fetchColumn();
}
