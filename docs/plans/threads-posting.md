# План: постинг у Threads (0.8.0)

ADR: [0009](../decisions/0009-threads-posting.md).

## Кроки

| # | Крок | Статус |
|---|---|---|
| 1 | ADR 0009, план | готово |
| 2 | Звірити з офіційною документацією Threads API пункти «(уточнити)» в ADR і коді | готово (2026-11-26): домен `threads.com`, `user_id` з обміну коду, емодзі = байти UTF-8 |
| 3 | Обсяг v1: TEXT + IMAGE → ADR «Прийнято» | готово |
| 4 | `Threads_Client`, `Threads_OAuth_Provider`, реєстрація в `OAuth_Controller` | готово |
| 5 | `Threads_Adapter`, `Text_Capable_Interface`, `Adapter_Registry`, рідери, `Platform_Registry` | готово |
| 6 | UI: картка Accounts і вибір у метабоксі — загальні, змін не потребують | готово |
| 7 | Юніт-тести `tests/unit/ThreadsTest.php` | готово |
| 8 | Версія 0.8.0, changelog, `SPEC.md`, `README.md`, `readme.txt` | готово |
| 9 | Застосунок Meta з Threads use case, ключі, Connect, тест TEXT / IMAGE на публічному сайті (автор) | очікує |

## Файли

| Файл | Що |
|---|---|
| `src/Api/Threads_Client.php` (новий) | `create_container`, `container_status`, `publish`, `permalink`, `me` |
| `src/Auth/Threads_OAuth_Provider.php` (новий) | OAuth, `th_exchange_token`, `th_refresh_token`, інструкція для Accounts |
| `src/Contracts/Text_Capable_Interface.php` (новий) | маркер: публікація без відео й зображення |
| `src/Modules/Posting/Adapters/Threads_Adapter.php` (новий) | TEXT / IMAGE, ліміт 500, `image_url()` з uploads, повтори |
| `src/Auth/OAuth_Controller.php` | реєстрація провайдера |
| `src/Modules/Posting/Adapter_Registry.php` | реєстрація адаптера, `accepts_text()` |
| `src/Modules/Posting/Post_Reader.php`, `Package_Reader.php` | без відео для `Text_Capable` |
| `src/Modules/Posting/Platform_Registry.php` | рядок `threads.net` (вимкнений), `ADDED` |
| `tests/unit/ThreadsTest.php` (новий), `tests/unit/CrosspostTest.php` | тести; приклад ручної платформи `threads.net` → `mastodon.social` |
| `4wp-social.php`, `readme.txt`, `README.md`, `docs/SPEC.md` | 0.8.0, changelog, опис |

Ключ платформи — `threads.net` (не `threads.com`): він уже може бути ручним рядком на сайтах; такий рядок не дублюється, конектор прив'язується в налаштуваннях платформ.

## Статус на 2026-11-26

Код, тести й документація готові, ADR прийнято. Лишився крок 9 — дії автора в Meta for Developers і живий тест. Реліз 0.8.0 — після кроку 9.

## Перевірки

| Перевірка | Результат |
|---|---|
| `php -l` | ок |
| `phpcs` | змінені наявні файли — без нових зауважень; нові файли — лише «Missing doc comment» для методів інтерфейсу (як у `Pinterest_OAuth_Provider`, `Bluesky_Adapter`) |
| `composer test` | 103/104; падає `test_icons_svg_in_brand_color_and_letters_without_svg` (було до цього кроку) |
| Connect Threads | |
| Пост TEXT | |
| Пост IMAGE | |
