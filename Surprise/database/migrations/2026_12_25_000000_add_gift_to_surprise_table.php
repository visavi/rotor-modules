<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Что досталось в подарок: у подарков прошлых лет остаётся пустым
     */
    public function up(): void
    {
        if (! Schema::hasColumn('surprise', 'gift')) {
            Schema::table('surprise', static function (Blueprint $table) {
                $table->json('gift')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('surprise', 'gift')) {
            Schema::table('surprise', static function (Blueprint $table) {
                $table->dropColumn('gift');
            });
        }
    }
};
