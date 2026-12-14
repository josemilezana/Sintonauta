#!/usr/bin/env python3
"""Comprueba el árbol exacto de una distribución. Compatible con Python 3.6+."""
import hashlib
from pathlib import Path
import re
import sys

MANIFEST = 'DISTRIBUTION.sha256'
ROOT = Path(__file__).resolve().parents[1]
SECRET_PATTERNS = [
    rb'-----BEGIN (?:OPENSSH |RSA |EC |DSA |ENCRYPTED )?PRIVATE KEY-----',
    rb'(?:gh[pousr]_|github_pat_)[a-zA-Z0-9_]{20,}',
    rb'(?:AKIA|ASIA)[A-Z0-9]{16}',
    rb'https?://[^\s/:]+:[^\s/@]+@',
    rb'[?&](?:access_token|token|key|api_key|auth|secret|signature|X-Amz-Signature|password|rj-tok)=[^ &\n"<>]+',
    rb"""["'](?:smtp_password|api_key|password_hash|secret|password)["']\s*(?:=>|:)\s*["'][^"'\n]+["']""",
    rb'/(?:Users|home|var/www|workspace|private/var)/[^*/\s]+/',
    rb'\b[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}\b',
]
DENY = re.compile(r'(?i)(?:^|/)(?:config\.php|\.env[^/]*|\.git|\.DS_Store|__pycache__|node_modules|backups?|logs?|cache|private|radioapp-datos)(?:/|$)|(?:\.(?:sqlite\d*|db|sql|tar|gz|tgz|zip|log|bak|lock|key|pem|pfx|p12|pyc|part|old|orig)|~)$')
PATH = re.compile(r'[A-Za-z0-9_./-]+\Z')

def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as f:
        for chunk in iter(lambda: f.read(1024*1024), b''):
            h.update(chunk)
    return h.hexdigest()

def allowed(name):
    if not PATH.fullmatch(name) or name.startswith('/') or any(p in ('','..','.') for p in name.split('/')):
        raise ValueError('Ruta de distribución no válida.')
    if DENY.search(name) or ('datos-radio/' in name and name!='radio-app/datos-radio/.htaccess'):
        raise ValueError('Hay un archivo reservado o privado.')
    return name

def inventory(root):
    file = root/MANIFEST
    if file.is_symlink() or not file.is_file():
        raise ValueError('Falta el manifiesto original.')
    names = {}
    for line in file.read_text(encoding='ascii').splitlines():
        sha, name = line.split('  ',1)
        allowed(name)
        if name in names or name==MANIFEST or not re.fullmatch('[a-f0-9]{64}',sha):
            raise ValueError('Manifiesto no válido.')
        names[name]=sha
    if not {'radio-app/index.php','tools/auditar.py','radio-app/config.example.php',
            'radio-app/datos-radio/.htaccess','radio-app/includes/.htaccess','radio-app/.htaccess'} <= set(names):
        raise ValueError('Distribución incompleta.')
    names[MANIFEST]=digest(file)
    return names

def check_content(name, data):
    if data.startswith(b'SQLite format 3\0') or data.startswith(b'PK\x03\x04'):
        raise ValueError('Base de datos o contenedor inesperado.')
    if name.endswith(('.png','.jpg')):
        return
    if b'\0' in data:
        raise ValueError('Binario no autorizado.')
    # En Home, la comparación estricta de dos variables no es una clave de URL.
    # Solo se normaliza esta expresión conocida para el análisis de contenido;
    # la huella y el archivo distribuido siguen comprobándose byte a byte.
    if name == 'radio-app/assets/home.js':
        data = data.replace(b'&&' + b'key===newsKey', b'&& key===newsKey')
    for pattern in SECRET_PATTERNS:
        # El proveedor incluye el correo de los autores en su cabecera legal.
        if pattern==SECRET_PATTERNS[-1] and '/vendor/phpmailer/' in name:
            continue
        if re.search(pattern,data,re.I):
            raise ValueError('Revisar contenido sensible en '+name)
    if name=='radio-app/config.example.php' and re.search(rb"""['"]app_public_url['"]\s*=>\s*['"]https?://""",data):
        raise ValueError('URL personal en la plantilla.')

def audit(root=ROOT, public=True):
    names=inventory(root)
    expected_dirs={p.as_posix() for name in names for p in Path(name).parents}
    def walk(directory):
        for path in directory.iterdir():
            if path.is_symlink():
                raise ValueError('Enlace simbólico rechazado.')
            if path==root/'.git' and path.is_dir():
                continue
            name=path.relative_to(root).as_posix()
            if path.is_dir() and name in expected_dirs:
                walk(path)
            elif name not in names or not path.is_file():
                raise ValueError('Hay archivos o carpetas ajenos a la distribución.')
    walk(root)
    for name,sha in names.items():
        path=root/name
        if not path.is_file() or digest(path)!=sha:
            raise ValueError('Falta un archivo o ha cambiado su huella: '+name)
        if public:
            if name.startswith(('radio-app/assets/logos/','radio-app/assets/podcasts/','local/')) and name not in {'radio-app/assets/logos/.htaccess','radio-app/assets/podcasts/.htaccess'}:
                raise ValueError('Recursos de distribución local en la copia pública.')
            check_content(name,path.read_bytes())
    if public and (root/'radio-app/includes/podcast-directory.json').read_text().strip()!='{}':
        raise ValueError('El directorio editorial pertenece a la edición local.')
    if public:
        legal={'LICENSE','README.md','NOTICE.md','THIRD_PARTY_LICENSES.md','DISCLAIMER.md',
               'PRIVACY.md','CONTENT_POLICY.md','TAKEDOWN.md','radio-app/avisos.html',
               'SECURITY.md','docs/SECURITY.md','docs/CONNECTIONS.md','CONTRIBUTING.md',
               'radio-app/assets/podcast-source.js','tools/dependencias.py','.github/ISSUE_TEMPLATE/contact.yml'}
        if not legal <= set(names): raise ValueError('Faltan avisos de distribución.')
        if {'radio-app/includes/'+n for n in ('directorio-es.json',)} & set(names):
            raise ValueError('Se han encontrado archivos reservados a otra edición.')
        app=root/'radio-app'
        if ((app/'includes/podcast-fijos.json').read_text().strip()!='{}'
                or not (app/'stations.php').read_text().strip().endswith('return [];')
                or 'array_keys(json_decode(file_get_contents(__DIR__' not in (app/'includes/accounts.php').read_text()):
            raise ValueError('La colección inicial debe estar vacía.')
        if 'http_response_code(410)' not in (app/'includes/podcast-download.php').read_text() or 'download_audio' in (app/'assets/downloads.js').read_text():
            raise ValueError('La descarga debe realizarse desde el navegador.')
        for name in names:
            if name.lower().endswith(('.mp3','.m4a','.aac','.ogg','.opus','.mp4','.wav','.webm','.m3u8','.m3u','.jpg','.jpeg','.webp')):
                raise ValueError('Contenido editorial o audiovisual en el árbol.')
    return names

if __name__=='__main__':
    try:
        files=audit()
        print('Distribución limpia. Archivos comprobados:',len(files))
    except (OSError,ValueError) as error:
        sys.exit('Auditoría detenida. '+str(error))
