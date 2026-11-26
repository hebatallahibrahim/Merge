<?php

namespace App\Crs\Support;

use Maatwebsite\Excel\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * BUG-045: text typed by users (titles, notes, partner names...) that starts with
 * "=", "+", "-" or "@" was written to exported Excel files as a FORMULA, so opening
 * the export could run it. Such text is now always written as plain text.
 * Real numbers (int / float) are not affected.
 */
class SafeExcelValueBinder extends DefaultValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@'], true) && ! is_numeric($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
