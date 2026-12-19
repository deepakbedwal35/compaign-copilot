<?php

namespace Tests\Unit;

use App\Models\Conversation;
use PHPUnit\Framework\TestCase;

class ConversationTest extends TestCase
{
    public function test_failed_lookups_preserve_the_last_confirmed_selection(): void
    {
        $chat = new Conversation;
        $filters = ['eventId' => 7, 'attended' => true, 'reviewed' => false];
        $chat->rememberToolResult('search_participants', $filters, [['id' => 23, 'name' => 'Private name']]);
        $chat->rememberToolResult('create_campaign_draft', [], ['campaign_id' => 12]);
        $chat->rememberToolResult('search_participants', ['eventId' => 99] + $filters, ['error' => 'Unavailable']);
        $chat->rememberToolResult('get_campaign_stats', [], ['found' => false]);

        $this->assertSame(['audience' => $filters, 'campaignId' => 12], $chat->context);
    }
}
