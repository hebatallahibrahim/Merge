/*! SheetJS Community Edition © SheetJS LLC, Apache-2.0. See /crs-assets/licenses/sheetjs.txt. */
import { read, set_cptable, utils } from 'xlsx';
import * as codepages from 'xlsx/dist/cpexcel.full';

let workbook;

function hasWorkbookSignature(buffer) {
    const [first, second] = new Uint8Array(buffer, 0, Math.min(2, buffer.byteLength));
    return (first === 0x50 && second === 0x4b)
        || (first === 0xd0 && second === 0xcf)
        || (first === 0x09 && [0, 2, 4, 8].includes(second));
}

function sheetSize(sheet) {
    if (!sheet['!ref'] || !sheet['!data']?.length) return { rows: 0, columns: 0 };

    const { e } = utils.decode_range(sheet['!ref']);
    return { rows: e.r + 1, columns: e.c + 1 };
}

function readRange(sheet, range) {
    const rows = [];
    for (let row = range.firstRow; row < range.endRow; row++) {
        const cells = [];
        for (let column = range.firstColumn; column < range.endColumn; column++) {
            const cell = sheet['!data']?.[row]?.[column];
            const value = cell?.f ? '=' + cell.f : cell?.w ?? cell?.v ?? '';
            cells.push(String(value).slice(0, 500));
        }
        rows.push(cells);
    }
    return rows;
}

self.onmessage = async ({ data }) => {
    try {
        if (data.type === 'open') {
            const response = await fetch(data.url, { mode: 'same-origin', redirect: 'error' });
            if (!response.ok) throw new Error('Workbook download failed');

            const buffer = await response.arrayBuffer();
            if (!hasWorkbookSignature(buffer)) throw new Error('Invalid workbook');

            set_cptable(codepages);
            workbook = read(buffer, { dense: true, cellHTML: false });
            if (!workbook.SheetNames.length) throw new Error('Workbook has no sheets');

            self.postMessage({
                type: 'opened',
                sheets: workbook.SheetNames.map(name => ({ name, ...sheetSize(workbook.Sheets[name]) })),
            });
        } else if (data.type === 'range' && workbook) {
            const sheet = workbook.Sheets[workbook.SheetNames[data.sheet]];
            self.postMessage({ type: 'range', id: data.id, rows: readRange(sheet, data.range) });
        }
    } catch {
        self.postMessage({ type: 'error' });
    }
};
