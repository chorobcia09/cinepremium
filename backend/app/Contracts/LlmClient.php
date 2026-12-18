<?php

namespace App\Contracts;

use App\Contracts\Llm\LlmChunk;
use App\Contracts\Llm\LlmRequest;

/**
 * Adapter dostawcy modelu językowego (NFR-ROZ-01): jedyne miejsce komunikacji z dostawcą AI.
 * Błąd dostawcy lub brak odpowiedzi oznacza wyjątek (przed pierwszym fragmentem albo w trakcie strumienia);
 * serwis zamienia go na komunikat o niedostępności z odesłaniem do wyszukiwarki repertuaru (NFR-NIE-07).
 * Implementacje nie mogą logować treści zapytania ani odpowiedzi (NFR-DAN-04).
 */
interface LlmClient
{
    /** @return iterable<LlmChunk> */
    public function stream(LlmRequest $request): iterable;
}
