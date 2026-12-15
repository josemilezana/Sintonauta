#!/usr/bin/env python3
"""Prepara fuera del árbol un ZIP de las fuentes de la edición limpia sin modificar."""
import argparse, hashlib, sys, zipfile
from pathlib import Path
sys.dont_write_bytecode=True
from auditar import ROOT, audit
LABEL='Sintonauta-1.2.0-dev6'
def build(dest):
    if not dest.name.endswith('.zip') or ROOT in dest.parent.resolve().parents or dest.parent.resolve()==ROOT:
        raise ValueError('Indica un ZIP nuevo fuera de la carpeta de la distribución.')
    expected=audit()
    files={name:(ROOT/name).read_bytes() for name in sorted(expected)}
    if any(hashlib.sha256(raw).hexdigest()!=expected[name] for name,raw in files.items()):
        raise ValueError('El árbol cambió durante la preparación.')
    files['DISTRIBUTION.sha256']=(ROOT/'DISTRIBUTION.sha256').read_bytes()
    with dest.open('xb') as f:
        with zipfile.ZipFile(f,'w') as archive:
            for name,raw in sorted(files.items()):
                entry=zipfile.ZipInfo(LABEL+'/'+name,(2026,12,14,12,0,0))
                entry.external_attr=0o100644<<16
                entry.create_system=3
                entry.compress_type=zipfile.ZIP_DEFLATED
                archive.writestr(entry,raw)
    with zipfile.ZipFile(str(dest)) as z:
        if len(z.namelist())!=len(files) or any(z.read(LABEL+'/'+name)!=raw for name,raw in files.items()):
            raise ValueError('No uses el archivo generado. No coincide con el árbol.')
    print('Fuentes verificadas · {} archivos · SHA-256 {}'.format(len(files),hashlib.sha256(dest.read_bytes()).hexdigest()))
if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destino',type=Path,help='Ruta de salida nueva con extensión .zip.')
    try:build(parser.parse_args().destino.expanduser())
    except (OSError,ValueError,KeyError,zipfile.BadZipFile) as e:sys.exit('Preparación interrumpida. '+str(e))
