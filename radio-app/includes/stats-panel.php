<dialog id="sn-stats-dialog" aria-labelledby="sn-stats-title" class="sn-stats-dialog">
  <header class="sn-stats-heading">
    <div><h2 id="sn-stats-title">Mis estadísticas</h2><p id="sn-stats-dates"></p></div>
    <button class="quiet sn-stats-close" id="sn-stats-close" type="button" aria-label="Cerrar estadísticas" title="Cerrar">×</button>
  </header>
  <div class="sn-stats-toolbar">
    <label for="sn-stats-period">Periodo
      <select id="sn-stats-period"><option value="7">7 días</option><option value="30" selected>30 días</option><option value="month">Este mes</option></select>
    </label>
    <button type="button" id="sn-stats-refresh" class="quiet">Actualizar</button>
    <form action="index.php?account=home" method="post" id="sn-stats-export">
      <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
      <input type="hidden" name="operation" value="stats_csv">
      <input type="hidden" name="period" value="30">
      <button type="submit" class="quiet" id="sn-stats-download" disabled>Exportar CSV</button>
    </form>
  </div>
  <p id="sn-stats-status" role="status" aria-live="polite"></p>
  <div id="sn-stats-content"></div>
  <details class="sn-stats-settings">
    <summary>Conservación de estadísticas</summary>
    <p>Los nombres de emisoras y podcasts, las horas de escucha y los estados automáticos se conservan hasta 30 días. Puedes ampliar voluntariamente el plazo solo para los totales diarios de radio y podcasts, sin nombres ni episodios.</p>
    <form id="sn-stats-retention-form" class="sn-stats-retention">
      <label for="sn-stats-retention">Totales diarios
      <select id="sn-stats-retention">
        <option value="30">30 días (predeterminado)</option>
        <option value="365">1 año (365 días)</option>
        <option value="forever">Indefinidamente (hasta borrarlos)</option>
      </select></label>
      <button type="submit" class="quiet" id="sn-stats-retention-save" disabled>Guardar plazo</button>
    </form>
    <p class="sn-stats-small">Puedes reducir el plazo o borrar todos los datos en Mi cuenta → Mis datos y derechos. No se recuperan estadísticas que ya hayan caducado.</p>
  </details>
</dialog>
