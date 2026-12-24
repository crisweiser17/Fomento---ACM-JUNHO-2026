<?php
// Dados da home: o que está atrasado (por devedor), o que vence em 7 dias, o que ainda vai vencer e o que entrou por último.
// "Em aberto" segue a tela de Cobrança (COBRANCA_STATUS_VENCIDOS). Teste: tests/home_dados_test.php
require_once __DIR__ . '/cobranca_dados.php';

const HOME_DIAS_SEMANA = 7;
const HOME_ULTIMOS_RECEBIMENTOS = 5;
const SQL_VALOR_ABERTO = '(r.valor_original - r.valor_pago_parcial - COALESCE(r.valor_recebido, 0))'; // menos pagamentos parciais

/** Parcelas em aberto que vencem de hoje até daqui a 7 dias, por data. */
function home_buscar_vencendo(PDO $pdo): array
{
    $marcas = implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
    $stmt = $pdo->prepare(
        "SELECT r.id, r.operacao_id, r.sacado_id, r.data_vencimento, o.tipo_operacao,
                " . SQL_VALOR_ABERTO . " AS valor_aberto,
                COALESCE(s.empresa, s.nome) AS devedor_nome,
                COALESCE(c.empresa, c.nome) AS cedente_nome,
                " . SQL_NUMERO_PARCELA . " AS numero_parcela,
                " . SQL_TOTAL_PARCELAS . " AS total_parcelas
           FROM recebiveis r
           JOIN operacoes o ON o.id = r.operacao_id
           LEFT JOIN clientes s ON s.id = r.sacado_id
           LEFT JOIN clientes c ON c.id = o.cedente_id
          WHERE r.status IN ($marcas)
            AND r.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL " . HOME_DIAS_SEMANA . " DAY)
          ORDER BY r.data_vencimento ASC, valor_aberto DESC"
    );
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    return array_map(static function (array $l): array {
        $l['valor_aberto'] = (float) $l['valor_aberto'];
        return $l;
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Últimas parcelas pagas (dinheiro que entrou; compensação fica de fora), da baixa mais recente. */
function home_ultimos_recebimentos(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT r.id, r.operacao_id, r.sacado_id, r.data_recebimento, r.forma_recebimento, r.baixa_por, o.tipo_operacao,
                COALESCE(r.valor_recebido, r.valor_original) AS valor_pago,
                COALESCE(s.empresa, s.nome) AS devedor_nome,
                " . SQL_NUMERO_PARCELA . " AS numero_parcela,
                " . SQL_TOTAL_PARCELAS . " AS total_parcelas
           FROM recebiveis r
           JOIN operacoes o ON o.id = r.operacao_id
           LEFT JOIN clientes s ON s.id = r.sacado_id
          WHERE r.status = 'Recebido' AND r.data_recebimento IS NOT NULL
          ORDER BY r.data_recebimento DESC, r.baixa_em DESC, r.id DESC
          LIMIT " . HOME_ULTIMOS_RECEBIMENTOS
    );
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Tudo que ainda vai vencer (hoje em diante): ['qtd' => int, 'total' => float]. */
function home_total_a_vencer(PDO $pdo): array
{
    $marcas = implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(" . SQL_VALOR_ABERTO . "), 0) FROM recebiveis r
        WHERE r.status IN ($marcas) AND r.data_vencimento >= CURDATE()");
    $stmt->execute(COBRANCA_STATUS_VENCIDOS);
    [$qtd, $total] = $stmt->fetch(PDO::FETCH_NUM);
    return ['qtd' => (int) $qtd, 'total' => (float) $total];
}

/** Junta as linhas já buscadas no que a home mostra. Sem banco. */
function home_resumo(array $vencidos, array $vencendo, string $hoje): array
{
    return [
        'atrasado' => [
            'total' => (float) array_sum(array_column($vencidos, 'valor_atual')),
            'qtd' => count($vencidos),
            'devedores' => cobranca_agrupar($vencidos, 'sacado_id'),
            'faixas' => home_contar_faixas($vencidos),
        ],
        'semana' => [
            'total' => (float) array_sum(array_column($vencendo, 'valor_aberto')),
            'qtd' => count($vencendo),
            'hoje' => count(array_filter($vencendo, static fn($l) => $l['data_vencimento'] === $hoje)),
            'linhas' => $vencendo,
        ],
    ];
}

/** Quantas parcelas em cada faixa de atraso; só as faixas com parcela. */
function home_contar_faixas(array $vencidos): array
{
    $contagem = [];
    foreach (COBRANCA_FAIXAS as $faixa => [$de, $ate]) {
        $qtd = count(array_filter($vencidos, static fn($l) => $l['dias_atraso'] >= $de && ($ate === null || $l['dias_atraso'] <= $ate)));
        if ($qtd > 0) {
            $contagem[$faixa] = $qtd;
        }
    }
    return $contagem;
}

/** Operações de um grupo de devedor, sem repetir, na ordem em que aparecem. */
function home_operacoes_do_grupo(array $grupo): array
{
    return array_values(array_unique(array_map('intval', array_column($grupo['linhas'], 'operacao_id'))));
}

/** "Hoje", "Amanhã", "Ontem" ou "sáb 26/12". */
function home_dia_relativo(string $ymd, string $hoje): string
{
    $dias = (int) (new DateTime($hoje))->diff(new DateTime($ymd))->format('%r%a');
    if ($dias === 0) {
        return 'Hoje';
    }
    if ($dias === 1) {
        return 'Amanhã';
    }
    if ($dias === -1) {
        return 'Ontem';
    }
    $semana = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
    return $semana[(int) date('w', strtotime($ymd))] . ' ' . date('d/m', strtotime($ymd));
}
