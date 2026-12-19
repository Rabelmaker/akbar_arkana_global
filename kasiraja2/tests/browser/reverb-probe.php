<?php

use App\Events\SecurityAlert;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Broadcast;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$options = config('broadcasting.connections.reverb.options');
if (! $app->isLocal() || ! in_array($options['host'], ['localhost', '127.0.0.1'], true) || $options['scheme'] !== 'http') {
    exit(2);
}
$channel = 'private-probe-'.bin2hex(random_bytes(16));
echo json_encode(['channel' => $channel, 'port' => $options['port'], 'key' => config('broadcasting.connections.reverb.key')]).PHP_EOL;
$socket = trim((string) fgets(STDIN));
if (! preg_match('/^\d+\.\d+$/D', $socket)) {
    exit(4);
}
echo Broadcast::connection('reverb')->getPusher()->authorizeChannel($channel, $socket).PHP_EOL;
if (trim((string) fgets(STDIN)) !== 'subscribed') {
    exit(3);
}
$event = new SecurityAlert(123456);
Broadcast::connection('reverb')->broadcast([$channel], $event->broadcastAs(), $event->broadcastWith());
