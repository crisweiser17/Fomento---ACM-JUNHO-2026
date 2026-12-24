<?php
// Log de envios do WhatsApp (tabela whatsapp_envios), mostrado em Configurações > Linha do WhatsApp.
// A tela mostra WHATSAPP_LOG_DIAS; o banco guarda WHATSAPP_LOG_GUARDAR_DIAS (base do painel "a cobrança funciona?"),
// o cron apaga o resto. As marcas que evitam reenvio ficam em recebiveis (e auto_vespera no próprio log).
// Teste: tests/cobranca_recibos_test.php

const WHATSAPP_LOG_DIAS = 30;
const WHATSAPP_LOG_GUARDAR_DIAS = 400;
const WHATSAPP_LOG_LIMITE = 1000;

/** [rótulo, classe do badge] por tipo de envio. */
function whatsapp_log_tipo(string $tipo): array
{
    $tipos = [
        'auto_vespera' => ['Vence amanhã', 'text-bg-info'],
        'auto_vencimento' => ['Vence hoje', 'text-bg-primary'],
        'auto_atraso' => ['Atraso', 'text-bg-warning'],
        'auto_recibo' => ['Recibo', 'text-bg-success'],
        'manual' => ['Botão Cobrar', 'text-bg-secondary'],
        'resumo' => ['Resumo diário', 'text-bg-dark'],
        'teste' => ['Teste da linha', 'text-bg-light border'],
    ];
    return $tipos[$tipo] ?? [$tipo, 'text-bg-light border'];
}

/** [rótulo, classe] da situação. Botão manual antigo só abria o wa.me (sem http_code): não dá para saber se foi. */
function whatsapp_log_situacao(string $tipo, ?int $httpCode): array
{
    if ($tipo === 'manual' && $httpCode === null) {
        return ['Aberto no WhatsApp', 'text-muted'];
    }
    if ($httpCode === 200) {
        return ['Enviado', 'text-success'];
    }
    return ['Falhou (' . ($httpCode ? "HTTP {$httpCode}" : 'sem resposta') . ')', 'text-danger'];
}

/**
 * Envios dos últimos WHATSAPP_LOG_DIAS, mais novo primeiro.
 * A cobrança de atraso grava 1 linha por parcela da mesma mensagem: agrupa de volta numa só.
 */
function whatsapp_log_buscar(PDO $pdo): array
{
    // shortcut: sem paginação, corta em WHATSAPP_LOG_LIMITE; paginar se a carteira crescer muito.
    $sql = "SELECT MIN(w.criado_em) AS criado_em, w.tipo, w.telefone, w.http_code,
                   MAX(w.mensagem) AS mensagem, MAX(w.resposta) AS resposta,
                   MAX(s.id) AS cliente_id, MAX(COALESCE(s.empresa, s.nome)) AS cliente, COUNT(w.recebivel_id) AS parcelas
              FROM whatsapp_envios w
              LEFT JOIN recebiveis r ON r.id = w.recebivel_id
              LEFT JOIN clientes s ON s.id = r.sacado_id
             WHERE w.criado_em >= NOW() - INTERVAL " . WHATSAPP_LOG_DIAS . " DAY
             GROUP BY w.tipo, w.telefone, w.http_code, DATE_FORMAT(w.criado_em, '%Y-%m-%d %H:%i'), MD5(COALESCE(w.mensagem, ''))
             ORDER BY criado_em DESC
             LIMIT " . WHATSAPP_LOG_LIMITE;
    return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/** Apaga o que passou de WHATSAPP_LOG_GUARDAR_DIAS. Devolve quantas linhas saíram. */
function whatsapp_log_limpar(PDO $pdo): int
{
    return $pdo->exec("DELETE FROM whatsapp_envios WHERE criado_em < NOW() - INTERVAL " . WHATSAPP_LOG_GUARDAR_DIAS . " DAY");
}
