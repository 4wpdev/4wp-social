# Панель 4WP Social у редакторі

Створено: 2026-12-13. Статус: **код готовий, чекає перевірки автором на Local**. Рішення: ADR 0014.

| Файл | Що |
|---|---|
| `assets/editor-sidebar.js` | Панель, перенесення трьох блоків |
| `src/Modules/Posting/Post_Metabox.php` | Підключення скрипту в редакторі блоків |
| `assets/admin.css` | Приховати порожні блоки у вкладці Post |
| `views/partials/tab-documentation.php`, `readme.txt` | Опис |

| Перевірка | Результат |
|---|---|
| `php -l`, `composer lint`, `composer test` | |
| Іконка в шапці, три блоки в панелі, їх немає у вкладці Post | |
| Вибір медіа зберігається після Save | |
