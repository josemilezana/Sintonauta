<?php // Rendered only through index.php, after auth.php.
$old = static fn(string $key): string => e(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
$csrf = '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';
$newPassword = static function (): void { ?>
<label for="password">Contraseña <small>Una frase de al menos 12 caracteres</small></label><div class="password-input"><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72"><button type="button" class="password-visibility" aria-label="Mostrar contraseña" aria-pressed="false">Ver</button></div>
<label for="confirm">Repite la contraseña</label><input id="confirm" name="confirm" type="password" autocomplete="new-password" required minlength="12" maxlength="72">
<?php }; ?>
<main class="gate<?=$page==='login'?' entrance':''?>">
<?php if($auth && in_array($page,['signup','verify'],true)): ?>
<form method="post" class="login"><h2>Has recibido una invitación</h2><p>Estás dentro como <?=e($user['name'])?>. Cierra esta sesión para crear la cuenta invitada.</p><?=$csrf?><input type="hidden" name="continue_invite" value="1"><button class="primary" name="action" value="logout">Continuar con la invitación</button><a href="./">Volver a mi dial</a></form>
<?php elseif($page==='full'): ?><section class="login"><h2>Acceso a Sintonauta</h2><p class="error" role="alert"><?=e($error)?></p><a class="quiet" href="./">Volver a intentar</a><form method="post" action="./"><?=$csrf?><button class="exit-icon" name="action" value="logout" aria-label="Cerrar sesión" title="Cerrar sesión"><?=$exitIcon?></button></form></section>
<?php elseif($page==='invalid'): ?><section class="login"><h2>Este enlace no está disponible</h2><p class="error" role="alert"><?=e($error)?></p><a href="./">Volver al acceso</a></section>
<?php elseif($page==='initialize' && !$local && empty($config['password_hash'])): ?><section class="login"><h2>Configura Sintonauta</h2><p>Crea la primera cuenta desde localhost o configura el acceso inicial en el servidor. Esta instalación todavía no tiene un acceso configurado.</p></section>
<?php else: ?>
<form method="post" class="login" id="access-form">
<?=$csrf?>
<input type="hidden" name="action" value="<?=e($page)?>">
<?php if($page==='initialize'): ?>
<span class="gate-badge">BIENVENIDO A TU NUEVA CUENTA</span><h2>Crea tu cuenta de Sintonauta</h2>
<p class="gate-intro">Tu nombre y correo identificarán tu cuenta administradora. Conservarás tus emisoras y su orden.</p>
<label for="name">Tu nombre</label><input id="name" name="name" autocomplete="name" maxlength="80" required value="<?=$old('name')?>">
<label for="email">Tu correo</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?=$old('email')?>">
<?php if(!empty($config['password_hash'])): ?><label for="password">Contraseña actual de Sintonauta</label><div class="password-input"><input id="password" name="password" type="password" autocomplete="current-password" required><button type="button" class="password-visibility" aria-label="Mostrar contraseña" aria-pressed="false">Ver</button></div><p class="field-note">Seguirás entrando con esta contraseña y tu correo.</p><?php else: $newPassword(); endif; ?>
<?php elseif($page==='login'): ?>
<div class="welcome"><svg viewBox="0 0 216 50" width="170" height="40" fill="none" stroke-linecap="round" stroke-width="2.6" aria-hidden="true"><path stroke="#88d6bc" d="M3 23.5v3M8 22v6M13 20.5v9M18 22v6M23 20v10M28 17v16M33 20v10M38 21.5v7M43 18.5v13M48 14v22M53 9v32M58 12.5v25M63 17.5v15"/><path stroke="#dfeeac" d="M68 21v8M73 19v12M78 17v16M83 20.5v9M88 22v6M93 20v10M98 14.5v21M103 10v30M108 3v44M113 7.5v35M118 14v22M123 17v16M128 13.5v23M133 10v30M138 15.5v19"/><path stroke="#ffb57d" d="M143 20v10M148 22v6M153 20v10M158 17v16M163 13.5v23M168 10.5v29M173 16.5v17M178 19.5v11M183 22v6M188 19v12M193 16v18M198 20v10M203 22v6M208 21v8M213 23v4"/></svg><h1>Radio y podcasts</h1><p>Escucha en directo o retoma tus episodios.</p></div>
<label for="email">Correo electrónico</label><input id="email" name="email" type="email" autocomplete="username" autocapitalize="none" spellcheck="false" required maxlength="254" value="<?=$old('email')?>">
<label for="password">Contraseña</label><div class="password-input"><input id="password" name="password" type="password" autocomplete="current-password" required><button type="button" class="password-visibility" aria-label="Mostrar contraseña" aria-pressed="false"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.7-7 10-7 10 7 10 7-3.7 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/><path class="eye-line" d="M3 3l18 18"/></svg></button></div>
<?php elseif($page==='signup'): ?>
<span class="gate-badge">TIENES UNA INVITACIÓN</span><h2>Crea tu cuenta</h2><p class="gate-intro">Guarda tus emisoras y podcasts. Te enviaremos un código para verificar tu correo.</p>
<label for="name">Tu nombre</label><input id="name" name="name" autocomplete="name" maxlength="80" required value="<?=$old('name')?>">
<label for="email">Correo electrónico</label><input id="email" name="email" type="email" autocomplete="email" required maxlength="254" value="<?=$invitation['email']!==null ? e($invitation['email']) : $old('email')?>" <?=$invitation['email']!==null ? 'readonly' : ''?>>
<?php $newPassword(); ?>
<?php elseif($page==='verify'): ?>
<h2>Comprueba tu correo</h2><p class="gate-intro">Introduce el código que hemos enviado a <strong><?=e($pending['email'])?></strong>. Caduca a los diez minutos.</p>
<label for="code">Código de seis cifras</label><input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required class="verification-code">
<?php elseif($page==='forgot'): ?>
<h2>Recupera tu acceso</h2><p class="gate-intro">Te enviaremos un enlace para elegir una contraseña nueva.</p>
<label for="email">Correo electrónico</label><input id="email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?=$old('email')?>">
<?php elseif($page==='reset'): ?>
<h2>Tu nueva contraseña</h2><p class="gate-intro">Al cambiarla se cerrarán las demás sesiones de tu cuenta.</p><?php $newPassword(); ?>
<?php endif; ?>
<?php if(in_array($page,['login','initialize','verify'],true)): ?>
<label class="stay-signed"><input type="checkbox" name="remember" value="1" <?=(($_POST['remember'] ?? '')==='1')?'checked':''?>>Mantener la sesión iniciada · 90 días renovables</label>
<?php endif; ?>
<?php if($error): ?><p class="error" role="alert"><?=e($error)?></p><?php endif; ?>
<?php if($notice): ?><p class="access-notice" role="status"><?=e($notice)?></p><?php endif; ?>
<?php if(in_array($page,['initialize','signup'],true)): ?>
<label class="stay-signed"><input type="checkbox" required name="terms" value="<?=SN_TERMS?>">Acepto las condiciones de uso</label>
<p class="field-note"><button type="button" class="sn-link" data-legal="3">Leer condiciones</button> · <button type="button" class="sn-link" data-legal="1">Privacidad</button></p>
<p class="field-note"><?=e($accounts['site_privacy']['responsable']??'Administración de la instalación')?> gestiona tu cuenta y tu colección para prestar el servicio. Sin publicidad propia. Puedes consultar y corregir tus datos en Mi cuenta.</p>
<?php endif; ?>
<button class="primary" type="submit"><?=match($page){'initialize'=>'Crear mi cuenta','signup'=>'Enviar código','verify'=>'Verificar y entrar','forgot'=>'Enviar enlace','reset'=>'Guardar contraseña',default=>'Entrar'}?><span aria-hidden="true">→</span></button>
<?php if($page==='login'): ?><div class="login-links"><a class="gate-link" href="?forgot">¿Olvidaste la contraseña?</a></div><?php elseif($page!=='initialize'): ?><a class="gate-link" href="./">Volver al acceso</a><?php endif; ?>
</form>

<?php if($page==='verify'): ?><form method="post" class="resend-form"><?=$csrf?><button class="quiet" name="action" value="resend">Enviar otro código</button><a href="?signup">Corregir mis datos</a><p class="field-note">Puedes pedir otro código pasado un minuto. Revisa también el correo no deseado.</p></form><?php endif; ?>
<?php if ($page==='login') require __DIR__.'/instalar.php'; ?>
<?php endif; ?></main>
<script src="assets/access.js?v=1.0.4" defer></script>
