<?php

namespace App\Crs\Support;

use App\Crs\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Read model of the category hierarchy: sector › sub-sector › child sector.
 * Built once per change (cached), so the list, the form and the validation share one source of truth.
 */
class CategoryTree
{
    public const MAX_DEPTH = 3;

    protected const MODEL = Category::class;
    protected const CACHE_NAMESPACE = 'category_tree.v4';
    protected const HAS_CODE = true;
    protected const LEVEL_LABELS = [1 => 'Sector', 2 => 'Sub-sector', 3 => 'Child sector'];

    private static array $memo = [];

    /**
     * @return array<int, array{
     *     id: int,
     *     name: string,
     *     code: ?string,
     *     parent_id: ?int,
     *     depth: int,
     *     path: list<string>,
     *     ids: list<int>,
     *     has_next_sibling: bool,
     *     has_children: bool,
     *     ancestor_continuations: list<bool>
     * }>
     */
    public static function nodes(): array
    {
        $key = static::cacheKey();

        return self::$memo[$key] ??= Cache::remember($key, 3600, fn(): array => static::build());
    }

    public static function flush(): void
    {
        $key = static::cacheKey();
        unset(self::$memo[$key]);
        Cache::forget($key);
    }

    private static function cacheKey(): string
    {
        $tenant = function_exists('tenant') ? (tenant('id') ?? 'central') : 'central';

        return static::CACHE_NAMESPACE . '.' . $tenant;
    }

    private static function build(): array
    {
        $columns = ['id', 'name', 'main_category_id'];
        if (static::HAS_CODE) {
            $columns[] = 'code';
        }

        $rows = (static::MODEL)::query()->orderBy('name')->get($columns);

        $known = $rows->pluck('id')->flip();

        $byParent = [];

        foreach ($rows as $row) {
            $parent = (
                $row->main_category_id
                && $row->main_category_id != $row->id
                && $known->has($row->main_category_id)
            )
                ? (int) $row->main_category_id
                : 0;

            $byParent[$parent][] = $row;
        }

        $out = [];

        $walk = function (int $parent, int $depth, array $path, array $ids) use (&$walk, &$byParent, &$out): void {

            $siblings = $byParent[$parent] ?? [];
            $lastIndex = count($siblings) - 1;

            foreach ($siblings as $index => $row) {
                $id = (int) $row->id;

                if (isset($out[$id])) {
                    continue;
                }

                $nodePath = [...$path, (string) $row->name];
                $nodeIds = [...$ids, $id];

                $out[$id] = [
                    'id' => $id,
                    'name' => (string) $row->name,
                    'code' => filled($row->code ?? null)
                        ? (string) $row->code
                        : null,

                    'parent_id' => $parent ?: null,
                    'depth' => $depth,
                    'path' => $nodePath,
                    'ids' => $nodeIds,

                    'has_next_sibling' => $index < $lastIndex,
                    'has_children' => !empty($byParent[$id]),
                    'ancestor_continuations' => [],
                ];

                $walk(
                    $id,
                    $depth + 1,
                    $nodePath,
                    $nodeIds
                );
            }
        };

        // Build the normal hierarchy.
        $walk(0, 1, [], []);

        // Keep orphaned or circular records visible.
        $unreached = [];

        foreach ($rows as $row) {
            if (!isset($out[(int) $row->id])) {
                $unreached[] = $row;
            }
        }

        if ($unreached !== []) {
            $byParent[0] = [
                ...($byParent[0] ?? []),
                ...$unreached,
            ];

            $walk(0, 1, [], []);
        }

        /*
         * Calculate the final position of every category
         * inside its own subtree.
         */
        $positions = array_flip(array_keys($out));

        $lastPositionByAncestor = [];

        foreach ($out as $id => $node) {
            $position = $positions[$id];

            foreach ($node['ids'] as $ancestorId) {
                $lastPositionByAncestor[$ancestorId] = $position;
            }
        }

        /*
         * Determine whether an ancestor has more rows below
         * the current row.
         */
        foreach ($out as $id => &$node) {
            $currentPosition = $positions[$id];

            foreach (array_slice($node['ids'], 0, -1) as $ancestorId) {

                $node['ancestor_continuations'][] =
                    $currentPosition < $lastPositionByAncestor[$ancestorId];
            }
        }

        unset($node);

        return $out;
    }

    public static function count(): int
    {
        return count(static::nodes());
    }

    public static function depth(int $id): int
    {
        return static::nodes()[$id]['depth'] ?? 1;
    }

    public static function levelLabel(int $depth): string
    {
        return static::LEVEL_LABELS[$depth] ?? "Level {$depth}";
    }

    /** "Education › Primary" for a child sector, null for a top-level sector. */
    public static function parentPath(int $id): ?string
    {
        $path = static::nodes()[$id]['path'] ?? [];

        return count($path) > 1 ? implode(' › ', array_slice($path, 0, -1)) : null;
    }

    /** The category's own code, or the nearest ancestor's when it has none. */
    public static function effectiveCode(int $id): ?string
    {
        $nodes = static::nodes();

        foreach (array_reverse($nodes[$id]['ids'] ?? []) as $ancestor) {
            if (!empty($nodes[$ancestor]['code'])) {
                return strtoupper($nodes[$ancestor]['code']);
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    public static function roots(): array
    {
        return array_values(array_filter(static::nodes(), fn(array $n): bool => $n['depth'] === 1));
    }

    /** @return list<int> */
    public static function orderedIds(): array
    {
        return array_keys(static::nodes());
    }

    /** The category and everything below it, in tree order. @return list<int> */
    public static function subtreeIds(int $id): array
    {
        return array_keys(array_filter(static::nodes(), fn(array $n): bool => in_array($id, $n['ids'], true)));
    }

    /** @return list<int> */
    public static function descendantIds(int $id): array
    {
        return array_values(array_diff(static::subtreeIds($id), [$id]));
    }

    /** @return list<int> */
    public static function idsAtDepth(int $depth): array
    {
        return array_keys(array_filter(static::nodes(), fn(array $n): bool => $n['depth'] === $depth));
    }

    /** Levels in the category's own subtree, itself included (a leaf is 1). */
    public static function subtreeHeight(int $id): int
    {
        $nodes = static::nodes();
        $base = $nodes[$id]['depth'] ?? 1;
        $max = $base;

        foreach (static::descendantIds($id) as $descendant) {
            $max = max($max, $nodes[$descendant]['depth']);
        }

        return $max - $base + 1;
    }

    /**
     * Parent choices for the form, grouped by level, never offering the record itself,
     * its own descendants, or anything that would push the tree past MAX_DEPTH.
     *
     * @return array<string, array<int, string>>
     */
    public static function parentOptions(?int $recordId = null): array
    {
        $blocked = $recordId ? [$recordId, ...static::descendantIds($recordId)] : [];
        $maxParentDepth = static::MAX_DEPTH - ($recordId ? static::subtreeHeight($recordId) : 1);

        $groups = [];

        foreach (static::nodes() as $node) {
            if (in_array($node['id'], $blocked, true) || $node['depth'] > $maxParentDepth) {
                continue;
            }

            $groups[Str::plural(static::levelLabel($node['depth']))][$node['id']] = implode(' › ', $node['path']);
        }

        return $groups;
    }

    /** Server-side guard for the parent field. Returns an error message, or null when valid. */
    public static function validateParent(?int $recordId, int $parentId): ?string
    {
        $nodes = static::nodes();

        if (!isset($nodes[$parentId])) {
            return 'The selected parent does not exist.';
        }

        if ($recordId && ($parentId === $recordId || in_array($parentId, static::descendantIds($recordId), true))) {
            return 'A category cannot be placed inside itself or one of its own sub-categories.';
        }

        $height = $recordId ? static::subtreeHeight($recordId) : 1;

        if ($nodes[$parentId]['depth'] + $height > static::MAX_DEPTH) {
            return 'Categories can only go three levels deep: ' . strtolower(implode(' › ', static::LEVEL_LABELS)) . '.';
        }

        return null;
    }

    /** Restricts the query to the given ids (default: all) and orders it as the tree. */
    public static function scope(Builder $query, ?array $ids = null): Builder
    {
        $ids ??= static::orderedIds();

        if ($ids === []) {
            return $query->whereRaw('1 = 0');
        }

        $list = implode(',', array_map('intval', $ids));

        return $query->whereIn('id', $ids)->orderByRaw("FIELD(id, {$list})");
    }
}
