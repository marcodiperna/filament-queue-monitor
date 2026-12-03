<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Run history
    |--------------------------------------------------------------------------
    |
    | Laravel deletes a job from the queue as soon as it finishes: without a
    | history there is no way to know whether last night's backup ran. It is
    | on by default: every run leaves a row in queue_monitor_runs, pruned
    | daily after keep_days: seven days are enough for the stats, which cover
    | the last week. Set QUEUE_MONITOR_HISTORY=false to turn it off.
    |
    */

    'history' => [
        'enabled' => env('QUEUE_MONITOR_HISTORY', true),
        'keep_days' => (int) env('QUEUE_MONITOR_KEEP_DAYS', 7),
        // Days in the History stats trend. The history is never pruned below
        // this threshold.
        'stats_days' => (int) env('QUEUE_MONITOR_STATS_DAYS', 7),
        'table' => 'queue_monitor_runs',
    ],

    /*
    |--------------------------------------------------------------------------
    | Batches
    |--------------------------------------------------------------------------
    |
    | Laravel never empties job_batches. Finished and cancelled batches are
    | pruned daily after as many days as the history keeps, so a batch and
    | the runs that tell who started it go away together. Unfinished batches
    | are left alone. Set QUEUE_MONITOR_PRUNE_BATCHES=false to keep them.
    |
    */

    'batches' => [
        'prune' => env('QUEUE_MONITOR_PRUNE_BATCHES', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Who started the job
    |--------------------------------------------------------------------------
    |
    | The logged-in user's id goes into the payload at dispatch time, while
    | the session still exists: in the worker auth() is empty. Jobs queued by
    | a running job inherit their parent's operator.
    |
    | The displayed name comes from name_attribute: name always exists, but
    | if users also have a surname, set the column or accessor that joins
    | them (full_name, fullName).
    |
    */

    'operator' => [
        'track' => env('QUEUE_MONITOR_TRACK_OPERATOR', false),
        'payload_key' => 'operator_id',
        'model' => null,
        'name_attribute' => 'name',
    ],

];
