<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\EInvoice;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Client de la plateforme FNE (procédure d'interfaçage API de la DGI, mai
 * 2025) : `POST {url}/external/invoices/sign` (vente ou bordereau d'achat) et
 * `POST {url}/external/invoices/{id}/refund` (avoir), jeton `Bearer` = clé API
 * de l'espace entreprise. Une réponse en erreur lève EInvoiceException avec
 * le message de la plateforme.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class FneClient
{
    public function __construct(private readonly HttpClientInterface $http)
    {
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    public function sign(string $url, string $apiKey, array $payload): array
    {
        return $this->post(rtrim($url, '/').'/external/invoices/sign', $apiKey, $payload);
    }

    /**
     * @param list<array{id: string, quantity: float}> $items
     *
     * @return array<string, mixed>
     */
    public function refund(string $url, string $apiKey, string $invoiceId, array $items): array
    {
        return $this->post(rtrim($url, '/').'/external/invoices/'.rawurlencode($invoiceId).'/refund', $apiKey, ['items' => $items]);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function post(string $url, string $apiKey, array $payload): array
    {
        try {
            $response = $this->http->request('POST', $url, [
                'headers' => ['Authorization' => 'Bearer '.$apiKey, 'Accept' => 'application/json'],
                'json' => $payload,
                'timeout' => 20,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            $body = $response->toArray(false);
        } catch (ExceptionInterface $e) {
            throw new EInvoiceException('accounting.einvoice.unreachable', ['%detail%' => $e->getMessage()], $e);
        }
        if ($status >= 400) {
            $message = is_string($body['message'] ?? null) ? $body['message'] : (is_string($body['error'] ?? null) ? $body['error'] : (string) json_encode($body, JSON_UNESCAPED_UNICODE));
            throw new EInvoiceException(401 === $status ? 'accounting.einvoice.unauthorized' : 'accounting.einvoice.refused', ['%detail%' => mb_substr($message, 0, 300), '%status%' => $status]);
        }

        return $body;
    }
}
