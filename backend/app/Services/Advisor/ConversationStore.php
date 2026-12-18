<?php

namespace App\Services\Advisor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Historia czatu w pamięci podręcznej, nie w bazie (Z9). Wygasa bezwzględnie 24 h po otwarciu rozmowy (NFR-DAN-04),
 * odświeżanie zapisu nie przedłuża tego terminu. Klucz sesji to 40 losowych znaków szesnastkowych (tajny identyfikator rozmowy).
 */
class ConversationStore
{
    public const ID_PATTERN = '[a-f0-9]{40}';

    /** @return array{id: string, expiresAt: int, messages: list<array<string, mixed>>} */
    public function create(): array
    {
        $record = [
            'id' => bin2hex(random_bytes(20)),
            'expiresAt' => CarbonImmutable::now()->addHours((int) config('advisor.history_ttl_hours'))->getTimestamp(),
            'messages' => [],
        ];
        $this->save($record);

        return $record;
    }

    /** @return array{id: string, expiresAt: int, messages: list<array<string, mixed>>}|null */
    public function find(string $id): ?array
    {
        $record = Cache::get($this->key($id));

        return is_array($record) && $record['expiresAt'] > CarbonImmutable::now()->getTimestamp() ? $record : null;
    }

    /** @param array{id: string, expiresAt: int, messages: list<array<string, mixed>>} $record */
    public function save(array $record): void
    {
        $limit = (int) config('advisor.history_limit');
        $record['messages'] = array_slice($record['messages'], -$limit);

        Cache::put($this->key($record['id']), $record, CarbonImmutable::createFromTimestamp($record['expiresAt']));
    }

    private function key(string $id): string
    {
        return 'advisor:conversation:'.$id;
    }
}
