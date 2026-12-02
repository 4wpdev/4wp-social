# Імплементація: Google Business Profile — Local Posts

**Статус:** у списку імплементацій (додано 2026-12-01), не розпочато.
**Джерело:** https://developers.google.com/my-business/content/posts-data

## Що
Нова api-платформа: публікація апдейтів у Google Business Profile (`accounts/{id}/locations/{id}/localPosts` → `create`).

## Поля поста (з документації — звірити при старті)
- `topicType`: `STANDARD` (апдейт), `EVENT`, `OFFER`.
- `summary` — текст.
- `callToAction` — `actionType` (напр. `LEARN_MORE`) + `url`.
- `media` — фото через `sourceUrl`; мінімум 400×300.

## Передумови (дії автора)
- Заявка Google на доступ до Business Profile API для GCP-проєкту.
- OAuth від власника профілю; scope — **уточнити** за документацією.

## Перший кейс
Анонс 4WP Account 1.2.0 (текст + кнопка Learn more → https://4wp.dev/plugin/4wp-account/ + `icon-1024x1024.png`).
