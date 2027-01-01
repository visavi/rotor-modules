# Artisan-команды

## Установка и обслуживание

```bash
php artisan app:permission
```
Устанавливает права на запись для директорий `storage`, `bootstrap/cache`, `public/uploads`, `public/assets/modules`.

```bash
php artisan module:sync
```
Синхронизирует активные модули с ядром: создаёт символические ссылки `public/assets/modules/{module}` → `modules/{Module}/resources/assets`, перепубликует файлы из секции `publish` и сбрасывает кеш модулей. Запускается автоматически при деплое и обновлении ядра.

```bash
php artisan module:registry modules --base-url=https://example.com/modules -o registry.json
```
Собирает `registry.json` из локальных модулей (`module.php` + `changelog.md`) для публикации своего реестра. Подробнее — [Модули → Свой реестр](/docs/rotor-modules).

```bash
php artisan search:import
```
Синхронизирует существующие записи БД с поисковым индексом. Запускать после первой установки или при сбое индекса.

```bash
php artisan docs:sync
php artisan docs:sync --branch=12.x
```
Скачивает Laravel-документацию с репозитория `laravelsu/docs` в `modules/Docs/resources/laravel-docs/`. По умолчанию ветка `13.x`.

## Разработка модулей

```bash
php artisan make:module Notes --model=Note --admin --api
```
Создаёт каркас модуля. `--model` добавляет модель с миграцией, `--admin` — страницу настроек, `--api` — методы API. Ещё есть `--helpers`, `--config`, `--middleware` и `--force` (перезаписать существующий).

```bash
php artisan module:check Notes
```
Проверяет модуль, в том числе ещё не установленный: синтаксис, несуществующие классы, хуки, шаблоны и переводы, маршруты без защиты, формы без `@csrf`, устаревшие функции. Печатает файл, строку и что исправить.

```bash
php artisan module:migrate
```
Выполняет новые миграции включённых модулей: обычный `php artisan migrate` их не видит.

## Очистка данных

```bash
php artisan delete:files    # удаляет прикреплённые файлы без владельца
php artisan delete:logs     # удаляет устаревшие записи логов
php artisan delete:pending  # удаляет пользователей со статусом «ожидающий»
php artisan delete:polls    # удаляет устаревшие опросы
php artisan delete:readers  # удаляет устаревшие записи читателей
php artisan delete:dialogues # удаляет старые диалоги
```

## Вспомогательные

```bash
php artisan lang:compare ru en   # сравнивает два языковых файла, выводит отличия
```

## Расписание (Cron)

Следующие команды запускаются автоматически по расписанию — достаточно добавить одну запись в crontab:

```
* * * * * php /path-to-site/artisan schedule:run >> /dev/null 2>&1
```

| Команда | Расписание |
|---------|-----------|
| `delete:files` | ежедневно |
| `delete:logs` | ежедневно |
| `delete:pending` | ежедневно |
| `delete:dialogues` | ежедневно |
| `delete:polls` | еженедельно |
| `delete:readers` | еженедельно |

## Команды модулей

Каждый модуль может добавлять собственные команды. Файлы из `modules/{Module}/Console/` регистрируются автоматически, а расписание модуль задаёт ключом `schedule` в `module.php`.

Например, «Почтовая рассылка» (MailNotify):

```bash
php artisan add:subscribers  # напоминание о непрочитанных сообщениях, каждый час
php artisan add:birthdays    # поздравления с днём рождения, ежедневно в 07:00
```
