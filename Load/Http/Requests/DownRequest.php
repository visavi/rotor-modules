<?php

declare(strict_types=1);

namespace Modules\Load\Http\Requests;

use App\Models\File;
use App\Rules\TextLengthRule;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use LogicException;
use Modules\Load\Models\Down;
use Modules\Load\Models\Load;

/**
 * Загрузка — правка на сайте, в админке и в API
 */
class DownRequest extends FormRequest
{
    private ?Load $category = null;

    public function rules(): array
    {
        return [
            'category_id' => [
                'bail',
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $this->category = Load::query()->find((int) $value);

                    if (! $this->category) {
                        $fail(__('load::loads.load_not_exist'));
                    } elseif ($this->category->closed && $this->category->id !== $this->currentCategoryId() && ! $this->routeIs('admin.*')) {
                        // Закрытый раздел не принимает новых, но уже лежащие в нём правятся,
                        // а администратор переносит туда загрузки, например в архив
                        $fail(__('load::loads.load_closed'));
                    }
                },
            ],
            'title' => [
                'required',
                'string',
                'min:' . setting('down_title_min'),
                'max:' . setting('down_title_max'),
                // Названия загрузок уникальны — по ним ищут дубликаты релизов
                Rule::unique('downs', 'title')->ignore($this->route('id')),
            ],
            'text'    => ['required', 'string', new TextLengthRule((int) setting('down_text_min'), (int) setting('down_text_max'))],
            'adult'   => ['nullable', 'boolean'],
            'links'   => ['nullable', 'array'],
            'links.*' => ['string', 'min:' . setting('down_link_min'), 'max:' . setting('down_link_max'), 'url'],
            ...(setting('down_paid') ? ['price' => DownPriceRequest::priceRules()] : []),
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required' => __('load::loads.load_not_exist'),
            'category_id.integer'  => __('load::loads.load_not_exist'),
            'title.unique'         => __('load::loads.down_name_exists'),
            // Не сообщение на всё поле: оно перекрыло бы текст антифлуда
            'title.required' => __('validator.text'),
            'title.string'   => __('validator.text'),
            'title.min'      => __('validator.text'),
            'title.max'      => __('validator.text'),
            'text.required'  => __('validator.text'),
            'text.string'    => __('validator.text'),
            'links.*.url'    => __('validator.url'),
            'links.*.*'      => __('validator.text'),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Загрузка — это файлы или ссылки: хотя бы одно, но не больше лимита
                // Один файл без [] уже получил ошибку правила array, считать его нечего
                $files = $this->file('files');
                $uploaded = is_array($files) ? $files : [];
                $attached = $this->attachedFiles();
                $links = count($this->input('links', []));
                $total = $attached->count() + $links + count($uploaded);

                if (! $total) {
                    $validator->errors()->add('files', __('validator.file_upload_one'));
                } elseif ($total > setting('maxfiles')) {
                    $validator->errors()->add('files', __('validator.files_max', ['max' => setting('maxfiles')]));
                }

                // Картинки и вставленное в описание видны всем: цена такой загрузки ничего не продавала бы
                $text = $this->string('text')->value();
                $extensions = [
                    ...$attached->reject(static fn (File $file) => str_contains($text, $file->path))->pluck('extension')->all(),
                    ...array_map(static fn (UploadedFile $file) => strtolower($file->getClientOriginalExtension()), $uploaded),
                ];

                if (($this->price()['price'] ?? 0) > 0 && ! $links && ! array_diff($extensions, File::IMAGE_EXTENSIONS)) {
                    $validator->errors()->add('price', __('load::loads.price_only_images'));
                }
            },
        ];
    }

    public function category(): Load
    {
        return $this->category ?? throw new LogicException('Доступно после проверки запроса');
    }

    /**
     * Ссылки без пустых и повторов, null — ссылок нет
     */
    public function links(): ?array
    {
        return $this->validated('links') ?: null;
    }

    /**
     * Цена для сохранения: пусто, если платные загрузки выключены
     * или поле не пришло — тогда прежняя цена остаётся
     *
     * @return array{price?: int}
     */
    public function price(): array
    {
        return setting('down_paid') && $this->has('price') ? ['price' => $this->integer('price')] : [];
    }

    /**
     * Раздел, в котором загрузка лежит сейчас
     */
    protected function currentCategoryId(): ?int
    {
        return Down::query()->whereKey($this->route('id'))->value('category_id');
    }

    /**
     * Файлы, уже привязанные к загрузке
     *
     * @return Collection<int, File>
     */
    protected function attachedFiles(): Collection
    {
        $down = Down::query()->find((int) $this->route('id'));

        if (! $down) {
            return new Collection();
        }

        return File::query()
            ->where('relate_type', Down::$morphName)
            ->where('relate_id', $down->id)
            ->get();
    }

    protected function prepareForValidation(): void
    {
        $links = $this->input('links');

        // Ссылки выключены настройкой — пришедшие из формы или API не сохраняются
        if (! setting('down_allow_links') || ! is_array($links)) {
            $this->merge(['links' => []]);

            return;
        }

        $this->merge(['links' => array_values(array_unique(array_filter($links, static fn ($link) => is_string($link) && $link !== '')))]);
    }
}
