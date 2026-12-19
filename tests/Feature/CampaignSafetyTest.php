<?php

namespace Tests\Feature;

use App\Agent\CampaignTools;
use App\Jobs\SendCampaign;
use App\Models\Campaign;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CampaignSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $other;

    private CampaignTools $tools;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin1@example.com')->firstOrFail();
        $this->other = User::where('email', 'admin2@example.com')->firstOrFail();
        $this->tools = new CampaignTools;
        $this->actingAs($this->admin);
        Http::preventStrayRequests();
    }

    private function draft(): Campaign
    {
        $ids = $this->admin->brand->participants()->orderBy('id')->limit(2)->pluck('id')->all();
        $result = $this->tools->createCampaignDraft($this->admin, 'Feedback', 'Private subject', 'Please review', $ids);

        return Campaign::findOrFail($result['campaign_id']);
    }

    public function test_preview_and_approval_survive_a_new_login(): void
    {
        Queue::fake();
        $campaign = $this->draft();
        $chat = new Conversation;
        $chat->user_id = $this->admin->id;
        $chat->brand_id = $this->admin->brand_id;
        $chat->title = 'Feedback';
        $chat->save();
        $page = $this->get('/')->assertOk()->assertSee('Recipients (2)');
        foreach ($campaign->recipients as $recipient) {
            $page->assertSee($recipient->participant->name);
        }
        $this->post(route('campaigns.approve', $campaign), ['chat' => $chat->id])->assertRedirect();
        $this->assertSame($this->admin->id, $campaign->refresh()->approved_by);
        $this->assertNotNull($campaign->approved_at);
        $this->post('/logout');
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'demo-password'])->assertRedirect('/');
        $this->get('/')->assertSee("Send campaign #{$campaign->id}")->assertSee('Approved by '.$this->admin->name);
        $this->post('/chat', ['message' => 'Send it', 'chat' => $chat->id])->assertSessionHas('reply', "Campaign #{$campaign->id} is queued for delivery.");
        $this->get('/')->assertSee('Queued')->assertDontSee("Send campaign #{$campaign->id}");
        Queue::assertPushed(SendCampaign::class, 1);
    }

    public function test_two_approvals_require_a_choice_and_each_can_be_queued_once(): void
    {
        Queue::fake();
        $first = $this->draft();
        $second = $this->draft();
        foreach ([$first, $second] as $campaign) {
            $this->post(route('campaigns.approve', $campaign))->assertRedirect();
        }
        $this->post('/chat', ['message' => 'Send it'])->assertSessionHas('reply', fn ($reply) => str_contains($reply, 'Which approved campaign'));
        Queue::assertNothingPushed();
        foreach ([$first, $first, $second] as $campaign) {
            $this->post('/chat', ['message' => "Send #{$campaign->id}"])->assertRedirect();
        }
        Queue::assertPushed(SendCampaign::class, 2);
        $this->assertNotNull($first->refresh()->queued_at);
        $this->assertNotNull($second->refresh()->queued_at);
    }

    public function test_database_queue_processes_a_campaign_and_a_repeat_job_only_once(): void
    {
        config(['queue.default' => 'database']);
        $campaign = $this->draft();
        $this->post(route('campaigns.approve', $campaign))->assertRedirect();
        $this->post('/chat', ['message' => "Send #{$campaign->id}"])->assertRedirect();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('approved', $campaign->refresh()->status);
        $this->artisan('queue:work', ['database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame('sent', $campaign->refresh()->status);
        $delivered = $campaign->recipients()->whereNotNull('sent_at')->pluck('sent_at', 'participant_id')->toArray();
        $this->assertCount(2, $delivered);

        $this->travel(1)->minute();
        SendCampaign::dispatch($campaign->id, $campaign->brand_id);
        $this->artisan('queue:work', ['database', '--once' => true, '--sleep' => 0])->assertExitCode(0);
        $this->assertEquals($delivered, $campaign->recipients()->pluck('sent_at', 'participant_id')->toArray());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_final_job_failure_allows_the_admin_to_retry(): void
    {
        Queue::fake();
        $campaign = $this->draft();
        $this->post(route('campaigns.approve', $campaign));
        $this->tools->sendCampaign($this->admin, $campaign->id);
        $job = new SendCampaign($campaign->id, $this->admin->brand_id);
        $job->failed(new \RuntimeException('Worker failed'));
        $this->assertNull($campaign->refresh()->queued_at);
        $this->assertTrue($this->tools->sendCampaign($this->admin, $campaign->id)['queued']);
        Queue::assertPushed(SendCampaign::class, 2);
    }

    public function test_retry_preserves_original_delivery_timestamps_and_unapproved_jobs_do_nothing(): void
    {
        $campaign = $this->draft();
        $job = new SendCampaign($campaign->id, $campaign->brand_id);
        $job->handle();
        $this->assertSame('draft', $campaign->refresh()->status);
        $this->assertSame(0, $campaign->recipients()->whereNotNull('sent_at')->count());
        $this->post(route('campaigns.approve', $campaign));
        $job->handle();
        $this->assertSame('sent', $campaign->refresh()->status);
        $before = $campaign->recipients()->orderBy('id')->pluck('sent_at', 'participant_id')->toArray();
        $this->assertCount(2, array_filter($before));
        $this->travel(5)->minutes();
        $job->handle();
        $this->assertEquals($before, $campaign->recipients()->orderBy('id')->pluck('sent_at', 'participant_id')->toArray());
    }

    public function test_another_brand_cannot_preview_approve_inspect_or_send(): void
    {
        Queue::fake();
        $campaign = $this->draft();
        $this->actingAs($this->other)->get('/')->assertDontSee('Private subject')
            ->assertDontSee($campaign->recipients->first()->participant->name);
        $this->post(route('campaigns.approve', $campaign))->assertNotFound();
        $this->assertSame('draft', $campaign->refresh()->status);
        $this->actingAs($this->admin)->post(route('campaigns.approve', $campaign))->assertRedirect();
        $this->assertSame(['found' => false], $this->tools->getCampaignStats($this->other, $campaign->id));
        $this->actingAs($this->other)->post('/chat', ['message' => "Send #{$campaign->id}"]);
        Queue::assertNothingPushed();
        (new SendCampaign($campaign->id, $this->other->brand_id))->handle();
        $this->assertSame('approved', $campaign->refresh()->status);
        $this->assertNull($campaign->queued_at);
    }

    public function test_foreign_events_and_mixed_recipient_lists_are_rejected(): void
    {
        $foreign = $this->other->brand;
        $result = $this->tools->run($this->admin, 'search_participants', [
            'eventId' => $foreign->events()->firstOrFail()->id, 'attended' => true,
        ]);
        $this->assertArrayHasKey('error', $result);
        $draft = $this->tools->run($this->admin, 'create_campaign_draft', [
            'name' => 'Mixed', 'subject' => 'Hello', 'message' => 'Welcome',
            'participantIds' => [$this->admin->brand->participants()->first()->id, $foreign->participants()->first()->id],
        ]);
        $this->assertArrayHasKey('error', $draft);
        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_unfiltered_attendance_search_returns_only_ids_to_groq(): void
    {
        config(['services.llm.groq.api_key' => 'test', 'services.llm.groq.model' => 'test']);
        $args = ['eventId' => $this->admin->brand->events()->firstOrFail()->id, 'attended' => true];
        Http::fakeSequence()->push(['choices' => [['message' => ['role' => 'assistant', 'tool_calls' => [[
            'id' => 'lookup', 'type' => 'function',
            'function' => ['name' => 'search_participants', 'arguments' => json_encode($args)],
        ]]]]]])->push(['choices' => [['message' => ['role' => 'assistant', 'content' => '16 attendees.']]]]);
        $this->post('/chat', ['message' => 'How many attended the webinar?'])->assertSessionHas('reply', '16 attendees.');
        $request = Http::recorded()[1][0];
        $messages = $request['messages'];
        $rows = json_decode(end($messages)['content'], true);
        $this->assertCount(16, $rows);
        foreach ($rows as $row) {
            $this->assertSame(['id'], array_keys($row));
        }
        $this->assertSame($args, Conversation::sole()->context['audience']);
        $this->assertSame(['eventId', 'attended'], $request['tools'][1]['function']['parameters']['required']);
    }
}
