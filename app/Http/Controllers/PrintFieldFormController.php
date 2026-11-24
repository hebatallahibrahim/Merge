<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Engineering\Models\FieldFormRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * A filled engineering field form laid out like the client's sheet, to
 * print or save as PDF. Whoever may open the well may print its forms.
 */
class PrintFieldFormController extends Controller
{
    public function __invoke(FieldFormRecord $record): View
    {
        $record->loadMissing(['project.country', 'project.region', 'recordedBy', 'checkedBy']);
        Gate::authorize('view', $record->project);

        abort_if($record->form() === null, 404);

        return view('field-forms.print', [
            'record' => $record,
            'form' => $record->form(),
            'project' => $record->project,
            'data' => $record->data ?? [],
        ]);
    }
}
