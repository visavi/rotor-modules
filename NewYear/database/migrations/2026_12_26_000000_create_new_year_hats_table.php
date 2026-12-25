<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('new_year_hats')) {
            Schema::create('new_year_hats', static function (Blueprint $table) {
                $table->integer('user_id')->primary();
                $table->string('hat', 20);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('new_year_hats');
    }
};
