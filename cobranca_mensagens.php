<?php
// Textos de cobrança por WhatsApp (botão manual e aviso automático). Funções puras.
// Teste: tests/cobranca_mensagens_test.php

function primeiro_nome(?string $nome): string
{
    $partes = preg_split('/\s+/', trim((string) $nome));
    // "(cliente apagado)" e afins: não é nome de gente, melhor sem saudação
    return !preg_match('/^\p{L}/u', $partes[0]) ? '' : mb_convert_case(mb_strtolower($partes[0]), MB_CASE_TITLE, 'UTF-8');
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

/** 31/12 — dia e mês, para as cobranças (o recibo leva a data completa). */
function data_curta_br(string $ymd): string
{
    $d = DateTime::createFromFormat('Y-m-d', substr($ymd, 0, 10));
    return $d ? $d->format('d/m') : $ymd;
}

function saudacao_cobranca(?string $nome): string
{
    $nome = primeiro_nome($nome);
    return 'Oi' . ($nome !== '' ? ", {$nome}" : '') . '!';
}

/** Blocos "como pagar": código copia e cola + link (cada um só se existir). */
function blocos_pagamento_pix(string $copiaCola, string $link): array
{
    $blocos = [];
    if ($copiaCola !== '') {
        $blocos[] = "Pix copia e cola:\n{$copiaCola}";
    }
    if ($link !== '') {
        $blocos[] = ($copiaCola !== '' ? 'Ou pague' : 'Pague') . " pelo link: {$link}";
    }
    return $blocos;
}

/**
 * Cobrança de uma parcela. $p: nome, empresa, numero, total, vencimento (Y-m-d),
 * valor_original, valor_atual, copia_cola, link.
 */
function mensagem_cobranca_parcela(array $p, ?string $hoje = null): string
{
    $hoje = $hoje ?? date('Y-m-d');
    $oi = saudacao_cobranca($p['nome'] ?? '');
    $parcela = "parcela {$p['numero']}/{$p['total']}";
    $empresa = trim((string) ($p['empresa'] ?? ''));
    $comEmpresa = $empresa !== '' ? " com a {$empresa}" : '';
    $valor = moeda_br((float) $p['valor_atual']);

    if ($p['vencimento'] === $hoje) {
        $texto = "{$oi} A {$parcela}{$comEmpresa} vence hoje. Valor: {$valor}.";
    } elseif ($p['vencimento'] > $hoje) {
        $texto = "{$oi} Lembrete" . ($empresa !== '' ? " da {$empresa}" : '') . ": a {$parcela} vence dia " . data_curta_br($p['vencimento']) . ". Valor: {$valor}.";
    } else {
        $texto = "{$oi} A {$parcela}{$comEmpresa} venceu dia " . data_curta_br($p['vencimento']) . " e ainda está em aberto.\nValor hoje: {$valor}";
        if ((float) $p['valor_atual'] > (float) $p['valor_original'] + 0.009) {
            $texto .= ' (' . moeda_br((float) $p['valor_original']) . ' + multa e juros)';
        }
        $texto .= '.';
    }

    return implode("\n\n", [$texto, ...blocos_pagamento_pix((string) ($p['copia_cola'] ?? ''), (string) ($p['link'] ?? ''))]);
}

/** Legenda do recibo em PDF da parcela quitada. $p: nome, empresa, numero, total, valor_pago, data (Y-m-d…), forma (opcional). */
function mensagem_recibo_parcela(array $p): string
{
    $empresa = trim((string) ($p['empresa'] ?? ''));
    $comEmpresa = $empresa !== '' ? " com a {$empresa}" : '';
    $dados = array_filter([moeda_br((float) $p['valor_pago']), data_br((string) $p['data']), trim((string) ($p['forma'] ?? ''))]);

    return saudacao_cobranca($p['nome'] ?? '') . " Recebemos o pagamento da parcela {$p['numero']}/{$p['total']}{$comEmpresa}.\n"
        . implode(' · ', $dados) . "\n\nO recibo vai em PDF aqui. Obrigado!";
}

/** Resumo de todas as parcelas vencidas de um cliente, com link de pagamento de cada uma. */
function mensagem_cobranca_cliente(string $nomeCliente, string $empresa, array $parcelas): string
{
    $total = array_sum(array_map(static fn($p) => (float) $p['valor_atual'], $parcelas));
    $linhas = [];
    foreach ($parcelas as $p) {
        $linha = "• {$p['numero']}/{$p['total']}, venceu " . data_curta_br($p['vencimento']) . ': ' . moeda_br((float) $p['valor_atual']);
        if (!empty($p['link'])) {
            $linha .= "\n  {$p['link']}";
        }
        $linhas[] = $linha;
    }
    $comEmpresa = trim($empresa) !== '' ? " com a {$empresa}" : '';
    $temLink = (bool) array_filter(array_column($parcelas, 'link'));
    $original = array_sum(array_map(static fn($p) => (float) ($p['valor_original'] ?? $p['valor_atual']), $parcelas));

    return implode("\n\n", [
        saudacao_cobranca($nomeCliente) . " Você tem parcelas em aberto{$comEmpresa}:",
        implode("\n", $linhas),
        'Total hoje: ' . moeda_br($total) . ($total > $original + 0.009 ? ' (com multa e juros)' : '') . '.' . ($temLink ? ' Cada link abre o Pix da parcela.' : ''),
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
