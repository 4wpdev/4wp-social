# 0009. Постинг у Threads через окреме підключення Threads API
Дата: 2026-11-26 · Статус: Прийнято

## Контекст
Потрібен крос-постинг матеріалів у Threads. Threads має власний API з окремим OAuth і окремим токеном користувача Threads; токен Facebook/Instagram з `Meta_OAuth_Provider` тут не діє. Звірено з документацією Meta (developers.facebook.com/docs/threads, 2026-11-26):
- Авторизація `https://threads.com/oauth/authorize` (`client_id`, `redirect_uri`, `scope` через кому, `response_type=code`, `state`). API — `graph.threads.com` (приймається й `graph.threads.net`).
- Код → `POST /oauth/access_token` → короткий токен (1 год) і `user_id`; → `GET /access_token?grant_type=th_exchange_token` → довготривалий (60 днів); оновлення `GET /refresh_access_token?grant_type=th_refresh_token` — лише для токена, старшого за 24 год і ще чинного.
- Публікація — двокрокова: контейнер `POST /v1.0/{user-id}/threads` (`media_type` TEXT | IMAGE | VIDEO, `CAROUSEL` — лише батьківський), далі `POST /v1.0/{user-id}/threads_publish` з `creation_id`; Meta радить чекати ~30 с. Статус контейнера: `FINISHED`, `IN_PROGRESS`, `ERROR`, `EXPIRED` (24 год), `PUBLISHED`. Посилання на пост — поле `permalink`.
- `link_attachment` — лише для TEXT; без нього прев'ю бере перше посилання тексту.
- Текст — до 500 символів, емодзі рахуються за байтами UTF-8. Зображення — JPEG/PNG до 8 МБ за публічним URL. Ліміт — 250 постів за 24 год.
- Вимогу HTTPS для redirect URI в документації не знайдено.

## Рішення
- Окрема платформа `threads.net` (ключ, що вже може бути ручним рядком на сайтах) за зразком `TikTok_Adapter`; маркер `Text_Capable_Interface` — публікація без відео й зображення:
  - `src/Api/Threads_Client.php` — контейнер, публікація, статус контейнера, permalink; запити від імені `user_id` з обміну коду (запасний варіант — `me`);
  - `src/Auth/Threads_OAuth_Provider.php` — OAuth Threads, обмін на довготривалий токен, оновлення через `th_refresh_token`; токен (і `user_id`) — лише через `Token_Store`, ключі застосунку — через `Credentials_Store`;
  - `src/Modules/Posting/Adapters/Threads_Adapter.php` — `Platform_Adapter_Interface`.
- Не перевикористовуємо `Meta_OAuth_Provider`: інший хост, scopes і токен. Потрібен застосунок Meta з use case «Access the Threads API» та його Threads app ID / secret.
- Scopes: `threads_basic`, `threads_content_publish`. Аналітика (`threads_manage_insights`) — окремим рішенням.
- Перша версія: TEXT (текст + прев'ю посилання на матеріал) та IMAGE (обкладинка або зображення запису з uploads). VIDEO і CAROUSEL — наступним ADR.
- Текст понад ліміт обрізається, посилання в кінці зберігається. Лише публічні пости.
- Помилки авторизації й контенту — без повтору; 429, 5xx і мережеві — повтор через чергу.

## Наслідки
- Нове підключення в «Accounts» з власними ключами Threads.
- Токен оновлюється лише під час постингу: якщо 60 днів нічого не публікувати, потрібен Reconnect.
- IMAGE працює лише на публічному сайті (Threads завантажує зображення за URL).
- Для постингу від імені інших акаунтів (не тестерів) застосунку потрібне App Review для `threads_content_publish` **(уточнити)**.
- Екран Accounts вимагає публічний HTTPS для redirect URI (обережно, як у Meta) — у документації Threads цього не знайдено, перевірити під час кроку 9.
