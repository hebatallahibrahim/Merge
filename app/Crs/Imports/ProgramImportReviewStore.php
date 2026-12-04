<?php

namespace App\Crs\Imports;

use Illuminate\Support\Facades\Cache;
use RuntimeException;

class ProgramImportReviewStore
{
    public const PAGE_SIZE = 25;

    public function key(string $token): string
    {
        return 'program-import-review:' . session()->getId() . ':' . auth()->id()
            . ':' . (tenant('id') ?? 'central') . ':' . $token;
    }

    public function put(string $key, array $preview): void
    {
        $expires = now()->addMinutes(30);
        $groups = ['new' => [], 'updates' => [], 'errors' => $preview['errors']];
        foreach ($preview['changes'] as $row) {
            $groups[($row['create'] ?? false) ? 'new' : 'updates'][] = $row;
        }
        foreach ($groups as $group => $rows) {
            foreach (array_chunk($rows, self::PAGE_SIZE) as $index => $page) {
                Cache::put("{$key}:{$group}:" . ($index + 1), $page, $expires);
            }
        }

        Cache::put($key, array_map('count', $groups), $expires);
    }

    public function counts(string $key): ?array
    {
        return Cache::get($key);
    }

    public function page(string $key, string $group, int $page): array
    {
        $rows = Cache::get("{$key}:{$group}:{$page}");
        if (!is_array($rows)) {
            throw new RuntimeException('This review has expired. Upload the workbook again.');
        }

        return $rows;
    }

    public function changes(string $key, array $counts): array
    {
        $rows = [];
        foreach (['new', 'updates'] as $group) {
            for ($page = 1; $page <= $this->pageCount($counts[$group]); $page++) {
                array_push($rows, ...$this->page($key, $group, $page));
            }
        }

        return $rows;
    }

    public function forget(string $key): void
    {
        $counts = $this->counts($key) ?? [];
        Cache::forget($key);
        foreach ($counts as $group => $count) {
            for ($page = 1; $page <= $this->pageCount($count); $page++) {
                Cache::forget("{$key}:{$group}:{$page}");
            }
        }
    }

    public function pageCount(int $count): int
    {
        return (int) ceil($count / self::PAGE_SIZE);
    }
}
