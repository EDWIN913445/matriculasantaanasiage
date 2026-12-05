"""Read downloaded files with independent PDF/XLSX/CSV readers and compare exact rows."""
from pathlib import Path
import csv
import json
import re
from datetime import datetime
from zipfile import ZipFile
from xml.etree import ElementTree as ET
import openpyxl
import pymupdf

folder = Path('output/exports')
manifest = json.loads((folder / 'manifest.json').read_text(encoding='utf-8'))
results = []
for kind, report in manifest.items():
    headers, expected = report['headers'], report['rows']
    with ZipFile(folder / f'{kind}.xlsx') as archive:
        assert archive.testzip() is None
        assert {'[Content_Types].xml', 'xl/workbook.xml', 'xl/worksheets/sheet1.xml'} <= set(archive.namelist())
        root = ET.fromstring(archive.read('xl/worksheets/sheet1.xml'))
        assert not root.findall('.//{*}f'), f'Fórmula inesperada: {kind}'
    book = openpyxl.load_workbook(folder / f'{kind}.xlsx', data_only=False)
    assert book.sheetnames == ['Reporte']
    sheet = book.active
    rows = list(sheet.values)
    start = next(i for i, row in enumerate(rows) if list(row[:len(headers)]) == headers)
    found = rows[start + 1:start + 1 + len(expected)]
    assert len(found) == len(expected), kind
    for offset, (actual, wanted) in enumerate(zip(found, expected), start + 2):
        for col, (value, original) in enumerate(zip(actual, wanted), 1):
            cell = sheet.cell(offset, col)
            if isinstance(report.get('types'), dict) and report['types'].get(str(col - 1)) == 'datetime':
                assert isinstance(value, datetime) and value.strftime('%Y-%m-%d %H:%M:%S') == original
            else:
                assert ('' if value is None else value) == original, (kind, offset, col, value, original)
                if isinstance(original, str) and original != '':
                    assert cell.data_type == 's', (kind, cell.coordinate, cell.data_type)
                elif isinstance(original, (int, float)):
                    assert cell.data_type == 'n'
    if kind == 'enrollments':
        assert sheet.cell(start + 2, 1).value == '0000123'
        assert sheet.cell(start + 3, 1).value == '=2+3'
        assert len(expected) == 101
    with (folder / f'{kind}.csv').open(encoding='utf-8-sig', newline='') as stream:
        csv_rows = list(csv.reader(stream))
    assert csv_rows[0] == headers and len(csv_rows) == len(expected) + 1
    for actual, wanted in zip(csv_rows[1:], expected):
        escaped = [("'" if re.match(r'^\s*[=+@-]', str(v)) else '') + str(v) for v in wanted]
        assert actual == escaped, (kind, actual, escaped)
    pdf = pymupdf.open(folder / f'{kind}.pdf')
    text = '\n'.join(page.get_text() for page in pdf)
    for number, page in enumerate(pdf, 1):
        content = page.get_text()
        assert len(content.strip()) > 90, (kind, 'Página vacía', number)
        assert 'I.E. Santa Ana, Chincha Alta' in content and 'Página' in content, (kind, number)
        assert page.rect.width > page.rect.height
        for word in page.get_text('words'):
            assert word[0] >= 0 and word[1] >= 0 and word[2] <= page.rect.width + 1 and word[3] <= page.rect.height + 1, (kind, 'Fuera de página', word)
        page.get_pixmap(matrix=pymupdf.Matrix(1.1, 1.1)).save(folder / f'{kind}-p{number}.png')
    if kind in ('enrollments', 'payroll'):
        codes = [row[0 if kind == 'enrollments' else 1] for row in expected]
        for code in codes:
            assert len(re.findall(re.escape(code), text)) == 1, (kind, 'Fila omitida o duplicada', code)
            page_text = next(page.get_text() for page in pdf if code in page.get_text())
            index = codes.index(code)
            assert f'Exportación {index:03d}' in page_text and 'Niñez Álvarez' in page_text, (kind, 'Fila dividida', code)
        assert len(pdf) > 1
    if kind == 'payroll':
        assert 'Versión 1' in text and 'EXPORT-V2' not in text
    if kind == 'attendance':
        assert 'Cerrado' in text and '2029-01' in text and 'Fallecido' in text
        assert all(str(n) in set(text.split()) for n in range(1, 32))
    if kind == 'attendance-long':
        assert len(expected) == 101 and len(pdf) > 1
        for row in expected:
            code = row[0]
            assert len(re.findall(re.escape(code), text)) == 1, ('Asistencia incompleta', code)
        for page in pdf:
            assert all(str(n) in set(page.get_text().split()) for n in range(1, 32))
    if kind == 'audit':
        assert len(expected) == 101
        assert all(row[3] == 'acceptance.export' for row in expected)
        assert 'EXP-100' in text
    if kind in ('audit', 'accounts'):
        assert not any(secret in text.lower() for secret in ('password_hash', 'csrf', 'auth_version', 'pruebasSantaAna!', 'token'))
    results.append({'kind': kind, 'rows': len(expected), 'pages': len(pdf), 'xlsx_cells_and_types': 'equal', 'csv': 'equal', 'blank_pages': 0})
    print(f'ARCHIVOS OK · {kind}: {len(expected)} filas, {len(pdf)} página(s), XLSX/CSV/PDF reabiertos')
inbox = openpyxl.load_workbook(folder / 'inbox.xlsx').active
assert any('Versión 1' in str(row[0]) for row in inbox.values)
(folder / 'verified.json').write_text(json.dumps(results, indent=2), encoding='utf-8')

# Reopen files downloaded with actual UI buttons as well as the API suite's artifacts.
ui = Path('output/qa')
for name, first_header, count in [('cuentas-ui', 'Usuario', 1), ('ambientes-ui', 'Código', 1), ('asistencia-cerrada-ui', 'Código', 101), ('estudiantes-ui', 'Código', 101), ('nomina-ui', 'N.º', 101), ('grados-ui', 'Grado', 5)]:
    workbook = openpyxl.load_workbook(ui / f'{name}.xlsx')
    values = list(workbook.active.values)
    index = next(i for i, row in enumerate(values) if row[0] == first_header)
    data = values[index + 1:index + 1 + count]
    assert len(data) == count and all(row[0] is not None for row in data), name
    assert all(cell.data_type != 'f' for row in workbook.active for cell in row)
    print(f'XLSX UI OK: {name}, {count} filas')
for name in ('bitacora-ui', 'ambientes-ui', 'asistencia-cerrada-ui', 'estudiantes-ui', 'nomina-ui', 'grados-ui'):
    pdf = pymupdf.open(ui / f'{name}.pdf')
    assert all(len(page.get_text().strip()) > 90 for page in pdf), name
    assert all('Documento interno de I.E. Santa Ana, Chincha Alta' in page.get_text() for page in pdf), name
    for number, page in enumerate(pdf, 1):
        page.get_pixmap(matrix=pymupdf.Matrix(1, 1)).save(ui / f'{name}-p{number}.png')
    if name in ('asistencia-cerrada-ui', 'estudiantes-ui', 'nomina-ui'):
        text = '\n'.join(page.get_text() for page in pdf)
        assert set(re.findall(r'UI-\d{3}', text)) == {f'UI-{n:03d}' for n in range(3, 104)}, name
    print(f'PDF UI OK: {name}, {len(pdf)} página(s) sin hojas vacías')
