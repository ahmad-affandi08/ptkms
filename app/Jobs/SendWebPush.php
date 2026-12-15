<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Support\WebPushKeys;
use GuzzleHttp\Client;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Kirim satu notifikasi push ke semua perangkat seorang pengguna; langganan yang sudah mati (404/410) dibuang. Gagal kirim tidak mengulang. */
class SendWebPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $userId, public string $title, public string $body, public string $url) {}

    public function handle(): void
    {
        $subs = PushSubscription::where('user_id', $this->userId)->get();
        if ($subs->isEmpty()) {
            return;
        }

        $keys = WebPushKeys::get();
        $push = new WebPush(['VAPID' => ['subject' => (string) config('app.url'), 'publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']]], ['TTL' => 86400], new Client(['timeout' => 10]));
        $payload = (string) json_encode(['title' => $this->title, 'body' => mb_strimwidth($this->body, 0, 160, '…'), 'url' => $this->url]);

        try {
            foreach ($subs as $sub) {
                $push->queueNotification(Subscription::create(['endpoint' => $sub->endpoint, 'publicKey' => $sub->public_key, 'authToken' => $sub->auth_token, 'contentEncoding' => 'aes128gcm']), $payload);
            }
            foreach ($push->flush() as $report) {
                $report->isSubscriptionExpired() && PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
