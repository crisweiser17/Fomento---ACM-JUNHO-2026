<?php
// Modal "Marcar como perdido" da lista e da esteira. Botões: .btn-arquivar com data-id e data-titulo.
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/leads_dados.php';
?>
<div class="modal fade" id="modalArquivar" tabindex="-1" aria-labelledby="modalArquivarTitulo" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="arquivar_lead.php" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="arquivarId">
            <input type="hidden" name="voltar" value="<?php echo basename($_SERVER['SCRIPT_NAME']) === 'kanban_leads.php' ? 'kanban' : 'lista'; ?>">
            <div class="modal-header">
                <h5 class="modal-title" id="modalArquivarTitulo"><i class="bi bi-x-circle text-danger"></i> Marcar como perdido</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-2">Lead: <strong id="arquivarTitulo"></strong></p>
                <fieldset>
                    <legend class="form-label fw-semibold small mb-1">Por que perdemos? *</legend>
                    <?php foreach (LEAD_MOTIVOS_PERDA as $codigo => $rotulo): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="motivo_perda_tipo" id="motivo_<?php echo $codigo; ?>" value="<?php echo $codigo; ?>" required>
                            <label class="form-check-label" for="motivo_<?php echo $codigo; ?>"><?php echo $rotulo; ?></label>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
                <label class="form-label small mt-2 mb-1" for="motivoDetalhe">Detalhe <span class="text-muted" id="motivoDetalheDica">(opcional)</span></label>
                <textarea name="motivo_perda" id="motivoDetalhe" class="form-control" rows="2" maxlength="255" placeholder="Ex.: fechou com o banco da cidade a 3,5% ao mês"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger"><i class="bi bi-x-circle"></i> Marcar como perdido</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('modalArquivar');
    const detalhe = document.getElementById('motivoDetalhe');
    document.addEventListener('click', function (ev) {
        const btn = ev.target.closest('.btn-arquivar');
        if (!btn) return;
        modal.querySelector('form').reset();
        document.getElementById('arquivarId').value = btn.dataset.id;
        document.getElementById('arquivarTitulo').textContent = btn.dataset.titulo;
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });
    // "Outro motivo" exige o detalhe; os da lista já dizem o que houve.
    modal.querySelectorAll('input[name="motivo_perda_tipo"]').forEach(r => r.addEventListener('change', () => {
        const outro = r.value === 'outro' && r.checked;
        detalhe.required = outro;
        document.getElementById('motivoDetalheDica').textContent = outro ? '*' : '(opcional)';
    }));
});
</script>
