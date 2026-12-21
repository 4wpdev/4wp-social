# Mastodon: постинг через API

Створено: 2026-12-22. Рішення: [ADR 0022](../decisions/0022-mastodon-posting.md).

## Кроки

| # | Крок | Статус |
|---|---|---|
| 1 | Звірити документацію API | зроблено |
| 2 | «Виконайте» на перелік файлів | зроблено |
| 3 | ADR, код, тести, документація | зроблено |
| 4 | Новий токен, підключення в «Accounts», конектор у «Platforms» | очікує (автор) |
| 5 | Перша публікація | очікує (автор) |
| 6 | Версія 0.16.0 у `4wp-social.php` і `Stable tag` | зроблено |

## Файли

| Файл | Що |
|---|---|
| `src/Api/Mastodon_Client.php` | акаунт, завантаження медіа, пост |
| `src/Auth/Mastodon_Account.php`, `views/partials/account-mastodon.php`, `views/partials/tab-accounts.php` | сервер і токен |
| `src/Modules/Posting/Adapters/Mastodon_Adapter.php` | пакет → пост |
| `src/Plugin.php`, `Adapter_Registry.php`, `Platform_Registry.php` | реєстрація |
| `tests/unit/MastodonTest.php`, `tests/unit/CrosspostTest.php` | тести |

## Перевірки

| Перевірка | Результат |
|---|---|
| `composer test` | 154 тести, без помилок |
| PHPCS нових файлів | без помилок |
| Токен і акаунт на mastodon.social | так |
| Завантаження зображення, відео зі звуком і без | так |
| Право `write:statuses` (порожній пост → `422`, а не `403`) | так |
| Реальна публікація | — |
