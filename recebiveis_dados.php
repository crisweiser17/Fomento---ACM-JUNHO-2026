<?php
// Regras da tela Recebíveis (abas, filtros, faixas de prazo, totais) sem HTML,
// para a listagem e as exportações (.csv/.ics) filtrarem igual, e o lançamento no lucro
// da operação do que entrou acima/abaixo da face. Testes: tests/recebiveis_dados_test.php

const RECEBIVEIS_STATUS_FECHADOS = "'Recebido', 'Compensado', 'Totalmente Compensado', 'Perdido'";
const RECEBIVEIS_STATUS_RECEBIDOS = ['Recebido', 'Compensado', 'Totalmente Compensado'];
const RECEBIVEIS_POR_PAGINA = [25, 50, 100];

const RECEBIVEIS_ABAS = [
    'receber'   => "r.status NOT IN (" . RECEBIVEIS_STATUS_FECHADOS . ")",
    'recebidos' => "r.status IN ('Recebido', 'Compensado', 'Totalmente Compensado')",
    'perdas'    => "r.status = 'Perdido'",
    'todos'     => '',
];
const RECEBIVEIS_PRAZOS = [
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

    return [
        'aba'         => $aba,
        // prazo e situação só existem dentro de "A receber"
        'prazo'       => $aba === 'receber' && isset(RECEBIVEIS_PRAZOS[$prazo]) ? $prazo : 'todos',
        'situacao'    => $aba === 'receber' && $situacao === 'problema' ? 'problema' : '',
        'tipo'        => in_array($tipo, ['emprestimo', 'antecipacao'], true) ? $tipo : '',
        // ficha do cliente: parcelas onde ele é o cedente ou o devedor
        'cliente_id'  => ctype_digit((string) ($get['cliente_id'] ?? '')) ? (int) $get['cliente_id'] : 0,
        'search'      => trim((string) ($get['search'] ?? '')),
        'data_inicio' => recebiveis_data_valida((string) ($get['data_inicio'] ?? '')),
        'data_fim'    => recebiveis_data_valida((string) ($get['data_fim'] ?? '')),
        'sort'        => isset(RECEBIVEIS_ORDENS[$sort]) ? $sort : 'data_vencimento',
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
    return RECEBIVEIS_ORDENS[$f['sort']] . ' ' . strtoupper($f['dir']) . ', r.id ASC';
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
