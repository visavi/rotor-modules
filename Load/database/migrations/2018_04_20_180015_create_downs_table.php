<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('downs')) {
            Schema::create('downs', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('category_id');
                $table->string('title');
                $table->text('text');
                $table->integer('user_id');
                $table->integer('count_comments')->default(0);
                $table->integer('rating')->default(0);
                $table->integer('loads')->default(0);
                $table->boolean('active')->default(false);
                $table->json('links')->nullable();
                // Цена скачивания в деньгах сайта, 0 — бесплатно
                $table->unsignedInteger('price')->default(0);
                // Отметка 18+
                $table->boolean('adult')->default(false);
                $table->dateTime('updated_at')->nullable();
                $table->dateTime('created_at');

                $table->index('category_id');
                $table->index('created_at');
                // Счётчик файлов пользователя в анкете
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('downs');
    }
};
