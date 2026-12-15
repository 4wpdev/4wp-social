# План: GIF-платформи GIPHY і KLIPY (0.12.0)

Джерело задачі: `4wp.dev/tasks/social-gif-platforms/SOURCE.md` (15.12.2026). Рішення: ADR 0020 (створюється на «виконайте»).

## Що з'ясовано (документація, 15.12.2026)

| Платформа | API завантаження | Деталі |
|---|---|---|
| GIPHY | є | `POST https://upload.giphy.com/v1/gifs`; параметри `api_key` (обов'язковий), `file` (локальний файл) або `source_image_url`, `tags` (через кому), `source_post_url`, `username` (лише для схвалених застосунків). GIF або відео до 100 MB. Бета-ключ: 10 завантажень на день, без каналу. Відповідь у документації — лише `meta`; де id нового GIF — **(уточнити першим тестом)**. Сторінка GIF: `giphy.com/gifs/{slug}`; повний об'єкт — `GET api.giphy.com/v1/gifs/{id}`. Правило «не проксувати запити» в Best Practices написане для пошуку; чи стосується серверного upload — **(уточнити)**. |
| KLIPY | **немає** | Публічні API: пошук, тренди, стікери, кліпи, меми, AI emoji. Завантаження — лише вручну на сайті / через партнерську панель. Ключ: `partner.klipy.com`. |

## Кроки

| # | Крок | Статус |
|---|---|---|
| 1 | ADR 0020 + рядок у `docs/decisions/README.md` | ✅ |
| 2 | GIPHY: клієнт, акаунт (API key через `Credentials_Store`), адаптер | ✅ |
| 3 | KLIPY: ручна платформа (Manual_Flow): кнопка відкриває сторінку завантаження, URL вставляється руками | ✅ |
| 4 | Пакет: медіа `"id": "gif"`, платформи `giphy.com` / `klipy.com` у `meta.json` | ✅ GIF = `"cover"` запису платформи |
| 5 | Тести, docs, README, readme.txt (0.12.0) | ✅ |
| 6 | Хаб: GIF Abilities → `https://4wp.dev/abilities-api/`, GIF SDLC → `https://4wp.dev/sdlc/` | ✅ |
| 7 | Тест на `4wpdev.local`: SDLC GIF у GIPHY (бета-ключ), потім Abilities | ⏳ |

## Файли → що

| Файл | Дія |
|---|---|
| `src/Api/Giphy_Client.php` | новий: multipart upload `file` + `tags` + `source_post_url`; `GET /v1/gifs/{id}` для URL сторінки |
| `src/Auth/Giphy_Account.php` | новий: API key (і `username` для схваленого ключа), перевірка ключа |
| `src/Modules/Posting/Adapters/Giphy_Adapter.php` | новий: бере медіа `gif` з пакета, `source_post_url` = `{{original.url}}`, теги з файлу платформи |
| `src/Modules/Posting/Platform_Registry.php` | + `giphy.com` (api), + `klipy.com` (manual) |
| `src/Modules/Posting/Adapter_Registry.php`, `src/Plugin.php` | реєстрація GIPHY |
| `src/Modules/Posting/Platform_Icons.php` | іконки GIPHY, KLIPY |
| `src/Api/Http.php` | без змін: multipart збирає `Giphy_Client::multipart()` |
| `views/partials/account-giphy.php` | новий: поле ключа, посилання на developers.giphy.com, ліміт бета-ключа |
| `views/partials/tab-accounts.php`, `tab-documentation.php` | GIPHY у Accounts і в документації |
| `tests/unit/GiphyTest.php` | новий: запит upload (поля, файл), розбір відповіді, помилки |
| `docs/decisions/0020-gif-platforms.md`, `docs/decisions/README.md` | рішення |
| `README.md`, `readme.txt` | 0.12.0, changelog |

Поза репозиторієм (хаб, з дозволу автора):

| Файл | Дія |
|---|---|
| `Abilities-API/00-abilities-api-page/meta.json` | медіа `gif` = `abilities-api-loop.gif`; платформи `giphy.com`, `klipy.com` |
| `Abilities-API/00-abilities-api-page/giphy.com.md`, `klipy.com.md` | теги, джерело `https://4wp.dev/abilities-api/` |
| `Methodologies/sdlc/meta.json` | медіа `gif` = `sdlc-ai-took-build.gif` (уже в папці); платформи `giphy.com`, `klipy.com` |
| `Methodologies/sdlc/giphy.com.md`, `klipy.com.md` | теги, джерело `https://4wp.dev/sdlc/` |

## Перевірки

| Перевірка | Результат |
|---|---|
| `php -l`, `composer lint`, `composer test` | ✅ GIPHY 4/4; lint файлів GIPHY чистий; стара помилка `CrosspostTest` (іконка Threads) — не від цих змін |
| Accounts → GIPHY: ключ збережено, перевірка ключа | — |
| SDLC GIF → GIPHY з редактора, URL записано в пакет | — |
| KLIPY: ручний рядок, URL вставлено | — |
