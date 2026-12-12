<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExternalReadingService
{
    public const MAX_TOTAL = 100;

    public function __construct(private BibleReferenceService $reference) {}

    /** @return array<string, array{total:int, chapters:list<int>}> */
    public function saved(User $user): array
    {
        $json = DB::table('external_readings')->where('user_id', $user->id)->value('coverage');

        return $json === null ? [] : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Keep extended Esther and Daniel chapters independent so switching collections
     * never credits unseen chapters or discards previously supplied coverage.
     *
     * @return array<string, array{name:string,start:int,end:int,total:int,chapters:list<int>}>
     */
    public function sections(User $user, array $saved): array
    {
        $books = $this->reference->listBibleBooks(locale: app()->getLocale(), includeDeuterocanonical: $user->includesDeuterocanonicalBooks());
        $sections = [];
        foreach ($books as $book) {
            $id = $book['id'];
            $base = $this->reference->validateBookId($id) ? $this->reference->getBookChapterCount($id) : $book['chapters'];
            $ranges = [1 => $base];
            if ($base < $book['chapters']) {
                $ranges[$base + 1] = $book['chapters'];
            }

            foreach ($ranges as $start => $end) {
                $key = "{$id}:{$start}";
                $sections[$key] = [
                    'name' => $book['name'], 'start' => $start, 'end' => $end,
                    ...($saved[$key] ?? ['total' => 0, 'chapters' => []]),
                ];
            }
        }

        return $sections;
    }

    public function revision(User $user, array $saved): string
    {
        ksort($saved);

        return hash_hmac('sha256', json_encode([$user->id, $user->includesDeuterocanonicalBooks(), $saved], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** Replace only the visible sections while holding the account lock. */
    public function replace(User $user, string $revision, array $entries): bool
    {
        $saved = $this->saved($user);
        $sections = $this->sections($user, $saved);
        $next = $saved;
        if (array_diff_key($sections, $entries) || array_diff_key($entries, $sections)) {
            throw ValidationException::withMessages(['entries' => __('external.collection')]);
        }

        foreach ($sections as $key => $section) {
            $total = (int) $entries[$key]['total'];
            $chapters = array_map('intval', $entries[$key]['chapters']);
            sort($chapters);
            if ($chapters && (min($chapters) < $section['start'] || max($chapters) > $section['end']
                || count(array_unique($chapters)) !== count($chapters)
                || count($chapters) === $section['end'] - $section['start'] + 1)) {
                throw ValidationException::withMessages(['entries' => __('external.chapters', ['book' => $section['name']])]);
            }
            if ($total || $chapters) {
                $next[$key] = compact('total', 'chapters');
            } else {
                unset($next[$key]);
            }
        }

        if ($next == $saved) {
            return false;
        }
        if (! hash_equals($this->revision($user, $saved), $revision)) {
            throw ValidationException::withMessages(['revision' => __('external.conflict')]);
        }

        DB::table('external_readings')->updateOrInsert(
            ['user_id' => $user->id], ['coverage' => json_encode($next, JSON_THROW_ON_ERROR)]
        );

        return true;
    }
}
