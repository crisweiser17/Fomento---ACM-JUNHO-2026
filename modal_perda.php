<?php
// Modal "Marcar como perda" (uma parcela ou a operação inteira) + form de estorno.
// Incluir uma vez por página. Botões que abrem:
//   <button data-perda-recebivel="ID" data-perda-descricao="...">  (uma parcela)
//   <button data-perda-operacao="ID" data-perda-descricao="...">   (todas as abertas da operação)
//   <button data-estornar-perda="ID" data-confirm="...">           (desfaz; app.js confirma antes)
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/funcoes_perda.php';
$voltarPerda = basename($_SERVER['PHP_SELF']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . preg_replace('/(^|&)(status|msg)=[^&]*/', '', $_SERVER['QUERY_STRING']));
?>
<div class="modal fade" id="modalPerda" tabindex="-1" aria-labelledby="modalPerdaTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="marcar_perda.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="voltar" value="<?php echo htmlspecialchars($voltarPerda); ?>">
      <input type="hidden" name="recebivel_id" id="perda_recebivel_id">
      <input type="hidden" name="operacao_id" id="perda_operacao_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalPerdaTitulo"><i class="bi bi-x-octagon text-danger"></i> Marcar como perda</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <p class="mb-3" id="perda_descricao"></p>
        <div class="alert alert-warning small py-2">
          A parcela sai da inadimplência e entra como <strong>prejuízo</strong> no dashboard e no fechamento.
          Se o cliente pagar depois, é só dar baixa normal — conta como recuperação.
        </div>
        <div class="row g-3">
          <div class="col-sm-7">
            <label class="form-label-strong" for="perda_motivo">Motivo <span class="req">*</span></label>
            <select class="form-select" name="motivo" id="perda_motivo" required>
              <option value="">Selecione…</option>
              <?php foreach (PERDA_MOTIVOS as $m): ?>
                <option value="<?php echo htmlspecialchars($m); ?>"><?php echo htmlspecialchars($m); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-sm-5">
            <label class="form-label-strong" for="perda_data">Data da perda</label>
            <input type="date" class="form-control" name="data_perda" id="perda_data" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>">
          </div>
          <div class="col-12">
            <label class="form-label-strong" for="perda_detalhe">Detalhe <span class="text-muted small" id="perda_detalhe_hint">(opcional)</span></label>
            <input type="text" class="form-control" name="detalhe" id="perda_detalhe" maxlength="200" placeholder="Ex.: processo nº 123, telefone desligado desde março">
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-danger"><i class="bi bi-x-octagon"></i> Confirmar perda</button>
      </div>
    </form>
  </div>
</div>
<form method="post" action="estornar_perda.php" id="formEstornarPerda" class="d-none">
  <?php echo csrf_field(); ?>
  <input type="hidden" name="voltar" value="<?php echo htmlspecialchars($voltarPerda); ?>">
  <input type="hidden" name="recebivel_id" id="estornar_recebivel_id">
</form>
<script>
document.addEventListener('click', function (e) {
  const abrir = e.target.closest('[data-perda-recebivel],[data-perda-operacao]');
  if (abrir) {
    e.preventDefault();
    document.getElementById('perda_recebivel_id').value = abrir.dataset.perdaRecebivel || '';
    document.getElementById('perda_operacao_id').value = abrir.dataset.perdaOperacao || '';
    document.getElementById('perda_descricao').textContent = abrir.dataset.perdaDescricao || '';
    document.getElementById('modalPerdaTitulo').lastChild.textContent =
      abrir.dataset.perdaOperacao ? ' Marcar operação como perda' : ' Marcar como perda';
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalPerda')).show();
    return;
  }
  const estornar = e.target.closest('[data-estornar-perda]');
  if (estornar) {
    e.preventDefault();
    document.getElementById('estornar_recebivel_id').value = estornar.dataset.estornarPerda;
    document.getElementById('formEstornarPerda').submit();
  }
});
document.getElementById('perda_motivo').addEventListener('change', function () {
  const outro = this.value === 'Outro';
  document.getElementById('perda_detalhe').required = outro;
  document.getElementById('perda_detalhe_hint').textContent = outro ? '(obrigatório)' : '(opcional)';
});
</script>
