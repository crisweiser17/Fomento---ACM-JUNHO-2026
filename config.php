<?php
require_once 'auth_check.php'; // Proteção de acesso
require_once __DIR__ . '/versao.php';
require_once __DIR__ . '/cobranca_automatica.php';
require_once __DIR__ . '/resumo_diario.php'; // resumo_telefone_config, RESUMO_HORA

$configFilePath = __DIR__ . '/config.json';
$message = '';
$messageType = '';

// Função para ler o arquivo de configuração
function readConfig($filePath) {
    if (!file_exists($filePath)) {
        // Criar arquivo padrão se não existir
        $defaultConfig = [
            "app_name" => "FACTOR",
            "app_version" => APP_VERSION,
            "timezone" => DEFAULT_TIMEZONE,
            "default_taxa_mensal" => 5.00,
            "taxa_juros_atraso" => 1.00,
            "taxa_multa_atraso" => 2.00,
            "iof_adicional_rate" => 0.0038,
            "iof_diaria_rate" => 0.000082,
            "resend_api_key" => "",
            "resend_from_name" => "Notificações",
            "resend_from_email" => "notificacoes@seudominio.com",
            "email_subject" => "Notificação de Cessão de Crédito - Borderô #[BORDERO_NUMERO]",
            "email_template" => "## **NOTIFICAÇÃO DE CESSÃO DE CRÉDITO**\n\n**Cedente:** [CEDENTE_NOME] / [CEDENTE_CNPJ]\n**Cessionário:** SUA EMPRESA FACTORING / 00.000.000/0001-00\n**Sacado (Devedor):** [SACADO_NOME] / [SACADO_CNPJ]\n\n---\n\n**Assunto: Cessão de Crédito – Art. 290 do Código Civil**\n\nPrezado(a),\n\nInformamos que os créditos representados pelas duplicatas abaixo foram **cedidos** ao Cessionário acima identificado, por meio de operação de desconto.\n\nNos termos do Art. 290 do Código Civil, esta notificação torna a cessão eficaz perante V.Sa.\n\n---\n\n### **Borderô**\n\nNº: [BORDERO_NUMERO]\nData: [BORDERO_DATA]\nValor Total: [BORDERO_VALOR]\n\n---\n\n### **Títulos Cedidos**\n\n[TABELA_TITULOS]\n\n---\n\n### **Pagamento**\n\nA partir do recebimento desta, **os pagamentos deverão ser feitos exclusivamente ao Cessionário**:\n\nBanco: SEU BANCO\nAgência: 0000\nConta: 00000-0\nFavorecido: SUA EMPRESA FACTORING\nCNPJ: 00.000.000/0001-00\nPIX: sua-chave-pix\n\n---\n\n### **Importante**\n\n* Pagamento ao Cedente após esta notificação **não terá efeito liberatório**.\n* A obrigação de pagamento permanece válida independentemente de concordância com a cessão.\n\n---\n\n**Local e Data:** [CIDADE_DATA]\n\n**Cedente:** _________________________\n\n**Cessionário:** _________________________",
            "empresa_razao_social" => "",
            "empresa_documento" => ""
        ];
        file_put_contents($filePath, json_encode($defaultConfig, JSON_PRETTY_PRINT));
        return $defaultConfig;
    }
    $configContent = file_get_contents($filePath);
    $config = json_decode($configContent, true);

    // Garantir que os campos de email existam mesmo em configs antigas
    if (!isset($config['app_name'])) $config['app_name'] = 'FACTOR';
    if (!isset($config['timezone'])) $config['timezone'] = DEFAULT_TIMEZONE;
    if (!isset($config['resend_api_key'])) $config['resend_api_key'] = '';
    if (!isset($config['taxa_juros_atraso'])) $config['taxa_juros_atraso'] = 1.00;
    if (!isset($config['taxa_multa_atraso'])) $config['taxa_multa_atraso'] = 2.00;
    if (!isset($config['resend_from_name'])) $config['resend_from_name'] = 'Notificações';
    if (!isset($config['resend_from_email'])) $config['resend_from_email'] = 'notificacoes@seudominio.com';
    if (!isset($config['resend_cc_email'])) $config['resend_cc_email'] = '';
    if (!isset($config['resend_bcc_email'])) $config['resend_bcc_email'] = '';
    if (!isset($config['email_subject'])) $config['email_subject'] = "Notificação de Cessão de Crédito - Borderô #[BORDERO_NUMERO]";
    if (!isset($config['email_template'])) $config['email_template'] = "<h2><strong>NOTIFICAÇÃO DE CESSÃO DE CRÉDITO</strong></h2><p><strong>Cedente:</strong> [CEDENTE_NOME] / [CEDENTE_CNPJ]<br><strong>Cessionário:</strong> SUA EMPRESA FACTORING / 00.000.000/0001-00<br><strong>Sacado (Devedor):</strong> [SACADO_NOME] / [SACADO_CNPJ]</p><hr><p><strong>Assunto: Cessão de Crédito – Art. 290 do Código Civil</strong></p><p>Prezado(a),</p><p>Informamos que os créditos representados pelas duplicatas abaixo foram <strong>cedidos</strong> ao Cessionário acima identificado, por meio de operação de desconto.</p><p>Nos termos do Art. 290 do Código Civil, esta notificação torna a cessão eficaz perante V.Sa.</p><hr><h3><strong>Borderô</strong></h3><p>Nº: [BORDERO_NUMERO]<br>Data: [BORDERO_DATA]<br>Valor Total: [BORDERO_VALOR]</p><hr><h3><strong>Títulos Cedidos</strong></h3><p>[TABELA_TITULOS]</p><hr><h3><strong>Pagamento</strong></h3><p>A partir do recebimento desta, <strong>os pagamentos deverão ser feitos exclusivamente ao Cessionário</strong>:</p><p>Banco: SEU BANCO<br>Agência: 0000<br>Conta: 00000-0<br>Favorecido: SUA EMPRESA FACTORING<br>CNPJ: 00.000.000/0001-00<br>PIX: sua-chave-pix</p><hr><h3><strong>Importante</strong></h3><ul><li>Pagamento ao Cedente após esta notificação <strong>não terá efeito liberatório</strong>.</li><li>A obrigação de pagamento permanece válida independentemente de concordância com a cessão.</li></ul><hr><p><strong>Local e Data:</strong> [CIDADE_DATA]</p><p><strong>Cedente:</strong> _________________________</p><p><strong>Cessionário:</strong> _________________________</p>";

    // Fallbacks para Dados Bancários
    if (!isset($config['conta_titular'])) $config['conta_titular'] = '';
    if (!isset($config['conta_documento'])) $config['conta_documento'] = '';
    if (!isset($config['conta_banco'])) $config['conta_banco'] = '';
    if (!isset($config['conta_agencia'])) $config['conta_agencia'] = '';
    if (!isset($config['conta_numero'])) $config['conta_numero'] = '';
    if (!isset($config['conta_tipo'])) $config['conta_tipo'] = '';
    if (!isset($config['conta_pix'])) $config['conta_pix'] = '';

    // Fallbacks para Dados da Empresa
    if (!isset($config['empresa_razao_social'])) $config['empresa_razao_social'] = $config['conta_titular'] ?? '';
    if (!isset($config['empresa_documento'])) $config['empresa_documento'] = $config['conta_documento'] ?? '';
    if (!isset($config['empresa_representante_nome'])) $config['empresa_representante_nome'] = '';
    if (!isset($config['empresa_representante_cpf'])) $config['empresa_representante_cpf'] = '';
    if (!isset($config['empresa_endereco'])) $config['empresa_endereco'] = '';
    if (!isset($config['empresa_email'])) $config['empresa_email'] = '';
    if (!isset($config['empresa_whatsapp'])) $config['empresa_whatsapp'] = '';

    return $config;
}

// Lidar com o envio do formulário de configurações gerais
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_config') {
    $newAppName = $_POST['app_name'] ?? 'FACTOR';
    $newAppVersion = APP_VERSION;
    $newTimezone = resolveTimezone($_POST['timezone'] ?? null); // valida contra a lista do Brasil
    $newDefaultTaxaMensal = isset($_POST['default_taxa_mensal']) ? (float)$_POST['default_taxa_mensal'] : null;
    $newTaxaJurosAtraso = isset($_POST['taxa_juros_atraso']) ? (float)$_POST['taxa_juros_atraso'] : null;
    $newTaxaMultaAtraso = isset($_POST['taxa_multa_atraso']) ? (float)$_POST['taxa_multa_atraso'] : null;
    $newIofAdicionalRate = isset($_POST['iof_adicional_rate']) ? (float)$_POST['iof_adicional_rate'] : null;
    $newIofDiariaRate = isset($_POST['iof_diaria_rate']) ? (float)$_POST['iof_diaria_rate'] : null;
    $newResendApiKey = $_POST['resend_api_key'] ?? '';
    $newResendFromName = $_POST['resend_from_name'] ?? 'Notificações';
    $newResendFromEmail = $_POST['resend_from_email'] ?? '';
    $newResendCcEmail = $_POST['resend_cc_email'] ?? '';
    $newResendBccEmail = $_POST['resend_bcc_email'] ?? '';
    $newEmailSubject = $_POST['email_subject'] ?? '';
    $newEmailTemplate = $_POST['email_template'] ?? '';

    // Dados Bancários
    $newContaTitular = $_POST['conta_titular'] ?? '';
    $newContaDocumento = $_POST['conta_documento'] ?? '';
    $newContaBanco = $_POST['conta_banco'] ?? '';
    $newContaAgencia = $_POST['conta_agencia'] ?? '';
    $newContaNumero = $_POST['conta_numero'] ?? '';
    $newContaTipo = $_POST['conta_tipo'] ?? '';
    $newContaPix = $_POST['conta_pix'] ?? '';

    // Dados da Empresa
    $newEmpresaRazaoSocial = $_POST['empresa_razao_social'] ?? '';
    $newEmpresaNomeCobranca = mb_substr(trim((string) ($_POST['empresa_nome_cobranca'] ?? '')), 0, 80);
    $newEmpresaDocumento = $_POST['empresa_documento'] ?? '';
    $newEmpresaRepresentanteNome = $_POST['empresa_representante_nome'] ?? '';
    $newEmpresaRepresentanteCpf = $_POST['empresa_representante_cpf'] ?? '';
    $newEmpresaEndereco = $_POST['empresa_endereco'] ?? '';
    $newEmpresaEmail = $_POST['empresa_email'] ?? '';
    $newEmpresaWhatsapp = $_POST['empresa_whatsapp'] ?? '';
    $newResumoWhatsapp = resumo_telefone_config((string) ($_POST['resumo_whatsapp'] ?? ''));

    // Avisos de cobrança: horário de início e dias de atraso
    $newHoraInicio = cobranca_hora_valida((string) ($_POST['cobranca_hora_inicio'] ?? ''));
    $newFrequencia = ($_POST['cobranca_frequencia'] ?? '') === 'escalonada' ? 'escalonada' : 'diaria';
    $newDiasAtraso = implode(', ', cobranca_dias_lista((string) ($_POST['cobranca_dias_atraso'] ?? '')));
    $erroCobranca = $newHoraInicio === null
        ? 'Horário de início dos avisos inválido: use um horário antes das ' . COBRANCA_HORA_FIM . '.'
        : ($newFrequencia === 'escalonada' && $newDiasAtraso === '' ? 'Informe pelo menos um dia de atraso para cobrar (ex.: 1, 3, 5).'
        : ($newResumoWhatsapp !== '' && !in_array(strlen($newResumoWhatsapp), [10, 11], true) ? 'WhatsApp do resumo diário incompleto: use DDD + número.' : ''));

    if ($erroCobranca !== '') {
        $message = $erroCobranca;
        $messageType = "danger";
    } elseif ($newDefaultTaxaMensal !== null && $newIofAdicionalRate !== null && $newIofDiariaRate !== null &&
        $newTaxaJurosAtraso !== null && $newTaxaMultaAtraso !== null &&
        $newDefaultTaxaMensal >= 0 && $newIofAdicionalRate >= 0 && $newIofDiariaRate >= 0 &&
        $newTaxaJurosAtraso >= 0 && $newTaxaMultaAtraso >= 0) {

        $config = [
            "app_name" => $newAppName,
            "app_version" => $newAppVersion,
            "timezone" => $newTimezone,
            "default_taxa_mensal" => $newDefaultTaxaMensal,
            "taxa_juros_atraso" => $newTaxaJurosAtraso,
            "taxa_multa_atraso" => $newTaxaMultaAtraso,
            "iof_adicional_rate" => $newIofAdicionalRate,
            "iof_diaria_rate" => $newIofDiariaRate,
            "resend_api_key" => $newResendApiKey,
            "resend_from_name" => $newResendFromName,
            "resend_from_email" => $newResendFromEmail,
            "resend_cc_email" => $newResendCcEmail,
            "resend_bcc_email" => $newResendBccEmail,
            "email_subject" => $newEmailSubject,
            "email_template" => $newEmailTemplate,
            "conta_titular" => $newContaTitular,
            "conta_documento" => $newContaDocumento,
            "conta_banco" => $newContaBanco,
            "conta_agencia" => $newContaAgencia,
            "conta_numero" => $newContaNumero,
            "conta_tipo" => $newContaTipo,
            "conta_pix" => $newContaPix,
            "empresa_razao_social" => $newEmpresaRazaoSocial,
            "empresa_nome_cobranca" => $newEmpresaNomeCobranca,
            "empresa_documento" => $newEmpresaDocumento,
            "empresa_representante_nome" => $newEmpresaRepresentanteNome,
            "empresa_representante_cpf" => $newEmpresaRepresentanteCpf,
            "empresa_endereco" => $newEmpresaEndereco,
            "empresa_email" => $newEmpresaEmail,
            "empresa_whatsapp" => $newEmpresaWhatsapp,
            "avisos_whatsapp" => isset($_POST['avisos_whatsapp']),
            "renovacao_abatimento" => ($_POST['renovacao_abatimento'] ?? '') === 'presente' ? 'presente' : 'cheio',
            "cobranca_automatica" => isset($_POST['cobranca_automatica']),
            "portal_cliente" => isset($_POST['portal_cliente']),
            "cobranca_hora_inicio" => $newHoraInicio,
            "cobranca_frequencia" => $newFrequencia,
            "cobranca_dias_atraso" => $newDiasAtraso === '' ? COBRANCA_DIAS_PADRAO : $newDiasAtraso,
            "resumo_whatsapp" => $newResumoWhatsapp
        ];

        if (file_put_contents($configFilePath, json_encode($config, JSON_PRETTY_PRINT))) {
            $message = "Configurações salvas com sucesso!";
            $messageType = "success";
        } else {
            $message = "Erro ao salvar as configurações. Verifique as permissões do arquivo config.json.";
            $messageType = "danger";
        }
    } else {
        $message = "Valores inválidos. Verifique se os campos estão preenchidos corretamente e são números positivos.";
        $messageType = "danger";
    }
}

    // Função para apagar diretório recursivamente
    function deleteDir($dirPath) {
        if (!is_dir($dirPath)) {
            return false;
        }
        if (substr($dirPath, strlen($dirPath) - 1, 1) != '/') {
            $dirPath .= '/';
        }
        $files = glob($dirPath . '*', GLOB_MARK);
        foreach ($files as $file) {
            if (is_dir($file)) {
                deleteDir($file);
            } else {
                unlink($file);
            }
        }
        return rmdir($dirPath);
    }

    // Lidar com o Reset do Sistema
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_system') {
        $confirmacao = isset($_POST['confirmacao']) ? trim($_POST['confirmacao']) : '';

        if ($confirmacao === 'CONFIRMAR') {
            require_once 'db_connection.php'; // Usa a conexão existente

            try {
                // Desativa a checagem de chave estrangeira para poder truncar
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

                // Limpa as tabelas operacionais (mantém usuarios, contract_templates e configurações).
                // Nota: TRUNCATE no MySQL causa commit implícito, então não usamos beginTransaction() aqui
                $tabelas = [
                    'compensacoes',
                    'operacao_arquivos',
                    'operacao_arquivos_log',
                    'operacao_anotacoes',
                    'operacao_documentos',
                    'operation_guarantors',
                    'operation_vehicles',
                    'operation_witnesses',
                    'generated_contracts',
                    'recebiveis',
                    'operacoes',
                    'distribuicao_lucros',
                    'despesas',
                    'clientes_socios',
                    'clientes'
                ];

                foreach ($tabelas as $tabela) {
                    $pdo->exec("TRUNCATE TABLE `$tabela`");
                }

                // Reativa a checagem de chave estrangeira
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

                // Apaga os arquivos físicos
                $uploadDir = __DIR__ . '/uploads/operacoes/';
                if (is_dir($uploadDir)) {
                    $files = glob($uploadDir . '*');
                    foreach ($files as $file) {
                        if (is_dir($file)) {
                            deleteDir($file);
                        }
                    }
                }
                $contratosDir = __DIR__ . '/uploads/contratos/';
                if (is_dir($contratosDir)) {
                    $files = glob($contratosDir . '*');
                    foreach ($files as $file) {
                        if (is_dir($file)) {
                            deleteDir($file);
                        }
                    }
                }

                $message = "SISTEMA RESETADO COM SUCESSO! Todos os dados e arquivos de operações foram apagados.";
                $messageType = "success";

            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // Reativa caso tenha falhado no meio
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                $message = "Erro ao resetar o banco de dados: " . $e->getMessage();
                $messageType = "danger";
            }
        } else {
            $message = "A palavra de confirmação não confere. O sistema NÃO foi resetado.";
            $messageType = "danger";
        }
    }

// Carregar as configurações atuais para exibir no formulário
$currentConfig = readConfig($configFilePath);
?>

<?php
$pageTitle = 'Configurações';
$headExtra = '<link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">';
require_once 'head.php';
?>
    <style>
        /* Estilos específicos da página de Configurações (tokens, body, .page-toolbar e .section-card base vêm de theme.css) */
        body { font-size: 0.95rem; padding-bottom: 80px; }

        /* Dieta de cor: cabeçalhos de seção unificados na cor da marca. */
        .section-card.s-rates  .section-head .step-num,
        .section-card.s-empresa .section-head .step-num,
        .section-card.s-bank   .section-head .step-num,
        .section-card.s-email  .section-head .step-num,
        .section-card.s-template .section-head .step-num { background: #0d6efd; }

        .section-card.s-danger { border-color: #f1c8cd; }
        .section-card.s-danger .section-head {
            background: var(--danger-soft); color: var(--danger);
            border-bottom-color: #f1c8cd;
        }
        .section-card.s-danger .section-head .step-num { background: var(--danger); }
        .section-card.s-danger .section-head h2 { color: var(--danger); }

        .form-label { font-size: 0.8rem; font-weight: 600; color: #34404a; margin-bottom: 4px; }
        .form-text, small.text-muted { font-size: 0.74rem; }

        .var-btn {
            margin: 0 4px 6px 0 !important;
            font-family: 'Menlo', 'Monaco', monospace;
            font-size: 0.74rem !important;
            padding: 3px 8px !important;
            border-radius: 6px !important;
        }

        .ql-editor { font-family: Arial, sans-serif; font-size: 14px; min-height: 280px; }
        .ql-toolbar.ql-snow, .ql-container.ql-snow { border-color: var(--border); }
        .ql-toolbar.ql-snow { border-radius: 8px 8px 0 0; background: var(--surface-2); }
        .ql-container.ql-snow { border-radius: 0 0 8px 8px; background: #fff; }

        .save-bar {
            position: fixed; bottom: 0; left: 0; right: 0;
            background: var(--surface);
            border-top: 1px solid var(--border);
            box-shadow: 0 -2px 8px rgba(0,0,0,0.04);
            padding: 12px 24px;
            display: flex; justify-content: space-between; align-items: center;
            gap: 12px; flex-wrap: wrap;
            z-index: 1000;
        }
        .save-bar .save-info { font-size: 0.82rem; color: var(--neutral); }
        .save-bar .save-actions { display: flex; gap: 8px; }

        .help-line {
            font-size: 0.78rem;
            color: var(--neutral);
            margin-top: 4px;
        }

        .danger-warning {
            background: var(--danger-soft);
            border-left: 4px solid var(--danger);
            padding: 12px 14px;
            border-radius: 8px;
            color: #5a1620;
            font-size: 0.86rem;
            margin-bottom: 14px;
        }
        .danger-warning strong { color: var(--danger); }
    </style>

    <div class="container-fluid px-3 px-md-4 mt-4 app-shell-width">

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?php echo $messageType === 'success' ? 'check-circle-fill' : 'exclamation-triangle-fill'; ?>"></i>
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Toolbar -->
        <div class="page-toolbar">
            <div>
                <h1><i class="bi bi-gear-fill text-primary"></i> Configurações do Sistema</h1>
                <div class="text-muted small mt-1">Taxas, dados da empresa, conta bancária e templates de notificação</div>
            </div>
        </div>

        <form method="POST" id="configForm">
            <input type="hidden" name="action" value="save_config">

            <!-- 1. Geral / Taxas -->
            <div class="section-card s-rates">
                <div class="section-head">
                    <span class="step-num">1</span>
                    <h2>Identidade e Taxas Padrão</h2>
                    <span class="head-meta">aplicado nas simulações</span>
                </div>
                <div class="section-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="app_name" class="form-label">Nome do Aplicativo</label>
                            <input type="text" class="form-control" id="app_name" name="app_name" value="<?php echo htmlspecialchars($currentConfig['app_name'] ?? 'FACTOR'); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label for="app_version" class="form-label">Versão</label>
                            <input type="text" class="form-control" id="app_version" name="app_version" value="<?php echo htmlspecialchars(APP_VERSION); ?>" readonly>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="timezone" class="form-label">Fuso Horário do Sistema</label>
                            <?php $selectedTz = resolveTimezone($currentConfig['timezone'] ?? null); ?>
                            <select class="form-select" id="timezone" name="timezone">
                                <?php foreach (brazilTimezones() as $tzId => $tzLabel): ?>
                                <option value="<?php echo htmlspecialchars($tzId); ?>" <?php echo $selectedTz === $tzId ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($tzLabel); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="help-line">Aplica-se a datas e horários em todo o sistema. Padrão: Brasília (America/Sao_Paulo).</div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="default_taxa_mensal" class="form-label">Taxa de Juros Padrão</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" class="form-control" id="default_taxa_mensal" name="default_taxa_mensal" value="<?php echo htmlspecialchars(number_format($currentConfig['default_taxa_mensal'] ?? 0, 2, '.', '')); ?>" required>
                                <span class="input-group-text">% a.m.</span>
                            </div>
                            <div class="help-line">Sugerida nas novas simulações.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="taxa_juros_atraso" class="form-label">Juros de Mora</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" class="form-control" id="taxa_juros_atraso" name="taxa_juros_atraso" value="<?php echo htmlspecialchars(number_format($currentConfig['taxa_juros_atraso'] ?? 1.00, 2, '.', '')); ?>" required>
                                <span class="input-group-text">% a.m.</span>
                            </div>
                            <div class="help-line">Proporcional aos dias em atraso.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="taxa_multa_atraso" class="form-label">Multa de Atraso</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" class="form-control" id="taxa_multa_atraso" name="taxa_multa_atraso" value="<?php echo htmlspecialchars(number_format($currentConfig['taxa_multa_atraso'] ?? 2.00, 2, '.', '')); ?>" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="help-line">Cobrada uma única vez sobre o valor original.</div>
                        </div>
                    </div>

                    <?php $avisosLigados = !empty($currentConfig['avisos_whatsapp']); ?>
                    <div class="row g-3 mt-1 pb-3 mb-3 border-bottom">
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="avisos_whatsapp" name="avisos_whatsapp" value="1" <?php echo $avisosLigados ? 'checked' : ''; ?>>
                                <label class="form-check-label fw-semibold" for="avisos_whatsapp">Enviar avisos automáticos pelo WhatsApp</label>
                            </div>
                            <div class="help-line">Chave geral. Ligada, o sistema lembra o cliente na véspera e avisa no dia do vencimento, com o link Pix da parcela.
                                Vencimento no sábado ou domingo só é cobrado como atraso depois da segunda.
                                <strong>Só ligue depois de desligar o sistema antigo</strong>, senão o cliente recebe a mensagem duas vezes.
                                A baixa automática dos Pix pagos funciona sempre, com esta chave ligada ou não. Número usado: <a href="config_whatsapp.php">Linha do WhatsApp</a>.</div>
                            <div class="mt-2 small <?php echo $avisosLigados ? 'text-success' : 'text-muted'; ?>">
                                <i class="bi <?php echo $avisosLigados ? 'bi-check-circle-fill' : 'bi-pause-circle'; ?>"></i>
                                Agora: <?php echo $avisosLigados ? 'ligado, avisos saindo pelo WhatsApp.' : 'desligado, nenhuma mensagem automática sai.'; ?> Mudou a chave? Clique em <strong>Salvar Configurações</strong> para valer.
                            </div>
                        </div>
                        <div class="col-12 ps-md-5" id="linhaHoraInicio" <?php echo $avisosLigados ? '' : 'hidden'; ?>>
                            <label for="cobranca_hora_inicio" class="form-label">Começar a enviar às</label>
                            <div class="input-group" style="max-width: 16rem">
                                <input type="time" class="form-control" id="cobranca_hora_inicio" name="cobranca_hora_inicio" max="19:59" required
                                       value="<?php echo htmlspecialchars(cobranca_hora_valida((string) ($currentConfig['cobranca_hora_inicio'] ?? '')) ?? COBRANCA_HORA_INICIO); ?>">
                                <span class="input-group-text">até <?php echo COBRANCA_HORA_FIM; ?></span>
                            </div>
                            <div class="help-line">Vale para o lembrete da véspera, o aviso do dia do vencimento e a cobrança das vencidas. Nenhuma mensagem sai antes desse horário nem depois das <?php echo COBRANCA_HORA_FIM; ?>.</div>
                        </div>
                        <div class="col-12 ps-md-5" id="linhaCobrarVencidas" <?php echo $avisosLigados ? '' : 'hidden'; ?>>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="cobranca_automatica" name="cobranca_automatica" value="1" <?php echo !empty($currentConfig['cobranca_automatica']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="cobranca_automatica">Cobrar também as parcelas vencidas</label>
                            </div>
                            <div class="help-line">Uma mensagem para cada cliente com empréstimo em atraso, com o link Pix de cada parcela. Parcelas marcadas como perda nunca são cobradas.</div>
                            <?php $escalonada = ($currentConfig['cobranca_frequencia'] ?? 'diaria') === 'escalonada'; ?>
                            <div class="mt-3" id="blocoFrequencia" <?php echo !empty($currentConfig['cobranca_automatica']) ? '' : 'hidden'; ?>>
                                <div class="form-label mb-1">Com que frequência cobrar</div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="cobranca_frequencia" id="freq_diaria" value="diaria" <?php echo $escalonada ? '' : 'checked'; ?>>
                                    <label class="form-check-label" for="freq_diaria">Todo dia, até pagar</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="cobranca_frequencia" id="freq_escalonada" value="escalonada" <?php echo $escalonada ? 'checked' : ''; ?>>
                                    <label class="form-check-label" for="freq_escalonada">Só em alguns dias de atraso</label>
                                </div>
                                <div class="mt-2 ps-4" id="linhaDiasAtraso" <?php echo $escalonada ? '' : 'hidden'; ?>>
                                    <label for="cobranca_dias_atraso" class="form-label">Cobrar com quantos dias de atraso</label>
                                    <input type="text" class="form-control" id="cobranca_dias_atraso" name="cobranca_dias_atraso" inputmode="numeric" style="max-width: 20rem"
                                           placeholder="<?php echo COBRANCA_DIAS_PADRAO; ?>" value="<?php echo htmlspecialchars($currentConfig['cobranca_dias_atraso'] ?? COBRANCA_DIAS_PADRAO); ?>">
                                    <div class="help-line">Dias separados por vírgula. Com <?php echo COBRANCA_DIAS_PADRAO; ?>, o cliente recebe no 1º, 3º, 5º… dia de atraso. Depois do último dia a cobrança automática para e segue manual.
                                        Se o envio falhar num desses dias, sai no próximo horário permitido.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <script>
                        // "Cobrar vencidas" só vale com a chave geral ligada.
                        document.getElementById('avisos_whatsapp').addEventListener('change', function () {
                            document.getElementById('linhaCobrarVencidas').hidden = !this.checked;
                            document.getElementById('linhaHoraInicio').hidden = !this.checked;
                        });
                        document.getElementById('cobranca_automatica').addEventListener('change', function () {
                            document.getElementById('blocoFrequencia').hidden = !this.checked;
                        });
                        document.querySelectorAll('input[name=cobranca_frequencia]').forEach(function (r) {
                            r.addEventListener('change', function () {
                                document.getElementById('linhaDiasAtraso').hidden = !document.getElementById('freq_escalonada').checked;
                            });
                        });
                    </script>

                    <?php $resumoTel = resumo_telefone_config((string) ($currentConfig['resumo_whatsapp'] ?? '')); ?>
                    <div class="pb-3 mb-3 border-bottom">
                        <label for="resumo_whatsapp" class="form-label fw-semibold">WhatsApp que recebe o resumo diário</label>
                        <input type="tel" class="form-control" id="resumo_whatsapp" name="resumo_whatsapp" inputmode="numeric" style="max-width: 16rem"
                               placeholder="(19) 99999-9999" value="<?php echo htmlspecialchars($resumoTel); ?>">
                        <div class="help-line">Todo dia a partir das <?php echo RESUMO_HORA; ?>: o que entrou ontem, o que vence hoje e quem está em atraso.
                            É mensagem só para você, não depende da chave dos avisos aos clientes. Em branco, não envia.</div>
                    </div>
                    <script>
                        // Máscara do telefone: (99) 99999-9999 ou (99) 9999-9999; o servidor guarda só os dígitos.
                        (function () {
                            const campo = document.getElementById('resumo_whatsapp');
                            const mascarar = function () {
                                const d = campo.value.replace(/\D/g, '').slice(0, 11);
                                const meio = d.length > 10 ? 7 : 6;
                                campo.value = d.length <= 2 ? (d ? '(' + d : '')
                                    : '(' + d.slice(0, 2) + ') ' + d.slice(2, meio) + (d.length > meio ? '-' + d.slice(meio) : '');
                            };
                            campo.addEventListener('input', mascarar);
                            mascarar();
                        })();
                    </script>

                    <?php $portalLigado = !empty($currentConfig['portal_cliente']); ?>
                    <div class="pb-3 mb-3 border-bottom">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" id="portal_cliente" name="portal_cliente" value="1" <?php echo $portalLigado ? 'checked' : ''; ?>>
                            <label class="form-check-label fw-semibold" for="portal_cliente">Ligar portal do cliente</label>
                        </div>
                        <div class="help-line">Cada cliente ganha um link só dele, sem senha, onde vê as parcelas em aberto dos empréstimos e paga cada uma pelo Pix.
                            Ligado, aparece o botão <strong>Copiar link do portal</strong> na ficha do cliente, na operação e na Cobrança: ele copia uma mensagem pronta com o link para colar no WhatsApp.
                            Desligado, os links já enviados param de abrir.</div>
                    </div>

                    <?php $renovPresente = ($currentConfig['renovacao_abatimento'] ?? 'cheio') === 'presente'; ?>
                    <div class="pb-3 mb-3 border-bottom">
                        <div class="form-label fw-semibold mb-1">Renovação com abatimento: quanto abater das parcelas que ainda vão vencer</div>
                        <div class="help-line mb-2">Quando o cliente pega um empréstimo novo antes de terminar o anterior, as parcelas em aberto são quitadas com o dinheiro do novo.
                            Parcela já vencida entra sempre com a multa e os juros de atraso acima.</div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="border rounded p-3 d-block h-100 <?php echo !$renovPresente ? 'border-primary' : ''; ?>" style="cursor:pointer">
                                    <input class="form-check-input me-1" type="radio" name="renovacao_abatimento" value="cheio" <?php echo !$renovPresente ? 'checked' : ''; ?>>
                                    <strong>Valor cheio da parcela</strong>
                                    <div class="help-line mt-1">Abate o valor inteiro de cada parcela. Ex.: faltam 2 parcelas de R$ 360 → abate R$ 720.
                                        O empréstimo antigo fecha com o lucro contratado.</div>
                                </label>
                            </div>
                            <div class="col-md-6">
                                <label class="border rounded p-3 d-block h-100 <?php echo $renovPresente ? 'border-primary' : ''; ?>" style="cursor:pointer">
                                    <input class="form-check-input me-1" type="radio" name="renovacao_abatimento" value="presente" <?php echo $renovPresente ? 'checked' : ''; ?>>
                                    <strong>Valor presente</strong>
                                    <div class="help-line mt-1">Tira os juros dos meses que o cliente não vai usar, pela taxa do contrato antigo.
                                        Ex.: 2 parcelas de R$ 360 (vencendo hoje e daqui a 30 dias, contrato de 116%) → abate R$ 641,92.
                                        Desconto de quitação antecipada (CDC, art. 52 §2º); o empréstimo antigo fecha com lucro menor.</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="iof_adicional_rate" class="form-label">IOF Adicional (decimal)</label>
                            <input type="number" step="0.000001" min="0" class="form-control" id="iof_adicional_rate" name="iof_adicional_rate" value="<?php echo htmlspecialchars(number_format($currentConfig['iof_adicional_rate'] ?? 0, 6, '.', '')); ?>" required>
                            <div class="help-line">Ex.: <code>0.0038</code> para 0,38%.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="iof_diaria_rate" class="form-label">IOF Diária (decimal)</label>
                            <input type="number" step="0.000001" min="0" class="form-control" id="iof_diaria_rate" name="iof_diaria_rate" value="<?php echo htmlspecialchars(number_format($currentConfig['iof_diaria_rate'] ?? 0, 8, '.', '')); ?>" required>
                            <div class="help-line">Ex.: <code>0.000082</code> para 0,0082% ao dia.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Dados da Empresa -->
            <div class="section-card s-empresa">
                <div class="section-head">
                    <span class="step-num">2</span>
                    <h2><i class="bi bi-building"></i> Dados da Empresa Credora</h2>
                    <span class="head-meta">aparece em contratos e notificações</span>
                </div>
                <div class="section-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="empresa_razao_social" class="form-label">Razão Social</label>
                            <input type="text" class="form-control" id="empresa_razao_social" name="empresa_razao_social" value="<?php echo htmlspecialchars($currentConfig['empresa_razao_social'] ?? ''); ?>" placeholder="Sua Empresa Factoring LTDA">
                            <div class="help-line">Usado no payload contratual como <code>credor.razao_social</code>.</div>
                        </div>
                        <div class="col-md-5">
                            <label for="empresa_documento" class="form-label">CNPJ/CPF</label>
                            <input type="text" class="form-control" id="empresa_documento" name="empresa_documento" value="<?php echo htmlspecialchars($currentConfig['empresa_documento'] ?? ''); ?>" placeholder="00.000.000/0001-00">
                            <div class="help-line">Identifica o credor nos documentos gerados.</div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="empresa_nome_cobranca" class="form-label">Nome nas mensagens de cobrança</label>
                            <input type="text" class="form-control" id="empresa_nome_cobranca" name="empresa_nome_cobranca" maxlength="80" value="<?php echo htmlspecialchars($currentConfig['empresa_nome_cobranca'] ?? ''); ?>" placeholder="Ex.: LCMX Cred">
                            <div class="help-line">Apelido que o cliente vê no WhatsApp ("parcela 3/8 do seu contrato com a <strong>LCMX Cred</strong>"). Em branco, usa a razão social.</div>
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="empresa_representante_nome" class="form-label">Nome do Representante Legal</label>
                            <input type="text" class="form-control" id="empresa_representante_nome" name="empresa_representante_nome" value="<?php echo htmlspecialchars($currentConfig['empresa_representante_nome'] ?? ''); ?>" placeholder="João da Silva">
                        </div>
                        <div class="col-md-5">
                            <label for="empresa_representante_cpf" class="form-label">CPF do Representante</label>
                            <input type="text" class="form-control" id="empresa_representante_cpf" name="empresa_representante_cpf" value="<?php echo htmlspecialchars($currentConfig['empresa_representante_cpf'] ?? ''); ?>" placeholder="000.000.000-00">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="empresa_endereco" class="form-label">Endereço Completo</label>
                        <input type="text" class="form-control" id="empresa_endereco" name="empresa_endereco" value="<?php echo htmlspecialchars($currentConfig['empresa_endereco'] ?? ''); ?>" placeholder="Rua Exemplo, 123, Bairro, Cidade - UF, CEP">
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="empresa_email" class="form-label">E-mail de Contato</label>
                            <input type="email" class="form-control" id="empresa_email" name="empresa_email" value="<?php echo htmlspecialchars($currentConfig['empresa_email'] ?? ''); ?>" placeholder="contato@suaempresa.com.br">
                        </div>
                        <div class="col-md-6">
                            <label for="empresa_whatsapp" class="form-label">WhatsApp de Contato</label>
                            <input type="text" class="form-control" id="empresa_whatsapp" name="empresa_whatsapp" value="<?php echo htmlspecialchars($currentConfig['empresa_whatsapp'] ?? ''); ?>" placeholder="(00) 00000-0000">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Dados Bancários -->
            <div class="section-card s-bank">
                <div class="section-head">
                    <span class="step-num">3</span>
                    <h2><i class="bi bi-bank"></i> Dados Bancários de Recebimento</h2>
                    <span class="head-meta">conta para depósitos dos sacados</span>
                </div>
                <div class="section-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-7">
                            <label for="conta_titular" class="form-label">Titular (Favorecido)</label>
                            <input type="text" class="form-control" id="conta_titular" name="conta_titular" value="<?php echo htmlspecialchars($currentConfig['conta_titular'] ?? ''); ?>" placeholder="Sua Empresa Factoring">
                        </div>
                        <div class="col-md-5">
                            <label for="conta_documento" class="form-label">CNPJ/CPF do Titular</label>
                            <input type="text" class="form-control" id="conta_documento" name="conta_documento" value="<?php echo htmlspecialchars($currentConfig['conta_documento'] ?? ''); ?>" placeholder="00.000.000/0001-00">
                        </div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="conta_banco" class="form-label">Banco</label>
                            <input type="text" class="form-control" id="conta_banco" name="conta_banco" value="<?php echo htmlspecialchars($currentConfig['conta_banco'] ?? ''); ?>" placeholder="Ex: Banco do Brasil">
                        </div>
                        <div class="col-md-2">
                            <label for="conta_agencia" class="form-label">Agência</label>
                            <input type="text" class="form-control" id="conta_agencia" name="conta_agencia" value="<?php echo htmlspecialchars($currentConfig['conta_agencia'] ?? ''); ?>" placeholder="0000">
                        </div>
                        <div class="col-md-3">
                            <label for="conta_numero" class="form-label">Número da Conta</label>
                            <input type="text" class="form-control" id="conta_numero" name="conta_numero" value="<?php echo htmlspecialchars($currentConfig['conta_numero'] ?? ''); ?>" placeholder="00000-0">
                        </div>
                        <div class="col-md-3">
                            <label for="conta_tipo" class="form-label">Tipo de Conta</label>
                            <select class="form-select" id="conta_tipo" name="conta_tipo">
                                <option value="" <?php echo ($currentConfig['conta_tipo'] ?? '') == '' ? 'selected' : ''; ?>>Selecione...</option>
                                <option value="Corrente" <?php echo ($currentConfig['conta_tipo'] ?? '') == 'Corrente' ? 'selected' : ''; ?>>Corrente</option>
                                <option value="Poupança" <?php echo ($currentConfig['conta_tipo'] ?? '') == 'Poupança' ? 'selected' : ''; ?>>Poupança</option>
                                <option value="Pagamento" <?php echo ($currentConfig['conta_tipo'] ?? '') == 'Pagamento' ? 'selected' : ''; ?>>Pagamento</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label for="conta_pix" class="form-label">Chave PIX</label>
                            <input type="text" class="form-control" id="conta_pix" name="conta_pix" value="<?php echo htmlspecialchars($currentConfig['conta_pix'] ?? ''); ?>" placeholder="sua-chave-pix">
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. E-mail / Resend -->
            <div class="section-card s-email">
                <div class="section-head">
                    <span class="step-num">4</span>
                    <h2><i class="bi bi-envelope"></i> Configurações de E-mail (Resend)</h2>
                    <span class="head-meta">envio de notificação aos sacados</span>
                </div>
                <div class="section-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label for="resend_api_key" class="form-label">Resend API Key</label>
                            <input type="password" class="form-control" id="resend_api_key" name="resend_api_key" value="<?php echo htmlspecialchars($currentConfig['resend_api_key'] ?? ''); ?>" placeholder="re_...">
                            <div class="help-line">Gerada no painel do <strong>resend.com</strong>.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="resend_from_name" class="form-label">Nome do Remetente</label>
                            <input type="text" class="form-control" id="resend_from_name" name="resend_from_name" value="<?php echo htmlspecialchars($currentConfig['resend_from_name'] ?? 'Notificações'); ?>" placeholder="Ex: Sistema Factoring">
                            <div class="help-line">Nome exibido na caixa de entrada.</div>
                        </div>
                        <div class="col-md-4">
                            <label for="resend_from_email" class="form-label">E-mail do Remetente</label>
                            <input type="email" class="form-control" id="resend_from_email" name="resend_from_email" value="<?php echo htmlspecialchars($currentConfig['resend_from_email'] ?? ''); ?>" placeholder="exemplo@seudominio.com">
                            <div class="help-line">Domínio precisa estar verificado no Resend.</div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="resend_cc_email" class="form-label">Cópia (CC)</label>
                            <input type="text" class="form-control" id="resend_cc_email" name="resend_cc_email" value="<?php echo htmlspecialchars($currentConfig['resend_cc_email'] ?? ''); ?>" placeholder="exemplo@dominio.com, outro@dominio.com">
                            <div class="help-line">Vários e-mails separados por vírgula.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="resend_bcc_email" class="form-label">Cópia Oculta (BCC)</label>
                            <input type="text" class="form-control" id="resend_bcc_email" name="resend_bcc_email" value="<?php echo htmlspecialchars($currentConfig['resend_bcc_email'] ?? ''); ?>" placeholder="exemplo@dominio.com">
                            <div class="help-line">Vários e-mails separados por vírgula.</div>
                        </div>
                    </div>

                    <hr class="my-3">
                    <div class="d-flex justify-content-end">
                        <button type="button" class="btn btn-outline-info btn-sm" id="btnTestarEmail" data-bs-toggle="modal" data-bs-target="#testEmailModal">
                            <i class="bi bi-send"></i> Testar disparo de e-mail
                        </button>
                    </div>
                </div>
            </div>

            <!-- 5. Template -->
            <div class="section-card s-template">
                <div class="section-head">
                    <span class="step-num">5</span>
                    <h2><i class="bi bi-file-earmark-text"></i> Template de E-mail (Notificação ao Sacado)</h2>
                    <span class="head-meta">corpo do e-mail enviado a cada borderô</span>
                </div>
                <div class="section-body">
                    <div class="mb-3">
                        <label for="email_subject" class="form-label">Assunto do E-mail</label>
                        <input type="text" class="form-control" id="email_subject" name="email_subject" value="<?php echo htmlspecialchars($currentConfig['email_subject'] ?? 'Notificação de Cessão de Crédito - Borderô #[BORDERO_NUMERO]'); ?>" required>
                        <div class="help-line">As variáveis abaixo também funcionam no assunto.</div>
                    </div>

                    <div class="mb-2">
                        <div class="help-line mb-1">Clique nas variáveis para inserir no corpo do e-mail:</div>
                        <div class="d-flex flex-wrap" role="group" aria-label="Variáveis">
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[CEDENTE_NOME]">[CEDENTE_NOME]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[CEDENTE_CNPJ]">[CEDENTE_CNPJ]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[SACADO_NOME]">[SACADO_NOME]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[SACADO_CNPJ]">[SACADO_CNPJ]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[BORDERO_NUMERO]">[BORDERO_NUMERO]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[BORDERO_DATA]">[BORDERO_DATA]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[BORDERO_VALOR]">[BORDERO_VALOR]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[TABELA_TITULOS]">[TABELA_TITULOS]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[CIDADE_DATA]">[CIDADE_DATA]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[TAXA_JUROS_ATRASO]">[TAXA_JUROS_ATRASO]</button>
                            <button type="button" class="btn btn-outline-secondary var-btn" data-var="[TAXA_MULTA_ATRASO]">[TAXA_MULTA_ATRASO]</button>
                        </div>
                    </div>

                    <!-- Container do Quill -->
                    <div id="editor-container"></div>
                    <!-- Textarea oculta que vai enviar o conteúdo pro PHP -->
                    <textarea id="email_template" name="email_template" style="display:none;"><?php echo htmlspecialchars($currentConfig['email_template'] ?? ''); ?></textarea>
                </div>
            </div>
        </form>

        <!-- Danger Zone -->
        <div class="section-card s-danger">
            <div class="section-head">
                <span class="step-num"><i class="bi bi-exclamation-triangle-fill"></i></span>
                <h2>Zona de Perigo</h2>
                <span class="head-meta">ação irreversível</span>
            </div>
            <div class="section-body">
                <div class="danger-warning">
                    <strong>Atenção:</strong> Esta ação irá apagar <strong>TODOS</strong> os dados operacionais — Clientes, Operações, Recebíveis, Compensações, Contratos gerados e arquivos (PDFs) anexados.
                    <br>
                    Configurações de taxas, templates e usuários do sistema serão <strong>mantidos</strong>.
                    <br>
                    Esta ação <strong>NÃO pode ser desfeita</strong>.
                </div>

                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#resetModal">
                    <i class="bi bi-trash3-fill"></i> Resetar Sistema Completo
                </button>
            </div>
        </div>

    </div>

    <!-- Save bar fixa -->
    <div class="save-bar">
        <div class="save-info">
            <i class="bi bi-info-circle"></i>
            Alterações são salvas em <code>config.json</code>
        </div>
        <div class="save-actions">
            <button type="submit" form="configForm" class="btn btn-primary" id="btnSalvarConfig">
                <i class="bi bi-save"></i> Salvar Configurações
            </button>
        </div>
    </div>

    <!-- Modal de Confirmação de Reset -->
    <div class="modal fade" id="resetModal" tabindex="-1" aria-labelledby="resetModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-danger">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="resetModalLabel"><i class="bi bi-exclamation-triangle-fill"></i> Confirmar Reset do Sistema</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>Você está prestes a <strong>APAGAR TODOS OS DADOS</strong> do sistema.</p>
                    <p>Para prosseguir, digite a palavra <strong>CONFIRMAR</strong> (em maiúsculas) no campo abaixo:</p>

                    <form method="POST">
                        <input type="hidden" name="action" value="reset_system">
                        <div class="mb-3">
                            <input type="text" class="form-control" name="confirmacao" id="confirmacao" required autocomplete="off" placeholder="Digite CONFIRMAR">
                        </div>
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-danger" id="btnReset" disabled>Efetuar Limpeza Total</button>
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal de Teste de E-mail -->
    <div class="modal fade" id="testEmailModal" tabindex="-1" aria-labelledby="testEmailModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="testEmailModalLabel"><i class="bi bi-send"></i> Testar Disparo de E-mail</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">Digite um e-mail de destino para testar as configurações atuais do Resend.</p>
                    <div class="mb-3">
                        <input type="email" class="form-control" id="test_email_dest" placeholder="seu-email@exemplo.com" required>
                    </div>
                    <div id="testEmailResult" class="mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                    <button type="button" class="btn btn-primary" id="btnEnviarTeste">Enviar E-mail de Teste</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Quill.js JS -->
    <script src="https://cdn.quilljs.com/1.3.6/quill.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Inicializar Quill editor
            var quill = new Quill('#editor-container', {
                theme: 'snow',
                modules: {
                    toolbar: [
                        [{ 'header': [1, 2, 3, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ 'color': [] }, { 'background': [] }],
                        [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                        ['clean']
                    ]
                }
            });

            // Carregar conteúdo existente no editor
            const textarea = document.getElementById('email_template');
            quill.clipboard.dangerouslyPasteHTML(textarea.value);

            // Sincronizar editor com textarea no submit do formulário
            document.getElementById('btnSalvarConfig').addEventListener('click', function() {
                textarea.value = quill.root.innerHTML;
            });

            // Botões de variáveis
            document.querySelectorAll('.var-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const variable = this.getAttribute('data-var');
                    const range = quill.getSelection(true); // Retorna seleção atual ou final do texto
                    quill.insertText(range.index, variable, 'bold', true);
                    quill.setSelection(range.index + variable.length);
                });
            });

            // Habilitar botão de reset apenas quando digitar CONFIRMAR
            const inputConfirmacao = document.getElementById('confirmacao');
            const btnReset = document.getElementById('btnReset');

            inputConfirmacao.addEventListener('input', function() {
                if (this.value === 'CONFIRMAR') {
                    btnReset.disabled = false;
                } else {
                    btnReset.disabled = true;
                }
            });

            // Limpar campo ao fechar o modal
            const resetModal = document.getElementById('resetModal');
            resetModal.addEventListener('hidden.bs.modal', function () {
                inputConfirmacao.value = '';
                btnReset.disabled = true;
            });

            // Teste de e-mail
            const btnEnviarTeste = document.getElementById('btnEnviarTeste');
            if (btnEnviarTeste) {
                btnEnviarTeste.addEventListener('click', async function() {
                    const email = document.getElementById('test_email_dest').value;
                    const resend_api_key = document.getElementById('resend_api_key').value;
                    const resend_from_email = document.getElementById('resend_from_email').value;
                    const resultDiv = document.getElementById('testEmailResult');

                    if (!email || !resend_api_key || !resend_from_email) {
                        resultDiv.innerHTML = '<div class="alert alert-warning py-1">Preencha os campos de API Key, Remetente e o e-mail de destino.</div>';
                        return;
                    }

                    btnEnviarTeste.disabled = true;
                    btnEnviarTeste.textContent = 'Enviando...';
                    resultDiv.innerHTML = '';

                    try {
                        const response = await fetch('testar_email.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                email: email,
                                api_key: resend_api_key,
                                from_email: resend_from_email
                            })
                        });

                        const data = await response.json();
                        if (data.success) {
                            resultDiv.innerHTML = '<div class="alert alert-success py-1">E-mail enviado com sucesso! Verifique a caixa de entrada.</div>';
                        } else {
                            resultDiv.innerHTML = `<div class="alert alert-danger py-1">Erro: ${data.error}</div>`;
                        }
                    } catch (e) {
                        resultDiv.innerHTML = `<div class="alert alert-danger py-1">Erro na requisição: ${e.message}</div>`;
                    } finally {
                        btnEnviarTeste.disabled = false;
                        btnEnviarTeste.textContent = 'Enviar E-mail de Teste';
                    }
                });
            }
        });
    </script>
</body>
</html>
