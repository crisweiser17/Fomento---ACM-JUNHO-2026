<?php
/**
 * Importa clientes, empréstimos e parcelas do Danilinho Cred (pasta csv/ da exportação).
 *
 *   php scripts/importar_danilinho.php <pasta_csv>               simula: importa, confere e desfaz
 *   php scripts/importar_danilinho.php <pasta_csv> --confirmar   grava de verdade
 *   php scripts/importar_danilinho.php <pasta_csv> --so-baixas [--confirmar]   só grava quem deu cada baixa (dados já importados)
 *
 * Quem deu cada baixa vem de <pasta_csv>/baixas.tsv, gerado do backup por scripts/danilinho_baixas.sh.
 * Sem esse arquivo as pagas ficam como "baixa no sistema antigo, sem registro de quem fez".
 *
 * Exige clientes/operacoes/recebiveis vazios: os IDs do Danilinho são mantidos (cliente, empréstimo
 * e parcela têm o mesmo número nos dois sistemas). Tudo numa transação; qualquer erro desfaz.
 * Teste das regras: tests/importar_danilinho_test.php
 */
if (PHP_SAPI !== 'cli') { // o .htaccess não vale em todo servidor (nginx); pela web não existe
    http_response_code(404);
    exit;
}

const DANILINHO_PLACEHOLDER = '(cliente apagado)';

function dan_csv(string $arquivo): array
{
    $h = fopen($arquivo, 'r');
    if ($h === false) {
        throw new RuntimeException("não abriu $arquivo");
    }
    $cab = fgetcsv($h, null, ',', '"', '');
    $cab[0] = preg_replace('/^\xEF\xBB\xBF/', '', $cab[0]);
    $linhas = [];
    while (($l = fgetcsv($h, null, ',', '"', '')) !== false) {
        if ($l !== [null]) {
            $linhas[] = array_combine($cab, $l);
        }
    }
    fclose($h);
    return $linhas;
}

function dan_nulo(?string $v): ?string
{
    $v = trim((string) $v);
    return $v === '' ? null : $v;
}

/** Situação da parcela no Danilinho -> status do recebível. */
function dan_status(string $situacao): string
{
    return match ($situacao) {
        'Paga' => 'Recebido',
        'A vencer', 'Vencida' => 'Em Aberto',
        'Perdida (em aberto)' => 'Perdido',
        default => throw new RuntimeException("situação desconhecida: $situacao"),
    };
}

function dan_forma(string $forma): ?string
{
    $forma = trim($forma);
    return $forma === '' ? null : (strcasecmp($forma, 'pix') === 0 ? 'Pix' : $forma);
}

/**
 * Parte de capital de cada parcela (valor_liquido_calc): usa a "Parte sem juros" do Danilinho quando
 * ela soma o valor emprestado; senão (baixa/renegociação) reparte o emprestado na proporção do valor.
 * A última parcela leva os centavos, para a soma fechar exata.
 */
function dan_capital(float $emprestado, array $valores, array $partesSemJuros): array
{
    $n = count($valores);
    if ($n === 0) {
        return [];
    }
    if (abs(array_sum($partesSemJuros) - $emprestado) < 1) {
        $base = $partesSemJuros;
    } else {
        $total = array_sum($valores);
        $base = $total > 0 ? $valores : array_fill(0, $n, 1.0);
    }
    $somaBase = array_sum($base);
    $capital = [];
    foreach ($base as $i => $b) {
        $capital[$i] = round($emprestado * $b / $somaBase, 2);
    }
    $capital[$n - 1] = round($emprestado - array_sum(array_slice($capital, 0, $n - 1)), 2);
    return $capital;
}

/** Taxa mensal (decimal) que iguala as parcelas contratadas ao valor emprestado (Price). */
function dan_taxa_mensal(float $emprestado, int $parcelas, float $valorParcela, string $frequencia): float
{
    if ($emprestado <= 0 || $parcelas <= 0 || $valorParcela * $parcelas <= $emprestado) {
        return 0.0;
    }
    $vp = static fn(float $r): float => $valorParcela * (1 - (1 + $r) ** -$parcelas) / $r;
    [$lo, $hi] = [1e-9, 10.0];
    for ($i = 0; $i < 200; $i++) {
        $mid = ($lo + $hi) / 2;
        $vp($mid) > $emprestado ? $lo = $mid : $hi = $mid;
    }
    $taxa = ($lo + $hi) / 2;
    // Taxa por período; semanal vira mensal (~4,345 semanas/mês).
    return $frequencia === 'Semanal' ? (1 + $taxa) ** (52 / 12) - 1 : $taxa;
}

function dan_anotacoes(array $c): ?string
{
    $extras = [
        'Nascimento' => $c['Data de nascimento'], 'Indicação' => $c['Indicação'], 'Grupo' => $c['Grupo'],
        'Endereço secundário' => $c['Endereço secundário'], 'Observação' => $c['Observação'],
    ];
    $linhas = [];
    foreach ($extras as $rotulo => $v) {
        if (dan_nulo($v) !== null) {
            $linhas[] = "$rotulo: " . trim($v);
        }
    }
    if ($c['Status'] !== 'Ativo') {
        $linhas[] = "Situação no Danilinho: {$c['Status']}";
    }
    return $linhas ? implode("\n", $linhas) : null;
}

function dan_inserir_clientes(PDO $pdo, array $clientes): void
{
    $st = $pdo->prepare("INSERT INTO clientes (id, nome, email, telefone, tipo_pessoa, documento_principal, cpf, cnpj,
            logradouro, bairro, cidade, estado, cep, conta_pix, data_cadastro, anotacoes, porte)
        VALUES (:id, :nome, :email, :telefone, :tipo, :doc, :cpf, :cnpj, :logradouro, :bairro, :cidade, :estado,
            :cep, :pix, :cadastro, :anotacoes, :porte)");
    $stParente = $pdo->prepare("INSERT INTO clientes_parentes (cliente_id, nome, telefone, ordem) VALUES (?, ?, ?, 1)");
    foreach ($clientes as $c) {
        $doc = preg_replace('/\D/', '', $c['CPF']);
        $pj = strlen($doc) === 14;
        $st->execute([
            ':id' => (int) $c['ID cliente'], ':nome' => trim($c['Nome']), ':email' => dan_nulo($c['E-mail']),
            ':telefone' => dan_nulo($c['Telefone']), ':tipo' => $pj ? 'JURIDICA' : 'FISICA',
            ':doc' => $doc ?: null, ':cpf' => $pj ? null : ($doc ?: null), ':cnpj' => $pj ? $doc : null,
            ':logradouro' => dan_nulo($c['Endereço']), ':bairro' => dan_nulo($c['Bairro']),
            ':cidade' => dan_nulo($c['Cidade']), ':estado' => dan_nulo($c['UF']), ':cep' => dan_nulo($c['CEP']),
            ':pix' => dan_nulo($c['Chave Pix']), ':cadastro' => $c['Cadastrado em'] . ' 00:00:00',
            ':anotacoes' => dan_anotacoes($c), ':porte' => $pj ? null : 'PF',
        ]);
        $telSec = dan_nulo($c['Telefone secundário']);
        $nomeSec = dan_nulo($c['Contato secundário']);
        if ($telSec !== null || $nomeSec !== null) {
            $stParente->execute([(int) $c['ID cliente'], $nomeSec ?? 'Contato secundário', $telSec]);
        }
    }
}

function dan_inserir_operacao(PDO $pdo, ?int $id, string $data, float $taxa, float $liquido, float $original, string $notas): int
{
    $pdo->prepare("INSERT INTO operacoes (id, cedente_id, taxa_mensal, data_operacao, tipo_pagamento, tipo_operacao,
            total_original_calc, total_presente_calc, iof_total_calc, total_liquido_pago_calc, total_lucro_liquido_calc,
            incorre_custo_iof, cobrar_iof_cliente, notas)
        VALUES (?, NULL, ?, ?, 'direto', 'emprestimo', ?, ?, 0, ?, ?, 0, 0, ?)")
        ->execute([$id, round($taxa, 4), $data . ' 00:00:00', round($original, 2), $liquido, $liquido,
            round(max(0, $original - $liquido), 2), $notas]);
    return $id ?? (int) $pdo->lastInsertId();
}

/** $parcelas = linhas de parcelas.csv de uma operação; $capital = parte de capital de cada uma. */
function dan_inserir_parcelas(PDO $pdo, int $operacaoId, int $clienteId, array $parcelas, array $capital, string $tipo, bool $manterId): void
{
    $st = $pdo->prepare("INSERT INTO recebiveis (id, operacao_id, sacado_id, tipo_recebivel, valor_original, valor_recebido,
            data_vencimento, valor_presente_calc, iof_calc, valor_liquido_calc, status, data_recebimento,
            data_perda, motivo_perda, forma_recebimento, ref_pix, pix_e2e, baixa_por)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach (array_values($parcelas) as $i => $p) {
        $status = dan_status($p['Situação']);
        $pago = $status === 'Recebido';
        $st->execute([
            $manterId ? (int) $p['ID parcela'] : null, $operacaoId, $clienteId, $tipo, (float) $p['Valor da parcela'],
            $pago ? (float) $p['Valor da parcela'] : null, $p['Vencimento'], $capital[$i], $capital[$i], $status,
            $pago ? $p['Data do pagamento'] . ' 00:00:00' : null,
            $status === 'Perdido' ? dan_nulo($p['Data da perda']) : null,
            $status === 'Perdido' ? dan_nulo($p['Motivo da perda']) : null,
            $pago ? dan_forma($p['Forma de pagamento']) : null,
            // txid/E2E só de parcela paga (histórico): em aberta o app mexeria na cobrança viva do Danilinho.
            $pago ? dan_nulo($p['Ref. Pix (txid)']) : null,
            $pago ? dan_nulo($p['Pix E2E']) : null,
            $pago ? 'migracao' : null,
        ]);
    }
}

/** [baixa_por, nome] de uma linha do baixas.tsv. usuario_pgto 0 = o próprio Danilinho, pelo Pix do Santander. */
function dan_baixa(array $b): array
{
    $usuario = trim((string) $b['usuario_pgto']);
    if ($usuario === '0' || (in_array($usuario, ['', 'NULL'], true) && $b['tem_e2e'] === '1')) {
        return ['pix', null];
    }
    if (in_array($usuario, ['', 'NULL'], true)) {
        return ['migracao', null];
    }
    $nome = in_array(trim((string) $b['nome']), ['', 'NULL'], true) ? "usuário #$usuario do sistema antigo" : trim($b['nome']);
    return [str_starts_with((string) $b['forma'], 'Abatimento') ? 'renovacao' : 'manual', $nome];
}

/** Grava quem deu a baixa nas parcelas pagas que vieram do Danilinho. Devolve a contagem por tipo. */
function dan_aplicar_baixas(PDO $pdo, string $arquivo): array
{
    $h = fopen($arquivo, 'r');
    if ($h === false) {
        throw new RuntimeException("não abriu $arquivo");
    }
    $cab = fgetcsv($h, null, "\t", '"', '');
    $st = $pdo->prepare("UPDATE recebiveis SET baixa_por = ?, baixa_usuario_nome = ?
                          WHERE id = ? AND status = 'Recebido' AND baixa_por = 'migracao'");
    $n = [];
    while (($l = fgetcsv($h, null, "\t", '"', '')) !== false) {
        if ($l === [null]) {
            continue;
        }
        $b = array_combine($cab, $l);
        [$por, $nome] = dan_baixa($b);
        $st->execute([$por, $nome, (int) $b['id']]);
        if ($st->rowCount() > 0) {
            $n[$por] = ($n[$por] ?? 0) + 1;
        }
    }
    fclose($h);
    return $n;
}

function dan_notas_emprestimo(array $e): string
{
    // Cliente fica nas notas também: empréstimo sem parcela não tem outro vínculo com o tomador.
    $notas = ['Migrado do Danilinho Cred.', "Cliente Danilinho #{$e['ID cliente']} — " . trim($e['Cliente'])];
    if (dan_nulo($e['Observação']) !== null) {
        $notas[] = trim($e['Observação']);
    }
    if ($e['Frequência'] !== 'Mensal') {
        $notas[] = "Parcelas {$e['Frequência']}s.";
    }
    $notas[] = "Contrato: {$e['Qtd. parcelas']}x R$ " . number_format((float) $e['Valor da parcela'], 2, ',', '.')
        . " ({$e['Juros do empréstimo (%)']}% de juros no total).";
    if ($e['Situação'] === 'Perdido') {
        $notas[] = 'Dado como perdido em ' . $e['Data da perda'] . ($e['Motivo da perda'] !== '' ? ": {$e['Motivo da perda']}" : '') . '.';
    }
    return implode("\n", $notas);
}

function dan_importar(PDO $pdo, string $pasta): array
{
    foreach (['clientes', 'operacoes', 'recebiveis'] as $t) {
        if ((int) $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn() > 0) {
            throw new RuntimeException("tabela $t não está vazia: a importação mantém os IDs do Danilinho e precisa do banco limpo.");
        }
    }
    $clientes = dan_csv("$pasta/clientes.csv");
    $emprestimos = dan_csv("$pasta/emprestimos.csv");
    $parcelas = dan_csv("$pasta/parcelas.csv");
    $avulsas = dan_csv("$pasta/cobrancas_avulsas.csv");

    dan_inserir_clientes($pdo, $clientes);
    $existe = array_fill_keys(array_column($clientes, 'ID cliente'), true);
    $placeholder = null;
    $clienteDe = static function (string $id) use ($pdo, $existe, &$placeholder): int {
        if (isset($existe[$id])) {
            return (int) $id;
        }
        if ($placeholder === null) {
            $pdo->exec("INSERT INTO clientes (nome, tipo_pessoa, anotacoes) VALUES ('" . DANILINHO_PLACEHOLDER
                . "', 'FISICA', 'Empréstimos de clientes apagados no Danilinho Cred.')");
            $placeholder = (int) $pdo->lastInsertId();
        }
        return $placeholder;
    };

    // Parcela "Conta" que é a nº 1 perdida de um empréstimo: a parcela seguinte (id + 1) é do mesmo cliente.
    $emprestimoDaParcela = [];
    foreach ($parcelas as $p) {
        if ($p['Origem'] === 'Empréstimo') {
            $emprestimoDaParcela[$p['ID parcela']] = [$p['ID empréstimo'], $p['ID cliente']];
        }
    }
    $porEmprestimo = [];
    $foraDeEmprestimo = [];
    foreach ($parcelas as $p) {
        $seguinte = $emprestimoDaParcela[(string) ((int) $p['ID parcela'] + 1)] ?? null;
        if ($p['Origem'] === 'Conta' && $seguinte !== null && $seguinte[1] === $p['ID cliente']) {
            $porEmprestimo[$seguinte[0]][] = $p;
        } elseif ($p['Origem'] === 'Empréstimo') {
            $porEmprestimo[$p['ID empréstimo']][] = $p;
        } else {
            $foraDeEmprestimo[] = $p;
        }
    }

    foreach ($emprestimos as $e) {
        $ps = $porEmprestimo[$e['ID empréstimo']] ?? [];
        usort($ps, static fn($a, $b) => (int) $a['ID parcela'] <=> (int) $b['ID parcela']);
        $valores = array_map(static fn($p) => (float) $p['Valor da parcela'], $ps);
        $emprestado = (float) $e['Valor emprestado'];
        $opId = dan_inserir_operacao($pdo, (int) $e['ID empréstimo'], $e['Data do empréstimo'],
            dan_taxa_mensal($emprestado, (int) $e['Qtd. parcelas'], (float) $e['Valor da parcela'], $e['Frequência']),
            $emprestado, array_sum($valores), dan_notas_emprestimo($e));
        $capital = dan_capital($emprestado, $valores, array_map(static fn($p) => (float) $p['Parte sem juros'], $ps));
        dan_inserir_parcelas($pdo, $opId, $clienteDe($e['ID cliente']), $ps, $capital, 'parcela_emprestimo', true);
    }

    // Cobranças avulsas e "Conta": já pagas; entram como histórico sem lucro (capital = valor recebido).
    $grupos = [];
    foreach ($foraDeEmprestimo as $p) {
        $grupos[$p['Origem'] . '|' . $p['ID cliente'] . '|' . $p['Lançada em']][] = $p;
    }
    foreach ($grupos as $ps) {
        $p0 = $ps[0];
        $valores = array_map(static fn($p) => (float) $p['Valor da parcela'], $ps);
        $cob = array_values(array_filter($avulsas, static fn($a) => $a['ID cliente'] === $p0['ID cliente'] && $a['Data'] === $p0['Lançada em']));
        $nota = $p0['Origem'] === 'Cobrança'
            ? 'Migrado do Danilinho Cred: cobrança avulsa' . ($cob ? " #{$cob[0]['ID']}" : '') . '.'
            : 'Migrado do Danilinho Cred: cobrança lançada na conta (parcela #' . $p0['ID parcela'] . ').';
        $total = round(array_sum($valores), 2);
        $opId = dan_inserir_operacao($pdo, null, $p0['Lançada em'], 0, $total, $total, $nota);
        dan_inserir_parcelas($pdo, $opId, $clienteDe($p0['ID cliente']), $ps, $valores, 'outros', true);
    }

    return dan_esperado($clientes, $emprestimos, $parcelas, $placeholder !== null);
}

/** Totais que o banco tem que mostrar depois da importação, tirados dos próprios CSVs. */
function dan_esperado(array $clientes, array $emprestimos, array $parcelas, bool $comPlaceholder): array
{
    $esp = [
        'clientes' => count($clientes) + ($comPlaceholder ? 1 : 0),
        'empréstimos (valor emprestado)' => [count($emprestimos), round(array_sum(array_column($emprestimos, 'Valor emprestado')), 2)],
        'parcelas' => [count($parcelas), round(array_sum(array_column($parcelas, 'Valor da parcela')), 2)],
    ];
    foreach (['Recebido', 'Em Aberto', 'Perdido'] as $s) {
        $doStatus = array_filter($parcelas, static fn($p) => dan_status($p['Situação']) === $s);
        $esp["parcelas $s"] = [count($doStatus), round(array_sum(array_column($doStatus, 'Valor da parcela')), 2)];
    }
    return $esp;
}

function dan_obtido(PDO $pdo): array
{
    $q = static fn(string $sql): array => array_map(static fn($v) => is_numeric($v) && str_contains((string) $v, '.') ? round((float) $v, 2) : (int) $v,
        array_values($pdo->query($sql)->fetch(PDO::FETCH_NUM)));
    $obt = [
        'clientes' => $q('SELECT COUNT(*) FROM clientes')[0],
        'empréstimos (valor emprestado)' => $q("SELECT COUNT(*), SUM(total_liquido_pago_calc) FROM operacoes WHERE notas LIKE 'Migrado do Danilinho Cred.%'"),
        'parcelas' => $q('SELECT COUNT(*), SUM(valor_original) FROM recebiveis'),
    ];
    foreach (['Recebido', 'Em Aberto', 'Perdido'] as $s) {
        $obt["parcelas $s"] = $q("SELECT COUNT(*), COALESCE(SUM(valor_original), 0) FROM recebiveis WHERE status = '$s'");
    }
    return $obt;
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $pasta = rtrim($argv[1] ?? '', '/');
    $confirmar = in_array('--confirmar', $argv, true);
    $soBaixas = in_array('--so-baixas', $argv, true);
    $arquivoBaixas = "$pasta/baixas.tsv";
    if ($pasta === '' || !is_file($soBaixas ? $arquivoBaixas : "$pasta/clientes.csv")) {
        fwrite(STDERR, "uso: php scripts/importar_danilinho.php <pasta_csv> [--so-baixas] [--confirmar]\n");
        exit(1);
    }
    chdir(dirname(__DIR__));
    require dirname(__DIR__) . '/db_connection.php';
    echo 'Banco: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . ($confirmar ? " (GRAVANDO)\n" : " (simulação)\n");

    $pdo->beginTransaction();
    try {
        if ($soBaixas) {
            if (!is_file($arquivoBaixas)) {
                throw new RuntimeException("falta $arquivoBaixas (gere com scripts/danilinho_baixas.sh)");
            }
            echo 'Baixas: ' . json_encode(dan_aplicar_baixas($pdo, $arquivoBaixas), JSON_UNESCAPED_UNICODE) . "\n";
            $confirmar ? $pdo->commit() : $pdo->rollBack();
            echo $confirmar ? "Gravado.\n" : "Simulação ok — nada gravado. Rode de novo com --confirmar.\n";
            exit(0);
        }
        $esperado = dan_importar($pdo, $pasta);
        if (is_file($arquivoBaixas)) {
            echo 'Baixas: ' . json_encode(dan_aplicar_baixas($pdo, $arquivoBaixas), JSON_UNESCAPED_UNICODE) . "\n";
        }
        $obtido = dan_obtido($pdo);
        $ok = true;
        foreach ($esperado as $item => $valor) {
            $bate = $valor == $obtido[$item];
            $ok = $ok && $bate;
            printf("%-4s %-32s esperado %-22s banco %s\n", $bate ? 'ok' : 'ERRO', $item,
                json_encode($valor), json_encode($obtido[$item]));
        }
        if (!$ok) {
            throw new RuntimeException('totais não bateram — nada foi gravado.');
        }
        if ($confirmar) {
            $pdo->commit();
            echo "Importação gravada.\n";
        } else {
            $pdo->rollBack();
            echo "Simulação ok — nada gravado. Rode de novo com --confirmar.\n";
        }
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        fwrite(STDERR, 'ERRO: ' . $t->getMessage() . "\n");
        exit(1);
    }
}
