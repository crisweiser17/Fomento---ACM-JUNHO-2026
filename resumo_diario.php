<?php
/**
 * Resumo diário para quem opera, pelo WhatsApp (Z-API): o que entrou ontem, o que vence hoje e quem está em atraso.
 * Vai para o número de Configurações (resumo_whatsapp) a partir de RESUMO_HORA, uma vez por dia (cron/run_all.php).
 * Não depende da chave dos avisos aos clientes: é mensagem interna. Teste: tests/resumo_diario_test.php
 */
require_once __DIR__ . '/home_dados.php';           // home_resumo, home_buscar_vencendo, cobranca_buscar_vencidos
require_once __DIR__ . '/recebiveis_dados.php';     // SQL_RECEBIDO_QUITACAO
require_once __DIR__ . '/cobranca_mensagens.php';   // moeda_br
require_once __DIR__ . '/whatsapp_helpers.php';    // whatsapp_telefone_envio

const RESUMO_HORA = '08:00';
const RESUMO_HORA_FIM = '20:00';
const RESUMO_LISTA_MAX = 10;

function resumo_telefone_config(string $tel): string
{
    return preg_replace('/\D+/', '', $tel);
}

/** Já passou da hora, ainda não saiu hoje e não ficou tarde demais (servidor fora o dia todo = pula o dia). */
function resumo_hora_de_enviar(string $horaMinuto, string $hoje, ?string $ultimoEnvio): bool
{
    return $horaMinuto >= RESUMO_HORA && $horaMinuto < RESUMO_HORA_FIM && $ultimoEnvio !== $hoje;
}

/** Texto do resumo (puro). $d: entrou{valor,qtd,pix}, vence_hoje{valor,qtd}, atrasado{total,qtd,devedores} (home_resumo). */
function mensagem_resumo_diario(array $d, string $empresa, string $hoje, string $appUrl, int $max = RESUMO_LISTA_MAX): string
{
    $semana = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];
    $parc = static fn(int $n) => $n === 1 ? '1 parcela' : "$n parcelas";
    $titulo = 'Resumo de ' . $semana[(int) date('w', strtotime($hoje))] . ', ' . date('d/m', strtotime($hoje)) . ($empresa !== '' ? " · $empresa" : '');

    $e = $d['entrou'];
    $linhas = [$titulo, '', $e['qtd'] > 0
        ? 'Entrou ontem: ' . moeda_br($e['valor']) . ' (' . $parc($e['qtd']) . ($e['pix'] > 0 ? ", {$e['pix']} pelo Pix automático" : '') . ')'
        : 'Entrou ontem: nada'];
    $v = $d['vence_hoje'];
    $linhas[] = $v['qtd'] > 0 ? 'Vence hoje: ' . moeda_br($v['valor']) . ' (' . $parc($v['qtd']) . ')' : 'Vence hoje: nada';

    $a = $d['atrasado'];
    $devedores = $a['devedores'];
    if (!$devedores) {
        $linhas[] = 'Em atraso: ninguém';
    } else {
        $n = count($devedores);
        $linhas[] = 'Em atraso: ' . moeda_br($a['total']) . ' · ' . $parc($a['qtd']) . ' · ' . ($n === 1 ? '1 cliente' : "$n clientes");
        foreach (array_slice($devedores, 0, $max) as $g) {
            $linhas[] = '• ' . $g['linhas'][0]['devedor_nome'] . ': ' . moeda_br($g['total_atual']) . ' · ' . $parc($g['qtd'])
                . ' · ' . ($g['dias_max'] === 1 ? '1 dia' : "{$g['dias_max']} dias");
        }
        if ($n > $max) {
            $resto = $n - $max;
            $linhas[] = '+' . $resto . ($resto === 1 ? ' cliente' : ' clientes');
        }
    }
    if ($appUrl !== '') {
        $linhas[] = '';
        $linhas[] = 'Cobrança completa: ' . rtrim($appUrl, '/') . '/cobranca.php';
    }
    return implode("\n", $linhas);
}

/** Números do dia a partir do banco, no formato de mensagem_resumo_diario. */
function resumo_buscar(PDO $pdo, string $hoje): array
{
    $ontem = date('Y-m-d', strtotime("$hoje -1 day"));
    $stmt = $pdo->prepare("SELECT COUNT(*) AS qtd, COALESCE(SUM(" . SQL_RECEBIDO_QUITACAO . "), 0) AS valor, COALESCE(SUM(r.baixa_por = 'pix'), 0) AS pix
        FROM recebiveis r WHERE r.status = 'Recebido' AND DATE(r.data_recebimento) = ?");
    $stmt->execute([$ontem]);
    $q = $stmt->fetch(PDO::FETCH_ASSOC);
    // pagamentos parciais entram no dia deles
    $stmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(valor), 0) FROM recebiveis_pagamentos WHERE DATE(data_pagamento) = ?');
    $stmt->execute([$ontem]);
    [$parciaisQtd, $parciaisValor] = $stmt->fetch(PDO::FETCH_NUM);

    $r = home_resumo(cobranca_buscar_vencidos($pdo), home_buscar_vencendo($pdo), $hoje);
    $hojeLinhas = array_filter($r['semana']['linhas'], static fn($l) => $l['data_vencimento'] === $hoje);
    return [
        'entrou' => ['valor' => (float) $q['valor'] + (float) $parciaisValor, 'qtd' => (int) $q['qtd'] + (int) $parciaisQtd, 'pix' => (int) $q['pix']],
        'vence_hoje' => ['valor' => (float) array_sum(array_column($hojeLinhas, 'valor_aberto')), 'qtd' => count($hojeLinhas)],
        'atrasado' => $r['atrasado'],
    ];
}

/**
 * Manda o resumo se for a hora (marca do dia em $marca, gravada antes do envio: falha não repete no mesmo dia).
 * $enviar(telefone, mensagem) => ['http_code'=>..,'body'=>..]. Devolve o que aconteceu, para o log do cron.
 */
function resumo_enviar_se_hora(PDO $pdo, string $marca, callable $enviar, array $cfg, string $empresa, string $appUrl): string
{
    $telefone = whatsapp_telefone_envio(resumo_telefone_config((string) ($cfg['resumo_whatsapp'] ?? '')));
    $hoje = date('Y-m-d');
    if ($telefone === '' || !resumo_hora_de_enviar(date('H:i'), $hoje, trim((string) @file_get_contents($marca)) ?: null)) {
        return '';
    }
    file_put_contents($marca, $hoje, LOCK_EX);
    $mensagem = mensagem_resumo_diario(resumo_buscar($pdo, $hoje), $empresa, $hoje, $appUrl);
    $res = $enviar($telefone, $mensagem);
    $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta, mensagem) VALUES (NULL, ?, 'resumo', ?, ?, ?)")
        ->execute([$telefone, (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500), $mensagem]);
    return (int) $res['http_code'] === 200 ? 'resumo: enviado' : 'resumo: falhou (HTTP ' . (int) $res['http_code'] . ')';
}
