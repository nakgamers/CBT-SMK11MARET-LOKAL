<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\ApiAuthContext;

/**
 * Basis controller API v1: balasan selalu JSON.
 */
abstract class BaseApi extends BaseController
{
    protected function json(array $data, int $status = 200)
    {
        return $this->response->setJSON($data)->setStatusCode($status);
    }

    /** Siswa yang diautentikasi lewat token (diisi filter ApiAuth). */
    protected function siswa(): ?array
    {
        return ApiAuthContext::siswa();
    }

    /**
     * Badan request: JSON bila ada, jatuh ke POST form bila tidak.
     * Dipakai agar endpoint bisa dipanggil dari aplikasi (JSON) maupun
     * dari curl -d / form-data saat pengujian.
     */
    protected function badan(): array
    {
        $json = $this->request->getJSON(true);
        if (is_array($json)) {
            return $json;
        }

        return $this->request->getPost() ?? [];
    }
}
