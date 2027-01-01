<?php

declare(strict_types=1);

use App\Models\Notice;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Тип шаблона уведомления
     */
    private const TYPE = 'down_purchase';

    public function up(): void
    {
        if (! Schema::hasTable('notices')) {
            return;
        }

        // Миграции выполняются до включения модуля, переводы ещё не зарегистрированы
        Lang::addNamespace('load', base_path('modules/Load/resources/lang'));

        Notice::query()->updateOrCreate(
            ['type' => self::TYPE],
            [
                'name'    => __('load::loads.purchase_notice_name'),
                'text'    => __('load::loads.purchase_notice_text'),
                'user_id' => 1,
                'protect' => 1,
            ],
        );
    }

    public function down(): void
    {
        if (Schema::hasTable('notices')) {
            Notice::query()->where('type', self::TYPE)->delete();
        }
    }
};
