<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Token API v1 untuk aplikasi Android.
 *
 * Token yang diberikan ke klien adalah string acak 64 karakter hex;
 * yang disimpan di DB hanya hash SHA-256-nya. Token kartu siswa
 * (students.token, plaintext untuk dicetak) TIDAK PERNAH dipakai
 * sebagai token API.
 */
class ApiTokenModel extends Model
{
    protected $table         = 'api_tokens';
    protected $primaryKey    = 'id';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = ['student_id', 'token_hash', 'expires_at', 'last_used_at'];

    /** Masa berlaku token baru: 7 hari. */
    public const TTL_DETIK = 7 * 24 * 3600;

    /**
     * Buat token baru untuk siswa. Mengembalikan token plaintext —
     * satu-satunya saat token itu terlihat; simpan hanya hash-nya.
     *
     * @return array{token: string, expires_at: string}
     */
    public function buat(int $studentId, int $ttlDetik = self::TTL_DETIK): array
    {
        $plain     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + $ttlDetik);

        $this->insert([
            'student_id' => $studentId,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => $expiresAt,
        ]);

        return ['token' => $plain, 'expires_at' => $expiresAt];
    }

    /**
     * Validasi token plaintext. Mengembalikan baris siswa bila valid,
     * null bila tidak dikenal/kedaluwarsa. Memperbarui last_used_at.
     */
    public function cek(string $plain): ?array
    {
        $row = $this->where('token_hash', hash('sha256', $plain))->first();
        if (! $row) {
            return null;
        }
        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) <= time()) {
            return null;
        }

        $this->update((int) $row['id'], ['last_used_at' => date('Y-m-d H:i:s')]);

        return model(StudentModel::class)->find((int) $row['student_id']);
    }

    /** Cabut semua token milik siswa (dipakai saat login baru). */
    public function cabutUntukSiswa(int $studentId): void
    {
        $this->where('student_id', $studentId)->delete();
    }
}
