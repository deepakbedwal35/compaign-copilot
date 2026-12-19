<?php

namespace Tests\Feature;

use App\Jobs\SendCampaign;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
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

    public function test_send_it_requires_approval_and_dispatches_once_for_the_selected_campaign(): void
    {
        Queue::fake();
        $campaign = $this->admin->brand->campaigns()->create([
            'name' => 'Feedback', 'subject' => 'Webinar', 'message' => 'How did it go?',
        ]);
        $this->post('/chat', ['message' => 'Send it'])->assertSessionHas('reply', 'Approve a draft first, or use Send on an approved campaign card.');
        Queue::assertNothingPushed();

        $this->post(route('campaigns.approve', $campaign->id))->assertRedirect();
        $this->post('/chat', ['message' => 'Send it!'])->assertRedirect()
            ->assertSessionHas('reply', "Campaign #{$campaign->id} is queued for delivery.");
        $this->post('/chat', ['message' => 'Send it'])->assertSessionHas('reply', 'Approve a draft first, or use Send on an approved campaign card.');
        Queue::assertPushed(SendCampaign::class, 1);
        Queue::assertPushed(SendCampaign::class, fn ($job) => $job->campaignId === $campaign->id && $job->brandId === $this->admin->brand_id);
        $this->assertDatabaseHas('tool_calls', ['tool' => 'send_campaign', 'user_id' => $this->admin->id]);
    }

    public function test_follow_up_includes_prior_turns_only_for_the_same_admin(): void
    {
        Http::fakeSequence()->push($this->answer('Which audience?'))
            ->push($this->answer('Understood.'))->push($this->answer('Hello.'));
        $this->post('/chat', ['message' => 'Draft webinar feedback']);
        $this->post('/chat', ['message' => 'Only attendees']);
        $messages = Http::recorded()[1][0]['messages'];
        $this->assertSame(['Draft webinar feedback', 'Which audience?', 'Only attendees'], array_column(array_slice($messages, 1), 'content'));
        $this->get('/')->assertSeeInOrder(['Draft webinar feedback', 'Which audience?', 'Only attendees', 'Understood.']);

        $other = User::where('id', '!=', $this->admin->id)->firstOrFail();
        $this->actingAs($other)->get('/')->assertDontSee('Draft webinar feedback');
        $this->post('/chat', ['message' => 'Hello']);
        $this->assertCount(2, Http::recorded()[2][0]['messages']);
    }

    public function test_new_chat_starts_empty_and_reopening_restores_only_that_conversation(): void
    {
        Http::fakeSequence()->push($this->answer('Which audience?'))
            ->push($this->answer('Stats reply'))->push($this->answer('Thanks'));
        $this->post('/chat', ['chat' => 'new', 'message' => 'Review request']);
        $first = Conversation::sole();
        $this->patch(route('chats.rename', $first), ['title' => 'Webinar follow-up'])->assertRedirect();
        $this->post('/chat', ['chat' => 'new', 'message' => 'Show stats']);
        $this->assertCount(2, Http::recorded()[1][0]['messages']);
        $this->get('/?chat='.$first->id)->assertSee('Webinar follow-up')->assertSee('Which audience?')->assertDontSee('Stats reply');
        $this->post('/chat', ['chat' => $first->id, 'message' => 'Reviewers']);
        $this->assertSame(['Review request', 'Which audience?', 'Reviewers'],
            array_column(array_slice(Http::recorded()[2][0]['messages'], 1), 'content'));
        $this->actingAs(User::where('id', '!=', $this->admin->id)->firstOrFail());
        $this->get('/?chat='.$first->id)->assertNotFound();
        $this->patch(route('chats.rename', $first), ['title' => 'Other'])->assertNotFound();
        $this->post('/chat', ['chat' => $first->id, 'message' => 'Read'])->assertNotFound();
    }

    public function test_groq_receives_only_five_recent_turns_and_saved_audience(): void
    {
        $event = $this->admin->brand->events()->firstOrFail();
        $filters = ['eventId' => $event->id, 'attended' => true, 'reviewed' => false];
        $sequence = Http::fakeSequence()->push($this->callTool('search_participants', $filters))
            ->push($this->answer('Found eight.'));
        $this->post('/chat', ['message' => 'Original audience request'])->assertRedirect();
        $chat = Conversation::sole();
        $this->assertSame(['audience' => $filters], $chat->context);

        for ($i = 1; $i <= 5; $i++) {
            $sequence->push($this->answer("Reply $i"));
            $this->post('/chat', ['chat' => $chat->id, 'message' => "Question $i"])->assertRedirect();
        }
        $sequence->push($this->answer('Ready.'));
        $this->post('/chat', ['chat' => $chat->id, 'message' => 'Use that audience'])->assertRedirect();
        $messages = Http::recorded()->last()[0]['messages'];
        $this->assertCount(12, $messages);
        $this->assertStringContainsString(json_encode($filters), $messages[0]['content']);
        $this->assertSame('Question 1', $messages[1]['content']);
        $this->assertSame('Reply 5', $messages[10]['content']);
        $this->assertSame('Use that audience', $messages[11]['content']);
        $this->assertStringNotContainsString('Original audience request', json_encode($messages));
        $this->get('/?chat='.$chat->id)->assertSee('Original audience request')->assertSee('Reply 5');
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

    public function test_draft_uses_the_search_results_even_if_the_model_supplies_an_unrelated_id(): void
    {
        $event = $this->admin->brand->events()->firstOrFail();
        $ids = $event->attendances()->where('attended', true)->whereNull('reviewed_at')->pluck('participant_id')->all();
        $unrelatedId = $this->admin->brand->participants()->whereNotIn('id', $ids)->firstOrFail()->id;
        Http::fakeSequence()
            ->push($this->callTool('list_events'))
            ->push($this->callTool('search_participants', ['eventId' => $event->id, 'attended' => true, 'reviewed' => false]))
            ->push($this->callTool('create_campaign_draft', ['name' => 'Feedback', 'subject' => 'Webinar', 'message' => 'Please review.', 'participantIds' => [$unrelatedId]]));
        $this->post('/chat', ['message' => 'Ask webinar attendees who have not reviewed for feedback.'])->assertSessionHas('reply');
        $campaign = $this->admin->brand->campaigns()->where('status', 'draft')->sole();
        $this->assertSame($campaign->id, Conversation::sole()->context['campaignId']);
        $this->assertSame('draft', $campaign->status);
        $this->assertEqualsCanonicalizing($ids, $campaign->recipients()->pluck('participant_id')->all());
        $this->assertCount(8, $ids);
        $this->assertSame(0, $campaign->recipients()->whereNotNull('sent_at')->count());
        $this->assertDatabaseCount('tool_calls', 3);
    }

    public function test_model_cannot_create_a_draft_without_a_current_search(): void
    {
        $args = [
            'name' => 'Feedback', 'subject' => 'Review', 'message' => 'Please review.',
            'participantIds' => [$this->admin->brand->participants()->firstOrFail()->id],
        ];
        Http::fakeSequence()->push($this->callTool('create_campaign_draft', $args))
            ->push($this->answer('Which audience?'));
        $this->post('/chat', ['message' => 'Draft a campaign'])->assertSessionHas('reply', 'Which audience?');
        $this->assertDatabaseMissing('campaigns', ['status' => 'draft']);
        $this->assertDatabaseHas('tool_calls', ['tool' => 'create_campaign_draft']);
    }

    public function test_seeded_campaigns_are_complete_and_repeatable(): void
    {
        $this->seed();
        $this->assertDatabaseCount('brands', 2);
        $this->assertDatabaseCount('campaigns', 2);
        $this->assertDatabaseCount('participants', 48);
        foreach (User::all() as $admin) {
            $campaign = $admin->brand->campaigns()->sole();
            $this->assertSame('sent', $campaign->status);
            $this->assertSame($admin->id, $campaign->approved_by);
            $this->assertTrue($campaign->approved_at->lt($campaign->queued_at));
            $this->assertSame(24, $campaign->recipients()->whereNotNull('sent_at')->count());
            $this->assertEqualsCanonicalizing($admin->brand->participants()->pluck('id')->all(),
                $campaign->recipients()->pluck('participant_id')->all());
        }
    }

    public function test_clarification_returns_without_creating_a_draft(): void
    {
        Http::fakeSequence()->push($this->answer('Which audience?'));
        $this->post('/chat', ['message' => 'The usual people'])->assertSessionHas('reply', 'Which audience?');
        $this->assertDatabaseCount('campaigns', 2);
    }

    public function test_stats_call_returns_the_model_answer(): void
    {
        Http::fakeSequence()->push($this->callTool('get_campaign_stats'))->push($this->answer('24 of 24 delivered.'));
        $this->post('/chat', ['message' => 'Stats?'])->assertSessionHas('reply', '24 of 24 delivered.');
        $this->assertDatabaseHas('tool_calls', ['tool' => 'get_campaign_stats', 'user_id' => $this->admin->id]);
    }
}
