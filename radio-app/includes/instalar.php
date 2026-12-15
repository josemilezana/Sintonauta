<section class="install-options" id="install-options" aria-label="Instalar Sintonauta">
    <?php require __DIR__.'/home-install.php'; ?>
    <div class="install-actions sn-install-actions">
        <a id="open-install" class="install-choice" href="instalar.php">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="13" height="20" rx="3"/><path d="M9 19h3M16 7h6m-3-3v6"/></svg>
            <span class="install-copy"><strong>Instalar web</strong><small>Acceso directo desde cualquier dispositivo</small></span>
        </a>
        <button type="button" class="install-choice sn-apk-choice" id="sn-login-apk" <?=$snApkAvailable?'':'disabled'?>>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
            <span class="install-copy"><strong>Descargar APK</strong><small><?=$snApkAvailable?'Android '.$snApkInfo['version'].' · inicia sesión para descargar':'Android · no disponible en esta instalación'?></small></span>
        </button>
    </div>
    <p id="sn-apk-feedback" role="status" aria-live="polite"></p>
    
</section>
<dialog id="install-dialog" aria-labelledby="install-title">
  <button type="button" class="exit-icon install-close" aria-label="Cerrar instrucciones" title="Cerrar instrucciones" autofocus><?=$exitIcon?></button>
  <?php require __DIR__.'/guia-instalacion.php'; ?>
</dialog>
