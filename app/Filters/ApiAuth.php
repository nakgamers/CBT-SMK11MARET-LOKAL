<?php

namespace App\Filters;

use App\Libraries\ApiAuthContext;
use App\Models\ApiTokenModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Autentikasi token untuk API v1 (aplikasi Android).
 * Header: Authorization: Bearer <token>
 *
 * Token diterbitkan endpoint POST /api/v1/auth/login dan disimpan
 * ber-hash di tabel api_tokens. BUKAN sesi cookie, BUKAN token kartu.
 */
class ApiAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $auth = trim($request->getHeaderLine('Authorization'));
        if (! str_starts_with($auth, 'Bearer ')) {
            return $this->tolak();
        }

        $token = trim(substr($auth, 7));
        if ($token === '') {
            return $this->tolak();
        }

        $siswa = model(ApiTokenModel::class)->cek($token);
        if ($siswa === null || (int) ($siswa['aktif'] ?? 0) !== 1) {
            return $this->tolak();
        }

        ApiAuthContext::setSiswa($siswa);

        return;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }

    private function tolak()
    {
        return service('response')->setStatusCode(401)->setJSON([
            'ok'    => false,
            'error' => 'Token API tidak valid atau kedaluwarsa. Login ulang.',
        ]);
    }
}
