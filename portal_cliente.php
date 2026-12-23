<?php
/**
 * Portal do cliente: página pública (sem senha) com as parcelas em aberto dos empréstimos
 * e o botão de pagar de cada uma. Link assinado por cliente: portal.php?c=..&t=..
 * Ligado em Configurações (config.json "portal_cliente"). Teste: tests/portal_cliente_test.php
 */
require_once __DIR__ . '/pix_cobranca.php';
require_once __DIR__ . '/cobranca_mensagens.php';

const PORTAL_MAX_CARTOES = 3; // atrasadas além disso vão para a lista, para não virar um paredão de cartões

/** HMAC com prefixo próprio: token de Pix de um recebível nunca abre o portal do cliente de mesmo id. */
function portal_assinatura(int $clienteId, string $segredo): string
{
    return substr(hash_hmac('sha256', 'portal:' . $clienteId, $segredo), 0, 32);
}

function portal_assinatura_valida(int $clienteId, string $token, string $segredo): bool
{
    return $segredo !== '' && hash_equals(portal_assinatura($clienteId, $segredo), $token);
}

function portal_link_com_segredo(int $clienteId, string $appUrl, string $segredo): string
{
    return rtrim($appUrl, '/') . '/portal.php?' . http_build_query(['c' => $clienteId, 't' => portal_assinatura($clienteId, $segredo)]);
}

function portal_ligado(array $cfg): bool
{
    return !empty($cfg['portal_cliente']);
}

function portal_config(): array
{
    return json_decode((string) @file_get_contents(__DIR__ . '/config.json'), true) ?: [];
}

/** Link do portal; '' com o portal desligado ou sem segredo/app_url configurados. */
function portal_link_cliente(int $clienteId): string
{
    $c = config_integracoes();
    if ($clienteId <= 0 || !portal_ligado(portal_config()) || $c['pix_link_secret'] === '' || $c['app_url'] === '') {
        return '';
    }
    return portal_link_com_segredo($clienteId, $c['app_url'], $c['pix_link_secret']);
}

/**
 * Separa o que pagar agora (cartões grandes) do resto (lista por data). Pura.
 * $linhas: [id, venc (Y-m-d), valor (valor de hoje, o que o Pix cobra), juros, parcial].
 */
function portal_montar(array $linhas, string $hoje): array
{
    usort($linhas, fn($a, $b) => [$a['venc'], $a['id']] <=> [$b['venc'], $b['id']]);
    $linhas = array_map(fn($l) => $l + ['atrasada' => $l['venc'] < $hoje], $linhas);
    $atrasadas = count(array_filter($linhas, fn($l) => $l['atrasada']));
    $nCartoes = $atrasadas > 0 ? min($atrasadas, PORTAL_MAX_CARTOES) : min(1, count($linhas));

    if ($atrasadas > 1) {
        $titulo = "Você tem {$atrasadas} parcelas atrasadas";
    } else {
        $titulo = $atrasadas === 1 ? 'Você tem 1 parcela atrasada' : 'Sua próxima parcela';
    }
    return [
        'titulo' => $titulo,
        'cartoes' => array_slice($linhas, 0, $nCartoes),
        'lista' => array_slice($linhas, $nCartoes),
        'falta' => (float) array_sum(array_column($linhas, 'valor')),
    ];
}

/** Parcelas em aberto dos empréstimos do cliente, com o valor de hoje (mesmo cálculo do pix.php). */
function portal_parcelas(PDO $pdo, int $clienteId): array
{
    $marcas = implode(',', array_fill(0, count(PIX_STATUS_COBRAVEIS), '?'));
    $stmt = $pdo->prepare("
        SELECT r.id, r.data_vencimento, r.valor_original, r.valor_pago_parcial
          FROM recebiveis r
          JOIN operacoes o ON o.id = r.operacao_id
         WHERE r.sacado_id = ? AND o.tipo_operacao = 'emprestimo'
           AND r.status IN ($marcas) AND " . SQL_SALDO_PARCELA . " > 0
    ");
    $stmt->execute(array_merge([$clienteId], PIX_STATUS_COBRAVEIS));

    return array_map(function ($r) {
        $saldo = (float) $r['valor_original'] - (float) $r['valor_pago_parcial'];
        $valor = pix_valor_a_cobrar($saldo, (string) $r['data_vencimento']);
        return ['id' => (int) $r['id'], 'venc' => (string) $r['data_vencimento'], 'valor' => $valor,
            'juros' => round($valor - $saldo, 2), 'parcial' => (float) $r['valor_pago_parcial']];
    }, $stmt->fetchAll(PDO::FETCH_ASSOC));
}

/** Parcelas já pagas nos empréstimos que ainda têm algo em aberto. */
function portal_qtd_pagas(PDO $pdo, int $clienteId): int
{
    $marcas = implode(',', array_fill(0, count(PIX_STATUS_COBRAVEIS), '?'));
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM recebiveis r
          JOIN operacoes o ON o.id = r.operacao_id
         WHERE r.sacado_id = ? AND o.tipo_operacao = 'emprestimo' AND r.status = 'Recebido' AND r.valor_original > 0
           AND r.operacao_id IN (SELECT operacao_id FROM recebiveis WHERE sacado_id = ? AND status IN ($marcas))
    ");
    $stmt->execute(array_merge([$clienteId, $clienteId], PIX_STATUS_COBRAVEIS));
    return (int) $stmt->fetchColumn();
}

/** Texto que vai junto com o link quando o operador copia o portal para mandar ao cliente. */
function mensagem_portal_cliente(?string $nome, string $empresa, string $link): string
{
    $primeiro = primeiro_nome($nome);
    $linhas = [
        'Olá' . ($primeiro !== '' ? ", {$primeiro}" : '') . '!' . ($empresa !== '' ? " Aqui é a {$empresa}." : ''),
        '',
        'Este é o seu portal de parcelas. Nele você vê o que tem para pagar e paga cada parcela pelo Pix, na hora:',
        $link,
        '',
        'Guarde este link para acessar quando quiser. Não precisa de senha.',
        'Ele é só seu: não compartilhe com outras pessoas.',
    ];
    return implode("\n", $linhas);
}
