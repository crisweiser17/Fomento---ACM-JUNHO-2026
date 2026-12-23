<?php
require_once 'auth_check.php'; // migração só para quem está logado (CLI passa direto)
require_once 'db_connection.php';

$messages = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['atualizar'])) {
    $queries = [
        // setup_contratos_full.php
        "CREATE TABLE IF NOT EXISTS contract_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(50) NOT NULL UNIQUE,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            template_content LONGTEXT NOT NULL,
            version VARCHAR(20) DEFAULT '1.0',
            active TINYINT(1) DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS generated_contracts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operation_id INT NOT NULL,
            template_code VARCHAR(50) NOT NULL,
            file_path VARCHAR(500) NOT NULL,
            file_hash VARCHAR(64),
            status ENUM('generated', 'sent_to_signature', 'signed', 'cancelled') DEFAULT 'generated',
            signature_platform VARCHAR(50),
            signature_document_id VARCHAR(255),
            signed_at TIMESTAMP NULL,
            metadata JSON,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (operation_id) REFERENCES operacoes(id),
            INDEX idx_operation (operation_id),
            INDEX idx_status (status)
        )",
        "CREATE TABLE IF NOT EXISTS master_cession_contracts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cedente_id INT NOT NULL,
            file_path VARCHAR(500),
            signed_at TIMESTAMP NULL,
            status ENUM('rascunho','ativo','encerrado') DEFAULT 'rascunho',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (cedente_id) REFERENCES cedentes(id)
        )",
        "CREATE TABLE IF NOT EXISTS operation_vehicles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operation_id INT NOT NULL,
            marca VARCHAR(50),
            modelo VARCHAR(100),
            ano_fab INT,
            ano_mod INT,
            cor VARCHAR(30),
            combustivel VARCHAR(30),
            chassi VARCHAR(17),
            placa VARCHAR(10),
            renavam VARCHAR(15),
            municipio_emplacamento VARCHAR(100),
            uf CHAR(2),
            valor_avaliacao DECIMAL(15,2),
            gravame_status ENUM('pendente','solicitado','registrado','cancelado') DEFAULT 'pendente',
            gravame_numero VARCHAR(50),
            gravame_data DATE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (operation_id) REFERENCES operacoes(id)
        )",
        "CREATE TABLE IF NOT EXISTS operation_guarantors (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operation_id INT NOT NULL,
            nome VARCHAR(255) NOT NULL,
            cpf VARCHAR(14) NOT NULL,
            rg VARCHAR(30),
            nacionalidade VARCHAR(50) DEFAULT 'brasileiro(a)',
            estado_civil VARCHAR(30),
            profissao VARCHAR(100),
            endereco TEXT,
            email VARCHAR(100),
            whatsapp VARCHAR(20),
            casado TINYINT(1) DEFAULT 0,
            regime_casamento VARCHAR(50),
            conjuge_nome VARCHAR(255),
            conjuge_cpf VARCHAR(14),
            tipo ENUM('AVALISTA','FIADOR','CONJUGE_ANUENTE') DEFAULT 'AVALISTA',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (operation_id) REFERENCES operacoes(id)
        )",
        "CREATE TABLE IF NOT EXISTS operation_witnesses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operation_id INT NOT NULL,
            ordem TINYINT NOT NULL,
            nome VARCHAR(255) NOT NULL,
            cpf VARCHAR(14) NOT NULL,
            email VARCHAR(100),
            FOREIGN KEY (operation_id) REFERENCES operacoes(id)
        )",
        // Nota: cedentes/sacados foram consolidadas em `clientes`. Os ALTERs dinâmicos
        // mais abaixo são aplicados em `clientes` (idempotente — colunas duplicadas são ignoradas).

        "ALTER TABLE operacoes ADD COLUMN natureza ENUM('EMPRESTIMO','DESCONTO') NOT NULL DEFAULT 'DESCONTO'",
        "ALTER TABLE operacoes ADD COLUMN valor_principal DECIMAL(15,2)",
        "ALTER TABLE operacoes ADD COLUMN valor_total_devido DECIMAL(15,2)",
        "ALTER TABLE operacoes ADD COLUMN taxa_juros_mensal DECIMAL(6,4)",
        "ALTER TABLE operacoes ADD COLUMN taxa_juros_anual DECIMAL(6,4)",
        "ALTER TABLE operacoes ADD COLUMN cet_mensal DECIMAL(6,4)",
        "ALTER TABLE operacoes ADD COLUMN num_parcelas INT",
        "ALTER TABLE operacoes ADD COLUMN valor_parcela DECIMAL(15,2)",
        "ALTER TABLE operacoes ADD COLUMN data_primeiro_vencimento DATE",
        "ALTER TABLE operacoes ADD COLUMN periodicidade VARCHAR(20) DEFAULT 'mensais'",
        "ALTER TABLE operacoes ADD COLUMN taxa_desagio_mensal DECIMAL(6,4)",
        
        // setup_contratos.php
        "ALTER TABLE operacoes ADD COLUMN status_contrato ENUM('pendente', 'aguardando_assinatura', 'assinado') DEFAULT 'pendente'",
        "CREATE TABLE IF NOT EXISTS operacao_documentos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            operacao_id INT NOT NULL,
            nome_arquivo VARCHAR(255) NOT NULL,
            caminho_arquivo VARCHAR(500) NOT NULL,
            is_assinado TINYINT(1) DEFAULT 0,
            data_geracao TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (operacao_id) REFERENCES operacoes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;",

        // db_distribuicao_lucros_migration.php
        "CREATE TABLE IF NOT EXISTS distribuicao_lucros (
            id INT AUTO_INCREMENT PRIMARY KEY,
            socio_nome VARCHAR(255) NOT NULL,
            valor DECIMAL(15,2) NOT NULL,
            data DATE NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
        
        // db_despesas_migration.php
        "CREATE TABLE IF NOT EXISTS despesas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            titulo VARCHAR(255) NOT NULL,
            descricao TEXT,
            valor DECIMAL(15, 2) NOT NULL,
            data_despesa DATE NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        );",
        
        // update_db_usuarios.php
        "CREATE TABLE IF NOT EXISTS usuarios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(255) NOT NULL UNIQUE,
            senha_hash VARCHAR(255) NOT NULL,
            criado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        // Módulo de leads (esteira comercial)
        "CREATE TABLE IF NOT EXISTS leads (
            id INT AUTO_INCREMENT PRIMARY KEY,
            empresa VARCHAR(255) NOT NULL,
            nome_contato VARCHAR(255) NOT NULL,
            telefone VARCHAR(50) DEFAULT NULL,
            origem ENUM('receptivo','ativo') NOT NULL DEFAULT 'receptivo',
            estagio ENUM('novo','visita_agendada','visita_feita','aprovado','perdido','convertido') NOT NULL DEFAULT 'novo',
            responsavel_id INT DEFAULT NULL,
            cliente_id INT DEFAULT NULL,
            data_visita_agendada DATETIME DEFAULT NULL,
            motivo_perda VARCHAR(255) DEFAULT NULL,
            observacoes TEXT DEFAULT NULL,
            data_cadastro TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            data_atualizacao TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_estagio (estagio),
            INDEX idx_responsavel (responsavel_id),
            INDEX idx_cliente (cliente_id),
            INDEX idx_empresa (empresa)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",
        "CREATE TABLE IF NOT EXISTS leads_historico (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            estagio_de VARCHAR(40) DEFAULT NULL,
            estagio_para VARCHAR(40) NOT NULL,
            usuario_id INT DEFAULT NULL,
            observacao VARCHAR(255) DEFAULT NULL,
            data_evento TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_lead (lead_id),
            INDEX idx_data (data_evento),
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        // Perdas: parcela sem chance de receber sai da inadimplência e entra como prejuízo.
        "ALTER TABLE recebiveis MODIFY COLUMN status
            ENUM('Em Aberto','Recebido','Problema','Compensado','Parcialmente Compensado','Perdido')
            CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'Em Aberto'",

        // Até 3 parentes corresponsáveis por cliente.
        "CREATE TABLE IF NOT EXISTS clientes_parentes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            cliente_id INT NOT NULL,
            nome VARCHAR(255) NOT NULL,
            relacao VARCHAR(50) DEFAULT NULL,
            telefone VARCHAR(20) DEFAULT NULL,
            rede_social VARCHAR(255) DEFAULT NULL,
            ordem TINYINT NOT NULL DEFAULT 1,
            INDEX idx_cliente (cliente_id),
            FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // Log dos avisos de cobrança por WhatsApp (auditoria + evita reenvio).
        "CREATE TABLE IF NOT EXISTS whatsapp_envios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recebivel_id INT DEFAULT NULL,
            telefone VARCHAR(20) NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            http_code INT DEFAULT NULL,
            resposta TEXT DEFAULT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_recebivel (recebivel_id),
            INDEX idx_criado (criado_em)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        // Pagamento parcial: cada valor que entrou numa parcela ainda em aberto (a quitação fica na própria parcela).
        "CREATE TABLE IF NOT EXISTS recebiveis_pagamentos (
            id INT AUTO_INCREMENT PRIMARY KEY,
            recebivel_id INT NOT NULL,
            valor DECIMAL(15,2) NOT NULL,
            data_pagamento DATE NOT NULL,
            usuario_id INT DEFAULT NULL,
            criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_recebivel (recebivel_id),
            INDEX idx_data (data_pagamento),
            FOREIGN KEY (recebivel_id) REFERENCES recebiveis(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    ];

    // Perdas, Pix Santander e cobrança automática.
    // pix_e2e UNIQUE: um mesmo pagamento Pix nunca dá baixa em duas parcelas.
    $recebiveis_columns = [
        'data_perda' => 'DATE DEFAULT NULL',
        'motivo_perda' => 'VARCHAR(255) DEFAULT NULL',
        'forma_recebimento' => 'VARCHAR(30) DEFAULT NULL',
        'ref_pix' => 'VARCHAR(35) DEFAULT NULL',
        'pix_versao' => 'INT NOT NULL DEFAULT 1',
        'pix_e2e' => 'VARCHAR(64) DEFAULT NULL UNIQUE',
        'alerta_dia_vencimento' => 'DATE DEFAULT NULL',
        'data_alerta' => 'DATE DEFAULT NULL',
        'cobrar_sempre' => 'TINYINT(1) NOT NULL DEFAULT 0',
        'pix_gerado_em' => 'DATETIME DEFAULT NULL',
        // quanto a parcela já lançou no lucro da operação (juros + / desconto −), ver recebiveis_lancar_ajuste_lucro()
        'ajuste_lucro' => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
        // quem deu a baixa: 'manual' | 'pix' | 'renovacao' | 'migracao' (ver recebiveis_baixa_texto)
        'baixa_por' => 'VARCHAR(20) DEFAULT NULL',
        'baixa_usuario_id' => 'INT DEFAULT NULL',
        'baixa_em' => 'DATETIME DEFAULT NULL',
        'baixa_usuario_nome' => 'VARCHAR(100) DEFAULT NULL', // quem baixou no sistema antigo (não existe em usuarios)
        // soma de recebiveis_pagamentos: saldo devedor = valor_original - valor_pago_parcial (SQL_SALDO_PARCELA)
        'valor_pago_parcial' => 'DECIMAL(15,2) NOT NULL DEFAULT 0',
        // recibo de quitação enviado pelo WhatsApp (cobranca_recibos.php); NULL = ainda não
        'recibo_enviado_em' => 'DATETIME DEFAULT NULL',
    ];
    foreach ($recebiveis_columns as $column => $definition) {
        $queries[] = "ALTER TABLE recebiveis ADD COLUMN $column $definition";
    }
    // Texto enviado, para o log de envios (Configurações > Linha do WhatsApp).
    $queries[] = "ALTER TABLE whatsapp_envios ADD COLUMN mensagem TEXT DEFAULT NULL";

    // Perfil do lead: produto e forma de atendimento (opcionais).
    $queries[] = "ALTER TABLE leads ADD COLUMN tipo_operacao ENUM('emprestimo','antecipacao') NULL DEFAULT NULL";
    $queries[] = "ALTER TABLE leads ADD COLUMN atendimento ENUM('digital','visita') NULL DEFAULT NULL";

    // Prospecção (leads_dados.php): PF/PJ, canal, valor, próximo contato, visita como fato e estágios neutros.
    // Tudo pode rodar de novo; os UPDATE preservam data_atualizacao (senão "Atualizado" vira hoje em todos).
    $leads_columns = [
        'tipo_pessoa' => "ENUM('FISICA','JURIDICA') NULL DEFAULT NULL",
        'documento' => 'VARCHAR(14) NULL DEFAULT NULL',
        'canal' => "VARCHAR(30) NULL DEFAULT NULL",
        'indicado_por_cliente_id' => 'INT NULL DEFAULT NULL',
        'canal_detalhe' => 'VARCHAR(120) NULL DEFAULT NULL',
        'valor_pretendido' => 'DECIMAL(15,2) NULL DEFAULT NULL',
        'prazo_meses' => 'SMALLINT NULL DEFAULT NULL',
        'proximo_contato' => 'DATE NULL DEFAULT NULL',
        'proximo_passo' => 'VARCHAR(160) NULL DEFAULT NULL',
        'visita_realizada_em' => 'DATE NULL DEFAULT NULL',
        'visita_por_id' => 'INT NULL DEFAULT NULL',
        'motivo_perda_tipo' => 'VARCHAR(30) NULL DEFAULT NULL',
    ];
    foreach ($leads_columns as $column => $definition) {
        $queries[] = "ALTER TABLE leads ADD COLUMN $column $definition";
    }
    $queries[] = "ALTER TABLE leads ADD INDEX idx_documento (documento)";
    $queries[] = "ALTER TABLE leads ADD INDEX idx_proximo_contato (proximo_contato)";
    $queries[] = "ALTER TABLE leads MODIFY COLUMN empresa VARCHAR(255) NULL DEFAULT NULL";
    // Conjunto com os estágios antigos e novos (fica assim; o PHP valida o que entra).
    $queries[] = "ALTER TABLE leads MODIFY COLUMN estagio
        ENUM('novo','em_conversa','documentos','proposta','aprovado','perdido','convertido','visita_agendada','visita_feita')
        NOT NULL DEFAULT 'novo'";
    // Visita feita vira fato registrado (data do histórico; sem histórico, a data agendada).
    $queries[] = "UPDATE leads l SET l.visita_realizada_em = COALESCE(
            (SELECT DATE(MAX(h.data_evento)) FROM leads_historico h WHERE h.lead_id = l.id AND h.estagio_para = 'visita_feita'),
            DATE(l.data_visita_agendada), DATE(l.data_atualizacao)),
        l.data_atualizacao = l.data_atualizacao
        WHERE l.estagio = 'visita_feita' AND l.visita_realizada_em IS NULL";
    $queries[] = "UPDATE leads SET estagio = 'em_conversa', data_atualizacao = data_atualizacao
        WHERE estagio IN ('visita_agendada','visita_feita')";
    $queries[] = "UPDATE leads SET canal = 'prospeccao_ativa', data_atualizacao = data_atualizacao
        WHERE origem = 'ativo' AND canal IS NULL";
    $queries[] = "UPDATE leads SET tipo_pessoa = 'JURIDICA', data_atualizacao = data_atualizacao WHERE tipo_pessoa IS NULL";

    // Schema unificado: cedentes/sacados foram fundidas em `clientes`.
    $tables_to_update = ['clientes'];
    $columns_to_add = [
        'casado' => 'TINYINT(1) DEFAULT 0',
        'regime_casamento' => 'VARCHAR(100) DEFAULT NULL',
        'conjuge_nome' => 'VARCHAR(255) DEFAULT NULL',
        'conjuge_cpf' => 'VARCHAR(20) DEFAULT NULL',
        'conjuge_rg' => 'VARCHAR(50) DEFAULT NULL',
        'conjuge_nacionalidade' => 'VARCHAR(100) DEFAULT NULL',
        'conjuge_profissao' => 'VARCHAR(150) DEFAULT NULL',
        
        'conta_banco' => 'VARCHAR(100) DEFAULT NULL',
        'conta_agencia' => 'VARCHAR(50) DEFAULT NULL',
        'conta_numero' => 'VARCHAR(50) DEFAULT NULL',
        'conta_pix' => 'VARCHAR(255) DEFAULT NULL',
        'conta_tipo' => 'VARCHAR(50) DEFAULT NULL',
        'conta_titular' => 'VARCHAR(255) DEFAULT NULL',
        'conta_documento' => 'VARCHAR(50) DEFAULT NULL',
        
        'whatsapp' => 'VARCHAR(50) DEFAULT NULL',

        // Colunas do representante e porte (adicionadas posteriormente)
        'porte' => "ENUM('MEI','ME','EPP','MEDIO','GRANDE','PF') NULL",
        'representante_nome' => 'VARCHAR(255) DEFAULT NULL',
        'representante_cpf' => 'VARCHAR(14) DEFAULT NULL',
        'representante_rg' => 'VARCHAR(30) DEFAULT NULL',
        'representante_estado_civil' => 'VARCHAR(50) DEFAULT NULL',
        'representante_profissao' => 'VARCHAR(100) DEFAULT NULL',
        'representante_nacionalidade' => "VARCHAR(50) DEFAULT 'brasileiro(a)'",
        'representante_endereco' => 'TEXT DEFAULT NULL'
    ];

    foreach ($tables_to_update as $table) {
        foreach ($columns_to_add as $column => $definition) {
            $queries[] = "ALTER TABLE $table ADD COLUMN $column $definition";
        }
    }

    $successCount = 0;
    
    foreach ($queries as $index => $sql) {
        try {
            $pdo->exec($sql);
            $successCount++;
        } catch (PDOException $e) {
            $code = $e->getCode();
            $msg = $e->getMessage();
            // 1060: Duplicate column name
            // 1050: Table already exists
            // 1146: Base table or view not found (tabela legada que nao existe mais)
            // 42S21: SQLSTATE for duplicate column
            // 42S02: SQLSTATE for table not found
            if (strpos($msg, '1060') !== false || strpos($msg, 'Duplicate column name') !== false || $code == '42S21') {
                // Ignorar erro de coluna duplicada
            } elseif (strpos($msg, '1050') !== false || (strpos($msg, 'Table') !== false && strpos($msg, 'already exists') !== false)) {
                // Ignorar erro de tabela existente
            } elseif (strpos($msg, '1061') !== false) {
                // Ignorar indice ja existente (Duplicate key name)
            } elseif (strpos($msg, '1146') !== false || $code == '42S02') {
                // Ignorar erro de tabela inexistente (referencias legadas a cedentes/sacados removidas do schema)
            } else {
                $messages[] = ['type' => 'error', 'text' => "Erro na query " . ($index + 1) . ": " . $msg];
            }
        }
    }

    // Insert admin user se não existir
    try {
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = 'admin'");
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            $senha = 'Qazwsx123@';
            $hash = password_hash($senha, PASSWORD_DEFAULT);
            $stmtInsert = $pdo->prepare("INSERT INTO usuarios (email, senha_hash) VALUES ('admin', :hash)");
            $stmtInsert->bindParam(':hash', $hash);
            $stmtInsert->execute();
            $successCount++;
        }
    } catch (PDOException $e) {
        $messages[] = ['type' => 'error', 'text' => "Erro ao criar usuário admin: " . $e->getMessage()];
    }

    if (empty($messages)) {
        $messages[] = ['type' => 'success', 'text' => "Atualização concluída com sucesso! Nenhuma falha encontrada."];
    } else {
        array_unshift($messages, ['type' => 'success', 'text' => "Processo concluído com alguns avisos/erros (veja abaixo)."]);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atualização de Banco de Dados</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="theme.css">
</head>
<body class="bg-light">
    <div class="container mt-5">
        <div class="card shadow-sm mx-auto" style="max-width: 600px;">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0">Atualização do Banco de Dados</h4>
            </div>
            <div class="card-body text-center">
                <p class="mb-4">Clique no botão abaixo para rodar todas as migrações e atualizações de schema do banco de dados (ignorando colunas e tabelas já existentes).</p>
                <form method="POST">
                    <button type="submit" name="atualizar" class="btn btn-primary btn-lg w-100">Atualizar Banco de Dados</button>
                </form>
                
                <?php if (!empty($messages)): ?>
                    <div class="mt-4 text-start">
                        <?php foreach ($messages as $message): ?>
                            <div class="alert alert-<?= $message['type'] === 'error' ? 'danger' : 'success' ?> mb-2">
                                <?= htmlspecialchars($message['text']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>