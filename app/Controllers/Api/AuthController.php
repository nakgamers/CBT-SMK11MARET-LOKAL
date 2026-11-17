<?php

namespace App\Controllers\Api;

use App\Models\ApiTokenModel;
use App\Models\StudentModel;

/**
 * POST /api/v1/auth/login — NIS + token kartu -> token API.
 *
 * Memakai ulang StudentModel::findByCard() (+ fallback toleran titik
 * seperti login web). Token kartu siswa TIDAK PERNAH dikembalikan
 * sebagai token API; yang diterbitkan adalah token acak ber-hash.
 */
class AuthController extends BaseApi
{
    public function login()
    {
        $input = $this->badan();
        $nis   = trim((string) ($input['nis'] ?? $input['username'] ?? ''));
        $token = strtoupper(str_replace(' ', '', trim((string) ($input['token'] ?? $input['password'] ?? ''))));

        if ($nis === '' || $token === '') {
            return $this->json(['ok' => false, 'error' => 'NIS dan token wajib diisi.'], 422);
        }

        $siswa = model(StudentModel::class)->findByCard($nis, $token);

        // fallback toleran titik: siswa mengetik "247411" padahal NIS "24.7411"
        if (! $siswa) {
            $nisL  = str_replace('.', '', $nis);
            $tokL  = str_replace('.', '', $token);
            $siswa = model(StudentModel::class)
                ->where("REPLACE(nis,'.','')", $nisL)
                ->where("REPLACE(token,'.','')", $tokL)
                ->where('aktif', 1)
                ->first();
        }

        if (! $siswa) {
            // pesan digabung: jangan bocorkan NIS mana yang valid
            return $this->json(['ok' => false, 'error' => 'NIS atau token salah, atau akun dinonaktifkan.'], 401);
        }

        $tokenModel = model(ApiTokenModel::class);
        // satu token aktif per siswa: login baru mencabut token lama
        $tokenModel->cabutUntukSiswa((int) $siswa['id']);
        $baru = $tokenModel->buat((int) $siswa['id']);

        return $this->json([
            'ok'         => true,
            'token'      => $baru['token'],
            'expires_at' => $baru['expires_at'],
            'siswa'      => [
                'id'    => (int) $siswa['id'],
                'nis'   => $siswa['nis'],
                'nama'  => $siswa['nama'],
                'kelas' => $siswa['kelas'],
            ],
        ]);
    }
}
