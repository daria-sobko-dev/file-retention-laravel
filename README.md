# File Retention (Laravel test task)

[![Tests](https://github.com/daria-sobko-dev/file-retention-laravel/actions/workflows/tests.yml/badge.svg)](https://github.com/daria-sobko-dev/file-retention-laravel/actions/workflows/tests.yml)
[![End-to-end (docker compose)](https://github.com/daria-sobko-dev/file-retention-laravel/actions/workflows/docker.yml/badge.svg)](https://github.com/daria-sobko-dev/file-retention-laravel/actions/workflows/docker.yml)

A small web app that stores PDF and DOCX files for a limited time.

- Upload one or more files from the browser without reloading the page (drag and drop, a progress bar and an error message per file). PDF and DOCX only, up to 10 MB each.
- See and manage your files on a separate page: name, size, upload time, time left, download, delete.
- Files are deleted automatically 24 hours after upload.
- Every deletion, manual or automatic, publishes a message to RabbitMQ. A queue worker consumes it and emails the address set in `NOTIFY_EMAIL`.

Stack: Laravel 13 (PHP 8.4), MySQL 8.4, RabbitMQ 3, Bootstrap 5 + jQuery, Docker Compose.

## Task requirements → where they are

| Requirement (from the task) | Where | How to check |
| --- | --- | --- |
| Async uploader for PDF and DOCX via a web page | `resources/views/files/upload.blade.php`, `public/js/upload.js`, `FileController@store` | Upload at `/`: no page reload, progress per file |
| File size limit (10 MB) | `StoreFileRequest` (`max:10240`), `docker/php/app.ini`, `docker/nginx/default.conf` | Upload an 11 MB PDF: "larger than 10 MB" |
| File info stored in the database | `stored_files` table, `app/Models/StoredFile.php` | `docker compose exec mysql mysql --default-character-set=utf8mb4 -ufile_retention -psecret file_retention -e "select original_name, deleted_reason, deleted_at, notified_at from stored_files"` |
| Separate page to manage files: list them | `/files`, `FileController@index`, `resources/views/files/index.blade.php` | Open "Manage files" |
| Delete files manually | `DELETE /files/{id}`, `FileController@destroy` → `FileDeletionService` | Delete button, confirm |
| Files deleted automatically 24 h after upload | `files:purge-expired` (every minute, `routes/console.php`), `FILE_TTL_MINUTES=1440` | `FILE_TTL_MINUTES=2 docker compose up` |
| After deletion, an email notification via RabbitMQ to the address in `.env` | `DeletionNotifier` → RabbitMQ queue `notifications` → `SendFileDeletedNotification` → `FileDeletedMail` to `NOTIFY_EMAIL` | Mailpit at :8025, RabbitMQ UI at :15672 |
| Publishing to RabbitMQ is required, real SMTP is optional | Real message in RabbitMQ; emails go to Mailpit (SMTP catcher) in Docker, to the log otherwise | `tests/Integration/RabbitMqNotificationTest.php` reads it from the queue |
| Notification on manual deletion too, not only after 24 h | Both paths call the same `FileDeletionService::delete()` | `DeletionTest` covers both reasons |
| Laravel + PHP 8, MySQL, RabbitMQ, Bootstrap + jQuery | Laravel 13 / PHP 8.4, MySQL 8.4, RabbitMQ 3, Bootstrap 5.3 + jQuery 3.8 | `composer.json`, `docker-compose.yml`, `public/vendor` |
| Docker / Docker Compose (a plus) | `Dockerfile`, `docker-compose.yml` | `docker compose up --build` |
| Code in a repository, launch guide in README.md | This repository, this file | — |

The management page covers Create (the upload page), Read (the list and downloads) and Delete. There's no "edit" action because the task only asks to view and delete.

## Run it

You need Docker with Compose v2.

```bash
git clone https://github.com/daria-sobko-dev/file-retention-laravel.git
cd file-retention-laravel
docker compose up --build
```

The first build takes a few minutes. Then open:

| What | Where |
| --- | --- |
| The app | http://localhost:8080 |
| Emails (Mailpit) | http://localhost:8025 |
| RabbitMQ management UI | http://localhost:15672 (guest / guest) |

No `.env` file or manual steps are needed: migrations run automatically, and an app key is generated on first start.

### See the 24-hour deletion in 2 minutes

```bash
FILE_TTL_MINUTES=2 docker compose up --build
```

1. Upload a file at http://localhost:8080. The Manage files page shows "Deleted in 2 min".
2. Wait about two minutes. The scheduler checks every minute, so the file disappears within 2–3 minutes.
3. Open Mailpit at http://localhost:8025. You'll find "File deleted: your-file.pdf ... was expired after the retention period".

Delete a file by hand on the Manage files page and a "deleted manually" email arrives within a second or two.

To change where notifications go, put `NOTIFY_EMAIL=you@example.com` in a `.env` file next to `docker-compose.yml` (Compose reads it), or run `NOTIFY_EMAIL=you@example.com docker compose up`. Without Docker, set `NOTIFY_EMAIL` in the app's `.env`.

### Watch the message go through RabbitMQ

The worker consumes messages almost immediately, so the queue is usually empty. To see a message waiting in it:

```bash
docker compose stop worker
# delete a file in the app, then open http://localhost:15672 -> Queues -> "notifications": 1 message
docker compose start worker
# the message is consumed and the email appears in Mailpit
```

## Run the tests

With PHP 8.3+ and Composer:

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan test
```

Feature tests use SQLite and Laravel's fakes. The integration test (`tests/Integration`) runs in CI against real MySQL and RabbitMQ containers: it deletes a file and reads the message straight from the RabbitMQ queue.

GitHub Actions runs:

- **Tests**: the feature tests, then the integration test with MySQL and RabbitMQ service containers.
- **End-to-end (docker compose)**: builds and starts this exact `docker-compose.yml`, uploads two files, deletes one, checks its email in Mailpit, then waits for the other to expire (TTL = 1 minute) and checks that email too.

## How it works

```
Browser (Bootstrap + jQuery)
  │  POST /files (one file per request, CSRF token)      DELETE /files/{id}
  ▼                                                         │
FileController ──► FileStorageService                        ▼
                   random name on a private disk        FileDeletionService ◄── files:purge-expired
                   + row in stored_files                  1. atomic claim in MySQL      (scheduler, every minute)
                                                          2. delete the file on disk
                                                          3. after commit: DeletionNotifier
                                                                │ publish
                                                                ▼
                                                         RabbitMQ queue "notifications"
                                                                │ consume
                                                                ▼
                                                         worker: SendFileDeletedNotification
                                                                └─► email to NOTIFY_EMAIL (Mailpit in Docker)
```

| Piece | File |
| --- | --- |
| Upload validation | `app/Http/Requests/StoreFileRequest.php` |
| Saving uploads | `app/Services/FileStorageService.php` |
| The only place files get deleted | `app/Services/FileDeletionService.php` |
| Publishing to RabbitMQ + retry | `app/Services/DeletionNotifier.php` |
| The message / worker job | `app/Jobs/SendFileDeletedNotification.php` |
| Expiry | `app/Console/Commands/PurgeExpiredFiles.php`, scheduled in `routes/console.php` |
| Settings | `config/filestore.php` (`FILE_TTL_MINUTES`, `FILE_MAX_KB`, `NOTIFY_EMAIL`) |
| Front end | `resources/views/files/*`, `public/js/*` |

Docker services: `nginx`, `app` (php-fpm), `mysql`, `rabbitmq`, `worker` (`queue:work`), `scheduler` (`schedule:work`), `mailpit`, and a one-off `migrate` that the others wait for.

## Decisions and trade-offs

**File type is checked by content, not by name.** `mimes` and `mimetypes` both use finfo, and the name's extension must also match the content. A `.exe` renamed to `.pdf` and a PDF renamed to `.docx` are both rejected.

**Files are never reachable directly.** They're stored outside `public/` under random names. The user's file name is metadata only and never becomes a path. Downloads go through a controller as `attachment` with `nosniff`. URLs use ULIDs, so file ids can't be guessed by counting.

**The 10 MB limit is set in three places.** Laravel allows 10 MB, PHP 12 MB (`upload_max_filesize`) / 13 MB (`post_max_size`), nginx 13 MB. The gap is on purpose: a 10–12 MB file reaches Laravel and gets a clear "larger than 10 MB" message instead of being dropped silently. The browser checks size and type before uploading too.

**Exactly one notification per file.** A manual delete and the scheduler can hit the same file at the same moment. Deletion starts with an atomic `UPDATE ... WHERE id = ? AND deleted_at IS NULL`; whoever changes 0 rows lost the race and stops. The worker claims `notified_at` the same way, so a message delivered twice still sends one email. Covered by tests for the repeated delete and the repeated message; the truly parallel case (8 simultaneous DELETE requests → one email) was checked by hand against MySQL and RabbitMQ.

**Publish only after commit.** The RabbitMQ message is sent after the database transaction commits, so nobody gets an email about a deletion that rolled back.

**If RabbitMQ is down, deleting still works.** The deletion is the user's action and shouldn't fail because of a notification. If publishing fails, `notification_queued_at` stays empty and the purge command re-publishes it on its next run (a small outbox). The worker records `notified_at`, so a message that RabbitMQ delivers twice doesn't send a second email. Messages are persistent and the queue is durable.

**Scheduler instead of a delayed message per file.** One command every minute is easy to reason about and recovers by itself after downtime. A delayed RabbitMQ message per file would need the delayed-message plugin and is lost if anything goes wrong in between. A file can live up to a minute past its 24 hours, but it's hidden and can't be downloaded from the moment it expires.

**The worker polls instead of subscribing.** The worker runs `queue:work`, which asks RabbitMQ for a message about once a second (`basic.get`), so the RabbitMQ UI shows 0 consumers. The driver also offers a subscribing worker (`rabbitmq:consume`), but with this Laravel version (13.48) and driver version (15.0.2) it fails on every message (`ArgumentCountError` in `Worker::registerTimeoutHandler()`). I tried it against a real broker before switching, so it stays on `queue:work`. Once the driver is fixed, switching is a one-line change in `docker-compose.yml`.

**Rows are soft-deleted.** The database keeps the history (when and why each file was deleted) while the file itself is gone from disk.

**The notification email is plain HTML.** A Markdown email turned a file name like `[text](https://evil.example)` into a clickable link. Found in review, fixed, and covered by a test.

**Front end without a build step.** Bootstrap and jQuery are served from `public/vendor`, so there's no Node/Vite step in Docker and no CDN dependency.

**If the email can't be sent.** The worker retries 5 times over about 7 minutes. After that the job is kept in `failed_jobs` and logged as an error, so nothing is lost silently. Re-send with `docker compose exec worker php artisan queue:retry all` once mail works again.

**Rate limit.** Uploads and deletes allow 60 requests a minute per IP. The uploader waits for `Retry-After` and retries on its own, so dropping 100 files at once still works, just a bit slower.

**Not included on purpose.** There are no users or authentication, because the task doesn't have them, so anyone who can open the app can delete any file. On a public server, auth would come first. The file list isn't paginated, since with a 24-hour lifetime it stays small.

## Without Docker

You need PHP 8.3+ with `pdo_mysql` and `sockets`, MySQL, and RabbitMQ.

```bash
composer install
cp .env.example .env && php artisan key:generate   # then set DB_* and RABBITMQ_* in .env
php artisan migrate
php artisan serve                                                  # the app
php artisan rabbitmq:queue-declare notifications rabbitmq          # once: create the queue
php artisan queue:work rabbitmq --queue=notifications              # the worker
php artisan schedule:work                                          # the purge every minute
```

Emails go to `storage/logs/laravel.log` with `MAIL_MAILER=log`. To try it without RabbitMQ, set `NOTIFICATION_QUEUE_CONNECTION=sync`: the email is then sent right away instead of going through the queue.

## How this was built

With Claude as an AI pair programmer, using five prompts: plan, core, queue and Docker, self-review, tests and docs. The prompts and the reasoning behind them are in [PROMPTS.md](PROMPTS.md).
