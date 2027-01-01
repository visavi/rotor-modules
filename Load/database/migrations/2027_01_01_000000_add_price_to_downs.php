<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('downs', 'price')) {
            return;
        }

        Schema::table('downs', function (Blueprint $table) {
            // Цена скачивания в деньгах сайта, 0 — бесплатно
            $table->unsignedInteger('price')->default(0)->after('links');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('downs', 'price')) {
            return;
        }

        Schema::table('downs', function (Blueprint $table) {
            $table->dropColumn('price');
        });
    }
};
