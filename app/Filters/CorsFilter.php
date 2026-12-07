<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CORS berbasis allow-list.
 *
 * - Aplikasi mobile native tidak mengirim header Origin, sehingga tidak butuh CORS.
 * - Flutter Web / klien browser harus terdaftar di .env:
 *       cors.allowedOrigins = http://localhost:5000,https://app.contoh.com
 * - Selain production, origin localhost/127.0.0.1 (port apa pun) otomatis diizinkan.
 */
class CorsFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        // Preflight OPTIONS dijawab oleh route (ApiController::preflight);
        // header CORS ditambahkan pada tahap after().
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        $origin = trim($request->getHeaderLine('Origin'));
        if ($origin === '' || ! $this->isAllowed($origin)) {
            return $response;
        }

        $response->setHeader('Access-Control-Allow-Origin', $origin);
        $response->setHeader('Vary', 'Origin');
        $response->setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization, Accept');
        $response->setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
        $response->setHeader('Access-Control-Max-Age', '3600');

        return $response;
    }

    private function isAllowed(string $origin): bool
    {
        $daftar = array_filter(array_map('trim', explode(',', (string) env('cors.allowedOrigins', ''))));
        if (in_array($origin, $daftar, true)) {
            return true;
        }

        if (ENVIRONMENT !== 'production') {
            return (bool) preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#', $origin);
        }

        return false;
    }
}
