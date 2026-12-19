<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The scans stay in mail_scans (team scope): removing a monitor keeps its history.
    public function up(): void
    {
        Schema::create('mail_monitors', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('last_scan_id')->nullable()->constrained('mail_scans')->nullOnDelete();
            $table->timestamp('last_checked_at')->nullable();
            $table->json('issues');
            $table->json('alerted');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_monitors');
    }
};
