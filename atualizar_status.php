<?php require_once 'auth_check.php'; ?><?php
// Removido: Linhas de ini_set e error_reporting para evitar que Notices/Warnings quebrem o JSON.

// Define o cabeçalho como JSON O MAIS CEDO POSSÍVEL
header('Content-Type: application/json');

require_once 'db_connection.php';
require_once 'funcoes_calculo_central.php';
require_once 'functions.php';
require_once 'csrf.php';
require_once 'recebiveis_dados.php';
require_once 'cobranca_recibos.php';

// --- Funções de Formatação e Estilo (Incluídas diretamente) ---
if (!function_exists('formatHtmlStatus')) {
    function formatHtmlStatus($status, $data_recebimento = null) {
        // Pills suaves (mesmo esquema da listagem): verde = recebido, vermelho = problema, resto neutro.
        $badgeClass = 's-neutro'; $tooltip = '';
        switch ($status) {
            case 'Em Aberto': $badgeClass = 's-neutro'; $tooltip = 'Aguardando ação ou recebimento'; break;
            case 'Recebido':
                $badgeClass = 's-recebido';
                $tooltip = 'Recebimento confirmado';
                // Se tiver data de recebimento, incluir no tooltip
                if (!empty($data_recebimento)) {
                    if (!function_exists('formatHtmlDate')) {
                        function formatHtmlDate($value) {
                            if(!$value) return '-';
                            try {
                                return (new DateTime($value))->format('d/m/Y');
                            } catch(Exception $e){
                                return '-';
                            }
                        }
                    }
                    $dataFormatada = formatHtmlDate($data_recebimento);
                    $tooltip .= ' em ' . $dataFormatada;
                }
                break;
            case 'Parcialmente Compensado': $badgeClass = 's-neutro'; $tooltip = 'Parcialmente compensado'; break;
            case 'Problema': $badgeClass = 's-problema'; $tooltip = 'Problema no recebimento'; break;
        }
        
        // Se for "Recebido" e tiver data, usar tooltip customizado
        if ($status === 'Recebido' && !empty($data_recebimento)) {
            return '<div class="tooltip-wrapper" style="position: relative; display: inline-block;">
                        <span class="status-pill ' . $badgeClass . '">' . htmlspecialchars($status) . '</span>
                        <span class="tooltip-text" style="visibility: hidden; width: auto; min-width: 220px; max-width: 300px; background-color: #000 !important; color: #fff !important; text-align: center; border-radius: 6px; padding: 10px 15px; position: absolute; z-index: 1000; bottom: 125%; left: 50%; transform: translateX(-50%); opacity: 0; transition: opacity 0.2s; font-size: 0.75rem; white-space: normal; box-shadow: 0 2px 8px rgba(0,0,0,0.5); border: 1px solid #333;">' . htmlspecialchars($tooltip) . '</span>
                    </div>
                    <style>
                        .tooltip-wrapper:hover .tooltip-text { visibility: visible; opacity: 1; }
                        .tooltip-text::after { content: ""; position: absolute; top: 100%; left: 50%; margin-left: -5px; border-width: 5px; border-style: solid; border-color: #000 transparent transparent transparent; }
                    </style>';
        }
        
        // Para outros casos, usar tooltip padrão
        return '<span class="status-pill ' . $badgeClass . '" title="' . htmlspecialchars($tooltip) . '">' . htmlspecialchars($status) . '</span>';
    }
}
if (!function_exists('getTableRowClass')) {
     function getTableRowClass($status, $data_vencimento = null) {
        // Sem cor de fundo por status: as linhas usam zebra; urgência/estado vão em pills.
        return '';
    }
}
// --- Fim das Funções ---

// Resposta padrão
$response = ['success' => false, 'message' => 'Erro desconhecido inicial.'];
$enviar_recibo = false;

// Verifica Método e Dados
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $response['message'] = 'Método inválido.';
    echo json_encode($response);
    exit; // Termina o script
}
if (!csrf_valido()) {
    http_response_code(403);
    $response['message'] = 'Sessão expirada. Recarregue a página e tente de novo.';
    echo json_encode($response);
    exit;
}
if (!isset($_POST['id']) || !isset($_POST['status']) || !is_numeric($_POST['id'])) {
    $response['message'] = 'Dados inválidos.';
    echo json_encode($response);
    exit; // Termina o script
}

// Dados
$recebivel_id = (int)$_POST['id'];
$new_status = trim($_POST['status']);
$valor_recebido = isset($_POST['valor_recebido']) && is_numeric($_POST['valor_recebido']) ? (float)$_POST['valor_recebido'] : null;
$allowed_statuses = ['Em Aberto', 'Recebido', 'Problema', 'Parcialmente Compensado'];

// Valida Status
if (!in_array($new_status, $allowed_statuses)) {
     $response['message'] = 'Status inválido: ' . htmlspecialchars($new_status);
     echo json_encode($response);
    exit; // Termina o script
}

// Baixa manual: valor e data escolhidos na tela (data vazia = hoje; não aceita futuro). Serve também para corrigir.
$data_recebimento = recebiveis_data_recebimento((string) ($_POST['data_recebimento'] ?? ''), (string) $pdo->query('SELECT CURDATE()')->fetchColumn());
if ($new_status === 'Recebido' && ($data_recebimento === null || ($valor_recebido !== null && $valor_recebido < 0))) {
    $response['message'] = $data_recebimento === null ? 'Data do recebimento inválida (não pode ser depois de hoje).' : 'Valor recebido não pode ser negativo.';
    echo json_encode($response);
    exit;
}

// Tenta atualizar
try {
    $pdo->beginTransaction();

    // Valor abaixo do saldo da parcela em aberto: só "desconto" explícito quita; o padrão deixa o resto em aberto.
    if ($new_status === 'Recebido') {
        $stmtAntes = $pdo->prepare('SELECT status, valor_original, valor_pago_parcial FROM recebiveis WHERE id = ? FOR UPDATE');
        $stmtAntes->execute([$recebivel_id]);
        $antes = $stmtAntes->fetch(PDO::FETCH_ASSOC);
        $aberta = $antes && recebiveis_reprogramavel((string) $antes['status']);
        $pagoParcial = $antes ? (float) $antes['valor_pago_parcial'] : 0.0;
        $parcial = $antes ? recebiveis_pagamento_parcial((string) $antes['status'], $valor_recebido, (float) $antes['valor_original'] - $pagoParcial, ($_POST['diferenca'] ?? '') === 'desconto') : null;
        if ($parcial !== null) {
            recebiveis_registrar_pagamento_parcial($pdo, $recebivel_id, $parcial[0], $data_recebimento, isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null);
            $pdo->commit();
            echo json_encode([
                'success' => true,
                'parcial' => true,
                'message' => 'Recebido R$ ' . number_format($parcial[0], 2, ',', '.') . '; continuam em aberto R$ ' . number_format($parcial[1], 2, ',', '.') . ' na parcela #' . $recebivel_id . '.',
                // detalhes_operacao.php só recarrega quando estes campos vêm
                'newStatusHtml' => formatHtmlStatus((string) $antes['status']),
                'newActionsHtml' => '',
                'newRowClass' => '',
            ]);
            exit;
        }
        // Quitação de parcela em aberto: o valor digitado é o que entrou agora; os parciais já entraram antes.
        // Editar recebimento (já Recebido) continua informando o total.
        if ($aberta) {
            $valor_recebido = recebiveis_total_recebido($valor_recebido, $pagoParcial, (float) $antes['valor_original']);
        }
    }

    // Se o status for "Recebido", também atualiza a data_recebimento para a data atual
    if ($new_status === 'Recebido') {
        // Correção de parcela já paga não é pagamento novo: marca o recibo como resolvido para o cron não enviar.
        $sql = "UPDATE recebiveis SET status = :status, data_recebimento = :data_recebimento, valor_recebido = :valor_recebido,
                       baixa_por = 'manual', baixa_usuario_id = :usuario, baixa_em = NOW()"
             . ($aberta ? '' : ', recibo_enviado_em = COALESCE(recibo_enviado_em, NOW())') . " WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':status', $new_status, PDO::PARAM_STR);
        $stmt->bindParam(':valor_recebido', $valor_recebido, PDO::PARAM_STR);
        $stmt->bindValue(':data_recebimento', $data_recebimento . ' 00:00:00');
        $stmt->bindValue(':usuario', isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null, isset($_SESSION['user_id']) ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindParam(':id', $recebivel_id, PDO::PARAM_INT);
    } else {
        // Se não for "Recebido", limpa a data_recebimento e o valor_recebido.
        // Voltar para aberto também desfaz uma perda (Recebido mantém data_perda = recuperação).
        $sql = "UPDATE recebiveis SET status = :status, data_recebimento = NULL, valor_recebido = NULL,
                       data_perda = NULL, motivo_perda = NULL, baixa_por = NULL, baixa_usuario_id = NULL, baixa_em = NULL, recibo_enviado_em = NULL, forma_recebimento = NULL WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':status', $new_status, PDO::PARAM_STR);
        $stmt->bindParam(':id', $recebivel_id, PDO::PARAM_INT);
    }
    
    $success = $stmt->execute();

    if ($success && $stmt->rowCount() > 0) {
        // Buscar a data de recebimento atualizada, operacao_id e data_vencimento para mostrar no status/ações e atualizar cor da linha
        $stmt_data = $pdo->prepare("SELECT data_recebimento, operacao_id, data_vencimento, valor_original, valor_recebido FROM recebiveis WHERE id = :id");
        $stmt_data->bindParam(':id', $recebivel_id, PDO::PARAM_INT);
        $stmt_data->execute();
        $result = $stmt_data->fetch(PDO::FETCH_ASSOC);
        $data_recebimento = $result['data_recebimento'] ?? null;
        $operacao_id = $result['operacao_id'] ?? null;
        $data_vencimento = $result['data_vencimento'] ?? null;
        $valor_original = (float)($result['valor_original'] ?? 0);
        
        // Juros (+) ou desconto (−) sobre a face entram no lucro da operação; estorno tira o que foi lançado
        recebiveis_lancar_ajuste_lucro($pdo, $recebivel_id);

        $pdo->commit();
        $enviar_recibo = $new_status === 'Recebido' && $aberta;

        // Sucesso
        $newStatusHtml = formatHtmlStatus($new_status, $data_recebimento);
        ob_start();
        
        $dias_p_vencimento = calcularDiasParaVencimento($data_vencimento);
        $valor_exibicao = $valor_original;
        if ($dias_p_vencimento < 0 && $new_status !== 'Recebido' && $new_status !== 'Compensado' && $new_status !== 'Totalmente Compensado') {
            $calc = calcularValorCorrigido($valor_original, $data_vencimento);
            $valor_exibicao = $calc['valor_corrigido'];
        }
        
        $btn_data_attrs = 'data-id="' . $recebivel_id . '" data-status="Recebido" data-valor-original="' . $valor_original . '" data-valor-corrigido="' . $valor_exibicao . '"';

        if ($new_status === 'Em Aberto') {
            ?>
            <button class="btn btn-success action-btn update-status-btn" <?php echo $btn_data_attrs; ?> title="Marcar como Recebido"><i class="bi bi-check-lg"></i></button>
            <button class="btn btn-danger action-btn update-status-btn" data-id="<?php echo $recebivel_id; ?>" data-status="Problema" title="Marcar com Problema"><i class="bi bi-exclamation-triangle-fill"></i></button>
            <?php
        } elseif ($new_status === 'Parcialmente Compensado') {
            ?>
            <button class="btn btn-success action-btn update-status-btn" <?php echo $btn_data_attrs; ?> title="Marcar como Recebido"><i class="bi bi-check-lg"></i></button>
            <button class="btn btn-danger action-btn update-status-btn" data-id="<?php echo $recebivel_id; ?>" data-status="Problema" title="Marcar com Problema"><i class="bi bi-exclamation-triangle-fill"></i></button>
            <?php
        } elseif ($new_status === 'Problema') {
            ?>
            <button class="btn btn-success action-btn update-status-btn" <?php echo $btn_data_attrs; ?> title="Marcar como Recebido"><i class="bi bi-check-lg"></i></button>
            <button class="btn btn-secondary action-btn update-status-btn" data-id="<?php echo $recebivel_id; ?>" data-status="Em Aberto" title="Reverter para Em Aberto"><i class="bi bi-arrow-counterclockwise"></i></button>
            <?php
        } elseif ($new_status === 'Recebido') {
            ?>
            <button class="btn btn-secondary action-btn update-status-btn" data-id="<?php echo $recebivel_id; ?>" data-status="Em Aberto" title="Reverter para Em Aberto"><i class="bi bi-arrow-counterclockwise"></i></button>
            <?php
        }
        ?>
        <a href="detalhes_operacao.php?id=<?php echo htmlspecialchars($operacao_id); ?>" class="btn btn-primary action-btn" title="Visualizar Operação"><i class="bi bi-eye"></i></a>
        <?php
        $newActionsHtml = ob_get_clean();
        $newRowClass = getTableRowClass($new_status, $data_vencimento);

        $response = [
            'success' => true,
            'message' => 'Status atualizado com sucesso para ' . htmlspecialchars($new_status) . '.',
            'newStatusHtml' => $newStatusHtml,
            'newActionsHtml' => $newActionsHtml,
            'newRowClass' => $newRowClass
        ];

    } elseif ($success && $stmt->rowCount() == 0) {
         $response['message'] = 'Nenhuma linha afetada (ID ' . $recebivel_id . ' não encontrado ou status já era ' . htmlspecialchars($new_status) . ').';
         $pdo->rollBack();
    } else {
        $response['message'] = 'Falha ao executar UPDATE.';
        $pdo->rollBack();
    }

} catch (PDOException $e) {
     if ($pdo->inTransaction()) { $pdo->rollBack(); }
     error_log("PDO Error: " . $e->getMessage());
     $response['message'] = 'Erro no Banco de Dados (PDO).';
} catch (Exception $e) {
     if ($pdo->inTransaction()) { $pdo->rollBack(); }
     error_log("General Error: " . $e->getMessage());
     $response['message'] = 'Erro Geral no Servidor.';
}

// Envia a resposta JSON FINAL e termina o script
echo json_encode($response);

// Recibo da quitação na hora, depois de a tela já ter a resposta (Z-API pode levar até 30 s). Falhou: o cron repete.
if ($enviar_recibo) {
    session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        recibo_enviar_agora($pdo, $recebivel_id);
    } catch (Throwable $e) {
        error_log('Recibo na hora (parcela ' . $recebivel_id . '): ' . $e->getMessage());
    }
}
exit;
?>
