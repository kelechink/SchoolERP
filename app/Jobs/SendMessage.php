<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\School;
use App\Services\Messaging\Channels\MessageChannel;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Sends one logged message: preferred channel first, then the other one. */
class SendMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $schoolId, public int $messageId) {}

    public static function channel(string $name): MessageChannel
    {
        return app('figureedu.channel.'.$name);
    }

    public function handle(CurrentSchool $current): void
    {
        $current->run(School::findOrFail($this->schoolId), function () {
            $message = Message::find($this->messageId);
            if (! $message || $message->status !== 'queued') {
                return;
            }

            $order = $message->channel === 'sms' ? ['sms', 'whatsapp'] : ['whatsapp', 'sms'];
            $errors = [];
            foreach ($order as $channel) {
                try {
                    $id = self::channel($channel)->send($message->to, $message->body);
                    $message->update(['status' => 'sent', 'channel' => $channel, 'provider_id' => $id, 'sent_at' => now(), 'error' => null]);

                    return;
                } catch (\Throwable $e) {
                    $errors[] = $channel.': '.$e->getMessage();
                }
            }

            $message->update(['status' => 'failed', 'error' => substr(implode('; ', $errors), 0, 250)]);
        });
    }
}
