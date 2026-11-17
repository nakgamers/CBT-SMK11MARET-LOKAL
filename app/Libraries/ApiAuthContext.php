<?php

namespace App\Libraries;

/**
 * Pemegang data siswa yang sudah diautentikasi lewat token API.
 *
 * CI4 Request tidak menyediakan tempat aman untuk menaruh data antar
 * filter dan controller, jadi filter ApiAuth menaruhnya di sini
 * (statis, hidup hanya selama satu request).
 */
class ApiAuthContext
{
    private static ?array $siswa = null;

    public static function setSiswa(?array $siswa): void
    {
        self::$siswa = $siswa;
    }

    public static function siswa(): ?array
    {
        return self::$siswa;
    }

    public static function studentId(): ?int
    {
        return self::$siswa ? (int) self::$siswa['id'] : null;
    }
}
