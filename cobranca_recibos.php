<?php
/**
 * Recibo por WhatsApp (Z-API) da parcela de empréstimo quitada, enviado pelo cron a cada 5 min.
 * Pega baixa pelo Pix (cron, página do cliente, botão) e baixa manual num caminho só, fora da requisição.
 * Só baixas das últimas RECIBO_JANELA_HORAS: parcelas importadas do Danilinho não têm baixa_em e nunca recebem.
 * recibo_enviado_em só é marcado depois de HTTP 200; falhou, tenta de novo até RECIBO_MAX_TENTATIVAS.
 * Teste: tests/cobranca_recibos_test.php
 */
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/cobranca_mensagens.php';
require_once __DIR__ . '/whatsapp_helpers.php';

const RECIBO_JANELA_HORAS = 48;
const RECIBO_MAX_TENTATIVAS = 3;

/** Monta os recibos (puro). Linhas vêm de recibo_buscar_pendentes(). */
function recibo_planejar(array $linhas, string $empresa): array
{
    $plano = [];
    foreach ($linhas as $l) {
        $tel = whatsapp_telefone_envio($l['telefone_cobranca']);
        if ($tel === '') {
            continue;
        }
        $plano[] = ['id' => (int) $l['id'], 'telefone' => $tel, 'mensagem' => mensagem_recibo_parcela([
            'nome' => $l['devedor_nome'], 'empresa' => $empresa, 'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'],
            'valor_pago' => (float) $l['valor_recebido'], 'data' => (string) $l['data_recebimento'], 'forma' => $l['forma_recebimento'],
        ])];
    }
    return $plano;
}

/** Parcelas de empréstimo quitadas há pouco (Pix ou manual) ainda sem recibo. */
function recibo_buscar_pendentes(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT r.id, r.valor_recebido, r.data_recebimento, r.forma_recebimento,
                   COALESCE(s.empresa, s.nome) AS devedor_nome, COALESCE(NULLIF(s.whatsapp, ''), s.telefone) AS telefone_cobranca,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela, " . SQL_TOTAL_PARCELAS . " AS total_parcelas
              FROM recebiveis r
              JOIN operacoes o ON o.id = r.operacao_id
              JOIN clientes s ON s.id = r.sacado_id
             WHERE o.tipo_operacao = 'emprestimo' AND r.status = 'Recebido' AND r.recibo_enviado_em IS NULL
               AND r.baixa_por IN ('pix', 'manual') AND r.baixa_em >= NOW() - INTERVAL " . RECIBO_JANELA_HORAS . " HOUR
               AND (SELECT COUNT(*) FROM whatsapp_envios w WHERE w.recebivel_id = r.id AND w.tipo = 'auto_recibo') < ?
             ORDER BY r.baixa_em, r.id");
    $stmt->execute([RECIBO_MAX_TENTATIVAS]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Envia os recibos pendentes. $enviar(telefone, mensagem) => ['http_code'=>..,'body'=>..] (Z-API por padrão).
 * @return array{enviados:int, falhas:int}
 */
function recibo_enviar_pendentes(PDO $pdo, callable $enviar, string $empresa): array
{
    $log = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta, mensagem) VALUES (?, ?, 'auto_recibo', ?, ?, ?)");
    $marcar = $pdo->prepare("UPDATE recebiveis SET recibo_enviado_em = NOW() WHERE id = ? AND recibo_enviado_em IS NULL");
    $out = ['enviados' => 0, 'falhas' => 0];
    foreach (recibo_planejar(recibo_buscar_pendentes($pdo), $empresa) as $envio) {
        $res = $enviar($envio['telefone'], $envio['mensagem']);
        $ok = (int) $res['http_code'] === 200;
        $log->execute([$envio['id'], $envio['telefone'], (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500), $envio['mensagem']]);
        if ($ok) {
            $marcar->execute([$envio['id']]);
        }
        $out[$ok ? 'enviados' : 'falhas']++;
    }
    return $out;
}
