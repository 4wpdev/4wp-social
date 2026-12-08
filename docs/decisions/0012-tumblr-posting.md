# 0012. Постинг у Tumblr через Tumblr API v2 (OAuth2 + NPF)
Дата: 2026-12-08 · Статус: Прийнято (реалізовано в 0.9.0)

## Контекст
Потрібен крос-постинг матеріалів у блог Tumblr. За ADR 0001 весь крос-постинг — у 4WP Social (не в 4WP SEO Helper). Звірено з документацією Tumblr (github.com/tumblr/docs: api.md, npf-spec.md, 2026-12-08):
- Застосунок реєструється на `https://www.tumblr.com/oauth/apps`; OAuth2 доступний лише з вказаним OAuth2 redirect URL.
- Авторизація `www.tumblr.com/oauth2/authorize` (`client_id`, `response_type=code`, `scope` через пробіл, `state`, `redirect_uri`). Scopes: `basic`, `write`, `offline_access`.
- Код → `POST https://api.tumblr.com/v2/oauth2/token` (`grant_type=authorization_code`) → `access_token` (у прикладі `expires_in` 2520 с ≈ 42 хв) і `refresh_token` (лише з `offline_access`). Оновлення — той самий URL з `grant_type=refresh_token`; у відповіді новий `refresh_token`. Запити — `Authorization: Bearer`.
- Обов'язковий сталий `User-Agent` — інакше застосунок можуть заблокувати.
- Блоги користувача — `GET /v2/user/info` → `response.user.blogs[]` (`name`, `url`, `title`, `primary`, `type`). Ідентифікатор блогу — ім'я, hostname або `uuid` (`uuid` не змінюється при зміні імені чи домену).
- Публікація — один запит `POST /v2/blog/{blog-identifier}/posts` у форматі NPF: `content` (блоки `text`, `image`, `link`, `video`), `tags` (через кому), `state` (`published` | `queue` | `draft` | `private`), `publish_on` (лише з `queue`), `source_url`. Відповідь `201` з `response.id` (рядок); URL поста у відповіді немає.
- Блок `link` — достатньо `url`, Tumblr сам бере OpenGraph. Зображення — `media[].url` або multipart-завантаження (частина `json` + файли за `identifier`).
- Ліміти: 250 постів, 250 зображень, 20 відео (60 хв) на день на користувача; 1000 запитів/год і 5000/день на ключ застосунку; перевищення — `429`. Залишок — `GET /v2/user/limits`.
- Текстовий блок — до 4096 символів.
- App Review для постингу від імені користувачів у документації не знайдено.

## Рішення
- Окрема платформа `tumblr.com` за зразком `Threads_Adapter`; маркери `Text_Capable_Interface` і `Image_Capable_Interface`:
  - `src/Api/Tumblr_Client.php` — `user/info`, створення NPF-поста, отримання поста для URL;
  - `src/Auth/Tumblr_OAuth_Provider.php` — OAuth2, scopes `basic write offline_access`, оновлення токена з заміною `refresh_token`; токен — через `Token_Store`, ключі застосунку — через `Credentials_Store`;
  - `src/Modules/Posting/Adapters/Tumblr_Adapter.php` — `Platform_Adapter_Interface`.
- Після підключення автор обирає блог зі списку `user/info`; зберігаємо `uuid` (запасний варіант — `name`), за замовчуванням — `primary`.
- Перша версія — пост із блоків: `text` (текст платформи без кінцевого посилання) + `image` (обкладинка, завантажується multipart — працює й на локальному сайті) + `link` на матеріал. Теги — з пакета, `source_url` — URL матеріалу. Публічний пакет → `published`, інший → `private`; `queue`/`publish_on` — пізніше.
- Відео (multipart, ліміти 20/день) — окремим ADR.
- URL поста — `post_url` з `GET /v2/blog/{blog}/posts?id=` **(перевірити на реальній відповіді)**; якщо немає — `{blog url}/post/{id}`.
- Помилки авторизації й `400.*` — без повтору; `429`, `403.8023` / `403.8004` (денні ліміти), 5xx і мережеві — повтор через чергу.

## Що потрібно
1. Застосунок Tumblr на tumblr.com/oauth/apps: consumer key / secret, OAuth2 redirect URL з екрана Accounts.
2. Три класи вище + реєстрація в `Adapter_Registry` / `Platform_Registry` та іконка в `Platform_Icons`.
3. Вибір блогу в «Accounts» після підключення.
4. Тестовий блог Tumblr для перевірки на публічному сайті.

## Наслідки
- Нове підключення в «Accounts» з власними ключами Tumblr.
- Access-токен живе ~42 хв — оновлюємо перед кожним постингом; термін `refresh_token` у документації не вказано: якщо прострочений (`401`), потрібен Reconnect.
- Вимогу HTTPS для redirect URI в документації не знайдено — перевірити під час реєстрації застосунку.
