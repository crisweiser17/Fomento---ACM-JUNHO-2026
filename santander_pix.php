<?php
/**
 * Cliente da API Pix do Santander (cobrança imediata "cob"), portado do DanilinhoCred
 * (painel/apis/santander_pix.php) sem globals: a config vem de config_integracoes().
 *
 *   1) OAuth client_credentials com certificado mTLS -> token Bearer (cache em storage/certs)
 *   2) PUT {base}/cob/{txid} cria/atualiza a cobrança (txid determinístico por recebível)
 *   3) GET {base}/cob/{txid} consulta (ATIVA / CONCLUIDA ...)
 *
 * Conta compartilhada com o DanilinhoCred: o txid daqui começa com LCMXC (lá é XCRED) e este
 * sistema NÃO registra webhook (um por chave; derrubaria o de lá). A baixa vem por polling
 * (pix_reconciliar.php no cron + pix_status.php na página de pagamento).
 * Teste: tests/santander_pix_test.php
 */
require_once __DIR__ . '/integracoes.php';
require_once __DIR__ . '/pix_brcode.php';

const PIX_TXID_PREFIXO = 'LCMXC';

/** Config do Santander no formato usado pela classe. */
function santander_pix_config(): array
{
    $c = config_integracoes();
    return [
        'client_id' => (string) $c['santander_client_id'],
        'client_secret' => (string) $c['santander_client_secret'],
        'application_key' => (string) ($c['santander_application_key'] ?: $c['santander_client_id']),
        'chave' => (string) $c['santander_chave_pix'],
        'oauth_url' => (string) $c['santander_oauth_url'],
        'base' => rtrim((string) $c['santander_pix_base'], '/'),
        'cert_path' => (string) $c['santander_cert_path'],
        'key_path' => (string) $c['santander_key_path'],
        'key_pass' => (string) $c['santander_key_pass'],
        'cert_type' => strtoupper((string) $c['santander_cert_type']) === 'PEM' ? 'PEM' : 'P12',
        'expiracao' => (int) $c['santander_cob_expiracao'],
        'verify_peer' => (bool) $c['santander_verify_peer'],
        'nome' => (string) $c['pix_nome_recebedor'],
        'cidade' => (string) $c['pix_cidade_recebedor'],
    ];
}

/** [ok, motivo]: dá para chamar a API? */
function santander_pix_configurado(?array $c = null): array
{
    $c = $c ?? santander_pix_config();
    if ($c['client_id'] === '' || $c['client_secret'] === '') {
        return [false, 'Credenciais do Santander ausentes.'];
    }
    if ($c['chave'] === '') {
        return [false, 'Chave Pix do recebedor ausente.'];
    }
    if ($c['cert_path'] === '' || !is_readable($c['cert_path'])) {
        return [false, 'Certificado do Santander não encontrado.'];
    }
    if ($c['cert_type'] === 'PEM' && $c['key_path'] !== '' && !is_readable($c['key_path'])) {
        return [false, 'Chave privada do certificado não encontrada.'];
    }
    // Certificado que não abre (senha errada) ou vencido: nem tenta o banco, cai direto no Pix estático.
    $validade = santander_cert_validade($c);
    if ($validade === null) {
        return [false, 'O certificado do Santander não abriu (senha errada ou formato não suportado).'];
    }
    if ($validade < time()) {
        return [false, 'O certificado do Santander venceu em ' . date('d/m/Y', $validade) . '.'];
    }
    return [true, ''];
}

/** Timestamp de vencimento do certificado, ou null se não abrir. Cache por processo. */
function santander_cert_validade(array $c): ?int
{
    static $cache = [];
    $chave = $c['cert_path'] . '|' . md5($c['key_pass']);
    if (!array_key_exists($chave, $cache)) {
        $raw = (string) @file_get_contents($c['cert_path']);
        $pem = null;
        if ($c['cert_type'] === 'P12') {
            $bag = [];
            $pem = @openssl_pkcs12_read($raw, $bag, $c['key_pass']) ? $bag['cert'] : null;
        } elseif (strpos($raw, 'BEGIN CERTIFICATE') !== false) {
            $pem = $raw;
        }
        $x509 = $pem ? @openssl_x509_parse($pem) : false;
        $cache[$chave] = $x509 && isset($x509['validTo_time_t']) ? (int) $x509['validTo_time_t'] : null;
    }
    return $cache[$chave];
}

/**
 * txid determinístico (26 chars): reabrir o link reaproveita a mesma cobrança e a
 * reconciliação acha o recebível. Versão > 1 porque cob CONCLUIDA nunca volta a ATIVA.
 */
function santander_pix_txid(int $recebivelId, int $versao = 1): string
{
    if ($versao <= 1) {
        return PIX_TXID_PREFIXO . str_pad((string) $recebivelId, 21, '0', STR_PAD_LEFT);
    }
    return PIX_TXID_PREFIXO . 'V' . str_pad((string) min($versao, 99), 2, '0', STR_PAD_LEFT)
        . str_pad((string) $recebivelId, 18, '0', STR_PAD_LEFT);
}

/** Id do recebível a partir do txid; null se não for um txid deste sistema. */
function santander_pix_id_do_txid(string $txid): ?int
{
    if (!preg_match('/^' . PIX_TXID_PREFIXO . '(?:V\d{2}(\d{18})|(\d{21}))$/', $txid, $m)) {
        return null;
    }
    return (int) ltrim(($m[1] ?? '') !== '' ? $m[1] : $m[2], '0');
}

/**
 * O JSON do cob é um pagamento REAL, INTEGRAL e RECENTE? [ok, e2e|null, motivo].
 * CONCLUIDA sozinho não basta: um cob pago no passado segue CONCLUIDA para sempre.
 */
function pix_pagamento_valido($json, int $maxHoras): array
{
    if (!is_array($json) || ($json['status'] ?? '') !== 'CONCLUIDA') {
        return [false, null, 'status != CONCLUIDA'];
    }
    $pix = isset($json['pix'][0]) && is_array($json['pix'][0]) ? $json['pix'][0] : null;
    if (!$pix) {
        return [false, null, 'cob CONCLUIDA sem detalhe de pagamento (pix[])'];
    }
    $e2e = trim((string) ($pix['endToEndId'] ?? ''));
    if ($e2e === '') {
        return [false, null, 'pagamento sem endToEndId'];
    }
    $pago = round((float) ($pix['valor'] ?? -1), 2);
    $cobrado = round((float) ($json['valor']['original'] ?? -2), 2);
    if ($pago !== $cobrado) {
        return [false, $e2e, "valor pago ($pago) != valor da cobrança ($cobrado)"];
    }
    if ($maxHoras > 0 && !empty($pix['horario'])) {
        $ts = strtotime((string) $pix['horario']);
        if ($ts !== false && $ts < time() - $maxHoras * 3600) {
            return [false, $e2e, 'pagamento antigo (' . $pix['horario'] . ')'];
        }
    }
    return [true, $e2e, ''];
}

class SantanderPix
{
    private array $cfg;
    private string $erro = '';

    public function __construct(?array $cfg = null)
    {
        $this->cfg = $cfg ?? santander_pix_config();
    }

    public function getErro(): string
    {
        return $this->erro;
    }

    // Cache do token junto do certificado (fora da web) e separado por app.
    private function tokenCacheFile(): string
    {
        $pasta = $this->cfg['cert_path'] !== '' ? dirname($this->cfg['cert_path']) : __DIR__ . '/storage/certs';
        return $pasta . '/token_lcmx_' . md5($this->cfg['client_id']) . '.json';
    }

    private function aplicarTLS($ch): void
    {
        curl_setopt($ch, CURLOPT_SSLCERT, $this->cfg['cert_path']);
        if ($this->cfg['cert_type'] === 'P12') {
            curl_setopt($ch, CURLOPT_SSLCERTTYPE, 'P12');
            if ($this->cfg['key_pass'] !== '') {
                curl_setopt($ch, CURLOPT_SSLCERTPASSWD, $this->cfg['key_pass']);
            }
        } else {
            curl_setopt($ch, CURLOPT_SSLCERTTYPE, 'PEM');
            if ($this->cfg['key_path'] !== '') {
                curl_setopt($ch, CURLOPT_SSLKEY, $this->cfg['key_path']);
            }
            if ($this->cfg['key_pass'] !== '') {
                curl_setopt($ch, CURLOPT_SSLKEYPASSWD, $this->cfg['key_pass']);
            }
        }
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, $this->cfg['verify_peer']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, $this->cfg['verify_peer'] ? 2 : 0);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
        curl_setopt($ch, CURLOPT_TIMEOUT, 45);
    }

    public function obterToken(bool $forcar = false): ?string
    {
        $cache = $this->tokenCacheFile();
        if (!$forcar && is_readable($cache)) {
            $j = json_decode((string) file_get_contents($cache), true);
            if (is_array($j) && isset($j['access_token'], $j['expires_at']) && $j['expires_at'] > time() + 60) {
                return $j['access_token'];
            }
        }

        $ch = curl_init($this->cfg['oauth_url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'client_id' => $this->cfg['client_id'],
                'client_secret' => $this->cfg['client_secret'],
                'grant_type' => 'client_credentials',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $this->aplicarTLS($ch);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);

        if ($resp === false) {
            $this->erro = 'Falha de conexão/TLS no OAuth: ' . $cerr;
            return null;
        }
        $j = json_decode($resp, true);
        if ($code !== 200 || !isset($j['access_token'])) {
            $this->erro = 'OAuth Santander falhou (HTTP ' . $code . '): ' . substr($resp, 0, 300);
            return null;
        }
        $ok = @file_put_contents($cache, json_encode([
            'access_token' => $j['access_token'],
            'expires_at' => time() + (int) ($j['expires_in'] ?? 900),
        ]));
        if ($ok !== false) {
            @chmod($cache, 0660); // cron e site rodam com usuários diferentes do mesmo grupo
        }
        return $j['access_token'];
    }

    private function request(string $metodo, string $path, ?array $body = null, bool $novaTentativa = true): array
    {
        $token = $this->obterToken(!$novaTentativa);
        if ($token === null) {
            return ['http' => 0, 'json' => null, 'raw' => ''];
        }
        $headers = [
            'Authorization: Bearer ' . $token,
            'X-Application-Key: ' . $this->cfg['application_key'],
            'Accept: application/json',
        ];
        $ch = curl_init($this->cfg['base'] . $path);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $metodo);
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $this->aplicarTLS($ch);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);

        if ($resp === false) {
            $this->erro = 'Falha de conexão/TLS: ' . $cerr;
            return ['http' => 0, 'json' => null, 'raw' => ''];
        }
        // client_id compartilhado com o DanilinhoCred: se um token novo derrubar o cacheado, renova 1x.
        if ($code === 401 && $novaTentativa) {
            return $this->request($metodo, $path, $body, false);
        }
        return ['http' => $code, 'json' => json_decode($resp, true), 'raw' => $resp];
    }

    public function consultarCob(string $txid): array
    {
        return $this->request('GET', '/cob/' . rawurlencode($txid));
    }

    /** Somente leitura: confere que o webhook do Danilinho segue registrado (diagnóstico). */
    public function consultarWebhook(): array
    {
        return $this->request('GET', '/webhook/' . rawurlencode($this->cfg['chave']));
    }

    public function criarCob(string $txid, float $valor, string $solicitacao = '', ?array $devedor = null): array
    {
        $body = [
            'calendario' => ['expiracao' => $this->cfg['expiracao']],
            'valor' => ['original' => number_format($valor, 2, '.', '')],
            'chave' => $this->cfg['chave'],
        ];
        if ($solicitacao !== '') {
            $body['solicitacaoPagador'] = mb_substr($solicitacao, 0, 140);
        }
        $doc = preg_replace('/\D/', '', (string) ($devedor['doc'] ?? ''));
        $nome = trim((string) ($devedor['nome'] ?? ''));
        if ($nome !== '' && (strlen($doc) === 11 || strlen($doc) === 14)) {
            $body['devedor'] = [strlen($doc) === 11 ? 'cpf' : 'cnpj' => $doc, 'nome' => mb_substr($nome, 0, 200)];
        }
        return $this->request('PUT', '/cob/' . rawurlencode($txid), $body);
    }

    /** Revisa o valor de uma cob ATIVA (PATCH, como manda a API Pix do BACEN; PUT só cria). */
    public function revisarCob(string $txid, float $valor): array
    {
        return $this->request('PATCH', '/cob/' . rawurlencode($txid), [
            'valor' => ['original' => number_format($valor, 2, '.', '')],
        ]);
    }

    // Santander não devolve pixCopiaECola, só `location`: monta o BR Code dinâmico.
    private function copiaECola(?array $json): string
    {
        if (!empty($json['pixCopiaECola'])) {
            return $json['pixCopiaECola'];
        }
        if (!empty($json['location'])) {
            return pix_montar_brcode_dinamico($json['location'], $this->cfg['nome'], $this->cfg['cidade']);
        }
        return '';
    }

    /**
     * Garante cobrança ATIVA com o valor pedido e devolve o copia-e-cola.
     * GET primeiro (detecta CONCLUIDA e reaproveita ATIVA de mesmo valor), senão PUT.
     * @return array{ok:bool,status:string,pixCopiaECola:string,txid:string,erro:string,json?:array}
     */
    public function obterCobranca(int $recebivelId, float $valor, string $solicitacao = '', ?array $devedor = null, int $versao = 1): array
    {
        $txid = santander_pix_txid($recebivelId, $versao);
        $out = ['ok' => false, 'status' => '', 'pixCopiaECola' => '', 'txid' => $txid, 'erro' => ''];

        $get = $this->consultarCob($txid);
        if ($get['http'] === 200 && isset($get['json']['status'])) {
            if ($get['json']['status'] === 'CONCLUIDA') {
                return array_merge($out, ['ok' => true, 'status' => 'CONCLUIDA', 'json' => $get['json']]);
            }
            if ($get['json']['status'] === 'ATIVA') {
                $cec = $this->copiaECola($get['json']);
                $valorAtual = (float) ($get['json']['valor']['original'] ?? 0);
                if ($cec !== '' && abs($valorAtual - $valor) < 0.01) {
                    return array_merge($out, ['ok' => true, 'status' => 'ATIVA', 'pixCopiaECola' => $cec]);
                }
                // Mesma cobrança, valor do dia mudou (juros): revisa em vez de recriar.
                $patch = $this->revisarCob($txid, $valor);
                $cec = in_array($patch['http'], [200, 201], true) ? $this->copiaECola($patch['json']) : '';
                if ($cec !== '') {
                    return array_merge($out, ['ok' => true, 'status' => 'ATIVA', 'pixCopiaECola' => $cec]);
                }
                $out['erro'] = 'Revisão da cobrança falhou (HTTP ' . $patch['http'] . '): ' . substr($patch['raw'], 0, 300);
                return $out;
            }
        }

        $put = $this->criarCob($txid, $valor, $solicitacao, $devedor);
        if (in_array($put['http'], [200, 201], true)) {
            $cec = $this->copiaECola($put['json']);
            if ($cec !== '') {
                return array_merge($out, ['ok' => true, 'status' => $put['json']['status'] ?? 'ATIVA', 'pixCopiaECola' => $cec]);
            }
        }
        $out['erro'] = $this->erro !== ''
            ? $this->erro
            : 'Não foi possível gerar a cobrança Pix (HTTP ' . $put['http'] . '): ' . substr($put['raw'], 0, 300);
        return $out;
    }
}
