#!/usr/bin/env python3
"""Crea el primer administrador usando la validación y el bloqueo de la aplicación."""
import getpass
import json
import subprocess
import sys
from pathlib import Path

if not sys.stdin.isatty():
    sys.exit('Use an interactive terminal.')
if input('Review the terms at your site. Type YES to accept and create the administrator account: ').strip()!='YES':
    sys.exit('No changes made.')
fields = dict(terms=True, name=input('Name: '), email=input('Email: '),
              password=getpass.getpass('Password (at least 12 characters): '),
              confirm=getpass.getpass('Confirm password: '))
script = Path(__file__).resolve().with_name('almacen.php')
code = subprocess.run(['php', str(script), 'administrador'],
                      input=(json.dumps(fields)+'\n').encode()).returncode
sys.exit(code)
