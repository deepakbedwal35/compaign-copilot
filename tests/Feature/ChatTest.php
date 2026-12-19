<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::firstOrFail();
        $this->actingAs($this->admin);
        config(['services.llm.groq.api_key' => 'test', 'services.llm.groq.model' => 'test']);
        Http::preventStrayRequests();
    }

    private function callTool(string $name, array $args = []): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'tool_calls' => [[
            'id' => $name, 'type' => 'function',
            'function' => ['name' => $name, 'arguments' => json_encode((object) $args)],
        ]]]]]];
    }

    private function answer(string $text): array
    {
        return ['choices' => [['message' => ['role' => 'assistant', 'content' => $text]]]];
    }

    public function test_webinar_request_creates_one_unsent_draft(): void
    {
        $event = $this->admin->brand->events()->firstOrFail();
        $ids = $event->attendances()->where('attended', true)->whereNull('reviewed_at')->pluck('participant_id')->all();
        Http::fakeSequence()
            ->push($this->callTool('list_events'))
            ->push($this->callTool('search_participants', ['eventId' => $event->id, 'attended' => true, 'reviewed' => false]))
            ->push($this->callTool('create_campaign_draft', ['name' => 'Feedback', 'subject' => 'Webinar', 'message' => 'Please review.', 'participantIds' => $ids]));
        $this->post('/chat', ['message' => 'Ask webinar attendees who have not reviewed for feedback.'])->assertSessionHas('reply');
        $campaign = $this->admin->brand->campaigns()->sole();
        $this->assertSame('draft', $campaign->status);
        $this->assertEqualsCanonicalizing($ids, $campaign->recipients()->pluck('participant_id')->all());
        $this->assertCount(8, $ids);
        $this->assertSame(0, $campaign->recipients()->whereNotNull('sent_at')->count());
        $this->assertDatabaseCount('tool_calls', 3);
    }

    public function test_clarification_returns_without_creating_a_draft(): void
    {
        Http::fakeSequence()->push($this->answer('Which audience?'));
        $this->post('/chat', ['message' => 'The usual people'])->assertSessionHas('reply', 'Which audience?');
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_stats_call_returns_the_model_answer(): void
    {
        Http::fakeSequence()->push($this->callTool('get_campaign_stats'))->push($this->answer('No campaigns yet.'));
        $this->post('/chat', ['message' => 'Stats?'])->assertSessionHas('reply', 'No campaigns yet.');
        $this->assertDatabaseHas('tool_calls', ['tool' => 'get_campaign_stats', 'user_id' => $this->admin->id]);
    }
}
