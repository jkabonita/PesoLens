<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('money_records', fn (Blueprint $table) => $table->text('title')->change());
    }

    public function down(): void
    {
        // Keep published headlines intact; narrowing would truncate existing data.
    }
};
