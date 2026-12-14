<?php
$rpSite=rp_public_settings($accounts,$config);
$rpLocked=(getenv('RADIOAPP_SOURCE_URL') ?: ($config['source_url']??''))!=='';
?>
<details class="account-details" id="rp-settings"><summary>Privacidad y conexiones</summary>
<label class="sn-art-option"><input type="checkbox" id="sn-external-art"> Mostrar imágenes externas</label>
<p class="field-note">El navegador carga las carátulas directamente desde el editor. Puede seguir redirecciones y enviar cookies del proveedor según tus ajustes. Esos servidores reciben tu IP. Puedes desactivar las imágenes externas y conservar los gráficos locales. iVoox requiere permiso adicional.</p>
<p id="sn-art-status"  role="status"></p>
<p id="rp-status"  role="status" aria-live="polite"></p>
<button type="button" class="quiet" id="rp-review">Revisar iVoox</button>
<p class="field-note">La elección se conserva <?=$guest?'durante esta sesión de invitado':'en tu cuenta'?>. Puedes retirar el permiso en cualquier momento. iVoox solo se escucha con conexión. Puedes eliminar copias anteriores en Mis descargas.</p>
<p data-rp-request <?=$rpSite['contacto']?'':'hidden'?>><a id="rp-delete" href="mailto:<?=e($rpSite['contacto'])?>?subject=Solicitud%20de%20supresi%C3%B3n">Solicitar la eliminación de mis datos</a></p>
<p class="field-note" id="rp-rights">El responsable de esta instalación gestiona las solicitudes de acceso, rectificación y supresión. El enlace abre tu correo sin enviar el mensaje. No adjuntes contraseñas ni códigos.</p>
</details>
