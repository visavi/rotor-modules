<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('down_purchases')) {
            Schema::create('down_purchases', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('down_id');
                $table->integer('user_id');
                $table->integer('author_id');
                // Сколько заплачено и сколько получил автор: цена и комиссия потом могут измениться
                $table->unsignedInteger('price');
                $table->unsignedInteger('income');
                $table->dateTime('created_at');

                // Одна загрузка покупается один раз
                $table->unique(['user_id', 'down_id']);
                $table->index('down_id');
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('down_purchases');
    }
};
