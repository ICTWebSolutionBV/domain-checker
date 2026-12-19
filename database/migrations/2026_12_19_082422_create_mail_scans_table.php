<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // One table: findings, senders and DKIM selectors live in `result`; child tables can come when monitoring needs to query them.
    public function up(): void
    {
        Schema::create('mail_scans', function (Blueprint $table) {
            $table->id();
            $table->string('domain');
            $table->string('lang', 2);
            $table->timestamp('scanned_at');
            $table->decimal('score', 3, 1)->nullable();
            $table->string('verdict')->nullable();
            $table->string('mail_provider')->nullable();
            $table->string('dns_provider')->nullable();
            $table->boolean('is_parked')->default(false);
            $table->json('statuses');
            $table->string('fingerprint', 40);
            $table->json('result');
            $table->json('checklist_done');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // sha256 of a guest's mail_visitor cookie; null for the team's shared scans.
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->timestamps();

            $table->index(['domain', 'scanned_at']);
            $table->index('scanned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_scans');
    }
};
