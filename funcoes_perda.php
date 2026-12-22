<?php
// Perda: parcela sem chance de receber. Sai da inadimplência e entra como prejuízo
// (dashboard/fechamento). Pagamento depois da perda = recuperação (Recebido com data_perda).
// Teste: tests/perdas_test.php

const PERDA_MOTIVOS = ['Óbito', 'Desaparecido / sem contato', 'Cobrança judicial', 'Empresa fechou / falência', 'Acordo / renegociação', 'Outro'];
// Capital adiantado de uma parcela (precisa de JOIN operacoes o). Recebíveis antigos e de
// empréstimo não têm valor_liquido_calc: rateia o líquido da operação pelo valor de face.
// Só usado em parcela aberta/perdida: desconta a parte do capital que voltou em pagamentos parciais.
const SQL_CAPITAL_RECEBIVEL = "(COALESCE(r.valor_liquido_calc, r.valor_original * o.total_liquido_pago_calc / NULLIF(o.total_original_calc, 0), r.valor_original)
    * (1 - r.valor_pago_parcial / GREATEST(r.valor_original, 0.01)))";

// Status que ainda podem virar perda (o que está em aberto de alguma forma).
const PERDA_STATUS_ABERTOS = ['Em Aberto', 'Problema', 'Parcialmente Compensado'];

/** Devolve [motivo_final, erro|null]. "Outro" exige detalhe. */
function montarMotivoPerda(string $motivo, string $detalhe): array
{
    $motivo = trim($motivo);
    $detalhe = trim($detalhe);
    if (!in_array($motivo, PERDA_MOTIVOS, true)) {
        return [null, 'Escolha o motivo da perda.'];
    }
    if ($motivo === 'Outro' && $detalhe === '') {
        return [null, 'Descreva o motivo da perda.'];
    }
    $texto = $detalhe === '' ? $motivo : $motivo . ' — ' . $detalhe;
    return [mb_substr($texto, 0, 255), null];
}

/** Só aceita voltar para uma página local do sistema (evita redirecionamento aberto). */
function destinoSeguro(string $voltar, string $padrao): string
{
    return preg_match('~^[a-z_]+\.php(\?[^\s]*)?$~i', $voltar) ? $voltar : $padrao;
}

/** Marca como perda as parcelas ainda abertas entre $ids. Devolve quantas mudaram. */
function marcarPerdas(PDO $pdo, array $ids, string $motivo, string $dataPerda): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) {
        return 0;
    }
    $marcasIds = implode(',', array_fill(0, count($ids), '?'));
    $marcasStatus = implode(',', array_fill(0, count(PERDA_STATUS_ABERTOS), '?'));
    $stmt = $pdo->prepare("UPDATE recebiveis SET status = 'Perdido', data_perda = ?, motivo_perda = ?
                            WHERE id IN ($marcasIds) AND status IN ($marcasStatus)");
    $stmt->execute(array_merge([$dataPerda, $motivo], $ids, PERDA_STATUS_ABERTOS));
    return $stmt->rowCount();
}

/** IDs das parcelas ainda abertas de uma operação (para "marcar operação inteira como perda"). */
function idsAbertosDaOperacao(PDO $pdo, int $operacaoId): array
{
    $marcas = implode(',', array_fill(0, count(PERDA_STATUS_ABERTOS), '?'));
    $stmt = $pdo->prepare("SELECT id FROM recebiveis WHERE operacao_id = ? AND status IN ($marcas)");
    $stmt->execute(array_merge([$operacaoId], PERDA_STATUS_ABERTOS));
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Desfaz a perda: volta para Em Aberto. */
function estornarPerda(PDO $pdo, int $recebivelId): bool
{
    $stmt = $pdo->prepare("UPDATE recebiveis SET status = 'Em Aberto', data_perda = NULL, motivo_perda = NULL
                            WHERE id = ? AND status = 'Perdido'");
    $stmt->execute([$recebivelId]);
    return $stmt->rowCount() > 0;
}
