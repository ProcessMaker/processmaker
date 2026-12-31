<?php

use Illuminate\Foundation\Inspiring;

/*
  |--------------------------------------------------------------------------
  | Console Routes
  |--------------------------------------------------------------------------
  |
  | This file is where you may define all of your Closure based console
  | commands. Each Closure is bound to a command instance allowing a
  | simple approach to interacting with each command's IO methods.
  |
 */
Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('notifications:resend {username}', function ($username): void {
    $user = ProcessMaker\Models\User::where('username', $username)->firstOrFail();
    $tokens = ProcessMaker\Models\ProcessRequestToken
        ::where('status', 'ACTIVE')
        ->where('user_id', $user->getKey())
        ->get();
    foreach ($tokens as $token) {
        dump($token->id);
        $notification = new ProcessMaker\Notifications\ActivityActivatedNotification($token);
        $user->notify($notification);
    }
})->purpose('Resend to user the notifications of his/her active tasks');

Artisan::command('check {path}', function ($path): void {
    $dom = new DOMDocument;
    $dom->load($path);
    $query = new DOMXPath($dom);
    $nodes = $query->evaluate('//*[@bpmnElement]');
    foreach ($nodes as $node) {
        $id = $node->getAttribute('bpmnElement');
        $elem = $query->evaluate("//*[@id='$id']")->item(0);
        dump($elem);
    }
})->purpose('Display an inspiring quote');

Artisan::command('metrics:clear {--stagger : Random delay before clear (scheduler only)}', function (): void {
    if ($this->option('stagger')) {
        $intervalSeconds = max(0, (int) config('metrics.clear_interval', 1440) * 60);
        $staggerMax = max(0, (int) config('metrics.clear_stagger_max_seconds', 60));
        $maxSeconds = min($staggerMax, $intervalSeconds);
        if ($maxSeconds > 0) {
            sleep(random_int(0, $maxSeconds));
        }
    }

    ProcessMaker\Facades\Metrics::clearMetrics();
    echo "Metrics cleared.\n";
})->purpose('Clear all metrics using Metrics::clearMetrics');
