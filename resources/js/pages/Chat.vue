<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

type ChatMessage = {
    id: number;
    role: 'user' | 'assistant' | 'tool';
    content: string;
    tool_name: string | null;
    tool_payload: Record<string, unknown> | null;
};

const props = defineProps<{ messages: ChatMessage[] }>();
const messages = ref<ChatMessage[]>([...props.messages]);
const draft = ref('');
const busy = ref(false);
const error = ref('');
const transcript = ref<HTMLElement | null>(null);
const suggestions = [
    { label: 'Track an order', message: 'Where is order ORD-1001?' },
    { label: 'Store hours', message: 'What are your store hours?' },
    { label: 'Open a ticket', message: 'This is broken and I need help.' },
];

const visibleMessages = computed(() =>
    messages.value.filter((message) => message.role !== 'tool'),
);
const toolMessages = computed(() =>
    messages.value.filter((message) => message.role === 'tool'),
);

async function sendMessage(message = draft.value) {
    const content = message.trim();
    if (!content || busy.value) return;

    busy.value = true;
    error.value = '';

    try {
        const csrf = document.querySelector<HTMLMetaElement>(
            'meta[name="csrf-token"]',
        )?.content;
        const response = await fetch('/chat', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
            },
            body: JSON.stringify({ message: content }),
        });

        const data = await response.json();
        if (!response.ok) {
            throw new Error(
                data.message ?? 'Message could not be sent. Please try again.',
            );
        }

        messages.value.push(...(data.messages as ChatMessage[]));
        draft.value = '';
        await nextTick();
        transcript.value?.scrollTo({
            top: transcript.value.scrollHeight,
            behavior: 'smooth',
        });
    } catch (exception) {
        error.value =
            exception instanceof Error
                ? exception.message
                : 'Message could not be sent. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Head title="Customer support" />
    <main class="min-h-screen bg-[#f5f7f6] text-slate-900">
        <header class="border-b border-slate-200/80 bg-white">
            <div
                class="mx-auto flex max-w-7xl items-center justify-between px-5 py-4 sm:px-8"
            >
                <a
                    href="/"
                    class="flex items-center gap-3"
                    aria-label="Support desk home"
                >
                    <span
                        class="grid size-10 place-items-center rounded-xl bg-emerald-700 text-white shadow-sm"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            class="size-5"
                            aria-hidden="true"
                        >
                            <path
                                d="M4 12a8 8 0 0 1 16 0v5a2 2 0 0 1-2 2h-2v-6h4M4 13h4v6H6a2 2 0 0 1-2-2v-4Z"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                            <path
                                d="M9 20h4"
                                stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                            />
                        </svg>
                    </span>
                    <span>
                        <span class="block text-sm font-semibold tracking-tight"
                            >Northstar Support</span
                        >
                        <span class="block text-xs text-slate-500"
                            >Customer care, made simple</span
                        >
                    </span>
                </a>
                <div
                    class="flex items-center gap-2 rounded-full border border-emerald-100 bg-emerald-50 px-3 py-1.5 text-xs font-medium text-emerald-800"
                >
                    <span class="size-1.5 rounded-full bg-emerald-500"></span>
                    Assistant online
                </div>
            </div>
        </header>

        <div
            class="mx-auto grid max-w-7xl gap-6 px-4 py-6 sm:px-8 lg:grid-cols-[minmax(0,1fr)_300px] lg:py-10"
        >
            <section
                class="flex min-h-[calc(100vh-9rem)] flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-[0_12px_40px_-24px_rgba(15,23,42,0.25)]"
            >
                <div class="border-b border-slate-100 px-5 py-5 sm:px-7">
                    <p
                        class="text-xs font-semibold tracking-[0.14em] text-emerald-700 uppercase"
                    >
                        Support desk
                    </p>
                    <h1 class="mt-1 text-xl font-semibold tracking-tight">
                        How can we help today?
                    </h1>
                    <p class="mt-1 text-sm text-slate-500">
                        Ask about a delivery, our store hours, or a problem with
                        your order.
                    </p>
                </div>

                <div
                    ref="transcript"
                    class="flex-1 space-y-5 overflow-y-auto px-5 py-6 sm:px-7"
                    aria-live="polite"
                    aria-label="Chat messages"
                >
                    <div v-if="visibleMessages.length === 0" class="flex gap-3">
                        <span
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-800"
                        >
                            <span class="text-xs font-bold">N</span>
                        </span>
                        <div
                            class="max-w-[85%] rounded-2xl rounded-tl-sm bg-slate-100 px-4 py-3 text-sm leading-6 text-slate-700"
                        >
                            Hi there! I can look up a demo order, share our
                            store hours, or open a support ticket. What can I do
                            for you?
                        </div>
                    </div>

                    <div
                        v-for="message in visibleMessages"
                        :key="message.id"
                        class="flex gap-3"
                        :class="message.role === 'user' ? 'justify-end' : ''"
                    >
                        <span
                            v-if="message.role === 'assistant'"
                            class="grid size-8 shrink-0 place-items-center rounded-full bg-emerald-100 text-xs font-bold text-emerald-800"
                            >N</span
                        >
                        <div
                            class="max-w-[85%] rounded-2xl px-4 py-3 text-sm leading-6"
                            :class="
                                message.role === 'user'
                                    ? 'rounded-tr-sm bg-emerald-700 text-white'
                                    : 'rounded-tl-sm bg-slate-100 text-slate-700'
                            "
                        >
                            {{ message.content }}
                        </div>
                    </div>

                    <div
                        v-if="busy"
                        class="flex items-center gap-3 text-sm text-slate-500"
                    >
                        <span
                            class="grid size-8 place-items-center rounded-full bg-emerald-100 text-xs font-bold text-emerald-800"
                            >N</span
                        >
                        <span
                            class="flex items-center gap-1.5 rounded-2xl bg-slate-100 px-4 py-3"
                            aria-label="Assistant is thinking"
                        >
                            <span
                                class="size-1.5 animate-pulse rounded-full bg-slate-400"
                            ></span>
                            <span
                                class="size-1.5 animate-pulse rounded-full bg-slate-400 [animation-delay:150ms]"
                            ></span>
                            <span
                                class="size-1.5 animate-pulse rounded-full bg-slate-400 [animation-delay:300ms]"
                            ></span>
                        </span>
                    </div>
                </div>

                <div class="border-t border-slate-100 px-5 py-4 sm:px-7">
                    <div
                        v-if="visibleMessages.length === 0"
                        class="mb-4 flex flex-wrap gap-2"
                    >
                        <button
                            v-for="suggestion in suggestions"
                            :key="suggestion.label"
                            type="button"
                            class="rounded-full border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium text-slate-600 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600"
                            @click="sendMessage(suggestion.message)"
                        >
                            {{ suggestion.label }}
                            <span aria-hidden="true">↗</span>
                        </button>
                    </div>
                    <form
                        class="flex items-end gap-3"
                        @submit.prevent="sendMessage()"
                    >
                        <label class="sr-only" for="message"
                            >Your message</label
                        >
                        <textarea
                            id="message"
                            v-model="draft"
                            rows="1"
                            maxlength="2000"
                            placeholder="Write a message…"
                            class="max-h-32 min-h-12 flex-1 resize-y rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm transition outline-none placeholder:text-slate-400 focus:border-emerald-500 focus:bg-white focus:ring-2 focus:ring-emerald-100"
                            @keydown.enter.exact.prevent="sendMessage()"
                        ></textarea>
                        <button
                            type="submit"
                            :disabled="busy || !draft.trim()"
                            class="grid size-12 shrink-0 place-items-center rounded-xl bg-emerald-700 text-white transition hover:bg-emerald-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600 disabled:cursor-not-allowed disabled:opacity-40"
                            aria-label="Send message"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                class="size-5"
                                aria-hidden="true"
                            >
                                <path
                                    d="m5 12 14-7-4 14-3-6-7-1Z"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linejoin="round"
                                />
                                <path
                                    d="m12 13 7-8"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                />
                            </svg>
                        </button>
                    </form>
                    <p
                        v-if="error"
                        class="mt-2 text-xs text-rose-700"
                        role="alert"
                    >
                        {{ error }}
                    </p>
                    <p class="mt-3 text-center text-[11px] text-slate-400">
                        Demo assistant · Sample order data only
                    </p>
                </div>
            </section>

            <aside class="space-y-5">
                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.12em] text-slate-400 uppercase"
                            >
                                Behind the scenes
                            </p>
                            <h2 class="mt-1 text-base font-semibold">
                                Tool trace
                            </h2>
                        </div>
                        <span
                            class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-medium text-slate-500"
                            >{{ toolMessages.length }} calls</span
                        >
                    </div>
                    <p class="mt-2 text-xs leading-5 text-slate-500">
                        See which support actions the assistant uses to answer.
                    </p>
                    <div
                        v-if="toolMessages.length === 0"
                        class="mt-5 rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-5 text-center"
                    >
                        <span
                            class="mx-auto grid size-9 place-items-center rounded-full bg-white text-slate-400 shadow-sm"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                class="size-4"
                                aria-hidden="true"
                            >
                                <path
                                    d="M8 7h8M8 12h8M8 17h5M5 3h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Z"
                                    stroke="currentColor"
                                    stroke-width="1.6"
                                    stroke-linecap="round"
                                />
                            </svg>
                        </span>
                        <p class="mt-3 text-xs font-medium text-slate-600">
                            No tools used yet
                        </p>
                        <p class="mt-1 text-[11px] leading-4 text-slate-400">
                            Ask about an order or store hours to see a trace.
                        </p>
                    </div>
                    <ol v-else class="mt-5 space-y-3">
                        <li
                            v-for="tool in toolMessages"
                            :key="tool.id"
                            class="rounded-xl border border-slate-200 bg-slate-50 p-3.5"
                        >
                            <div class="flex items-center gap-2">
                                <span
                                    class="grid size-6 place-items-center rounded-md bg-emerald-100 text-emerald-700"
                                    ><span class="text-[10px] font-bold"
                                        >ƒ</span
                                    ></span
                                >
                                <code
                                    class="text-xs font-semibold text-slate-800"
                                    >{{ tool.tool_name }}</code
                                >
                            </div>
                            <p class="mt-2 text-xs leading-5 text-slate-600">
                                {{ tool.content }}
                            </p>
                            <p
                                v-if="tool.tool_payload?.ok === false"
                                class="mt-2 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-800"
                            >
                                Handled tool error
                            </p>
                        </li>
                    </ol>
                </section>

                <section
                    class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm"
                >
                    <p
                        class="text-xs font-semibold tracking-[0.12em] text-slate-400 uppercase"
                    >
                        Quick facts
                    </p>
                    <div class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Store hours</span
                            ><span class="text-right font-medium"
                                >Mon–Sat, 8am–6pm</span
                            >
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Sunday</span
                            ><span class="font-medium">Closed</span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-slate-500">Order example</span
                            ><code
                                class="rounded bg-slate-100 px-1.5 py-0.5 text-xs"
                                >ORD-1001</code
                            >
                        </div>
                    </div>
                </section>

                <p class="px-1 text-[11px] leading-5 text-slate-400">
                    This is a portfolio demo. Orders and tickets use a local
                    sample database; no real customer data or payments.
                </p>
            </aside>
        </div>
    </main>
</template>
