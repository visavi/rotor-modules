<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Кураторы тем хранились логинами: после удаления аккаунта права получал тот, кто займёт логин.
     * Несуществующие логины отбрасываются. Логин из одних цифр невозможен, поэтому число — уже id,
     * и повторный запуск ничего не портит
     */
    public function up(): void
    {
        $this->convert('login', 'id', static fn (string $curator): bool => ! ctype_digit($curator));
    }

    public function down(): void
    {
        $this->convert('id', 'login', static fn (string $curator): bool => ctype_digit($curator));
    }

    private function convert(string $from, string $to, Closure $needsConvert): void
    {
        DB::table('topics')
            ->select('id', 'moderators')
            ->whereNotNull('moderators')
            ->where('moderators', '<>', '')
            ->chunkById(500, static function ($topics) use ($from, $to, $needsConvert): void {
                $values = $topics->flatMap(static fn (object $topic) => self::split($topic->moderators))->filter($needsConvert)->unique()->values();

                // Раньше форма сохраняла логины как их ввели, регистр мог не совпадать с аккаунтом
                $map = DB::table('users')
                    ->whereIn($from === 'login' ? DB::raw('LOWER(login)') : $from, $values)
                    ->pluck($to, $from)
                    ->mapWithKeys(static fn (mixed $value, int|string $key) => [mb_strtolower((string) $key) => $value]);

                foreach ($topics as $topic) {
                    $curators = collect(self::split($topic->moderators))
                        ->map(static fn (string $curator) => $needsConvert($curator) ? $map->get($curator) : $curator)
                        ->filter()
                        ->implode(',');

                    DB::table('topics')->where('id', $topic->id)->update(['moderators' => $curators ?: null]);
                }
            });
    }

    /**
     * @return list<string>
     */
    private static function split(string $moderators): array
    {
        return array_map(static fn (string $curator): string => mb_strtolower(trim($curator)), explode(',', $moderators));
    }
};
