<?php
/**
 * Renovação com abatimento: o cliente pega um empréstimo novo antes de quitar o anterior e o
 * saldo das parcelas abertas sai do valor liberado.
 *   - Parcela a vencer: valor cheio ou valor presente (juros futuros descontados à taxa da operação
 *     antiga), conforme Configurações > renovacao_abatimento (padrão: cheio).
 *   - Parcela vencida: valor corrigido (multa + juros de atraso), como em toda cobrança.
 * As parcelas antigas viram 'Compensado' (valor_recebido = valor abatido) e ficam em `compensacoes`.
 * A diferença face × abatido entra no lucro da operação ANTIGA (recebiveis_lancar_ajuste_lucro):
 * ela fecha com o que de fato recebeu. A nova fica com o próprio lucro (parcelas − principal).
 * No empréstimo, total_liquido_pago_calc segue sendo o principal (o recálculo depende disso);
 * o abatimento fica em valor_total_compensacao e liberado em dinheiro = principal − abatimento.
 * Teste: tests/renovacao_test.php
 */
require_once __DIR__ . '/funcoes_calculo_central.php';
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/recebiveis_dados.php';

const RENOVACAO_STATUS_ABERTOS = ['Em Aberto', 'Problema'];

/** 'cheio' (padrão) ou 'presente'. */
function renovacao_modo_valido(?string $modo): string
{
    return $modo === 'presente' ? 'presente' : 'cheio';
}

/** Regra de Configurações (config.json > renovacao_abatimento). */
function renovacao_modo(): string
{
    $cfg = json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true);
    return renovacao_modo_valido($cfg['renovacao_abatimento'] ?? null);
}

/** Quanto o cliente deve hoje para quitar a parcela. $taxaMensal em decimal (0.055 = 5,5% a.m.). */
function renovacao_saldo_parcela(float $face, string $vencimento, float $taxaMensal, string $hoje, string $modo = 'presente'): float
{
    if ($vencimento < $hoje) {
        return (float) calcularValorCorrigido($face, $vencimento)['valor_corrigido'];
    }
    if ($modo === 'cheio') {
        return round($face, 2);
    }
    $dias = (int) (new DateTime($hoje))->diff(new DateTime($vencimento))->days;
    return round($face * ((1 + $taxaMensal) ** (-$dias / 30)), 2);
}

/** [liberado, erro|null]: o novo empréstimo precisa ser maior que o abatimento. */
function renovacao_valor_liberado(float $valorNovo, float $abatimento): array
{
    $liberado = round($valorNovo - $abatimento, 2);
    if ($liberado <= 0) {
        return [0.0, 'O novo empréstimo precisa ser maior que o saldo a abater (' . number_format($abatimento, 2, ',', '.') . ').'];
    }
    return [$liberado, null];
}

/** Parcelas em aberto dos empréstimos do tomador, com o saldo de hoje de cada uma. */
function renovacao_parcelas_abertas(PDO $pdo, int $tomadorId, ?array $somenteIds = null): array
{
    $marcas = implode(',', array_fill(0, count(RENOVACAO_STATUS_ABERTOS), '?'));
    $sql = "SELECT r.id, r.operacao_id, r.valor_original, r.valor_pago_parcial, r.data_vencimento, r.status, o.taxa_mensal, o.data_operacao,
                   " . SQL_TOTAL_PARCELAS . " AS total_parcelas,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela,
                   (SELECT COALESCE(SUM(c.valor_compensado), 0) FROM compensacoes c WHERE c.recebivel_compensado_id = r.id) AS ja_compensado
              FROM recebiveis r
              JOIN operacoes o ON o.id = r.operacao_id
             WHERE r.sacado_id = ? AND o.tipo_operacao = 'emprestimo' AND r.status IN ($marcas)";
    $params = array_merge([$tomadorId], RENOVACAO_STATUS_ABERTOS);
    if ($somenteIds !== null) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $somenteIds))));
        if (!$ids) {
            return [];
        }
        $sql .= ' AND r.id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = array_merge($params, $ids);
    }
    $stmt = $pdo->prepare($sql . ' ORDER BY r.operacao_id, r.data_vencimento, r.id');
    $stmt->execute($params);

    $hoje = date('Y-m-d');
    $modo = renovacao_modo();
    $parcelas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        // abate só o que falta: contrato menos compensações e pagamentos parciais
        $face = round((float) $p['valor_original'] - (float) $p['ja_compensado'] - (float) $p['valor_pago_parcial'], 2);
        if ($face <= 0.01) {
            continue;
        }
        $p['face'] = $face;
        $p['saldo'] = renovacao_saldo_parcela($face, $p['data_vencimento'], (float) $p['taxa_mensal'], $hoje, $modo);
        $p['vencida'] = $p['data_vencimento'] < $hoje;
        $parcelas[] = $p;
    }
    return $parcelas;
}

/**
 * Valida a seleção vinda do formulário (nunca confia em valores do cliente: recalcula aqui).
 * @return array{parcelas:array, total:float, erro:?string}
 */
function renovacao_calcular(PDO $pdo, int $tomadorId, array $ids): array
{
    $pedidos = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $parcelas = renovacao_parcelas_abertas($pdo, $tomadorId, $pedidos);
    if (!$pedidos || count($parcelas) !== count($pedidos)) {
        return ['parcelas' => [], 'total' => 0.0, 'erro' => 'Alguma parcela escolhida para abater não está mais em aberto ou não é deste cliente. Recarregue a simulação.'];
    }
    return ['parcelas' => $parcelas, 'total' => round(array_sum(array_column($parcelas, 'saldo')), 2), 'erro' => null];
}

/** Quita as parcelas antigas contra a operação nova. Rodar dentro da transação do registro. */
function renovacao_processar(PDO $pdo, int $operacaoNovaId, array $parcelas, ?int $usuarioId = null): void
{
    $ins = $pdo->prepare("INSERT INTO compensacoes (
            operacao_principal_id, recebivel_compensado_id, valor_presente_compensacao, valor_original_recebivel,
            valor_compensado, saldo_restante, tipo_compensacao, taxa_antecipacao_aplicada, data_compensacao, observacoes
        ) VALUES (?, ?, ?, ?, ?, 0, 'total', ?, NOW(), ?)");
    // Conta como recebida no dia da renovação (entra no fechamento do mês e nos relatórios por período),
    // pelo valor efetivamente abatido.
    $stmtData = $pdo->prepare("SELECT DATE(data_operacao) FROM operacoes WHERE id = ?");
    $stmtData->execute([$operacaoNovaId]);
    $dataRenovacao = $stmtData->fetchColumn() ?: date('Y-m-d');
    // valor_recebido = abatido + pagamentos parciais de antes (total pago na parcela, igual à baixa manual)
    $upd = $pdo->prepare("UPDATE recebiveis SET status = 'Compensado', data_recebimento = ?, valor_recebido = ? + valor_pago_parcial,
                                 forma_recebimento = 'Renovação', baixa_por = 'renovacao', baixa_usuario_id = ?, baixa_em = NOW()
                           WHERE id = ? AND status IN ('Em Aberto', 'Problema')");
    foreach ($parcelas as $p) {
        $upd->execute([$dataRenovacao, $p['saldo'], $usuarioId, (int) $p['id']]);
        if ($upd->rowCount() !== 1) {
            throw new RuntimeException("Parcela #{$p['id']} mudou de situação durante o registro.");
        }
        $obs = 'Renovação com abatimento: quitada pela operação #' . $operacaoNovaId
            . ($p['vencida'] ? ' (vencida, com multa e juros)' : (abs($p['saldo'] - $p['face']) < 0.01 ? ' (a vencer, valor cheio)' : ' (a vencer, valor presente)'));
        $ins->execute([$operacaoNovaId, (int) $p['id'], $p['saldo'], (float) $p['valor_original'], $p['face'],
            round((float) $p['taxa_mensal'] * 100, 4), $obs]);
        // Desconto (ou multa) da parcela vai para o lucro da operação antiga, que recebeu esse valor.
        recebiveis_lancar_ajuste_lucro($pdo, (int) $p['id']);
    }
}

/**
 * Empréstimos que a renovação mexe: principal e quanto já recebeu, para mostrar com que resultado
 * cada um fecha (recebido + abatido − emprestado). [operacao_id => [emprestado, recebido]]
 */
function renovacao_resumo_operacoes(PDO $pdo, array $operacaoIds): array
{
    $ids = array_values(array_unique(array_map('intval', $operacaoIds)));
    if (!$ids) {
        return [];
    }
    $marcas = implode(',', array_fill(0, count(RECEBIVEIS_STATUS_RECEBIDOS), '?'));
    $stmt = $pdo->prepare("SELECT o.id, o.total_liquido_pago_calc AS emprestado,
                COALESCE((SELECT SUM(CASE WHEN r.status IN ($marcas) THEN COALESCE(r.valor_recebido, r.valor_original)
                                          ELSE r.valor_pago_parcial END) -- aberta: só o que já entrou em parcial
                            FROM recebiveis r WHERE r.operacao_id = o.id), 0) AS recebido
           FROM operacoes o WHERE o.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
    $stmt->execute(array_merge(RECEBIVEIS_STATUS_RECEBIDOS, $ids));
    $out = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
        $out[(int) $o['id']] = ['emprestado' => (float) $o['emprestado'], 'recebido' => round((float) $o['recebido'], 2)];
    }
    return $out;
}
