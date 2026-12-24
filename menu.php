<?php
// menu.php

// Read config to get app_name and app_version
$menuConfigFilePath = __DIR__ . '/config.json';
$menuAppConfig = [];
if (file_exists($menuConfigFilePath)) {
    $menuAppConfig = json_decode(file_get_contents($menuConfigFilePath), true) ?: [];
}
$menuAppName = $menuAppConfig['app_name'] ?? 'FACTOR';
require_once __DIR__ . '/versao.php';
$menuAppVersion = APP_VERSION;

require_once __DIR__ . '/menu_dados.php';

// Prefixo $menu em tudo: este arquivo roda no escopo da página e não pode sobrescrever variáveis dela.
$menuAceso = menu_grupo_aceso(basename($_SERVER['PHP_SELF']));
if (!isset($pdo)) {
    require_once __DIR__ . '/db_connection.php'; // telas que não usam banco (manual, relatórios via API)
}
$menuAtrasadas = menu_contar_atrasadas($pdo);
$menuUsuario = htmlspecialchars(menu_usuario_nome($_SESSION['user_email'] ?? null));

// Links diretos, na ordem de uso (a lateral "Ir para" da Início segue a mesma ordem).
$menuLinks = [
    'cobranca'   => ['cobranca.php', 'bi-bell', 'Cobrança'],
    'recebiveis' => ['listar_recebiveis.php', 'bi-list-check', 'Recebíveis'],
    'operacoes'  => ['listar_operacoes.php', 'bi-journal-text', 'Operações'],
    'clientes'   => ['listar_clientes.php', 'bi-people', 'Clientes'],
    'leads'      => ['kanban_leads.php', 'bi-kanban', 'Leads'],
];
$menuBadge = $menuAtrasadas
    ? '<span class="badge rounded-pill text-bg-danger ms-1" title="' . $menuAtrasadas . ' parcelas atrasadas">' . $menuAtrasadas
      . '<span class="visually-hidden"> parcelas atrasadas</span></span>'
    : '';
$menuAtivo = static fn(string $grupo): string => $menuAceso === $grupo ? ' active fw-bold' : '';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark mb-4">
  <div class="container-fluid px-3 px-md-4 app-shell-width">
    <a class="navbar-brand" href="home.php" title="Início">
        <i class="bi bi-cash-coin me-2"></i><?php echo htmlspecialchars($menuAppName); ?>
    </a>
    <?php if ($menuBadge): ?>
    <a class="btn btn-sm btn-outline-light d-lg-none ms-auto me-2" href="cobranca.php" aria-label="Cobrança"><i class="bi bi-bell"></i><?php echo $menuBadge; ?></a>
    <?php endif; ?>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Abrir menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="mainNavbar">
      <ul class="navbar-nav nav-main me-auto mb-2 mb-lg-0 ms-lg-3">
        <?php foreach ($menuLinks as $menuGrupo => [$menuUrl, $menuIcone, $menuLabel]): ?>
        <li class="nav-item">
          <a class="nav-link<?php echo $menuAtivo($menuGrupo); ?>" href="<?php echo $menuUrl; ?>"<?php echo $menuAceso === $menuGrupo ? ' aria-current="page"' : ''; ?>>
            <i class="bi <?php echo $menuIcone; ?> me-1"></i><?php echo $menuLabel; ?><?php echo $menuGrupo === 'cobranca' ? $menuBadge : ''; ?>
          </a>
        </li>
        <?php endforeach; ?>
        <li class="nav-item dropdown">
          <a class="nav-link dropdown-toggle<?php echo $menuAtivo('relatorios'); ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-graph-up me-1"></i>Relatórios
          </a>
          <ul class="dropdown-menu dropdown-menu-dark">
            <li><a class="dropdown-item" href="dashboard_financeiro.php">Relatório geral</a></li>
            <li><a class="dropdown-item" href="fechamento.php">Fechamento mensal</a></li>
            <li><a class="dropdown-item" href="relatorio_safras.php">Safras e cobrança</a></li>
            <li><a class="dropdown-item" href="relatorio_leads.php">Funil de leads</a></li>
          </ul>
        </li>
      </ul>
      <div class="d-flex flex-column flex-lg-row align-items-lg-center gap-2 pb-2 pb-lg-0">
        <a class="btn btn-primary btn-sm" href="simulacao.php"><i class="bi bi-calculator me-1"></i>Nova simulação</a>
        <ul class="navbar-nav">
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle<?php echo $menuAtivo('sistema'); ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Configurações">
              <i class="bi bi-gear-fill"></i><span class="d-lg-none ms-1">Configurações</span>
            </a>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-lg-end">
              <li><a class="dropdown-item" href="config.php"><i class="bi bi-sliders me-2"></i>Configurações gerais</a></li>
              <li><a class="dropdown-item" href="config_whatsapp.php"><i class="bi bi-whatsapp me-2"></i>Linha do WhatsApp</a></li>
              <li><a class="dropdown-item" href="listar_usuarios.php"><i class="bi bi-person-gear me-2"></i>Usuários</a></li>
            </ul>
          </li>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle<?php echo $menuAtivo('conta'); ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Conta de <?php echo $menuUsuario; ?>">
              <i class="bi bi-person-circle me-1"></i><span class="menu-user-name"><?php echo $menuUsuario; ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-dark dropdown-menu-lg-end">
              <li><a class="dropdown-item" href="manual.php"><i class="bi bi-book me-2"></i>Manual do sistema</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sair</a></li>
            </ul>
          </li>
        </ul>
      </div>
    </div>
  </div>
</nav>

<footer class="app-footer">
  <div class="container-fluid px-3 px-md-4 app-shell-width d-flex justify-content-between align-items-center">
    <span><i class="bi bi-cash-coin me-1"></i><?php echo htmlspecialchars($menuAppName); ?></span>
    <span class="d-flex align-items-center gap-3">
      <a href="manual.php" class="app-footer-link"><i class="bi bi-book me-1"></i>Manual do Sistema</a>
      <span>Atualizado em <?php echo htmlspecialchars($menuAppVersion); ?></span>
    </span>
  </div>
</footer>
