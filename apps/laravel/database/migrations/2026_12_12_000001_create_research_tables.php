<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wage_rates', function (Blueprint $table) {
            $table->id();
            $table->string('region')->index();
            $table->string('wage_order');
            $table->string('category');
            $table->date('effective_date');
            $table->date('end_date')->nullable(); // exclusive
            $table->decimal('daily_min_php', 10, 2);
            $table->decimal('daily_max_php', 10, 2);
            $table->text('note');
            $table->text('source_url');
        });
        Schema::create('thresholds', function (Blueprint $table) {
            $table->id();
            $table->string('region');
            $table->unsignedSmallInteger('year');
            $table->string('kind');
            $table->decimal('annual_per_capita_php', 12, 2)->nullable();
            $table->text('source_label');
            $table->text('source_url');
            $table->unique(['region', 'year', 'kind']);
        });
        Schema::create('cpi_observations', function (Blueprint $table) {
            $table->id();
            $table->string('region');
            $table->string('component');
            $table->date('period');
            $table->decimal('value', 10, 4)->nullable();
            $table->text('source_url');
            $table->unique(['region', 'component', 'period']);
        });
        Schema::create('dataset_versions', function (Blueprint $table) {
            $table->id();
            $table->string('sha256')->unique();
            $table->date('compiled_as_of');
            $table->timestamp('imported_at');
        });
    }

    public function down(): void
    {
        foreach (['dataset_versions', 'cpi_observations', 'thresholds', 'wage_rates'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
