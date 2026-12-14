<?php
// Copia este ejemplo fuera del repositorio y define RADIOAPP_CONFIG en el servidor.
// También se reconoce el config.php local de instalaciones anteriores.
// En localhost por HTTP se calcula la URL local, incluido el puerto y la subcarpeta.
return [
    'source_url' => '', // URL HTTPS de la fuente exacta accesible para quienes usen esta instalación.
    'app_public_url' => '', // URL HTTPS canónica completa para enlaces externos.
    // 'data_dir' => '/ruta/privada/cuentas', // Directorio existente fuera de la raíz web.
    // 'podcast_index_db' => '/ruta/privada/podcastindex.v2.sqlite',
    // 'password_hash' => '', // Solo para inicialización remota o migración del acceso compartido.
];
