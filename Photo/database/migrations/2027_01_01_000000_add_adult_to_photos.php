<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('photos', 'adult')) {
            return;
        }

        Schema::table('photos', function (Blueprint $table) {
            // Отметка 18+
            $table->boolean('adult')->default(false)->after('closed');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('photos', 'adult')) {
            return;
        }

        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('adult');
        });
    }
};
