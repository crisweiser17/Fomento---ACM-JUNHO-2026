<?php
/**
 * Recibo de parcela quitada em PDF (cartão pequeno, mesmo visual do recibo do DanilinhoCred),
 * enviado pelo WhatsApp em cobranca_recibos.php. Teste: tests/cobranca_recibos_test.php
 */
require_once __DIR__ . '/fpdf/fpdf.php';

const RECIBO_PDF_LARGURA = 320.28; // pt, mesmo papel do Danilinho
const RECIBO_PDF_ALTURA = 290.89;

class ReciboPDF extends FPDF
{
    /** Retângulo com cantos arredondados; $cantos = quais arredondar (1 sup-esq, 2 sup-dir, 3 inf-dir, 4 inf-esq). */
    public function RoundedRect(float $x, float $y, float $w, float $h, float $r, string $estilo = 'F', string $cantos = '1234'): void
    {
        $k = $this->k;
        $hp = $this->h;
        $op = $estilo === 'F' ? 'f' : ($estilo === 'FD' || $estilo === 'DF' ? 'B' : 'S');
        $arc = 4 / 3 * (M_SQRT2 - 1);
        $c = fn(string $n) => str_contains($cantos, $n);
        $this->_out(sprintf('%.2F %.2F m', ($x + ($c('1') ? $r : 0)) * $k, ($hp - $y) * $k));
        // topo → canto 2
        $this->_out(sprintf('%.2F %.2F l', ($x + $w - ($c('2') ? $r : 0)) * $k, ($hp - $y) * $k));
        if ($c('2')) {
            $this->arco($x + $w - $r + $r * $arc, $y, $x + $w, $y + $r - $r * $arc, $x + $w, $y + $r);
        }
        $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - ($y + $h - ($c('3') ? $r : 0))) * $k));
        if ($c('3')) {
            $this->arco($x + $w, $y + $h - $r + $r * $arc, $x + $w - $r + $r * $arc, $y + $h, $x + $w - $r, $y + $h);
        }
        $this->_out(sprintf('%.2F %.2F l', ($x + ($c('4') ? $r : 0)) * $k, ($hp - ($y + $h)) * $k));
        if ($c('4')) {
            $this->arco($x + $r - $r * $arc, $y + $h, $x, $y + $h - $r + $r * $arc, $x, $y + $h - $r);
        }
        $this->_out(sprintf('%.2F %.2F l', $x * $k, ($hp - ($y + ($c('1') ? $r : 0))) * $k));
        if ($c('1')) {
            $this->arco($x, $y + $r - $r * $arc, $x + $r - $r * $arc, $y, $x + $r, $y);
        }
        $this->_out($op);
    }

    public function Circulo(float $cx, float $cy, float $r): void
    {
        $this->RoundedRect($cx - $r, $cy - $r, 2 * $r, 2 * $r, $r);
    }

    private function arco(float $x1, float $y1, float $x2, float $y2, float $x3, float $y3): void
    {
        $h = $this->h;
        $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c', $x1 * $this->k, ($h - $y1) * $this->k,
            $x2 * $this->k, ($h - $y2) * $this->k, $x3 * $this->k, ($h - $y3) * $this->k));
    }
}

/** FPDF só entende cp1252. */
function recibo_pdf_texto(string $texto): string
{
    return (string) iconv('UTF-8', 'windows-1252//TRANSLIT', $texto);
}

/** Linha centralizada no cartão; diminui a fonte até caber. */
function recibo_pdf_linha(ReciboPDF $pdf, float $y, string $texto, string $estilo, float $tamanho, array $cor, float $x, float $w): void
{
    $t = recibo_pdf_texto($texto);
    $pdf->SetFont('Helvetica', $estilo, $tamanho);
    while ($tamanho > 6 && $pdf->GetStringWidth($t) > $w - 20) {
        $pdf->SetFont('Helvetica', $estilo, --$tamanho);
    }
    $pdf->SetTextColor(...$cor);
    $pdf->SetXY($x, $y);
    $pdf->Cell($w, $tamanho + 2, $t, 0, 0, 'C');
}

/**
 * Bytes do PDF. $r: empresa, nome, parcela ("Parcela 3/10"), valor ("R$ 870,00"), data ("22/12/2026"),
 * forma (opcional), rodape.
 */
function recibo_pdf(array $r): string
{
    $pdf = new ReciboPDF('L', 'pt', [RECIBO_PDF_LARGURA, RECIBO_PDF_ALTURA]);
    $pdf->SetMargins(0, 0, 0);
    $pdf->SetAutoPageBreak(false);
    $pdf->SetTitle(recibo_pdf_texto('Recibo ' . ($r['parcela'] ?? '')));
    $pdf->AddPage();

    // fundo cinza + cartão branco
    $pdf->SetFillColor(238, 241, 245);
    $pdf->Rect(0, 0, RECIBO_PDF_LARGURA, RECIBO_PDF_ALTURA, 'F');
    $x = 10;
    $w = RECIBO_PDF_LARGURA - 20;
    $pdf->SetFillColor(255, 255, 255);
    $pdf->RoundedRect($x, 10, $w, RECIBO_PDF_ALTURA - 20, 14);

    // cabeçalho verde com o nome da empresa
    $pdf->SetFillColor(31, 125, 112);
    $pdf->RoundedRect($x, 10, $w, 56, 14, 'F', '12');
    recibo_pdf_linha($pdf, 20, 'RECIBO DE PAGAMENTO', 'B', 7, [215, 239, 233], $x, $w);
    recibo_pdf_linha($pdf, 33, (string) ($r['empresa'] ?? ''), 'B', 18, [255, 255, 255], $x, $w);

    // selo ✓
    $pdf->SetFillColor(201, 240, 212);
    $pdf->Circulo(RECIBO_PDF_LARGURA / 2, 92, 19);
    $pdf->SetFont('ZapfDingbats', '', 20);
    $pdf->SetTextColor(47, 158, 84);
    $pdf->SetXY($x, 81);
    $pdf->Cell($w, 22, '4', 0, 0, 'C'); // '4' = ✔ na ZapfDingbats

    recibo_pdf_linha($pdf, 117, 'Pagamento confirmado', 'B', 12, [31, 39, 51], $x, $w);
    recibo_pdf_linha($pdf, 132, 'Esta parcela consta como paga. Obrigado!', '', 8.5, [107, 122, 141], $x, $w);
    recibo_pdf_linha($pdf, 147, mb_strtoupper((string) ($r['nome'] ?? '')) . ' · ' . ($r['parcela'] ?? ''), 'B', 9, [65, 80, 106], $x, $w);

    // caixa do valor
    $pdf->SetFillColor(244, 247, 250);
    $pdf->RoundedRect($x + 16, 166, $w - 32, 50, 10);
    recibo_pdf_linha($pdf, 173, 'VALOR PAGO', 'B', 7, [107, 122, 141], $x, $w);
    recibo_pdf_linha($pdf, 186, (string) ($r['valor'] ?? ''), 'B', 19, [31, 39, 51], $x, $w);

    $forma = trim((string) ($r['forma'] ?? ''));
    recibo_pdf_linha($pdf, 226, ($forma !== '' ? "Forma: {$forma} · " : '') . 'Pago em ' . ($r['data'] ?? ''), '', 8, [107, 122, 141], $x, $w);

    $pdf->SetDrawColor(232, 236, 241);
    $pdf->Line($x + 16, 248, $x + $w - 16, 248);
    recibo_pdf_linha($pdf, 254, (string) ($r['rodape'] ?? ''), '', 7, [138, 151, 168], $x, $w);

    return $pdf->Output('S');
}
