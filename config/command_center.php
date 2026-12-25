<?php

return [

    /*
    |--------------------------------------------------------------------------
    | How the whole-book figures are kept
    |--------------------------------------------------------------------------
    |
    | The overview and operations blocks count the whole customer book, and each
    | count scans it. Measured against 100,000 customers on a development laptop
    | they took about thirty-five seconds between them, none of it from
    | per-customer queries, so a person opening the page is never the one who
    | waits for that. A queued job counts them (`RefreshCommandCenterFigures`),
    | the scheduler asks for it every few minutes (`command-center:warm`), and a
    | page read only takes what has been kept.
    |
    | What a person sees:
    |   - figures counted recently          shown as they stand, with the time they were counted
    |   - figures older than that           still shown, with their time, while a refresh runs
    |   - no figures yet                    "Figures are being prepared"; the page fills in by itself
    |   - a refresh nobody has picked up    "Waiting for a background worker"
    |   - a refresh that failed             the failure, and a Retry button
    | The Refresh button asks for a count and returns at once; it never counts.
    |
    | cache_seconds   How long a counted set is "current". Within it a read asks for nothing.
    | stale_seconds   How long a set still counts as current after that, but only while the
    |                 scheduler is demonstrably running (its heartbeat is recent) and so
    |                 `command-center:warm` is bringing the set up to date. With no scheduler a
    |                 set is current for cache_seconds and no longer. Past the window a read asks
    |                 for a count and shows the old set, labelled with its time, meanwhile.
    | retain_seconds  How long a set is kept at all, so there is something to show while the
    |                 next count runs.
    | dedupe_seconds  How long one request for a set blocks another. A request is one per set:
    |                 period, effective customer scope and the blocks a viewer may see.
    | lock_seconds    How long one worker may hold the right to count a set, as a safety.
    | worker_grace_seconds
    |                 How long a request may sit unpicked before the page says no worker has
    |                 taken it.
    | poll_seconds    How often the page asks again while figures are being prepared.
    | queue / queue_connection
    |                 Where the job goes. null: the application's `reports` queue on the default
    |                 connection. The `sync` driver would count inside the request; use a real
    |                 queue wherever the book is large.
    | warm_every_minutes
    |                 How often the scheduler runs `command-center:warm`.
    |
    | A set is kept per period, per set of blocks a viewer may see (with whether
    | they may read contract values) and per customer scope — never per person
    | unless that person sees a narrower book than everyone else — so one viewer's
    | figures are never served to someone who may see less. Approvals, alerts and
    | system health are never reused: they are small, and they must be true when
    | read.
    |
    | cache_seconds = 0 turns all of this off: every read counts, in the request.
    | Tests run with it off so a figure is read as it is, and a very small
    | installation may choose it.
    |
    */

    'cache_seconds' => (int) env('COMMAND_CENTER_CACHE_SECONDS', env('APP_ENV') === 'testing' ? 0 : 60),

    'stale_seconds' => (int) env('COMMAND_CENTER_STALE_SECONDS', 900),

    'retain_seconds' => (int) env('COMMAND_CENTER_RETAIN_SECONDS', 604800),

    'dedupe_seconds' => (int) env('COMMAND_CENTER_DEDUPE_SECONDS', 900),

    'lock_seconds' => (int) env('COMMAND_CENTER_LOCK_SECONDS', 300),

    'worker_grace_seconds' => (int) env('COMMAND_CENTER_WORKER_GRACE_SECONDS', 120),

    'poll_seconds' => (int) env('COMMAND_CENTER_POLL_SECONDS', 4),

    'queue' => env('COMMAND_CENTER_QUEUE'),

    'queue_connection' => env('COMMAND_CENTER_QUEUE_CONNECTION'),

    'warm_every_minutes' => (int) env('COMMAND_CENTER_WARM_EVERY_MINUTES', 5),

];
