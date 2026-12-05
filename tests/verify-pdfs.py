"""Reopen the six browser PDFs and verify pages, complete rows and attendance days."""
from pathlib import Path
import csv
import json
import re
import pymupdf

results = []
expected = {
    'estudiantes-corto': (1, {'UI-001'}),
    'nomina-corta': (1, {'UI-001'}),
    'asistencia-corta': (1, {'UI-001'}),
    'estudiantes-largo': (None, {f'UI-{i:03d}' for i in range(3, 104)}),
    'nomina-larga': (None, {f'UI-{i:03d}' for i in range(3, 104)}),
    'asistencia-larga': (None, {f'UI-{i:03d}' for i in range(3, 104)}),
}
for name, (pages, codes) in expected.items():
    file = Path('output/pdf') / f'{name}.pdf'
    document = pymupdf.open(file)
    assert len(document) == pages if pages else len(document) > 1, name
    text = '\n'.join(page.get_text() for page in document)
    found = re.findall(r'UI-\d{3}', text)
    assert set(found) == codes and len(found) == len(codes), f'Filas omitidas o repetidas: {name}'
    for number, page in enumerate(document, 1):
        content = page.get_text()
        assert len(content.strip()) > 100, f'Página vacía: {name}, {number}'
        # Each student name and code must stay on the same page.
        for code in re.findall(r'UI-\d{3}', content):
            n = code.split('-')[1]
            assert f'Prueba {n}'.lower() in content.lower(), f'Fila recortada: {code}'
        if name.startswith('asistencia'):
            tokens = set(content.split())
            assert all(str(i) in tokens for i in range(1, 32)), f'Días incompletos: {name}, {number}'
        assert page.rect.width > page.rect.height, f'Orientación incorrecta: {name}'
        page.get_pixmap(matrix=pymupdf.Matrix(1.3, 1.3)).save(f'output/qa/{name}-p{number}.png')
    if name.startswith('asistencia'):
        assert 'Asistió' in text and 'Fallecido' in text, f'Leyenda incompleta: {name}'
    result = {'file': str(file), 'pages': len(document), 'students': len(codes), 'blank_pages': 0}
    results.append(result)
    print(f'PDF OK · {name}: {len(document)} página(s), {len(codes)} estudiante(s), sin hojas vacías')
Path('output/qa/pdfs.json').write_text(json.dumps(results, indent=2), encoding='utf-8')
for suffix, count in [('corto', 1), ('largo', 101)]:
    with open(f'output/qa/estudiantes-{suffix}.csv', encoding='utf-8-sig', newline='') as stream:
        rows = list(csv.reader(stream))
    assert len(rows) == count + 1 and rows[0][0] == 'Código', f'CSV incompleto: {suffix}'
    print(f'CSV OK: {count} registros completos ({suffix})')
