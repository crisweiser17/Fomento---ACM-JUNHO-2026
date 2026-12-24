<?php
// Menu do topo sem HTML: qual link acende em cada página, contador da Cobrança e nome no canto. HTML: menu.php
// Teste: tests/menu_dados_test.php
require_once __DIR__ . '/cobranca_dados.php'; // COBRANCA_STATUS_VENCIDOS

// Páginas de cada link/dropdown: a filha (ex.: detalhes da operação) acende o link da lista dona dela.
const MENU_PAGINAS = [
    'cobranca'   => ['cobranca.php'],
    'recebiveis' => ['listar_recebiveis.php'],
    'operacoes'  => ['listar_operacoes.php', 'detalhes_operacao.php', 'editar_operacao.php'],
    'clientes'   => ['listar_clientes.php', 'form_cliente.php', 'visualizar_cliente.php', 'salvar_cliente.php', 'excluir_cliente.php'],
    'leads'      => ['listar_leads.php', 'kanban_leads.php', 'form_lead.php', 'salvar_lead.php', 'excluir_lead.php',
                     'arquivar_lead.php', 'converter_lead.php', 'atualizar_estagio_lead.php', 'lead_duplicado.php'],
    'relatorios' => ['dashboard_financeiro.php', 'fechamento.php', 'relatorio_safras.php', 'relatorio_leads.php'],
    'sistema'    => ['config.php', 'config_whatsapp.php', 'listar_usuarios.php', 'form_usuario.php'],
    'conta'      => ['manual.php'],
];

function menu_grupo_aceso(string $pagina): ?string
{
    foreach (MENU_PAGINAS as $grupo => $paginas) {
        if (in_array($pagina, $paginas, true)) {
            return $grupo;
        }
    }
    return null;
}

/** Parcelas vencidas em aberto — o mesmo número da Início e da Cobrança. null se a consulta falhar (menu segue sem contador). */
function menu_contar_atrasadas(PDO $pdo): ?int
{
    try {
        $marcas = implode(',', array_fill(0, count(COBRANCA_STATUS_VENCIDOS), '?'));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM recebiveis r JOIN operacoes o ON o.id = r.operacao_id
            WHERE r.status IN ($marcas) AND r.data_vencimento < CURDATE()");
        $stmt->execute(COBRANCA_STATUS_VENCIDOS);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('menu atrasadas: ' . $e->getMessage());
        return null;
    }
}

function menu_usuario_nome(?string $email): string
{
    return $email ? ucfirst(explode('@', $email)[0]) : 'Conta';
}
