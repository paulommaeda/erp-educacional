(() => {
    'use strict';
    const mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    const spreadsheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    const xml = value => String(value).replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f\ufffe\uffff]/g, '')
        .replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[char]);

    function cellValue(cell) {
        const check = cell.querySelector('input[type="checkbox"]');
        if (check) return check.checked ? 'Sim' : 'Não';
        if (!cell.querySelector('br')) return cell.textContent.trim() || cell.getAttribute('aria-label') || '';
        const copy = cell.cloneNode(true);
        copy.querySelectorAll('br').forEach(line => line.replaceWith('\n'));
        return copy.textContent.trim();
    }

    function tableRows(table) {
        const rows = Array.from(table.rows, () => []);
        Array.from(table.rows).forEach((row, index) => {
            let column = 0;
            for (const cell of row.cells) {
                while (rows[index][column]) column++;
                const data = { value: cellValue(cell), heading: cell.tagName === 'TH' };
                // Repeat the student identifier on every row for sorting and filtering in Excel.
                for (let offset = 0; offset < cell.rowSpan; offset++) {
                    rows[index + offset][column] = data;
                    for (let span = 1; span < cell.colSpan; span++) rows[index + offset][column + span] = { value: '' };
                }
                column += cell.colSpan;
            }
        });
        return rows;
    }

    function columnName(index) {
        let result = '';
        for (let n = index + 1; n; n = Math.floor((n - 1) / 26)) result = String.fromCharCode(65 + (n - 1) % 26) + result;
        return result;
    }

    function worksheet(table) {
        const rows = tableRows(table);
        const widths = [];
        const data = rows.map((row, index) => {
            let linesInRow = 1;
            const cells = row.map(({ value, heading }, column) => {
                if (!value) return '';
                const lines = value.split('\n');
                const length = Math.max(...lines.map(line => line.length));
                linesInRow = Math.max(linesInRow, lines.length);
                widths[column] = Math.min(55, Math.max(widths[column] ?? 12, length + 3));
                const ref = columnName(column) + (index + 1);
                const currency = /^-?R\$\s+\d+(?:\.\d{3})*,\d{2}$/.test(value);
                if (currency) {
                    const number = value.replace(/R\$\s+|\./g, '').replace(',', '.');
                    return '<c r="' + ref + '" s="2"><v>' + number + '</v></c>';
                }
                const style = heading ? ' s="1"' : lines.length > 1 ? ' s="3"' : '';
                return '<c r="' + ref + '" t="inlineStr"' + style +
                    '><is><t xml:space="preserve">' + xml(value) + '</t></is></c>';
            }).join('');
            const height = linesInRow > 1 ? ' ht="' + Math.min(409, 15 * linesInRow) + '" customHeight="1"' : '';
            return '<row r="' + (index + 1) + '"' + height + '>' + cells + '</row>';
        }).join('');
        const cols = widths.map((width, column) => '<col min="' + (column + 1) + '" max="' + (column + 1) +
            '" width="' + width + '" customWidth="1"/>').join('');
        return declaration + '<worksheet xmlns="' + spreadsheet + '"><sheetViews><sheetView workbookViewId="0">' +
            '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' +
            '<cols>' + cols + '</cols><sheetData>' + data + '</sheetData></worksheet>';
    }

    const crcTable = Uint32Array.from({ length: 256 }, (_, value) => {
        for (let bit = 0; bit < 8; bit++) value = (value >>> 1) ^ (value & 1 ? 0xedb88320 : 0);
        return value;
    });
    function crc32(bytes) {
        let value = 0xffffffff;
        for (const byte of bytes) value = (value >>> 8) ^ crcTable[(value ^ byte) & 255];
        return (value ^ 0xffffffff) >>> 0;
    }

    // XLSX is a ZIP package. Store the XML directly to avoid an external script or server export.
    function zip(files) {
        const encoder = new TextEncoder();
        const parts = [], directory = [];
        let offset = 0, directorySize = 0;
        for (const [path, contents] of files) {
            const name = encoder.encode(path), body = encoder.encode(contents), crc = crc32(body);
            const local = new DataView(new ArrayBuffer(30));
            local.setUint32(0, 0x04034b50, true);
            local.setUint16(4, 20, true);
            local.setUint16(12, 33, true);
            local.setUint32(14, crc, true);
            local.setUint32(18, body.length, true);
            local.setUint32(22, body.length, true);
            local.setUint16(26, name.length, true);
            parts.push(local.buffer, name, body);
            const central = new DataView(new ArrayBuffer(46));
            central.setUint32(0, 0x02014b50, true);
            central.setUint16(4, 20, true);
            central.setUint16(6, 20, true);
            central.setUint16(14, 33, true);
            central.setUint32(16, crc, true);
            central.setUint32(20, body.length, true);
            central.setUint32(24, body.length, true);
            central.setUint16(28, name.length, true);
            central.setUint32(42, offset, true);
            directory.push(central.buffer, name);
            offset += 30 + name.length + body.length;
            directorySize += 46 + name.length;
        }
        const end = new DataView(new ArrayBuffer(22));
        end.setUint32(0, 0x06054b50, true);
        end.setUint16(8, files.length, true);
        end.setUint16(10, files.length, true);
        end.setUint32(12, directorySize, true);
        end.setUint32(16, offset, true);
        return new Blob([...parts, ...directory, end.buffer], { type: mime });
    }

    function workbook(tables) {
        const used = new Set(['history']);
        const names = tables.map(table => {
            const base = (table.dataset.erpExcelSheet || 'Relatório').replace(/[\\\/[\]*?:]/g, ' ').trim().replace(/^'+|'+$/g, '') || 'Relatório';
            let name = base.slice(0, 31).replace(/'+$/, '');
            for (let n = 2; used.has(name.toLowerCase()); n++) {
                const suffix = ' (' + n + ')';
                name = base.slice(0, 31 - suffix.length) + suffix;
            }
            used.add(name.toLowerCase());
            return name;
        });
        const rels = contents => declaration + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
            contents + '</Relationships>';
        const relation = (id, type, target) => '<Relationship Id="' + id + '" Type="' + relationships + '/' + type + '" Target="' + target + '"/>';
        const styles = declaration + '<styleSheet xmlns="' + spreadsheet + '">' +
            '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;R$&quot; #,##0.00"/></numFmts>' +
            '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' +
            '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' +
            '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' +
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' +
            '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' +
            '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' +
            '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' +
            '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1"/></xf></cellXfs>' +
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
        const contentType = (name, type) => '<Override PartName="' + name + '" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.' + type + '+xml"/>';
        return zip([
            ['[Content_Types].xml', declaration + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">' +
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>' +
                contentType('/xl/workbook.xml', 'sheet.main') + contentType('/xl/styles.xml', 'styles') +
                names.map((_, index) => contentType('/xl/worksheets/sheet' + (index + 1) + '.xml', 'worksheet')).join('') + '</Types>'],
            ['_rels/.rels', rels(relation('rId1', 'officeDocument', 'xl/workbook.xml'))],
            ['xl/workbook.xml', declaration + '<workbook xmlns="' + spreadsheet + '" xmlns:r="' + relationships + '">' +
                '<bookViews><workbookView/></bookViews><sheets>' +
                names.map((name, index) => '<sheet name="' + xml(name) + '" sheetId="' + (index + 1) + '" r:id="rId' +
                    (index + 1) + '"/>').join('') + '</sheets></workbook>'],
            ['xl/_rels/workbook.xml.rels', rels(names.map((_, index) => relation('rId' + (index + 1), 'worksheet',
                'worksheets/sheet' + (index + 1) + '.xml')).join('') + relation('rId' + (names.length + 1), 'styles', 'styles.xml'))],
            ['xl/styles.xml', styles],
            ...tables.map((table, index) => ['xl/worksheets/sheet' + (index + 1) + '.xml', worksheet(table)]),
        ]);
    }

    document.querySelectorAll('[data-erp-report-excel]').forEach(button => {
        const report = button.closest('.erp-reports');
        const tables = Array.from(report.querySelectorAll('table[data-erp-excel-sheet]'));
        if (!tables.length) return;
        const slug = button.form.elements.namedItem('relatorio').value.replace(/[^a-z0-9_-]/g, '').replace(/_/g, '-');
        const status = button.form.querySelector('[data-erp-excel-status]');
        button.hidden = false;
        button.addEventListener('click', () => {
            try {
                status.textContent = '';
                const url = URL.createObjectURL(workbook(tables));
                const link = document.createElement('a');
                link.href = url;
                link.download = 'relatorio-' + slug + '.xlsx';
                document.body.append(link);
                link.click();
                link.remove();
                setTimeout(() => URL.revokeObjectURL(url), 30000);
            } catch {
                status.textContent = 'Não foi possível gerar a planilha. Tente novamente.';
            }
        });
    });
})();
