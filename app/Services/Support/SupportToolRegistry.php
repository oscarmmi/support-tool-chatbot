<?php

namespace App\Services\Support;

use App\Models\CustomerOrder;
use App\Models\SupportTicket;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

class SupportToolRegistry
{
    /**
     * Strict JSON-schema tool descriptions shared with the LLM and documented in README.
     *
     * @return array<int, array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function definitions(): array
    {
        return [
            [
                'name' => 'lookup_order',
                'description' => 'Look up a demo customer order by its exact order reference.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => ['order_ref' => ['type' => 'string', 'description' => 'Order reference such as ORD-1001.']],
                    'required' => ['order_ref'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'create_ticket',
                'description' => 'Create an open support ticket for a customer issue.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'subject' => ['type' => 'string', 'description' => 'Short ticket subject.'],
                        'body' => ['type' => 'string', 'description' => 'Details of the customer issue.'],
                        'order_ref' => ['type' => 'string', 'description' => 'Related order reference, if known.'],
                    ],
                    'required' => ['subject', 'body'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'store_hours',
                'description' => 'Return the store opening hours and weekly closure day.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => new \stdClass,
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(string $name, array $arguments): array
    {
        return match ($name) {
            'lookup_order' => $this->hasOnlyArguments($arguments, ['order_ref'])
                ? $this->lookupOrder($arguments)
                : $this->invalidArguments(),
            'create_ticket' => $this->hasOnlyArguments($arguments, ['subject', 'body', 'order_ref'])
                ? $this->createTicket($arguments)
                : $this->invalidArguments(),
            'store_hours' => $arguments === []
                ? ['ok' => true, 'days' => 'Monday–Saturday', 'opens_at' => '08:00', 'closes_at' => '18:00', 'closed' => 'Sunday']
                : $this->invalidArguments(),
            default => ['ok' => false, 'code' => 'unknown_tool', 'message' => 'That support action is not available.'],
        };
    }

    /** @param array<string, mixed> $arguments
     * @param  array<int, string>  $allowed
     */
    private function hasOnlyArguments(array $arguments, array $allowed): bool
    {
        return array_diff(array_keys($arguments), $allowed) === [];
    }

    /** @return array{ok: false, code: string, message: string} */
    private function invalidArguments(): array
    {
        return ['ok' => false, 'code' => 'invalid_arguments', 'message' => 'The tool arguments did not match the required schema.'];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function lookupOrder(array $arguments): array
    {
        $validator = Validator::make($arguments, [
            'order_ref' => ['required', 'string', 'max:32'],
        ]);

        if ($validator->fails()) {
            return ['ok' => false, 'code' => 'invalid_arguments', 'message' => 'Please provide a valid order reference.'];
        }

        $order = CustomerOrder::query()->where('order_ref', strtoupper($arguments['order_ref']))->first();

        if (! $order) {
            return ['ok' => false, 'code' => 'order_not_found', 'message' => 'I could not find that order reference. Please check it and try again.'];
        }

        return [
            'ok' => true,
            'order_ref' => $order->order_ref,
            'status' => $order->status,
            'eta_date' => $order->eta_date ? CarbonImmutable::parse($order->eta_date)->toDateString() : null,
            'item_summary' => $order->item_summary,
        ];
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function createTicket(array $arguments): array
    {
        $validator = Validator::make($arguments, [
            'subject' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:4000'],
            'order_ref' => ['nullable', 'string', 'max:32', 'exists:customer_orders,order_ref'],
        ]);

        if ($validator->fails()) {
            return ['ok' => false, 'code' => 'invalid_arguments', 'message' => 'I could not open that ticket because some details were missing or invalid.'];
        }

        $ticket = SupportTicket::query()->create([
            'subject' => $arguments['subject'],
            'body' => $arguments['body'],
            'order_ref' => $arguments['order_ref'] ?? null,
            'status' => 'open',
        ]);

        return ['ok' => true, 'ticket_id' => $ticket->id, 'status' => $ticket->status, 'subject' => $ticket->subject];
    }
}
