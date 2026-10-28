<?php

namespace Tests\Feature;

use App\Models\CustomerOrder;
use App\Models\SupportTicket;
use App\Services\Llm\FakeLlmClient;
use App\Services\Llm\LlmClient;
use App\Services\Llm\LlmResponse;
use App\Services\Support\SupportToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupportChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(LlmClient::class, new FakeLlmClient);
    }

    public function test_lookup_order_tool_returns_the_seed_order(): void
    {
        CustomerOrder::query()->create([
            'order_ref' => 'ORD-1001',
            'status' => 'shipped',
            'eta_date' => '2026-10-29',
            'item_summary' => 'Wireless headphones',
        ]);

        $result = app(SupportToolRegistry::class)->execute('lookup_order', ['order_ref' => 'ORD-1001']);

        $this->assertSame(true, $result['ok']);
        $this->assertSame('ORD-1001', $result['order_ref']);
        $this->assertSame('shipped', $result['status']);
    }

    public function test_fake_llm_is_selected_when_the_gemini_key_is_missing(): void
    {
        config(['services.gemini.api_key' => null]);
        $this->app->forgetInstance(LlmClient::class);

        $this->assertInstanceOf(FakeLlmClient::class, app(LlmClient::class));
    }

    public function test_store_hours_are_returned_through_a_tool_call(): void
    {
        $this->postJson('/chat', ['message' => 'Hours?'])
            ->assertOk()
            ->assertJsonPath('messages.1.tool_name', 'store_hours')
            ->assertJsonPath('messages.1.tool_payload.days', 'Monday–Saturday')
            ->assertJsonPath('messages.2.content', 'Our store is open Monday through Saturday, 8:00 AM–6:00 PM, and closed on Sunday.');
    }

    public function test_agent_stops_after_three_tool_rounds(): void
    {
        $client = \Mockery::mock(LlmClient::class);
        $client->shouldReceive('generate')
            ->times(4)
            ->andReturn(...array_fill(0, 4, LlmResponse::toolCall('store_hours', [])));
        $this->app->instance(LlmClient::class, $client);

        $this->postJson('/chat', ['message' => 'Make a few support checks'])
            ->assertOk()
            ->assertJsonCount(5, 'messages')
            ->assertJsonPath('messages.4.content', 'I reached the limit for support actions in one message. Please try a more specific request.');
    }

    public function test_create_ticket_tool_persists_an_open_ticket(): void
    {
        $result = app(SupportToolRegistry::class)->execute('create_ticket', [
            'subject' => 'Broken item',
            'body' => 'The lamp arrived damaged.',
        ]);

        $this->assertSame(true, $result['ok']);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $result['ticket_id'],
            'subject' => 'Broken item',
            'body' => 'The lamp arrived damaged.',
            'status' => 'open',
        ]);
    }

    public function test_guest_can_chat_and_see_the_tool_trace(): void
    {
        CustomerOrder::query()->create([
            'order_ref' => 'ORD-1001',
            'status' => 'shipped',
            'eta_date' => '2026-10-29',
            'item_summary' => 'Wireless headphones',
        ]);

        $this->assertInstanceOf(FakeLlmClient::class, app(LlmClient::class));

        $this->postJson('/chat', ['message' => 'Where is order ORD-1001?'])
            ->assertOk()
            ->assertJsonPath('messages.1.role', 'tool')
            ->assertJsonPath('messages.1.tool_name', 'lookup_order')
            ->assertJsonPath('messages.1.tool_payload.order_ref', 'ORD-1001')
            ->assertJsonMissingPath('messages.1.tool_payload._arguments')
            ->assertJsonPath('messages.2.role', 'assistant')
            ->assertJsonPath('messages.2.content', 'Order ORD-1001 is shipped. Wireless headphones The current estimated delivery date is 2026-10-29.');
    }

    public function test_unknown_order_is_a_graceful_tool_error_not_a_server_error(): void
    {
        $this->postJson('/chat', ['message' => 'Where is order ORD-9999?'])
            ->assertOk()
            ->assertJsonPath('messages.1.role', 'tool')
            ->assertJsonPath('messages.1.tool_payload.ok', false)
            ->assertJsonPath('messages.1.tool_payload.code', 'order_not_found')
            ->assertJsonPath('messages.2.role', 'assistant')
            ->assertJsonPath('messages.2.content', 'I could not find that order reference. Please check it and try again.');
    }

    public function test_guest_message_can_create_a_ticket_through_the_agent(): void
    {
        $response = $this->postJson('/chat', ['message' => 'This is broken']);

        $response->assertOk()
            ->assertJsonPath('messages.1.tool_name', 'create_ticket')
            ->assertJsonPath('messages.1.tool_payload.ok', true);

        $this->assertDatabaseHas('support_tickets', [
            'subject' => 'Customer support request',
            'body' => 'This is broken',
            'status' => 'open',
        ]);
        $this->assertSame(1, SupportTicket::query()->count());
    }
}
