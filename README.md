## Что было найдено в мониторинге

Prometheus собирает метрики компонентов из конфигурации `docker/prometheus/prometheus.yml`: nginx, php-fpm, PostgreSQL, приложение, Alertmanager и black-box exporter. Black-box exporter проверяет HTTP-доступность приложения и nginx. Опционально можно включить сбор метрик контейнеров через cAdvisor.

Приложение уже отдавало HTTP-метрики `http_requests_total` и `http_request_duration_seconds`, а также бизнес-метрику `app_notes_created_total`. Исходные алерты обнаруживали недоступность компонентов и health-check, высокий процент HTTP-ошибок и задержки, насыщение пула php-fpm, недоступность PostgreSQL и нехватку его соединений.

**Пробел:** в исходном стенде не было механизма запуска фоновых задач и метрик, по которым можно понять, запускались ли они и завершились ли успешно. Поэтому остановившаяся или регулярно падающая cron-задача осталась бы незаметной.

## Что добавлено и где

### Метрики и мониторинг фоновых задач

- `app/src/CronTask.php` — общий интерфейс фоновой задачи.
- `app/src/CleanupSessionsTask.php` — задача, удаляющая из PostgreSQL истёкшие сессии.
- `app/src/CronRunner.php` — запуск задачи, блокировка параллельных запусков через PostgreSQL advisory lock и запись результата выполнения.
- `app/bin/cron.php` — точка входа для запуска задачи.
- `docker/php/cron.d/app-cron` — расписание: запуск задачи раз в минуту.
- `docker/php/cron-entrypoint.sh` — подготовка окружения cron-контейнера и запуск демона.
- `docker/php/Dockerfile` — установка cron и добавление его конфигурации в PHP-образ.
- `compose.yaml` — сервис `scheduler`, который запускает cron и подключается к PostgreSQL.
- `docker/postgres/initdb/03-app-features.sql` — таблицы для сессий и состояния cron-задач. Скрипт идемпотентный и подходит для повторного применения.

Состояние задачи хранится в `app_cron_status` в PostgreSQL, поэтому не теряется при перезапуске scheduler. В `app/src/Metrics.php` добавлена публикация метрик:

- `app_cron_last_success_timestamp_seconds` — время последнего успешного запуска;
- `app_cron_runs` — накопленные запуски с разбивкой по результату;
- `app_cron_last_duration_seconds` — длительность последнего запуска;
- `app_cron_consecutive_failures` — число последовательных ошибок.

В `app/public/metrics.php` эти метрики включаются в ответ эндпоинта приложения. В `docker/prometheus/rules/alerts.yml` добавлены алерты `CronJobNeverRun`, `CronJobStale` и `CronJobFailures`. Их инструкции по диагностике находятся в `docs/runbooks/CronJobStale.md`. `/health.php` проверяет соединение с БД и наличие таблиц, требуемых миграциями, поэтому сервис становится ready только после `make migrate`.

В `docker/grafana/dashboards/service/service-overview.json` добавлены панели для heartbeat, результатов запусков, длительности и последовательных ошибок. Источник данных уже настроен через Grafana provisioning, поэтому вручную добавлять datasource не нужно.

### PostgreSQL-сессии

- `app/src/PostgresSessionHandler.php` — собственная реализация PHP session handler на PostgreSQL, вместо файлового хранилища.
- `app/src/Session.php` — регистрация обработчика и параметры cookie: HttpOnly и SameSite=Lax.
- `app/src/SessionController.php` — маршрут для проверки сохранения сессии между запросами.
- `app/src/Metrics.php` — счётчик `session_store_operations_total` с метками операции и результата.
- `docker/postgres/initdb/03-app-features.sql` — таблица `app_sessions` и индекс для поиска истёкших записей.
- `SESSION_TTL` в `.env.example` — настройка времени жизни сессии в секундах.

Очистка истёкших записей выполняется фоновой задачей `cleanup_sessions`, а не только случайным запуском PHP garbage collector.

### Маршрутизация и контроллеры

- `app/public/index.php` теперь является front controller: он создаёт запрос, настраивает маршруты и передаёт обработку контроллеру.
- `app/src/Request.php` и `app/src/Response.php` — простые объекты запроса и ответа.
- `app/src/Router.php` — сопоставление HTTP-метода и пути с контроллером. Неизвестный путь возвращает 404, неверный метод для известного пути — 405.
- `app/src/AbstractController.php` — базовый абстрактный контроллер.
- `app/src/HomeController.php` и `app/src/NoteController.php` — главная страница и создание заметки.
- `app/src/SessionController.php` — демонстрация работы PostgreSQL-сессии.

В `app/src/Router.php` и `app/instrumentation/prepend.php` также согласованы имена маршрутов в HTTP-метриках: для динамических маршрутов ID заменяется на `:id`, а неизвестные URL объединяются в `other`. Это сохраняет разбивку метрик по маршрутам и ограничивает кардинальность Prometheus.

### MVC, валидация и авторизация

- `app/src/ParameterValidator.php` задаёт контракт валидатора; `RequiredValidator`, `EmailValidator` и `StringLengthValidator` проверяют обязательные поля, email и ограничения длины.
- `app/src/AbstractRequest.php` — базовый сценарий POST-запроса: проверка метода, параметров, бизнес-логики и затем вызов `execute($payload)`. Конкретные запросы — `RegisterUserRequest`, `LoginUserRequest` и `LogoutUserRequest`.
- `app/src/ResponseModel.php` — модель результата use-case: успех/ошибка, field errors, HTTP-статус и путь для redirect. `FrontendController` превращает результат в HTML-форму, ошибку или redirect.
- `app/src/UserRepository.php` — параметризованные SQL-запросы к таблице пользователей.
- `app/src/Log.php` — структурированные JSON-логи в stderr с request ID для связи nginx/PHP/PostgreSQL.
- `app/tests/run.php` — самодостаточные unit/smoke-проверки, запускаются через `make test` без дополнительных Composer-пакетов.
- `app/src/AuthService.php` — регистрация, вход, текущий пользователь и выход. Пароль хранится только как `password_hash`, при входе проверяется через `password_verify`; после входа меняется ID сессии. Формы защищены CSRF-токеном из серверной сессии.
- `app/src/FrontendController.php` обрабатывает GET/POST `/register`, GET/POST `/login` и POST `/logout`; маршруты зарегистрированы в `app/public/index.php`. Главная страница показывает состояние авторизации и ссылки на соответствующие действия.
- `docker/postgres/initdb/04-auth.sql` создаёт `app_users` с уникальным email и хешем пароля.

При запуске нового PostgreSQL-тома initdb заранее создаёт таблицы сессий, cron и пользователей. `make migrate` запускает версионированные миграции приложения; они идемпотентно согласованы с этими initdb-таблицами и также подходят для уже существующего тома.

### REST API для SPA

Добавлены JSON-эндпоинты авторизации и CRUD для досок, колонок и карточек. `Request` читает JSON, `Router` поддерживает динамические ID-маршруты, а ответы API используют единые `data`/`error` envelopes. Все сущности доски ограничены владельцем; изменяющие запросы требуют CSRF-токен из сессии.

- `/api/auth/*` — получение CSRF-токена, регистрация, вход, выход и текущий пользователь.
- `/api/boards` и `/api/boards/{id}` — CRUD досок; подробный ответ включает колонки и карточки.
- `/api/boards/{id}/columns`, `/api/columns/{id}` — CRUD колонок.
- `/api/columns/{id}/cards`, `/api/cards/{id}` — CRUD карточек и перемещение карточки в колонку того же пользователя.
- `docs/api.md` — контракт, валидация, CSRF и примеры запросов.

В `app/src/Models` находятся типизированные модели строк, а `BoardRepository`, `BoardColumnRepository` и `CardRepository` инкапсулируют параметризованные PDO-запросы. Позиции при создании назначаются под блокировкой родительской доски/колонки. Пока data-mapper слой использует PDO напрямую, без добавления Eloquent и дополнительных Composer-зависимостей.

### Миграции и конфигурация

- `app/src/MigrationRunner.php` применяет файлы в лексикографическом порядке, пишет историю в `app_schema_migrations` и сериализует параллельные запуски advisory lock'ом PostgreSQL.
- `app/database/migrations/*.sql` описывают сессии, cron-состояние, пользователей (совместимо со старой схемой), доски, колонки и карточки; внешние ключи каскадно удаляют дочерние сущности.
- `make init` создаёт приватный ключ `APP_CONFIG_KEY` в локальном `.env`. `make config-encrypt` зашифровывает DB-настройки через libsodium secretbox в `app/config/database.enc` с правами владельца; файл и `.env` игнорируются Git.
- `Database::connect()` использует зашифрованный файл, если он создан, и сохраняет переменные окружения как fallback для запуска без него. После смены DB-параметров заново выполните `make config-encrypt`; в окружении, где fallback запрещён, задайте `APP_CONFIG_REQUIRED=1`.
- `make test` запускает изолированные проверки валидаторов, JSON-запросов, роутера и шифрования без требования к работающей БД; `make test-db` проверяет PostgreSQL CRUD, изоляцию владельцев, позиции и каскадное удаление после миграций.

## Как проверить

Запуск стенда из корня репозитория:

```bash
make init
make up
make composer
make config-encrypt
make migrate
make test
make test-db
make mon-up
```

В браузере откройте главную страницу приложения `http://127.0.0.1:8080/`:

1. **Регистрация:** выберите «Регистрация», создайте пользователя с email и паролем длиной от 8 символов. При успехе произойдёт redirect на главную, где будет показан email вошедшего пользователя.
2. **Валидация:** попробуйте отправить пустые поля, некорректный email, пароль короче 8 символов и несовпадающее подтверждение пароля. Форма должна показать ошибки, а в БД не должна появиться учётная запись.
3. **Вход:** нажмите «Выйти», затем войдите с созданным email и паролем. Проверьте также неверный пароль — приложение показывает общую ошибку авторизации.
4. **Выход:** нажмите «Выйти» и убедитесь, что главная снова показывает ссылки «Регистрация» и «Вход».
5. **Защита от повторной регистрации:** попробуйте зарегистрировать тот же email ещё раз — форма сообщит, что адрес занят.

Сессия использует PostgreSQL storage. Чтобы проверить прежнюю функциональность сессий, откройте `/session` несколько раз в том же браузере: счётчик посещений должен сохраняться.

Для проверки сохранения пользователя в БД:

```bash
docker compose exec postgres psql -U app -d app -c "SELECT id, email, created_at FROM app_users;"
```

Маршруты `/register` и `/login` доступны через браузер; `/logout` принимает только POST и отправляется формой на главной странице. Регистрация и вход используют CSRF-токен; пароли хранятся как хеши, а не открытым текстом.
