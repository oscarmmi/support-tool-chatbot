<?php

namespace App\Http\Controllers;

use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Services\Support\SupportAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        $session = $this->sessionFor($request);

        return Inertia::render('Chat', [
            'messages' => $session->messages()->get()->map(fn (ChatMessage $message): array => $this->messageData($message)),
        ]);
    }

    public function send(Request $request, SupportAgent $agent): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);
        $session = $this->sessionFor($request);
        $previousMessageId = $session->messages()->max('id') ?? 0;
        $agent->reply($session, $validated['message']);

        $messages = $session->messages()
            ->where('id', '>', $previousMessageId)
            ->get()
            ->map(fn (ChatMessage $message): array => $this->messageData($message));

        return response()->json(['messages' => $messages]);
    }

    private function sessionFor(Request $request): ChatSession
    {
        return ChatSession::query()->firstOrCreate(['session_key' => $request->session()->getId()]);
    }

    /** @return array<string, mixed> */
    private function messageData(ChatMessage $message): array
    {
        $storedPayload = $message->getAttribute('tool_payload');
        $payload = null;

        if (is_array($storedPayload)) {
            $payload = [];
            foreach ($storedPayload as $key => $value) {
                if (is_string($key) && $key !== '_arguments') {
                    $payload[$key] = $value;
                }
            }
        }

        return [
            'id' => $message->id,
            'role' => $message->role,
            'content' => $message->content,
            'tool_name' => $message->tool_name,
            'tool_payload' => $payload,
        ];
    }
}
