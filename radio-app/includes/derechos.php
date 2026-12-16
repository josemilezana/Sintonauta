<?php
$cfg=($accounts['legal']??[])+$rpSite;
$pwd=static function(string $label,string $extra=''){ ?>
<label>Contraseña actual<input type="password" name="confirm_password" autocomplete="current-password" required></label>
<button class="quiet" type="submit" <?=$extra?>><?=e($label)?></button><output role="status"></output>
<?php };
?>
<?php if(($user['terms']['version']??'')!==SN_TERMS): ?>
<form class="account-form sn-note" data-sn="accept"><strong>Han cambiado las condiciones de uso</strong>
<p>Desde la versión 1.0.1 el acceso es personal y se limitan las descargas a fuentes verificadas. Puedes consultar tus datos y solicitar la baja antes de decidir.</p>
<button type="button" class="sn-link" data-legal="3">Leer condiciones de uso</button>
<input type="hidden" name="terms" value="<?=SN_TERMS?>"><button class="quiet">Aceptar las condiciones 1.0.1</button><output role="status"></output></form>
<?php endif; ?>
<details class="account-details sn-tools"><summary>Mis datos y derechos</summary>
<p><?=e($user['name'])?> · <?=e($user['email'])?> · Cuenta creada el <?=gmdate('d/m/Y',$user['created'])?></p>
<p>Consulta los datos de tu perfil y tu colección. El fichero incluye tus intereses y enlaces guardados. Consérvalo en un lugar privado.</p>
<form data-sn="export" class="account-form"><?php $pwd('Consultar y exportar mis datos'); ?></form>
<div id="sn-export" hidden><textarea readonly aria-label="Mis datos en JSON" rows="8"></textarea><button type="button" class="quiet" id="sn-download">Guardar JSON</button> <button type="button" class="quiet" id="sn-hide">Ocultar datos</button></div>
<details><summary>Rectificar nombre o correo</summary>
<form data-sn="name" class="account-form"><label>Nombre<input name="name" required maxlength="80" value="<?=e($user['name'])?>"></label><?php $pwd('Guardar nombre'); ?></form>
<form data-sn="mail" class="account-form"><label>Nuevo correo<input name="email" type="email" required></label><?php $pwd('Enviar código al nuevo correo'); ?></form>
<form data-sn="verify" class="account-form"><label>Código del nuevo correo<input name="code" inputmode="numeric" pattern="[0-9]{6}" required></label><?php $pwd('Confirmar el cambio y cerrar sesiones'); ?></form></details>
<details><summary>Borrar historial de escucha</summary><p>Se borrarán el historial y todas las estadísticas de Inicio (también los totales históricos), el último punto del servidor, las marcas de novedades y el progreso de episodios en este dispositivo. Los otros equipos se actualizarán al entrar con red. Se mantienen los favoritos, las listas y las descargas.</p>
<form class="account-form" data-sn="history" data-confirm="¿Borrar ahora el historial y detener la reproducción?"><?php $pwd('Borrar historial'); ?></form></details>
<details><summary>Borrar los datos de este dispositivo</summary>
<p>Se eliminarán las descargas, el progreso y las preferencias locales de esta cuenta en este navegador. Se cerrará la sesión. La cuenta y la colección del servidor se conservarán.</p>
<form data-sn="local" data-confirm="Se eliminarán también los episodios descargados por esta cuenta en este dispositivo. ¿Continuar?" class="account-form"><?php $pwd('Borrar datos locales y salir'); ?></form></details>
<details><summary>Solicitar la eliminación de mi cuenta</summary>
<?php if($user['role']==='admin'): ?><p>Esta es la cuenta responsable de la instalación. Para cerrarla, atiende las solicitudes pendientes y sigue el procedimiento de cierre de la guía de administración.</p>
<?php else: ?><p>La administración revisará la solicitud y confirmará la baja. Se eliminarán el perfil, la colección y las sesiones activas. Las copias locales deben borrarse en cada equipo. Las copias de seguridad quedan sujetas a la rotación indicada en Privacidad.</p>
<?php if(isset($user['deletion_requested'])): ?><p>Solicitud registrada el <?=gmdate('d/m/Y',$user['deletion_requested'])?>.</p><form class="account-form" data-sn="cancel"><?php $pwd('Retirar solicitud'); ?></form>
<?php else: ?><form class="account-form" data-sn="delete" data-confirm="¿Enviar una solicitud de supresión definitiva a la administración?"><?php $pwd('Solicitar la baja definitiva'); ?></form><?php endif; endif; ?></details>
<button class="sn-link" type="button" data-legal="8">Contactar con el responsable</button></details>
<details class="account-details sn-tools"><summary>Dispositivos y sesiones</summary>
<p>Las fechas son aproximadas y se muestran en UTC. Las sesiones antiguas sin acceso recordado aparecerán al conectarse de nuevo.</p>
<?php foreach(sn_sessions($accounts,$user) as $ss): ?>
<p><b><?=e($ss['nombre'])?></b><?=$ss['actual']?' · Este dispositivo':''?><?=$ss['recordado']?' · Recordado':''?><br><?=($ss['ultima']?'Actividad '.gmdate('d/m/Y H:i',$ss['ultima']).' · ':'')?>Vence el <?=gmdate('d/m/Y H:i',$ss['vence'])?></p>
<?php if(!$ss['actual']): ?><form class="account-form" data-sn="revoke"><input type="hidden" name="sid" value="<?=e($ss['id'])?>"><?php $pwd('Cerrar esta otra sesión'); ?></form><?php endif; endforeach; ?>
<form class="account-form" data-sn="logout" data-confirm="¿Cerrar todas tus sesiones, incluida la actual?"><?php $pwd('Cerrar todas las sesiones'); ?></form></details>
<?php $apkFile=__DIR__.'/android/info.json';$apk=is_file($apkFile)?json_decode(file_get_contents($apkFile),true):[];
if(($apk['version']??'')==='1.0.1'): ?>
<details class="account-details sn-tools"><summary>Instalar en Android</summary><p>Versión 1.0.1 · Android 7 o posterior. Se conectará a <?=e($apk['host'])?>, incluso si estás en MAMP. Descárgala desde un navegador con sesión iniciada.</p>
<a href="android.php" download>Descargar APK</a> · <a href="android.php?fuentes=1" download>Fuentes</a><p>SHA-256 · <?=e($apk['sha256'])?></p></details><?php endif; ?>
<?php if($user['role']==='admin'): ?>
<details class="account-details sn-tools"><summary>Administración legal</summary>
<p>Estos campos serán visibles en el acceso. No escribas contraseñas ni datos privados innecesarios. Indica únicamente datos contrastados. Usa un correo dedicado y completa los plazos del alojamiento antes de invitar.</p>
<form data-sn="site" class="account-form">
<?php foreach(['responsable'=>'Responsable','contacto'=>'Correo de contacto','ip_contact'=>'Correo de propiedad intelectual','country'=>'País','url'=>'URL HTTPS de esta instalación','hosting'=>'Proveedor de alojamiento','processors'=>'Encargados, ubicaciones y garantías de transferencias','logs'=>'Conservación de registros','backups'=>'Conservación de copias de seguridad','address'=>'Dirección pública si procede','extra'=>'Datos adicionales legalmente exigibles','politica'=>'Política adicional en HTTPS','source_url'=>'Enlace complementario al código en HTTPS'] as $k=>$label): ?>
<label><?=$label?><input name="<?=$k?>" type="<?=in_array($k,['contacto','ip_contact'])?'email':'text'?>" value="<?=e($cfg[$k]??'')?>" <?=in_array($k,['responsable','contacto'])?'required':''?>></label><?php endforeach; ?>
<?php foreach(['expires'=>['Invitaciones nuevas tras caducar',7],'cache'=>['Cachés temporales nuevas',7],'evidence'=>['Historial de elecciones',180]] as $k=>[$label,$n]): ?>
<label><?=$label?> · días<input name="<?=$k?>" type="number" min="1" max="365" required value="<?=sn_days($accounts,$k,$n)?>"></label><?php endforeach; ?>
<?php $pwd('Guardar información pública'); ?></form></details>
<details class="account-details sn-tools"><summary>Contenidos y permisos</summary>
<p>Una regla por línea. Para suspender usa <code>emisora|id</code>, <code>proveedor|ivoox</code>, <code>podcast|id</code>, <code>episodio|id</code>, <code>feed|URL</code>, <code>imagen|URL</code> o <code>dominio|ejemplo.org</code>. Para abrir la página de una emisora usa <code>solo-web|id</code>.</p>
<p>Las descargas están desactivadas salvo autorización documentada para todo el host exacto. Usa <code>descarga|audio.ejemplo.org|referencia</code>. Para ocultar un gráfico local usa <code>imagen|radio-ser</code> o <code>imagen|pod-milenio-3</code>. Las imágenes externas del catálogo y RSS admiten bloqueo por URL o dominio. Las referencias de tipo arte se conservan como anotaciones históricas. La denegación <code>sin-descarga|ejemplo.org</code> prevalece, incluidos subdominios. Las descargas de iVoox siguen excluidas. No autorices redes compartidas con contenidos sin verificar.</p>
<p>El tipo y el valor son visibles a las cuentas de la instalación. No incluyas datos de reclamantes ni parámetros privados. Guarda los justificantes aparte. Para levantar una medida elimina su línea y guarda.</p>
<form class="account-form" data-sn="rules"><input type="hidden" name="revision" value="<?=$snPolicy['changed']?>"><label>Reglas vigentes<textarea rows="6" name="rules" spellcheck="false"><?=e(implode("\n",array_map(static fn($r)=>rtrim(implode('|',$r),'|'),$snPolicy['rules'])))?></textarea></label><?php $pwd('Guardar reglas'); ?></form></details>
<?php foreach($accounts['users'] as $target)if(isset($target['deletion_requested'])): ?>
<details class="account-details sn-tools"><summary>Solicitud de baja · <?=e($target['name'])?></summary>
<p><?=e($target['email'])?> · <?=gmdate('d/m/Y',$target['deletion_requested'])?> · Referencia <?=e($target['id'])?>. Comprueba identidad, obligaciones de bloqueo y registro de restauración antes de proceder. Avisa de la resolución por el canal acordado.</p>
<form class="account-form" data-sn="remove" data-confirm="¿Suprimir de forma irreversible la cuenta solicitante, su colección y sus sesiones?"><input type="hidden" name="uid" value="<?=e($target['id'])?>"><input type="hidden" name="when" value="<?=$target['deletion_requested']?>"><?php $pwd('Ejecutar la supresión definitiva'); ?></form></details>
<?php endif; endif; ?>
