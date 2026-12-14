<section class="install-options" id="install-options" aria-label="Instalar Sintonauta">
    <div class="install-actions">
        <a id="open-install" class="install-choice" href="instalar.php">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="2" width="13" height="20" rx="3"/><path d="M9 19h3M16 7h6m-3-3v6" /></svg>
            <span>Instalar web</span>
        </a>
        
    </div>
    
</section>
<dialog id="install-dialog" aria-labelledby="install-title">
  <button type="button" class="exit-icon install-close" aria-label="Cerrar instrucciones" title="Cerrar instrucciones" autofocus><?=$exitIcon?></button>
  <?php require __DIR__.'/guia-instalacion.php'; ?>
</dialog>
