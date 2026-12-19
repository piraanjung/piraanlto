<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class LineMessagingService
{
    public function __construct(
        private ?string $channelSecret = null,
        private ?string $channelAccessToken = null,
    ) {
        $this->channelSecret ??= (string) config('services.line.channel_secret', '');
        $this->channelAccessToken ??= (string) config('services.line.channel_access_token', '');
    }

    public function isConfigured(): bool
    {
        return trim($this->channelSecret) !== '' && trim($this->channelAccessToken) !== '';
    }

    public function verifySignature(string $rawBody, ?string $signature): bool
    {
        if (trim($this->channelSecret) === '' || $signature === null || $signature === '') {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $rawBody, $this->channelSecret, true));

        return hash_equals($expected, trim($signature));
    }

    /**
     * Fetch sender display profile from LINE group, room, or 1-on-1 personal chat.
     *
     * @return array<string, mixed>|null
     */
    public function getProfile(string $userId, ?string $groupId = null, ?string $roomId = null): ?array
    {
        if (trim($this->channelAccessToken) === '' || $userId === '') {
            return null;
        }

        $url = match (true) {
            $groupId !== null && $groupId !== '' => "https://api.line.me/v2/bot/group/{$groupId}/member/{$userId}",
            $roomId !== null && $roomId !== '' => "https://api.line.me/v2/bot/room/{$roomId}/member/{$userId}",
            default => "https://api.line.me/v2/bot/profile/{$userId}",
        };

        $response = Http::timeout(10)
            ->withToken($this->channelAccessToken)
            ->get($url);

        if ($response->failed()) {
            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * Download binary image content from LINE Messaging API data endpoint.
     *
     * @return array{body: string, content_type: string, extension: string}
     */
    public function downloadMessageContent(string $messageId): array
    {
        if (trim($this->channelAccessToken) === '') {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า LINE_CHANNEL_ACCESS_TOKEN ในไฟล์ .env');
        }

        $response = Http::timeout(30)
            ->withToken($this->channelAccessToken)
            ->get("https://api-data.line.me/v2/bot/message/{$messageId}/content");

        if ($response->failed()) {
            throw new RuntimeException("ดาวน์โหลดรูปจาก LINE ไม่สำเร็จ (HTTP {$response->status()})");
        }

        $contentType = strtolower((string) $response->header('Content-Type', 'image/jpeg'));
        $extension = match (true) {
            str_contains($contentType, 'png') => 'png',
            default => 'jpg',
        };

        $body = $response->body();
        if ($body === '') {
            throw new RuntimeException('ไฟล์รูปภาพที่ได้รับจาก LINE ว่างเปล่า');
        }

        return [
            'body' => $body,
            'content_type' => $contentType,
            'extension' => $extension,
        ];
    }

    public function replyText(?string $replyToken, string $text): bool
    {
        if (trim($this->channelAccessToken) === '' || $replyToken === null || $replyToken === '') {
            return false;
        }

        $response = Http::timeout(10)
            ->withToken($this->channelAccessToken)
            ->post('https://api.line.me/v2/bot/message/reply', [
                'replyToken' => $replyToken,
                'messages' => [
                    ['type' => 'text', 'text' => $text],
                ],
            ]);

        return $response->successful();
    }
}
