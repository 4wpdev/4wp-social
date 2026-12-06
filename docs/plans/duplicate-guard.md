# План: захист від дублів у Facebook і Instagram

ADR: [0011](../decisions/0011-duplicate-guard.md).

## Кроки

| # | Крок | Статус |
|---|---|---|
| 1 | ADR 0011, план | готово |
| 2 | Прод: версія плагіна, `forwp_social_db_version`, наявність `wp_forwp_social_metrics` (автор, команди нижче) | очікує |
| 3 | Прод: логи джобів з дублями — на якому кроці падає FB / IG після публікації (автор) | очікує |
| 4 | Звірити з кодом: повтори в адаптерах FB / IG, використання `remote_id` у `Queue`, UI `Remote_Link` для FB / IG | очікує |
| 5 | Звірити з документацією Graph API: поля `/{ig-user-id}/media`, `/{page-id}/video_reels` (або `/videos`) | очікує |
| 6 | ADR → «Прийнято», перелік файлів коду → «виконайте» | очікує |
| 7 | Код: перевірка дублів, статус `needs_review`, дії адміна, захист повтору за `remote_id` | очікує |
| 8 | Тести, версія, changelog, `SPEC.md`, `README.md`, `readme.txt` | очікує |
| 9 | Ручна перевірка на `4wpdev.local`, потім прод (автор) | очікує |

Команди для кроку 2:

```
wp plugin get 4wp-social --field=version
wp option get forwp_social_db_version
wp db query "SHOW TABLE STATUS LIKE 'wp_forwp_social_metrics'"
```

## Файли (попередньо, уточнити на кроці 4)

| Файл | Що |
|---|---|
| `src/Modules/Posting/Duplicate_Guard.php` (новий) | нормалізація тексту, пошук збігу серед записів мережі |
| `src/Modules/Analytics/Sources/Instagram_Source.php`, `Facebook_Source.php` | публічний метод «список записів» для перевірки |
| `src/Modules/Posting/Job_Repository.php` | статус `NEEDS_REVIEW` |
| `src/Modules/Posting/Queue.php` | перевірка перед FB / IG; не повторювати, якщо є `remote_id` |
| `src/Modules/Posting/Post_Metabox.php`, `Admin_Menu` (черга) | дії «Опублікувати все одно» / «Прив'язати до існуючого», зміна прив'язки |
| `src/Modules/Posting/Remote_Link.php` | прив'язка з `needs_review` |
| `src/Cli/Commands.php`, `Queue_Inspector.php` | показ `needs_review` |
| `tests/unit/DuplicateGuardTest.php` (новий) | тести нормалізації й збігу |
| `4wp-social.php`, `readme.txt`, `README.md`, `docs/SPEC.md` | версія, changelog, опис |

## Перевірки

| Перевірка | Результат |
|---|---|
| `php -l` | |
| `composer lint` | |
| `composer test` | |
| Дубль за назвою → `needs_review` (IG) | |
| Дубль за назвою → `needs_review` (FB) | |
| «Опублікувати все одно» | |
| «Прив'язати до існуючого» | |
| Повтор `failed` з `remote_id` не публікує вдруге | |
| Ручна зміна прив'язки на сторінці поста | |
