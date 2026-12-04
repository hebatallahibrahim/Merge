<?php

namespace App\Crs\Support;

use App\Crs\Enums\ProjectStatus;

final class DashboardFilters
{
    public function __construct(
        public readonly ?int $year = null,
        public readonly ?int $category = null,
        public readonly ?string $country = null,
        public readonly ?ProjectStatus $status = null,
    ) {
    }

    /** Sanitises raw page-filter state (it can come from the URL). */
    public static function fromArray(?array $data): self
    {
        $year = $data['year'] ?? null;
        $category = $data['category'] ?? null;
        $country = is_string($data['country'] ?? null) ? strtoupper(trim($data['country'])) : '';
        $statusKey = is_string($data['status'] ?? null) ? strtolower(trim($data['status'])) : '';
        $status = $statusKey === 'hold_blocked'
            ? ProjectStatus::PostHandoverFollowUp
            : ProjectStatus::tryFrom($statusKey);

        return new self(
            year: is_numeric($year) && (int) $year >= 2000 && (int) $year <= 2100 ? (int) $year : null,
            category: is_numeric($category) && (int) $category > 0 ? (int) $category : null,
            country: preg_match('~^[A-Z][A-Z ./-]{1,99}$~D', $country) ? $country : null,
            status: $status === ProjectStatus::Draft ? null : $status,
        );
    }

    public function isActive(): bool
    {
        return $this->count() > 0;
    }

    public function count(): int
    {
        return count(array_filter([$this->year, $this->category, $this->country, $this->status]));
    }

    /** Stable key for cache entries. */
    public function key(): string
    {
        return 'y' . ($this->year ?? 'all') . '.c' . ($this->category ?? 'all') . '.k' . ($this->country ?? 'all')
            . ($this->status ? '.s' . $this->status->value : '');
    }

    /** @param 'year'|'category'|'country'|'status' ...$parts */
    public function without(string ...$parts): self
    {
        return new self(
            in_array('year', $parts, true) ? null : $this->year,
            in_array('category', $parts, true) ? null : $this->category,
            in_array('country', $parts, true) ? null : $this->country,
            in_array('status', $parts, true) ? null : $this->status,
        );
    }

    public function withYear(?int $year): self
    {
        return new self($year, $this->category, $this->country, $this->status);
    }
}
