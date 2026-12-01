<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SetTelegramWebhook extends Command
{
    protected $signature = 'telegram:set-webhook';

    protected $description = 'Register the Telegram bot webhook';

    public function handle(): int
    {
        $token = config('services.telegram.bot_token');
        $secret = config('services.telegram.webhook_secret');
        if (blank($token) || blank($secret)) {
            $this->error('Set TELEGRAM_BOT_TOKEN and TELEGRAM_WEBHOOK_SECRET first.');

            return self::FAILURE;
        }

        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot$token/setWebhook", [
                'url' => rtrim(config('app.url'), '/').'/telegram/webhook',
                'secret_token' => $secret,
                'allowed_updates' => ['message'],
            ]);
        } catch (ConnectionException) {
            $this->error('Could not connect to Telegram.');

            return self::FAILURE;
        }

        $this->line($response->body());

        return $response->successful() && $response->json('ok') === true ? self::SUCCESS : self::FAILURE;
    }
}
