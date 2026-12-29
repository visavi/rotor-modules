<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('reaction_votes')) {
            Schema::create('reaction_votes', function (Blueprint $table) {
                $table->increments('id');
                $table->string('relate_type', 20);
                $table->integer('relate_id');
                $table->integer('reaction_id');
                $table->integer('user_id');
                // Сколько заплачено: цена в справочнике потом может измениться
                $table->unsignedInteger('price')->default(0);
                $table->dateTime('created_at')->nullable();

                // Счётчики страницы считаются по этому индексу, не читая таблицу
                $table->unique(['relate_type', 'relate_id', 'reaction_id', 'user_id'], 'reaction_votes_relate_unique');
                $table->index('reaction_id');
                $table->index('user_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reaction_votes');
    }
};
