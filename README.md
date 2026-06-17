# Order Service

Асинхронная обработка заказов: PHP 8.4, Laravel 12, PostgreSQL, Redis.

Клиент создаёт заказ через API (`pending`), worker забирает job из очереди, резервирует остатки и переводит заказ в `confirmed` или `failed`.

## Запуск

Нужны Docker и Docker Compose. В репозитории должен лежать `composer.lock`.

```powershell
git clone <repository-url> order-service
cd order-service
Copy-Item .env.example .env
docker compose up --build -d
```

После старта:

- API: http://127.0.0.1:8080
- health: http://127.0.0.1:8080/up

Миграции и сиды выполняет контейнер `app`. Очередь обрабатывает `worker`.

```powershell
docker compose ps
docker compose exec app php artisan test
```

## API

### POST /api/orders

```json
{
  "customer": {"name": "Alex", "email": "alex@example.com"},
  "items": [{"product_id": 1, "quantity": 2}]
}
```

Ответ `201`, заказ в статусе `pending`. Через секунду worker переведёт его в `confirmed` или `failed`.

### GET /api/orders/{id}

Текущий статус заказа, позиции, `total_amount` (после подтверждения), `failure_reason` (если failed).

## Проверка руками

После `db:seed` в каталоге 5 товаров. У `Logitech C920` (id=5) остаток 1 — удобно для проверки нехватки и гонок.

```powershell
# создать заказ
$body = @{
    customer = @{ name = "Alex"; email = "alex@example.com" }
    items    = @(@{ product_id = 1; quantity = 2 })
} | ConvertTo-Json -Depth 3

$r = Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8080/api/orders `
    -ContentType "application/json" -Body $body

Start-Sleep -Seconds 2
Invoke-RestMethod "http://127.0.0.1:8080/api/orders/$($r.data.id)"
```

```bash
curl -X POST http://127.0.0.1:8080/api/orders \
  -H "Content-Type: application/json" \
  -d '{"customer":{"name":"Alex","email":"alex@example.com"},"items":[{"product_id":1,"quantity":2}]}'

curl http://127.0.0.1:8080/api/orders/1
```

## Как устроено

```
OrderController -> OrderCreator -> ProcessOrderJob (Redis)
                                        |
                                   OrderProcessor
                                        |
                              StockReservationService
```

- `OrderCreator` — пишет заказ в БД, ставит job после commit
- `OrderProcessor` — основная логика обработки, повторный запуск безопасен
- `StockReservationService` — списание остатков под `FOR UPDATE`, запись в `stock_reservations`

Повторная обработка: если заказ уже `confirmed`/`failed` — пропуск; если резервы уже есть, но статус ещё `pending` — досчитываем сумму без повторного списания.

## Docker Compose

| Сервис | Роль |
|--------|------|
| nginx | HTTP, порт 8080 |
| app | PHP-FPM, миграции при старте |
| worker | `queue:work redis` |
| postgres | БД |
| redis | очередь |

```powershell
docker compose logs -f worker
docker compose exec app php artisan queue:failed
docker compose down          # остановить
docker compose down -v       # сбросить БД
```

## Windows

Если сборка падает из‑за кириллицы в пути (`C:\Users\лsus\...`), перенесите проект:

```powershell
Copy-Item -Path "C:\Users\лsus\Desktop\test\*" -Destination C:\Projects\order-service -Recurse -Force
cd C:\Projects\order-service
docker compose up --build -d
```

Типичные проблемы:

- `composer install` exit 2 — нет `composer.lock` или старый Laravel 11 в зависимостях
- `entrypoint.sh: no such file or directory` — CRLF; пересоберите: `docker compose build --no-cache app`
- connection refused — Docker не запущен или контейнеры упали (`docker compose ps`, `docker compose logs app`)

## Без Docker

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
# DB_HOST=127.0.0.1, REDIS_HOST=127.0.0.1
php artisan migrate --seed
php artisan serve
php artisan queue:work redis
```
