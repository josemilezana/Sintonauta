<section id="home-panel" aria-label="Inicio"<?=$section==='home'?'':' hidden'?>>
  <div class="sn-home-heading">
    <h1 class="sn-home-brand"><img src="assets/icon.svg?v=1.0.4" width="31" height="31" alt=""><span>Sintonauta</span><small class="sn-home-version">v1.3.1</small></h1>
    <div class="sn-home-header-actions"><button type="button" class="sn-home-customize" id="home-customize" title="Personalizar Inicio" aria-label="Personalizar Inicio"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/><circle cx="9" cy="7" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="9" cy="17" r="2"/></svg></button><button type="button" class="sn-home-customize sn-home-logout" id="home-logout" title="Cerrar sesión" aria-label="Cerrar sesión"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H5.75A1.75 1.75 0 0 0 4 5.75v12.5C4 19.22 4.78 20 5.75 20H10M9 12h11m-4.5-4.5L20 12l-4.5 4.5"/></svg></button></div>
  </div>
  <?php require __DIR__.'/home-install.php'; if($snApkAvailable): ?>
  <div id="sn-apk-ready" hidden><span>Tu descarga de Android v<?=e($snApkInfo['version'])?> está disponible.</span><a href="android.php" download>Descargar APK</a><button type="button" id="sn-apk-dismiss" aria-label="Cerrar aviso">×</button></div>
  <?php endif; ?>
  <div id="home-modules"></div>
  <button type="button" class="sn-home-top" id="home-top" hidden aria-label="Volver arriba" title="Volver arriba"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5m-6 6 6-6 6 6"/></svg></button>
  <p id="home-status" role="status" aria-live="polite"></p>
  <dialog id="home-settings" aria-labelledby="home-settings-title">
    <h2 id="home-settings-title">Personalizar Inicio</h2>
    <p>Ordena y muestra únicamente los módulos que quieras.</p>
    <div id="home-order"></div>
    <label class="sn-home-consent"><input type="checkbox" id="home-tracking"> Guardar historial y estadísticas de escucha (voluntario).</label>
    <p class="sn-home-muted">Se conservan los últimos 30 días (hasta 50 elementos recientes), incluidos los estados automáticos de episodios. Los estados marcados manualmente se guardan hasta que los borres o cambies. Puedes ampliar voluntariamente solo la conservación de los totales diarios desde Mis estadísticas (1 año o indefinidamente); el detalle sigue limitado a 30 días. Se depuran con la actividad del servicio. El tiempo es aproximado. Desactivar el registro no borra lo anterior. Puedes borrarlo desde Mi cuenta. No se envían a servicios de analítica.</p>
    <p id="home-settings-status" role="status"></p>
    <div class="sn-home-actions">
      <button type="button" id="home-reset" title="Restablecer orden y módulos" aria-label="Restablecer orden y módulos"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11a9 9 0 1 1 2.5 7M3 4v7h7"/></svg><span>Restablecer</span></button>
      <button type="button" id="home-cancel" title="Cancelar cambios" aria-label="Cancelar cambios"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg><span>Cancelar</span></button>
      <button type="button" id="home-save" title="Guardar cambios" aria-label="Guardar cambios"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg><span>Guardar</span></button>
    </div>
  </dialog>
</section>
<script type="application/json" id="home-data"><?=json_encode(sn_home_data($user),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE)?></script>

