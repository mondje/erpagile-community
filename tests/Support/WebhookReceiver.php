<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Receiver of the webhooks in the test environment: the dispatcher's HTTP
 * client answers from here (status chosen by the test) and keeps the requests.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class WebhookReceiver
{
    /** @var list<array{url: string, headers: array<string, string>, body: string}> */
    public static array $requests = [];
    public static int $status = 200;

    public static function client(): MockHttpClient
    {
        return new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            $headers = [];
            foreach ($options['headers'] ?? [] as $line) {
                [$name, $value] = array_map('trim', explode(':', (string) $line, 2)) + [1 => ''];
                $headers[strtolower($name)] = $value;
            }
            self::$requests[] = ['url' => $url, 'headers' => $headers, 'body' => (string) ($options['body'] ?? '')];

            return new MockResponse(200 === self::$status ? '{"ok":true}' : 'refused', ['http_code' => self::$status]);
        });
    }

    public static function reset(): void
    {
        self::$requests = [];
        self::$status = 200;
    }
}
