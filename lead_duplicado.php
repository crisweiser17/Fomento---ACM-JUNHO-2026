<?php
// Aviso do formulário de lead: mesmo CPF/CNPJ ou telefone já em cliente ou em outro lead.
require_once 'auth_check.php';
require_once 'db_connection.php';
require_once 'leads_dados.php';

header('Content-Type: application/json; charset=utf-8');

const LEAD_TEL_MIN_DIGITOS = 10;
const LEAD_DUPLICADOS_MAX = 5;

$doc = lead_so_digitos($_GET['doc'] ?? '');
$tel = lead_so_digitos($_GET['tel'] ?? '');
$leadId = (int)($_GET['id'] ?? 0);
$doc = in_array(strlen($doc), [11, 14], true) ? $doc : '';
$tel = strlen($tel) >= LEAD_TEL_MIN_DIGITOS ? $tel : '';

if ($doc === '' && $tel === '') {
    echo json_encode(['achados' => []]);
    exit;
}

$soDigitos = static fn(string $col) => "REGEXP_REPLACE(COALESCE({$col}, ''), '[^0-9]', '')";
$achados = [];
try {
    $stmt = $pdo->prepare("SELECT id, COALESCE(NULLIF(empresa, ''), nome) AS nome FROM clientes
        WHERE (:doc1 <> '' AND (" . $soDigitos('documento_principal') . " = :doc2 OR " . $soDigitos('cpf') . " = :doc3 OR " . $soDigitos('cnpj') . " = :doc4))
           OR (:tel1 <> '' AND (" . $soDigitos('telefone') . " LIKE :tel2 OR " . $soDigitos('whatsapp') . " LIKE :tel3))
        LIMIT " . LEAD_DUPLICADOS_MAX);
    $stmt->execute([':doc1' => $doc, ':doc2' => $doc, ':doc3' => $doc, ':doc4' => $doc, ':tel1' => $tel, ':tel2' => "%{$tel}", ':tel3' => "%{$tel}"]);
    foreach ($stmt as $c) {
        $achados[] = ['rotulo' => "cliente #{$c['id']} {$c['nome']}", 'url' => 'visualizar_cliente.php?id=' . (int)$c['id']];
    }

    $stmt = $pdo->prepare("SELECT id, tipo_pessoa, empresa, nome_contato, estagio FROM leads
        WHERE id <> :id AND ((:doc1 <> '' AND documento = :doc2) OR (:tel1 <> '' AND " . $soDigitos('telefone') . " LIKE :tel2))
        LIMIT " . LEAD_DUPLICADOS_MAX);
    $stmt->execute([':id' => $leadId, ':doc1' => $doc, ':doc2' => $doc, ':tel1' => $tel, ':tel2' => "%{$tel}"]);
    foreach ($stmt as $l) {
        $achados[] = ['rotulo' => "lead #{$l['id']} " . lead_titulo($l) . ' (' . lead_estagio_label($l['estagio']) . ')', 'url' => 'form_lead.php?id=' . (int)$l['id']];
    }
} catch (PDOException $e) {
    error_log('lead_duplicado: ' . $e->getMessage());
}

echo json_encode(['achados' => array_map(static fn($a) => ['rotulo' => htmlspecialchars($a['rotulo']), 'url' => $a['url']], $achados)]);
