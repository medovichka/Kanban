# Kanban

Учебный проект: kanban-борд на чистом PHP 8.5 (без фреймворка), SQLite, php-fpm
за nginx, всё в Docker Compose. Состоит из двух частей:

- **`app/`** — приложение (домашнее задание 1: сессии в БД, cron-задачи,
  абстрактный контроллер и маршрутизация);
- **`monitoring/`** — мониторинг учебного стенда (домашнее задание 2, форк
  [local_zoo_for_vyatgu](https://github.com/romicharroyo/local_zoo_for_vyatgu)):
  Prometheus, Grafana, Alertmanager, экспортеры, новые метрики/алерты/дашборд.
  Подробный разбор — в [README-monitoring.md](README-monitoring.md).

---

# Домашнее задание 1

Три требования и то, где они реализованы:

| Требование | Реализация |
|---|---|
| Кастомный механизм сессий не на файлах | `app/src/Session/` — сессии в БД (`sessions`, `session_data`), cookie, TTL, ротация id, CSRF |
| Механизм крон-задач | `app/src/Cron/` + `app/bin/cron.php` + сервис `scheduler` в compose |
| Абстрактный контроллер и маршрутизация | `app/src/Http/Controller.php`, `app/src/Routing/`, таблица `app/config/routes.php` |

## Схема БД

Миграции — `app/db/migrations/` (phinx), применяются через `php bin/console migrate`.

```
users(id, name, email UNIQUE, password, created_at, updated_at)
groups(id, name, description, …)
group_user(group_id, user_id, is_admin, joined_at, PK(group_id, user_id))
boards(id, group_id→groups, user_id→users, title, …)
board_settings(id, board_id→boards, setting_key, setting_value, updated_by→users,
               UNIQUE(board_id, setting_key))
columns(id, board_id→boards, title, position, …)
cards(id, column_id→columns, user_id→users, title, description, position, …)
sessions(id, user_id→users, ip_address, user_agent, created_at,
         last_activity_at, expires_at)
session_data(session_id→sessions, data_key, data_value, PK(session_id, data_key))
cron_runs(id, job, status, message, duration_ms, started_at, finished_at)
cron_locks(job PK, locked_until, locked_by)
```

`cards.user_id` добавлен отдельной миграцией
`20261207120000_add_user_id_to_cards_table.php`: у старых карточек автора
нет, при удалении пользователя карточки остаются (`ON DELETE SET NULL`).

Приложение работает со схемой через Eloquent, и его подключение собирается
из переменных окружения: `DB_DRIVER=pgsql` плюс `DB_HOST`/`DB_PORT`/
`DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` переключают `App\Database\Connection`
на PostgreSQL. Миграции phinx читает из отдельного `app/phinx.yml`, поэтому для
другой базы нужен свой environment в нём.

## Сессии в БД

```
app/src/Session/
  SessionDriver.php          интерфейс хранилища (read/write/destroy/gc/generateId/healthy)
  DatabaseSessionDriver.php  реализация на БД: sessions + session_data, очистка по expires_at
  ArraySessionDriver.php     реализация в памяти — для тестов и локального «потыкать»
  SessionManager.php         cookie, TTL со скользящим продлением, CSRF-токен
  Session.php                неизменяемый объект сессии, write-through в БД
  SessionData.php            прочитанное состояние
app/src/Http/InteractsWithSession.php   trait для контроллеров: session(), user(), flash(), cookie
app/src/Http/Middleware/Authenticate.php  «только с сессией» (401 для /api, редирект для HTML)
```

Почему не `session_start()` с файлами:

- одно хранилище для всех php-fpm реплик — не нужно привязывать пользователя к
  инстансу (`sticky sessions`);
- сессию можно посчитать и почистить SQL-запросом: cron-задача `sessions.gc`
  удаляет просроченные по `expires_at`, а не ждёт случайного срабатывания
  сборщика мусора PHP;
- сессии переживают деплой и пересоздание контейнера, их можно отозвать
  (`/dashboard` → «закрыть сессии на других устройствах», `DELETE /api/sessions/{id}`);
- в шапке `sessions` уже есть ip и user-agent — видно, «откуда я залогинен».

Безопасность: в cookie лежит только 43-символьный id (32 случайных байта
base64url), cookie — `HttpOnly; SameSite=Lax`, `Secure` при HTTPS; id
проверяется регуляркой и по таблице; при входе гостевая сессия удаляется и
создаётся новая (защита от session fixation); изменяющие запросы требуют
CSRF-токен (поле `_csrf` или заголовок `X-CSRF-Token`).

Таблицы (`app/db/migrations/20261103100000_create_sessions_tables.php`):

```
sessions(id PK, user_id→users ON DELETE CASCADE, ip_address, user_agent,
         created_at, last_activity_at, expires_at, индексы user_id, expires_at)
session_data(session_id→sessions, data_key, data_value, PK(session_id, data_key))
```

Драйвер выбирается в `app/config/config.php` (`session.driver` = `database` | `array`),
TTL — `session.lifetime`.

## Cron-задачи

```
app/src/Cron/
  JobInterface.php        name() + schedule() (cron-выражение) + run(CronContext): CronResult
  CronExpression.php      свой парсер 5-полевых выражений (*, */n, a-b, a,b) и nextRun()
  CronScheduler.php       тик: каким задачам пора → блокировка → запуск → журнал → метрики
  CronLock.php            не больше одного выполнения задачи одновременно (таблица cron_locks)
  CronHistory.php         журнал cron_runs: статус, длительность, время
  CronJobRegistry.php     реестр задач по имени
  Jobs/CleanupJobs.php    sessions.gc (*/10), cron.history_prune (0 3 * * *), app.health_probe (*/5)
  Jobs/HeartbeatJob.php   демо-задача * * * * *
app/config/cron.php       реестр задач и фабрики
app/bin/cron.php          CLI: --tick, --list, --job <name> [--now=...]
```

Как это работает:

- **Тик раз в минуту** запускает `php bin/cron.php --tick` (сервис `scheduler`
  в `compose.yaml` или строка в системном crontab). Расписание задач живёт в
  коде (`config/cron.php` + `schedule()` у класса), поэтому набор задач
  ревьюится вместе с кодом и одинаков на всех машинах.
- Каждый запуск: блокировка (`cron_locks`, SQLite — `BEGIN IMMEDIATE`), замер
  времени, запись в `cron_runs`, метрики `app_cron_runs_total{job,status}` и
  `app_cron_last_success_timestamp_seconds{job}`.
- Панель `GET /cron/status` и `GET /api/cron` показывают расписание, ближайший
  запуск, последний успех и журнал.

Проверка:

```bash
docker compose exec php php bin/cron.php --list
docker compose exec php php bin/cron.php --job sessions.gc
docker compose exec php php bin/cron.php --job demo.heartbeat --now="$(date '+%Y-%m-%d %H:%M'):00"
curl -s localhost:8080/api/cron
```

## Абстрактный контроллер и маршрутизация

```
app/src/Http/Controller.php        abstract handle(Request): Response + хуки before/after/teardown,
                                   service() (контейнер), хелперы view/json/redirect/error
app/src/Http/Request.php           запрос как объект (path, method, query, body, cookies, headers)
                                   + normalizePath() — /a//b/ == /a/b
app/src/Http/Response.php          ответ как объект, cookie/Set-Cookie, отправка
app/src/Routing/Route.php          шаблон с {параметрами}, только один сегмент на параметр
app/src/Routing/Router.php         группы (prefix + middleware + общий префикс имён), 404/405,
                                   генерация URL по имени, имя маршрута для метрик
app/src/Routing/MatchResult.php    найденный маршрут + middleware-конвейер
app/src/Routing/Exceptions/        404 / 405 (с Allow) / ошибка конфигурации маршрутов
app/src/Http/Middleware/           VerifyCsrfToken, Authenticate — классы с handle(Request, next, ...deps)
app/config/routes.php              таблица маршрутов
app/src/Container.php              контейнер зависимостей (контроллеры/ middleware не знают про глобалы)
app/src/Bootstrap/Application.php  инициализация: конфиг → БД → контейнер
app/public/index.php               ядро: маршрутизация, обработка исключений, метрики, ответ
```

Маршрут регистрируется на класс контроллера, действие выбирается по HTTP-методу
внутри `handle()` — так у URL один контроллер и общая логика не копируется.
Группа задаёт префикс и middleware сразу для пачки маршрутов:

```php
$router->group(['prefix' => '/api', 'middleware' => [Authenticate::class], 'name' => 'api.'], function (Router $r) {
    $r->add(['GET'], '/sessions', SessionController::class, ['name' => 'sessions.index']);
    $r->add(['DELETE'], '/sessions/{id}', SessionController::class, ['name' => 'sessions.destroy']);
});
```

| Маршрут | Что делает |
|---|---|
| `GET /` | Главная: диагностика, пользователи, состояние сессии |
| `GET/POST /register` | Регистрация (POST с CSRF) |
| `GET/POST /login` | Вход: проверка пароля, новая сессия в БД |
| `POST /logout` | Выход: сессия удаляется из БД, cookie стирается |
| `GET/POST /dashboard` | Кабинет: мои сессии, «закрыть остальные» |
| `GET /boards` | Фронтенд досок и колонок |
| `GET /api/boards`, `/api/boards/{id}/columns` | API досок и колонок |
| `GET /api/status` | JSON-статус: PHP, БД, таблица сессий (200/503) |
| `POST /api/register` | JSON-регистрация: `user`, `csrf_token` (201) |
| `POST /api/login` | JSON-вход: `user`, `csrf_token` (401 при неверном пароле) |
| `POST /api/logout` | JSON-выход, сессия удаляется из БД |
| `GET /api/me` | JSON: кто я + CSRF-токен (401 без сессии) |
| `GET /api/sessions` | JSON: мои активные сессии |
| `DELETE /api/sessions/{id}` | отозвать сессию по префиксу id |
| `POST /api/sessions/destroy-all` | закрыть все, кроме текущей |
| `GET /api/cron`, `GET /cron/status` | расписание и журнал cron |
| `GET /health.php` | health для compose/blackbox |

Проверить маршрутизацию без nginx: `php bin/console routes` — таблица
маршрутов; `php bin/console test:smoke` — сквозной прогон без nginx.

### MVC-запросы, ответы и авторизация

```
app/src/Mvc/Request/
  Parameter.php                 параметр-валидатор: normalize() + validate()
  Parameters/                   StringParameter, EmailParameter, PasswordParameter
  AbstractRequest.php           параметры, валидация, values()/errors(), execute()
app/src/Mvc/Response/
  ResponseModel.php             модель ответа: toResponse(), сессия/cookie
  HtmlResponse.php              HTML-ответ
  RedirectResponse.php          редирект
  JsonResponse.php              JSON-ответ
app/src/Http/Requests/          RegisterRequest, LoginRequest, LogoutRequest — параметры + полезная нагрузка
app/src/Auth/
  Authenticator.php             пользователь из сессии, регистрация, вход, выход
  AuthResult.php                результат авторизации: user, session, errors
app/src/Http/Controllers/FrontendController.php  register/login/logout
```

Маршрут может задать действие через атрибут `action`; `Router` передаёт его
в `Controller::before()`, а `FrontendController::handle()` вызывает нужный
метод. Параметры формы проверяются до `execute()`: `AbstractRequest`
собирает значения через валидаторы, а контроллер при ошибках сохраняет
сообщения и старые значения в flash-сессию. Авторизация вынесена в
`Authenticator` и работает поверх `SessionManager`; `InteractsWithSession`
и middleware `Authenticate` используют его же.

### API досок, колонок и карточек

Все методы требуют авторизации (`Authenticate`), изменяющие — CSRF-токена
(заголовок `X-CSRF-Token` или поле `_csrf`). Тело запросов — JSON
(поддерживается и `application/x-www-form-urlencoded`).

| Метод | Маршрут | Действие |
|---|---|---|
| GET | `/api/boards` | список досок пользователя |
| POST | `/api/boards` | создать доску (`title`) |
| POST | `/api/boards/{boardId}` | переименовать доску (`title`) |
| DELETE | `/api/boards/{boardId}` | удалить доску |
| GET | `/api/boards/{boardId}/columns` | колонки доски |
| POST | `/api/boards/{boardId}/columns` | создать колонку (`title`) |
| POST | `/api/boards/{boardId}/columns/{columnId}` | переименовать колонку (`title`) |
| DELETE | `/api/boards/{boardId}/columns/{columnId}` | удалить колонку |
| POST | `/api/boards/{boardId}/columns/positions` | задать позиции: `{"positions":{"column_id":0,...}}` |
| GET | `/api/boards/{boardId}/columns/{columnId}/cards` | карточки колонки |
| POST | `/api/boards/{boardId}/columns/{columnId}/cards` | создать карточку (`title`, `description`) |
| POST | `/api/cards/{cardId}` | изменить карточку (`title`, `description`) |
| DELETE | `/api/cards/{cardId}` | удалить карточку |
| POST | `/api/cards/{cardId}/move` | перенести: `{"column_id":3,"position":0}` |

`POST /api/boards/{id}/delete` и `POST /api/boards/{id}/columns/{id}/delete`
оставлены как совместимые алиасы `DELETE` — старый клиент (`boards.js`) ходит
именно по ним.

Ответы: `boards`, `board`, `board_columns`, `board_column`, `cards`, `card`,
`deleted`; ошибки — `validation_failed` (422), `board_not_found` /
`board_column_not_found` / `card_not_found` (404), `unauthorized` (401).
Нечисловой id в URL (`/api/boards/abc/columns`) — это `validation_failed`
(422), а не 404: это ошибка в запросе, а не отсутствие объекта.

```
app/src/Boards/BoardService.php       операции с досками и колонками, проверка владельца
app/src/Cards/CardService.php         операции с карточками; moveCard() переносит
                                      карточку между колонками и уплотняет позиции
app/src/Models/Board.php              Eloquent-модель boards
app/src/Models/BoardColumn.php        Eloquent-модель columns
app/src/Models/Card.php               Eloquent-модель cards
app/src/Http/Controllers/Api/BoardController.php
app/src/Http/Requests/Boards/         CreateBoardRequest, UpdateBoardRequest,
                                      CreateBoardColumnRequest, UpdateBoardColumnRequest,
                                      CreateBoardCardRequest, UpdateBoardCardRequest,
                                      MoveBoardCardRequest
app/src/Http/Controllers/BoardsPageController.php  страница /boards
app/src/Http/Views/boards.php         разметка интерфейса
app/public/assets/boards.css          стили страницы досок
app/public/assets/store.js            стор: состояние, редьюсер, селекторы
app/public/assets/boards.js           клиентская логика (fetch + <dialog> + рендер)
```

Страница `/boards` — минимальный фронтенд: список досок, создание,
переименование и удаление, колонки доски, переименование/удаление и
перестановка колонок кнопками «←»/«→» с сохранением через
`newOrdinalPositions`.

Данные страницы лежат в одном сторе `public/assets/store.js` (форма API как у
Redux: `dispatch`, `getState`, `subscribe`, редьюсер и селекторы, без
зависимостей и сборки). Ответы сервера раскладываются в состояние, а интерфейс
перерисовывает единственная подписка — поэтому у доски и её колонок нет вторых
копий:

- колонки хранятся по id доски, и счётчик «(N)» в списке для загруженной доски
  считается из этого же кэша, так что после создания/удаления колонки второй
  запрос `GET /boards` не нужен;
- выбранная доска живёт в состоянии, а адресная строка следует за ним
  (`?board=…`) — кнопки «назад/вперёд» и обновление страницы восстанавливают
  выбор;
- перестановка колонок — оптимистичный `columns/moved` и один `POST positions`;
  устаревший ответ отбрасывается, если пользователь уже переключил доску.

Логика стора — чистый JS без DOM, её проверяет `node tests/js/store.test.mjs`
(из `app/`); браузер и сборка для этого не нужны.

### Конфигурация

Секреты не лежат в репозитории: `app/config/config.php` читает их из окружения
(`.env` в корне, шаблон — `.env.example`).

| Переменная | Зачем |
|---|---|
| `APP_KEY` | ключ шифрования конфига (base64 от 32 байт), `php config/secret.php key` |
| `DB_DRIVER` | `sqlite` (по умолчанию), `pgsql` или `mysql` |
| `DB_PATH` | путь к файлу SQLite |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | серверные драйверы |

(список — что читает `config.php`; в `compose.yaml` проброшены `DB_DRIVER` и
`DB_PATH`, остальные добавляются в `environment` вместе с сервисом БД)

Любое значение конфига можно хранить зашифрованным: `php config/secret.php
encrypt "пароль"` печатает строку `enc:...`, её можно вставить вместо
`getenv(...)`. При загрузке такие значения расшифровываются
(`App\Config::load()`), без `APP_KEY` приложение падает с понятной ошибкой.
`php config/secret.php check` проверяет, что ключ подходит к конфигу.

## Запуск

```bash
docker compose up -d --build
```

Всё остальное делается само. Сервис `php` собирается из
`docker/php/Dockerfile` (PHP 8.5-fpm + `pdo_sqlite`, `intl`, `zip`, `apcu`),
а `docker/php/entrypoint.sh` при первом старте:

1. ставит `composer install`, если нет `app/vendor/autoload.php`;
2. генерирует `APP_KEY` в `app/db/app.key`, если он не задан в `.env`
   (ключ переживает пересоздание контейнера);
3. применяет миграции (`php bin/console migrate` — только непримененные);
4. передаёт управление в `php-fpm`.

Сервис `scheduler` раз в минуту делает `php bin/cron.php --tick`; он же дожидается
зависимостей и читает ключ из `app/db/app.key`.

Приложение — http://127.0.0.1:8080/. Если открывать с удалённого сервера:

```bash
ssh -L 8080:localhost:8080 user@сервер   # в другом терминале
```

### Переменные окружения

Всё необязательное: без `.env` используется SQLite и сгенерированный ключ.

| Переменная | Назначение |
|---|---|
| `NGINX_PORT` | порт на 127.0.0.1 (по умолчанию 8080) |
| `APP_KEY` | base64 от 32 байт; пусто — ключ сгенерируется в `app/db/app.key` |
| `APP_METRICS_ENABLED` | `1` включает `/metrics.php` (вместе с `compose.monitoring.yaml`) |
| `DB_DRIVER`, `DB_PATH` | `sqlite` (по умолчанию) и путь к файлу БД |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | серверные драйверы |
| `OPENWEATHER_API_KEY` | ключ OpenWeather для `/weather` и `/api/weather`; без него погода недоступна |
| `OPENWEATHER_BASE_URL` | базовый адрес API (по умолчанию `https://api.openweathermap.org`) |

Любое значение конфига можно хранить зашифрованным: `php config/secret.php
encrypt "пароль"` печатает строку `enc:...`, её можно вставить вместо
`getenv(...)`. При загрузке такие значения расшифровываются
(`App\Config::load()`). `php config/secret.php check` проверяет, что ключ
подходит к конфигу.

### Погода и ставки

Интеграция с OpenWeatherMap и ставки «сбудется / не сбудется» по прогнозу
Кирова. Прогноз на `/weather` и на главной виден всем; делать ставки могут
только авторизованные пользователи.

**API-клиент** — `app/src/Weather/OpenWeatherClient.php`: тонкая обёртка над
`/data/2.5/forecast` (GET, таймауты, только разрешённые HTTP-просмотры,
заголовки `Accept`, `User-Agent`). Транспорт внедряется через callable, поэтому
юнит-тесты не ходят в сеть. Все ошибки (нет ключа, таймаут, 4xx/5xx,
невалидный JSON) — `WeatherApiException`.

**Хранение данных** — `app/db/migrations/20261217120000_create_weather_bets_tables.php`:
- `users.balance` — баланс валюты пользователя;
- `wallet_daily_grants(user_id, grant_date, amount)` — журнал ежедневных
  начислений; уникальный ключ `(user_id, grant_date)` не даёт начислить 22
  единицы дважды при повторе тика;
- `weather_bets(user_id, target_date, choice, stake, status, payout, poll,
  created_at, resolved_at)` — ставки.

**Правила** — `app/src/Weather/BetService.php`, конфиг `bets.*` в
`app/config/config.php`:

- каждому пользователю раз в день начисляется 22 единицы (`GRANT_UNITS`);
- «сегодня 14-е → минимум на 16-е»: ставка принимается на дату от
  `today + 2` до `today + 5` (`MIN_DAYS`, `MAX_DAYS`);
- выбор `yes`/`no` = «сбудется»/«не сбудется», ставка 1..100 кредитов
  списывается с баланса атомарно (под `lockForUpdate`);
- в день `target_date` задача `weather.bets` (cron, `5 0 * * *`) проверяет
  ставки: прогноз сбылся (дата есть в прогнозе OpenWeather) → выигрыш
  `2·stake`, иначе 0. Ставки, закрытые задачей, получают `status`
  `won`/`lost` и `resolved_at`.

**Ручки для фронта** (`app/config/routes.php`, `WeatherController`,
`WeatherApiController`):

| Метод | Путь | Что делает |
|---|---|---|
| GET | `/weather` | HTML-страница прогноза Кирова всем; форма ставки — после входа |
| POST | `/weather` | форма ставки без JS (CSRF, flash-сообщения) |
| GET | `/api/weather` | JSON прогноза по дням (публично) |
| GET | `/api/bets` | мои ставки, баланс, допустимые даты, статистика |
| POST | `/api/bets` | ставка `{date, choice, stake}` → `201`, ошибка валидации → `422` |
| GET | `/api/me` | теперь отдаёт `user.balance` |

Cron-задача `weather.bets` зарегистрирована в `app/config/cron.php`; запуск
вручную: `php bin/cron.php --job weather.bets`.

### Мониторинг

```bash
docker compose -f compose.yaml -f compose.monitoring.yaml up -d --build
```

## Что проверено без запуска контейнеров

Подъём стенда в рамках задания не выполнялся (по условию). Что можно и что нельзя
проверить человеку, который будет сдавать:

- `docker compose -f compose.yaml -f compose.monitoring.yaml config` — проходит
  (сервисы, тома, `APP_METRICS_ENABLED`, `extra_hosts` сливаются правильно);
- `promtool check rules monitoring/prometheus/rules/alerts.yml` — запускается
  в `make mon-check`;
- `php bin/console test` — PHPUnit: юнит-тесты (конфиг и шифрование,
  cron-выражения, валидаторы) и интеграционные тесты карточек на реальной
  схеме БД; каждый тест откатывается в транзакции;
- `php bin/console test:smoke` (он же `php tests/smoke.php`) — сквозной прогон
  HTTP-слоя: маршруты, 404/405, CSRF, регистрация/вход/выход, доски, колонки,
  карточки. Без рабочей БД сценарий API пропускается, остальное проверяется;
- `php scripts/lint.sh` — `php -l` по всем файлам.

Для тестов можно не трогать рабочую базу — указать отдельный файл:

```bash
DB_PATH=/tmp/kanban-test.sqlite3 php bin/console migrate
DB_PATH=/tmp/kanban-test.sqlite3 php bin/console test
```

Ограничение по времени: если `php -l` в вашем окружении покажет ошибку — это
единственное, чего здесь не было возможности проверить автоматически (PHP на
машине, где готовился код, не установлен).

## Структура

```
app/                 приложение (PSR-4 App\ → src/)
  bin/               cron.php (планировщик), console.php (migrate, cron:*, routes, test)
  config/            config.php (+сессии, погода, ставки), routes.php (маршруты), cron.php (задачи), secret.php
  db/migrations/     phinx-миграции (пользователи, борды… + sessions/session_data + cron_* + weather_bets)
  instrumentation/   метрики для Prometheus (no-op, если APP_METRICS_ENABLED != 1)
  public/            index.php (ядро), health.php, metrics.php (внутренний порт 8081), demo/ (демо-эндпоинты)
  src/               Bootstrap, Container, Cron, Database, Http, Models, Routing,
                     Session, Auth, Mvc, Boards, Cards, Weather (OpenWeatherClient,
                     WeatherService, BetService, BetResolver)
  public/assets/     boards.css, boards.js, store.js — фронтенд досок
  tests/             PHPUnit: bootstrap.php, DatabaseTestCase.php, Unit/, Integration/
  tests/js/          node-проверки редьюсера стора (store.test.mjs)
  tests/Unit/Weather/ тесты API-клиента и правил ставок (без сети)
  tests/smoke.php    сквозная самопроверка HTTP-слоя
  phpunit.xml        конфигурация PHPUnit (юнит и интеграционные наборы)
docker/              php/ (Dockerfile, entrypoint.sh, php.ini, www.conf, monitoring.ini),
                     nginx/ (в т. ч. status.conf :8081), scheduler.sh
                     php — свой Dockerfile (расширения + composer) и entrypoint.sh:
                     зависимости, ключ и миграции при старте; nginx — стоковый
monitoring/          задание 2: Prometheus, rules, Alertmanager, blackbox, Grafana, runbooks
compose.yaml         nginx, php, scheduler
compose.monitoring.yaml  задание 2: Prometheus, Grafana, Alertmanager, Mailpit, экспортеры, cAdvisor
README-monitoring.md задание 2: что нашёл, что добавил, как проверить
```
