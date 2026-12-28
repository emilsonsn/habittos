<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Normalizer;

class FilterEntries
{
    public function handle(Collection $entries, array $categories = [], string $search = ''): Collection
    {
        if ($categories !== []) {
            $selected = array_map('strval', $categories);
            $entries = $entries->filter(fn ($entry) => in_array(
                $entry->category_id === null ? 'uncategorized' : (string) $entry->category_id,
                $selected,
                true,
            ));
        }

        $search = trim($search);
        if ($search !== '') {
            $withoutAccents = fn (string $value): string => preg_replace(
                '/\p{Mn}/u', '', Normalizer::normalize($value, Normalizer::FORM_D) ?: $value,
            ) ?? $value;
            $search = $withoutAccents($search);
            $entries = $entries->filter(fn ($entry) => collect([
                $entry->description, $entry->category?->name ?? 'Sem categoria', $entry->notes ?? '',
            ])->contains(fn ($field) => Str::contains($withoutAccents($field), $search, ignoreCase: true)));
        }

        return $entries->values();
    }
}
