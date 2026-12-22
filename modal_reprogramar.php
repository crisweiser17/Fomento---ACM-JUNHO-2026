<?php
// Modal "Reprogramar parcela": novo vencimento e/ou valor de uma parcela em aberto, sem dar baixa.
// Incluir uma vez por página. Link que abre (gerado por recebiveis_link_reprogramar):
//   <a href="#" data-reprogramar="ID" data-vencimento="Y-m-d" data-valor="1000" data-corrigido="1080" data-descricao="...">
require_once __DIR__ . '/csrf.php';
$voltarReprog = basename($_SERVER['PHP_SELF']) . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . preg_replace('/(^|&)(status|msg)=[^&]*/', '', $_SERVER['QUERY_STRING']));
?>
<div class="modal fade" id="modalReprogramar" tabindex="-1" aria-labelledby="modalReprogramarTitulo" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form class="modal-content" method="post" action="reprogramar_recebivel.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="voltar" value="<?php echo htmlspecialchars($voltarReprog); ?>">
      <input type="hidden" name="recebivel_id" id="reprog_id">
      <div class="modal-header">
        <h5 class="modal-title" id="modalReprogramarTitulo"><i class="bi bi-calendar-event text-info"></i> Reprogramar parcela</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2 fw-semibold" id="reprog_descricao"></p>
        <p class="small text-muted mb-3">Muda quando a parcela vence e quanto vai ser cobrado. <strong>Não dá baixa</strong>: a parcela continua em aberto.</p>
        <div class="row g-3">
          <div class="col-sm-6">
            <label class="form-label-strong" for="reprog_data">Novo vencimento</label>
            <input type="date" class="form-control" name="data_vencimento" id="reprog_data" required>
            <div class="form-text" id="reprog_data_antes"></div>
          </div>
          <div class="col-sm-6">
            <label class="form-label-strong" for="reprog_valor">Novo valor</label>
            <div class="input-group">
              <span class="input-group-text">R$</span>
              <input type="number" step="0.01" min="0.01" class="form-control" name="valor" id="reprog_valor" required>
            </div>
            <div class="form-text" id="reprog_valor_antes"></div>
          </div>
        </div>
        <div class="form-text mt-2" id="reprog_diferenca" aria-live="polite"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Salvar</button>
      </div>
    </form>
  </div>
</div>
<script>
(function () {
  const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
  const dataBr = s => s ? s.split('-').reverse().join('/') : '';
  const campoValor = document.getElementById('reprog_valor');
  let valorAntes = 0;
  // Quanto o novo valor muda a parcela e o lucro da operação.
  function diferenca() {
    const dif = (parseFloat(campoValor.value) || 0) - valorAntes;
    const el = document.getElementById('reprog_diferenca');
    el.className = 'form-text mt-2 ' + (dif > 0.004 ? 'text-success' : dif < -0.004 ? 'text-danger' : '');
    el.textContent = dif > 0.004 ? brl(dif) + ' a mais na parcela: soma no lucro da operação.'
      : dif < -0.004 ? brl(-dif) + ' a menos na parcela: sai do lucro da operação.' : 'Valor igual ao atual.';
  }
  campoValor.addEventListener('input', diferenca);
  document.addEventListener('click', function (e) {
    const a = e.target.closest('[data-reprogramar]');
    if (!a) return;
    e.preventDefault();
    valorAntes = parseFloat(a.dataset.valor) || 0;
    const corrigido = parseFloat(a.dataset.corrigido) || 0;
    document.getElementById('reprog_id').value = a.dataset.reprogramar;
    document.getElementById('reprog_descricao').textContent = a.dataset.descricao || ('Parcela #' + a.dataset.reprogramar);
    document.getElementById('reprog_data').value = a.dataset.vencimento;
    document.getElementById('reprog_data_antes').textContent = 'Vencimento atual: ' + dataBr(a.dataset.vencimento) + '.';
    campoValor.value = valorAntes.toFixed(2);
    document.getElementById('reprog_valor_antes').textContent = 'Atual: ' + brl(valorAntes)
      + (corrigido > valorAntes + 0.004 ? ' (com juros de hoje: ' + brl(corrigido) + ')' : '') + '.';
    diferenca();
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalReprogramar')).show();
  });
})();
</script>
