<?php
/**
 * Recibo em PDF por WhatsApp (Z-API) da parcela de empréstimo quitada, enviado pelo cron a cada 5 min.
 * Baixa manual também envia na hora (atualizar_status.php, depois da resposta); o cron repete o que falhou.
 * O texto do recibo vai como legenda do PDF (recibo_pdf.php).
 * Só baixas das últimas RECIBO_JANELA_HORAS: parcelas importadas do Danilinho não têm baixa_em e nunca recebem.
 * recibo_enviado_em é reservado antes do envio (clique e cron não mandam em dobro) e volta a NULL se não der
 * HTTP 200; aí tenta de novo até RECIBO_MAX_TENTATIVAS.
 * Teste: tests/cobranca_recibos_test.php
 */
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/cobranca_mensagens.php';
require_once __DIR__ . '/whatsapp_helpers.php';
require_once __DIR__ . '/recibo_pdf.php';
require_once __DIR__ . '/cobranca_automatica.php';
require_once __DIR__ . '/zapi.php';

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
        ]),
            'arquivo' => "Recibo_Parcela_{$l['numero_parcela']}-{$l['total_parcelas']}.pdf",
            'recibo' => [
                'nome' => (string) $l['devedor_nome'], 'parcela' => "Parcela {$l['numero_parcela']}/{$l['total_parcelas']}",
                'valor' => moeda_br((float) $l['valor_recebido']), 'data' => data_br((string) $l['data_recebimento']),
                'forma' => (string) ($l['forma_recebimento'] ?? ''),
            ],
        ];
    }
    return $plano;
}

/** Rodapé do PDF com os dados da empresa de Configurações (só o que estiver preenchido). */
function recibo_rodape(array $cfg): string
{
    $partes = array_filter([
        trim((string) ($cfg['empresa_documento'] ?? '')) !== '' ? 'CNPJ ' . trim($cfg['empresa_documento']) : '',
        telefone_formatado($cfg['empresa_whatsapp'] ?? null),
    ]);
    return $partes ? implode(' · ', $partes) : 'Recibo digital';
}

/** Parcelas de empréstimo quitadas há pouco (Pix ou manual) ainda sem recibo; $somenteId = só essa parcela. */
function recibo_buscar_pendentes(PDO $pdo, ?int $somenteId = null): array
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
               " . ($somenteId === null ? '' : 'AND r.id = ?') . "
             ORDER BY r.baixa_em, r.id");
    $stmt->execute($somenteId === null ? [RECIBO_MAX_TENTATIVAS] : [RECIBO_MAX_TENTATIVAS, $somenteId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Envia os recibos pendentes. $enviar(telefone, pdf, nomeArquivo, legenda) => ['http_code'=>..,'body'=>..]
 * (enviarDocumentoZApi por padrão).
 * @return array{enviados:int, falhas:int}
 */
function recibo_enviar_pendentes(PDO $pdo, callable $enviar, string $empresa, string $rodape, ?int $somenteId = null): array
{
    $log = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta, mensagem) VALUES (?, ?, 'auto_recibo', ?, ?, ?)");
    $reservar = $pdo->prepare("UPDATE recebiveis SET recibo_enviado_em = NOW() WHERE id = ? AND recibo_enviado_em IS NULL");
    $liberar = $pdo->prepare("UPDATE recebiveis SET recibo_enviado_em = NULL WHERE id = ?");
    $out = ['enviados' => 0, 'falhas' => 0];
    foreach (recibo_planejar(recibo_buscar_pendentes($pdo, $somenteId), $empresa) as $envio) {
        // Outro processo (clique ou cron) já pegou. Se cair no meio do envio, fica marcado sem ir: melhor que recibo em dobro.
        $reservar->execute([$envio['id']]);
        if ($reservar->rowCount() === 0) {
            continue;
        }
        $pdf = recibo_pdf($envio['recibo'] + ['empresa' => $empresa, 'rodape' => $rodape]);
        $res = $enviar($envio['telefone'], $pdf, $envio['arquivo'], $envio['mensagem']);
        $ok = (int) $res['http_code'] === 200;
        $log->execute([$envio['id'], $envio['telefone'], (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500), $envio['mensagem']]);
        if (!$ok) {
            $liberar->execute([$envio['id']]);
        }
        $out[$ok ? 'enviados' : 'falhas']++;
    }
    return $out;
}

/** Recibo da baixa manual na hora, com a mesma chave e as mesmas regras do cron. */
function recibo_enviar_agora(PDO $pdo, int $recebivelId): void
{
    if (cobranca_avisos_ligados() && zapi_configurada()) {
        recibo_enviar_pendentes($pdo, 'enviarDocumentoZApi', nome_empresa_config(), recibo_rodape(cobranca_config()), $recebivelId);
    }
}
