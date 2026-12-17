# adminp

WorldSkills Event Platform на Laravel 12. Панель организаторов и API участников.

## Запуск в PowerShell

Нужны Composer и PHP 8.2–8.4 с PDO SQLite. На PHP 8.5 зависимости из архива выводят предупреждения об устаревших методах.

Для новой копии проекта положите исходный db-dump.sql из files.rar в database. Дамп с регистрационными кодами, локальная база и .env исключены из Git.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php setup.php
```

В уже настроенной папке WS достаточно запустить сервер.

```powershell
php -d display_errors=0 -S 127.0.0.1:8097 -t public
```

Откройте http://127.0.0.1:8097/login и используйте данные организатора из задания. При настройке веб-сервера укажите корнем только public. Тесты запускаются через php vendor/bin/pest.

## Проверка

В исходной базе пять событий за 2018–2020 годы. Создайте будущее мероприятие для проверки GET /api/v1/events. Добавьте билет, канал, комнату и сессию. Для докладов отчёт учитывает все регистрации мероприятия, для мастер-классов только регистрации конкретной сессии.

API под /api/v1 поддерживает POST login, POST logout, GET events, GET organizers/{org}/events/{slug}, POST organizers/{org}/events/{slug}/registration и GET registrations. Защищённые запросы используют параметр token из ответа login. Предписанный заданием MD5 от username предсказуем, используйте приложение только для учебной демонстрации.

Для оценки выполните POST /api/v1/ratings/event/{id} или /api/v1/ratings/session/{id} с token и JSON-полем rating от 1 до 5. Для мероприятия доступно поле comment. Повторная отправка обновляет оценку. Дамп не содержит отметок фактического посещения, поэтому проверяются дата и регистрация, а для мастер-класса также запись на сессию.

