<?php
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'leads_dados.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: listar_leads.php');
    exit;
}

$leadId = isset($_POST['id']) && is_numeric($_POST['id']) ? (int)$_POST['id'] : null;
$voltarForm = static function (string $msg) use ($leadId): void {
    $_SESSION['lead_form_old'] = $_POST; // o form volta preenchido
    header('Location: form_lead.php?' . ($leadId ? "id={$leadId}&" : '') . 'status=error&msg=' . urlencode($msg));
    exit;
};

if (!csrf_valido()) {
    $voltarForm('Sessão expirada. Abra o formulário de novo e salve.');
}

try {
    $pdo->beginTransaction();

    $anterior = null;
    if ($leadId) {
        $stmtAtual = $pdo->prepare('SELECT estagio, visita_realizada_em FROM leads WHERE id = :id FOR UPDATE');
        $stmtAtual->execute([':id' => $leadId]);
        $anterior = $stmtAtual->fetch(PDO::FETCH_ASSOC);
        if (!$anterior) {
            $pdo->rollBack();
            header('Location: listar_leads.php?status=error&msg=' . urlencode('Lead não encontrado.'));
            exit;
        }
    }

    [$dados, $erro] = lead_validar($_POST, $anterior['estagio'] ?? null);
    if ($erro !== null) {
        $pdo->rollBack();
        $voltarForm($erro);
    }

    $campos = array_keys($dados);
    $params = array_combine(array_map(static fn($c) => ":{$c}", $campos), array_values($dados));

    if ($leadId) {
        $set = implode(', ', array_map(static fn($c) => "{$c} = :{$c}", $campos));
        $pdo->prepare("UPDATE leads SET {$set} WHERE id = :id")->execute($params + [':id' => $leadId]);
        $msg = 'Lead atualizado.';
    } else {
        $pdo->prepare('INSERT INTO leads (' . implode(', ', $campos) . ') VALUES (' . implode(', ', array_keys($params)) . ')')->execute($params);
        $leadId = (int)$pdo->lastInsertId();
        $msg = 'Lead cadastrado.';
    }

    $hist = $pdo->prepare('INSERT INTO leads_historico (lead_id, estagio_de, estagio_para, usuario_id, observacao) VALUES (:lead_id, :de, :para, :usuario, :obs)');
    $usuario = $_SESSION['user_id'] ?? null;
    if (!$anterior) {
        $hist->execute([':lead_id' => $leadId, ':de' => null, ':para' => $dados['estagio'], ':usuario' => $usuario, ':obs' => 'Lead criado']);
    } elseif ($anterior['estagio'] !== $dados['estagio']) {
        $hist->execute([':lead_id' => $leadId, ':de' => $anterior['estagio'], ':para' => $dados['estagio'], ':usuario' => $usuario, ':obs' => null]);
    }
    // Visita feita é fato, não estágio: fica no histórico sem mudar a etapa.
    if ($dados['visita_realizada_em'] && empty($anterior['visita_realizada_em'])) {
        $hist->execute([':lead_id' => $leadId, ':de' => $dados['estagio'], ':para' => $dados['estagio'], ':usuario' => $usuario,
            ':obs' => 'Visita feita em ' . date('d/m/Y', strtotime($dados['visita_realizada_em']))]);
    }

    $pdo->commit();
    header('Location: listar_leads.php?status=success&msg=' . urlencode($msg));
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro salvar_lead: ' . $e->getMessage());
    $voltarForm('Erro ao salvar lead.');
}
