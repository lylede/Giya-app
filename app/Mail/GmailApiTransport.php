<?php

namespace App\Mail;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail through the Gmail API over HTTPS (port 443).
 *
 * Render's free plan blocks the SMTP ports (25, 465, 587), so Gmail SMTP
 * works on a laptop but never connects on the live site. HTTPS is not blocked.
 * Needs GMAIL_CLIENT_ID, GMAIL_CLIENT_SECRET and GMAIL_REFRESH_TOKEN.
 */
class GmailApiTransport extends AbstractTransport
{
    public function __construct(
        private string $clientId,
        private string $clientSecret,
        private string $refreshToken,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $raw = rtrim(strtr(base64_encode(
            MessageConverter::toEmail($message->getOriginalMessage())->toString()
        ), '+/', '-_'), '=');

        $response = Http::timeout(15)
            ->withToken($this->accessToken())
            ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', ['raw' => $raw]);

        if (! $response->successful()) {
            Cache::forget($this->cacheKey());
            throw new RuntimeException('Gmail API send failed ['.$response->status().']: '.$response->body());
        }
    }

    private function accessToken(): string
    {
        return Cache::remember($this->cacheKey(), 3000, function () {
            $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
                'client_id'     => $this->clientId,
                'client_secret' => $this->clientSecret,
                'refresh_token' => $this->refreshToken,
                'grant_type'    => 'refresh_token',
            ]);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Gmail token refresh failed ['.$response->status().']: '.$response->body());
            }

            return $response->json('access_token');
        });
    }

    private function cacheKey(): string
    {
        return 'gmail-api-token:'.sha1($this->clientId);
    }

    public function __toString(): string
    {
        return 'gmail-api';
    }
}
