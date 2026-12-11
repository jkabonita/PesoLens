<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_records', function (Blueprint $table) {
            $table->id();
            $table->string('fingerprint', 64)->unique();
            $table->string('kind')->index();
            $table->string('record_key');
            $table->string('period')->default('');
            $table->string('title');
            $table->text('source_url');
            $table->string('source_name');
            $table->json('payload');
            $table->timestamp('checked_at');
            $table->index(['kind', 'record_key', 'period']);
        });
        Schema::create('money_sources', function (Blueprint $table) {
            $table->string('fingerprint', 64)->primary();
            $table->string('name');
            $table->text('url');
            $table->string('cadence');
            $table->string('status');
            $table->text('message')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->boolean('cached')->default(false);
            $table->timestamp('checked_at');
            $table->timestamp('next_check_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('money_sources');
        Schema::dropIfExists('money_records');
    }
};
