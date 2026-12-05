# SKAY SaaS Upgrade — инструкция по внедрению

## Архитектура
```
┌─────────────────────────────────────────────┐
│ Центральная БД (config['db'])               │
│  users (org_id, role: owner|admin|manager)  │
│  organizations (db_name → БД организации)   │
│  api_tokens, api_rate, login_attempts       │
└──────────────┬──────────────────────────────┘
               │ 1 организация = 1 БД каталога
   ┌───────────┴───────────┬─────────────┐
   ▼                     ▼             ▼
БД org-1              БД org-2      БД org-3
products,             products,     products,
suppliers,            suppliers,   suppliers,
product_edits...      ...           ...
```
Иерархия ролей: **owner** (владелец, создал организацию) → **admin** → **manager**.
`Auth::isAdmin()` теперь считает owner тоже админом — старые проверки не ломаются.

## Шаг 1. Бэкап!
```bash
mysqldump -u USER -p skay_catalog > backup_$(date +%F).sql
```

## Шаг 2. Файлы
Скопируй из архива поверх проекта:
- `src/DB.php` (добавлен `useDatabase()` — остальное без изменений)
- `src/Tenant.php`, `src/EditHistory.php`, `src/ApiAuth.php` — новые
- `src/Controllers/ApiProductsController.php` — новый

## Шаг 3. Апгрейд БД
```bash
php scripts/upgrade_to_saas.php
```
Существующая БД станет организацией #1, admin → owner.

## Шаг 4. Патчи (см. папку `patches/`)
1. `index.php.patch` — подключения, security-заголовки, Tenant в auth-группе, роуты v2, закрытие публичных /api/v1/*
2. `Auth.php.patch` — owner в isAdmin() + антибрутфорс
3. `ProductController.patch` — запись истории правок + блок в карточке
4. `settings_language.patch` — перенос языка в настройки

В `views/layout.php` подключи:
```html
<link rel="stylesheet" href="/assets/app-polish.css">
<script src="/assets/app-toast.js" defer></script>
```

## Шаг 5. HTTPS (обязательно!)
```bash
apt install certbot python3-certbot-nginx
certbot --nginx -d твой-домен.com
```

## Шаг 6. API-токены
```bash
php scripts/api_token.php create --org=1 --name="Основной обмен"
```

## Использование API v2
Один товар:
```bash
curl -X POST http://домен/api/v2/products   -H "Authorization: Bearer sk_live_..."   -H "Content-Type: application/json"   -d '{"sku":"A-100","name":"Насос Aquatica","price":1299,"stock":15,"currency":"UAH"}'
```
Пачка (до 200):
```bash
curl -X POST http://домен/api/v2/products/batch   -H "Authorization: Bearer sk_live_..."   -H "Content-Type: application/json"   -d '{"items":[
        {"vendor_code":"V-1","supplier_id":2,"name":"Товар 1","price":100},
        {"vendor_code":"V-2","supplier_id":2,"name":"Товар 2","price":200}
      ]}'
```
Ответ батча — по каждому элементу: `created` / `updated` / `error` + сводка.
Идентификация: `sku`, либо `vendor_code` + `supplier_id`. Каждая правка через API пишется в историю (имя = название токена).

## Rate limits
- API: 120 запросов/мин на токен (таблица `api_rate`)
- Логин: 5 попыток → блок 10 мин (таблица `login_attempts`)

## Новая организация (для нового клиента)
```sql
CREATE DATABASE skay_org_2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
-- накатить на неё схему каталога (та же, что в Installer)
INSERT INTO organizations (name, slug, db_name, owner_id) VALUES ('Клиент 2','client-2','skay_org_2', NULL);
-- создать owner-пользователя с org_id=2
```

## Чек-лист безопасности после внедрения
- [ ] Публичные `/api/v1/*` закрыты токеном или удалены
- [ ] HTTPS работает, HTTP редиректит
- [ ] `config.php` недоступен извне (лежит выше `public/`)
- [ ] Пароль admin сменён, у каждого человека — свой логин
- [ ] Бэкапы по cron (у тебя уже есть BackupService)
