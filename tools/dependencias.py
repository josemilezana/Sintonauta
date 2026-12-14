#!/usr/bin/env python3
"""Cotejo local de dependencias incluidas. La consulta opcional solo lee etiquetas en GitHub."""
import argparse
import hashlib
import os
from pathlib import Path
import re
import subprocess
import sys

ROOT=Path(__file__).resolve().parents[1]
VERSIONS=[('PHPMailer/PHPMailer','7.5.0'),('video-dev/hls.js','1.6.13')]
HASHES={
    "radio-app/assets/vendor/mark-github-24.svg": "bce494189797623c34e39a41c2c38a132bdca23ce4e6ac06b70116ed7e91ce26",
    "radio-app/assets/podcast-filter-icons.svg": "5221bd77b3082a3ea1be152a216a63b739574e4c7ef6431858975d1060a25b61",
    "radio-app/assets/podcast-flags.png": "975a5d421c8694e8de12615d55dfb7db8eadb82b35be3b1cbf837c57fa657594",
    "radio-app/assets/vendor/Apache-2.0.txt": "cfc7749b96f63bd31c3c42b5c471bf756814053e847c10f3eb003417bc523d30",
    "radio-app/assets/vendor/HLS-LICENSE.txt": "ca8773cf798c7ed997d4dd7c8e23c348699f8d5b7462636694cc14de6cda12db",
    "radio-app/assets/vendor/hls.min.js": "7c47cd97d7a6e7b98d9623dd8ed9a6d45af4be4085e0c2001cd7175c2b4cfb07",
    "radio-app/docs/LGPL-2.1.txt": "20e50fe7aae3e56378ebf0417d9de904f55a0e61e4df315333e632a4d3555d95",
    "radio-app/docs/LICENCIAS_ICONOS_FILTROS.txt": "949d5b6edd7f086150a182eab27b68dfc3a383417b40b76665e1da3de4a0b8eb",
    "radio-app/includes/podcast-categories.json": "48d2016215cc3b40b1e87488461ee1104239917ad054e73bffd2e040d8e6b937",
    "radio-app/includes/podcast-languages.json": "e579105eba33e5a199a60d2b4b77748099c7ba86fe75135b378de78570fc7e46",
    "radio-app/includes/vendor/phpmailer/LICENSE": "a1a33180d02960ab1c5de36cf20b1a2f0fe9888d83826ad263da5db52f1b183b",
    "radio-app/includes/vendor/phpmailer/src/Exception.php": "22ab858ae438d98f58f41f38ad2191d1b0d59570aebea0463a7948cfae1021b7",
    "radio-app/includes/vendor/phpmailer/src/PHPMailer.php": "0c2bc61099d9d2716dc39727f0b13172c124911b2cb93b1e3e0e5293ab190aa3",
    "radio-app/includes/vendor/phpmailer/src/SMTP.php": "69d1a11019ba0d4d43d3715dedb6818dbefbfb8b52a88933b784e045a6a2d121"
}

def verify(root=ROOT):
    for name,expected in HASHES.items():
        path=root/name
        if not path.is_file() or path.is_symlink() or hashlib.sha256(path.read_bytes()).hexdigest()!=expected:
            raise ValueError('Componente o aviso alterado en '+name)
    for project,version in VERSIONS:
        if project.split('/')[-1]+' '+version not in (root/'THIRD_PARTY_LICENSES.md').read_text(encoding='utf-8'):
            raise ValueError('Revisa la versión de '+project+' en los créditos.')
    print('PHPMailer 7.5.0 y hls.js 1.6.13 verificados. {} archivos de bibliotecas, tablas, iconos y licencias.'.format(len(HASHES)))

def check_versions():
    env=dict(os.environ,GH_HOST='github.com',GH_NO_UPDATE_NOTIFIER='1',GH_PROMPT_DISABLED='1')
    for project,version in VERSIONS:
        output=subprocess.run(['gh','api','--hostname','github.com','repos/'+project+'/releases/latest','--jq','.tag_name'],
            cwd=str(ROOT),env=env,stdout=subprocess.PIPE,timeout=25,check=True)
        tag=output.stdout.decode('utf-8').strip()
        if not re.fullmatch(r'v?[0-9]+(?:\.[0-9]+){2}(?:[-+][\w.-]+)?',tag):
            raise ValueError('Revisa la etiqueta publicada por '+project)
        status='misma versión' if tag.lstrip('v')==version else 'versión diferente, revisa las notas antes de actualizar'
        print('{} · instalada {} · publicación {} · {}'.format(project,version,tag,status))
    print('Consulta de versiones terminada. No se han instalado cambios. Revisa también los avisos de seguridad.')

if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--consultar',action='store_true',help='Leer la última publicación de ambos proveedores con GitHub CLI.')
    args=parser.parse_args()
    try:
        verify()
        if args.consultar: check_versions()
    except (OSError,ValueError,subprocess.SubprocessError) as error:
        sys.exit('Comprobación de dependencias interrumpida. '+str(error))
