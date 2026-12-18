# Changelog

## v1.4.2 — 2026-12-18

- **Run durations use the monotonic clock.** They were measured with `microtime()`, which
  follows the system clock: when it stepped back during a job (an NTP sync, or WSL
  realigning its clock) the duration came out negative, the history update failed on the
  unsigned column and the job itself ended in an error.

## v1.4.1 — 2026-12-03

- Shorter menu items, meant to sit under a group named by the app (for example
  *Elaborazioni*): Italian *Coda*, *Falliti*, *Batch*, *Storico*; English *Queue*,
  *Failed*, *Batches*, *History*. Page titles keep the full names.

## v1.4.0 — 2026-12-03

- **Batches are pruned**: finished and cancelled batches leave `job_batches` daily, after as
  many days as the history keeps (`QUEUE_MONITOR_PRUNE_BATCHES=false` to keep them).
- A batch whose runs are no longer in the history shows a dash as operator instead of
  *System*. Batches have a counter of unfinished ones, search by name, sortable columns and
  a copyable id (hidden by default).
- Queue: search by job, bulk delete, sortable columns, *Running since* column (hidden by
  default). The Italian menu item is now *Job in coda*, no longer *Code*.
- Failed jobs: search by job and error text; connection and payload in the detail; the
  View and Delete modal titles show the readable job name, not the class.
- History: search by job, filter by operator, bulk delete.
- Plugin: `bulkActions(false)` removes the bulk actions from every page.

## v1.3.0 — 2026-11-16

- The run history is now **on by default**: the next `php artisan migrate` creates the
  `queue_monitor_runs` table. Set `QUEUE_MONITOR_HISTORY=false` to keep it off.

## v1.2.0 — 2026-11-16

- Plugin: `pages()` chooses which pages to show, for example without Batches for apps
  that don't use them.
- The operator's name comes from the attribute set in `operator.name_attribute`
  (`name` by default), for users with separate first and last names and an accessor
  that joins them.
- Operator names are cached per request instead of per process: a worker or an Octane
  app no longer shows a stale name after a change.
- Code comments, error messages and the package description are now in English.

## v1.1.0 — 2026-11-14

- Optional **history** (`QUEUE_MONITOR_HISTORY`): every run with outcome, duration,
  attempt and error, in the `queue_monitor_runs` table, pruned daily after
  `QUEUE_MONITOR_KEEP_DAYS` (7 days, as many as the stats show). History page with filters.
- **Stats**: on Queue, how many jobs are waiting and for how long the oldest has been; on
  History, runs, failures, average duration and working time over the last 24 hours, with
  the trend of the last days (`QUEUE_MONITOR_STATS_DAYS`, 7 by default).
- Optional **operator** (`QUEUE_MONITOR_TRACK_OPERATOR`): who started the job, also for
  jobs queued by other jobs and for batches.
- Plugin: `formatJobNameUsing()`, `formatOperatorUsing()`, `hideQueueColumn()`,
  `groupRecordActions()` (row actions in the three-dots menu, on by default),
  `modifyErrorModalUsing()`, `resource()` to replace a page with a subclass.
- The error opens in a modal with the full text and a Copy button; no custom styles,
  only standard Filament components.
- The job name keeps its full namespace in the data; it is shortened on screen.

## v1.0.0 — 2026-11-13

First release.

- Three pages: **Queue** (waiting, running and scheduled jobs), **Failed jobs** (full
  error, retry one, selected or all, flush) and **Batches** (progress and failures).
- Reads Laravel's standard database driver tables directly, with names and connections
  taken from `config/queue.php`.
- Configurable plugin: menu group, sort order, icons, authorization.
- Italian and English translations.
- Laravel 12 and 13, Filament 5.
