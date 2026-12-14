#!/usr/bin/env python3
"""Coteja en local las tablas incluidas y, opcionalmente, sus fuentes de contraste."""
from pathlib import Path
import argparse, hashlib, json, sys

BASE=Path(__file__).resolve().parents[1]/'radio-app/includes'
ISO={'639-2':'fa83810fdb59f9d84b4d58486d5e5e48e807d82a98d6a39ef0ba4fc57c2a9327',
     '639-3':'9636ce5266053867627140ce5ada1f9aa897ca07a7501302c1b14b8d1147cdda'}
def read(path,digest):
    raw=path.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=digest: raise ValueError('Versión diferente en '+path.name)
    return json.loads(raw.decode('utf-8'))

def languages(directory):
    aliases={'gr':'el','jp':'ja','iw':'he','in':'id','ji':'yi','cz':'cs'}
    codes=set()
    for name,digest in sorted(ISO.items()):
        entries=read(directory/('iso_'+name+'.json'),digest)[name]
        for row in entries:
            a=row.get('alpha_2')
            b=row['alpha_3']
            codes.add(b)
            if a:
                codes.add(a)
                aliases[b]=a
                if row.get('bibliographic'): aliases[row['bibliographic']]=a
    codes.difference_update(['mis','mul','qaa-qtz','und','zxx'])
    return {'aliases':aliases,'codes':' '.join(sorted(codes))}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--iso',type=Path,help='Directorio json de iso-codes, edición identificada en los créditos.')
    parser.add_argument('--categorias',type=Path,help='categories.json de Podcast Namespace.')
    opts=parser.parse_args()
    table=read(BASE/'podcast-languages.json','e579105eba33e5a199a60d2b4b77748099c7ba86fe75135b378de78570fc7e46')
    cats=read(BASE/'podcast-categories.json','48d2016215cc3b40b1e87488461ee1104239917ad054e73bffd2e040d8e6b937')
    if opts.iso:
        reconstructed=languages(opts.iso)
        raw=(json.dumps(reconstructed,sort_keys=True)+'\n').encode('utf-8')
        if raw!=(BASE/'podcast-languages.json').read_bytes():raise ValueError('Diferencias en los idiomas.')
        print('Reconstrucción de idiomas idéntica por bytes.')
    if opts.categorias:
        records=json.loads(opts.categorias.read_text(encoding='utf-8'))['Categories']
        if sorted((r['id'],r['name']) for r in records)!=sorted((r[0],r[1]) for r in cats):
            raise ValueError('Diferencias de identificador o nombre en categorías.')
        print('Identificadores y nombres ingleses cotejados con el archivo externo.')
    print('Huellas locales correctas · {} códigos · {} alias · {} categorías'.format(
        len(table['codes'].split()),len(table['aliases']),len(cats)))

if __name__=='__main__':
    try: main()
    except (OSError,ValueError,TypeError,KeyError) as error: sys.exit('Revisión interrumpida. '+str(error))
