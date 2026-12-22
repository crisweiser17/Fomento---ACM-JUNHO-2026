<?php
// Copie para config_integracoes.php (ignorado no git) e preencha.
// Credenciais reais NUNCA vão para o repositório.
return [
    // URL pública do sistema, com barra no fim (usada no link de pagamento Pix).
    'app_url' => 'https://lcmx.example.com/',

    // Segredo para assinar o link público do Pix (pix.php?id=..&t=..). Gere com: php -r 'echo bin2hex(random_bytes(32));'
    'pix_link_secret' => '',

    // WhatsApp (Z-API) — mesma instância do DanilinhoCred.
    'zapi_instancia' => '',
    'zapi_token' => '',
    'zapi_client_token' => '',
    // Número que deve estar conectado na instância (só para conferir na tela). 55 + DDD + número.
    'zapi_numero_linha' => '',

    // Santander Pix (conta LCMX). Certificado = e-CNPJ A1 da LCMX, FORA da pasta pública.
    // Na Cloudways: .../applications/<app>/private_html/santander.pfx (o cache do token fica na mesma pasta).
    // storage/certs/ (bloqueado por .htaccess) é só para desenvolvimento local.
    'santander_client_id' => '',
    'santander_client_secret' => '',
    'santander_application_key' => '', // vazio = usa o client_id
    'santander_chave_pix' => '',
    'santander_cert_type' => 'P12',    // P12 (.pfx) ou PEM
    'santander_cert_path' => __DIR__ . '/storage/certs/santander.pfx',
    'santander_key_path' => '',        // só para PEM com chave separada
    'santander_key_pass' => '',
    'santander_oauth_url' => 'https://trust-pix.santander.com.br/oauth/token?grant_type=client_credentials',
    'santander_pix_base' => 'https://trust-pix.santander.com.br/api/v1',
    // Validade da cobrança em segundos. 48h: o código vai na mensagem de WhatsApp e o
    // cliente pode pagar horas depois. A reconciliação acompanha essa janela.
    'santander_cob_expiracao' => 172800,
    // Pagamento mais velho que isso não dá baixa (evita CONCLUIDA antigo reaproveitado). 0 = sem checagem.
    'pix_max_idade_pagamento_horas' => 72,
    // Sem Santander configurado, gera Pix estático (sem baixa automática) com a chave acima.
    'pix_fallback_estatico' => true,
    'santander_verify_peer' => true,
    // Nome/cidade do recebedor no copia-e-cola (aparece no app do banco de quem paga).
    'pix_nome_recebedor' => 'LCMX LTDA',
    'pix_cidade_recebedor' => 'PIRACICABA',
];
