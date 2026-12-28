<?php

namespace App\Services;

use App\Enums\EntryType;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Encontra a categoria de um lançamento pelo nome informado, pelo histórico ou pelo texto. */
class SuggestEntryCategory
{
    private const HISTORY_SIZE = 500;

    private const CONFIDENCE = 0.8;

    private const IGNORED_WORDS = ['para', 'pra', 'por', 'com', 'uma', 'uns', 'umas', 'meu', 'minha', 'dos', 'das', 'nos', 'nas'];

    /** Nome exato ou abreviação que combine com uma única categoria, sem diferenciar acentos. */
    public function named(Workspace $workspace, EntryType $type, string $name): ?Category
    {
        $key = fn (string $value) => str_replace(' ', '', $this->plain($value));
        $wanted = $key($name);
        if ($wanted === '') {
            return null;
        }
        $categories = $this->categories($workspace, $type);
        $exact = $categories->filter(fn ($category) => $key($category->name) === $wanted);
        $matches = $exact->isNotEmpty() ? $exact : $categories->filter(fn ($category) => str_starts_with($key($category->name), $wanted));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function forDescription(Workspace $workspace, EntryType $type, string $description): ?Category
    {
        $description = $this->plain($description);
        if ($description === '') {
            return null;
        }
        $categories = $this->categories($workspace, $type);
        // O alterado por último vem primeiro, para uma correção valer nos próximos lançamentos.
        $history = $workspace->entries()->where('type', $type->value)->whereIn('category_id', $categories->modelKeys())
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(self::HISTORY_SIZE)
            ->get(['description', 'category_id'])
            ->map(fn ($entry) => ['text' => $this->plain($entry->description), 'category_id' => $entry->category_id]);

        $categoryId = $history->firstWhere('text', $description)['category_id']
            ?? $this->mentioned($categories, $description)
            ?? $this->byMainWord($history, $description);

        return $categoryId ? $categories->find($categoryId) : null;
    }

    private function categories(Workspace $workspace, EntryType $type): Collection
    {
        return $workspace->categories()->where('type', $type->value)->orderBy('name')->get();
    }

    private function mentioned(Collection $categories, string $description): ?int
    {
        $matches = $categories->filter(fn ($category) => $this->plain($category->name) !== ''
            && str_contains(" $description ", ' '.$this->plain($category->name).' '));

        return $matches->count() === 1 ? $matches->first()->id : null;
    }

    /** A primeira palavra relevante decide, desde que o histórico dela aponte quase sempre para a mesma categoria. */
    private function byMainWord(Collection $history, string $description): ?int
    {
        $word = collect(explode(' ', $description))
            ->first(fn ($word) => strlen($word) >= 3 && ! is_numeric($word) && ! in_array($word, self::IGNORED_WORDS, true));
        if (! $word) {
            return null;
        }
        $related = $history->filter(fn ($entry) => str_contains(" {$entry['text']} ", " $word "));
        $counts = $related->countBy('category_id')->sortDesc();

        return $related->isNotEmpty() && $counts->first() / $related->count() >= self::CONFIDENCE ? (int) $counts->keys()->first() : null;
    }

    private function plain(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($value))));
    }
}
