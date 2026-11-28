import workerPath from './attachment-workbook.worker.js?worker&url';
import '../../css/crs/attachment-workbook.css';

const ROW_HEIGHT = 28;
const COLUMN_WIDTH = 160;
const ROW_HEADER_WIDTH = 64;
const HEADER_HEIGHT = 30;
const MAX_SCROLL_HEIGHT = 8_000_000;

function columnLabel(index) {
    let label = '';
    for (let number = index + 1; number > 0; number = Math.floor((number - 1) / 26)) {
        label = String.fromCharCode(65 + (number - 1) % 26) + label;
    }
    return label;
}

function element(tag, className, text, role) {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = text;
    if (role) node.setAttribute('role', role);
    return node;
}

function createWorker() {
    const url = new URL(workerPath, import.meta.url);
    if (url.origin === window.location.origin) return new Worker(url, { type: 'module' });

    // The Vite development server may serve modules on a separate port.
    const loader = URL.createObjectURL(new Blob([`import ${JSON.stringify(url.href)};`], {
        type: 'text/javascript',
    }));
    const worker = new Worker(loader, { type: 'module' });
    const release = () => URL.revokeObjectURL(loader);
    worker.addEventListener('message', release, { once: true });
    worker.addEventListener('error', release, { once: true });
    return worker;
}

function mountWorkbook(root) {
    const tabs = root.querySelector('[data-sheet-tabs]');
    const status = root.querySelector('[data-workbook-status]');
    const controls = root.querySelector('[data-workbook-controls]');
    const jumpForm = root.querySelector('[data-jump-form]');
    const rowInput = jumpForm.querySelector('input');
    const viewport = root.querySelector('[data-sheet-viewport]');
    const surface = root.querySelector('[data-sheet-surface]');
    const columnLabels = root.querySelector('[data-column-labels]');
    const rowLabels = root.querySelector('[data-row-labels]');
    const cells = root.querySelector('[data-sheet-cells]');
    root.style.setProperty('--sheet-row-height', `${ROW_HEIGHT}px`);
    root.style.setProperty('--sheet-column-width', `${COLUMN_WIDTH}px`);
    root.style.setProperty('--sheet-row-header-width', `${ROW_HEADER_WIDTH}px`);
    root.style.setProperty('--sheet-header-height', `${HEADER_HEIGHT}px`);

    const worker = createWorker();
    const initialSheet = Number(new URL(location.href).searchParams.get('sheet'));
    let sheets = [];
    let activeSheet = 0;
    let frame = 0;
    let requestId = 0;
    let pendingRange = null;
    let renderedRange = null;

    function showError() {
        worker.terminate();
        tabs.hidden = controls.hidden = viewport.hidden = true;
        status.hidden = false;
        status.textContent = 'This workbook couldn’t be previewed. Download it to open it in Excel.';
    }

    function selectSheet(index) {
        activeSheet = index;
        pendingRange = renderedRange = null;
        columnLabels.replaceChildren();
        rowLabels.replaceChildren();
        cells.replaceChildren();

        for (const [sheetIndex, button] of [...tabs.children].entries()) {
            button.setAttribute('aria-pressed', String(sheetIndex === index));
        }

        const sheet = sheets[index];
        const hasCells = sheet.rows > 0 && sheet.columns > 0;
        viewport.hidden = controls.hidden = !hasCells;
        status.hidden = false;
        status.textContent = hasCells
            ? `${sheet.rows.toLocaleString()} rows · ${sheet.columns.toLocaleString()} columns`
            : 'This worksheet is empty.';
        rowInput.max = sheet.rows;
        rowInput.value = '';
        surface.style.height = `${Math.min(MAX_SCROLL_HEIGHT, HEADER_HEIGHT + sheet.rows * ROW_HEIGHT)}px`;
        surface.style.width = `${ROW_HEADER_WIDTH + sheet.columns * COLUMN_WIDTH}px`;
        surface.setAttribute('aria-rowcount', sheet.rows + 1);
        surface.setAttribute('aria-colcount', sheet.columns + 1);
        viewport.setAttribute('aria-label', sheet.name);
        viewport.scrollTo(0, 0);
        schedule();
    }

    function logicalScroll() {
        const physical = Math.max(0, surface.offsetHeight - viewport.clientHeight);
        const logical = Math.max(0, HEADER_HEIGHT + sheets[activeSheet].rows * ROW_HEIGHT - viewport.clientHeight);
        return { physical, logical, top: physical ? viewport.scrollTop * logical / physical : 0 };
    }

    function positionRows(top) {
        if (!renderedRange) return;

        const offset = renderedRange.firstRow * ROW_HEIGHT + viewport.scrollTop - top;
        rowLabels.style.top = `${offset}px`;
        cells.style.top = `${HEADER_HEIGHT + offset}px`;
    }

    function queueRange() {
        frame = 0;
        if (viewport.hidden || !viewport.clientWidth || !viewport.clientHeight) return;

        const sheet = sheets[activeSheet];
        const { top } = logicalScroll();
        positionRows(top);
        if (pendingRange) return;

        const visible = {
            firstRow: Math.floor(top / ROW_HEIGHT),
            endRow: Math.min(sheet.rows, Math.ceil((top + viewport.clientHeight - HEADER_HEIGHT) / ROW_HEIGHT)),
            firstColumn: Math.floor(viewport.scrollLeft / COLUMN_WIDTH),
            endColumn: Math.min(sheet.columns, Math.ceil((viewport.scrollLeft + viewport.clientWidth - ROW_HEADER_WIDTH) / COLUMN_WIDTH)),
        };
        if (renderedRange && visible.firstRow >= renderedRange.firstRow && visible.endRow <= renderedRange.endRow
            && visible.firstColumn >= renderedRange.firstColumn && visible.endColumn <= renderedRange.endColumn) return;

        const range = {
            firstRow: Math.max(0, visible.firstRow - 8),
            endRow: Math.min(sheet.rows, visible.endRow + 8),
            firstColumn: Math.max(0, visible.firstColumn - 2),
            endColumn: Math.min(sheet.columns, visible.endColumn + 2),
        };
        pendingRange = { id: ++requestId, range };
        worker.postMessage({ type: 'range', id: requestId, sheet: activeSheet, range });
    }

    function schedule() {
        if (!frame) frame = requestAnimationFrame(queueRange);
    }

    function renderRange(range, rows) {
        const columnFragment = document.createDocumentFragment();
        for (let column = range.firstColumn; column < range.endColumn; column++) {
            const label = element('span', 'sheet-column-label', columnLabel(column), 'columnheader');
            label.setAttribute('aria-colindex', column + 2);
            columnFragment.append(label);
        }

        const rowFragment = document.createDocumentFragment();
        const cellFragment = document.createDocumentFragment();
        for (const [index, values] of rows.entries()) {
            const row = range.firstRow + index;
            rowFragment.append(element('span', 'sheet-row-label', String(row + 1)));

            const line = element('div', 'sheet-row', '', 'row');
            line.setAttribute('aria-rowindex', row + 2);
            for (const [column, value] of values.entries()) {
                const cell = element('span', 'sheet-cell', value, 'gridcell');
                cell.setAttribute('aria-colindex', range.firstColumn + column + 2);
                cell.title = value;
                line.append(cell);
            }
            cellFragment.append(line);
        }

        const left = ROW_HEADER_WIDTH + range.firstColumn * COLUMN_WIDTH;
        columnLabels.style.left = cells.style.left = `${left}px`;
        columnLabels.replaceChildren(columnFragment);
        rowLabels.replaceChildren(rowFragment);
        cells.replaceChildren(cellFragment);
        renderedRange = range;
        positionRows(logicalScroll().top);
        schedule();
    }

    worker.addEventListener('message', ({ data }) => {
        if (data.type === 'opened') {
            sheets = data.sheets;
            tabs.replaceChildren(...sheets.map(({ name }, index) => {
                const button = element('button', '', name);
                button.type = 'button';
                button.addEventListener('click', () => selectSheet(index));
                return button;
            }));
            tabs.hidden = false;
            selectSheet(sheets[initialSheet] ? initialSheet : 0);
        } else if (data.type === 'range' && pendingRange?.id === data.id) {
            const { range } = pendingRange;
            pendingRange = null;
            renderRange(range, data.rows);
        } else if (data.type === 'error') {
            showError();
        }
    });
    worker.addEventListener('error', showError, { once: true });
    viewport.addEventListener('scroll', schedule, { passive: true });
    new ResizeObserver(schedule).observe(viewport);
    jumpForm.addEventListener('submit', (event) => {
        event.preventDefault();
        const { physical, logical } = logicalScroll();
        const top = (rowInput.valueAsNumber - 1) * ROW_HEIGHT;
        viewport.scrollTop = logical ? top * physical / logical : 0;
        viewport.focus({ preventScroll: true });
        schedule();
    });
    worker.postMessage({ type: 'open', url: root.dataset.workbookUrl });
}

const root = document.querySelector('[data-workbook-url]');
if (root) {
    try {
        mountWorkbook(root);
    } catch {
        root.querySelector('[data-workbook-status]').textContent = 'This workbook couldn’t be previewed. Download it to open it in Excel.';
    }
}
