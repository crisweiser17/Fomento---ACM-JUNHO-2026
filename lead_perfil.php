<?php
// Perfil do lead: produto (empréstimo/antecipação) e atendimento (digital/visita física). Ambos opcionais.

const LEAD_TIPOS_OPERACAO = ['emprestimo' => 'Empréstimo', 'antecipacao' => 'Antecipação'];
const LEAD_ATENDIMENTOS = ['digital' => 'Digital', 'visita' => 'Visita física'];

/** Etiquetas do perfil para lista e esteira ('' quando nada foi marcado). */
function lead_perfil_pills(?string $tipo, ?string $atendimento): string
{
    $html = '';
    if ($tipo === 'emprestimo') {
        $html .= '<span class="pill-tipo empr"><i class="bi bi-cash-coin"></i> Empréstimo</span> ';
    } elseif ($tipo === 'antecipacao') {
        $html .= '<span class="pill-tipo antecip"><i class="bi bi-arrow-return-left"></i> Antecipação</span> ';
    }
    if (isset(LEAD_ATENDIMENTOS[$atendimento ?? ''])) {
        $icone = $atendimento === 'digital' ? 'bi-laptop' : 'bi-geo-alt';
        $html .= '<span class="pill-tipo"><i class="bi ' . $icone . '"></i> ' . LEAD_ATENDIMENTOS[$atendimento] . '</span>';
    }
    return trim($html);
}
