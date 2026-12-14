<dialog id="rp-ivoox" class="rp-prompt" aria-labelledby="rp-title" aria-describedby="rp-reason" data-notice="<?=e($rpNotice)?>" data-choice="<?=e($rpChoice)?>">
<div class="rp-prompt-body">
<button type="button" id="rp-cancel" class="exit-icon rp-cancel" aria-label="Cerrar sin cambiar" title="Cerrar sin cambiar"><?=$exitIcon?></button>
<span class="gate-badge">PRIVACIDAD · IVOOX</span>
<h2 id="rp-title">¿Permitir la conexión con iVoox?</h2>
<p id="rp-reason">Al consultar imágenes externas o escuchar un episodio, iVoox puede recibir tu dirección IP y datos técnicos del reproductor. Al mostrar las imágenes, el navegador puede seguir redirecciones y enviar cookies del proveedor según tus ajustes. Al consultar episodios y novedades recibe peticiones de nuestro servidor. Los audios pueden incluir publicidad. La escucha de iVoox requiere conexión.</p>
<p>Si lo permites, Sintonauta podrá consultar novedades y episodios de iVoox. Si lo rechazas, podrás seguir usando el buscador y las demás fuentes.</p>
<p><a href="https://legal.ivoox.com/" target="_blank" rel="noopener noreferrer">Condiciones y privacidad de iVoox ↗</a></p>
<p data-rp-identity <?=$rpSite['responsable']?'':'hidden'?>>Responsable · <span data-rp-owner><?=e($rpSite['responsable'])?></span> · <a data-rp-email href="mailto:<?=e($rpSite['contacto'])?>"><?=e($rpSite['contacto'])?></a></p>
<a data-rp-policy <?=$rpSite['politica']?'':'hidden'?> href="<?=e($rpSite['politica'])?>" target="_blank" rel="noopener noreferrer">Privacidad de esta instalación</a>
<p class="field-note">Puedes cambiar tu elección en Mi cuenta → Privacidad y conexiones. <?=$guest?'Se olvidará al salir.':'Se guardará en tu cuenta con la fecha y la versión del aviso.'?></p>
<p id="rp-error" role="alert"></p>
<div class="rp-choices"><button type="button" class="quiet" id="rp-no" autofocus>Rechazar</button><button type="button" class="quiet" id="rp-yes">Permitir</button></div>

</div></dialog>
