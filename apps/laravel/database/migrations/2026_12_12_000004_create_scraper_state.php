<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scraper_runs', function (Blueprint $table) {
            $table->string('source_key', 64)->primary();
            $table->string('source_label');
            $table->string('cadence');
            $table->string('last_payload_hash', 64)->nullable();
            $table->timestamp('last_checked_at');
            $table->timestamp('last_data_changed_at')->nullable();
            $table->string('status');
            $table->text('error_message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scraper_runs');
    }
};
