<?php
// Textos de cobrança por WhatsApp (botão manual e aviso automático). Funções puras.
// Teste: tests/cobranca_mensagens_test.php

function primeiro_nome(?string $nome): string
{
    $partes = preg_split('/\s+/', trim((string) $nome));
    return $partes[0] === '' ? '' : mb_convert_case(mb_strtolower($partes[0]), MB_CASE_TITLE, 'UTF-8');
}

/** Nome da empresa nas cobranças: o apelido de Configurações; vazio = razão social. */
function nome_empresa_cobranca(array $cfg): string
{
    return trim((string) ($cfg['empresa_nome_cobranca'] ?? '')) ?: trim((string) ($cfg['empresa_razao_social'] ?? ''));
}

function nome_empresa_config(): string
{
    return nome_empresa_cobranca(json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true) ?: []);
}

function moeda_br(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

function data_br(string $ymd): string
{
    $d = DateTime::createFromFormat('Y-m-d', substr($ymd, 0, 10));
    return $d ? $d->format('d/m/Y') : $ymd;
}

/** Bloco "como pagar": código copia e cola + link (cada um só se existir). */
function bloco_pagamento_pix(string $copiaCola, string $link): string
{
    $linhas = [];
    if ($copiaCola !== '') {
        $linhas[] = "Para pagar pelo Pix, copie o código abaixo e cole no app do seu banco:";
        $linhas[] = $copiaCola;
    }
    if ($link !== '') {
        $linhas[] = ($copiaCola !== '' ? 'Ou abra' : 'Para pagar pelo Pix, abra') . " o link de pagamento: {$link}";
    }
    return implode("\n", $linhas);
}

/**
 * Cobrança de uma parcela. $p: nome, empresa, numero, total, vencimento (Y-m-d),
 * valor_original, valor_atual, copia_cola, link.
 */
function mensagem_cobranca_parcela(array $p, ?string $hoje = null): string
{
    $hoje = $hoje ?? date('Y-m-d');
    $nome = primeiro_nome($p['nome'] ?? '');
    $parcela = "parcela {$p['numero']}/{$p['total']}";
    $empresa = trim((string) ($p['empresa'] ?? ''));
    $doContrato = $empresa !== '' ? " do seu contrato com a {$empresa}" : '';

    if ($p['vencimento'] === $hoje) {
        $abertura = "Passando para lembrar que a {$parcela}{$doContrato} vence hoje.";
        $valor = 'Valor: ' . moeda_br((float) $p['valor_atual']) . '.';
    } elseif ($p['vencimento'] > $hoje) {
        $abertura = "Passando para lembrar da {$parcela}{$doContrato}, com vencimento em " . data_br($p['vencimento']) . '.';
        $valor = 'Valor: ' . moeda_br((float) $p['valor_atual']) . '.';
    } else {
        $abertura = "Identificamos que a {$parcela}{$doContrato}, vencida em " . data_br($p['vencimento']) . ', ainda está em aberto.';
        $valor = 'Valor atualizado até hoje: ' . moeda_br((float) $p['valor_atual']);
        if ((float) $p['valor_atual'] > (float) $p['valor_original'] + 0.009) {
            $valor .= ' (original ' . moeda_br((float) $p['valor_original']) . ' + multa e juros de atraso)';
        }
        $valor .= '.';
    }

    $partes = [
        'Olá' . ($nome !== '' ? ", {$nome}" : '') . '! Tudo bem?',
        $abertura,
        $valor,
        bloco_pagamento_pix((string) ($p['copia_cola'] ?? ''), (string) ($p['link'] ?? '')),
        'Se já pagou, por favor desconsidere esta mensagem.',
    ];
    return implode("\n\n", array_filter($partes, static fn($l) => $l !== ''));
}

/** Recibo de parcela quitada. $p: nome, empresa, numero, total, valor_pago, data (Y-m-d…), forma (opcional). */
function mensagem_recibo_parcela(array $p): string
{
    $nome = primeiro_nome($p['nome'] ?? '');
    $empresa = trim((string) ($p['empresa'] ?? ''));
    $doContrato = $empresa !== '' ? " do seu contrato com a {$empresa}" : '';
    $dados = ['Valor pago: ' . moeda_br((float) $p['valor_pago']), 'Data do pagamento: ' . data_br((string) $p['data'])];
    if (trim((string) ($p['forma'] ?? '')) !== '') {
        $dados[] = 'Forma: ' . trim((string) $p['forma']);
    }

    return implode("\n\n", [
        'Olá' . ($nome !== '' ? ", {$nome}" : '') . '! Tudo bem?',
        "Recebemos o pagamento da parcela {$p['numero']}/{$p['total']}{$doContrato}. Ela está quitada.",
        implode("\n", $dados),
        'Guarde esta mensagem como seu recibo. Obrigado!',
    ]);
}

/** Resumo de todas as parcelas vencidas de um cliente, com link de pagamento de cada uma. */
function mensagem_cobranca_cliente(string $nomeCliente, string $empresa, array $parcelas): string
{
    $nome = primeiro_nome($nomeCliente);
    $total = array_sum(array_map(static fn($p) => (float) $p['valor_atual'], $parcelas));
    $linhas = [];
    foreach ($parcelas as $p) {
        $linha = "• Parcela {$p['numero']}/{$p['total']} — venceu em " . data_br($p['vencimento']) . ': ' . moeda_br((float) $p['valor_atual']);
        if (!empty($p['link'])) {
            $linha .= "\n  Pagar pelo Pix: {$p['link']}";
        }
        $linhas[] = $linha;
    }
    $doContrato = trim($empresa) !== '' ? " com a {$empresa}" : '';

    return implode("\n\n", [
        'Olá' . ($nome !== '' ? ", {$nome}" : '') . '! Tudo bem?',
        "Identificamos parcelas em aberto do seu contrato{$doContrato}:",
        implode("\n", $linhas),
        'Total atualizado até hoje (com multa e juros): ' . moeda_br($total) . '.',
        'Cada link abre o Pix da parcela com QR Code e código copia e cola.',
        'Se já pagou, por favor desconsidere esta mensagem.',
    ]);
}

/** Resposta do enviarMensagemZApi() virando o aviso da tela do botão Cobrar. */
function cobranca_resultado_envio(array $res, string $nomeCliente): array
{
    $code = (int) ($res['http_code'] ?? 0);
    if ($code === 200) {
        $nome = primeiro_nome($nomeCliente);
        return ['ok' => true, 'msg' => 'Cobrança enviada no WhatsApp' . ($nome !== '' ? " para {$nome}" : '') . '.'];
    }
    if ($code === 0) {
        return ['ok' => false, 'msg' => 'Não foi possível falar com o WhatsApp agora. Tente de novo em instantes.'];
    }
    return ['ok' => false, 'msg' => "O WhatsApp recusou o envio (HTTP {$code}). Confira a linha em Configurações."];
}
