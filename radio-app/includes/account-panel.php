<section id="account-panel" aria-labelledby="account-title" data-csrf="<?=e($_SESSION['csrf'])?>"<?=$section==='account' ? '' : ' hidden'?>>
<div class="account-heading"><div><h1 id="account-title">Mi cuenta</h1><p id="account-identity"><?=e($guest ? 'Sesión de invitado' : $user['name'].' · '.$user['email'])?></p></div><form id="logout-form" action="./" method="post">
  <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>">
  <input type="hidden" name="action" value="logout">
  <input type="hidden" name="nav_section" value="">
  <input type="hidden" name="nav_updated" value="">
  <button type="submit" class="exit-icon" title="Cerrar sesión" aria-label="Cerrar sesión"><?=$exitIcon?></button>
</form></div>
<div class="account-body">
<p id="account-feedback" role="status" aria-live="polite"></p>
<section class="account-section presence-panel" aria-labelledby="presence-title">
<h3 id="presence-title">Usuarios activos</h3><p id="presence-count" aria-live="polite">Consultando…</p>
<p class="field-note">Cuenta la actividad de los últimos 5 minutos. Varias pestañas de una misma sesión ocupan una plaza.</p>
<?php if($user['role']==='admin'): ?><form id="capacity-form"><label for="capacity">Aforo máximo</label> <input id="capacity" type="number" min="1" step="1" required> <button class="quiet">Guardar límite</button></form><?php endif; ?>
<p id="presence-feedback" role="status"></p></section>
<p class="account-lead"><?=$guest ? 'Tus emisoras, podcasts, listas, favoritos y descargas están disponibles durante esta sesión. Se borran al salir.' : 'Tus emisoras y su orden se guardan en tu cuenta y estarán disponibles en tus otros dispositivos.'?></p>
<?php if($user['role']==='admin'): ?>
<section class="account-section"><span class="gate-badge">ADMINISTRACIÓN</span><h3>Invitar a Sintonauta</h3><p>Cada enlace admite una cuenta y caduca en siete días. El invitado confirmará su correo con un código.</p>
<p id="mail-needed" class="access-notice" hidden>Configura el envío de correo más abajo para poder verificar las altas.</p>
<?php if($local): ?><p class="field-note">Estás probando en local. Los enlaces pertenecen a esta instalación local. Para invitar a otras personas, créalos desde la web publicada.</p><?php endif; ?>
<form id="invite-form" class="account-form"><label for="invite-mode">Enviar la invitación por</label><select id="invite-mode" name="mode"><option value="whatsapp">WhatsApp o enlace</option><option value="email">Correo electrónico</option></select><div id="invite-email-field" hidden><label for="invite-email">Correo de la persona invitada</label><input id="invite-email" name="email" type="email" maxlength="254" autocomplete="off"></div><button type="submit" class="primary" id="invite-submit">Crear invitación <span aria-hidden="true">＋</span></button></form>
<div id="invite-result" class="invite-result" hidden><label for="invite-link">Enlace de invitación</label><input type="url" id="invite-link" readonly><div class="account-actions"><button type="button" class="quiet" id="invite-copy">Copiar enlace</button><a id="invite-whatsapp" class="quiet" target="_blank" rel="noopener noreferrer">Abrir WhatsApp ↗</a></div><p class="field-note" id="invite-delivery"></p></div>
<details class="account-details"><summary>Invitaciones recientes</summary><ul id="account-invites" class="account-list"></ul></details>
</section>
<details class="account-details" id="mail-details"><summary>Envío de correo</summary><p>Configúralo una vez. Se usará para las invitaciones, los códigos de alta y la recuperación de contraseñas.</p>
<form id="mail-form" class="account-form"><label for="mail-host">Servidor SMTP</label><input id="mail-host" name="host" placeholder="Servidor de tu proveedor" required maxlength="253" autocomplete="off"><div class="account-columns"><div><label for="mail-port">Puerto</label><input id="mail-port" name="port" type="number" min="1" max="65535" value="465" required></div><div><label for="mail-security">Cifrado</label><select id="mail-security" name="security"><option value="ssl">SSL / TLS</option><option value="tls">STARTTLS</option></select></div></div><label for="mail-user">Usuario del correo</label><input id="mail-user" name="username" required maxlength="254" autocomplete="off"><label for="mail-password">Contraseña del correo</label><input id="mail-password" name="smtp_password" type="password" autocomplete="new-password"><p class="field-note" id="mail-password-hint">Después de guardarla, déjala vacía para conservarla.</p><label for="mail-from">Dirección remitente</label><input id="mail-from" name="from" type="email" required maxlength="254"><button type="submit" class="primary">Guardar correo</button><label>Contraseña actual de Sintonauta<input type="password" name="confirm_password" autocomplete="current-password" required></label></form><button type="button" id="mail-test" class="quiet">Enviarme un correo de prueba</button>
</details>
<details class="account-details"><summary>Personas con acceso</summary><label class="account-form">Contraseña actual para cambiar accesos<input name="manage_password" id="sn-manage" type="password" autocomplete="current-password"></label><ul id="account-users" class="account-list"></ul></details>
<?php endif; ?>
<?php if (!$guest): ?><details class="account-details"><summary>Cambiar mi contraseña</summary><form id="password-form" class="account-form"><label for="account-current">Contraseña actual</label><input id="account-current" name="current" type="password" autocomplete="current-password" required><label for="account-password">Nueva contraseña</label><input id="account-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><label for="account-confirm">Repite la nueva contraseña</label><input id="account-confirm" name="confirm" type="password" autocomplete="new-password" minlength="12" maxlength="72" required><p class="field-note">Usa una frase de al menos 12 caracteres. Se cerrarán tus otras sesiones.</p><button class="primary" type="submit">Guardar contraseña</button></form></details>
<?php endif; ?>
<?php require __DIR__.'/opml-panel.php'; ?>
<?php require __DIR__.'/preferencias.php'; require __DIR__.'/derechos.php'; ?>
<?php require __DIR__.'/creditos.php'; ?>

</div></section>
