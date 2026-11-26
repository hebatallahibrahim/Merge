<?php

namespace App\Crs\Services\ProgramDiscussion;

use App\Crs\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class MentionParser
{
    public const TOKEN_PATTERN = '/@\{user:(\d+)\}/';

    /**
     * @param  list<int>  $mentionedUserIds
     */
    public function tokenize(string $body, array $mentionedUserIds = []): string
    {
        $body = trim($body);
        $ids = collect($mentionedUserIds)
            ->map(fn(mixed $id): int => (int) $id)
            ->filter(fn(int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return $body;
        }

        $users = User::query()
            ->whereIn('id', $ids)
            ->get(['id', 'name'])
            ->keyBy('id');

        foreach ($ids as $id) {
            $user = $users->get($id);
            if ($user === null) {
                continue;
            }

            $token = '@{user:' . $id . '}';
            if (str_contains($body, $token)) {
                continue;
            }

            $needle = '@' . $user->name;
            $position = mb_stripos($body, $needle);
            if ($position === false) {
                $body = rtrim($body) . ' ' . $token;
                continue;
            }

            $body = mb_substr($body, 0, $position)
                . $token
                . mb_substr($body, $position + mb_strlen($needle));
        }

        return $body;
    }

    /**
     * @return list<int>
     */
    public function extractUserIds(string $body): array
    {
        preg_match_all(self::TOKEN_PATTERN, $body, $matches);

        return collect($matches[1] ?? [])
            ->map(fn(string $id): int => (int) $id)
            ->filter(fn(int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, User>|null  $users
     */
    public function render(string $body, ?Collection $users = null): HtmlString
    {
        $ids = $this->extractUserIds($body);
        $users ??= $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->get(['id', 'name'])->keyBy('id');

        $escaped = e($body);
        $rendered = preg_replace_callback(
            '/@\{user:(\d+)\}/',
            function (array $matches) use ($users): string {
                $user = $users->get((int) $matches[1]);
                $name = e($user?->name ?? 'Unknown user');

                return '<span class="pd-mention">@' . $name . '</span>';
            },
            $escaped
        ) ?? $escaped;

        $rendered = str_replace('@{all}', '<span class="pd-mention">@all</span>', $rendered);

        return new HtmlString(nl2br($rendered, false));
    }
}
