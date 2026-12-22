<?php
/**
 * Pix de um recebível: link público assinado, valor do dia, cobrança Santander (com
 * fallback estático), baixa automática e reconciliação. Usado por pix.php, pix_status.php,
 * cron e tela de cobrança. Teste: tests/pix_cobranca_test.php
 */
require_once __DIR__ . '/santander_pix.php';
require_once __DIR__ . '/funcoes_calculo_central.php';
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/recebiveis_dados.php';

// Status em que ainda faz sentido cobrar. Perdido entra: pagar depois = recuperação.
const PIX_STATUS_COBRAVEIS = ['Em Aberto', 'Problema', 'Parcialmente Compensado', 'Perdido'];

function pix_status_cobravel(string $status): bool
{
    return in_array($status, PIX_STATUS_COBRAVEIS, true);
}

/** HMAC do id: o link público não pode ser enumerável (expõe nome e valor). */
function pix_assinatura(int $id, string $segredo): string
{
    return substr(hash_hmac('sha256', 'pix:' . $id, $segredo), 0, 32);
}

function pix_assinatura_valida(int $id, string $token, string $segredo): bool
{
    return $segredo !== '' && hash_equals(pix_assinatura($id, $segredo), $token);
}

function pix_link_com_segredo(int $id, string $appUrl, string $segredo): string
{
    return rtrim($appUrl, '/') . '/pix.php?' . http_build_query(['id' => $id, 't' => pix_assinatura($id, $segredo)]);
}

/** Link público de pagamento; '' se o segredo/app_url não foram configurados. */
function pix_link_publico(int $id): string
{
    $c = config_integracoes();
    if ($c['pix_link_secret'] === '' || $c['app_url'] === '') {
        return '';
    }
    return pix_link_com_segredo($id, $c['app_url'], $c['pix_link_secret']);
}

/** Valor do dia: original se não venceu; corrigido (multa + juros do config.json) se venceu. */
function pix_valor_a_cobrar(float $valorOriginal, string $dataVencimento): float
{
    return (float) calcularValorCorrigido($valorOriginal, $dataVencimento)['valor_corrigido'];
}

/** Recebível + dados do devedor (sacado = tomador no empréstimo). */
function pix_buscar_recebivel(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("
        SELECT r.*, o.tipo_operacao,
               COALESCE(s.empresa, s.nome) AS devedor_nome, s.documento_principal AS devedor_doc,
               s.whatsapp AS devedor_whatsapp, s.telefone AS devedor_telefone,
               " . SQL_TOTAL_PARCELAS . " AS total_parcelas,
               " . SQL_NUMERO_PARCELA . " AS numero_parcela
          FROM recebiveis r
          JOIN operacoes o ON o.id = r.operacao_id
          LEFT JOIN clientes s ON s.id = r.sacado_id
         WHERE r.id = ?
    ");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Dá baixa pelo Pix. UPDATE condicional = claim atômico (cron, página e tela concorrentes:
 * só um vence) e pix_e2e UNIQUE impede um pagamento quitar duas parcelas.
 * Juros cobrados no Pix entram no lucro da operação, igual à baixa manual (atualizar_status.php).
 * O Pix cobra o saldo; valor_recebido soma os pagamentos parciais de antes (total pago na parcela).
 */
function pix_baixar_recebivel(PDO $pdo, int $id, float $valorPago, string $e2e): bool
{
    $marcas = implode(',', array_fill(0, count(PIX_STATUS_COBRAVEIS), '?'));
    try {
        $stmt = $pdo->prepare("UPDATE recebiveis
                                  SET status = 'Recebido', data_recebimento = CURDATE(), valor_recebido = ? + valor_pago_parcial,
                                      forma_recebimento = 'Pix', pix_e2e = ?, baixa_por = 'pix', baixa_em = NOW()
                                WHERE id = ? AND status IN ($marcas)");
        $stmt->execute(array_merge([$valorPago, $e2e, $id], PIX_STATUS_COBRAVEIS));
        if ($stmt->rowCount() === 0) {
            return false;
        }
    } catch (PDOException $e) {
        // 23000 = e2e já usado em outra parcela: não baixa de novo.
        error_log("pix_baixar_recebivel id=$id e2e=$e2e: " . $e->getMessage());
        return false;
    }
    try {
        recebiveis_lancar_ajuste_lucro($pdo, $id);
    } catch (PDOException $e) {
        // A baixa já valeu; só o lucro ficou para trás. Chamar de novo corrige (é idempotente).
        error_log("pix_baixar_recebivel id=$id: baixa feita, ajuste de lucro falhou: " . $e->getMessage());
    }
    return true;
}

/** Valida o cob consultado e, se for pagamento novo e integral, dá baixa. */
function pix_tentar_baixa(PDO $pdo, int $id, ?array $json): bool
{
    $maxHoras = (int) config_integracoes()['pix_max_idade_pagamento_horas'];
    [$valido, $e2e, $motivo] = pix_pagamento_valido($json, $maxHoras);
    if (!$valido) {
        if (($json['status'] ?? '') === 'CONCLUIDA') {
            error_log("pix: baixa RECUSADA id=$id motivo=$motivo");
        }
        return false;
    }
    return pix_baixar_recebivel($pdo, $id, (float) $json['pix'][0]['valor'], $e2e);
}

/**
 * Garante um Pix para o recebível.
 * @return array{ok:bool,pago:bool,copia_cola:string,valor:float,modo:string,aviso:string,erro:string,recebivel:?array}
 */
function pix_cobranca_recebivel(PDO $pdo, int $id): array
{
    $out = ['ok' => false, 'pago' => false, 'copia_cola' => '', 'valor' => 0.0, 'modo' => '', 'aviso' => '', 'erro' => '', 'recebivel' => null];
    $r = pix_buscar_recebivel($pdo, $id);
    if (!$r) {
        return array_merge($out, ['erro' => 'Cobrança não encontrada.']);
    }
    $out['recebivel'] = $r;
    if (!pix_status_cobravel((string) $r['status'])) {
        return array_merge($out, ['ok' => true, 'pago' => $r['status'] === 'Recebido', 'erro' => $r['status'] === 'Recebido' ? '' : 'Esta parcela não está em aberto.']);
    }

    $valor = pix_valor_a_cobrar((float) $r['valor_original'] - (float) $r['valor_pago_parcial'], (string) $r['data_vencimento']); // saldo
    $out['valor'] = $valor;
    $c = config_integracoes();
    $cfg = santander_pix_config();
    [$cfgOk, $motivo] = santander_pix_configurado($cfg);

    if ($cfgOk) {
        $sx = new SantanderPix($cfg);
        $versao = max(1, (int) $r['pix_versao']);
        $solicitacao = 'Parcela ' . $r['numero_parcela'] . '/' . $r['total_parcelas'];
        $devedor = ['doc' => (string) $r['devedor_doc'], 'nome' => (string) $r['devedor_nome']];
        $cob = $sx->obterCobranca($id, $valor, $solicitacao, $devedor, $versao);

        if ($cob['ok'] && $cob['status'] === 'CONCLUIDA') {
            if (pix_tentar_baixa($pdo, $id, $cob['json'] ?? null)) {
                return array_merge($out, ['ok' => true, 'pago' => true]);
            }
            // Cob antigo concluído (estado final): nova versão de txid para cobrar de novo.
            $versao++;
            $pdo->prepare("UPDATE recebiveis SET pix_versao = ? WHERE id = ?")->execute([$versao, $id]);
            $cob = $sx->obterCobranca($id, $valor, $solicitacao, $devedor, $versao);
        }
        if ($cob['ok'] && $cob['pixCopiaECola'] !== '') {
            $pdo->prepare("UPDATE recebiveis SET ref_pix = ?, pix_gerado_em = NOW() WHERE id = ?")->execute([$cob['txid'], $id]);
            return array_merge($out, ['ok' => true, 'copia_cola' => $cob['pixCopiaECola'], 'modo' => 'dinamico']);
        }
        error_log("pix_cobranca_recebivel id=$id: " . $cob['erro']);
        $motivo = 'Não foi possível falar com o banco agora.';
    }

    if (!empty($c['pix_fallback_estatico']) && $cfg['chave'] !== '') {
        $code = pix_montar_brcode($cfg['chave'], $valor, $cfg['nome'], $cfg['cidade'], 'LCMX' . $id);
        return array_merge($out, ['ok' => true, 'copia_cola' => $code, 'modo' => 'estatico',
            'aviso' => 'Pagamento sem confirmação automática: a baixa é feita manualmente.']);
    }
    return array_merge($out, ['erro' => $motivo]);
}

/**
 * Consulta no Santander as cobranças ainda válidas e dá baixa nas pagas.
 * Janela por pix_gerado_em (não pelo vencimento): inadimplente antigo que paga hoje também baixa.
 */
function pix_reconciliar(PDO $pdo, int $limite = 100): array
{
    $out = ['ok' => false, 'motivo' => '', 'verificados' => 0, 'baixados' => []];
    $cfg = santander_pix_config();
    [$cfgOk, $motivo] = santander_pix_configurado($cfg);
    if (!$cfgOk) {
        return array_merge($out, ['motivo' => $motivo]);
    }
    $janelaHoras = (int) ceil($cfg['expiracao'] / 3600) + 24;
    $marcas = implode(',', array_fill(0, count(PIX_STATUS_COBRAVEIS), '?'));
    $stmt = $pdo->prepare("SELECT id, ref_pix FROM recebiveis
                            WHERE status IN ($marcas) AND ref_pix LIKE ?
                              AND pix_gerado_em >= NOW() - INTERVAL $janelaHoras HOUR
                            ORDER BY pix_gerado_em DESC LIMIT " . max(1, $limite));
    $stmt->execute(array_merge(PIX_STATUS_COBRAVEIS, [PIX_TXID_PREFIXO . '%']));

    $sx = new SantanderPix($cfg);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (santander_pix_id_do_txid($row['ref_pix']) !== (int) $row['id']) {
            continue; // ref_pix não bate com o recebível: nunca consulta cob de outro
        }
        $resp = $sx->consultarCob($row['ref_pix']);
        $out['verificados']++;
        if (pix_tentar_baixa($pdo, (int) $row['id'], $resp['json'] ?? null)) {
            $out['baixados'][] = (int) $row['id'];
        }
    }
    return array_merge($out, ['ok' => true]);
}
