<?php

namespace App\Crs\Livewire;

use App\Crs\Imports\ProgramBulkEdit;
use App\Crs\Imports\ProgramImportReviewStore;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

class ProgramImportReview extends Component
{
    #[Locked]
    public string $token;

    public string $requestedGroup = '';

    public int $requestedPage = 1;

    public function selectGroup(string $group): void
    {
        $this->requestedGroup = $group;
        $this->requestedPage = 1;
    }

    public function movePage(int $page): void
    {
        $this->requestedPage = max(1, $page);
    }

    public function render(ProgramImportReviewStore $store, ProgramBulkEdit $import): View
    {
        abort_unless(auth()->user()?->hasAnyRole(['super_admin', 'admin']), 403);

        $key = $store->key($this->token);
        $counts = $store->counts($key);
        $review = null;
        $page = 1;
        $pages = 1;
        $group = $this->requestedGroup;

        if ($counts !== null) {
            if (!array_key_exists($group, $counts)) {
                $group = $counts['errors'] ? 'errors' : ($counts['new'] ? 'new' : 'updates');
            }
            $pages = max(1, $store->pageCount($counts[$group]));
            $page = max(1, min($this->requestedPage, $pages));

            try {
                $rows = $counts[$group] ? $store->page($key, $group, $page) : [];
                $review = $import->review([
                    'changes' => $group === 'errors' ? [] : $rows,
                    'errors' => $group === 'errors' ? $rows : [],
                ]);
            } catch (RuntimeException) {
                $counts = null;
            }
        }

        return view('crs.livewire.program-import-review', compact('counts', 'review', 'group', 'page', 'pages'));
    }
}
