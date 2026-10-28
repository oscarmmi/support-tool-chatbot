<?php

namespace App\Services\Llm;

class FakeLlmClient implements LlmClient
{
    /**
     * @param  array<int, array{role: string, content: string, id?: int, tool_name?: ?string, tool_payload?: ?array<string, mixed>}>  $messages
     * @param  array<int, array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     */
    public function generate(array $messages, array $tools): LlmResponse
    {
        $history = collect($messages);
        $latestUser = $history->where('role', 'user')->last();
        $message = strtolower((string) ($latestUser['content'] ?? ''));
        $latestTool = $history->where('role', 'tool')->last();

        if ($latestTool && isset($latestTool['id'], $latestUser['id']) && $latestTool['id'] > $latestUser['id']) {
            return LlmResponse::text($this->summarizeToolResult($latestTool));
        }

        if (preg_match('/\b(ord-[a-z0-9-]+)\b/i', $message, $matches) === 1
            && preg_match('/\b(order|track|tracking|where|shipped|delivery|package)\b/i', $message) === 1) {
            return LlmResponse::toolCall('lookup_order', ['order_ref' => strtoupper($matches[1])]);
        }

        if (preg_match('/\b(hour|hours|open|opening|close|closing)\b/i', $message) === 1) {
            return LlmResponse::toolCall('store_hours', []);
        }

        if (preg_match('/\b(broken|issue|problem|wrong|damaged|ticket|help|complaint)\b/i', $message) === 1) {
            return LlmResponse::toolCall('create_ticket', [
                'subject' => 'Customer support request',
                'body' => trim((string) ($latestUser['content'] ?? '')),
            ]);
        }

        return LlmResponse::text('I can check an order, share our store hours, or open a support ticket. What can I help you with?');
    }

    /** @param array<string, mixed> $toolMessage */
    private function summarizeToolResult(array $toolMessage): string
    {
        $payload = $toolMessage['tool_payload'] ?? [];

        if (($payload['ok'] ?? false) !== true) {
            return (string) ($payload['message'] ?? 'I could not complete that request. Please check the details and try again.');
        }

        return match ($toolMessage['tool_name'] ?? '') {
            'lookup_order' => sprintf(
                'Order %s is %s. %s The current estimated delivery date is %s.',
                $payload['order_ref'] ?? 'your order',
                $payload['status'] ?? 'being processed',
                $payload['item_summary'] ?? '',
                $payload['eta_date'] ?? 'not available',
            ),
            'store_hours' => 'Our store is open Monday through Saturday, 8:00 AM–6:00 PM, and closed on Sunday.',
            'create_ticket' => sprintf('I opened support ticket %s for you. Our team will follow up soon.', $payload['ticket_id'] ?? ''),
            default => 'I completed that support request.',
        };
    }
}
