<?php
require_once __DIR__ . '/../menu_dados.php';

// Link aceso: a página filha acende o link da lista dona dela.
confere('menu: cobranca acende Cobrança', 'cobranca', menu_grupo_aceso('cobranca.php'));
confere('menu: detalhes da operação acende Operações', 'operacoes', menu_grupo_aceso('detalhes_operacao.php'));
confere('menu: ficha do cliente acende Clientes', 'clientes', menu_grupo_aceso('visualizar_cliente.php'));
confere('menu: esteira acende Leads', 'leads', menu_grupo_aceso('kanban_leads.php'));
confere('menu: fechamento acende Relatórios', 'relatorios', menu_grupo_aceso('fechamento.php'));
confere('menu: linha do WhatsApp acende a engrenagem', 'sistema', menu_grupo_aceso('config_whatsapp.php'));
confere('menu: Início não acende nada (o logo leva pra lá)', null, menu_grupo_aceso('home.php'));

// Nome no canto: parte antes do @, como a saudação da Início.
confere('menu: nome vem do e-mail', 'Admin', menu_usuario_nome('admin@admin.com'));
confere('menu: sem e-mail vira "Conta"', 'Conta', menu_usuario_nome(null));
