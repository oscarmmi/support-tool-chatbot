<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_ref')->unique();
            $table->string('status');
            $table->date('eta_date')->nullable();
            $table->string('item_summary');
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table): void {
            $table->id();
            $table->string('subject');
            $table->text('body');
            $table->string('order_ref')->nullable()->index();
            $table->string('status')->default('open');
            $table->timestamps();
        });

        Schema::create('chat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->string('session_key')->unique();
            $table->timestamps();
        });

        Schema::create('chat_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('chat_session_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->text('content');
            $table->string('tool_name')->nullable();
            $table->json('tool_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_sessions');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('customer_orders');
    }
};
