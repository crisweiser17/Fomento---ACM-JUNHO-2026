<?php
/**
 * Avisos automáticos de cobrança por WhatsApp (Z-API), rodados pelo cron a cada 30 min.
 *   - Vence amanhã: lembrete por parcela de empréstimo, 1x (o log auto_vespera com HTTP 200 é a marca).
 *   - Vence hoje: um aviso por parcela de empréstimo, 1x (flag alerta_dia_vencimento).
 *   - Vencidas: 1 mensagem por cliente com o resumo, só com a cobrança automática ligada
 *     (Configurações) ou cobrar_sempre na parcela. Todo dia ou só nos dias de atraso
 *     escolhidos (ex.: 1, 3, 5, 10). Perdas nunca são cobradas. Vencimento no sábado/domingo
 *     só conta atraso a partir do dia útil seguinte (cobranca_dia_util).
 * Só entre o horário de início (Configurações, padrão 06h) e 20h. Flags só mudam depois de HTTP 200 da Z-API.
 * Teste: tests/cobranca_automatica_test.php
 */
require_once __DIR__ . '/cobranca_dados.php';
require_once __DIR__ . '/cobranca_mensagens.php';
require_once __DIR__ . '/whatsapp_helpers.php';

const COBRANCA_HORA_INICIO = '06:00';
const COBRANCA_HORA_FIM = '20:00';
const COBRANCA_DIAS_PADRAO = '1, 3, 5, 10, 15, 30';

function cobranca_horario_permitido(string $horaMinuto, string $inicio = COBRANCA_HORA_INICIO): bool
{
    return $horaMinuto >= $inicio && $horaMinuto < COBRANCA_HORA_FIM;
}

/** Hora "HH:MM" válida e antes do fim; senão null. */
function cobranca_hora_valida(string $hora): ?string
{
    return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora) && $hora < COBRANCA_HORA_FIM ? $hora : null;
}

function cobranca_config(): array
{
    return json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true) ?: [];
}

/** Chave liga/desliga de Configurações (config.json); ausente = desligada. */
function cobranca_config_ligada(string $chave): bool
{
    return !empty(cobranca_config()[$chave]);
}

function cobranca_hora_inicio(): string
{
    return cobranca_hora_valida((string) (cobranca_config()['cobranca_hora_inicio'] ?? '')) ?? COBRANCA_HORA_INICIO;
}

/** "5, 1,3" => [1, 3, 5]: dias positivos, sem repetir, em ordem. */
function cobranca_dias_lista(string $texto): array
{
    $dias = array_unique(array_filter(array_map('intval', preg_split('/[^\d-]+/', $texto)), static fn($d) => $d > 0));
    sort($dias);
    return array_values($dias);
}

/** Dias de atraso em que as vencidas são cobradas; [] = todo dia. */
function cobranca_dias_atraso(): array
{
    $cfg = cobranca_config();
    return ($cfg['cobranca_frequencia'] ?? 'diaria') === 'escalonada'
        ? cobranca_dias_lista((string) ($cfg['cobranca_dias_atraso'] ?? COBRANCA_DIAS_PADRAO))
        : [];
}

/**
 * Algum dia da lista já chegou e ainda não foi avisado depois dele?
 * Recupera dia perdido (servidor fora no dia 3 => cobra no 4); depois do último, para.
 */
function cobranca_passo_pendente(string $vencimento, ?string $ultimoAviso, string $hoje, array $dias): bool
{
    $atraso = (int) (new DateTime($vencimento))->diff(new DateTime($hoje))->format('%r%a');
    foreach (array_reverse($dias) as $d) {
        if ($d <= $atraso) {
            $dataDoPasso = date('Y-m-d', strtotime("$vencimento +$d days"));
            return $ultimoAviso === null || $ultimoAviso < $dataDoPasso;
        }
    }
    return false;
}

/** Sábado/domingo => segunda seguinte; dia de semana fica igual. shortcut: não conhece feriados. */
function cobranca_dia_util(string $ymd): string
{
    $semana = (int) date('N', strtotime($ymd));
    return $semana >= 6 ? date('Y-m-d', strtotime($ymd . ' +' . (8 - $semana) . ' days')) : $ymd;
}

/** Chave geral dos avisos pelo WhatsApp (vence hoje + vencidas). Desligada até o sistema antigo sair do ar. */
function cobranca_avisos_ligados(): bool
{
    return cobranca_config_ligada('avisos_whatsapp');
}

/** Liga/desliga a cobrança automática das vencidas (só vale com os avisos ligados). */
function cobranca_automatica_ligada(): bool
{
    return cobranca_config_ligada('cobranca_automatica');
}

/**
 * Decide o que enviar (puro). Linhas vêm de cobranca_buscar_avisos().
 * @return array<int, array{tipo:string, telefone:string, mensagem:string, ids:int[]}>
 */
function cobranca_planejar_avisos(array $venceHoje, array $vencidas, bool $automatica, string $empresa, callable $link, ?string $hoje = null, array $diasAtraso = [], array $venceAmanha = []): array
{
    $plano = [];
    foreach ($venceAmanha as $l) {
        $tel = whatsapp_telefone_envio($l['telefone_cobranca']);
        if ($tel === '') {
            continue;
        }
        $plano[] = ['tipo' => 'vespera', 'telefone' => $tel, 'ids' => [(int) $l['id']], 'mensagem' => mensagem_cobranca_parcela([
            'nome' => $l['devedor_nome'], 'empresa' => $empresa, 'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'],
            'vencimento' => $l['data_vencimento'], 'valor_original' => $l['valor_original'], 'valor_atual' => $l['valor_atual'],
            'copia_cola' => '', 'link' => $link((int) $l['id']),
        ], $hoje)];
    }
    foreach ($venceHoje as $l) {
        $tel = whatsapp_telefone_envio($l['telefone_cobranca']);
        if ($tel === '') {
            continue;
        }
        $plano[] = ['tipo' => 'vencimento', 'telefone' => $tel, 'ids' => [(int) $l['id']], 'mensagem' => mensagem_cobranca_parcela([
            'nome' => $l['devedor_nome'], 'empresa' => $empresa, 'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'],
            'vencimento' => $l['data_vencimento'], 'valor_original' => $l['valor_original'], 'valor_atual' => $l['valor_atual'],
            'copia_cola' => '', 'link' => $link((int) $l['id']),
        ], $hoje)];
    }

    $dataHoje = $hoje ?? date('Y-m-d');
    $vezHoje = static fn($l) => !empty($l['cobrar_sempre']) || $diasAtraso === []
        || cobranca_passo_pendente(cobranca_dia_util($l['data_vencimento']), $l['data_alerta'] ?? null, $dataHoje, $diasAtraso);
    // venceu no fim de semana: só está atrasada depois do dia útil seguinte
    $elegiveis = array_filter($vencidas, static fn($l) => ($automatica || !empty($l['cobrar_sempre'])) && cobranca_dia_util($l['data_vencimento']) < $dataHoje);
    foreach (cobranca_agrupar(array_values($elegiveis), 'sacado_id') as $g) {
        $tel = whatsapp_telefone_envio($g['linhas'][0]['telefone_cobranca']);
        // uma parcela no dia de cobrar leva todas as vencidas do cliente na mesma mensagem
        if ($tel === '' || !array_filter($g['linhas'], $vezHoje)) {
            continue;
        }
        $parcelas = array_map(static fn($l) => [
            'numero' => $l['numero_parcela'], 'total' => $l['total_parcelas'], 'vencimento' => $l['data_vencimento'],
            'valor_original' => $l['valor_original'], 'valor_atual' => $l['valor_atual'], 'link' => $link((int) $l['id']),
        ], $g['linhas']);
        $plano[] = ['tipo' => 'atraso', 'telefone' => $tel, 'ids' => array_map('intval', array_column($g['linhas'], 'id')),
            'mensagem' => mensagem_cobranca_cliente((string) $g['linhas'][0]['devedor_nome'], $empresa, $parcelas)];
    }
    return $plano;
}

/** [vence hoje ainda não avisadas, vencidas ainda não cobradas hoje, vence amanhã sem lembrete] — só empréstimo. */
function cobranca_buscar_avisos(PDO $pdo): array
{
    // valor_original aqui = saldo em aberto (contrato menos pagamentos parciais): é o que se cobra
    $sql = "SELECT r.id, r.sacado_id, (r.valor_original - r.valor_pago_parcial) AS valor_original, r.data_vencimento, r.cobrar_sempre, r.data_alerta,
                   COALESCE(s.empresa, s.nome) AS devedor_nome, COALESCE(NULLIF(s.whatsapp, ''), s.telefone) AS telefone_cobranca,
                   " . SQL_NUMERO_PARCELA . " AS numero_parcela, " . SQL_TOTAL_PARCELAS . " AS total_parcelas
              FROM recebiveis r
              JOIN operacoes o ON o.id = r.operacao_id
              JOIN clientes s ON s.id = r.sacado_id
             WHERE o.tipo_operacao = 'emprestimo' AND r.status IN ('Em Aberto', 'Problema', 'Parcialmente Compensado') AND %s
             ORDER BY r.data_vencimento, r.id";
    $hoje = $pdo->query(sprintf($sql, "r.data_vencimento = CURDATE() AND (r.alerta_dia_vencimento IS NULL OR r.alerta_dia_vencimento < CURDATE())"))->fetchAll(PDO::FETCH_ASSOC);
    $vencidas = $pdo->query(sprintf($sql, "r.data_vencimento < CURDATE() AND (r.data_alerta IS NULL OR r.data_alerta < CURDATE())"))->fetchAll(PDO::FETCH_ASSOC);
    $amanha = $pdo->query(sprintf($sql, "r.data_vencimento = CURDATE() + INTERVAL 1 DAY
        AND NOT EXISTS (SELECT 1 FROM whatsapp_envios w WHERE w.recebivel_id = r.id AND w.tipo = 'auto_vespera' AND w.http_code = 200)"))->fetchAll(PDO::FETCH_ASSOC);

    $completar = static function (array $l): array {
        $l['valor_original'] = (float) $l['valor_original'];
        $l['valor_atual'] = (float) calcularValorCorrigido($l['valor_original'], $l['data_vencimento'])['valor_corrigido'];
        return $l;
    };
    return [array_map($completar, $hoje), array_map($completar, $vencidas), array_map($completar, $amanha)];
}

/**
 * Executa os avisos. $enviar(telefone, mensagem) => ['http_code'=>..,'body'=>..] (Z-API por padrão).
 * @return array{enviados:int, falhas:int, motivo:string}
 */
function cobranca_enviar_avisos(PDO $pdo, callable $enviar, string $empresa, callable $link): array
{
    $inicio = cobranca_hora_inicio();
    if (!cobranca_horario_permitido(date('H:i'), $inicio)) {
        return ['enviados' => 0, 'falhas' => 0, 'motivo' => 'fora do horário (' . $inicio . '–' . COBRANCA_HORA_FIM . ')'];
    }
    [$hoje, $vencidas, $amanha] = cobranca_buscar_avisos($pdo);
    $plano = cobranca_planejar_avisos($hoje, $vencidas, cobranca_automatica_ligada(), $empresa, $link, null, cobranca_dias_atraso(), $amanha);

    $log = $pdo->prepare("INSERT INTO whatsapp_envios (recebivel_id, telefone, tipo, http_code, resposta, mensagem) VALUES (?, ?, ?, ?, ?, ?)");
    $out = ['enviados' => 0, 'falhas' => 0, 'motivo' => ''];
    foreach ($plano as $envio) {
        $res = $enviar($envio['telefone'], $envio['mensagem']);
        $ok = (int) $res['http_code'] === 200;
        foreach ($envio['ids'] as $id) {
            $log->execute([$id, $envio['telefone'], 'auto_' . $envio['tipo'], (int) $res['http_code'], mb_substr((string) ($res['error'] ?? $res['body']), 0, 500), $envio['mensagem']]);
        }
        if (!$ok) {
            $out['falhas']++;
            continue;
        }
        $out['enviados']++;
        if ($envio['tipo'] === 'vespera') {
            continue; // a marca do lembrete é a própria linha no log
        }
        $marcas = implode(',', array_fill(0, count($envio['ids']), '?'));
        $sql = $envio['tipo'] === 'vencimento'
            ? "UPDATE recebiveis SET alerta_dia_vencimento = CURDATE() WHERE id IN ($marcas)"
            : "UPDATE recebiveis SET data_alerta = CURDATE(), cobrar_sempre = 0 WHERE id IN ($marcas)";
        $pdo->prepare($sql)->execute($envio['ids']);
    }
    return $out;
}
