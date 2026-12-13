# Hashnode: постинг через API

Створено: 2026-12-12. Статус: **код готовий, чекає перевірки автором на Local**.

## Логіка

```mermaid
flowchart TD
  TOK["Accounts: token + вибір блогу"]
  TOK --> PKG["Пакет: hashnode.com.md"]
  PKG --> PUB{"Публічний?"}
  PUB -- ні --> DR["createDraft"]
  PUB -- так --> EX{"Уже є на Hashnode?"}
  EX -- ні --> NEW["publishPost"]
  EX -- так --> UPD["updatePost"]
```

## Що кажуть мануали (звірено 2026-12-12)

| Питання | Факт |
|---|---|
| Доступ | Запис через API лише для блогу з **Hashnode Pro**: $5 на місяць або $50 на рік за місце |
| Адреса | `https://gql-beta.hashnode.com`. Стара `gql.hashnode.com` більше не працює (301 на оголошення) |
| Ключ | Personal Access Token: Account Settings → Developer → API tokens. Заголовок `Authorization: Bearer <token>` |
| Без Pro | Помилка `FORBIDDEN`: плагін показує її текст і не повторює запит. Тариф плагін не перевіряє |
| `publishPost` | Обов'язкові: `publicationId`, `title`, `contentMarkdown`. Також: `subtitle`, `coverImage` (рядок), `tags`, `originalArticleURL`, `metaDescription`, `seriesId` |
| `createDraft` | Обкладинка в іншому полі: `coverImageOptions.coverImageURL` |
| `updatePost` | Ті самі поля + `id` |
| Теги | До 15; `slug` обов'язковий, `name` ні |

Поля взято зі схеми самого API.

**(уточнити)** на реальному токені: чи приймає `coverImage` будь-який публічний URL. З локального сайту обкладинка, ймовірно, не завантажиться: URL не публічний.

Джерела: [зміна доступу](https://hashnode.com/changelog/2026-05-13-graphql-api-paid-access), [Pro](https://hashnode.com/pro), [опис API для агентів](https://hashnode.com/blog/hashnode-gql-agent-skill).

## Кроки

| # | Крок | Статус |
|---|---|---|
| 1 | Звірити документацію API | зроблено |
| 2 | «Виконайте» на перелік файлів | зроблено |
| 3 | ADR, код, тести, документація | зроблено |
| 4 | Local: ввести токен, обрати блог, перевірити панель | очікує (автор) |
| 5 | Доповнити матеріали в хабі (окремий дозвіл) | очікує |
| 6 | Перша публікація: чернетка, потім публічна | очікує (автор) |

## Файли

| Файл | Що |
|---|---|
| `docs/decisions/0013-hashnode-posting.md` (новий), `docs/decisions/README.md` | рішення |
| `src/Api/Hashnode_Client.php` (новий) | GraphQL: акаунт і блоги, публікація, оновлення, чернетка |
| `src/Auth/Hashnode_Account.php` (новий) | токен, перевірка, вибір блогу |
| `src/Modules/Posting/Adapters/Hashnode_Adapter.php` (новий) | пакет → поля Hashnode |
| `views/partials/account-hashnode.php` (новий), `views/partials/tab-accounts.php` | картка підключення |
| `src/Plugin.php`, `src/Modules/Posting/Adapter_Registry.php`, `src/Modules/Posting/Platform_Registry.php` | реєстрація |
| `src/Modules/Posting/Posting_Module.php`, `src/Modules/Posting/Abilities.php`, `views/partials/tab-documentation.php` | тексти: додати Hashnode |
| `tests/unit/HashnodeTest.php` (новий) | тести |
| `4wp-social.php`, `readme.txt`, `README.md`, `docs/CONCEPT.md` | версія, changelog, опис |
| `docs/plans/backlog.md`, цей план | статуси |

Команди: `php -l`, `composer lint`, `composer test`. Нових залежностей немає.

## Перевірки

| Перевірка | Результат |
|---|---|
| `php -l` | без помилок |
| `composer test` | 123 зі 124; падає старий тест іконки Threads (`CrosspostTest`), падав і до змін |
| `composer lint` | не проходить, як і раніше; у нових файлах лише зауваження до коментарів і одного відступу |
| Local: плагін завантажується, картка Hashnode виводиться | так |
| Local: запити до Hashnode | **заблоковано** налаштуванням сайту: треба додати `gql-beta.hashnode.com` до `WP_ACCESSIBLE_HOSTS` у `config/environments/development.php` |
| Local: токен прийнято, блог обрано | — |
| Local: платформу перемкнуто з ручної на API (збережений список сам не зміниться) | — |
| Блог без Pro: зрозуміла помилка, без повторів | — |
| Чернетка з'явилася в Hashnode | — |
| Публікація: canonical, теги, обкладинка | — |
| «Publish again» оновлює статтю, а не дублює | — |

## Матеріали

Тексти `hashnode.com.md` у хабі вже є для 5 матеріалів:

| Матеріал | У `meta.json` | Дія |
|---|---|---|
| `Architectures/di` | manual, ready | перевести на api |
| `Methodologies/false-affordance` | manual, ready | перевести на api |
| `development/Headless/Practice-using-REST-for-Headless` | manual, ready | перевести на api |
| `development/Headless/Practice-using-GraphQL-for-Headless` | manual, **posted** | не публікувати вдруге |
| `Career/06-who-are-you-wordpress-developer-in-2027` | файла `meta.json` немає | спершу пакет |

Для проби беремо перші три. Також у `scripts/audit/platforms.json` вказати `connector`. Решту (31 матеріал має `dev.to.md`) переводимо після успішної першої публікації.
