<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('update_runs', function (Blueprint $t) {
            $t->id();
            $t->string('status');
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('sources_ok')->default(0);
            $t->unsignedInteger('sources_failed')->default(0);
            $t->unsignedInteger('observations_updated')->default(0);
            $t->string('llm_status')->default('disabled');
            $t->text('summary')->nullable();
            $t->string('artifact_path')->nullable();
        });
        Schema::create('source_checks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('update_run_id')->constrained('update_runs');
            $t->string('name');
            $t->text('url');
            $t->string('status');
            $t->string('sha256')->nullable();
            $t->text('message')->nullable();
        });
        Schema::create('wage_candidates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('update_run_id')->constrained('update_runs');
            $t->string('region');
            $t->string('fingerprint')->unique();
            $t->string('status')->default('pending');
            $t->text('source_url');
            $t->text('payload');
            $t->text('reason');
            $t->timestamp('created_at');
        });
        Schema::create('research_observations', function (Blueprint $t) {
            $t->id();
            $t->string('kind');
            $t->string('region');
            $t->string('period');
            $t->text('payload');
            $t->string('fingerprint')->unique();
            $t->index(['kind', 'region']);
        });
    }

    public function down(): void
    {
        foreach (['research_observations', 'wage_candidates', 'source_checks', 'update_runs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
