<?php
/**
 * Renovação com abatimento: o cliente pega um empréstimo novo antes de quitar o anterior e o
 * saldo das parcelas abertas sai do valor liberado.
 *   - Parcela a vencer: valor presente (desconta os juros futuros à taxa da operação antiga).
 *   - Parcela vencida: valor corrigido (multa + juros de atraso), como em toda cobrança.
 * As parcelas antigas viram 'Compensado' e ficam registradas em `compensacoes`, como no encontro
 * de contas; o desconto (face − saldo) sai do lucro da operação nova (mesma conta de
 * atualizarLucroComCompensacao, sem incluir funcoes_lucro.php, que colide com funcoes_calculo_central.php).
 * No empréstimo, total_liquido_pago_calc segue sendo o principal (o recálculo depende disso);
 * o abatimento fica em valor_total_compensacao e liberado em dinheiro = principal − abatimento.
 * Teste: tests/renovacao_test.php
 */
require_once __DIR__ . '/funcoes_calculo_central.php';
require_once __DIR__ . '/cobranca_dados.php';

const RENOVACAO_STATUS_ABERTOS = ['Em Aberto', 'Problema'];

/** Quanto o cliente deve hoje para quitar a parcela. $taxaMensal em decimal (0.055 = 5,5% a.m.). */
function renovacao_saldo_parcela(float $face, string $vencimento, float $taxaMensal, string $hoje): float
{
    if ($vencimento < $hoje) {
        return (float) calcularValorCorrigido($face, $vencimento)['valor_corrigido'];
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
    $sql = "SELECT r.id, r.operacao_id, r.valor_original, r.data_vencimento, r.status, o.taxa_mensal, o.data_operacao,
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
    $parcelas = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $face = round((float) $p['valor_original'] - (float) $p['ja_compensado'], 2);
        if ($face <= 0.01) {
            continue;
        }
        $p['face'] = $face;
        $p['saldo'] = renovacao_saldo_parcela($face, $p['data_vencimento'], (float) $p['taxa_mensal'], $hoje);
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
    $upd = $pdo->prepare("UPDATE recebiveis SET status = 'Compensado', data_recebimento = ?, valor_recebido = ?,
                                 forma_recebimento = 'Renovação', baixa_por = 'renovacao', baixa_usuario_id = ?, baixa_em = NOW()
                           WHERE id = ? AND status IN ('Em Aberto', 'Problema')");
    foreach ($parcelas as $p) {
        $upd->execute([$dataRenovacao, $p['saldo'], $usuarioId, (int) $p['id']]);
        if ($upd->rowCount() !== 1) {
            throw new RuntimeException("Parcela #{$p['id']} mudou de situação durante o registro.");
        }
        $obs = 'Renovação com abatimento: quitada pela operação #' . $operacaoNovaId
            . ($p['vencida'] ? ' (vencida, com multa e juros)' : ' (a vencer, valor presente)');
        $ins->execute([$operacaoNovaId, (int) $p['id'], $p['saldo'], (float) $p['valor_original'], $p['face'],
            round((float) $p['taxa_mensal'] * 100, 4), $obs]);
    }
    $pdo->prepare("UPDATE operacoes SET total_lucro_liquido_calc = total_lucro_liquido_calc - ? WHERE id = ?")
        ->execute([renovacao_custo($pdo, $operacaoNovaId), $operacaoNovaId]);
}

/** Desconto concedido (face − valor abatido) já registrado; negativo quando a multa supera o desconto. */
function renovacao_custo(PDO $pdo, int $operacaoId): float
{
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(valor_compensado - valor_presente_compensacao), 0) FROM compensacoes WHERE operacao_principal_id = ?");
    $stmt->execute([$operacaoId]);
    return (float) $stmt->fetchColumn();
}
