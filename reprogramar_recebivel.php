<?php
// Muda vencimento e/ou valor de uma parcela em aberto sem dar baixa (prorrogação/renegociação).
// A diferença de valor entra no total e no lucro da operação; o líquido já pago ao cliente não muda.
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'funcoes_perda.php';
require_once 'recebiveis_dados.php';

$voltar = destinoSeguro((string) ($_POST['voltar'] ?? ''), 'listar_recebiveis.php');

function voltarCom(string $voltar, string $status, string $msg): void
{
    $sep = strpos($voltar, '?') === false ? '?' : '&';
    header('Location: ' . $voltar . $sep . http_build_query(['status' => $status, 'msg' => $msg]));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    voltarCom($voltar, 'error', 'Sessão expirada. Recarregue a página e tente de novo.');
}

$id = (int) ($_POST['recebivel_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT r.operacao_id, r.status, r.valor_original, r.data_vencimento, o.data_operacao
                             FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
                            WHERE r.id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $r = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$r || !recebiveis_reprogramavel((string) $r['status'])) {
        $pdo->rollBack();
        voltarCom($voltar, 'error', 'Só dá para reprogramar parcela em aberto.');
    }

    [$valor, $venc, $erro] = recebiveis_reprogramacao((string) ($_POST['valor'] ?? ''), (string) ($_POST['data_vencimento'] ?? ''), (string) $r['data_operacao']);
    if ($erro !== '') {
        $pdo->rollBack();
        voltarCom($voltar, 'error', 'Parcela #' . $id . ': ' . $erro);
    }

    $valorAntes = (float) $r['valor_original'];
    $vencAntes = substr((string) $r['data_vencimento'], 0, 10);
    if ($venc === $vencAntes && abs($valor - $valorAntes) < 0.005) {
        $pdo->rollBack();
        voltarCom($voltar, 'warning', 'Nada mudou na parcela #' . $id . '.');
    }

    // Vencimento novo: os avisos automáticos voltam a valer para a nova data.
    $pdo->prepare('UPDATE recebiveis SET valor_original = ?, data_vencimento = ?, alerta_dia_vencimento = NULL, data_alerta = NULL WHERE id = ?')
        ->execute([$valor, $venc, $id]);
    $delta = round($valor - $valorAntes, 2);
    if ($delta != 0.0) {
        $pdo->prepare('UPDATE operacoes SET total_original_calc = COALESCE(total_original_calc, 0) + ?,
                              total_lucro_liquido_calc = COALESCE(total_lucro_liquido_calc, 0) + ? WHERE id = ?')
            ->execute([$delta, $delta, (int) $r['operacao_id']]);
    }
    $pdo->prepare('INSERT INTO operacao_anotacoes (operacao_id, recebivel_id, usuario_id, anotacao, data_criacao) VALUES (?, ?, ?, ?, NOW())')
        ->execute([(int) $r['operacao_id'], $id, $_SESSION['user_id'] ?? null, recebiveis_texto_reprogramacao($vencAntes, $valorAntes, $venc, $valor)]);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("reprogramar_recebivel id=$id: " . $e->getMessage());
    voltarCom($voltar, 'error', 'Não foi possível reprogramar a parcela. Nada foi alterado.');
}

voltarCom($voltar, 'success', 'Parcela #' . $id . ' reprogramada: vence ' . date('d/m/Y', strtotime($venc)) . ', R$ ' . number_format($valor, 2, ',', '.') . '.');
