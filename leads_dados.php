<?php
// Leads (prospecção): estágios, canais, motivos de perda, validação do formulário e funil.
// Funções puras — as telas consultam o banco e chamam estas funções (testes em tests/leads_dados_test.php).

require_once __DIR__ . '/functions.php'; // validaCPF / validaCNPJ

/** Estágios em andamento, na ordem da esteira: [rótulo, ícone, cor]. Servem para digital e presencial. */
const LEAD_ESTAGIOS = [
    'novo'        => ['Novo', 'bi-inbox', '#0a4ea8'],
    'em_conversa' => ['Em conversa', 'bi-chat-dots', '#0d6efd'],
    'documentos'  => ['Documentos / análise', 'bi-file-earmark-text', '#b76b00'],
    'proposta'    => ['Proposta enviada', 'bi-send', '#6f42c1'],
    'aprovado'    => ['Aprovado', 'bi-check-circle', '#198754'],
];
const LEAD_ESTAGIOS_FINAIS = ['convertido' => 'Virou cliente', 'perdido' => 'Perdido'];
// Estágios de antes (quando visita era etapa): só aparecem no histórico.
const LEAD_ESTAGIOS_ANTIGOS = ['visita_agendada' => 'Visita agendada', 'visita_feita' => 'Visita feita'];

const LEAD_TIPOS_OPERACAO = ['emprestimo' => 'Empréstimo', 'antecipacao' => 'Antecipação'];

const LEAD_CANAIS = [
    'whatsapp'         => ['WhatsApp', 'bi-whatsapp'],
    'instagram'        => ['Instagram', 'bi-instagram'],
    'google'           => ['Google / site', 'bi-google'],
    'indicacao'        => ['Indicação', 'bi-people'],
    'parceiro'         => ['Parceiro / corretor', 'bi-briefcase'],
    'prospeccao_ativa' => ['Prospecção ativa', 'bi-megaphone'],
    'outro'            => ['Outro', 'bi-three-dots'],
];

const LEAD_MOTIVOS_PERDA = [
    'sem_resposta' => 'Parou de responder',
    'taxa'         => 'Achou a taxa alta',
    'garantia'     => 'Sem garantia',
    'reprovado'    => 'Reprovado na análise',
    'concorrente'  => 'Fechou com outro',
    'desistiu'     => 'Desistiu / não precisa mais',
    'outro'        => 'Outro motivo',
];

const LEAD_PRAZO_MAX_MESES = 360;
const LEAD_PASSO_MAX = 160;

function lead_estagio_label(?string $estagio): string
{
    $k = (string) $estagio; // null como índice gera aviso no PHP 8.5
    return LEAD_ESTAGIOS[$k][0] ?? LEAD_ESTAGIOS_FINAIS[$k] ?? LEAD_ESTAGIOS_ANTIGOS[$k] ?? $k;
}

function lead_canal_rotulo(?string $canal): ?string
{
    return LEAD_CANAIS[(string) $canal][0] ?? null;
}

function lead_eh_pf(array $lead): bool
{
    return ($lead['tipo_pessoa'] ?? null) === 'FISICA';
}

/** Nome que aparece em lista, esteira e modal: a pessoa (PF) ou a empresa (PJ). */
function lead_titulo(array $lead): string
{
    $empresa = trim((string) ($lead['empresa'] ?? ''));
    return lead_eh_pf($lead) || $empresa === '' ? trim((string) ($lead['nome_contato'] ?? '')) : $empresa;
}

/** Linha de baixo: o contato da empresa ('' para PF). */
function lead_subtitulo(array $lead): string
{
    return lead_titulo($lead) === trim((string) ($lead['nome_contato'] ?? '')) ? '' : trim((string) $lead['nome_contato']);
}

function lead_so_digitos(?string $valor): string
{
    return preg_replace('/\D/', '', (string) $valor);
}

/** "R$ 120.000,50" → 120000.5; vazio → null. */
function lead_valor_br(?string $valor): ?float
{
    $limpo = str_replace(['R$', ' ', '.'], '', (string) $valor);
    $limpo = str_replace(',', '.', $limpo);
    return is_numeric($limpo) && (float) $limpo > 0 ? round((float) $limpo, 2) : null;
}

function lead_data_valida(?string $valor, string $formato): ?DateTime
{
    $dt = DateTime::createFromFormat('!' . $formato, trim((string) $valor));
    return $dt && $dt->format($formato) === trim((string) $valor) ? $dt : null;
}

function lead_id_ou_nulo($valor): ?int
{
    return is_numeric($valor) && (int) $valor > 0 ? (int) $valor : null;
}

/**
 * Valida o POST do formulário. Devolve [dados prontos para o banco, mensagem de erro ou null].
 * $estagioAtual: estágio já gravado — "Virou cliente"/"Perdido" só se mantêm, não entram pelo form.
 */
function lead_validar(array $post, ?string $estagioAtual = null): array
{
    $pf = ($post['tipo_pessoa'] ?? '') !== 'JURIDICA';
    $nome = trim((string) ($post['nome_contato'] ?? ''));
    $empresa = $pf ? null : trim((string) ($post['empresa'] ?? ''));
    $documento = lead_so_digitos($post['documento'] ?? '');

    if ($nome === '') return [null, 'Informe o nome.'];
    if (!$pf && $empresa === '') return [null, 'Informe o nome da empresa.'];
    if ($documento !== '') {
        $tipoDoc = $pf ? 'CPF' : 'CNPJ';
        $valido = $pf ? strlen($documento) === 11 && validaCPF($documento) : strlen($documento) === 14 && validaCNPJ($documento);
        if (!$valido) return [null, "O {$tipoDoc} informado é inválido."];
    }

    $canal = isset(LEAD_CANAIS[$post['canal'] ?? '']) ? $post['canal'] : null;
    $estagio = $post['estagio'] ?? 'novo';
    if (!isset(LEAD_ESTAGIOS[$estagio]) && !($estagio === $estagioAtual && isset(LEAD_ESTAGIOS_FINAIS[$estagio]))) {
        $estagio = 'novo';
    }
    $prazo = lead_id_ou_nulo($post['prazo_meses'] ?? null);
    $proximo = lead_data_valida($post['proximo_contato'] ?? '', 'Y-m-d');
    $temVisita = !empty($post['teve_visita']);
    $agendada = $temVisita ? lead_data_valida($post['data_visita_agendada'] ?? '', 'Y-m-d\TH:i') : null;
    $realizada = $temVisita ? lead_data_valida($post['visita_realizada_em'] ?? '', 'Y-m-d') : null;

    return [[
        'tipo_pessoa' => $pf ? 'FISICA' : 'JURIDICA',
        'empresa' => $empresa,
        'nome_contato' => $nome,
        'documento' => $documento !== '' ? $documento : null,
        'telefone' => lead_so_digitos($post['telefone'] ?? '') ?: null,
        'tipo_operacao' => isset(LEAD_TIPOS_OPERACAO[$post['tipo_operacao'] ?? '']) ? $post['tipo_operacao'] : null,
        'valor_pretendido' => lead_valor_br($post['valor_pretendido'] ?? ''),
        'prazo_meses' => $prazo !== null && $prazo <= LEAD_PRAZO_MAX_MESES ? $prazo : null,
        'canal' => $canal,
        'indicado_por_cliente_id' => $canal === 'indicacao' ? lead_id_ou_nulo($post['indicado_por_cliente_id'] ?? null) : null,
        'canal_detalhe' => in_array($canal, ['indicacao', 'parceiro', 'outro'], true)
            ? (mb_substr(trim((string) ($post['canal_detalhe'] ?? '')), 0, 120) ?: null) : null,
        'estagio' => $estagio,
        'responsavel_id' => lead_id_ou_nulo($post['responsavel_id'] ?? null),
        'proximo_contato' => $proximo ? $proximo->format('Y-m-d') : null,
        'proximo_passo' => mb_substr(trim((string) ($post['proximo_passo'] ?? '')), 0, LEAD_PASSO_MAX) ?: null,
        'data_visita_agendada' => $agendada ? $agendada->format('Y-m-d H:i:s') : null,
        'visita_realizada_em' => $realizada ? $realizada->format('Y-m-d') : null,
        'visita_por_id' => $temVisita ? lead_id_ou_nulo($post['visita_por_id'] ?? null) : null,
        'observacoes' => trim((string) ($post['observacoes'] ?? '')) ?: null,
    ], null];
}

/** Situação do próximo contato em relação a hoje: atrasado/hoje/futuro, com os dias de diferença. */
function lead_retorno(?string $data, string $hoje): ?array
{
    if (!$data) return null;
    $dias = (int) round((strtotime(substr($data, 0, 10)) - strtotime($hoje)) / 86400);
    if ($dias < 0) return ['situacao' => 'atrasado', 'dias' => -$dias];
    return ['situacao' => $dias === 0 ? 'hoje' : 'futuro', 'dias' => $dias];
}

/** Colunas do cliente criado na conversão (mesma regra de salvar_cliente.php: PF assina por si). */
function lead_dados_cliente(array $lead): array
{
    $pf = lead_eh_pf($lead);
    $nome = trim((string) ($lead['nome_contato'] ?? ''));
    $documento = ($lead['documento'] ?? '') ?: null;
    $telefone = ($lead['telefone'] ?? '') ?: null;
    return [
        'empresa' => lead_titulo($lead),
        'nome' => $nome,
        'tipo_pessoa' => $pf ? 'FISICA' : 'JURIDICA',
        'porte' => $pf ? 'PF' : null,
        'documento_principal' => $documento,
        'representante_nome' => $pf ? $nome : null,
        'representante_cpf' => $pf ? $documento : null,
        'telefone' => $telefone,
        'whatsapp' => $telefone,
    ];
}

/** Índice da etapa mais longe que o lead alcançou (histórico + estágio atual). */
function lead_etapa_max(array $lead, array $ordem): int
{
    $max = 0;
    foreach (array_merge($lead['historico'] ?? [], [$lead['estagio']]) as $e) {
        $e = isset(LEAD_ESTAGIOS_ANTIGOS[$e]) ? 'em_conversa' : $e;
        $i = array_search($e, $ordem, true);
        if ($i !== false) $max = max($max, $i);
    }
    return $max;
}

/** Agrupa leads por uma chave: leads, quantos viraram cliente, taxa e valor da 1ª operação. */
function lead_recorte(array $leads, callable $chave): array
{
    $g = [];
    foreach ($leads as $l) {
        $k = $chave($l) ?? 'sem';
        $g[$k] ??= ['chave' => $k, 'leads' => 0, 'convertidos' => 0, 'valor' => 0.0];
        $g[$k]['leads']++;
        if ($l['estagio'] === 'convertido') $g[$k]['convertidos']++;
        $g[$k]['valor'] += (float) ($l['valor_primeira_op'] ?? 0);
    }
    $linhas = array_map(static fn($r) => $r + ['taxa' => round($r['convertidos'] / $r['leads'] * 100, 1)], array_values($g));
    usort($linhas, static fn($a, $b) => [$b['leads'], $b['convertidos']] <=> [$a['leads'], $a['convertidos']]);
    return $linhas;
}

/**
 * Funil do período. Cada lead: estagio, historico (estágios por onde passou), canal, tipo_operacao,
 * teve_visita, responsavel, motivo_perda_tipo, dias_ate_operacao, valor_primeira_op.
 */
function lead_funil(array $leads): array
{
    $ordem = array_merge(array_keys(LEAD_ESTAGIOS), ['convertido']);
    $etapas = array_fill_keys($ordem, 0);
    $motivos = [];
    $dias = [];
    foreach ($leads as $l) {
        $max = lead_etapa_max($l, $ordem);
        for ($i = 0; $i <= $max; $i++) $etapas[$ordem[$i]]++;
        if ($l['estagio'] === 'perdido') {
            $m = $l['motivo_perda_tipo'] ?: 'outro';
            $motivos[$m] = ($motivos[$m] ?? 0) + 1;
        }
        if ($l['dias_ate_operacao'] !== null) $dias[] = (int) $l['dias_ate_operacao'];
    }
    arsort($motivos);
    $total = count($leads);
    $estagios = array_column($leads, 'estagio');
    $convertidos = count(array_keys($estagios, 'convertido', true));
    $perdidos = count(array_keys($estagios, 'perdido', true));

    return [
        'total' => $total,
        'convertidos' => $convertidos,
        'perdidos' => $perdidos,
        'em_andamento' => $total - $convertidos - $perdidos,
        'taxa' => $total ? round($convertidos / $total * 100, 1) : 0.0,
        'tempo_medio_dias' => $dias ? (int) round(array_sum($dias) / count($dias)) : null,
        'valor_primeira_op' => (float) array_sum(array_column($leads, 'valor_primeira_op')),
        'etapas' => $etapas,
        'recortes' => [
            'canal' => lead_recorte($leads, static fn($l) => $l['canal']),
            'atendimento' => lead_recorte($leads, static fn($l) => $l['teve_visita'] ? 'visita' : 'digital'),
            'tipo_operacao' => lead_recorte($leads, static fn($l) => $l['tipo_operacao']),
            'responsavel' => lead_recorte($leads, static fn($l) => $l['responsavel']),
        ],
        'motivos' => $motivos,
    ];
}
