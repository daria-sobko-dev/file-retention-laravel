# AI prompts and the reasoning behind them

I built this with Claude as a pair programmer. I split the work into five prompts, one per stage, and read and tested the result of each before sending the next.

The order is on purpose: **plan → build → infrastructure → self-review → proof**. Each prompt says what to build and also how I'll judge it, because an AI given only "what" returns code that works on the happy path and stops there.

---

## 1. Plan before code

```
Context: I'm applying for a PHP/Laravel role. The test task is in the docx above: a Laravel + PHP 8 app that stores PDF/DOCX files for 24 hours. The stack is fixed: Laravel, MySQL, RabbitMQ, Bootstrap + jQuery. Docker Compose is a plus. Repo: daria-sobko-dev/file-retention-laravel. Deadline: today 19:00 Madrid time.

Before writing any code, give me:
1. The requirements, explicit and implicit (things a reviewer will check even if the task doesn't say them).
2. The architecture: tables, classes, routes, queue flow, containers. One line on why for each choice.
3. The risks and edge cases you'll handle (upload limits, fake file types, double notifications, timing).
4. What you can't verify in your environment, and how we'll verify it instead.

Keep it a Middle-level solution. No extra packages beyond what RabbitMQ needs. No code yet.
```

**How it's built.** Context first (role, task, fixed stack, deadline), then a numbered list of what to return, then constraints.

**Why these instructions.**
- *"No code yet"* — the cheapest time to fix a design is before it exists. Asked for code straight away, an AI picks an architecture on the fly and you inherit it.
- *"Explicit and implicit requirements"* — the task text doesn't mention content-based validation, PHP/nginx upload limits or race conditions, but a reviewer will check them. Asking for them makes them part of the plan instead of an afterthought.
- *"One line on why"* — forces a reason for every choice, so I can disagree with a specific decision rather than the whole plan.
- *Naming the risks* (upload limits, fake types, double notifications, timing) — points it at the places where test tasks usually fail.
- *"What you can't verify"* — makes the AI say up front which claims it can't prove locally, instead of presenting untested code as working.
- *"Middle-level, no extra packages"* — keeps it from over-engineering, or from pulling in a package for each small thing.

**What it gave.** A plan with an atomic database "claim" so two deletions of the same file send one email, publishing to RabbitMQ only after the commit, a small outbox for when RabbitMQ is down, the 10 / 12 / 13 MB limits in Laravel / PHP / nginx, and a configurable TTL so the 24-hour deletion can be shown in 2 minutes. Almost all of it made it into the final code unchanged.

## 2. The core

```
Plan approved. Build the core:
- Laravel (latest stable), MySQL config, a migration and model for stored files (original name, stored path, mime, size, expires_at, deleted_at, deleted_reason).
- Async upload page with Bootstrap + jQuery: drag and drop, several files, a progress bar and errors per file. Server-side validation by file content (pdf, docx) and 10 MB. Files go to a private disk with random names.
- Management page: list with size, upload time, time left, a download link and a delete button (AJAX, with confirmation).
- One FileDeletionService used by both manual and automatic deletion.

Rules: CSRF on every request, no user-controlled paths, nothing stored under public/, thin controllers. Commit in small steps with clear messages. Show me what you ran to check that it works.
```

**How it's built.** Scope as a list of concrete pieces, then a short "Rules" block that applies to all of them.

**Why these instructions.**
- *Listing the table columns* — pins the data model to the plan I approved, so it doesn't drift.
- *"Validation by file content"* — the default `mimes` check alone isn't enough. Saying it explicitly is what led to the extra "extension must match content" check.
- *"One FileDeletionService for both"* — the most important line in this prompt. Without it you get two deletion paths that drift apart, and "exactly one email" becomes impossible to guarantee.
- *Rules as hard constraints* — security requirements in a separate "Rules" block are treated as non-negotiable, not as nice-to-haves.
- *"Commit in small steps"* — gives a history a reviewer can read, and lets me review one change at a time.
- *"Show me what you ran"* — the key line. It turns "it should work" into evidence: curl requests with real files, status codes, files on disk.

**What it gave.** The working core, plus a real mistake it found by following "show me what you ran": a PDF renamed to `.docx` was accepted, because `mimes` only checks that the content is *one of* the allowed types. It added a check that the extension matches the content, in a separate commit.

## 3. Queue, scheduler, Docker

```
Now the deletion flow and the infrastructure:
- After a file is deleted (manually or on expiry), publish a message to RabbitMQ. A worker consumes it and sends an email to NOTIFY_EMAIL from .env. Use Mailpit in Docker so the email is visible, and the log mailer otherwise.
- Exactly one notification per file, even if a manual delete and the scheduler hit the same file at the same moment. Publish only after the DB transaction commits.
- A scheduled command that purges expired files every minute, in chunks. Make the retention period configurable (FILE_TTL_MINUTES, default 1440) so a reviewer can test it in 2 minutes.
- Docker Compose: nginx + php-fpm, mysql, rabbitmq with the management UI, queue worker, scheduler, mailpit. `docker compose up` should be enough. Set the 10 MB limit consistently in Laravel, PHP and nginx.
```

**Why these instructions.**
- *Each bullet is something you can verify* ("exactly one", "after commit", "in 2 minutes", "`docker compose up` should be enough"), not a vague wish like "make it robust".
- *"Even if a manual delete and the scheduler hit the same file at the same moment"* — names the exact race, so it gets tested rather than assumed.
- *"Mailpit so the email is visible"* — the task says real SMTP is optional, but a reviewer should be able to *see* the result without reading logs.
- *"So a reviewer can test it in 2 minutes"* — written for the person checking the work. Nobody will wait 24 hours.
- *"Consistently in Laravel, PHP and nginx"* — the classic upload bug: Laravel says 10 MB, but PHP's default 2 MB or nginx's 1 MB rejects the file first with a confusing error.

**What it gave.** The RabbitMQ flow with the outbox retry, and a Docker stack with a one-off migration step that the other services wait for. Each claim was tested against real MySQL, RabbitMQ and Mailpit containers:
- 5 parallel DELETE requests produced one message;
- with the worker stopped, the message sat in the queue;
- a 1-minute TTL sent a real "expired" email.

The Docker image couldn't be built in the AI's own environment because of a network restriction, so it added a GitHub Actions job that runs `docker compose up` on a clean machine and checks the emails end to end.

## 4. Self-review

```
Review everything you wrote as if you were the senior checking a candidate's test task. Look for: security (fake file types, path traversal, XSS in file names, CSRF, files reachable from public/), race conditions, what happens if RabbitMQ or MySQL is down, timezone issues, and anything that doesn't match the task text. List what you find with severity, then fix the real issues. Don't add features the task doesn't ask for.
```

**Why it's a separate step.** An AI reviewing code in the same breath as writing it mostly confirms its own choices. A separate prompt with a different role ("the senior checking a candidate") and a checklist gets a real second pass.

**Why these instructions.**
- *A concrete checklist* — "review it" alone gets "looks good". Naming categories (path traversal, XSS in file names, broker down, timezones) makes each one get looked at.
- *"With severity"* — so I can decide what matters, and so the result isn't a flat list where a typo sits next to a vulnerability.
- *"Fix the real issues"* — separates findings from fixes. It also explained what it deliberately didn't fix (no authentication, because the task has no users).
- *"Don't add features the task doesn't ask for"* — the guardrail. Without it, a review prompt tends to turn into "let me also add auth, pagination and an admin panel".

**What it gave.** Eight fixes, the important ones confirmed by reproducing them first:
- **Markdown injection in the email.** A file named `[Reset your password](https://evil.example)` became a clickable link in the admin's notification.
- **The scheduler lock.** `withoutOverlapping()` keeps its lock for 24 h by default, so one crashed run would stop deletion for a day.
- **No rate limit**, so anyone could fill the disk with a loop of uploads.
- **Expired files stayed downloadable** until the next purge run.
- **Unused framework `/storage/{path}` routes** were left on.
- **The MySQL session timezone** wasn't pinned to UTC.

## 5. Tests, CI, README

```
Finish it:
- Feature tests: valid PDF and DOCX upload, wrong type, over 10 MB, an .exe renamed to .pdf, the list page, manual delete (file gone + message queued), purge deletes only expired files, no second notification on a repeated delete.
- GitHub Actions: run the tests, then an end-to-end check with real MySQL and RabbitMQ service containers that proves a deletion puts a message on the queue.
- README: what it does, how to run it with Docker in one command, how to see the 24h deletion in 2 minutes, where to see RabbitMQ and the emails, the architecture in a few lines, decisions and trade-offs.
Then give me the repo link and a short summary of what to check.
```

**Why these instructions.**
- *Listing the test cases* — they map one to one to the task's requirements and the risks from prompt 1, so the tests prove the requirements rather than just raise a coverage number.
- *"Proves a deletion puts a message on the queue"* — mocks can't prove RabbitMQ works. That's why there's an integration test that reads the message straight from a real queue.
- *The README written for the reviewer* ("in one command", "in 2 minutes", "where to see") — the reviewer's first five minutes decide a lot.

**What it gave.** 22 feature tests plus an integration test, and two lessons about tests themselves:
- The first version of the ".exe renamed to .pdf" test passed for the wrong reason. Laravel's `UploadedFile::fake()` takes the MIME type from the file *name*, so the content check was never exercised. The test now uses a real temp file with an executable header.
- To check the tests actually catch bugs, I broke the code on purpose. Removing the `whereNull('deleted_at')` from the claim didn't fail anything, because the SoftDeletes scope already adds that condition, so it wasn't a real break. Removing the "0 rows changed, stop" check did fail the double-notification test, as it should.

---

## What I'd take from this

- **Ask for a plan first, and approve it.** Most of the quality came from prompt 1, before any code existed.
- **Put the acceptance criteria in the prompt.** "Exactly one", "after commit", "in 2 minutes" are things the AI can test, so it does.
- **Always ask for evidence** ("show me what you ran"). Every real bug here was found by running something: the renamed `.docx`, the Markdown link, the wrong-reason test. None were found by reading.
- **Review as a separate step with a different role**, and keep it from adding features.
