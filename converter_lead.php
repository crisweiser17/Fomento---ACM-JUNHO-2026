<?php
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'csrf.php';
require_once 'leads_dados.php';

// Cria cliente: só por POST com token (um link solto ou pré-carregado não pode disparar).
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_valido()) {
    header('Location: listar_leads.php?status=error&msg=' . urlencode('Sessão expirada. Recarregue a página e tente de novo.'));
    exit;
}
if (!filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT)) {
    header('Location: listar_leads.php?status=error&msg=' . urlencode('ID inválido.'));
    exit;
}

$leadId = (int)$_POST['id'];

try {
    $stmt = $pdo->prepare('SELECT * FROM leads WHERE id = :id');
    $stmt->execute([':id' => $leadId]);
    $lead = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$lead) {
        header('Location: listar_leads.php?status=error&msg=' . urlencode('Lead não encontrado.'));
        exit;
    }

    if (!empty($lead['cliente_id'])) {
        // já convertido — vai direto pra edição do cliente
        header('Location: form_cliente.php?id=' . (int)$lead['cliente_id'] . '&status=success&msg=' . urlencode('Lead já convertido. Complete os dados do cliente.'));
        exit;
    }

    $pdo->beginTransaction();

    // Mesmo CPF/CNPJ já cadastrado (ex-cliente voltando): liga o lead a ele em vez de duplicar.
    $clienteId = 0;
    if (!empty($lead['documento'])) {
        $stmtDoc = $pdo->prepare("SELECT id FROM clientes WHERE REGEXP_REPLACE(COALESCE(documento_principal, ''), '[^0-9]', '') = :d1
                                     OR REGEXP_REPLACE(COALESCE(cpf, ''), '[^0-9]', '') = :d2 OR REGEXP_REPLACE(COALESCE(cnpj, ''), '[^0-9]', '') = :d3 LIMIT 1");
        $stmtDoc->execute([':d1' => $lead['documento'], ':d2' => $lead['documento'], ':d3' => $lead['documento']]);
        $clienteId = (int)$stmtDoc->fetchColumn();
    }
    $jaEraCliente = $clienteId > 0;
    if (!$jaEraCliente) {
        $dadosCliente = lead_dados_cliente($lead);
        $colunas = array_keys($dadosCliente);
        $pdo->prepare('INSERT INTO clientes (' . implode(', ', $colunas) . ') VALUES (:' . implode(', :', $colunas) . ')')
            ->execute(array_combine(array_map(static fn($c) => ":{$c}", $colunas), array_values($dadosCliente)));
        $clienteId = (int)$pdo->lastInsertId();
    }

    $estagioAnterior = $lead['estagio'];
    $updLead = $pdo->prepare("UPDATE leads SET cliente_id = :cliente_id, estagio = 'convertido', proximo_contato = NULL WHERE id = :id");
    $updLead->execute([':cliente_id' => $clienteId, ':id' => $leadId]);

    $hist = $pdo->prepare('INSERT INTO leads_historico (lead_id, estagio_de, estagio_para, usuario_id, observacao) VALUES (:lead_id, :de, :para, :usuario, :obs)');
    $hist->execute([
        ':lead_id' => $leadId,
        ':de' => $estagioAnterior,
        ':para' => 'convertido',
        ':usuario' => $_SESSION['user_id'] ?? null,
        ':obs' => "Convertido em cliente #{$clienteId}",
    ]);

    $pdo->commit();

    $msg = $jaEraCliente
        ? 'Esse documento já era de um cliente: o lead foi ligado a ele. Confira os dados.'
        : 'Lead virou cliente. Complete os dados restantes (endereço, conta' . (lead_eh_pf($lead) ? ', parentes' : ', sócios') . ').';
    header('Location: form_cliente.php?id=' . $clienteId . '&status=success&msg=' . urlencode($msg));
    exit;
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro converter_lead: ' . $e->getMessage());
    header('Location: listar_leads.php?status=error&msg=' . urlencode('Erro ao converter lead.'));
    exit;
}
