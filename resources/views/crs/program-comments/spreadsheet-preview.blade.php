<section class="workbook-viewer" data-workbook-url="{{ $attachment->downloadUrl() }}">
    <nav class="sheet-nav" data-sheet-tabs aria-label="Worksheets" hidden></nav>
    <div class="sheet-tools">
        <p class="sheet-status" data-workbook-status role="status">Loading workbook…</p>
        <form class="sheet-jump" data-workbook-controls data-jump-form hidden>
            <label for="workbook-row">Go to row</label>
            <input id="workbook-row" type="number" min="1" required>
            <button type="submit">Go</button>
        </form>
    </div>
    <div class="sheet-viewport" data-sheet-viewport tabindex="0" role="region" hidden>
        <div class="sheet-surface" data-sheet-surface role="grid" aria-readonly="true">
            <div class="sheet-column-band" role="row" aria-rowindex="1">
                <div class="sheet-column-labels" data-column-labels></div>
                <span class="sheet-corner" role="columnheader" aria-colindex="1">Row</span>
            </div>
            <div class="sheet-row-band" aria-hidden="true">
                <div class="sheet-row-labels" data-row-labels></div>
            </div>
            <div class="sheet-cells" data-sheet-cells></div>
        </div>
    </div>
    <noscript><p class="sheet-status">Enable JavaScript to preview this workbook or use Download Excel.</p></noscript>
</section>
