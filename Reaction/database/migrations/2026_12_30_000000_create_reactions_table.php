<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Стартовый набор: эмодзи => цена
     */
    private const array REACTIONS = [
        // Ряды по пять, как в палитре: жесты, чувства, веселье, удивление, грусть и злость, ирония
        '👍' => 0, '👎' => 0, '👌' => 0, '👏' => 0, '🤝' => 0,
        '❤️' => 0, '💔' => 0, '😍' => 0, '🤗' => 0, '🔥' => 0,
        '😂' => 0, '😎' => 0, '🎉' => 0, '💯' => 0, '👀' => 0,
        '😮' => 0, '😱' => 0, '🤯' => 0, '🤔' => 0, '🤦' => 0,
        '😢' => 0, '😭' => 0, '😡' => 0, '🤬' => 0, '🙏' => 0,
        '🙈' => 0, '😴' => 0, '💀' => 0, '🍺' => 0, '🍿' => 0,
        '🎁' => 50, '🌹' => 75, '🚀' => 100, '🤡' => 150, '💩' => 200,
        '🍾' => 250, '💎' => 500, '🏆' => 1000, '🌟' => 2500, '👑' => 5000,
    ];

    public function up(): void
    {
        if (Schema::hasTable('reactions')) {
            return;
        }

        Schema::create('reactions', function (Blueprint $table) {
            $table->increments('id');
            $table->string('emoji', 32);
            $table->unsignedInteger('price')->default(0);
            $table->integer('sort')->default(0);
            $table->boolean('active')->default(true);
        });

        $sort = 0;

        foreach (self::REACTIONS as $emoji => $price) {
            DB::table('reactions')->insert(['emoji' => $emoji, 'price' => $price, 'sort' => ++$sort]);
        }

        // Набор прошлой установки мог остаться в кеше
        clearCache('reactions');
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
        clearCache('reactions');
    }
};
