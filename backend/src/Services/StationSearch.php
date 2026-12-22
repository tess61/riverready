<?php
declare(strict_types=1);

namespace RiverReady\Services;

// Searches our cached copy of the EA station list locally (EA's own ?search= can take ~30s).
// Case-insensitive; best matches first: label starts with term, label contains it, then town/river/reference.
final class StationSearch
{
    /** @param list<array> $stations normalised stations  @return list<array> */
    public static function filter(array $stations, string $term, int $limit): array
    {
        $needle = strtolower(trim($term));
        $hits = [];
        foreach ($stations as $s) {
            $score = self::score($s, $needle);
            if ($score !== null) {
                $hits[] = [$score, strtolower((string) $s['label']), $s];
            }
        }
        // Lower score = better match; ties sorted alphabetically by label.
        usort($hits, static fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        return array_column(array_slice($hits, 0, $limit), 2);
    }

    private static function score(array $s, string $needle): ?int
    {
        $label = strtolower((string) ($s['label'] ?? ''));
        if (str_starts_with($label, $needle)) {
            return 0;
        }
        if (str_contains($label, $needle)) {
            return 1;
        }
        foreach (['town', 'river', 'reference'] as $field) {
            if (str_contains(strtolower((string) ($s[$field] ?? '')), $needle)) {
                return 2;
            }
        }
        return null;
    }
}
