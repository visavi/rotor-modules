# Интеграция с ядром

`App\Support\Registry` — точка интеграции, через которую модули сообщают ядру о своих типах контента и подписываются на события. Регистрация выполняется в `hooks.php` модуля.

В отличие от [хуков](/docs/rotor-hooks), которые вставляют HTML в шаблоны, Registry регистрирует поведение: участие в поиске и ленте, обработку жалоб, очистку данных при удалении пользователя и т.д.

## Регистраторы типов

Помечают morph-тип как поддерживающий ту или иную возможность. Обычно вызываются автоматически из секции `models` файла `module.php` — вручную нужны редко:

```php
use App\Support\Registry;

Registry::fileType(string $morphName);                // тип принимает файлы
Registry::mediaType(string $morphName);               // тип принимает фото/видео
Registry::ratingType(string $morphName);              // тип поддерживает рейтинг
Registry::spamType(string $morphName);                // тип — источник жалоб на спам (метка берётся из labels)
Registry::setLabel(string $morphName, string $label); // отображаемое название типа (ключ перевода)
Registry::label(string $morphName): ?string;          // название на текущем языке
Registry::feed(string $class, array $config);         // запись в ленте, ключи конфига — ниже
Registry::search(string $class, string $view, array $with = []); // полнотекстовый поиск
```

### Конфигурация ленты

| Ключ | Тип | Назначение |
|---|---|---|
| `view` | string | Шаблон записи для ленты сайта |
| `with` | array | Eager-загрузки |
| `scope` | ?Closure | Условия видимости записи (активность, срок), при необходимости join |
| `poll` | ?Closure | Возвращает `[$morphName, $id]`, если голосование привязано к связанной записи |
| `source` | ?Closure | Модель-носитель контента, если она отличается от записи ленты (тема форума → последний пост) |
| `api` | ?Closure | Доп. поля записи в `/api/feed`, возвращает массив |

Без `source` запись остаётся в ленте сайта, но в API отдаётся полями самой записи.

Связь `files` указывать в `with` не нужно: ядро добавляет её само, если модель использует `FileableTrait`. Иначе забытый ключ молча оставлял бы записи в `/api/feed` без вложений.

### Ссылка на запись

Ссылку на свою страницу модель отдаёт сама — метод используют `/api/feed`, уведомления, RSS и вёрстка:

```php
public function getViewUrl(bool $absolute = true): string
{
    return route('news.view', ['id' => $this->id], $absolute);
}
```

Метод необязателен: без него запись придёт в API с `url: null`.

### Путь до раздела

Хлебные крошки записи модель тоже отдаёт сама — их использует `/api/feed`, чтобы клиент показал раздел и мог в него перейти:

```php
/**
 * @return array<int, array{title: string, url: string}>
 */
public function getBreadcrumbs(bool $absolute = true): array
{
    $breadcrumbs = [
        ['title' => __('blog::blogs.blogs'), 'url' => route('blogs.index', [], $absolute)],
    ];

    if ($this->category) {
        $breadcrumbs[] = [
            'title' => $this->category->name,
            'url'   => route('blogs.blog', ['id' => $this->category->id], $absolute),
        ];
    }

    return $breadcrumbs;
}
```

Порядок — от корня раздела к записи, сама запись в крошки не входит. Категорию нужно указать в ключе `with` конфига ленты, иначе будет запрос на каждую запись. Метод необязателен: без него в API придёт `breadcrumbs: []`.

### API раздела

Свои API-роуты модуль объявляет в `routes.php` под группой `api`. Токен для чтения делать обязательным не нужно — лента публична, и переход из неё не должен упираться в 401:

```php
Route::middleware(['api', 'check.token.optional'])
    ->prefix('api')
    ->group(function () {
        Route::get('/offers/{id}', [OfferApiController::class, 'view']);
    });
```

Запись отдаётся вместе с комментариями: в `data` — сама запись, в `comments` — её комментарии со своей пагинацией. Блок комментариев готовит трейт ядра `HandlesApiComments`, он же обрабатывает `per_page`, `page` и `order`:

```php
use App\Traits\HandlesApiComments;

return OfferResource::make($offer)
    ->additional(['comments' => $this->apiCommentsBlock($offer, $request)]);
```

Форум устроен иначе — там в `data` идут посты, а тема уходит в `additional`: у темы нет своего текста, её содержимое и есть сообщения. У записи раздела текст свой, а комментарии к нему вторичны.

Комментарии приходят лентой по дате — не деревом. Дерево и пагинация несовместимы: родитель ответа легко остаётся на другой странице. Поэтому ответ несёт краткий контекст родителя в поле `parent` (`id`, `login`, начало текста) — клиенту хватает его на строку «в ответ @login», и порядок загрузки страниц не важен. Размер страницы берётся из настройки `comments_per_page`. Удалённые остаются заглушкой с `deleted: true`.

Голос текущего пользователя подмешивает скоуп `withUserVote()` из `PollableTrait` (`Article::query()->withUserVote()`) — в ресурсе он ложится в `vote.value`, а `vote.type` и `vote.id` клиент отправляет в `POST /api/rating`.

Список «записи пользователя» берёт автора из `?user=` методом `apiUser($request)` трейта `HandlesApiPagination`: он вернёт `null` без параметра, ответит 403 гостю (как страницы пользователя на сайте, такие списки только с токеном) и 404 на неизвестный логин. Общая лента «новое со всего раздела» ограничивается скоупом `capped()` (`CappableTrait`): `->orderBy(...)->capped()->paginate()` листает первые 1000 записей.

Список раздела отдаётся тем же ресурсом, что и одиночная запись, — клиент получает одинаковую структуру везде. Параметры `per_page`, `page` и `order` разбирает трейт `HandlesApiPagination` (входит в `HandlesApiComments`), сортировку берите из `getSorting()` модели, чтобы набор полей совпадал с сайтом:

```php
[, $orderBy] = Article::getSorting($request->input('sort', 'date'), $this->apiOrder($request, 'desc'));

$articles = Article::query()
    ->active()
    ->when($request->integer('category_id'), static fn ($query, $id) => $query->where('category_id', $id))
    ->orderBy(...$orderBy)
    ->paginate($this->apiPerPage($request));
```

Если раздел построен на категориях, добавьте и их список — клиенту нужно из чего строить навигацию.

Запись раздела создаётся и правится своими ручками модуля (`POST /api/offers`, `PATCH /api/offers/{id}`) — правила берите из веб-контроллера, чтобы сайт и API не расходились: те же настройки длин, те же проверки прав, тот же антифлуд. Файлы в запросе проверяйте `FileService::rules($type)`, а сохраняйте `$files->attach($model, $request->file('files', []))` из ядра: он привязывает загруженные до создания записи, потом файлы из запроса — в этом порядке вложения не перемешиваются.

Отдельных ручек на добавление комментариев модулю писать не нужно: их принимает ядро, `POST /api/comments` с `type` и `id` записи. Тип берётся из `$morphName` модели, а сама она попадает в список разрешённых автоматически, если использует `CommentableTrait`. Вложения тоже общие — `POST /api/files` с `type` записи; файлы, загруженные до создания записи (`id = 0`), привязываются к ней при сохранении.

### Настройки модуля в /api/config

Клиенту нужны лимиты форм — длины заголовка и текста. Ядро их не знает: настройки лежат в общей таблице плоским списком, и по имени не отличить лимит формы от пароля почты. Поэтому модуль объявляет, что отдавать, в секции `api` файла `module.php`:

```php
'api' => [
    'forum' => [
        'title_min' => 'forum_title_min',   // строка — имя настройки
        'title_max' => 'forum_title_max',
        'answers_min' => 2,                 // не строка — значение как есть
    ],
],
```

Поля раздела описываются в `openapi.json` модуля ключом `x-config-sections` — ядро добавит их в документацию `/config`, когда модуль включён. Набор полей должен совпадать с секцией `api`: это проверяет `ArchitectureTest`.

```json
{
    "x-config-sections": {
        "forum": {
            "type": "object",
            "properties": {
                "title_min": { "type": "integer", "description": "Минимальная длина названия темы" }
            }
        }
    }
}
```

Секция появится в `/api/config` под своим ключом, когда модуль включён, и исчезнет вместе с ним. Значения не кешируются вместе с настройками ядра — список меняется сразу после включения модуля.

Соответствие ключей `module.php` методам Registry:

| Ключ в `models` | Метод Registry |
|---|---|
| `'upload' => 'file'` | `fileType()` |
| `'upload' => 'media'` | `mediaType()` |
| `'rating' => true` | `ratingType()` |
| `'spam' => true` | `spamType()` |
| `'label' => '...'` | `setLabel()` |
| `'feed' => [...]` | `feed()` |
| `'search' => [...]` | `search()` |
| `'api' => [...]` | `apiConfig()` |

## Колбэки

Регистрируются в `hooks.php` вручную.

### complaint — обработчик жалобы

Получает id записи, возвращает модель и путь к ней:

```php
use Modules\Forum\Models\Post;

Registry::complaint(Post::$morphName, function (int $id, mixed $page): array {
    $model = Post::query()->find($id);
    $path = $model ? route('topics.topic', ['id' => $model->topic_id, 'pid' => $model->id], false) : null;

    return ['model' => $model, 'path' => $path];
});
```

### homepage — главная сайта

Предлагает свою главную вместо ленты. Модуль только добавляет пункт в «Настройки → Главная страница»,
показывается та главная, которую выбрал админ. Модуль выключили — пункт пропадает, на главной снова лента.

```php
Registry::homepage('classic', 'classic::classic.homepage', static fn () => view('classic::widgets/_classic'));
```

Метка — ключ перевода. Колбэк вызывается только когда выбрана эта главная и возвращает её содержимое,
шапку и подвал рисует общий шаблон.

### sitemap — страница в sitemap

Возвращает массив записей `['loc' => url, 'lastmod' => date]`:

```php
Registry::sitemap('topics', function (): array {
    return Topic::query()
        ->orderByDesc('created_at')
        ->limit(10000)
        ->get()
        ->map(fn (Topic $topic) => [
            'loc'     => route('topics.topic', ['id' => $topic->id]),
            'lastmod' => gmdate('c', $topic->created_at),
        ])
        ->all();
});
```

### onDeleteUser — очистка при удалении пользователя

Вызывается, когда пользователь удаляет свой аккаунт:

```php
use App\Models\User;

Registry::onDeleteUser(function (User $user): void {
    Bookmark::query()->where('user_id', $user->id)->delete();
});
```

### onAdminDeleteUser — удаление администратором

Дополнительно получает `Request` — в нём чекбоксы формы удаления. Свой чекбокс добавляется через `Hook::add('adminUserDeleteFields', ...)`:

```php
use Illuminate\Http\Request;

Registry::onAdminDeleteUser(function (User $user, Request $request): void {
    if ($request->boolean('deltopics')) {
        Topic::query()->where('user_id', $user->id)->get()
            ->each(static fn (Topic $topic) => $topic->delete());
    }
});

Hook::add('adminUserDeleteFields', static fn () => '<div class="form-check">
    <input type="checkbox" class="form-check-input" value="1" name="deltopics" id="deltopics">
    <label class="form-check-label" for="deltopics">' . __('users.forum_topics') . '</label>
</div>');
```

### onPostsRender — записи перед выводом

Вызывается перед выводом ленты и блоков главной. Записи там приходят из кеша, событие модели
`retrieved` на них не срабатывает, а модулю с блоком в хуке `postEnd` нужны номера всех записей,
чтобы загрузить свои данные одним запросом. `$posts` — тип записи => номера:

```php
Registry::onPostsRender(function (array $posts): void {
    foreach ($posts as $type => $ids) {
        app(MyService::class)->collect($type, $ids);
    }
});
```

Модуль, который сам выводит записи из своего кеша, сообщает о них остальным:

```php
Registry::announcePosts(['posts' => $posts->pluck('id')->all()]);
```

### onSendMessage — пришло личное сообщение

Вызывается после создания диалогов и увеличения счётчика непрочитанных. `$user` — получатель,
автор берётся из `$message->author`, у системного письма `author_id` равен нулю.

Через это письмо проходят не только личные сообщения: уведомления о подарке, переводе денег,
ответе на комментарий и бане тоже приходят им.

```php
use App\Models\Message;
use App\Models\User;

Registry::onSendMessage(function (Message $message, User $user): void {
    if (! $message->author_id) {
        return; // системные не пересылаем
    }

    Telegram::notify($user, $message->text);
});
```

### onSaveStatistic — учёт посещения

Вызывается, когда ядро сохраняет визит. `$newHost` — признак нового хоста, `$hits` — просмотры,
накопленные сессией с прошлого сохранения:

```php
Registry::onSaveStatistic(function (bool $newHost, int $hits): void {
    (new CounterStatistic())->save($newHost, $hits);
});
```

### onAdminLog — действие администратора

Вызывается после отправки ответа, чтобы запись в журнал не задерживала страницу:

```php
use Illuminate\Http\Request;

Registry::onAdminLog(function (Request $request): void {
    Log::query()->create([
        'user_id' => auth()->id(),
        'request' => Str::substr($request->getRequestUri(), 0, 191),
    ]);
});
```

### onProfileValidate — проверка своих полей профиля

Поля добавляются через `Hook::add('profileFields', ...)`. `$strict` равен `false`, когда профиль
сохраняет администратор — обязательность полей тогда не проверяется.

`$validator` — `Illuminate\Validation\Validator` формы профиля: колбэк зовётся в её `after()`,
на сайте, в API и в админке. Ошибка добавляется к полю, форма подсветит его и вернёт ввод:

```php
use Illuminate\Validation\Validator;

Registry::onProfileValidate(function (User $user, Request $request, Validator $validator, bool $strict): void {
    if (mb_strlen((string) $request->input('city')) > 50) {
        $validator->errors()->add('city', 'Слишком длинное название');
    }
});
```

### onProfileSave — сохранение своих полей профиля

Вызывается после успешной валидации:

```php
Registry::onProfileSave(function (User $user, Request $request): void {
    UserField::query()->updateOrCreate(['user_id' => $user->id], ['city' => $request->input('city')]);
});
```

### backgroundPath — фоновый путь

Помечает адрес как опрашиваемый скриптом, а не человеком: визит по нему не сохраняется,
пользователь не поднимается в онлайне, счётчики хостов и хитов не крутятся.

Нужен для api-маршрутов: там визит пишет `CheckToken`, снять её через `withoutMiddleware` нельзя,
она же и авторизует. В вебе то же самое достигается исключением `SaveStatistic` у маршрута.

```php
Registry::backgroundPath('api/notifier/check');
```

### faqAbility и faqReward — строки FAQ

Страница `/faq` перечисляет, что открывает набранный актив и за что начисляют актив и деньги.
Модуль добавляет туда свои строки: метка — ключ перевода, пороги и суммы — имена настроек.
Значения читаются при выводе, строка с пустым порогом или без обеих сумм не показывается.

```php
Registry::faqAbility('forum::forums.faq_ability', 'editforumpoint');            // порог актива
Registry::faqReward('forum::forums.faq_reward', 'forum_point', 'forum_money'); // актив и деньги за действие
```

## Страница настроек модуля

Настройки модуля живут на отдельном маршруте, но выглядят как раздел настроек сайта:
слева та же панель с переходами, справа форма модуля.

Шаблон наследует layout ядра и отдаёт содержимое в секцию `settings`:

```blade
@extends('admin/settings/layout')

@section('title', __('mymodule::mymodule.settings'))

@section('breadcrumb')
    ...
@stop

@section('settings')
    <form method="post" action="{{ route('mymodule.settings.update') }}">
        @csrf
        ...
    </form>
@stop
```

Ссылка в панель добавляется хуком `adminSettingsNav` — модульные пункты
собираются в группу «Модули» под ядровыми:

```php
Hook::add('adminSettingsNav', static fn () => '<a class="nav-link" href="'
    . route('mymodule.settings') . '">' . __('mymodule::mymodule.settings') . '</a>');
```

Активный пункт подсвечивается по текущему URL, специально помечать ссылку не нужно.
Модуль, оставшийся на `@extends('layout')` с секцией `content`, продолжает работать
как отдельная страница — просто без боковой панели.

Контроллер настроек наследует `ModuleSettingController`: он открывает страницу, проверяет
и сохраняет форму. Свои правила модуль объявляет методом `rules()` (сообщения — `messages()`),
и тогда сохраняются только перечисленные в нём ключи — чужие имена из формы в настройки
не попадут. Без `rules()` сохраняются все поля `sets[...]`.

```php
class MyModuleSettingController extends ModuleSettingController
{
    protected string $view = 'mymodule::admin/settings/_mymodule';

    protected string $route = 'mymodule.settings';

    protected function rules(): array
    {
        return [
            'sets.mymodule_per_page' => ['required', 'integer', 'between:1,100'],
        ];
    }
}
```

Маршрут сохранения — `POST` на метод `update`. Страница настроек открыта только владельцу
сайта: контроллер сам добавляет `check.admin:boss`. Ошибка поля подсвечивается
по ключу через точку: `hasError('sets.mymodule_per_page')`.

## Морф-имена

Каждая модель, участвующая в Registry, объявляет морф-имя:

```php
public static string $morphName = 'articles';
```

Ядро регистрирует его в `Relation::enforceMorphMap()`. Ограничения:

- максимум **20 символов** (ширина колонки `relate_type` в БД);
- имя попадает в записи БД — после релиза модуля менять его нельзя.

## См. также

- [Модули](/docs/rotor-modules) — структура и разработка модуля
- [Хуки](/docs/rotor-hooks) — вставка HTML в шаблоны ядра
- [Реестр модулей](/docs/rotor-module-registry) — распространение модулей
