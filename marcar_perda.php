<?php
// Marca uma parcela (recebivel_id) ou todas as abertas de uma operação (operacao_id) como perda.
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'funcoes_perda.php';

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

[$motivo, $erro] = montarMotivoPerda((string) ($_POST['motivo'] ?? ''), (string) ($_POST['detalhe'] ?? ''));
if ($erro !== null) {
    voltarCom($voltar, 'error', $erro);
}

$dataPerda = (string) ($_POST['data_perda'] ?? '');
$data = DateTime::createFromFormat('Y-m-d', $dataPerda);
if (!$data || $data->format('Y-m-d') !== $dataPerda || $dataPerda > date('Y-m-d')) {
    $dataPerda = date('Y-m-d');
}

$recebivelId = (int) ($_POST['recebivel_id'] ?? 0);
$operacaoId = (int) ($_POST['operacao_id'] ?? 0);

try {
    $pdo->beginTransaction();
    $ids = $recebivelId > 0 ? [$recebivelId] : ($operacaoId > 0 ? idsAbertosDaOperacao($pdo, $operacaoId) : []);
    $qtd = marcarPerdas($pdo, $ids, $motivo, $dataPerda);
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('marcar_perda: ' . $e->getMessage());
    voltarCom($voltar, 'error', 'Não foi possível marcar a perda. Tente de novo.');
}

if ($qtd === 0) {
    voltarCom($voltar, 'warning', 'Nenhuma parcela em aberto para marcar como perda.');
}
voltarCom($voltar, 'success', $qtd === 1 ? 'Parcela marcada como perda.' : "{$qtd} parcelas marcadas como perda.");
