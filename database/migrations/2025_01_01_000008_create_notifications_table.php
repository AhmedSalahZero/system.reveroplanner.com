<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Notifications Table
//
//  Laravel's standard database-notification structure. Not wired to
//  any notification types yet — kept in place so future features
//  (e.g. "your sharing link was viewed", "project shared with you")
//  can use it without a new migration.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // ── Recipient ─────────────────────────────────────
            $table->string('notifiable_type');               // always 'App\Models\User'
            $table->unsignedBigInteger('notifiable_id');
            $table->index(['notifiable_type', 'notifiable_id']);

            // ── Notification Type ─────────────────────────────
            $table->string('type');                          // class name or our custom type slug

            // ── Payload ───────────────────────────────────────
            // Stores all notification data as JSON
            // e.g. { "message": "...", "link": "/forum/post/5", "actor": "NickName" }
            $table->json('data');

            // ── Read Status ───────────────────────────────────
            $table->timestamp('read_at')->nullable();        // null = unread

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
