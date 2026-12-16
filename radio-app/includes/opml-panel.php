<?php if (!$guest): ?>
<details class="account-details">
 <summary>Importar y exportar podcasts (OPML)</summary>
 <p>Guarda tus suscripciones o trasládalas desde otra aplicación compatible con OPML.</p>
 <form id="sn-opml-export" action="index.php?account=opml_export" method="post" class="account-form">
  <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
  <button type="submit" class="quiet">Exportar mis podcasts (.opml)</button>
 </form>
 <p class="field-note">Se exportan los RSS válidos y no suspendidos. El archivo contiene nombres y direcciones RSS, no tu historial, listas ni ajustes. Guárdalo de forma privada: algunas direcciones pueden incluir identificadores.</p>
 <form id="sn-opml-import" class="account-form">
  <label for="sn-opml-file">Archivo OPML (hasta 1 MiB)</label>
  <input id="sn-opml-file" type="file" accept=".opml,.xml,application/xml,text/xml,text/x-opml" required>
  <button type="submit" id="sn-opml-check" class="quiet" disabled>Analizar archivo</button>
  <p class="field-note">Se añadirán únicamente las suscripciones nuevas al final de tu colección. No se eliminará ni reordenará ninguna.</p>
  <p id="sn-opml-summary" hidden></p>
  <ul id="sn-opml-list" class="account-list"></ul>
  <button id="sn-opml-confirm" type="button" class="primary" hidden>Importar</button>
  <p id="sn-opml-status" role="status" aria-live="polite"></p>
 </form>
</details>
<?php endif; ?>
