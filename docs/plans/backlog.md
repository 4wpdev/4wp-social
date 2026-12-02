# Backlog

Open tasks found in production use. Move a task to its own plan in `docs/plans/` when work starts.

## dev.to: cover image is not sent

- Seen: 2026-12-02, job #197 (post 8943, "WP-CLI 3.0", source `package`). The article was published, but without a cover image.
- Expected: the package cover (`cover.png` next to `dev.to.md`) shows up as the article's `main_image`.
- Check: how the dev.to adapter builds `main_image`. It must be a public URL; a local path or a Drive reference will not work.

## Queue: unapproved jobs block the queue

- `Job_Repository::due()` takes `LIMIT 2` (Queue::BATCH) of the oldest queued/processing jobs. `Queue::run()` only skips unapproved jobs after that.
- Result: two old unapproved jobs (#162, #159 from 2026-11-22) took up the batch on every run, and newer jobs never ran. Only "Run now" worked.
- Fix: filter approval in the query (or keep scanning past skipped jobs until the batch is filled).

## Queue: processing jobs stuck for days

- On 2026-12-02 there were jobs still processing since 2026-11-23 (#177, #178, #182, #194, …). The UI cannot delete a processing job.
- Fix: after a timeout (for example 24 h), set a processing job to failed with a message, so it can be retried or deleted from the UI.
- Clean up the old queued/processing jobs through the UI or the plugin, never with raw SQL on prod.
