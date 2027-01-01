# Шаблоны

Rotor поддерживает несколько тем оформления. Темы хранятся в `resources/views/themes/`.

## Структура темы

```
resources/views/themes/my-theme/
├── layout.blade.php     # Основной layout
├── navbar.blade.php     # Навигационная панель
├── sidebar.blade.php    # Боковое меню
└── footer.blade.php     # Футер
```

## Выбор темы

Активная тема устанавливается в AdminPanel → Настройки → Оформление.

Имя активной темы лежит в настройке `themes`:

```php
setting('themes')       // тема сайта, например 'default'
getAvailableThemes()    // список установленных тем
```

У пользователя может быть своя тема (`$user->themes`) — она имеет приоритет над
настройкой сайта. Подстановкой занимается middleware `ApplySettings`.

## Переопределение шаблонов темой

Тема может подменять шаблоны модулей, не трогая их файлы. Для этого рядом с
`layout.blade.php` создаётся папка `views`, а внутри — папка с ключом модуля:

```
resources/views/themes/my-theme/
├── layout.blade.php
└── views/
    └── blog/
        └── index.blade.php     # вместо modules/Blog/resources/views/index.blade.php
```

Ключ модуля — его имя в snake_case, то же, что в неймспейсе шаблонов
(`blog::index` -> папка `blog`). Подстановкой занимается middleware `ApplySettings`.

Правка действует, только пока активна эта тема, и распространяется вместе с ней.
Для правок конкретного сайта, которые не должны зависеть от темы и переживают
обновление, есть каталог `resources/custom` — см. «[Свои правки](/docs/rotor-custom)».

Так же переопределяются и шаблоны ядра — те, что вызываются без неймспейса.
Путь внутри `views` повторяет путь оригинала:

```
resources/views/themes/my-theme/views/
├── layout_simple.blade.php     # вместо resources/views/layout_simple.blade.php
└── blog/index.blade.php        # вместо modules/Blog/resources/views/index.blade.php
```

Порядок поиска: `resources/custom` -> тема -> модуль (ядро).

## Основной layout

Каждый `layout.blade.php` должен подключать глобальный `layout`:

```blade
@extends('theme::layout')
```

А страницы модулей расширяют `layout`:

```blade
@extends('layout')
```

`layout.blade.php` в корне (`resources/views/layout.blade.php`) в свою очередь расширяет `theme::layout`.

## Секции

| Секция | Описание |
|--------|----------|
| `title` | Заголовок страницы (тег `<title>` и `<h1>`) |
| `description` | Мета-описание |
| `canonical` | Канонический URL |
| `breadcrumb` | Хлебные крошки |
| `content` | Основное содержимое |
| `header` | Дополнительный контент в шапке |

### Пример страницы

```blade
@extends('layout')

@section('title', 'Мой заголовок')

@section('description', 'Описание страницы для SEO')

@section('breadcrumb')
    <nav>
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="/"><i class="fas fa-home"></i></a></li>
            <li class="breadcrumb-item active">Мой раздел</li>
        </ol>
    </nav>
@stop

@section('content')
    <p>Контент страницы</p>
@stop
```

## Стеки скриптов и стилей

Для добавления CSS/JS только на конкретные страницы используйте `@push`:

```blade
@push('styles')
    <link rel="stylesheet" href="/assets/my.css">
@endpush

@push('scripts')
    <script src="/assets/my.js"></script>
@endpush
```

В теме они выводятся через:

```blade
@stack('styles')
@stack('scripts')
```

## Создание темы

Тема — это папка с blade-файлами; она появляется в списке сразу, как только создана.

### Со сборкой

1. Скопируйте `resources/views/themes/default` с новым именем
2. Скопируйте `resources/themes/default` — исходники стилей темы
3. Добавьте точку входа `resources/themes/<имя>/js/app.js` в `input` в `vite.config.js`
4. Соберите: `npm run build`
5. Активируйте в AdminPanel → Настройки

### Без сборки

Не требует npm и правок `vite.config.js` — готовый пример лежит
в `resources/views/themes/simple`.

1. Создайте `resources/views/themes/<имя>` с `layout.blade.php`
2. Положите свои `style.css` и `app.js` в `public/themes/<имя>`
3. В layout подключите общие файлы ядра и свои:

```blade
@vite('resources/css/bootstrap.scss')
@vite('resources/themes/vendor.scss')
@vite('resources/js/main.js')
<link rel="stylesheet" href="{{ asset('/themes/<имя>/style.css') }}">
```

4. Активируйте в AdminPanel → Настройки

Оформление задаётся CSS-переменными Bootstrap (`--bs-primary` и другие), подробнее —
в разделе «Сборка ресурсов».

### Что обязан отдавать layout

```blade
@translation                 {{-- переводы для js --}}
@yield('navbar')             {{-- @includeIf('theme::navbar') --}}
@yield('sidebar')            {{-- @includeIf('theme::sidebar'), если он есть --}}
@yield('titlebar')
@yield('flash')
@section('advertTop') @hook('advertTop') @show
@yield('content')
@section('advertBottom') @hook('advertBottom') @show
@yield('footer')             {{-- @includeIf('theme::footer') --}}
@stack('styles')
@stack('scripts')            {{-- сюда попадают модалки языка и правки комментариев --}}
@hook('head') @hook('footer') @hook('contentStart') @hook('contentEnd')
```

Шапка, меню, футер и реклама подключаются секциями, а не через `@include` и `@hook` напрямую:
так страница может их погасить. На этом построен `layout_simple` — он наследует
макет темы (значит, стили подключает сама тема) и отдаёт пустые секции:

```blade
@extends('theme::layout')

@section('navbar')@stop
@section('sidebar')@stop
@section('titlebar')@stop
@section('footer')@stop
@section('advertTop')@stop
@section('advertBottom')@stop
```

Так выводятся бан по IP и закрытый сайт. Если тема сдвигает контент под шапку или боковое
меню (`margin-top`, `margin-left`), отступ нужно снимать, когда их нет на странице —
иначе служебная страница съедет:

```scss
body:not(:has(.app-header)) .app-content { margin-top: 0; }
body:not(:has(.app-sidebar)) .app-content { margin-left: 0; }
```

Если часть футера по разметке стоит вне контента прямо в макете, например копирайт,
оберните её в `@hasSection('footer')`: на служебной странице она погаснет вместе с футером.
Так сделано в теме motor.

## Хелперы в шаблонах

```blade
{{ setting('title') }}          {{-- настройка сайта --}}
{{ auth()->user()?->login }}    {{-- поле текущего пользователя или null --}}
{{ isAdmin() }}                 {{-- true если администратор --}}
{{ showOnline() }}              {{-- количество онлайн --}}
@hook('hookName')               {{-- точка вставки хука --}}
```

## Превью картинок

Картинку из вложений выводите превью, а не оригиналом: оригинал бывает до 1500px
и весит в разы больше. Превью создаётся при первом показе и дальше отдаётся как статика.
Формат превью — webp. Формат оригинала остаётся, если webp вышел тяжелее исходника
(скриншот текста в png) или GD на хостинге собран без webp.

```blade
@use('App\Services\ThumbnailService')

{{-- По ширине блока медиа, 700px --}}
<img src="{{ $file->thumbnail(ThumbnailService::MEDIA) }}" alt="{{ $file->name }}" class="img-fluid">

{{-- Квадратная миниатюра 150px --}}
<img src="{{ $file->thumbnail(ThumbnailService::SQUARE) }}" alt="{{ $file->name }}">
```

Для gif, svg и файлов, которые не картинки, `thumbnail()` вернёт исходный адрес,
поэтому проверять тип перед вызовом не нужно. Ссылку на полный размер оставляйте
на `$file->path`. Превью удаляются вместе с файлом через `$file->delete()`.

## Иконки

Движок использует [Font Awesome 7](https://fontawesome.com/icons). Примеры:

```blade
<i class="fas fa-home"></i>
<i class="far fa-user"></i>
<i class="fa-solid fa-gear"></i>
```

## Ассеты модуля

Файлы CSS/JS/изображений для модуля размещаются в `modules/MyModule/resources/assets/`.

После установки модуля они доступны по ссылке `public/assets/modules/mymodules/`: имя модуля строчными, слитно, во множественном числе.

Обращение из шаблона:

```blade
<img src="/assets/modules/mymodules/logo.png" alt="Logo">
<link rel="stylesheet" href="/assets/modules/mymodules/style.css">
```

## Bootstrap 5

Темы используют [Bootstrap 5.3](https://getbootstrap.com/docs/5.3/). Доступны все его компоненты: grid, утилиты, карточки, модалки и т.д.

Поддерживается тёмная тема через `data-bs-theme="dark"` на теге `<html>`. Переключение работает через cookie `theme`.
