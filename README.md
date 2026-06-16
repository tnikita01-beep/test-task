# Order Service

Сервис асинхронной обработки заказов на **PHP 8.3**, **Laravel 11**, **PostgreSQL** и **Redis** (брокер очередей).

## Быстрый старт (с нуля)

Требования: Docker и Docker Compose.

```bash
git clone <repository-url> order-service
cd order-service
cp .env.example .env
docker compose up --build -d
```

После старта:
- API: http://localhost:8080
- Health check: http://localhost:8080/up

Миграции и сиды выполняются автоматически при запуске контейнеров `app` и `worker`.

### Проверка работы

```bash
# Создать заказ
curl -X POST http://localhost:8080/api/orders \
  -H "Content-Type: application/json" \
  -d '{
    "customer": {"name": "John Doe", "email": "john@example.com"},
    "items": [{"product_id": 1, "quantity": 2}]
  }'

# Получить статус (подставьте id из ответа)
curl http://localhost:8080/api/orders/1
```

### Тесты

```bash
docker compose exec app php artisan test
```

## API

### POST /api/orders

Создаёт заказ в статусе `pending` и ставит задачу в очередь.

**Тело запроса:**

```json
{
  "customer": {
    "name": "John Doe",
    "email": "john@example.com"
  },
  "items": [
    {"product_id": 1, "quantity": 2}
  ]
}
```

**Ответ:** `201 Created` с данными заказа.

**Ошибки валидации:** `422 Unprocessable Entity`.

### GET /api/orders/{id}

Возвращает заказ: статус, позиции, итоговую сумму (после обработки), причину ошибки (для `failed`).

## Архитектура

```
HTTP (Controller) → Domain Services → Models / DB
                         ↓
                   ProcessOrderJob (Queue)
```

### Доменный слой (`app/Domain/Order/`)

| Класс | Ответственность |
|-------|-----------------|
| `OrderCreator` | Создание заказа и позиций, dispatch job |
| `OrderProcessor` | Оркестрация обработки, идемпотентность |
| `StockReservationService` | Резервирование остатков и расчёт суммы |

Контроллеры тонкие: валидация → DTO → сервис → Resource.

### Очереди

- Брокер: **Redis**
- Job: `ProcessOrderJob` — 3 попытки, backoff `5s → 30s → 60s`
- Упавшие job сохраняются в таблицу `failed_jobs` (`php artisan queue:failed`)

### Идемпотентность

1. Заказ в финальном статусе (`confirmed` / `failed`) — повторная обработка пропускается.
2. Таблица `stock_reservations` с уникальным ключом `(order_id, product_id)` — повторное резервирование не дублируется.
3. Если резервы уже созданы, но заказ ещё `pending` (сбой между шагами), процессор завершает заказ без повторного списания.

### Конкурентность (race condition)

Резервирование выполняется в транзакции:

1. `SELECT ... FOR UPDATE` на строку товара — сериализация параллельных заказов.
2. Условный `UPDATE products SET stock_quantity = stock_quantity - N WHERE stock_quantity >= N` — атомарная проверка и списание.

Два заказа на последнюю единицу: один получит `confirmed`, второй — `failed` с понятной причиной.

## Схема данных

- `products` — каталог и остатки
- `orders` — заказы (`pending` → `confirmed` | `failed`)
- `order_items` — позиции с зафиксированной ценой на момент заказа
- `stock_reservations` — факт резервирования (идемпотентность)
- `failed_jobs` — упавшие задачи очереди

Сиды создают 5 товаров, включая `Webcam HD` с остатком **1** — для проверки конкурентности.

## Docker Compose

| Сервис | Назначение |
|--------|------------|
| `app` | PHP-FPM 8.3 |
| `nginx` | Веб-сервер, порт 8080 |
| `worker` | `php artisan queue:work` |
| `postgres` | PostgreSQL 16 |
| `redis` | Брокер очередей |

## Решения и компромиссы

**Что сделано:**
- Доменная логика вынесена из контроллеров и jobs
- Пессимистичные блокировки + условный UPDATE для склада
- Явная таблица резервов для идемпотентности
- Feature-тест создания заказа + unit-тесты резервирования

**Что бы доработал при большем времени:**
- Интеграционный тест конкурентных заказов (параллельные HTTP-запросы / несколько workers)
- Outbox pattern для гарантированной доставки job после commit
- События домена (`OrderConfirmed`, `OrderFailed`) и подписчики
- API pagination, фильтрация заказов
- Observability: structured logging, метрики очереди
- Отмена резерва при отмене заказа (compensating transaction)
- CI pipeline (GitHub Actions) с прогоном тестов

## Структура проекта

```
app/
  Domain/Order/     # бизнес-логика
  Http/             # контроллеры, requests, resources
  Jobs/             # ProcessOrderJob
  Models/
database/
  migrations/
  seeders/
docker/
  nginx/
  php/
tests/
  Feature/
  Unit/
```

## Локальная разработка без Docker

```bash
composer install
cp .env.example .env
php artisan key:generate
# Настроить PostgreSQL и Redis в .env
php artisan migrate --seed
php artisan serve
php artisan queue:work redis
```
