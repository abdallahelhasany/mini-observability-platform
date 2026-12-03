<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 32);
            $table->string('endpoint')->nullable();
            $table->decimal('threshold', 12, 4);
            $table->unsignedInteger('window_minutes')->default(15);
            $table->unsignedInteger('min_requests')->default(10);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('alert_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->string('subject', 64);
            $table->boolean('firing')->default(false);
            $table->timestamp('since')->nullable();
            $table->timestamps();

            $table->unique(['alert_rule_id', 'subject']);
        });

        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('issue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 64);
            $table->string('kind', 16);
            $table->string('window_key', 32);
            $table->decimal('observed', 14, 4);
            $table->decimal('threshold', 12, 4);
            $table->string('message', 500);
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->unique(['alert_rule_id', 'subject', 'kind', 'window_key']);
            $table->index('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_events');
        Schema::dropIfExists('alert_states');
        Schema::dropIfExists('alert_rules');
    }
};
