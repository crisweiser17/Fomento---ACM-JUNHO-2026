<?php
/**
 * Gerador de PIX estático (BR Code / payload "copia e cola") — padrão EMV®
 * do Banco Central (Pix). Não depende de banco, API, OAuth nem certificado:
 * monta o payload a partir da chave Pix do recebedor + valor + identificador.
 * O dinheiro cai direto na conta dona da chave.
 * Portado do DanilinhoCred (painel/apis/pix_estatico.php). Teste: tests/pix_brcode_test.php
 *
 * Uso:
 *   require_once 'pix_brcode.php';
 *   $copiaecola = pix_montar_brcode($chave, 360.00, 'RECEBEDOR', 'CIDADE', 'LCMXC123');
 */

if (!function_exists('pix_tlv')) {
    /** Campo EMV: ID(2) + tamanho(2, zero à esquerda) + valor. */
    function pix_tlv($id, $valor)
    {
        return $id . str_pad(strlen($valor), 2, '0', STR_PAD_LEFT) . $valor;
    }
}

if (!function_exists('pix_sanitizar')) {
    /** Remove acentos/caracteres inválidos, MAIÚSCULAS e corta no limite (nome/cidade). */
    function pix_sanitizar($texto, $max)
    {
        $texto = (string) $texto;
        $conv = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texto);
        if ($conv !== false) {
            $texto = $conv;
        }
        $texto = preg_replace('/[^A-Za-z0-9 ]/', '', $texto);
        $texto = preg_replace('/\s+/', ' ', $texto);
        $texto = strtoupper(trim($texto));
        return substr($texto, 0, $max);
    }
}

if (!function_exists('pix_crc16')) {
    /** CRC16-CCITT (poly 0x1021, init 0xFFFF) — exigido no campo 63 do BR Code. */
    function pix_crc16($payload)
    {
        $polinomio = 0x1021;
        $resultado = 0xFFFF;
        $tamanho = strlen($payload);
        for ($i = 0; $i < $tamanho; $i++) {
            $resultado ^= (ord($payload[$i]) << 8);
            for ($bit = 0; $bit < 8; $bit++) {
                if (($resultado & 0x8000) !== 0) {
                    $resultado = (($resultado << 1) ^ $polinomio) & 0xFFFF;
                } else {
                    $resultado = ($resultado << 1) & 0xFFFF;
                }
            }
        }
        return strtoupper(str_pad(dechex($resultado), 4, '0', STR_PAD_LEFT));
    }
}

if (!function_exists('pix_montar_brcode')) {
    /**
     * Monta o payload "copia e cola" do Pix estático.
     *
     * @param string $chave   Chave Pix do recebedor (e-mail, CPF/CNPJ, telefone ou aleatória).
     * @param float  $valor   Valor da cobrança (0 => sem valor fixo, pagador digita).
     * @param string $nome    Nome do recebedor (será sanitizado, máx. 25).
     * @param string $cidade  Cidade do recebedor (será sanitizada, máx. 15).
     * @param string $txid    Identificador da transação (alfanumérico, máx. 25; '***' se vazio).
     * @return string Payload completo já com o CRC16.
     */
    function pix_montar_brcode($chave, $valor, $nome, $cidade, $txid = '***')
    {
        $chave = trim((string) $chave);
        $nome = pix_sanitizar($nome, 25);
        $cidade = pix_sanitizar($cidade, 15);
        if ($nome === '') {
            $nome = 'RECEBEDOR';
        }
        if ($cidade === '') {
            $cidade = 'BRASIL';
        }

        $txid = preg_replace('/[^A-Za-z0-9]/', '', (string) $txid);
        if ($txid === '') {
            $txid = '***';
        }
        $txid = substr($txid, 0, 25);

        // Merchant Account Information (ID 26): GUI + chave Pix
        $mai = pix_tlv('00', 'br.gov.bcb.pix') . pix_tlv('01', $chave);

        $payload  = pix_tlv('00', '01');             // Payload Format Indicator
        $payload .= pix_tlv('26', $mai);             // Merchant Account Information - Pix
        $payload .= pix_tlv('52', '0000');           // Merchant Category Code
        $payload .= pix_tlv('53', '986');            // Moeda = BRL
        if ($valor > 0) {
            $payload .= pix_tlv('54', number_format($valor, 2, '.', '')); // Valor (sem separador de milhar)
        }
        $payload .= pix_tlv('58', 'BR');             // País
        $payload .= pix_tlv('59', $nome);            // Nome do recebedor
        $payload .= pix_tlv('60', $cidade);          // Cidade do recebedor
        $payload .= pix_tlv('62', pix_tlv('05', $txid)); // Additional Data Field (txid)
        $payload .= '6304';                          // ID + tamanho do CRC16
        $payload .= pix_crc16($payload);             // CRC16 calculado sobre tudo acima

        return $payload;
    }
}

if (!function_exists('pix_montar_brcode_dinamico')) {
    /**
     * Monta o "copia e cola" de um Pix DINÂMICO (cobrança), a partir do `location`
     * devolvido pela API do banco (ex.: Santander retorna location e não pixCopiaECola).
     * No BR Code dinâmico, o campo 26 leva a URL (subcampo 25) no lugar da chave, e
     * não há valor embutido (o valor vem da cobrança, resolvido pelo banco do pagador).
     *
     * @param string $location  URL da cobrança (com ou sem https://), ex.: pix.santander.com.br/qr/v2/...
     */
    function pix_montar_brcode_dinamico($location, $nome, $cidade)
    {
        $location = preg_replace('#^https?://#i', '', trim((string) $location));
        $nome   = pix_sanitizar($nome, 25);
        $cidade = pix_sanitizar($cidade, 15);
        if ($nome === '') {
            $nome = 'RECEBEDOR';
        }
        if ($cidade === '') {
            $cidade = 'BRASIL';
        }

        // Merchant Account Information (ID 26): GUI + URL da cobrança (subcampo 25)
        $mai = pix_tlv('00', 'br.gov.bcb.pix') . pix_tlv('25', $location);

        $payload  = pix_tlv('00', '01');             // Payload Format Indicator
        $payload .= pix_tlv('01', '12');             // Point of Initiation = dinâmico (uso único)
        $payload .= pix_tlv('26', $mai);
        $payload .= pix_tlv('52', '0000');
        $payload .= pix_tlv('53', '986');
        $payload .= pix_tlv('58', 'BR');
        $payload .= pix_tlv('59', $nome);
        $payload .= pix_tlv('60', $cidade);
        $payload .= pix_tlv('62', pix_tlv('05', '***')); // txid resolvido pela URL
        $payload .= '6304';
        $payload .= pix_crc16($payload);

        return $payload;
    }
}
