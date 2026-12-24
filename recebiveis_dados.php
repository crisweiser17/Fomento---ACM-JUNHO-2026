<?php
// Regras da tela Recebíveis (abas, filtros, faixas de prazo, totais) sem HTML,
// para a listagem e as exportações (.csv/.ics) filtrarem igual, e o lançamento no lucro
// da operação do que entrou acima/abaixo da face. Testes: tests/recebiveis_dados_test.php

const RECEBIVEIS_STATUS_FECHADOS = "'Recebido', 'Compensado', 'Totalmente Compensado', 'Perdido'";
const RECEBIVEIS_STATUS_RECEBIDOS = ['Recebido', 'Compensado', 'Totalmente Compensado'];
const RECEBIVEIS_POR_PAGINA = [25, 50, 100];
// Quanto a parcela ainda deve (valor do contrato menos pagamentos parciais). Alias da tabela = r.
const SQL_SALDO_PARCELA = '(r.valor_original - r.valor_pago_parcial)';
// Caixa por data: na quitação (data_recebimento) entra só o resto; os parciais entraram nas datas deles
// (recebiveis_parciais_periodo). Capital na proporção do contrato.
const SQL_RECEBIDO_QUITACAO = '(COALESCE(r.valor_recebido, r.valor_original) - r.valor_pago_parcial)';
const SQL_CAPITAL_QUITACAO = '(r.valor_liquido_calc * (1 - r.valor_pago_parcial / GREATEST(r.valor_original, 0.01)))';

const RECEBIVEIS_ABAS = [
    'receber'   => "r.status NOT IN (" . RECEBIVEIS_STATUS_FECHADOS . ")",
    'recebidos' => "r.status IN ('Recebido', 'Compensado', 'Totalmente Compensado')",
    'perdas'    => "r.status = 'Perdido'",
    'todos'     => '',
];
const RECEBIVEIS_PRAZOS = [
    'foco'      => 'r.data_vencimento <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)',
    'todos'     => '',
    'atrasadas' => 'r.data_vencimento < CURDATE()',
    'hoje'      => 'r.data_vencimento = CURDATE()',
    'semana'    => 'r.data_vencimento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)',
    'a_vencer'  => 'r.data_vencimento >= CURDATE()',
];
const RECEBIVEIS_ORDENS = [
    'data_vencimento' => 'r.data_vencimento',
    'sacado_nome'     => 'sacado_nome',
    'valor_original'  => 'r.valor_original',
    'operacao_id'     => 'r.operacao_id',
    'data_recebimento' => 'r.data_recebimento',
];
// Links antigos (Home, Cobrança, favoritos) usavam ?quick_filter=
const RECEBIVEIS_QUICK_FILTER = [
    'a_receber'       => ['receber', 'a_vencer', ''],
    'vencendo_hoje'   => ['receber', 'hoje', ''],
    'vencendo_7_dias' => ['receber', 'semana', ''],
    'inadimplentes'   => ['receber', 'atrasadas', ''],
    'problemas'       => ['receber', 'todos', 'problema'],
    'recebidos'       => ['recebidos', 'todos', ''],
    'perdas'          => ['perdas', 'todos', ''],
    'todos'           => ['todos', 'todos', ''],
];

function recebiveis_data_valida(string $data): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $data);
    return $d && $d->format('Y-m-d') === $data ? $data : '';
}

function recebiveis_filtros(array $get): array
{
    $legado = RECEBIVEIS_QUICK_FILTER[$get['quick_filter'] ?? ''] ?? null;
    $aba = $legado[0] ?? (string) ($get['aba'] ?? '');
    $aba = isset(RECEBIVEIS_ABAS[$aba]) ? $aba : 'receber';
    $prazo = $legado[1] ?? (string) ($get['prazo'] ?? '');
    $situacao = $legado[2] ?? (string) ($get['situacao'] ?? '');
    $tipo = (string) ($get['tipo'] ?? '');
    $sort = (string) ($get['sort'] ?? '');
    $perPage = (int) ($get['per_page'] ?? 0);
    $cliente = ctype_digit((string) ($get['cliente_id'] ?? '')) ? (int) $get['cliente_id'] : 0;
    $busca = trim((string) ($get['search'] ?? ''));
    $ini = recebiveis_data_valida((string) ($get['data_inicio'] ?? ''));
    $fim = recebiveis_data_valida((string) ($get['data_fim'] ?? ''));
    $mesOp = recebiveis_data_valida(((string) ($get['mes_op'] ?? '')) . '-01') !== '' ? (string) $get['mes_op'] : '';
    // sem prazo escolhido: o dia a dia (atrasadas + 7 dias); quem busca algo específico quer achar em todas
    if ($prazo === '') {
        $prazo = $cliente || $busca !== '' || $ini !== '' || $fim !== '' || $mesOp !== '' ? 'todos' : 'foco';
    }

    return [
        'aba'         => $aba,
        // prazo e situação só existem dentro de "A receber"
        'prazo'       => $aba === 'receber' && isset(RECEBIVEIS_PRAZOS[$prazo]) ? $prazo : 'todos',
        'situacao'    => $aba === 'receber' && $situacao === 'problema' ? 'problema' : '',
        'tipo'        => in_array($tipo, ['emprestimo', 'antecipacao'], true) ? $tipo : '',
        // ficha do cliente: parcelas onde ele é o cedente ou o devedor
        'cliente_id'  => $cliente,
        'search'      => $busca,
        'data_inicio' => $ini,
        'data_fim'    => $fim,
        // mês em que a operação foi feita (YYYY-MM), vindo das Safras
        'mes_op'      => $mesOp,
        // Recebidos abre pelo que entrou por último; as outras pelo vencimento
        'sort'        => isset(RECEBIVEIS_ORDENS[$sort]) ? $sort : ($aba === 'recebidos' ? 'data_recebimento' : 'data_vencimento'),
        // sem escolha: "A receber" do mais antigo; as outras abas do mais recente
        'dir'         => in_array($get['dir'] ?? '', ['asc', 'desc'], true) ? $get['dir'] : ($aba === 'receber' ? 'asc' : 'desc'),
        'page'        => max(1, (int) ($get['page'] ?? 1)),
        'per_page'    => in_array($perPage, RECEBIVEIS_POR_PAGINA, true) ? $perPage : RECEBIVEIS_POR_PAGINA[0],
    ];
}

/**
 * WHERE + parâmetros nomeados. Espera os aliases r (recebiveis), o (operacoes),
 * s (cedente) e sac (sacado). $comAba = false serve para contar as abas.
 */
function recebiveis_where(array $f, bool $comAba = true): array
{
    $where = [];
    $params = [];
    if ($comAba && RECEBIVEIS_ABAS[$f['aba']] !== '') {
        $where[] = RECEBIVEIS_ABAS[$f['aba']];
    }
    if ($comAba && RECEBIVEIS_PRAZOS[$f['prazo']] !== '') {
        $where[] = RECEBIVEIS_PRAZOS[$f['prazo']];
    }
    if ($comAba && $f['situacao'] === 'problema') {
        $where[] = "r.status = 'Problema'";
    }
    if ($f['tipo'] !== '') {
        $where[] = 'o.tipo_operacao = :tipo';
        $params[':tipo'] = $f['tipo'];
    }
    if ($f['cliente_id'] > 0) {
        $where[] = '(o.cedente_id = :cliente_ced OR r.sacado_id = :cliente_sac)';
        $params[':cliente_ced'] = $f['cliente_id'];
        $params[':cliente_sac'] = $f['cliente_id'];
    }
    if ($f['data_inicio'] !== '') {
        $where[] = 'r.data_vencimento >= :data_inicio';
        $params[':data_inicio'] = $f['data_inicio'];
    }
    if ($f['data_fim'] !== '') {
        $where[] = 'r.data_vencimento <= :data_fim';
        $params[':data_fim'] = $f['data_fim'];
    }
    if ($f['mes_op'] !== '') {
        $where[] = 'o.data_operacao >= :mes_ini AND o.data_operacao < :mes_fim';
        $params[':mes_ini'] = $f['mes_op'] . '-01';
        $params[':mes_fim'] = date('Y-m-d', strtotime($f['mes_op'] . '-01 +1 month'));
    }
    if ($f['search'] !== '') {
        $where[] = '(CAST(r.id AS CHAR) LIKE :busca_id OR CAST(r.operacao_id AS CHAR) LIKE :busca_op'
            . ' OR CAST(r.valor_original AS CHAR) LIKE :busca_valor'
            . ' OR COALESCE(s.empresa, s.nome) LIKE :busca_cedente OR COALESCE(sac.empresa, sac.nome) LIKE :busca_sacado)';
        $like = '%' . $f['search'] . '%';
        // "1.020,01" (como a pessoa digita) vira "1020.01" (como o banco guarda); "1020.01" fica igual
        $busca = $f['search'];
        $valor = '%' . (str_contains($busca, ',') ? str_replace(['.', ','], ['', '.'], $busca) : $busca) . '%';
        $params += [':busca_id' => $like, ':busca_op' => $like, ':busca_valor' => $valor, ':busca_cedente' => $like, ':busca_sacado' => $like];
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

function recebiveis_ordem_sql(array $f): string
{
    $dir = strtoupper($f['dir']);
    // por devedor = agrupado: o cliente inteiro junto (mesmo com nome repetido), dentro dele pelo vencimento
    if ($f['sort'] === 'sacado_nome') {
        return "sacado_nome $dir, r.sacado_id, r.data_vencimento, r.id";
    }
    return RECEBIVEIS_ORDENS[$f['sort']] . " $dir, r.id $dir";
}

/** Subtotal por devedor (sacado_id => qtd, total) para o agrupado por cliente; valor igual ao de recebiveis_resumo. */
function recebiveis_por_devedor(array $linhas): array
{
    $out = [];
    foreach ($linhas as $l) {
        $face = (float) $l['valor_original'];
        $valor = match (true) {
            in_array($l['status'], RECEBIVEIS_STATUS_RECEBIDOS, true) => (float) ($l['valor_recebido'] ?? 0) ?: $face,
            $l['status'] === 'Perdido' => $face,
            default => (float) $l['valor_atual'],
        };
        $id = (int) ($l['sacado_id'] ?? 0);
        $out[$id] ??= ['qtd' => 0, 'total' => 0.0];
        $out[$id]['qtd']++;
        $out[$id]['total'] += $valor;
    }
    return $out;
}

function recebiveis_dias(string $vencimento, string $hoje): int
{
    $v = new DateTime(substr($vencimento, 0, 10));
    $h = new DateTime($hoje);
    return (int) $h->diff($v)->format('%r%a');
}

function recebiveis_faixa(string $vencimento, string $hoje): string
{
    $dias = recebiveis_dias($vencimento, $hoje);
    if ($dias < 0) return 'atrasadas';
    if ($dias === 0) return 'hoje';
    return $dias <= 7 ? 'semana' : 'depois';
}

function recebiveis_aberto(string $status): bool
{
    return !in_array($status, array_merge(RECEBIVEIS_STATUS_RECEBIDOS, ['Perdido']), true);
}

/**
 * Totais da aba. Cada linha: status, data_vencimento, valor_original, valor_atual
 * (com juros de hoje quando atrasada) e, se recebida, valor_recebido.
 */
function recebiveis_resumo(array $linhas, string $hoje): array
{
    $r = ['falta_atual' => 0.0, 'falta_face' => 0.0, 'atrasado_qtd' => 0, 'atrasado_atual' => 0.0,
          'a_vencer_qtd' => 0, 'a_vencer' => 0.0, 'recebido' => 0.0, 'recebido_qtd' => 0, 'perdido' => 0.0, 'faixas' => []];
    foreach ($linhas as $l) {
        $face = (float) $l['valor_original'];
        if (in_array($l['status'], RECEBIVEIS_STATUS_RECEBIDOS, true)) {
            // recebido pelo valor cheio deixa valor_recebido vazio
            $r['recebido'] += (float) ($l['valor_recebido'] ?? 0) ?: $face;
            $r['recebido_qtd']++;
            continue;
        }
        if ($l['status'] === 'Perdido') {
            $r['perdido'] += $face;
            continue;
        }
        $atual = (float) $l['valor_atual'];
        $faixa = recebiveis_faixa($l['data_vencimento'], $hoje);
        $r['falta_atual'] += $atual;
        $r['falta_face'] += $face;
        if ($faixa === 'atrasadas') {
            $r['atrasado_qtd']++;
            $r['atrasado_atual'] += $atual;
        } else {
            $r['a_vencer_qtd']++;
            $r['a_vencer'] += $atual;
        }
        $r['faixas'][$faixa] ??= ['qtd' => 0, 'total' => 0.0];
        $r['faixas'][$faixa]['qtd']++;
        $r['faixas'][$faixa]['total'] += $atual;
    }
    return $r;
}

/** "n/m" de cada parcela dentro da sua operação, na ordem de vencimento. */
function recebiveis_parcelas(array $pares): array
{
    $porOp = [];
    foreach ($pares as $p) {
        $porOp[$p['operacao_id']][] = $p;
    }
    $saida = [];
    foreach ($porOp as $lista) {
        usort($lista, static fn($a, $b) => [$a['data_vencimento'], $a['id']] <=> [$b['data_vencimento'], $b['id']]);
        foreach ($lista as $i => $p) {
            $saida[$p['id']] = ($i + 1) . '/' . count($lista);
        }
    }
    return $saida;
}

/** Quanto a parcela soma ao lucro da operação: juros (+) ou desconto (−) sobre a face, só se recebida. */
function recebiveis_ajuste_lucro(string $status, ?float $valorRecebido, float $face): float
{
    // 'Compensado' com valor recebido = quitada numa renovação com abatimento (desconto ou multa).
    return in_array($status, ['Recebido', 'Compensado'], true) && $valorRecebido !== null ? round($valorRecebido - $face, 2) : 0.0;
}

/**
 * Leva para operacoes.total_lucro_liquido_calc a diferença entre o ajuste devido agora e o já
 * lançado (recebiveis.ajuste_lucro). Idempotente: chamar depois de toda baixa/estorno.
 * Parcela recebida antes desta regra tem ajuste_lucro 0, então desfazer não tira o que nunca somou.
 */
function recebiveis_lancar_ajuste_lucro(PDO $pdo, int $id): float
{
    $propria = !$pdo->inTransaction();
    if ($propria) {
        $pdo->beginTransaction();
    }
    try {
        $stmt = $pdo->prepare('SELECT operacao_id, status, valor_original, valor_recebido, ajuste_lucro FROM recebiveis WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        $delta = 0.0;
        if ($r) {
            $recebido = $r['valor_recebido'] !== null ? (float) $r['valor_recebido'] : null;
            $novo = recebiveis_ajuste_lucro((string) $r['status'], $recebido, (float) $r['valor_original']);
            $delta = round($novo - (float) $r['ajuste_lucro'], 2);
            if ($delta != 0.0) {
                $pdo->prepare('UPDATE operacoes SET total_lucro_liquido_calc = COALESCE(total_lucro_liquido_calc, 0) + ? WHERE id = ?')
                    ->execute([$delta, (int) $r['operacao_id']]);
                $pdo->prepare('UPDATE recebiveis SET ajuste_lucro = ? WHERE id = ?')->execute([$novo, $id]);
            }
        }
        if ($propria) {
            $pdo->commit();
        }
        return $delta;
    } catch (Throwable $e) {
        if ($propria && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Como a parcela foi baixada, para mostrar ao lado do "pago em". $r: linha com baixa_por,
 * baixa_usuario (e-mail do usuário deste sistema, via JOIN) e baixa_usuario_nome (usuário do sistema antigo).
 * baixa_por: 'manual', 'pix' (Santander, automática), 'renovacao' (abatimento), 'migracao' (antiga, sem registro).
 */
function recebiveis_baixa_texto(array $r): string
{
    $usuario = ($r['baixa_usuario'] ?? '') ?: ($r['baixa_usuario_nome'] ?? '');
    $quem = $usuario !== '' ? " por $usuario" : '';
    return match ($r['baixa_por'] ?? null) {
        'pix' => 'baixa automática Santander',
        'manual' => 'baixa manual' . $quem,
        'renovacao' => 'baixa na renovação' . $quem,
        'migracao' => 'baixa no sistema antigo, sem registro de quem fez',
        default => '',
    };
}

const RECEBIVEIS_PLANILHA_COLUNAS = ['Vencimento', 'Cliente', 'Telefone', 'Operação', 'Parcela', 'Tipo', 'Situação', 'Dias de atraso',
    'Valor da parcela', 'Valor atualizado hoje', 'Recebido em', 'Valor recebido', 'Forma', 'Baixa', 'Cedente'];

/** Uma linha da planilha. $r: linha do banco + valor_atual (com juros, se atrasada). Dinheiro com vírgula (Excel pt-BR). */
function recebiveis_linha_planilha(array $r, string $hoje): array
{
    $moeda = static fn($v): string => $v === null || $v === '' ? '' : number_format((float) $v, 2, ',', '');
    $data = static fn(?string $v): string => $v ? date('d/m/Y', strtotime(substr($v, 0, 10))) : '';
    $aberta = !in_array($r['status'], ['Recebido', 'Compensado', 'Totalmente Compensado', 'Perdido'], true);
    $atrasada = $aberta && $r['data_vencimento'] < $hoje;
    $situacao = match (true) {
        $r['status'] === 'Recebido' => 'Recebida',
        $r['status'] === 'Perdido' => 'Perdida',
        in_array($r['status'], ['Compensado', 'Totalmente Compensado'], true) => 'Compensada',
        $r['status'] === 'Problema' => 'Com problema',
        $atrasada => 'Atrasada',
        default => 'A vencer',
    };
    return [
        $data($r['data_vencimento']),
        (string) ($r['sacado_nome'] ?? ''),
        (string) ($r['telefone'] ?? ''),
        (int) $r['operacao_id'],
        $r['numero_parcela'] . '/' . $r['total_parcelas'],
        $r['tipo_operacao'] === 'emprestimo' ? 'Empréstimo' : 'Antecipação',
        $situacao,
        $atrasada ? -recebiveis_dias($r['data_vencimento'], $hoje) : '',
        $moeda($r['valor_original']),
        $aberta ? $moeda($r['valor_atual']) : $moeda($r['valor_original']),
        $data($r['data_recebimento']),
        $moeda($r['valor_recebido']),
        (string) ($r['forma_recebimento'] ?? ''),
        recebiveis_baixa_texto($r),
        $r['tipo_operacao'] === 'emprestimo' ? '' : (string) ($r['cedente_nome'] ?? ''),
    ];
}

/** Data do recebimento informada na baixa manual: vazia = hoje; inválida ou no futuro = null (recusar). */
function recebiveis_data_recebimento(string $data, string $hoje): ?string
{
    $data = trim($data);
    if ($data === '') {
        return $hoje;
    }
    $valida = recebiveis_data_valida($data);
    return $valida !== '' && $valida <= $hoje ? $valida : null;
}

/**
 * Baixa abaixo do saldo da parcela em aberto = cliente pagou só uma parte: [pago, resto que continua devendo].
 * null = quita a parcela (valor cheio, com juros, desconto escolhido ou edição de baixa já feita).
 */
function recebiveis_pagamento_parcial(string $statusAntes, ?float $pago, float $saldo, bool $comDesconto): ?array
{
    if ($comDesconto || !recebiveis_reprogramavel($statusAntes) || $pago === null || $pago <= 0 || $pago >= $saldo - 0.004) {
        return null;
    }
    return [round($pago, 2), round($saldo - $pago, 2)];
}

/**
 * Valor da quitação: o que entrou agora + o que já tinha entrado em pagamentos parciais (vira valor_recebido).
 * Sem valor informado: sem parciais fica vazio (= valor cheio); com parciais, o saldo é o que entrou agora.
 */
function recebiveis_total_recebido(?float $agora, float $pagoParcial, float $face): ?float
{
    if ($pagoParcial <= 0) {
        return $agora;
    }
    return round(($agora ?? ($face - $pagoParcial)) + $pagoParcial, 2);
}

/** Quanto a parcela ainda deve: valor do contrato menos pagamentos parciais (só enquanto aberta). */
function recebiveis_saldo(array $r): float
{
    $face = (float) $r['valor_original'];
    return recebiveis_aberto((string) ($r['status_real'] ?? $r['status'])) ? round($face - (float) ($r['valor_pago_parcial'] ?? 0), 2) : $face;
}

/**
 * Pagamento parcial: a parcela continua a mesma (n/m e valor do contrato não mudam), em aberto, e o saldo
 * devedor cai (SQL_SALDO_PARCELA). Total e lucro da operação não mudam. Chamar dentro de transação.
 */
function recebiveis_registrar_pagamento_parcial(PDO $pdo, int $id, float $valor, string $data, ?int $usuarioId): void
{
    $pdo->prepare('INSERT INTO recebiveis_pagamentos (recebivel_id, valor, data_pagamento, usuario_id) VALUES (?, ?, ?, ?)')
        ->execute([$id, $valor, $data, $usuarioId]);
    // Saldo novo: o Pix sai com txid novo (pix_versao) em vez do cob antigo com o valor cheio.
    $pdo->prepare('UPDATE recebiveis SET valor_pago_parcial = valor_pago_parcial + ?, pix_versao = pix_versao + 1 WHERE id = ?')
        ->execute([$valor, $id]);
    recebiveis_anotar_pagamento($pdo, $id, $usuarioId, 'Pagamento parcial de %s em %s. Continuam em aberto %s nesta parcela.', $valor, $data);
}

/** Desfaz um pagamento parcial lançado errado (só com a parcela ainda em aberto). Devolve o id da parcela ou null. */
function recebiveis_desfazer_pagamento_parcial(PDO $pdo, int $pagamentoId, ?int $usuarioId): ?int
{
    $stmt = $pdo->prepare('SELECT p.recebivel_id, p.valor, p.data_pagamento, r.status FROM recebiveis_pagamentos p
                             JOIN recebiveis r ON r.id = p.recebivel_id WHERE p.id = ? FOR UPDATE');
    $stmt->execute([$pagamentoId]);
    $p = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$p || !recebiveis_reprogramavel((string) $p['status'])) {
        return null;
    }
    $id = (int) $p['recebivel_id'];
    $pdo->prepare('DELETE FROM recebiveis_pagamentos WHERE id = ?')->execute([$pagamentoId]);
    $pdo->prepare('UPDATE recebiveis SET valor_pago_parcial = valor_pago_parcial - ?, pix_versao = pix_versao + 1 WHERE id = ?')
        ->execute([$p['valor'], $id]);
    recebiveis_anotar_pagamento($pdo, $id, $usuarioId, 'Pagamento parcial de %s (%s) desfeito. Em aberto: %s.', (float) $p['valor'], (string) $p['data_pagamento']);
    return $id;
}

/** Anotação na operação com valor, data e saldo atual da parcela (%s, %s, %s nessa ordem). */
function recebiveis_anotar_pagamento(PDO $pdo, int $id, ?int $usuarioId, string $modelo, float $valor, string $data): void
{
    $br = static fn(float $x) => 'R$ ' . number_format($x, 2, ',', '.');
    $stmt = $pdo->prepare('SELECT operacao_id, valor_original - valor_pago_parcial FROM recebiveis WHERE id = ?');
    $stmt->execute([$id]);
    $linha = $stmt->fetch(PDO::FETCH_NUM);
    if ($linha === false) {
        throw new RuntimeException("Parcela #$id não encontrada para anotar o pagamento.");
    }
    [$operacaoId, $saldo] = $linha;
    $pdo->prepare('INSERT INTO operacao_anotacoes (operacao_id, recebivel_id, usuario_id, anotacao, data_criacao) VALUES (?, ?, ?, ?, NOW())')
        ->execute([(int) $operacaoId, $id, $usuarioId, sprintf($modelo, $br($valor), date('d/m/Y', strtotime($data)), $br((float) $saldo))]);
}

/**
 * Pagamentos parciais num período (null = desde sempre), por tipo de operação e, se $porMes, por mês:
 * [[tipo_operacao, mes, recebido, capital]]. Lucro = recebido − capital. Soma com as quitações (SQL_*_QUITACAO).
 */
function recebiveis_parciais_periodo(PDO $pdo, ?string $ini, ?string $fim, bool $porMes = false): array
{
    $mes = $porMes ? "DATE_FORMAT(p.data_pagamento, '%Y-%m')" : "''";
    $stmt = $pdo->prepare("SELECT o.tipo_operacao, $mes AS mes, SUM(p.valor) AS recebido,
                                  SUM(p.valor * r.valor_liquido_calc / GREATEST(r.valor_original, 0.01)) AS capital
                             FROM recebiveis_pagamentos p
                             JOIN recebiveis r ON r.id = p.recebivel_id
                             JOIN operacoes o ON o.id = r.operacao_id
                            WHERE " . ($ini === null ? '1=1' : 'p.data_pagamento BETWEEN ? AND ?') . "
                            GROUP BY o.tipo_operacao, mes");
    $stmt->execute($ini === null ? [] : [$ini, $fim]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Pagamentos parciais por parcela: [recebivel_id => [linhas]], mais antigo primeiro. */
function recebiveis_pagamentos_parciais(PDO $pdo, array $ids): array
{
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if ($ids === []) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT id, recebivel_id, valor, data_pagamento FROM recebiveis_pagamentos
                            WHERE recebivel_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY data_pagamento, id');
    $stmt->execute($ids);
    $saida = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
        $saida[(int) $p['recebivel_id']][] = $p;
    }
    return $saida;
}

/** Só parcela em aberto ou com problema é reprogramada (compensada parcial depende da face; resto já saiu). */
function recebiveis_reprogramavel(string $status): bool
{
    return in_array($status, ['Em Aberto', 'Problema'], true);
}

/** Novo valor e vencimento da parcela: valor > 0, data válida e não antes da operação. [valor, data, erro]. */
function recebiveis_reprogramacao(string $valor, string $data, string $dataOperacao): array
{
    $v = filter_var(trim($valor), FILTER_VALIDATE_FLOAT);
    if ($v === false || $v <= 0) {
        return [null, null, 'Informe um valor maior que zero.'];
    }
    $d = recebiveis_data_valida(trim($data));
    if ($d === '') {
        return [null, null, 'Data de vencimento inválida.'];
    }
    if ($d < substr($dataOperacao, 0, 10)) {
        return [null, null, 'O vencimento não pode ser antes da data da operação (' . date('d/m/Y', strtotime($dataOperacao)) . ').'];
    }
    return [round($v, 2), $d, ''];
}

/** Anotação que guarda o vencimento e o valor de antes (o UPDATE sobrescreve). */
function recebiveis_texto_reprogramacao(string $vencAntes, float $valorAntes, string $vencDepois, float $valorDepois): string
{
    $br = static fn(float $x) => 'R$ ' . number_format($x, 2, ',', '.');
    $partes = [];
    if ($vencAntes !== $vencDepois) {
        $partes[] = 'vencimento ' . date('d/m/Y', strtotime($vencAntes)) . ' → ' . date('d/m/Y', strtotime($vencDepois));
    }
    if (abs($valorAntes - $valorDepois) >= 0.005) {
        $partes[] = 'valor ' . $br($valorAntes) . ' → ' . $br($valorDepois);
    }
    return 'Parcela reprogramada: ' . implode(', ', $partes) . '.';
}

/** Link que abre o modal_reprogramar.php (vencimento/valor) em volta de $conteudo (HTML já escapado). */
function recebiveis_link_reprogramar(int $id, string $vencimento, float $valor, float $corrigido, string $descricao, string $conteudo): string
{
    return '<a href="#" class="link-reprogramar" title="Mudar vencimento ou valor (sem dar baixa)" data-reprogramar="' . $id
        . '" data-vencimento="' . htmlspecialchars(substr($vencimento, 0, 10)) . '" data-valor="' . $valor . '" data-corrigido="' . $corrigido
        . '" data-descricao="' . htmlspecialchars($descricao) . '">' . $conteudo . '</a>';
}

// Tipo do recebível na tela: [nome, plural, ícone bootstrap-icons]. Chaves = enum recebiveis.tipo_recebivel.
const TIPOS_RECEBIVEL_UI = [
    'parcela_emprestimo' => ['Parcela de empréstimo', 'parcelas de empréstimo', 'bi-cash-coin'],
    'duplicata' => ['Duplicata', 'duplicatas', 'bi-file-earmark-text'],
    'cheque' => ['Cheque', 'cheques', 'bi-card-heading'],
    'nota_promissoria' => ['Nota promissória', 'notas promissórias', 'bi-pen'],
    'boleto' => ['Boleto', 'boletos', 'bi-upc'],
    'fatura' => ['Fatura', 'faturas', 'bi-receipt'],
    'nota_fiscal' => ['Nota fiscal', 'notas fiscais', 'bi-file-earmark-ruled'],
    'outros' => ['Outros', 'outros', 'bi-three-dots'],
];

function tipo_recebivel_ui(?string $tipo): array
{
    return TIPOS_RECEBIVEL_UI[(string) $tipo] ?? TIPOS_RECEBIVEL_UI['outros'];
}

/** "5 faturas", "2 cheques · 1 duplicata": um item por tipo, o mais frequente primeiro. */
function recebiveis_resumo_tipos(array $tipos): array
{
    $contagem = array_count_values(array_map(fn($t) => isset(TIPOS_RECEBIVEL_UI[(string) $t]) ? (string) $t : 'outros', $tipos));
    arsort($contagem);
    $out = [];
    foreach ($contagem as $tipo => $qtd) {
        [$rotulo, $plural, $icone] = TIPOS_RECEBIVEL_UI[$tipo];
        $out[] = ['tipo' => $tipo, 'texto' => $qtd . ' ' . ($qtd === 1 ? mb_strtolower($rotulo) : $plural), 'icone' => $icone, 'rotulo' => $rotulo];
    }
    return $out;
}

/** O sacado quando todas as parcelas são do mesmo devedor (aí a coluna Sacado só repetiria); senão null. */
function recebiveis_sacado_unico(array $linhas): ?array
{
    $ids = array_unique(array_map(fn($l) => (int) ($l['sacado_id'] ?? 0), $linhas));
    if (count($ids) !== 1 || reset($ids) === 0) {
        return null;
    }
    return ['id' => reset($ids), 'nome' => (string) $linhas[0]['sacado_nome']];
}
