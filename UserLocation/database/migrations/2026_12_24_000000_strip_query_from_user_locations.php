<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Адреса хранились со всеми параметрами запроса и полями форм, и их видели гости
     */
    public function up(): void
    {
        // Строка остаётся: в ней IP и браузер последнего визита для админки
        $private = ['admin', 'messages', 'accounts', 'settings', 'profile', 'payments', 'notebooks', 'search', 'verify', 'confirm', 'restore', 'ratings', 'users/%/rating'];

        DB::table('user_locations')
            ->where(static function ($query) use ($private): void {
                foreach ($private as $section) {
                    $query->orWhere('path', 'like', '/' . $section . '%');
                }
            })
            ->update(['path' => '/', 'title' => '—']);

        DB::table('user_locations')
            ->where('path', 'like', '%?%')
            ->orderBy('id')
            ->select('id', 'path')
            ->chunkById(500, static function ($locations): void {
                foreach ($locations as $location) {
                    DB::table('user_locations')
                        ->where('id', $location->id)
                        ->update(['path' => strstr($location->path, '?', true)]);
                }
            });
    }

    public function down(): void
    {
        // Параметры не восстанавливаются
    }
};
