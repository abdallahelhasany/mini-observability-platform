<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('fingerprint', 64);
            $table->string('exception_class');
            $table->string('title', 500);
            $table->string('culprit', 500)->nullable();
            $table->string('status', 16)->default('open');
            $table->unsignedBigInteger('occurrences')->default(0);
            $table->unsignedInteger('reopened_count')->default(0);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('resolved_at')->nullable();
            $table->string('first_release', 64)->nullable();
            $table->string('last_release', 64)->nullable();
            $table->string('last_endpoint')->nullable();
            $table->text('latest_message');
            $table->longText('latest_stack_trace');
            $table->timestamps();

            $table->unique(['project_id', 'fingerprint']);
            $table->index(['project_id', 'status', 'last_seen_at']);
        });

        Schema::create('issue_buckets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->string('release', 64)->default('');
            $table->timestamp('bucket_at');
            $table->unsignedBigInteger('count')->default(0);

            $table->unique(['issue_id', 'release', 'bucket_at']);
            $table->index('bucket_at');
        });

        Schema::create('error_samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issue_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('endpoint')->nullable();
            $table->string('release', 64)->nullable();
            $table->string('user_ref')->nullable();
            $table->timestamp('occurred_at');

            $table->index(['issue_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_samples');
        Schema::dropIfExists('issue_buckets');
        Schema::dropIfExists('issues');
    }
};
