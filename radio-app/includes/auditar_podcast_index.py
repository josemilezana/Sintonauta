#!/usr/bin/env python3
"""Audita un volcado oficial o una copia Sintonauta en modo de solo lectura."""
import argparse
import json
import sqlite3
from pathlib import Path

FIELDS = ['title', 'description', 'language', *['category%d' % n for n in range(1, 11)],
          'newestItemPubdate', 'oldestItemPubdate', 'episodeCount', 'itunesAuthor', 'explicit',
          'host', 'itunesType', 'popularityScore', 'updateFrequency', 'dead', 'lastHttpStatus']
NUMBERS = {'newestItemPubdate', 'oldestItemPubdate', 'episodeCount', 'explicit',
           'popularityScore', 'updateFrequency', 'dead', 'lastHttpStatus'}


def audit(path):
    db = sqlite3.connect(path.resolve(strict=True).as_uri() + '?mode=ro', uri=True)
    db.execute('pragma query_only=ON')
    tables = {r[0] for r in db.execute("select name from sqlite_master where type='table'")}
    official = 'podcasts' in tables
    table = 'podcasts' if official else 'programs'
    if not official and 'programs' not in tables:
        raise ValueError('Archivo no reconocido.')
    columns = {r[1].lower(): r[1] for r in db.execute('pragma table_info(' + table + ')')}
    report = {'archivo': path.name, 'bytes': path.stat().st_size, 'tabla': table,
              'columnas': list(columns.values()), 'campos': {}}
    fields = FIELDS if official else ['title', 'summary', 'author', 'topics']
    metrics = ['count(*)']
    present = []
    for field in fields:
        col = columns.get(field.lower())
        if not col:
            report['campos'][field] = {'presente': False}
            continue
        present.append(field)
        metrics += [f'count({col})', f"sum(coalesce(trim({col}) <> '', 0))"]
        if field in NUMBERS:
            metrics += [f'sum(coalesce({col} = 0, 0))', f'min({col})', f'max({col})']
    counts = iter(db.execute('select ' + ','.join(metrics) + ' from ' + table).fetchone())
    total = report['filas'] = next(counts)
    for field in present:
        count, filled = next(counts), next(counts) or 0
        data = {'presente': True, 'nulos': total-count, 'informados': filled,
                'porcentaje': round(100*filled/total, 3) if total else None}
        if field in NUMBERS:
            data.update(ceros=next(counts), minimo=next(counts), maximo=next(counts))
        report['campos'][field] = data
    if official:
        for field in ('language', 'category1', 'explicit', 'itunesType', 'host', 'popularityScore',
                      'updateFrequency', 'dead', 'lastHttpStatus'):
            if field in present:
                report['campos'][field]['frecuentes'] = db.execute(
                    f'select {field},count(*) as n from podcasts group by {field} order by n desc limit 25'
                ).fetchall()
    else:
        info = dict(db.execute('select name,value from info'))
        report['version'] = db.execute('pragma user_version').fetchone()[0]
        report['edicion'] = info.get('snapshot')
        report['oficiales'] = info.get('official')
        report['indices'] = [r[0] for r in db.execute("select name from sqlite_master where type='index'")]
        if 'coverage' in info:
            report['utilizables_para_filtros'] = json.loads(info['coverage'])
    db.close()
    return report


if __name__ == '__main__':
    args = argparse.ArgumentParser(description=__doc__)
    args.add_argument('archivo', nargs='+', type=Path)
    try:
        print(json.dumps([audit(p) for p in args.parse_args().archivo], ensure_ascii=False, indent=2))
    except (OSError, sqlite3.Error, ValueError) as err:
        args.exit(1, str(err) + '\n')
