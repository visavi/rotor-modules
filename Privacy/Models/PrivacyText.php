<?php

declare(strict_types=1);

namespace Modules\Privacy\Models;

use App\Casts\HtmlCast;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Тексты о персональных данных: версии согласия и политика обработки
 *
 * Версии согласия только добавляются: по text_id видно, какой именно текст принял пользователь.
 * Политику никто не принимает: она одна и правится на месте
 *
 * @property int             $id
 * @property string          $type
 * @property string          $text
 * @property CarbonImmutable $created_at
 * @property int|null        $consents_count
 */
class PrivacyText extends Model
{
    /** @use HasFactory<\Modules\Privacy\Tests\Factories\PrivacyTextFactory> */
    use HasFactory;

    public const string TYPE_CONSENT = 'consent';

    public const string TYPE_POLICY = 'policy';

    /**
     * The name of the "updated at" column.
     */
    public const ?string UPDATED_AT = null;

    /**
     * The attributes that aren't mass assignable.
     */
    protected $guarded = [];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'text' => HtmlCast::class,
        ];
    }

    /**
     * Согласия, данные на эту версию
     */
    public function consents(): HasMany
    {
        return $this->hasMany(PrivacyConsent::class, 'text_id');
    }

    /**
     * Действующая версия согласия
     */
    public static function current(): self
    {
        return self::latestOrTemplate(self::TYPE_CONSENT, 'privacy::_template');
    }

    /**
     * Политика обработки персональных данных
     */
    public static function policy(): self
    {
        return self::latestOrTemplate(self::TYPE_POLICY, 'privacy::_policy_template');
    }

    /**
     * Последний текст. Пока владелец его не правил, первый собирается из шаблона модуля
     */
    private static function latestOrTemplate(string $type, string $template): self
    {
        return self::query()->where('type', $type)->latest('id')->first() ?? self::query()->create([
            'type' => $type,
            'text' => view($template, [
                'site'   => setting('title'),
                'url'    => url('/'),
                'locale' => setting('language'),
            ])->render(),
            'created_at' => now(),
        ]);
    }

    /**
     * Номер версии согласия
     *
     * Не id: в таблице лежит и политика, из-за неё после версии 1 шла бы сразу 3
     */
    public function number(): int
    {
        return self::query()
            ->where('type', self::TYPE_CONSENT)
            ->where('id', '<=', $this->id)
            ->count();
    }

    /**
     * Текст как сохранён, без фильтров вывода: для редактора и сравнения версий
     */
    public function rawText(): string
    {
        return (string) $this->getRawOriginal('text');
    }

    /**
     * Тот же текст, что у другой версии
     *
     * Пробелы и переводы строк между тегами не в счёт: редактор склеивает абзацы
     * шаблона в одну строку, и пересохранение без правок плодило бы версию
     */
    public function sameTextAs(self $other): bool
    {
        $normalize = static fn (string $html): string => trim((string) preg_replace('/>\s+</', '><', $html));

        return $normalize((string) $this->getAttributes()['text']) === $normalize($other->rawText());
    }
}
