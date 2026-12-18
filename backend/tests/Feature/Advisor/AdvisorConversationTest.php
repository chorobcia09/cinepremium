<?php

namespace Tests\Feature\Advisor;

use App\Contracts\Llm\LlmChunk;
use App\Events\AdvisorChatOpened;
use App\Events\AdvisorRecommendationClicked;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Support\BuildsOrders;
use Tests\Support\TalksToAdvisor;
use Tests\TestCase;

/** PSPEC 3.0: OTWARCIE CZATU, RESET ROZMOWY, KLIKNIĘCIE REKOMENDACJI; FR-AI-01, FR-AI-04, FR-AI-06, Z9, NFR-DAN-04. */
class AdvisorConversationTest extends TestCase
{
    use BuildsOrders, RefreshDatabase, TalksToAdvisor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
    }

    public function test_opening_a_chat_returns_the_ai_notice_and_fires_the_open_event(): void
    {
        Event::fake([AdvisorChatOpened::class]);

        $response = $this->postJson('/api/advisor/sessions')->assertCreated()
            ->assertJsonPath('data.expiresAt', '2027-03-11T12:00:00Z')
            ->assertJsonPath('data.messages', [])
            ->assertJsonStructure(['data' => ['sessionId', 'expiresAt', 'notice', 'greeting', 'messages']]);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', $response->json('data.sessionId'));
        $notice = $response->json('data.notice');
        $this->assertStringContainsString('sztuczn', $notice);                                  // FR-AI-01: rozmowa z AI
        $this->assertStringContainsString('zewnętrznemu dostawcy', $notice);                    // NFR-DAN-02: przekazywanie pytań dostawcy
        $this->assertStringContainsString('bez danych identyfikujących', $notice);
        $this->assertStringContainsString('24 godzin', $notice);
        Event::assertDispatched(AdvisorChatOpened::class, fn ($e) => $e->sessionId === $response->json('data.sessionId'));
    }

    public function test_guests_and_clients_get_separate_unguessable_conversations(): void
    {
        $guest = $this->openSession();
        $this->actingAsClient();
        $client = $this->openSession();

        $this->assertNotSame($guest, $client);
        $this->getJson("/api/advisor/sessions/{$guest}")->assertOk();
        $this->getJson("/api/advisor/sessions/{$client}")->assertOk();
    }

    public function test_unknown_malformed_and_expired_conversations_return_404(): void
    {
        $this->getJson('/api/advisor/sessions/'.str_repeat('a', 40))->assertNotFound()
            ->assertJsonPath('message', 'Rozmowa wygasła lub nie istnieje. Rozpocznij nową.');
        $this->getJson('/api/advisor/sessions/za-krotki')->assertNotFound();
        $this->deleteJson('/api/advisor/sessions/'.str_repeat('b', 40))->assertNotFound();
        $this->say(str_repeat('c', 40), 'Cześć')->assertNotFound();
    }

    public function test_history_expires_24_hours_after_opening_and_activity_does_not_extend_it(): void
    {
        $id = $this->openSession();

        $this->travel(23)->hours();
        $this->say($id, 'komedia na wieczór')->assertOk()->streamedContent();   // aktywność tuż przed końcem
        $this->getJson("/api/advisor/sessions/{$id}")->assertOk()->assertJsonCount(2, 'data.messages');

        $this->travel(61)->minutes();                                      // 24 h 1 min od otwarcia
        $this->getJson("/api/advisor/sessions/{$id}")->assertNotFound();   // NFR-DAN-04: najwyżej 24 h, bez przedłużania
        $this->say($id, 'jeszcze jedna')->assertNotFound();
    }

    public function test_reset_clears_the_history_and_the_model_no_longer_sees_it(): void
    {
        $this->playingMovie('Orbita 9', 'Sci-Fi', 8.4, ['2027-03-11 18:00:00']);
        $id = $this->openSession();
        $this->say($id, 'lubię sci-fi')->assertOk()->streamedContent();
        $this->getJson("/api/advisor/sessions/{$id}")->assertJsonCount(2, 'data.messages');

        $this->deleteJson("/api/advisor/sessions/{$id}")->assertOk()->assertJsonPath('message', 'Rozmowa została zresetowana.');

        $this->getJson("/api/advisor/sessions/{$id}")->assertOk()->assertJsonPath('data.messages', []);   // identyfikator nadal ważny
        $this->say($id, 'cześć')->assertOk()->streamedContent();
        $request = end($this->llm()->requests);
        $this->assertSame([['role' => 'user', 'text' => 'cześć']], $request->messages);                  // FR-AI-06: nic ze starej rozmowy
    }

    public function test_opening_conversations_is_limited_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/advisor/sessions')->assertCreated();
        }

        $this->postJson('/api/advisor/sessions')->assertStatus(429);
    }

    // ---- kliknięcie rekomendacji ------------------------------------------------------

    public function test_click_counts_only_recommendations_from_this_conversation(): void
    {
        Event::fake([AdvisorRecommendationClicked::class]);
        $movie = $this->playingMovie('Orbita 9', 'Sci-Fi', 8.4, ['2027-03-11 18:00:00']);
        $screeningId = $movie->screenings()->value('id');
        $this->llm()->script([LlmChunk::text('Polecam Orbitę. '), LlmChunk::recommendation($screeningId, 'Świetne sci-fi.')]);
        $id = $this->openSession();
        $other = $this->openSession();
        $this->say($id, 'sci-fi')->assertOk()->streamedContent();

        $this->postJson("/api/advisor/sessions/{$id}/clicks", ['screeningId' => $screeningId])->assertOk()->assertJsonPath('message', 'Zapisano kliknięcie.');
        Event::assertDispatched(AdvisorRecommendationClicked::class, fn ($e) => $e->sessionId === $id && $e->screeningId === $screeningId);

        $this->postJson("/api/advisor/sessions/{$id}/clicks", ['screeningId' => $screeningId + 999])->assertUnprocessable()   // nie była rekomendowana
            ->assertJsonPath('message', 'Ta rekomendacja nie pochodzi z tej rozmowy.');
        $this->postJson("/api/advisor/sessions/{$other}/clicks", ['screeningId' => $screeningId])->assertUnprocessable();     // inna rozmowa
        $this->postJson("/api/advisor/sessions/{$id}/clicks", [])->assertUnprocessable()->assertJsonValidationErrors(['screeningId']);
        $this->postJson('/api/advisor/sessions/'.str_repeat('d', 40).'/clicks', ['screeningId' => 1])->assertNotFound();
        Event::assertDispatchedTimes(AdvisorRecommendationClicked::class, 1);
    }

    public function test_the_conversation_never_touches_the_account_of_a_logged_in_client(): void
    {
        $user = User::factory()->create(['first_name' => 'Zenobiusz', 'last_name' => 'Wyjątkowski', 'email' => 'zenobiusz.wyjatkowski@example.com']);
        $this->actingAsClient($user);
        $id = $this->openSession();

        $this->say($id, 'jaki film polecasz?')->assertOk()->streamedContent();

        $sent = json_encode(end($this->llm()->requests), JSON_UNESCAPED_UNICODE);
        foreach (['Zenobiusz', 'Wyjątkowski', 'zenobiusz.wyjatkowski@example.com', (string) $user->id.'"'] as $personal) {
            $this->assertStringNotContainsString($personal, $sent);          // NFR-DAN-04
        }
        $this->assertStringNotContainsString('Zenobiusz', json_encode($this->getJson("/api/advisor/sessions/{$id}")->json()));
    }
}
